#!/usr/bin/env python3
"""Fail-closed, read-only verifier for the private UC-011 final review worklists.

Requires two independently pinned SHA-256 digests. It neither exports the private
identifiers nor grants fiscal import permission. REVIEW returns exit status 2.
"""
from __future__ import annotations

import argparse
from collections import Counter
import csv
import hashlib
import io
import json
from pathlib import Path
import re
import stat
import zipfile

MAX_ZIP = 4 * 1024 * 1024
MAX_MEMBER = 4 * 1024 * 1024
MAX_TOTAL = 20 * 1024 * 1024
SHA256 = re.compile(r"[0-9a-f]{64}\Z")
CSV = {
    "R_293_candidates_REVIEW_ONLY.csv": ("legacy_rectification_id", "legacy_num_visible", "legacy_issuer_code", "legacy_group", "legacy_payment_date", "candidate_original_count", "candidate_original_legacy_ids", "candidate_original_sif_uuids", "candidate_original_sif_numbers", "status", "mode", "reason", "import_authorized"),
    "legacy_A_without_SIF_origin_202_REVIEW_ONLY.csv": ("legacy_id", "legacy_num_visible", "series", "year", "issue_date", "payment_date", "original_legacy_id", "legacy_total", "status", "review_classification", "cohort_since_legacy_cut_65011"),
    "confirmed_charge_without_student_origin_49_REVIEW_ONLY.csv": ("uuid_payment", "uuid_factura", "payment_total", "allocated_amount", "source_channel", "payment_state", "status", "invoice_allocation_conserved_offline", "one_historical_source_relation", "student_origin_missing", "bank_evidence_verified"),
    "existing_linked_number_alias_17_REVIEW_ONLY.csv": ("legacy_id", "legacy_num_visible", "sif_num_visible", "sif_uuid_factura", "series", "status"),
    "unlinked_matching_number_only_1_REVIEW_ONLY.csv": ("legacy_id", "legacy_num_visible", "sif_uuid_factura", "sif_num_visible", "status"),
    "payment_dates_5_REVIEW_ONLY.csv": ("legacy_invoice_id", "original_num_visible", "sif_uuid_factura", "sif_num_visible", "original_payment_date", "sif_payment_date", "action"),
}
FILES = set(CSV) | {"R_293_review_source_summary.json", "summary_without_PII.json", "README_PRIVATE_REVIEW_ONLY.txt"}


class InvalidBundle(ValueError):
    pass


def require(value: bool) -> None:
    if not value:
        raise InvalidBundle("UC011_PRIVATE_REVIEW_REJECTED")


def digest(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def get_csv(data: bytes, columns: tuple[str, ...]) -> list[dict[str, str]]:
    with io.StringIO(data.decode("utf-8-sig"), newline="") as text:
        reader = csv.DictReader(text, strict=True)
        require(reader.fieldnames == list(columns))
        result = list(reader)
    require(len(result) <= 120000 and all(None not in r and all(isinstance(r.get(k), str) for k in columns) for r in result))
    return result


def unique(rows: list[dict[str, str]], key: str) -> None:
    values = [r[key] for r in rows]
    require(all(values) and len(values) == len(set(values)))


def inspect(bundle: bytes, identity_bytes: bytes, expected_bundle: str, expected_identity: str) -> dict:
    require(bool(SHA256.fullmatch(expected_bundle)) and bool(SHA256.fullmatch(expected_identity)))
    require(0 < len(bundle) <= MAX_ZIP and 0 < len(identity_bytes) <= MAX_MEMBER)
    require(digest(bundle) == expected_bundle and digest(identity_bytes) == expected_identity)
    with zipfile.ZipFile(io.BytesIO(bundle)) as archive:
        infos = archive.infolist()
        require(len(infos) == len(FILES) and {i.filename for i in infos} == FILES)
        require(sum(i.file_size for i in infos) <= MAX_TOTAL)
        for info in infos:
            mode = (info.external_attr >> 16) & 0o170000
            require(info.file_size <= MAX_MEMBER and not (info.flag_bits & 1)
                    and mode != stat.S_IFLNK and not info.is_dir())
        members = {i.filename: archive.read(i) for i in infos}
    summary = json.loads(members["summary_without_PII.json"])
    r_summary = json.loads(members["R_293_review_source_summary.json"])
    identity = json.loads(identity_bytes)
    require(all(isinstance(x, dict) for x in (summary, r_summary, identity)))
    for key, value in {
        "uc": "UC-011", "mode": "FROZEN_SNAPSHOT_REVIEW_ONLY", "cross_database_atomic": False,
        "fiscal_review_complete": False, "bank_evidence_verified": False,
        "original_PDF_sha256_verified": False, "import_authorized": False,
        "contains_NIF_names_addresses": False, "no_db_mutation": True,
    }.items():
        require(summary.get(key) is value if isinstance(value, bool) else summary.get(key) == value)
    for key in ("ready_for_import", "mode_auto_selected"):
        require(r_summary.get(key) is False)
    require(identity.get("uc") == "UC-011" and identity.get("ready_for_import") is False
            and identity.get("enrollment_technical_ids_only") is True
            and identity.get("identifiers_or_contact_details_in_file") is False
            and identity.get("authoritative_identity_verified") is False
            and identity.get("owner_preflight_executed") is False)
    expected_sha = summary.get("entry_sha256")
    require(isinstance(expected_sha, dict) and set(expected_sha) == set(CSV) | {"R_293_review_source_summary.json"})
    for name, value in expected_sha.items():
        require(isinstance(value, str) and SHA256.fullmatch(value) is not None and digest(members[name]) == value)
    require(identity.get("source_sha256") == r_summary.get("source_sha256")
            and isinstance(identity.get("source_sha256"), str)
            and SHA256.fullmatch(identity["source_sha256"]) is not None)
    rows = {k: get_csv(members[k], v) for k, v in CSV.items()}
    for name, key in (
        ("R_293_candidates_REVIEW_ONLY.csv", "legacy_rectification_id"),
        ("legacy_A_without_SIF_origin_202_REVIEW_ONLY.csv", "legacy_id"),
        ("confirmed_charge_without_student_origin_49_REVIEW_ONLY.csv", "uuid_payment"),
        ("existing_linked_number_alias_17_REVIEW_ONLY.csv", "legacy_id"),
        ("unlinked_matching_number_only_1_REVIEW_ONLY.csv", "legacy_id"),
        ("payment_dates_5_REVIEW_ONLY.csv", "legacy_invoice_id"),
    ):
        unique(rows[name], key)
    rs, aa, pp, aliases, same_num, dates = (rows[k] for k in CSV)
    require(len(rs) == summary.get("unlinked_legacy_R") == r_summary.get("unlinked_R_invoice_rows"))
    require(len(aa) == summary.get("unlinked_legacy_A"))
    require(len(pp) == summary.get("confirmed_charges_without_inscription_origin"))
    require(len(aliases) == summary.get("linked_legacy_number_aliases"))
    require(len(same_num) == summary.get("unlinked_invoice_with_same_visible_number_only"))
    require(len(dates) == summary.get("existing_payment_date_mismatches") == r_summary.get("existing_payment_date_mismatches"))
    require(summary.get("legacy_rows_total") == summary.get("already_linked_legacy_rows") + len(rs) + len(aa))
    require(all(r["import_authorized"] == "FALSE" and not r["mode"] and not r["reason"]
                and r["status"] in ("SINGLE_ORIGINAL_CANDIDATE_REVIEW", "MULTIPLE_ORIGINAL_CANDIDATES", "ISSUER_IDENTITY_MISSING_REVIEW")
                and r["candidate_original_count"].isdigit() and 1 <= int(r["candidate_original_count"]) <= 20
                and len(r["candidate_original_legacy_ids"].split("|")) == int(r["candidate_original_count"])
                for r in rs))
    r_counts = dict(Counter(r["status"] for r in rs))
    require(r_counts == r_summary.get("classification"))
    require(all(r["status"] == "REVIEW_ONLY_NO_IMPORT" and r["series"] == "A"
                and r["review_classification"] in ("A_SL_EXCLUDE_FROM_AUTOMATIC_IMPORT", "A_NON_SL_MANUAL_FISCAL_REVIEW")
                for r in aa))
    a_counts = dict(Counter(r["review_classification"] for r in aa))
    require(a_counts == summary.get("legacy_A_unlinked_classification"))
    require(all(r["status"] == "NO_INSCRIPCIO_ORIGIN_DO_NOT_ATTRIBUTE"
                and r["bank_evidence_verified"] == "FALSE" and r["student_origin_missing"] == "TRUE"
                and r["invoice_allocation_conserved_offline"] == "TRUE"
                for r in pp))
    require(all(r["status"] == "REVIEW_APPROVED_RENUMBERING_EVIDENCE" for r in aliases))
    require(all(r["action"] == "REVIEW_ONLY_NO_UPDATE" for r in dates))
    items = identity.get("items")
    require(isinstance(items, list) and len(items) == identity.get("invalid_identity_rows"))
    require(all(isinstance(item, dict) and set(item) == {"enrollment_id", "reason_codes", "raw_length", "php_normalized_length", "review_status"}
                and item["review_status"] == "REVIEW_REQUIRED_NO_UPDATE"
                and isinstance(item["reason_codes"], list) and len(item["reason_codes"]) >= 1
                for item in items))
    ids = [item["enrollment_id"] for item in items]
    require(len(set(ids)) == len(ids))
    review_count = Counter(reason for item in items for reason in item["reason_codes"])
    require(dict(review_count) == identity.get("review_counts"))
    return {
        "uc": "UC-011", "integrity": "PASS", "status": "REVIEW_REQUIRED",
        "ready_for_import": False, "financial_mutations": 0,
        "legacy_unlinked_R": len(rs), "R_review_classes": r_counts,
        "legacy_unlinked_A": len(aa), "A_review_classes": a_counts,
        "charges_without_student_origin": len(pp), "date_mismatches": len(dates),
        "already_linked_number_aliases_do_not_reimport": len(aliases),
        "unlinked_same_number_no_auto_match": len(same_num),
        "invalid_student_identity_rows": len(items), "identity_review_reasons": dict(review_count),
        "cross_database_atomicity_proven": False,
        "bank_and_fiscal_authorization_proven": False,
    }


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--bundle", type=Path, required=True)
    parser.add_argument("--identities", type=Path, required=True)
    parser.add_argument("--expected-bundle-sha256", required=True)
    parser.add_argument("--expected-identity-sha256", required=True)
    args = parser.parse_args()
    try:
        for path in (args.bundle, args.identities):
            require(path.is_absolute() and path.is_file() and not path.is_symlink()
                    and ".." not in path.parts and path.stat().st_size <= MAX_ZIP)
            require(all(not part.is_symlink() for part in path.parents))
        report = inspect(args.bundle.read_bytes(), args.identities.read_bytes(),
                         args.expected_bundle_sha256, args.expected_identity_sha256)
        print(json.dumps(report, ensure_ascii=False, sort_keys=True))
        return 2  # A valid review package is never a GO or a fiscal import success.
    except (OSError, ValueError, TypeError, KeyError, UnicodeError, zipfile.BadZipFile,
            csv.Error, json.JSONDecodeError):
        print(json.dumps({"uc": "UC-011", "integrity": "FAIL", "status": "INVALID",
                          "ready_for_import": False, "error_code": "INVALID_UC011_REVIEW_PACKAGE"}))
        return 2


if __name__ == "__main__":
    raise SystemExit(main())
