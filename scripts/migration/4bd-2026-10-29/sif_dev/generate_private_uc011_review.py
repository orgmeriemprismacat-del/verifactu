#!/usr/bin/env python3
"""UC-011 PRIVATE reconciliation: never INSERT a fiscal invoice or register AEAT.

Build a review-only document manifest from original GESTIO and SIF DEV dumps.
A historical rectification (R) requires verified linkage to its original.
"""
from __future__ import annotations
import argparse
import csv
import hashlib
import json
import re
import sys
import zipfile
from collections import Counter,defaultdict
from decimal import Decimal,InvalidOperation
from pathlib import Path

HEADER=re.compile(r"^INSERT INTO `([^`]+)` \((.*?)\) VALUES\s*$")
COL=re.compile(r"`([^`]+)`")

def split_tuple(s):
    if not s.startswith("(") or not s.endswith(")"):
        raise ValueError("Unexpected SQL tuple layout")
    items=[];start=1;inside=escaped=False
    for i,c in enumerate(s[1:-1],1):
        if inside:
            if escaped: escaped=False
            elif c=="\\":escaped=True
            elif c=="'":inside=False
        elif c=="'":inside=True
        elif c==",":
            items.append(s[start:i].strip());start=i+1
    if inside:raise ValueError("Unclosed SQL quoted text")
    items.append(s[start:-1].strip())
    return items

def stream_rows(stream,wanted):
    active=None;cols=[]
    for line_no,raw in enumerate(stream,1):
        line=raw.decode("utf-8","strict").rstrip("\r\n") if isinstance(raw,bytes) else raw.rstrip("\r\n")
        if active is None:
            match=HEADER.fullmatch(line)
            if match:
                active=match.group(1);cols=COL.findall(match.group(2))
            elif line.startswith("INSERT INTO "):
                raise ValueError("Unsupported SQL INSERT at line "+str(line_no))
            continue
        if line.startswith("(") and line.endswith((",", ";")):
            values=split_tuple(line[:-1])
            if len(values)!=len(cols):raise ValueError("SQL row size mismatch")
            if active in wanted:yield active,dict(zip(cols,values))
            if line.endswith(";"):active=None
        elif line.endswith(";"):active=None
        else:raise ValueError("Unsupported SQL row layout")

def raw_value(s):
    if s=="NULL":return None
    if s.startswith("'") and s.endswith("'"):
        return s[1:-1].replace("\\'","'")
    return s

def digest(path):
    hashval=hashlib.sha256()
    with path.open("rb") as f:
        for block in iter(lambda:f.read(1024*1024),b""):hashval.update(block)
    return hashval.hexdigest()

def work(source,sif_zip,out):
    src=defaultdict(list);target=defaultdict(list)
    with source.open(encoding="utf-8") as stream:
        for _,r in stream_rows(stream,{"factures"}):
            key=(raw_value(r["tipus"]),raw_value(r["any"]),raw_value(r["ordre"]))
            src[key].append({"source_id":raw_value(r["id"]),"amount":raw_value(r["import"]),
                             "issuer":raw_value(r.get("entitat","NULL")),
                             "source_number":raw_value(r.get("num","NULL")),
                             "e_fact":raw_value(r.get("E_FACT","NULL"))})
    with zipfile.ZipFile(sif_zip) as z:
        paths=[name for name in z.namelist() if name.endswith(".sql")]
        if len(paths)!=1:raise ValueError("Expected one SIF SQL file")
        with z.open(paths[0]) as stream:
            for _,r in stream_rows(stream,{"factura"}):
                key=(raw_value(r["TIPUS_SERIE"]),raw_value(r["ANY_FACT"]),raw_value(r["NUM_SEQ"]))
                target[key].append({"uuid":raw_value(r["UUID_FACTURA"]),
                                    "amount":raw_value(r["TOTAL"]),
                                    "status":raw_value(r["ESTAT_FACTURA"]),
                                    "aeat":raw_value(r["ESTAT_AEAT"])})
    if len(src)<60000 or len(target)<60000:
        raise ValueError("Incomplete historic export: unexpectedly few invoice keys")
    out.mkdir(parents=True,exist_ok=True)
    only=sorted(set(src)-set(target))
    conflicts=[]
    with (out/"UC011_missing_documents_REVIEW_ONLY.csv").open("w",newline="",encoding="utf-8") as f:
        writer=csv.writer(f)
        writer.writerow(["series","year","order","source_id","source_number","issuer","amount","reason","execute"])
        for key in only:
            for rec in src[key]:
                reason="RECTIFICATION_PARENT_AND_ORIGINAL_REQUIRED" if key[0]=="R" else "HISTORIC_COVERAGE_AND_PAYER_REQUIRED"
                if len(src[key])>1:reason="DUPLICATE_LEGACY_DOCUMENT_IDENTITY"
                writer.writerow([*key,rec["source_id"],rec["source_number"],rec["issuer"],rec["amount"],reason,"NO"])
    for key in sorted(set(src)&set(target)):
        a,b=src[key],target[key]
        if len(a)!=1 or len(b)!=1:
            conflicts.append((*key,"DUPLICATE_DOCUMENT_KEY",len(a),len(b)))
        else:
            try:
                if Decimal(str(a[0]["amount"]))!=Decimal(str(b[0]["amount"])):
                    conflicts.append((*key,"AMOUNT_DIFFERENCE",1,1))
            except InvalidOperation:
                conflicts.append((*key,"INVALID_MONEY_AMOUNT",len(a),len(b)))
    with (out/"UC011_conflicting_documents_REVIEW_ONLY.csv").open("w",newline="",encoding="utf-8") as f:
        writer=csv.writer(f)
        writer.writerow(["series","year","order","reason","legacy_rows","sif_rows"]);writer.writerows(conflicts)
    result={
      "status":"REVIEW_ONLY_NOT_IMPORTABLE",
      "source_sha256":digest(source),"sif_sha256":digest(sif_zip),
      "legacy_rows":sum(len(x) for x in src.values()),
      "sif_rows":sum(len(x) for x in target.values()),
      "only_legacy_keys":len(only),"only_sif_keys":len(set(target)-set(src)),
      "intersection_keys":len(set(src)&set(target)),
      "conflicts":len(conflicts),
      "only_legacy_by_series":dict(Counter(key[0] for key in only)),
      "never_copy_invoice_payment_hash_aeat":True
    }
    (out/"UC011_review_summary.json").write_text(json.dumps(result,indent=2,ensure_ascii=False)+"\n")
    return result

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--legacy-gestio",type=Path,required=True)
    p.add_argument("--sif-dump-zip",type=Path,required=True)
    p.add_argument("--out-private",type=Path,required=True)
    p.add_argument("--confirm-private-output",action="store_true")
    args=p.parse_args()
    if not args.confirm_private_output:
        p.error("Review outputs contain fiscal identities; require private-output confirmation")
    if Path(__file__).resolve().parent in args.out_private.resolve().parents:
        p.error("Never write private UC011 CSV inside the repository")
    baseline=json.loads((Path(__file__).resolve().parents[1]/"source_snapshots_2026_10_29.json").read_text())["sources"]
    if digest(args.legacy_gestio)!=baseline["legacy_gestio"]["sha256"] or digest(args.sif_dump_zip)!=baseline["sif_dev"]["sha256"]:
        p.error("Source SHA drift: use newly reviewed dumps, not an implicit backfill")
    try:
        print(json.dumps(work(args.legacy_gestio,args.sif_dump_zip,args.out_private),ensure_ascii=False))
        return 0
    except (ValueError,OSError,zipfile.BadZipFile) as exc:
        print("NO-GO "+str(exc),file=sys.stderr)
        return 2

if __name__=="__main__":
    raise SystemExit(main())
