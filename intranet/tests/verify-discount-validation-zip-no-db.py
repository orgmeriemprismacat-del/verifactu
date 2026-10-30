#!/usr/bin/env python3
"""Synthetic tests of the independent Intranet discount ZIP transfer verifier."""
from __future__ import annotations
import hashlib
import importlib.util
import json
from pathlib import Path
import stat
import tempfile
import zipfile

ROOT=Path(__file__).resolve().parents[2]
PATH=ROOT/"intranet/scripts/verify-discount-validation-dev.py"
spec=importlib.util.spec_from_file_location("discount_zip_verifier",PATH)
assert spec and spec.loader
verifier=importlib.util.module_from_spec(spec)
spec.loader.exec_module(verifier)
POLICY=json.loads((ROOT/"intranet/config/dev-discount-validation-release.json").read_text("utf-8"))
SHA="a"*40
STAMP=(1980,1,1,0,0,0)

def digest(b:bytes)->str:
 return hashlib.sha256(b).hexdigest()

def fixture():
 members={}
 rows=[]
 transfer=[]
 for group in POLICY["components"]:
  for item in group["files"]:
   dest="intra-dev/htdocs/"+item
   body=b"<?php // test\n" if item.endswith(".php") else b"// test javascript\n"
   members[dest]=body
   row={"source":"intranet/"+item,"destination":dest,"sha256":digest(body),"bytes":len(body)}
   rows.append(row)
   transfer.append({"sourceInBundle":dest,"relativePathUnderIntranetDocumentRoot":item,
                    "sha256":digest(body),"bytes":len(body),"backupExistingFirst":True,
                    "verifyRemoteBytesAfterCopy":True,"uploadAuthorized":False})
 assert len(rows)==35
 release={"schemaVersion":1,"scope":"MINIMAL_INTRA_DEV_DISCOUNT_OVERLAY",
          "sourceCommit":SHA,"files":rows,
          "externalDependencyPins":[{"source":p,"sha256":digest(p.encode())}
                                    for p in POLICY["externalSourcePaths"]],
          "phpLinted":31,"jsChecked":4,"readyToActivate":False,
          "deploymentAuthorized":False,"documentRootConfirmed":False,
          "publicOrigin":"https://intranet-dev.prisma.cat",
          "applicationPath":"/",
          "preproductionOrigin":"https://intranet-pre.prisma.cat",
          "preproductionApplicationPath":"/",
          "expectedIntranetDatabase":"intra_dev",
          "cookieIsolationVerified":False,
          "requiresExistingAuthenticatedIntranet":True,
          "requiredStandaloneLoginIncluded":False,"databaseMigrationsApplied":False,
          "hostingValidated":False,"deployablePayloadPrefix":"intra-dev/htdocs/"}
 plan={"schemaVersion":1,"scope":"EXISTING_INTRANET_AUTHENTICATED_OVERLAY_ONLY",
       "sourceCommit":SHA,"targetHost":"intranet-dev.prisma.cat",
       "publicOrigin":"https://intranet-dev.prisma.cat",
       "applicationPath":"/",
       "preproductionOrigin":"https://intranet-pre.prisma.cat",
          "preproductionApplicationPath":"/",
       "expectedIntranetDatabase":"intra_dev",
       "cookieIsolationVerified":False,
       "documentRoot":None,
       "physicalHostConfirmed":False,"deploymentAuthorized":False,
       "activationAuthorized":False,"files":transfer}
 members["release-manifest.json"]=json.dumps(release).encode()
 members["transfer-plan.json"]=json.dumps(plan).encode()
 members["LLEGIU-NO-GO.md"]=b"NO-GO: Only intra-dev/htdocs/ holds transfer code.\n"
 return members

def create(folder,members,*,extra=False):
 folder.mkdir()
 name=folder/"intra-dev-discounts.zip"
 with zipfile.ZipFile(name,"w",compression=zipfile.ZIP_DEFLATED) as z:
  for key in sorted(members):
   item=zipfile.ZipInfo(key,STAMP)
   item.create_system=3
   item.external_attr=(stat.S_IFREG|0o644)<<16
   item.compress_type=zipfile.ZIP_DEFLATED
   z.writestr(item,members[key])
  if extra:
   item=zipfile.ZipInfo("intra-dev/htdocs/secret.php",STAMP)
   item.create_system=3
   item.external_attr=(stat.S_IFREG|0o644)<<16
   item.compress_type=zipfile.ZIP_DEFLATED
   z.writestr(item,b"<?php echo 1;")
 name.with_name(name.name+".sha256").write_text(digest(name.read_bytes())+
     "  "+name.name+"\n",encoding="ascii")
 return name

def expect(archive,valid):
 accepted=True
 try: verifier.verify(archive,SHA)
 except (ValueError,OSError,zipfile.BadZipFile):
  accepted=False
 assert accepted is valid,("unexpected result",archive,valid)

def main():
 cases=0
 with tempfile.TemporaryDirectory(prefix="prisma-intra-discount-zip-") as temp:
  root=Path(temp)
  valid=fixture()
  archive=create(root/"valid",valid)
  expect(archive,True);cases+=1

  changed=dict(valid)
  plan=json.loads(changed["transfer-plan.json"])
  plan["files"][0]["relativePathUnderIntranetDocumentRoot"]="other.php"
  changed["transfer-plan.json"]=json.dumps(plan).encode()
  expect(create(root/"redirected-ftp",changed),False);cases+=1

  changed=dict(valid)
  plan=json.loads(changed["transfer-plan.json"])
  plan["applicationPath"]="/intranet-dev/"
  changed["transfer-plan.json"]=json.dumps(plan).encode()
  expect(create(root/"old-shared-host-path",changed),False);cases+=1

  changed=dict(valid)
  plan=json.loads(changed["transfer-plan.json"])
  plan["targetHost"]="intranet-pre.prisma.cat"
  changed["transfer-plan.json"]=json.dumps(plan).encode()
  expect(create(root/"pre-host-in-dev-plan",changed),False);cases+=1

  changed=dict(valid)
  plan=json.loads(changed["transfer-plan.json"])
  plan["publicOrigin"]="https://intranet-pre.prisma.cat"
  changed["transfer-plan.json"]=json.dumps(plan).encode()
  expect(create(root/"pre-origin-instead-of-dev",changed),False);cases+=1

  changed=dict(valid)
  release=json.loads(changed["release-manifest.json"])
  release["cookieIsolationVerified"]=True
  changed["release-manifest.json"]=json.dumps(release).encode()
  expect(create(root/"faked-cookie-verification",changed),False);cases+=1

  changed=dict(valid)
  release=json.loads(changed["release-manifest.json"])
  release["readyToActivate"]=True
  changed["release-manifest.json"]=json.dumps(release).encode()
  expect(create(root/"activation",changed),False);cases+=1

  changed=dict(valid)
  first=next(s for s in changed if s.startswith("intra-dev/htdocs/"))
  changed[first]=b"tampered"
  expect(create(root/"tampered",changed),False);cases+=1

  changed=dict(valid)
  changed["intra-dev/htdocs/.env"]=b"secret"
  expect(create(root/"secret-file",changed),False);cases+=1

  expect(create(root/"extra-file",valid,extra=True),False);cases+=1

  changed=dict(valid)
  release=json.loads(changed["release-manifest.json"])
  release["phpLinted"]=0
  changed["release-manifest.json"]=json.dumps(release).encode()
  expect(create(root/"fake-php-report",changed),False);cases+=1

  sidecar=archive.with_name(archive.name+".sha256")
  sidecar.write_text("0"*64+"  "+archive.name+"\n",encoding="ascii")
  expect(archive,False);cases+=1
 print(json.dumps({"ok":True,"cases":cases,"scope":"SYNTHETIC_NO_FTPS_NO_DATABASE"}))

if __name__=="__main__":
 main()
