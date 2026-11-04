#!/usr/bin/env python3
"""Synthetic UC-011 final private review tests; no server, fiscal data or PII."""
import csv
import hashlib
import importlib.util
import io
import json
from pathlib import Path
import unittest
import zipfile

SCRIPT = Path(__file__).resolve().parents[1] / "verify_uc011_final_review_bundle.py"
spec = importlib.util.spec_from_file_location("uc011_final_review", SCRIPT)
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)


def sha(data):
    return hashlib.sha256(data).hexdigest()


def fixture(mutator=None):
    fake_source = "1" * 64
    uuid = "11111111-2222-3333-4444-555555555555"
    rows = {
        "R_293_candidates_REVIEW_ONLY.csv": [{
            "legacy_rectification_id": "910", "legacy_num_visible": "R2024/7", "legacy_issuer_code": "issuer",
            "legacy_group": "R", "legacy_payment_date": "NULL", "candidate_original_count": "1",
            "candidate_original_legacy_ids": "911", "candidate_original_sif_uuids": uuid,
            "candidate_original_sif_numbers": "A2024/5", "status": "SINGLE_ORIGINAL_CANDIDATE_REVIEW",
            "mode": "", "reason": "", "import_authorized": "FALSE",
        }],
        "legacy_A_without_SIF_origin_202_REVIEW_ONLY.csv": [{
            "legacy_id": str(930 + n), "legacy_num_visible": f"A2024/{8+n}", "series": "A",
            "year": "2024", "issue_date": "NULL", "payment_date": "NULL", "original_legacy_id": "",
            "legacy_total": "25.00", "status": "REVIEW_ONLY_NO_IMPORT",
            "review_classification": cls, "cohort_since_legacy_cut_65011": "BEFORE_CUT_REVIEW",
        } for n, cls in enumerate(("A_SL_EXCLUDE_FROM_AUTOMATIC_IMPORT", "A_NON_SL_MANUAL_FISCAL_REVIEW"))],
        "confirmed_charge_without_student_origin_49_REVIEW_ONLY.csv": [{
            "uuid_payment": uuid, "uuid_factura": uuid, "payment_total": "25.00", "allocated_amount": "25.00",
            "source_channel": "MIGRACIO", "payment_state": "CONFIRMED", "status": "NO_INSCRIPCIO_ORIGIN_DO_NOT_ATTRIBUTE",
            "invoice_allocation_conserved_offline": "TRUE", "one_historical_source_relation": "TRUE",
            "student_origin_missing": "TRUE", "bank_evidence_verified": "FALSE",
        }],
        "existing_linked_number_alias_17_REVIEW_ONLY.csv": [{
            "legacy_id": "917", "legacy_num_visible": "D2024/9", "sif_num_visible": "A2024/9",
            "sif_uuid_factura": uuid, "series": "D", "status": "REVIEW_APPROVED_RENUMBERING_EVIDENCE",
        }],
        "unlinked_matching_number_only_1_REVIEW_ONLY.csv": [{
            "legacy_id": "918", "legacy_num_visible": "A2024/1", "sif_uuid_factura": uuid,
            "sif_num_visible": "A2024/1", "status": "REVIEW_ONLY_NO_AUTO_MATCH",
        }],
        "payment_dates_5_REVIEW_ONLY.csv": [{
            "legacy_invoice_id": "919", "original_num_visible": "A2024/2", "sif_uuid_factura": uuid,
            "sif_num_visible": "A2024/2", "original_payment_date": "NULL",
            "sif_payment_date": "NULL", "action": "REVIEW_ONLY_NO_UPDATE",
        }],
    }
    ident = {
        "uc": "UC-011", "source_sha256": fake_source, "ready_for_import": False,
        "authoritative_identity_verified": False, "owner_preflight_executed": False,
        "enrollment_technical_ids_only": True, "identifiers_or_contact_details_in_file": False,
        "invalid_identity_rows": 2, "review_counts": {"EMPTY_AFTER_PHP_TRIM": 1, "TOO_SHORT": 1},
        "items": [
            {"enrollment_id": 10 + i, "reason_codes": [reason], "raw_length": 0,
             "php_normalized_length": 0, "review_status": "REVIEW_REQUIRED_NO_UPDATE"}
            for i, reason in enumerate(("EMPTY_AFTER_PHP_TRIM", "TOO_SHORT"))
        ],
    }
    summary = {
        "uc": "UC-011", "mode": "FROZEN_SNAPSHOT_REVIEW_ONLY", "cross_database_atomic": False,
        "fiscal_review_complete": False, "bank_evidence_verified": False,
        "original_PDF_sha256_verified": False, "import_authorized": False,
        "contains_NIF_names_addresses": False, "no_db_mutation": True,
        "unlinked_legacy_R": 1, "unlinked_legacy_A": 2,
        "confirmed_charges_without_inscription_origin": 1, "linked_legacy_number_aliases": 1,
        "unlinked_invoice_with_same_visible_number_only": 1, "existing_payment_date_mismatches": 1,
        "legacy_rows_total": 8, "already_linked_legacy_rows": 5,
    }
    r_summary = {"ready_for_import": False, "mode_auto_selected": False,
                 "source_sha256": fake_source, "unlinked_R_invoice_rows": 1,
                 "existing_payment_date_mismatches": 1,
                 "classification": {"SINGLE_ORIGINAL_CANDIDATE_REVIEW": 1}}
    summary["legacy_A_unlinked_classification"] = {
        "A_SL_EXCLUDE_FROM_AUTOMATIC_IMPORT": 1, "A_NON_SL_MANUAL_FISCAL_REVIEW": 1}
    if mutator:
        mutator(rows, ident, summary, r_summary)
    contents = {}
    for name, columns in mod.CSV.items():
        buf = io.StringIO()
        writer = csv.DictWriter(buf, fieldnames=columns, lineterminator="\n")
        writer.writeheader()
        writer.writerows(rows[name])
        contents[name] = buf.getvalue().encode()
    contents["R_293_review_source_summary.json"] = json.dumps(r_summary).encode()
    contents["README_PRIVATE_REVIEW_ONLY.txt"] = b"Synthetic fixture only."
    summary["entry_sha256"] = {k: sha(contents[k]) for k in contents if k != "README_PRIVATE_REVIEW_ONLY.txt"}
    contents["summary_without_PII.json"] = json.dumps(summary).encode()
    output = io.BytesIO()
    with zipfile.ZipFile(output, "w", compression=zipfile.ZIP_DEFLATED) as archive:
        for k, v in contents.items():
            archive.writestr(k, v)
    return output.getvalue(), json.dumps(ident).encode()


class FinalReviewTests(unittest.TestCase):
    def verify(self, modifier=None, accept=False):
        bundle, identity = fixture(modifier)
        if accept:
            result = mod.inspect(bundle, identity, sha(bundle), sha(identity))
            self.assertEqual(result["integrity"], "PASS")
            self.assertEqual(result["status"], "REVIEW_REQUIRED")
            self.assertIs(result["ready_for_import"], False)
        else:
            with self.assertRaises(mod.InvalidBundle):
                mod.inspect(bundle, identity, sha(bundle), sha(identity))

    def test_valid_still_review(self):
        self.verify(accept=True)

    def test_spoof_fiscal_authorization(self):
        self.verify(lambda rows, i, s, r: s.update(import_authorized=True))

    def test_spoof_rectification_approval(self):
        self.verify(lambda rows, i, s, r: rows["R_293_candidates_REVIEW_ONLY.csv"][0].update(import_authorized="TRUE"))

    def test_spoof_bank_evidence(self):
        self.verify(lambda rows, i, s, r: rows["confirmed_charge_without_student_origin_49_REVIEW_ONLY.csv"][0].update(bank_evidence_verified="TRUE"))

    def test_spoof_identity_review(self):
        self.verify(lambda rows, i, s, r: i["items"][0].update(review_status="VERIFIED"))

    def test_wrong_r_count(self):
        self.verify(lambda rows, i, s, r: s.update(unlinked_legacy_R=2))

    def test_duplicate_student_id(self):
        self.verify(lambda rows, i, s, r: i["items"][1].update(enrollment_id=10))

    def test_source_snapshot_mismatch(self):
        self.verify(lambda rows, i, s, r: r.update(source_sha256="2"*64))

    def test_pin_mismatch(self):
        bundle, identity = fixture()
        with self.assertRaises(mod.InvalidBundle):
            mod.inspect(bundle, identity, "0"*64, sha(identity))


if __name__ == "__main__":
    unittest.main()
