#!/usr/bin/env python3
"""Create UC-011 PRIVATE, review-only JSON from four SELECT-only CSV exports.

Never connects to a database or authorizes invoice imports. No PII in stdout.
"""
from __future__ import annotations

import argparse
import csv
import hashlib
import io
import stat
import json
import os
import sys
from pathlib import Path

COLUMNS = {
    "legacy": ("id", "num", "tipus", "any", "ordre"),
    "sif": ("UUID_FACTURA", "IDEMPOTENCY_KEY", "NUM_VISIBLE", "TIPUS_SERIE",
            "ANY_FACT", "NUM_SEQ", "ESTAT_FACTURA", "ESTAT_AEAT", "SOURCE_CHANNEL"),
    "claims": ("SOURCE_TYPE", "SOURCE_ID", "UUID_FACTURA", "IDEMPOTENCY_KEY"),
    "relations": ("SOURCE_TYPE", "SOURCE_ID", "RELATION_TYPE", "UUID_FACTURA"),
}
MAX_BYTES = 100 * 1024 * 1024
MAX_ROWS = 120_000
REPO_ROOT = Path(__file__).resolve().parents[2]



def digest(path: Path) -> str:
    h = hashlib.sha256()
    with path.open("rb") as stream:
        for part in iter(lambda: stream.read(1024 * 1024), b""):
            h.update(part)
    return h.hexdigest()


def _lexically_private(path: Path, error_code: str) -> None:
    # No resolved-path-only tests: a checkout or DocumentRoot symlink can
    # expose the same private bytes under an unsafe public alias.
    if not path.is_absolute() or ".." in path.parts or "\x00" in str(path):
        raise ValueError(error_code)
    if path == REPO_ROOT or REPO_ROOT in path.parents:
        raise ValueError(error_code)
    for component in (path, *path.parents):
        if component.is_symlink():
            raise ValueError(error_code)


def private_csv_source(path: Path, error_code: str = "INVALID_PRIVATE_CSV") -> Path:
    _lexically_private(path, error_code)
    try:
        resolved = path.resolve(strict=True)
    except (OSError, RuntimeError):
        raise ValueError(error_code) from None
    if resolved == REPO_ROOT or REPO_ROOT in resolved.parents:
        raise ValueError(error_code)
    if not resolved.is_file() or not os.access(resolved, os.R_OK):
        raise ValueError(error_code)
    return resolved


def private_json_destination(path: Path) -> Path:
    _lexically_private(path, "PRIVATE_OUTPUT_NOT_ALLOWED")
    try:
        resolved = path.resolve(strict=False)
    except (OSError, RuntimeError):
        raise ValueError("PRIVATE_OUTPUT_NOT_ALLOWED") from None
    if (resolved == REPO_ROOT or REPO_ROOT in resolved.parents
            or path.is_symlink() or path.exists()):
        raise ValueError("PRIVATE_OUTPUT_NOT_ALLOWED")
    if not resolved.parent.is_dir():
        raise ValueError("PRIVATE_OUTPUT_DIRECTORY_MISSING")
    # JSON contains legacy invoice identifiers; never output into a shared
    # or publicly traversable directory, even when the file itself is 0600.
    if resolved.parent.stat().st_mode & 0o077:
        raise ValueError("PRIVATE_OUTPUT_NOT_ALLOWED")
    return resolved


class _HashingReader(io.RawIOBase):
    """Hashes exact CSV input bytes while csv.DictReader decodes them."""
    def __init__(self, file, digest, max_bytes: int):
        self.file = file
        self.digest = digest
        self.max_bytes = max_bytes
        self.count = 0

    def readable(self) -> bool:
        return True

    def readinto(self, buffer) -> int:
        n = self.file.readinto(buffer)
        if n:
            self.count += n
            if self.count > self.max_bytes:
                raise ValueError("INVALID_PRIVATE_CSV")
            self.digest.update(memoryview(buffer)[:n])
        return n


def read_csv_pinned(path: Path, columns: tuple[str, ...], delimiter: str) -> tuple[list[dict[str, str]], str]:
    """Read+hash once from one opened descriptor; reject source drift.

    A single source's bytes always match its returned SHA. This does NOT prove
    a simultaneous/atomic snapshot across GESTIO and SIF databases.
    """
    with path.open("rb") as source:
        before = os.fstat(source.fileno())
        if not stat.S_ISREG(before.st_mode) or before.st_size > MAX_BYTES:
            raise ValueError("INVALID_PRIVATE_CSV")
        h = hashlib.sha256()
        raw = _HashingReader(source, h, MAX_BYTES)
        # Closing the text wrapper closes its buffered wrapper, not the
        # original source handle. Keep the descriptor for post-read fstat.
        with io.TextIOWrapper(io.BufferedReader(raw), encoding="utf-8-sig", newline="") as text:
            reader = csv.DictReader(text, delimiter=delimiter, strict=True)
            names = reader.fieldnames
            if names is None or len(names) != len(set(names)) or not set(columns).issubset(names):
                raise ValueError("INVALID_CSV_HEADER")
            rows: list[dict[str, str]] = []
            for row in reader:
                if len(rows) >= MAX_ROWS or None in row or any(row[key] is None for key in columns):
                    raise ValueError("INVALID_CSV_ROW")
                rows.append({key: row[key] for key in columns})
        after = os.fstat(source.fileno())
    current = path.stat()
    identity = lambda st: (st.st_dev, st.st_ino, st.st_size, st.st_mtime_ns, st.st_ctime_ns)
    if (identity(before) != identity(after) or identity(after) != identity(current)
            or raw.count != after.st_size):
        raise ValueError("CSV_SOURCE_CHANGED_DURING_READ")
    return rows, h.hexdigest()


def read_csv(path: Path, columns: tuple[str, ...], delimiter: str) -> list[dict[str, str]]:
    # Compatibility for other UC011 read-only consumers.
    return read_csv_pinned(path, columns, delimiter)[0]


def write_private_bundle(output: Path, payload: bytes) -> str:
    flags = os.O_WRONLY | os.O_CREAT | os.O_EXCL | getattr(os, "O_NOFOLLOW", 0)
    fd = os.open(output, flags, 0o600)
    owned = os.fstat(fd)
    try:
        with os.fdopen(fd, "wb") as destination:
            destination.write(payload)
            destination.flush()
            os.fsync(destination.fileno())
        actual = digest(output)
        if actual != hashlib.sha256(payload).hexdigest():
            raise ValueError("PRIVATE_OUTPUT_HASH_MISMATCH")
        return actual
    except BaseException:
        # Never remove a concurrent process's newly published destination.
        try:
            current = output.lstat()
            if (current.st_dev, current.st_ino) == (owned.st_dev, owned.st_ino):
                output.unlink()
        except FileNotFoundError:
            pass
        raise


def build(inputs: dict[str, Path], output: Path, delimiter: str) -> dict[str, object]:
    resolved = {key: private_csv_source(source, "PRIVATE_SOURCE_IN_REPOSITORY")
                for key, source in inputs.items()}
    output = private_json_destination(output)
    if output in resolved.values():
        raise ValueError("PRIVATE_OUTPUT_EQUALS_SOURCE")
    bundle: dict[str, list[dict[str, str]]] = {}
    source_sha256: dict[str, str] = {}
    for key, columns in COLUMNS.items():
        bundle[key], source_sha256[key] = read_csv_pinned(resolved[key], columns, delimiter)
    payload = (json.dumps(bundle, ensure_ascii=False, separators=(",", ":")) + "\n").encode("utf-8")
    output_hash = write_private_bundle(output, payload)
    return {
        "ok": True, "read_only": True, "ready_for_import": False,
        "bundle_sha256": output_hash, "source_sha256": source_sha256,
        "row_counts": {key: len(rows) for key, rows in bundle.items()},
    }


def main(args: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    for key in COLUMNS:
        parser.add_argument("--" + key + "-csv", required=True, type=Path)
    parser.add_argument("--out-private", required=True, type=Path)
    parser.add_argument("--delimiter", choices=[",", ";"], default=",")
    parser.add_argument("--confirm-private-output", action="store_true")
    ns = parser.parse_args(args)
    if not ns.confirm_private_output:
        parser.error("Must acknowledge private output outside Git and web roots")
    try:
        sources = {key: getattr(ns, key + "_csv") for key in COLUMNS}
        summary = build(sources, ns.out_private, ns.delimiter)
        print(json.dumps(summary, ensure_ascii=False, sort_keys=True))
        return 0
    except (OSError, ValueError, UnicodeError, csv.Error) as error:
        # No private paths, row contents, personal details or exceptions in logs.
        print(json.dumps({"ok": False, "ready_for_import": False,
                          "error_code": error.args[0] if isinstance(error, ValueError)
                          and error.args and isinstance(error.args[0], str)
                          and error.args[0].isupper() else "PRIVATE_BUNDLE_REJECTED"}),
              file=sys.stderr)
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
