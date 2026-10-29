#!/usr/bin/env python3
"""Offline verification of three separate WEB/SIF/INTRA DEV FTPS code ZIPs.

No network, DB, payment, SMTP or deployment; SHA-256 proves integrity, not
cryptographic authenticity. Trust requires the reviewed Git commit/checkout.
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
SHA40 = re.compile(r"^[0-9a-f]{40}$")
SHA64 = re.compile(r"^[0-9a-f]{64}$")
HOSTS = {
    "web": ("web-dev.zip", "web-dev.prisma.cat", "web-dev/htdocs/", False),
    "pay": ("sif-dev.zip", "pay-dev.prisma.cat", "pay-dev/htdocs/", True),
    "intra": ("intra-dev.zip", None, "intra-dev/htdocs/", False),
}
MUST_EXIST = {
    "web": {"htdocs/index.php", "htdocs/.htaccess"},
    "pay": {"htdocs/public/api/redsys/callback.php",
            "htdocs/private/config/.htaccess",
            "htdocs/private/checkout-release/release-manifest.json"},
    "intra": {"htdocs/alumnes-validar-descomptes.php",
              "htdocs/uc116-justificants.php",
              "htdocs/validar-descomptes-sensibles.php",
              "htdocs/ajax/alumnes/sendMsgValidatCurosDescomptes.php",
              "htdocs/ajax/uc116-justificants.php",
              "htdocs/ajax/alumnes/projectSensitiveDiscountPrice.php"},
}


def fail(reason: str) -> None:
    raise ValueError("THREE_DEV_FTPS_NO_GO: " + reason)


def safe(path: object) -> bool:
    return (isinstance(path, str) and bool(path) and not path.startswith("/")
            and ":" not in path and "\\" not in path and "\0" not in path
            and all(x not in ("", ".", "..") for x in path.split("/")))


def sha_file(filename: Path) -> str:
    h = hashlib.sha256()
    with filename.open("rb") as f:
        for chunk in iter(lambda: f.read(1024 * 1024), b""):
            h.update(chunk)
    return h.hexdigest()


def verify(output: Path, expected_commit: str) -> dict:
    if not SHA40.fullmatch(expected_commit):
        fail("expected commit must be SHA-1 hex")
    if not output.is_dir() or output.is_symlink():
        fail("missing regular output directory")
    meta_path = output / "inventory.json"
    if not meta_path.is_file() or meta_path.is_symlink():
        fail("inventory.json missing")
    inventory = json.loads(meta_path.read_text("utf-8"))
    if (not isinstance(inventory, dict)
            or inventory.get("schemaVersion") != 1
            or inventory.get("scope") != "THREE_DEV_FTPS_CODE_ONLY"
            or inventory.get("sourceCommit") != expected_commit
            or inventory.get("deploymentAuthorized") is not False
            or inventory.get("readyToActivate") is not False
            or inventory.get("migrationExecutionAuthorized") is not False
            or inventory.get("paymentActivationAuthorized") is not False
            or inventory.get("hostingValidated") is not False
            or set(inventory.get("packages", {})) != set(HOSTS)):
        fail("untrusted release inventory or activation gate")
    available = {}
    totals = {}
    for key, (archive_name, hostname, source_prefix, confirmed) in HOSTS.items():
        pkg = inventory["packages"][key]
        if (not isinstance(pkg, dict) or pkg.get("archive") != archive_name
                or pkg.get("host") != hostname
                or pkg.get("documentRootPhysicallyConfirmed") is not confirmed
                or pkg.get("deploymentAuthorized") is not False
                or pkg.get("readyToActivate") is not False
                or pkg.get("remoteRootRelative") != "htdocs"
                or not isinstance(pkg.get("files"), list)
                or not pkg["files"]):
            fail("unsafe host mapping " + key)
        archive = output / archive_name
        sidecar = output / (archive_name + ".sha256")
        if (not archive.is_file() or archive.is_symlink()
                or not sidecar.is_file() or sidecar.is_symlink()):
            fail("missing regular ZIP/checksum " + key)
        checksum = sha_file(archive)
        if sidecar.read_text("ascii") != checksum + "  " + archive_name + "\n":
            fail("ZIP sidecar mismatch " + key)
        if pkg.get("zipSha256") != checksum:
            fail("ZIP SHA not bound to inventory " + key)
        rows = pkg["files"]
        expected = {}
        for row in rows:
            if not isinstance(row, dict):
                fail("malformed host row")
            name, original = row.get("path"), row.get("sourceInBundle")
            source = row.get("source")
            digest, size = row.get("sha256"), row.get("bytes")
            if (not safe(name) or not name.startswith("htdocs/")
                    or not safe(original)
                    or original != source_prefix + name[len("htdocs/"):]
                    or not SHA64.fullmatch(str(digest))
                    or type(size) is not int or size < 1
                    or name in expected):
                fail("unsafe package path, size or hash " + key)
            if key == "web":
                if source != "web/" + name[len("htdocs/"):]:
                    fail("WEB source mapping changed")
            elif key == "intra":
                if source != "intranet/" + name[len("htdocs/"):]:
                    fail("INTRA source mapping changed")
            elif original.startswith("pay-dev/htdocs/private/checkout-release/"):
                if source is not None and source != "web/" + original[len("pay-dev/htdocs/private/checkout-release/"):]:
                    fail("PAY checkout source changed")
            elif source is not None and source != "sif/" + name[len("htdocs/"):]:
                fail("SIF source mapping changed")
            lowered = name.lower()
            if (re.search(r"(^|/)(?:runtime-secrets\.ini|\.env(?:\.[^/]*)?|\.git|\.htpasswd)$", lowered)
                    or re.search(r"\.(?:pem|p12|pfx|key|bak|sql\.gz)$", lowered)
                    or key == "pay" and name.startswith("htdocs/public/") and
                    re.search(r"\.(?:ini|sql|json|pem|key)$", lowered)):
                fail("secret/unsafe public file " + name)
            expected[name] = row
            if source is not None and key in ("web", "pay"):
                available.setdefault(source, set()).add(digest)
        if not MUST_EXIST[key].issubset(expected):
            fail("missing essential " + key + " entrypoints")
        with zipfile.ZipFile(archive, "r") as zf:
            infos = zf.infolist()
            names = [x.filename for x in infos]
            if (names != sorted(names) or len(names) != len(expected)
                    or len(set(names)) != len(names)
                    or len({n.lower() for n in names}) != len(names)
                    or set(names) != set(expected)):
                fail("ZIP member list differs from host inventory " + key)
            for member in infos:
                mode = member.external_attr >> 16
                if (not safe(member.filename) or member.is_dir()
                        or member.date_time != STAMP
                        or member.compress_type != zipfile.ZIP_DEFLATED
                        or member.create_system != 3 or not stat.S_ISREG(mode)
                        or mode & 0o777 != 0o644 or member.flag_bits & 1
                        or member.file_size != expected[member.filename]["bytes"]
                        or member.file_size > 512 * 1024 * 1024):
                    fail("unsafe ZIP metadata " + member.filename)
                h = hashlib.sha256()
                with zf.open(member) as stream:
                    for chunk in iter(lambda: stream.read(1024 * 1024), b""):
                        h.update(chunk)
                if h.hexdigest() != expected[member.filename]["sha256"]:
                    fail("ZIP payload SHA differs " + member.filename)
        totals[key] = len(rows)
    pins = inventory.get("intraExternalPins")
    if not isinstance(pins, list) or len(pins) != 8:
        fail("missing mandatory INTRA WEB/SIF dependencies")
    seen = set()
    for pin in pins:
        if not isinstance(pin, dict):
            fail("bad INTRA pin")
        src, digest = pin.get("source"), pin.get("sha256")
        if (not safe(src) or src in seen
                or not src.startswith(("web/ajax/", "sif/public/api/"))
                or not SHA64.fullmatch(str(digest))
                or available.get(src) != {digest}):
            fail("INTRA dependency missing or version mismatch: " + str(src))
        seen.add(src)
    return {"ok": True, "scope": "OFFLINE_THREE_DEV_ZIPS_NOT_DEPLOYED",
            "sourceCommit": expected_commit, "filesByHost": totals,
            "readyToActivate": False, "hostingValidated": False}


def main() -> int:
    p = argparse.ArgumentParser()
    p.add_argument("directory")
    p.add_argument("--expect-source-commit", required=True)
    args = p.parse_args()
    try:
        report = verify(Path(args.directory).absolute(), args.expect_source_commit)
    except (ValueError, OSError, KeyError, zipfile.BadZipFile, UnicodeError) as err:
        print(str(err), file=sys.stderr)
        return 1
    print(json.dumps(report, sort_keys=True))
    return 0


if __name__ == "__main__":
    sys.exit(main())
