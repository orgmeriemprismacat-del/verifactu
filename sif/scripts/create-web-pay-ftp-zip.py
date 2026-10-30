#!/usr/bin/env python3
"""Create a deterministic and verified WEB/PAY DEV FTP ZIP, offline only.

Does not execute SQL, PHP, network requests or any hosted process.
"""
from __future__ import annotations

import hashlib
import json
from pathlib import Path, PurePosixPath
import subprocess
import sys
import zipfile


def digest(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def safe_path(name: str) -> bool:
    return (isinstance(name, str) and bool(name)
            and "\\" not in name and "\0" not in name and not name.startswith("/")
            and all(part not in ("", ".", "..") for part in name.split("/")))


def main() -> int:
    if len(sys.argv) != 3:
        raise SystemExit("Usage: python3 create-web-pay-ftp-zip.py <bundle-dir> <output.zip>")
    root = Path(sys.argv[1]).resolve(strict=True)
    output = Path(sys.argv[2]).resolve()
    if not root.is_dir() or not output.name.endswith(".zip"):
        raise ValueError("Expected a bundle directory and a .zip destination")
    checksum_path = output.with_name(output.name + ".sha256")
    if output.exists() or checksum_path.exists():
        raise FileExistsError("Refusing to overwrite existing ZIP or checksum")
    if output == root or root in output.parents:
        raise ValueError("ZIP must be outside the release directory")
    verifier = Path(__file__).with_name("verify-web-pay-ftp-bundle.cjs")
    subprocess.run(["node", str(verifier), str(root)], check=True, stdout=subprocess.DEVNULL)

    integrity = json.loads((root / "bundle-integrity.json").read_text(encoding="utf-8"))
    expected = integrity["files"]
    names = [item["path"] for item in expected] + ["bundle-integrity.json"]
    if len(names) != len(set(names)) or not all(map(safe_path, names)):
        raise ValueError("Unsafe or duplicate archive path")
    hashes = {item["path"]: item["sha256"] for item in expected}

    output.parent.mkdir(parents=True, exist_ok=True)
    partial = output.with_name(output.name + ".partial")
    if partial.exists():
        raise FileExistsError("Refusing to replace an existing partial ZIP")
    try:
        with zipfile.ZipFile(partial, "w", compression=zipfile.ZIP_DEFLATED,
                             compresslevel=9, allowZip64=True, strict_timestamps=True) as zf:
            for name in sorted(names):
                entry = root / name
                if not entry.is_file() or entry.is_symlink() or not entry.resolve().is_relative_to(root):
                    raise ValueError("Missing or linked archive input: " + name)
                body = entry.read_bytes()
                if name in hashes and digest(body) != hashes[name]:
                    raise ValueError("Input changed while creating ZIP: " + name)
                item = zipfile.ZipInfo(str(PurePosixPath(name)), date_time=(1980, 1, 1, 0, 0, 0))
                item.create_system = 3
                item.external_attr = 0o100644 << 16
                item.compress_type = zipfile.ZIP_DEFLATED
                zf.writestr(item, body, compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
        with zipfile.ZipFile(partial, "r") as zf:
            if set(zf.namelist()) != set(names) or zf.testzip() is not None:
                raise ValueError("ZIP listing/CRC verification failed")
            for name in names:
                if name in hashes and digest(zf.read(name)) != hashes[name]:
                    raise ValueError("Uncompressed ZIP SHA mismatch: " + name)
        partial.replace(output)
        archive_sha256 = digest(output.read_bytes())
        checksum_path.write_text(archive_sha256 + "  " + output.name + "\n", encoding="ascii")
        # Re-open the finalized archive through the independent strict ZIP gate.
        # Do not leave a transfer-ready looking ZIP if its verification fails.
        try:
            independent = Path(__file__).with_name("verify-web-pay-ftp-zip.py")
            subprocess.run([sys.executable, str(independent), str(output)],
                           check=True, stdout=subprocess.DEVNULL)
        except BaseException:
            checksum_path.unlink(missing_ok=True)
            output.unlink(missing_ok=True)
            raise
    finally:
        if partial.exists():
            partial.unlink()
    print(json.dumps({"ok": True, "archive": str(output), "sha256": archive_sha256,
                      "files": len(names), "readyToActivate": False,
                      "scope": "OFFLINE_BUNDLE_ZIP_NOT_HOSTING"}))
    return 0


if __name__ == "__main__":
    sys.exit(main())
