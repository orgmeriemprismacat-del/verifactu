#!/usr/bin/env python3
"""Build one coherent, offline WEB / SIF(PAY) / INTRA-DEV code release.

Requires a complete clean Git checkout, local Node, PHP CLI and Python.
Never connects to a host, database, SMTP, Redsys, AEAT or FTP endpoint.
The output is NOT automatically authorized for upload or activation.
"""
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

ROOT = Path(__file__).resolve().parents[2]
STAMP = (1980, 1, 1, 0, 0, 0)
HOSTS = {
    "web": ("web-dev.zip", "web-dev.prisma.cat", "web-dev/htdocs/", False),
    "pay": ("sif-dev.zip", "pay-dev.prisma.cat", "pay-dev/htdocs/", True),
    "intra": ("intra-dev.zip", None, "intra-dev/htdocs/", False),
}


def fail(message: str) -> None:
    raise RuntimeError("THREE_DEV_FTPS_NO_GO: " + message)


def run(argv: list[str], *, timeout: int = 1200) -> str:
    try:
        proc = subprocess.run(argv, cwd=ROOT, text=True, capture_output=True,
                              timeout=timeout, check=False,
                              env={**os.environ, "SIF_ENV": "development"})
    except (OSError, subprocess.TimeoutExpired) as exc:
        fail("local build tool unavailable/time out " + argv[0] +
             " " + type(exc).__name__)
    if proc.returncode:
        fail("local command failed " + " ".join(argv[:3]) + ": " +
             (proc.stderr or proc.stdout)[-2000:])
    return proc.stdout.strip()


def sha_bytes(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def sha_file(filename: Path) -> str:
    h = hashlib.sha256()
    with filename.open("rb") as stream:
        for chunk in iter(lambda: stream.read(1024 * 1024), b""):
            h.update(chunk)
    return h.hexdigest()


def safe(path: object) -> bool:
    return (isinstance(path, str) and bool(path) and not path.startswith("/")
            and ":" not in path and "\\" not in path and "\0" not in path
            and all(x not in ("", ".", "..") for x in path.split("/")))


def read_staged(root: Path, relative: str) -> bytes:
    if not safe(relative) or root.is_symlink():
        fail("unsafe staged file")
    cursor = root
    for piece in relative.split("/"):
        cursor = cursor / piece
        if cursor.is_symlink():
            fail("symlink inside release payload " + relative)
    if not cursor.is_file():
        fail("release payload is missing " + relative)
    return cursor.read_bytes()


def load(path: Path) -> dict:
    if not path.is_file() or path.is_symlink():
        fail("required release inventory missing: " + str(path))
    value = json.loads(path.read_text("utf-8"))
    if not isinstance(value, dict):
        fail("invalid JSON release inventory")
    return value


def package_host(bundle: Path, rows: list[dict], dest: Path, manifest: dict,
                 prefix: str, kind: str) -> dict:
    accepted = {}
    source_by_dest = {x["destination"]: x["source"] for x in manifest["files"]}
    for row in rows:
        original = row.get("sourceInBundle")
        relative = row.get("relativePathUnderHostStagingRoot") if kind != "intra" else row.get("relativePathUnderIntranetDocumentRoot")
        if (not safe(original) or not safe(relative)
                or original != prefix + relative
                or row.get("uploadAuthorized") is not False
                or row.get("backupExistingFirst") is not True
                or row.get("verifyRemoteBytesAfterCopy") is not True):
            fail("invalid FTPS transfer ledger path or authorization")
        target = "htdocs/" + relative
        if target in accepted or not safe(target):
            fail("duplicate or unsafe remote target " + target)
        body = read_staged(bundle, original)
        digest = sha_bytes(body)
        if (digest != row.get("sha256")
                or type(row.get("bytes")) is not int
                or row["bytes"] != len(body)):
            fail("file size or SHA mismatch " + original)
        if kind == "intra":
            source = source_by_dest.get(original)
            if source != "intranet/" + relative:
                fail("invalid Intranet source attribution")
        else:
            source = row.get("source")
            expected_source = source_by_dest.get(original)
            if original in source_by_dest:
                if source != expected_source:
                    fail("source not pinned to original manifest " + original)
            elif source is not None:
                fail("generated PAY data unexpectedly claims a source")
        accepted[target] = {
            "path": target, "sourceInBundle": original, "source": source,
            "sha256": digest, "bytes": len(body),
        }
    if not accepted:
        fail("empty host archive " + kind)
    # No support manifests, SQL from the WEB offline folder or secrets are
    # included in these archives. Only the htdocs/ tree from the transfer plan.
    with zipfile.ZipFile(dest, "w", compression=zipfile.ZIP_DEFLATED,
                         compresslevel=9, allowZip64=True) as archive:
        for name in sorted(accepted):
            body = read_staged(bundle, accepted[name]["sourceInBundle"])
            if sha_bytes(body) != accepted[name]["sha256"]:
                fail("file changed during ZIP creation " + name)
            info = zipfile.ZipInfo(name, STAMP)
            info.create_system = 3
            info.external_attr = (stat.S_IFREG | 0o644) << 16
            info.compress_type = zipfile.ZIP_DEFLATED
            archive.writestr(info, body, compress_type=zipfile.ZIP_DEFLATED,
                             compresslevel=9)
    checksum = sha_file(dest)
    dest.with_name(dest.name + ".sha256").write_text(
        checksum + "  " + dest.name + "\n", encoding="ascii")
    return {"files": list(accepted.values()), "zipSha256": checksum}


def main() -> None:
    p = argparse.ArgumentParser()
    p.add_argument("--expect-source-commit", required=True)
    p.add_argument("--output", required=True)
    p.add_argument("--double-build", action="store_true")
    args = p.parse_args()
    head = run(["git", "rev-parse", "HEAD"])
    if not re.fullmatch(r"[a-f0-9]{40}", args.expect_source_commit) or head != args.expect_source_commit:
        fail("clean checkout HEAD does not equal pinned commit")
    if run(["git", "status", "--porcelain", "--untracked-files=all"]):
        fail("checkout is modified or contains untracked files")
    output = Path(args.output).resolve()
    if output.exists() or output.is_symlink():
        fail("release destination already exists")
    try:
        inside = output.relative_to(ROOT)
    except ValueError:
        inside = None
    if inside is not None and (not inside.parts or inside.parts[0] != ".codex-temp"):
        fail("output inside repo requires ignored .codex-temp")
    output.parent.mkdir(parents=True, exist_ok=True)
    stage = Path(tempfile.mkdtemp(prefix="." + output.name + ".building-",
                                 dir=output.parent))
    published = False
    try:
        source_web_pay = stage / ".source-web-pay"
        source_intra = stage / ".source-intra"
        web_pay_command = [
            os.getenv("NODE_BINARY", "node"),
            str(ROOT / "sif/scripts/package-web-pay-ftps-dev.cjs"),
            "--output=" + str(source_web_pay),
            "--expect-source-commit=" + head,
        ]
        if args.double_build:
            web_pay_command.append("--double-build")
        run(web_pay_command, timeout=1800)
        original_proof = load(source_web_pay / "build-evidence.json")
        if (original_proof.get("sourceCommit") != head
                or original_proof.get("readyToActivate") is not False
                or original_proof.get("hostingValidated") is not False
                or original_proof.get("codeDependenciesComplete") is not True):
            fail("WEB/PAY full builder did not confirm code-only status")
        web_bundle = source_web_pay / "bundle"
        web_release = load(web_bundle / "manifest.json")
        web_plan = load(web_bundle / "inventory/transfer-plan.json")
        if (web_release.get("sourceCommit") != head
                or web_release.get("readyToActivate") is not False
                or web_release.get("codeDependenciesComplete") is not True
                or web_plan.get("sourceCommit") != head
                or web_plan.get("deploymentAuthorized") is not False
                or web_plan.get("readyToActivate") is not False
                or web_plan.get("web", {}).get("documentRootPhysicallyConfirmed") is not False
                or web_plan.get("pay", {}).get("documentRootPhysicallyConfirmed") is not True):
            fail("WEB/PAY release identity or FTPS boundary is invalid")
        # The previous package verifier is mandatory. Do not trust a synthetic
        # JSON report as a substitute for checking the real combined ZIP.
        run([os.getenv("PYTHON_BINARY", sys.executable),
             str(ROOT / "sif/scripts/verify-web-pay-ftp-zip.py"),
             str(source_web_pay / "web-pay-dev.zip")], timeout=300)

        run([os.getenv("PYTHON_BINARY", sys.executable),
             str(ROOT / "intranet/scripts/build-discount-validation-dev.py"),
             "--output=" + str(source_intra),
             "--expect-source-commit=" + head], timeout=600)
        intra_proof = load(source_intra / "build-evidence.json")
        intra_bundle = source_intra / "bundle"
        intra_release = load(intra_bundle / "release-manifest.json")
        intra_plan = load(intra_bundle / "transfer-plan.json")
        if (intra_proof.get("sourceCommit") != head
                or intra_release.get("sourceCommit") != head
                or intra_plan.get("sourceCommit") != head
                or intra_release.get("readyToActivate") is not False
                or intra_plan.get("deploymentAuthorized") is not False
                or intra_plan.get("physicalHostConfirmed") is not False
                or intra_release.get("requiresExistingAuthenticatedIntranet") is not True
                or intra_release.get("phpLinted") != 31
                or intra_release.get("jsChecked") != 4):
            fail("INTRA discount source does not match release SHA and NO-GO")
        run([os.getenv("PYTHON_BINARY", sys.executable),
             str(ROOT / "intranet/scripts/verify-discount-validation-dev.py"),
             str(source_intra / "intra-dev-discounts.zip"),
             "--expect-source-commit=" + head], timeout=120)
        if args.double_build:
            repeated = stage / ".source-intra-repeat"
            run([os.getenv("PYTHON_BINARY", sys.executable),
                 str(ROOT / "intranet/scripts/build-discount-validation-dev.py"),
                 "--output=" + str(repeated),
                 "--expect-source-commit=" + head], timeout=600)
            if sha_file(source_intra / "intra-dev-discounts.zip") != sha_file(
                    repeated / "intra-dev-discounts.zip"):
                fail("independent INTRA builds yielded different ZIP SHA-256")
            shutil.rmtree(repeated)

        available = {}
        for item in web_release["files"]:
            if item.get("destination", "").startswith(("web-dev/htdocs/", "pay-dev/htdocs/")):
                available.setdefault(item["source"], set()).add(item["sha256"])
        pins = intra_release.get("externalDependencyPins")
        if not isinstance(pins, list) or len(pins) != 8:
            fail("INTRA lacks required WEB/PAY source pins")
        for item in pins:
            if available.get(item.get("source")) != {item.get("sha256")}:
                fail("mixed-source WEB/SIF/INTRA dependency " + str(item.get("source")))

        web_rows = [x for x in web_plan["files"] if x["host"] == "web-dev.prisma.cat"]
        pay_rows = [x for x in web_plan["files"] if x["host"] == "pay-dev.prisma.cat"]
        if (len(web_rows) != web_plan["web"]["files"]
                or len(pay_rows) != web_plan["pay"]["files"]
                or len(web_rows) + len(pay_rows) != web_plan["fileCount"]
                or len(intra_plan.get("files", [])) != 35):
            fail("source FTPS per-host inventory incomplete")
        by_host = {
            "web": package_host(web_bundle, web_rows, stage / "web-dev.zip",
                                web_release, HOSTS["web"][2], "web"),
            "pay": package_host(web_bundle, pay_rows, stage / "sif-dev.zip",
                                web_release, HOSTS["pay"][2], "pay"),
            "intra": package_host(intra_bundle, intra_plan["files"],
                                  stage / "intra-dev.zip",
                                  intra_release, HOSTS["intra"][2], "intra"),
        }
        packages = {}
        for kind, (filename, host, _, confirmed) in HOSTS.items():
            packages[kind] = {
                "archive": filename, "host": host,
                "remoteRootRelative": "htdocs",
                "documentRootPhysicallyConfirmed": confirmed,
                "deploymentAuthorized": False, "readyToActivate": False,
                **by_host[kind],
            }
        inventory = {
            "schemaVersion": 1, "scope": "THREE_DEV_FTPS_CODE_ONLY",
            "sourceCommit": head, "sourceTreeClean": True,
            "readyToActivate": False, "deploymentAuthorized": False,
            "migrationExecutionAuthorized": False,
            "paymentActivationAuthorized": False, "hostingValidated": False,
            "packages": packages, "intraExternalPins": pins,
        }
        (stage / "inventory.json").write_text(
            json.dumps(inventory, ensure_ascii=False, indent=2) + "\n",
            encoding="utf-8")
        (stage / "INSTRUCCIONS-FTPS-NO-GO.txt").write_text(
            "TRES PAQUETS DEV DE CODI — NO AUTOMATIC DEPLOY / NO-GO ACTIVACIO\n"
            "1. Verificar ZIP + SHA i manifest inventory.json abans de copiar.\n"
            "2. WEB: web-dev.zip conté htdocs/; confirmar root físic WEB abans del FTPS.\n"
            "3. SIF: sif-dev.zip conté htdocs/; PAY DEV root conegut htdocs/,\n"
            "   DocumentRoot únicament htdocs/public/. No exposar src/config/scripts.\n"
            "4. INTRA: intra-dev.zip conté NOMÉS 35 fitxers de validació sota\n"
            "   htdocs/ per a Intranet amb login existent, NO instal·lació nova.\n"
            "5. Fer backup dels fitxers existents; copiar només paths inventariats;\n"
            "   no sync destructiu, ni sobreescriure secrets/certificats/documents.\n"
            "6. Flags, permisos, HMAC, DB, FTP real i proves E2E de DEV són\n"
            "   passos posteriors i independents; cap DDL/factura/càrrec aquí.\n"
            "7. La validació de descomptes de Secretaria UC019/UC116/UC020b\n"
            "   és necessària per provar la compra amb descompte manual.\n"
            "AQUEST ZIP NO ACREDITA UN HOST INTRANET O WEB NI AUTORITZA ACTIVACIO.\n",
            encoding="utf-8")
        check = json.loads(run([
            os.getenv("PYTHON_BINARY", sys.executable),
            str(ROOT / "sif/scripts/verify-three-dev-ftps.py"),
            str(stage), "--expect-source-commit=" + head]))
        if check.get("ok") is not True or check.get("sourceCommit") != head:
            fail("independent three-ZIP verifier rejected the package")
        evidence = {
            "schemaVersion": 1, "sourceCommit": head,
            "scope": "ALL_THREE_CODE_ZIPS_OFFLINE_NOT_HOSTING",
            "originalWebPay": original_proof,
            "originalIntra": intra_proof,
            "threeZipVerification": check,
            "doubleBuildWebPay": args.double_build,
            "doubleBuildIntra": args.double_build,
            "codePackagesBuilt": True,
            "ftpTransferred": False, "dbMigrationExecuted": False,
            "paymentOrInvoiceExecuted": False, "readyToActivate": False,
        }
        (stage / "build-evidence.json").write_text(
            json.dumps(evidence, ensure_ascii=False, indent=2) + "\n",
            encoding="utf-8")
        # Keep original evidence but never include the redundant combined
        # release, code checkout copies or secrets in the final deliverable.
        shutil.rmtree(source_web_pay)
        shutil.rmtree(source_intra)
        if (run(["git", "rev-parse", "HEAD"]) != head
                or run(["git", "status", "--porcelain", "--untracked-files=all"])):
            fail("checkout changed during the release build")
        if output.exists():
            fail("destination appeared while building")
        stage.rename(output)
        published = True
        print(json.dumps({"ok": True, "path": str(output), "sourceCommit": head,
                          "filesByHost": check["filesByHost"],
                          "readyToActivate": False, "hostingValidated": False}))
    finally:
        if not published:
            shutil.rmtree(stage)


if __name__ == "__main__":
    try:
        main()
    except (ValueError, RuntimeError, OSError, KeyError, zipfile.BadZipFile) as error:
        print(str(error), file=sys.stderr)
        sys.exit(1)
