#!/usr/bin/env python3
"""Verify a completed WEB/PAY-DEV FTP ZIP offline, without connecting to hosts.

Checks checksum sidecar, deterministic ZIP metadata, path safety, payload hashes,
release SHA cross-references and NO-GO flags. Optionally extracts to a *new*
directory and re-runs the existing full-bundle verifier using local Node.
This is an integrity check, not a cryptographic signature or deployment approval.
"""
from __future__ import annotations

import hashlib
import json
from pathlib import Path
import stat
import subprocess
import sys
import zipfile


def reject(message: str) -> None:
    raise ValueError("UNSAFE_WEB_PAY_ZIP: " + message)


def safe_name(name: object) -> bool:
    return (isinstance(name, str) and bool(name) and not name.startswith("/")
            and "\\" not in name and ":" not in name and "\0" not in name
            and all(part not in ("", ".", "..") for part in name.split("/")))


def require_json(zf: zipfile.ZipFile, name: str) -> object:
    try:
        return json.loads(zf.read(name).decode("utf-8"))
    except (KeyError, UnicodeError, ValueError) as error:
        reject("invalid JSON " + name + ": " + type(error).__name__)


def hash_archive(path: Path) -> str:
    hasher = hashlib.sha256()
    with path.open("rb") as reader:
        for chunk in iter(lambda: reader.read(1024 * 1024), b""):
            hasher.update(chunk)
    return hasher.hexdigest()


def verify(archive: Path, extract: Path | None = None) -> dict[str, object]:
    if not archive.is_file() or archive.is_symlink() or archive.suffix != ".zip":
        reject("archive must be a regular .zip file")
    sidecar = archive.with_name(archive.name + ".sha256")
    if not sidecar.is_file() or sidecar.is_symlink():
        reject("missing regular .zip.sha256 sidecar")
    actual_checksum = hash_archive(archive)
    expected_line = actual_checksum + "  " + archive.name + "\n"
    try:
        checksum_line = sidecar.read_text(encoding="ascii")
    except (OSError, UnicodeError):
        reject("invalid checksum sidecar")
    if checksum_line != expected_line:
        reject("ZIP checksum mismatch or incorrectly named sidecar")

    with zipfile.ZipFile(archive, "r") as zf:
        infos = zf.infolist()
        names = [info.filename for info in infos]
        if not names or names != sorted(names) or len(set(names)) != len(names):
            reject("ZIP paths not unique and sorted")
        if not all(safe_name(name) for name in names):
            reject("unsafe ZIP member name")
        for info in infos:
            mode = (info.external_attr >> 16) & 0xffff
            if (info.is_dir() or info.compress_type != zipfile.ZIP_DEFLATED
                    or info.date_time != (1980, 1, 1, 0, 0, 0)
                    or info.create_system != 3 or not stat.S_ISREG(mode)
                    or mode & 0o777 != 0o644 or info.flag_bits & 0x1):
                reject("non-reproducible or unsafe ZIP entry: " + info.filename)
            if info.file_size > 512 * 1024 * 1024:
                reject("unexpectedly large ZIP entry: " + info.filename)
        if sum(info.file_size for info in infos) > 10 * 1024 ** 3:
            reject("unexpected ZIP uncompressed size")
        if "manifest.json" not in names or "bundle-integrity.json" not in names:
            reject("missing release metadata")
        manifest = require_json(zf, "manifest.json")
        integrity = require_json(zf, "bundle-integrity.json")
        if not isinstance(manifest, dict) or not isinstance(integrity, dict):
            reject("invalid release metadata types")
        commit = manifest.get("sourceCommit")
        if (not isinstance(commit, str) or len(commit) != 40
                or any(c not in "0123456789abcdef" for c in commit)
                or manifest.get("sourceWorkingTreeModified") is not False
                or manifest.get("codeDependenciesComplete") is not True
                or manifest.get("readyToActivate") is not False
                or manifest.get("environment") != "development"
                or manifest.get("hosts") != ["pay-dev.prisma.cat", "web-dev.prisma.cat"]
                or manifest.get("missingRuntimeDependencies") != []
                or integrity.get("readyToActivate") is not False
                or integrity.get("sourceCommit") != commit):
            reject("release not a clean, code-complete, non-activated DEV commit")
        expected = integrity.get("files")
        release_files = manifest.get("files")
        if not isinstance(expected, list) or not isinstance(release_files, list):
            reject("invalid inventory arrays")
        entry_hashes: dict[str, str] = {}
        for item in expected:
            if not isinstance(item, dict):
                reject("invalid integrity item")
            name, sha = item.get("path"), item.get("sha256")
            if (not safe_name(name) or name == "bundle-integrity.json"
                    or name in entry_hashes or not isinstance(sha, str)
                    or len(sha) != 64 or any(c not in "0123456789abcdef" for c in sha)):
                reject("unsafe or duplicated integrity entry")
            entry_hashes[name] = sha
        if set(names) != set(entry_hashes) | {"bundle-integrity.json"}:
            reject("ZIP inventory does not match members")
        release_destinations: set[str] = set()
        web_count = pay_count = 0
        for item in release_files:
            if not isinstance(item, dict):
                reject("invalid release file")
            name, source, sha = item.get("destination"), item.get("source"), item.get("sha256")
            if not safe_name(name) or not safe_name(source) or name in release_destinations:
                reject("unsafe or duplicated release destination: " + str(name))
            release_destinations.add(name)
            if name.startswith("web-dev/htdocs/"):
                web_count += 1
                valid_source = source == "web/" + name[len("web-dev/htdocs/"):]
            elif name.startswith("pay-dev/htdocs/private/checkout-release/"):
                pay_count += 1
                valid_source = source == "web/" + name[len("pay-dev/htdocs/private/checkout-release/"):]
            elif name.startswith("pay-dev/htdocs/"):
                pay_count += 1
                valid_source = source == "sif/" + name[len("pay-dev/htdocs/"):]
            elif name == "configuration/pay-domain.development.runtime-secrets.example.ini":
                valid_source = source == "sif/config/pay-domain.development.runtime-secrets.example.ini"
            else:
                valid_source = False
            if not valid_source or entry_hashes.get(name) != sha:
                reject("release mapping or SHA not backed by ZIP inventory: " + str(name))
        if not web_count or not pay_count:
            reject("missing WEB or PAY payload")
        for info in infos:
            if info.filename == "bundle-integrity.json":
                continue
            hasher = hashlib.sha256()
            with zf.open(info, "r") as reader:
                for chunk in iter(lambda: reader.read(1024 * 1024), b""):
                    hasher.update(chunk)
            if hasher.hexdigest() != entry_hashes[info.filename]:
                reject("ZIP payload differs from manifest: " + info.filename)
        for mandatory in ("dependency-report.json", "sif-code-report.json"):
            report = require_json(zf, mandatory)
            if not isinstance(report, dict) or report.get("code_dependencies_complete") is not True:
                reject("failed packaged PHP inspection: " + mandatory)

        # All input validation finishes before creating an extraction destination.
        # Never use ZipFile.extract(), which handles paths/platforms differently.
        if extract is not None:
            if extract.exists() or extract.is_symlink():
                reject("extraction destination must not exist")
            if extract == archive.parent:
                reject("extraction overlaps the ZIP's parent directory")
            extract.mkdir(parents=True, exist_ok=False)
            try:
                for info in infos:
                    target = extract.joinpath(*info.filename.split("/"))
                    target.parent.mkdir(parents=True, exist_ok=True)
                    with target.open("xb") as destination, zf.open(info, "r") as source:
                        for chunk in iter(lambda: source.read(1024 * 1024), b""):
                            destination.write(chunk)
                verifier = Path(__file__).with_name("verify-web-pay-ftp-bundle.cjs")
                result = subprocess.run(["node", str(verifier), str(extract)],
                                        capture_output=True, text=True, check=False)
                if result.returncode != 0:
                    reject("extracted bundle failed Node verifier: "
                           + (result.stderr or result.stdout)[-700:])
            except BaseException:
                # Never leave an incomplete directory that could look verified.
                import shutil
                shutil.rmtree(extract)
                raise
    return {"ok": True, "archive": str(archive), "sha256": actual_checksum,
            "files": len(names), "sourceCommit": commit,
            "extractedTo": str(extract) if extract is not None else None,
            "readyToActivate": False,
            "scope": "OFFLINE_ZIP_INTEGRITY_NOT_HOSTING_OR_AUTHENTICITY"}


def main() -> int:
    if len(sys.argv) not in (2, 4) or (len(sys.argv) == 4 and sys.argv[2] != "--extract-to"):
        print("Usage: python3 verify-web-pay-ftp-zip.py <archive.zip> [--extract-to <new-dir>]", file=sys.stderr)
        return 2
    try:
        result = verify(Path(sys.argv[1]).absolute(),
                        Path(sys.argv[3]).absolute() if len(sys.argv) == 4 else None)
    except (ValueError, OSError, zipfile.BadZipFile, RuntimeError) as error:
        print(str(error), file=sys.stderr)
        return 1
    print(json.dumps(result, sort_keys=True))
    return 0


if __name__ == "__main__":
    sys.exit(main())
