#!/usr/bin/env python3
"""Create UC-011 PRIVATE, review-only JSON from four SELECT-only CSV exports.

Never connects to a database or authorizes invoice imports. No PII in stdout.
"""
from __future__ import annotations

import argparse
import csv
import hashlib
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


def read_csv(path: Path, columns: tuple[str, ...], delimiter: str) -> list[dict[str, str]]:
    if not path.is_file() or path.stat().st_size > MAX_BYTES:
        raise ValueError("INVALID_PRIVATE_CSV")
    with path.open("r", encoding="utf-8-sig", newline="") as source:
        reader = csv.DictReader(source, delimiter=delimiter, strict=True)
        names = reader.fieldnames
        if names is None or len(names) != len(set(names)) or not set(columns).issubset(names):
            raise ValueError("INVALID_CSV_HEADER")
        rows: list[dict[str, str]] = []
        for row in reader:
            if len(rows) >= MAX_ROWS or None in row or any(row[key] is None for key in columns):
                raise ValueError("INVALID_CSV_ROW")
            rows.append({key: row[key] for key in columns})
        return rows


def build(inputs: dict[str, Path], output: Path, delimiter: str) -> dict[str, object]:
    output = output.resolve()
    if output == REPO_ROOT or REPO_ROOT in output.parents or output.exists():
        raise ValueError("PRIVATE_OUTPUT_NOT_ALLOWED")
    if not output.parent.is_dir():
        raise ValueError("PRIVATE_OUTPUT_DIRECTORY_MISSING")
    resolved_inputs = {key: source.resolve(strict=True) for key, source in inputs.items()}
    if output in resolved_inputs.values():
        raise ValueError("PRIVATE_OUTPUT_EQUALS_SOURCE")
    if any(path == REPO_ROOT or REPO_ROOT in path.parents for path in resolved_inputs.values()):
        raise ValueError("PRIVATE_SOURCE_IN_REPOSITORY")
    bundle = {
        key: read_csv(resolved_inputs[key], columns, delimiter)
        for key, columns in COLUMNS.items()
    }
    payload = json.dumps(bundle, ensure_ascii=False, separators=(",", ":")) + "\n"
    flags = os.O_WRONLY | os.O_CREAT | os.O_EXCL
    fd = os.open(output, flags, 0o600)
    try:
        with os.fdopen(fd, "w", encoding="utf-8") as destination:
            destination.write(payload)
    except BaseException:
        output.unlink(missing_ok=True)
        raise
    return {
        "ok": True, "read_only": True, "ready_for_import": False,
        "bundle_sha256": digest(output),
        "source_sha256": {key: digest(path) for key, path in resolved_inputs.items()},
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
