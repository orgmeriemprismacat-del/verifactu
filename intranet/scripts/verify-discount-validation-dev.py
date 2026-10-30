#!/usr/bin/env python3
"""Independently verify an offline INTRA-DEV discount-module deployment ZIP.
This does not contact any host or authorize FTP, credentials, DDL or payments.
"""
from __future__ import annotations
import argparse
import hashlib
import json
from pathlib import Path
import re
import stat
import sys
import zipfile

STAMP = (1980, 1, 1, 0, 0, 0)
SUPPORT = {"release-manifest.json", "transfer-plan.json", "LLEGIU-NO-GO.md"}
ENTRYPOINTS = {
    "alumnes-validar-descomptes.php",
    "ajax/alumnes/sendMsgValidatCurosDescomptes.php",
    "uc116-justificants.php", "ajax/uc116-justificants.php",
    "validar-descomptes-sensibles.php",
    "ajax/alumnes/manageSensitiveDiscountEvidence.php",
    "ajax/alumnes/projectSensitiveDiscountPrice.php",
    "ajax/alumnes/requestSensitiveDiscountCase.php",
}
SHA40 = re.compile(r"^[a-f0-9]{40}$")
SHA64 = re.compile(r"^[a-f0-9]{64}$")

def reject(reason: str) -> None:
    raise ValueError("INTRA_DEV_DISCOUNT_ZIP_NO_GO: " + reason)

def safe(p: object) -> bool:
    return (isinstance(p,str) and bool(p) and not p.startswith("/")
        and "\0" not in p and "\\" not in p and ":" not in p
        and all(x not in ("",".","..") for x in p.split("/")))

def digest(path: Path) -> str:
    h=hashlib.sha256()
    with path.open("rb") as f:
        for piece in iter(lambda:f.read(1024*1024),b""):
            h.update(piece)
    return h.hexdigest()

def verify(archive: Path, expected_commit: str) -> dict:
    if not SHA40.fullmatch(expected_commit):
        reject("invalid source commit argument")
    if not archive.is_file() or archive.is_symlink() or archive.suffix!=".zip":
        reject("missing regular ZIP")
    sidecar=archive.with_name(archive.name+".sha256")
    if not sidecar.is_file() or sidecar.is_symlink():
        reject("missing .sha256 sidecar")
    checksum=digest(archive)
    if sidecar.read_text("ascii") != checksum+"  "+archive.name+"\n":
        reject("sidecar SHA does not match ZIP")
    with zipfile.ZipFile(archive) as z:
        infos=z.infolist()
        names=[x.filename for x in infos]
        if not names or names!=sorted(names) or len(set(names))!=len(names) or len(set(n.lower() for n in names))!=len(names):
            reject("ZIP filenames duplicate, case-colliding or unordered")
        if not all(safe(n) for n in names):
            reject("unsafe ZIP member path")
        for entry in infos:
            mode=entry.external_attr>>16
            if (entry.is_dir() or entry.date_time!=STAMP
                or entry.compress_type!=zipfile.ZIP_DEFLATED
                or entry.create_system!=3
                or not stat.S_ISREG(mode)
                or mode&0o777!=0o644 or entry.flag_bits&0x1
                or entry.file_size>4*1024*1024):
                reject("unsafe ZIP metadata: "+entry.filename)
        try:
            release=json.loads(z.read("release-manifest.json"))
            plan=json.loads(z.read("transfer-plan.json"))
        except (ValueError, KeyError, UnicodeError) as e:
            reject("missing/invalid release or transfer plan: "+type(e).__name__)
        if (not isinstance(release,dict)
            or release.get("schemaVersion")!=1
            or release.get("scope")!="MINIMAL_INTRA_DEV_DISCOUNT_OVERLAY"
            or release.get("sourceCommit")!=expected_commit
            or release.get("deployablePayloadPrefix")!="intra-dev/htdocs/"
            or release.get("readyToActivate") is not False
            or release.get("deploymentAuthorized") is not False
            or release.get("documentRootConfirmed") is not False
            or release.get("publicOrigin")!="https://intranet-dev.prisma.cat"
            or release.get("applicationPath")!="/"
            or release.get("preproductionOrigin")!="https://intranet-pre.prisma.cat"
            or release.get("preproductionApplicationPath")!="/"
            or release.get("expectedIntranetDatabase")!="intra_dev"
            or release.get("cookieIsolationVerified") is not False
            or release.get("requiresExistingAuthenticatedIntranet") is not True
            or release.get("requiredStandaloneLoginIncluded") is not False
            or release.get("databaseMigrationsApplied") is not False
            or release.get("hostingValidated") is not False
            or release.get("phpLinted")!=31
            or release.get("jsChecked")!=4):
            reject("release metadata does not enforce INTRA-only NO-GO")
        sources=release.get("files")
        pins=release.get("externalDependencyPins")
        if not isinstance(sources,list) or len(sources)!=35 or not isinstance(pins,list) or len(pins)!=8:
            reject("missing staged files or WEB/SIF pins")
        if len(set(x.get("source") for x in pins if isinstance(x,dict)))!=8 or any(
            not isinstance(x,dict) or not safe(x.get("source"))
            or not x["source"].endswith(".php")
            or not x["source"].startswith(("sif/public/api/","web/ajax/"))
            or not SHA64.fullmatch(str(x.get("sha256",""))) for x in pins):
            reject("untrusted WEB/SIF dependency list")
        required={x for x in ENTRYPOINTS}
        found=set()
        hashes={}
        expected_rows=[]
        for item in sources:
            if not isinstance(item,dict):
                reject("malformed release file")
            source=item.get("source")
            dest=item.get("destination")
            sha=item.get("sha256")
            size=item.get("bytes")
            if (not safe(source) or not safe(dest)
                or not dest.startswith("intra-dev/htdocs/")
                or source!="intranet/"+dest.removeprefix("intra-dev/htdocs/")
                or not dest.endswith((".php",".js"))
                or not SHA64.fullmatch(str(sha))
                or type(size) is not int or size<1
                or dest in hashes or dest not in names):
                reject("unexpected Intranet path, checksum or size")
            relative=dest.removeprefix("intra-dev/htdocs/")
            if (relative.startswith(("config/","database/","scripts/","tests/"))
                or not safe(relative)):
                reject("unapproved source placement")
            hashes[dest]=sha
            found.add(relative)
            if z.getinfo(dest).file_size!=size:
                reject("staged byte count mismatch")
            expected_rows.append({
                "sourceInBundle":dest,
                "relativePathUnderIntranetDocumentRoot":relative,
                "sha256":sha,"bytes":size,
                "backupExistingFirst":True,
                "verifyRemoteBytesAfterCopy":True,
                "uploadAuthorized":False
            })
        if not required.issubset(found):
            reject("missing discount entrypoints")
        if sum(x.endswith(".php") for x in found)!=31 or sum(x.endswith(".js") for x in found)!=4:
            reject("PHP/JS coverage mismatch")
        if set(names)!=set(hashes)|SUPPORT:
            reject("unlisted ZIP member")
        if (not isinstance(plan,dict)
            or plan.get("schemaVersion")!=1
            or plan.get("scope")!="EXISTING_INTRANET_AUTHENTICATED_OVERLAY_ONLY"
            or plan.get("sourceCommit")!=expected_commit
            or plan.get("targetHost")!="intranet-dev.prisma.cat"
            or plan.get("publicOrigin")!="https://intranet-dev.prisma.cat"
            or plan.get("applicationPath")!="/"
            or plan.get("preproductionOrigin")!="https://intranet-pre.prisma.cat"
            or plan.get("preproductionApplicationPath")!="/"
            or plan.get("expectedIntranetDatabase")!="intra_dev"
            or plan.get("cookieIsolationVerified") is not False
            or plan.get("documentRoot") is not None
            or plan.get("physicalHostConfirmed") is not False
            or plan.get("deploymentAuthorized") is not False
            or plan.get("activationAuthorized") is not False
            or plan.get("files")!=expected_rows):
            reject("FTPS transfer plan differs from actual payload")
        for name in names:
            with z.open(name) as source:
                h=hashlib.sha256()
                for chunk in iter(lambda:source.read(1024*1024),b""):
                    h.update(chunk)
                if name in hashes and h.hexdigest()!=hashes[name]:
                    reject("ZIP member SHA mismatch: "+name)
        # The two metadata files and human guide are not in the remote payload.
        guide=z.read("LLEGIU-NO-GO.md").decode("utf-8")
        if not ("NO-GO" in guide and "intra-dev/htdocs/" in guide):
            reject("deployment safety instructions missing")
    return {"ok":True,"sourceCommit":expected_commit,"files":len(sources),
            "zipSha256":checksum,"transferEntries":len(expected_rows),
            "scope":"OFFLINE_VERIFICATION_NO_HOSTING_OR_PAYMENT",
            "readyToActivate":False}

def main() -> int:
    p=argparse.ArgumentParser()
    p.add_argument("zip")
    p.add_argument("--expect-source-commit",required=True)
    args=p.parse_args()
    try:
        result=verify(Path(args.zip).absolute(),args.expect_source_commit)
    except (ValueError,OSError,zipfile.BadZipFile,RuntimeError) as e:
        print(str(e),file=sys.stderr)
        return 1
    print(json.dumps(result,sort_keys=True))
    return 0

if __name__=="__main__":
    sys.exit(main())
