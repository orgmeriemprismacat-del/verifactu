#!/usr/bin/env python3
"""UC-011: private CSV -> R candidate JSON, no DB, no fiscal judgement.

Consumes two exact SELECT-only exports from GESTIO and SIF. Does not create
rectification mode/reason, alter payment records or declare invoice imports.
Use private directory outside checkout/document root; never commit output.
"""
from __future__ import annotations

import argparse
import csv
import json
import os
from pathlib import Path
import sys

# Reuse the UC011 private source parser and SHA helper; never fork a new
# generic import protocol or load unknown personal columns.
from build_uc011_target_review_bundle import (
    REPO_ROOT,
    digest,
    read_csv,
)

LEGACY_FIELDS = ("id", "tipus", "entitat", "factura_relacionada", "num")
SIF_FIELDS = (
    "SOURCE_TYPE", "SOURCE_ID", "RELATION_TYPE", "UUID_FACTURA",
    "NUM_VISIBLE", "TIPUS_SERIE", "ESTAT_FACTURA", "ESTAT_AEAT",
    "SOURCE_CHANNEL",
)
SIF_RECTIFICATION_FIELDS = (
    "UUID_FACTURA_RECTIFICATIVA", "UUID_FACTURA_RECTIFICADA",
    "MODE_RECTIFICACIO", "MOTIU",
)


def _private_path(value: Path) -> Path:
    path = value.resolve(strict=True)
    if not path.is_file() or value.is_symlink() or REPO_ROOT in path.parents:
        raise ValueError("PRIVATE_SOURCE_NOT_ALLOWED")
    return path


def build(legacy_csv: Path, sif_csv: Path, output: Path,
          delimiter: str = ",", allow_empty_sif: bool = False,
          rectification_csv: Path | None = None) -> dict[str, object]:
    if delimiter not in (",", ";"):
        raise ValueError("INVALID_CSV_DELIMITER")
    source_paths = {
        "invoices": _private_path(legacy_csv),
        "sif_origins": _private_path(sif_csv),
    }
    if rectification_csv is not None:
        source_paths["sif_rectifications"] = _private_path(rectification_csv)
    target = output.resolve()
    if not target.parent.is_dir() or target == REPO_ROOT or REPO_ROOT in target.parents or target.exists():
        raise ValueError("PRIVATE_OUTPUT_NOT_ALLOWED")
    if target in source_paths.values():
        raise ValueError("OUTPUT_EQUALS_SOURCE")
    data = {
        "invoices": read_csv(source_paths["invoices"], LEGACY_FIELDS, delimiter),
        "sif_origins": read_csv(source_paths["sif_origins"], SIF_FIELDS, delimiter),
    }
    if "sif_rectifications" in source_paths:
        data["sif_rectifications"] = read_csv(
            source_paths["sif_rectifications"], SIF_RECTIFICATION_FIELDS, delimiter
        )
    if not data["invoices"]:
        raise ValueError("EMPTY_LEGACY_INVOICE_EXPORT")
    if not data["sif_origins"] and not allow_empty_sif:
        raise ValueError("EMPTY_SIF_ORIGIN_EXPORT_REQUIRES_REVIEW")

    # The PHP classifier is the only owner of R candidate statuses. These
    # original bytes are never converted to verified fiscal evidence.
    payload = (json.dumps(data, ensure_ascii=False, separators=(",", ":")) + "\n").encode("utf-8")
    flags = os.O_WRONLY | os.O_CREAT | os.O_EXCL
    fd = os.open(target, flags, 0o600)
    try:
        with os.fdopen(fd, "wb") as target_file:
            target_file.write(payload)
    except BaseException:
        target.unlink(missing_ok=True)
        raise
    return {
        "ok": True,
        "read_only": True,
        "ready_for_import": False,
        "fiscal_mode_inferred": False,
        "payment_written": False,
        "source_sha256": {key: digest(path) for key, path in source_paths.items()},
        "bundle_sha256": digest(target),
        "row_counts": {key: len(rows) for key, rows in data.items()},
    }


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--legacy-csv", required=True, type=Path)
    parser.add_argument("--sif-origins-csv", required=True, type=Path)
    parser.add_argument("--sif-rectifications-csv", type=Path,
                        help="Optional full factura_rectificacio linkage snapshot")
    parser.add_argument("--out-private", required=True, type=Path)
    parser.add_argument("--delimiter", choices=[",", ";"], default=",")
    parser.add_argument("--allow-empty-sif-for-review", action="store_true")
    parser.add_argument("--confirm-private-output", action="store_true")
    args = parser.parse_args(argv)
    if not args.confirm_private_output:
        parser.error("Explicit private-output acknowledgement required")
    try:
        result = build(
            args.legacy_csv, args.sif_origins_csv, args.out_private,
            args.delimiter, args.allow_empty_sif_for_review,
            args.sif_rectifications_csv,
        )
        print(json.dumps(result, sort_keys=True))
        return 0
    except (ValueError, UnicodeError, csv.Error, OSError) as err:
        code = err.args[0] if isinstance(err, ValueError) and err.args and (
            isinstance(err.args[0], str) and err.args[0].isupper()
        ) else "PRIVATE_R_BUNDLE_REJECTED"
        # No file paths, invoices, personal identifiers or SQL in output.
        print(json.dumps({"ok": False, "ready_for_import": False, "error_code": code}),
              file=sys.stderr)
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
