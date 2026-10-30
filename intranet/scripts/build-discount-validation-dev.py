#!/usr/bin/env python3
"""Build an OFFLINE INTRA discount validation overlay; never deploy or activate."""
from __future__ import annotations
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import stat
import subprocess
import sys
import tempfile
import zipfile

ROOT=Path(__file__).resolve().parents[2]
CONFIG="intranet/config/dev-discount-validation-release.json"
STAMP=(1980,1,1,0,0,0)
REQUIRED={
 "UC019_USOC_SECRETARIA":{"alumnes-validar-descomptes.php","ajax/alumnes/sendMsgValidatCurosDescomptes.php","js/uc019-secretaria.js"},
 "UC116_DOCUMENTARY_SECRETARIA":{"uc116-justificants.php","ajax/uc116-justificants.php","js/uc116-secretaria.js"},
 "UC020B_SENSITIVE_DISCOUNT_PROJECT":{"validar-descomptes-sensibles.php","ajax/alumnes/projectSensitiveDiscountPrice.php","js/uc020b-price-projection.js"},
 "INTRANET_SHARED_AUTH_DB":{"inc/comprovarSessio.php","ConnexioIntranet.php","ConnexioWeb.php","IntranetIdentityEnvironment.php"}
}

def no(reason):
 raise RuntimeError("INTRA_DEV_DISCOUNT_NO_GO: "+reason)

def run(argv):
 try:
  p=subprocess.run(argv,cwd=ROOT,capture_output=True,text=True,timeout=120,check=False)
 except (OSError,subprocess.TimeoutExpired) as e:
  no("local tool unavailable "+argv[0]+": "+type(e).__name__)
 if p.returncode:
  no("local check failed "+argv[0]+": "+(p.stderr or p.stdout)[-650:])
 return p.stdout.strip()

def safe(s):
 return (isinstance(s,str) and bool(s) and not s.startswith("/") and
         "\\" not in s and ":" not in s and "\0" not in s and
         all(p not in ("",".","..") for p in s.split("/")))

def tree():
 try:
  b=subprocess.run(["git","ls-tree","-r","-z","HEAD"],cwd=ROOT,
                   capture_output=True,timeout=90,check=True).stdout
 except (OSError,subprocess.CalledProcessError,subprocess.TimeoutExpired):
  no("cannot read Git tree")
 out={}
 for row in b.split(b"\0"):
  if not row: continue
  head,sep,name=row.partition(b"\t")
  if not sep: no("malformed Git entry")
  parts=head.decode("ascii").split(" ")
  key=name.decode("utf-8")
  if len(parts)!=3 or not safe(key) or key in out: no("unsafe Git entry")
  out[key]=parts
 return out

def pinned(name,git):
 if not safe(name) or name not in git: no("uncommitted source "+str(name))
 mode,kind,expected=git[name]
 if mode not in ("100644","100755") or kind!="blob" or not re.fullmatch("[a-f0-9]{40}",expected):
  no("non-regular Git source "+name)
 path=ROOT
 for component in name.split("/"):
  path=path/component
  if path.is_symlink(): no("symlink in source "+name)
 if not path.is_file(): no("missing file "+name)
 b=path.read_bytes()
 sha=hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
 if sha!=expected: no("source changed despite Git status "+name)
 return b

def verify(archive,hashes):
 with zipfile.ZipFile(archive) as z:
  names=z.namelist()
  if names!=sorted(hashes) or len(names)!=len(set(names)): no("ZIP file list mismatch")
  for i in z.infolist():
   mode=i.external_attr>>16
   if (not safe(i.filename) or i.date_time!=STAMP or i.is_dir() or
       i.compress_type!=zipfile.ZIP_DEFLATED or not stat.S_ISREG(mode) or
       mode&0o777!=0o644): no("unsafe ZIP entry")
   if hashlib.sha256(z.read(i)).hexdigest()!=hashes[i.filename]: no("ZIP SHA mismatch")

def main():
 a=argparse.ArgumentParser()
 a.add_argument("--output",required=True)
 a.add_argument("--expect-source-commit",required=True)
 args=a.parse_args()
 output=Path(args.output).absolute()
 sha=run(["git","rev-parse","HEAD"])
 if sha!=args.expect_source_commit or not re.fullmatch("[a-f0-9]{40}",sha):
  no("wrong source commit")
 if run(["git","status","--porcelain","--untracked-files=all"]): no("dirty checkout")
 if output.exists() or output.is_symlink(): no("output exists")
 try: inside=output.relative_to(ROOT)
 except ValueError: inside=None
 if inside is not None and (not inside.parts or inside.parts[0]!=".codex-temp"):
  no("output inside source tree outside ignored .codex-temp")
 git=tree()
 config=json.loads(pinned(CONFIG,git))
 if (config.get("schemaVersion")!=1 or config.get("package")!="INTRA_DEV_DISCOUNT_VALIDATION_OVERLAY"
     or config.get("environment")!="development" or config.get("includesFullIntranet") is not False
     or config.get("requiresExistingLoginAndSession") is not True
     or config.get("publicOrigin")!="https://intranet-dev.prisma.cat"
     or config.get("applicationPath")!="/"
     or config.get("preproductionOrigin")!="https://intranet-pre.prisma.cat"
     or config.get("preproductionApplicationPath")!="/"
     or config.get("expectedIntranetDatabase")!="intra_dev"
     or config.get("physicalDocumentRootConfirmed") is not False
     or config.get("cookieIsolationVerified") is not False
     or any(config.get(x) is not False for x in ("deploymentAuthorized","activationAuthorized","databaseMigrationAuthorized"))):
  no("unsafe package policy")
 groups=config.get("components")
 external=config.get("externalSourcePaths")
 if not isinstance(groups,list) or not isinstance(external,list): no("missing component lists")
 seen=set()
 ids=set()
 files=[]
 for g in groups:
  if not isinstance(g,dict) or g.get("id") not in REQUIRED or g["id"] in ids:
   no("unexpected component")
  ids.add(g["id"])
  paths=g.get("files")
  if not isinstance(paths,list) or not REQUIRED[g["id"]].issubset(set(paths)):
   no("mandatory component omitted")
  for relative in paths:
   if (not safe(relative) or relative in seen or not relative.endswith((".php",".js"))
       or relative.startswith(("config/","database/","tests/","scripts/"))):
    no("unsafe or duplicate file "+str(relative))
   seen.add(relative)
   files.append(("intranet/"+relative,"intra-dev/htdocs/"+relative))
 if ids!=set(REQUIRED) or len(files)!=35: no("wrong minimal inventory")
 run([os.getenv("NODE_BINARY","node"),str(ROOT/"intranet/tests/uc116-separate-domain-relative-routes-no-db.cjs")])
 if (len(external)!=8 or len(set(external))!=8 or
     any(not safe(p) or not p.endswith(".php") or
         not p.startswith(("sif/public/api/","web/ajax/")) for p in external)):
  no("unsafe external dependency list")
 if len({dest.lower() for _,dest in files})!=len(files): no("Windows case collision")
 output.parent.mkdir(parents=True,exist_ok=True)
 stage=Path(tempfile.mkdtemp(prefix="."+output.name+".building-",dir=output.parent))
 published=False
 try:
  bundle=stage/"bundle"
  bundle.mkdir()
  rows=[]
  hashes={}
  for source,dest in files:
   body=pinned(source,git)
   target=bundle/dest
   target.parent.mkdir(parents=True,exist_ok=True)
   target.write_bytes(body)
   digest=hashlib.sha256(body).hexdigest()
   rows.append({"source":source,"destination":dest,"sha256":digest,"bytes":len(body)})
   hashes[dest]=digest
  references=[{"source":p,"sha256":hashlib.sha256(pinned(p,git)).hexdigest()} for p in external]
  php=js=0
  for row in rows:
   filename=str(bundle/row["destination"])
   if filename.endswith(".php"):
    run([os.getenv("PHP_BINARY","php"),"-l",filename]);php+=1
   else:
    run([os.getenv("NODE_BINARY","node"),"--check",filename]);js+=1
  if php!=31 or js!=4: no("not all source syntax checked")
  release={"schemaVersion":1,"scope":"MINIMAL_INTRA_DEV_DISCOUNT_OVERLAY",
   "sourceCommit":sha,"files":rows,"externalDependencyPins":references,
   "phpLinted":php,"jsChecked":js,"readyToActivate":False,
   "deploymentAuthorized":False,"documentRootConfirmed":False,
   "requiresExistingAuthenticatedIntranet":True,
   "otherPackagesMustUseCompatibleSourceCommit":True,
   "databaseMigrationsApplied":False,"hostingValidated":False,
   "deployablePayloadPrefix":"intra-dev/htdocs/",
   "requiredStandaloneLoginIncluded":False,
   "publicOrigin":config["publicOrigin"],
   "applicationPath":config["applicationPath"],
   "expectedIntranetDatabase":config["expectedIntranetDatabase"],
   "preproductionOrigin":config["preproductionOrigin"],
   "preproductionApplicationPath":config["preproductionApplicationPath"],
   "cookieIsolationVerified":False,
   "requiredAuthorizations":["INTRA_SESSION_RECHECK","UC019","UC116","UC020B"]}
  readme=("# INTRA DEV — Descomptes NO-GO\n\n"
   "URL app DEV: https://intranet-dev.prisma.cat/\n"
   "PRE independent: https://intranet-pre.prisma.cat/ (MAI barrejar dominis).\n"
   "Ruta fisica FTP i aillament cookies/sessions per verificar abans de transferir.\n"
   "Overlay UC019/UC116/UC020b, no una Intranet completa.\n"
   "Requereix login i sessio existents, bases intra_dev/web_dev/sif_dev,\n"
   "permisos i configuracio HMAC privats, mateixa versio compatible WEB/SIF.\n"
   "Per PUJAR a DEV: confirmar host/DocumentRoot, login, backups i esquema.\n"
   "Desplegar amb els flags OFF; comprovar GET/POST i seguretat en DEV.\n"
   "Despres configurar permisos/HMAC i activar gates DEV de manera controlada\n"
   "per fer proves E2E sintetiques. No activar Redsys real ni entorn PROD.\n"
   "Només els fitxers intra-dev/htdocs/ son candidats a transferencia;\n"
   "no copiar els manifests de suport al DocumentRoot ni fer FTP destructiu.\n")
  # Each entry is directly transferable relative to the VERIFIED existing
  # Intranet DocumentRoot. Never guess the host's absolute filesystem path.
  transfer={"schemaVersion":1,"scope":"EXISTING_INTRANET_AUTHENTICATED_OVERLAY_ONLY",
   "sourceCommit":sha,"targetHost":"intranet-dev.prisma.cat",
   "publicOrigin":config["publicOrigin"],
   "applicationPath":config["applicationPath"],
   "preproductionOrigin":config["preproductionOrigin"],
   "preproductionApplicationPath":config["preproductionApplicationPath"],
   "expectedIntranetDatabase":"intra_dev",
   "cookieIsolationVerified":False,
   "documentRoot":None,
   "physicalHostConfirmed":False,"deploymentAuthorized":False,
   "activationAuthorized":False,"files":[{
    "sourceInBundle":row["destination"],
    "relativePathUnderIntranetDocumentRoot":row["destination"].removeprefix("intra-dev/htdocs/"),
    "sha256":row["sha256"],"bytes":row["bytes"],
    "backupExistingFirst":True,"verifyRemoteBytesAfterCopy":True,
    "uploadAuthorized":False
   } for row in rows]}
  for name,b in (("release-manifest.json",json.dumps(release,indent=2).encode()+b"\n"),
                 ("transfer-plan.json",json.dumps(transfer,indent=2).encode()+b"\n"),
                 ("LLEGIU-NO-GO.md",readme.encode())):
   (bundle/name).write_bytes(b)
   hashes[name]=hashlib.sha256(b).hexdigest()
  archive=stage/"intra-dev-discounts.zip"
  with zipfile.ZipFile(archive,"w",compression=zipfile.ZIP_DEFLATED,compresslevel=9,allowZip64=True) as z:
   for name in sorted(hashes):
    body=(bundle/name).read_bytes()
    if hashlib.sha256(body).hexdigest()!=hashes[name]: no("payload changed during build")
    item=zipfile.ZipInfo(name,STAMP)
    item.create_system=3
    item.external_attr=(stat.S_IFREG|0o644)<<16
    item.compress_type=zipfile.ZIP_DEFLATED
    z.writestr(item,body,compress_type=zipfile.ZIP_DEFLATED,compresslevel=9)
  verify(archive,hashes)
  checksum=hashlib.sha256(archive.read_bytes()).hexdigest()
  (stage/"intra-dev-discounts.zip.sha256").write_text(checksum+"  intra-dev-discounts.zip\n",encoding="ascii")
  # Independent parser checks the completed artifact and transfer ledger,
  # not just the in-process hashes used to create the archive.
  verification=json.loads(run([sys.executable,str(ROOT/"intranet/scripts/verify-discount-validation-dev.py"),
     str(archive),"--expect-source-commit",sha]))
  if verification.get("ok") is not True or verification.get("files")!=35:
   no("independent ZIP verifier did not attest all Intranet discount sources")
  (stage/"build-evidence.json").write_text(json.dumps({
   "scope":"OFFLINE_NO_HOSTING_OR_DATABASE","sourceCommit":sha,
   "files":len(rows),"phpLinted":php,"javascriptChecked":js,
   "zipSha256":checksum,"independentZipVerified":True,
   "transferPlanIncluded":True,
   "zipContentsAreDirectlyTransferable":True,
   "readyToActivate":False,"deploymentAuthorized":False,
   "migrationsExecuted":False,"paymentsExecuted":False},indent=2)+"\n")
  if run(["git","rev-parse","HEAD"])!=sha or run(["git","status","--porcelain","--untracked-files=all"]):
   no("checkout changed during build")
  if output.exists(): no("destination appeared during build")
  stage.rename(output)
  published=True
  print(json.dumps({"ok":True,"output":str(output),"files":len(rows),"sha256":checksum,
                    "readyToActivate":False,"hostingValidated":False}))
 finally:
  if not published: shutil.rmtree(stage)

if __name__=="__main__":
 try: main()
 except (RuntimeError,OSError,ValueError,zipfile.BadZipFile) as exc:
  print(str(exc),file=sys.stderr)
  sys.exit(1)
