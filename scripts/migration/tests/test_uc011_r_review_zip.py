"""Synthetic, read-only regression tests. No real invoice IDs or private CSVs."""
from __future__ import annotations

import csv
import hashlib
import io
import json
from pathlib import Path
import sys
import unittest
import zipfile

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
import verify_uc011_r_review_zip as guard

U1 = '11111111-2222-3333-4444-555555555555'
U2 = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'
R = [
    ['100', 'R2024/1', 'Asso', '90', '2024-01-01 00:00:00', '1',
     '50', U1, 'A2024/10', guard.STATES[0], '', '', 'FALSE'],
    ['101', 'R2024/2', 'Asso', '91', '2024-01-02 00:00:00', '2',
     '51|52', U2+'|', 'A2024/11|', guard.STATES[1], '', '', 'FALSE'],
    ['102', 'R2024/3', '', '92', 'NULL', '1',
     '53', U1, 'A2024/12', guard.STATES[2], '', '', 'FALSE'],
]
D = [
    ['10', 'A2024/10', U1, 'A2024/10',
     '2024-01-01 00:00:00', 'NULL', 'REVIEW_ONLY_NO_UPDATE'],
]


def csv_bytes(headers: tuple[str, ...], rows: list[list[str]]) -> bytes:
    data = io.StringIO(newline='')
    writer = csv.writer(data, lineterminator='\n')
    writer.writerow(headers)
    writer.writerows(rows)
    return data.getvalue().encode('utf-8')


def make_zip(*, rows=None, dates=None, summary_mut=None,
             more=None, r_fields=guard.R_FIELDS) -> bytes:
    rows = [list(x) for x in (R if rows is None else rows)]
    dates = [list(x) for x in (D if dates is None else dates)]
    r_data = csv_bytes(r_fields, rows)
    d_data = csv_bytes(guard.DATE_FIELDS, dates)
    summary = {
        'source_sha256': 'a'*64,
        'sif_zip_sha256': 'b'*64,
        'report_sha256': hashlib.sha256(r_data).hexdigest(),
        'unlinked_R_invoice_rows': len(rows),
        'existing_payment_date_mismatches': len(dates),
        'classification': {
            s: sum(x[9] == s for x in rows) for s in guard.STATES
        },
        'ready_for_import': False,
        'mode_auto_selected': False,
    }
    if summary_mut is not None:
        summary_mut(summary)
    members = {
        'README_REVISIO.txt': b'UC-011 PRIVATE REVIEW ONLY\n',
        'uc011_R_pendent_review_only.csv': r_data,
        'uc011_existing_payment_date_mismatches_REVIEW_ONLY.csv': d_data,
        'uc011_R_summary_review_only.json': json.dumps(summary).encode(),
    }
    if more:
        members.update(more)
    body = io.BytesIO()
    with zipfile.ZipFile(body, 'w', zipfile.ZIP_DEFLATED) as z:
        for name, content in members.items():
            z.writestr(name, content)
    return body.getvalue()


class Uc011PrivateReviewZipTests(unittest.TestCase):
    def reject(self, payload: bytes) -> None:
        with self.assertRaises((guard.InvalidReviewBundle, ValueError,
                                json.JSONDecodeError, zipfile.BadZipFile)):
            guard.inspect_bytes(payload)

    def test_valid_private_review_allows_missing_sif_candidate_only_in_review(self):
        summary = guard.inspect_bytes(make_zip())
        self.assertEqual(3, summary['rectification_rows'])
        self.assertEqual(4, summary['candidate_original_slots'])
        self.assertEqual(1, summary['candidate_sif_uuids_missing'])
        self.assertFalse(summary['ready_for_import'])
        self.assertFalse(summary['original_sql_snapshot_hashes_externally_verified'])

    def test_fail_if_summary_ready_for_import(self):
        self.reject(make_zip(summary_mut=lambda s: s.update(ready_for_import=True)))

    def test_fail_if_mode_inferred(self):
        rows=[list(x) for x in R]; rows[0][10]='DIFERENCIES'
        self.reject(make_zip(rows=rows))

    def test_fail_if_reason_inferred(self):
        rows=[list(x) for x in R]; rows[0][11]='REVIEWED'
        self.reject(make_zip(rows=rows))

    def test_fail_if_row_authorized(self):
        rows=[list(x) for x in R]; rows[0][12]='TRUE'
        self.reject(make_zip(rows=rows))

    def test_fail_if_source_csv_digest_mismatch(self):
        self.reject(make_zip(summary_mut=lambda s: s.update(report_sha256='0'*64)))

    def test_fail_if_duplicate_rectification_id(self):
        rows=[list(x) for x in R]; rows[1][0]=rows[0][0]
        self.reject(make_zip(rows=rows))

    def test_fail_if_candidate_count_diverges(self):
        rows=[list(x) for x in R]; rows[1][5]='3'
        self.reject(make_zip(rows=rows))

    def test_fail_if_duplicate_candidate_id_in_same_row(self):
        rows=[list(x) for x in R]; rows[1][6]='51|51'
        self.reject(make_zip(rows=rows))

    def test_fail_if_two_candidate_sif_uuids_are_equal(self):
        rows = [list(x) for x in R]
        rows[1][7] = U1+'|'+U1
        rows[1][8] = 'A2024/11|A2024/12'
        self.reject(make_zip(rows=rows))

    def test_fail_if_two_candidate_sif_numbers_are_equal(self):
        rows = [list(x) for x in R]
        rows[1][7] = U1+'|'+U2
        rows[1][8] = 'A2024/11|A2024/11'
        self.reject(make_zip(rows=rows))

    def test_fail_if_schema_adds_personal_column(self):
        self.reject(make_zip(r_fields=guard.R_FIELDS+('billing_nif',)))

    def test_fail_if_unknown_file_or_path_entry(self):
        self.reject(make_zip(more={'../other.csv':b'no'}))

    def test_fail_if_status_not_compatible_with_candidate_count(self):
        rows=[list(x) for x in R]; rows[1][9]=guard.STATES[0]
        self.reject(make_zip(rows=rows))

    def test_fail_if_r_date_is_not_real_calendar_day(self):
        rows = [list(x) for x in R]
        rows[0][4] = '2024-02-30 12:30:00'
        self.reject(make_zip(rows=rows))

    def test_fail_if_mismatch_date_is_not_real_calendar_day(self):
        dates = [list(x) for x in D]
        dates[0][4] = '2024-02-31'
        self.reject(make_zip(dates=dates))

    def test_fail_if_date_action_could_update_original(self):
        dates=[list(x) for x in D]; dates[0][-1]='UPDATE'
        self.reject(make_zip(dates=dates))

    def test_fail_if_unknown_date_identifier_format(self):
        dates=[list(x) for x in D]; dates[0][2]='not-an-uuid'
        self.reject(make_zip(dates=dates))

    def test_fail_if_zip_larger_than_limit(self):
        self.reject(make_zip() + b'X'*(guard.MAX_ZIP+1))


if __name__ == '__main__':
    unittest.main()
