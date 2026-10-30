#!/usr/bin/env python3
"""Verify one private UC-011 R/date REVIEW_ONLY bundle, never approve imports.

Only structural consistency/technical provenance. No fiscal inference, no PII
printed, no database connection, no archive extraction, no file writes.
"""
from __future__ import annotations

import argparse
import csv
from datetime import datetime
import hashlib
import io
import json
from pathlib import Path
import re
import stat
import sys
import zipfile

FILES = frozenset({
    'README_REVISIO.txt',
    'uc011_R_pendent_review_only.csv',
    'uc011_existing_payment_date_mismatches_REVIEW_ONLY.csv',
    'uc011_R_summary_review_only.json',
})
R_FIELDS = (
    'legacy_rectification_id', 'legacy_num_visible', 'legacy_issuer_code',
    'legacy_group', 'legacy_payment_date', 'candidate_original_count',
    'candidate_original_legacy_ids', 'candidate_original_sif_uuids',
    'candidate_original_sif_numbers', 'status', 'mode', 'reason',
    'import_authorized',
)
DATE_FIELDS = (
    'legacy_invoice_id', 'original_num_visible', 'sif_uuid_factura',
    'sif_num_visible', 'original_payment_date', 'sif_payment_date', 'action',
)
STATES = (
    'SINGLE_ORIGINAL_CANDIDATE_REVIEW',
    'MULTIPLE_ORIGINAL_CANDIDATES',
    'ISSUER_IDENTITY_MISSING_REVIEW',
)
UUID = re.compile(r'[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\Z')
NUMBER = re.compile(r'[ARD][0-9]{4}/[0-9]+\Z')
POSITIVE = re.compile(r'[1-9][0-9]{0,17}\Z')
SHA = re.compile(r'[0-9a-f]{64}\Z')
MAX_ZIP = 8 * 1024 * 1024
MAX_MEMBER = 4 * 1024 * 1024


class InvalidReviewBundle(ValueError):
    pass


def require(ok: bool) -> None:
    if not ok:
        raise InvalidReviewBundle('INVALID_PRIVATE_UC011_REVIEW_BUNDLE')


def csv_rows(data: bytes, required: tuple[str, ...], max_rows: int) -> list[dict[str, str]]:
    require(len(data) <= MAX_MEMBER)
    with io.StringIO(data.decode('utf-8-sig'), newline='') as stream:
        reader = csv.DictReader(stream, strict=True)
        require(reader.fieldnames == list(required))
        rows = []
        for row in reader:
            require(len(rows) < max_rows and None not in row
                    and all(isinstance(row.get(k), str) for k in required))
            rows.append(row)
        return rows


def valid_date(value: str) -> bool:
    if value in ('NULL', '0000-00-00', '0000-00-00 00:00:00'):
        return True  # Legacy date placeholders, not evidence of a real payment.
    if not re.fullmatch(r'[0-9]{4}-[0-9]{2}-[0-9]{2}(?: [0-9]{2}:[0-9]{2}:[0-9]{2})?', value):
        return False
    try:
        parsed = datetime.strptime(value, '%Y-%m-%d' if len(value) == 10 else '%Y-%m-%d %H:%M:%S')
        return parsed.strftime('%Y-%m-%d' if len(value) == 10 else '%Y-%m-%d %H:%M:%S') == value
    except ValueError:
        return False


def inspect_bytes(raw_zip: bytes) -> dict[str, object]:
    require(0 < len(raw_zip) <= MAX_ZIP)
    with zipfile.ZipFile(io.BytesIO(raw_zip)) as archive:
        infos = archive.infolist()
        require(len(infos) == len(FILES)
                and {info.filename for info in infos} == FILES
                and sum(info.file_size for info in infos) <= MAX_MEMBER * 2)
        for info in infos:
            unix_type = (info.external_attr >> 16) & 0o170000
            require(info.file_size <= MAX_MEMBER and not (info.flag_bits & 1)
                    and unix_type != stat.S_IFLNK and not info.is_dir())
        members = {info.filename: archive.read(info) for info in infos}

    summary = json.loads(members['uc011_R_summary_review_only.json'].decode('utf-8'))
    require(isinstance(summary, dict) and summary.get('ready_for_import') is False
            and summary.get('mode_auto_selected') is False
            and isinstance(summary.get('classification'), dict)
            and all(isinstance(summary.get(k), int) and not isinstance(summary[k], bool)
                    for k in ('unlinked_R_invoice_rows', 'existing_payment_date_mismatches'))
            and all(isinstance(summary.get(k), str) and SHA.fullmatch(summary[k])
                    for k in ('source_sha256', 'sif_zip_sha256', 'report_sha256')))
    # The historic report SHA pins the R review CSV bytes, not the JSON.
    require(hashlib.sha256(members['uc011_R_pendent_review_only.csv']).hexdigest()
            == summary['report_sha256'])
    rows = csv_rows(members['uc011_R_pendent_review_only.csv'], R_FIELDS, 1000)
    dates = csv_rows(members['uc011_existing_payment_date_mismatches_REVIEW_ONLY.csv'], DATE_FIELDS, 100)
    require(len(rows) == summary['unlinked_R_invoice_rows']
            and len(dates) == summary['existing_payment_date_mismatches'])
    counts = dict.fromkeys(STATES, 0)
    candidate_counts: dict[str, int] = {}
    missing_uuids = 0
    source_ids = set()
    visible_numbers = set()
    for row in rows:
        status = row['status']
        require(status in counts and row['import_authorized'] == 'FALSE'
                and not row['mode'] and not row['reason']
                and POSITIVE.fullmatch(row['legacy_rectification_id']) is not None
                and NUMBER.fullmatch(row['legacy_num_visible']) is not None
                and row['legacy_num_visible'].startswith('R')
                and valid_date(row['legacy_payment_date']))
        require(row['legacy_rectification_id'] not in source_ids
                and row['legacy_num_visible'] not in visible_numbers)
        source_ids.add(row['legacy_rectification_id'])
        visible_numbers.add(row['legacy_num_visible'])
        ids = row['candidate_original_legacy_ids'].split('|')
        uuids = row['candidate_original_sif_uuids'].split('|')
        numbers = row['candidate_original_sif_numbers'].split('|')
        count = int(row['candidate_original_count']) if POSITIVE.fullmatch(row['candidate_original_count']) else 0
        require(1 <= count <= 20 and len(ids) == len(uuids) == len(numbers) == count
                and len(set(ids)) == count
                and len([x for x in uuids if x]) == len({x for x in uuids if x})
                and len([x for x in numbers if x]) == len({x for x in numbers if x})
                and all(POSITIVE.fullmatch(x) for x in ids)
                and row['legacy_rectification_id'] not in ids)
        if status == STATES[0]:
            require(count == 1 and bool(row['legacy_issuer_code']))
        elif status == STATES[1]:
            require(count > 1 and bool(row['legacy_issuer_code']))
        else:
            require(count == 1 and not row['legacy_issuer_code'])
        for uid, number in zip(uuids, numbers):
            if not uid or not number:
                require(status in (STATES[1], STATES[2]) and not uid and not number)
                missing_uuids += 1
            else:
                require(UUID.fullmatch(uid) is not None and NUMBER.fullmatch(number) is not None
                        and number.startswith(('A', 'D')))
        counts[status] += 1
        candidate_counts[str(count)] = candidate_counts.get(str(count), 0) + 1
    require(counts == summary['classification'])
    seen_dates = set()
    for row in dates:
        require(row['action'] == 'REVIEW_ONLY_NO_UPDATE'
                and POSITIVE.fullmatch(row['legacy_invoice_id']) is not None
                and NUMBER.fullmatch(row['original_num_visible']) is not None
                and UUID.fullmatch(row['sif_uuid_factura']) is not None
                and NUMBER.fullmatch(row['sif_num_visible']) is not None
                and valid_date(row['original_payment_date'])
                and valid_date(row['sif_payment_date'])
                and row['legacy_invoice_id'] not in seen_dates)
        seen_dates.add(row['legacy_invoice_id'])

    return {
        'ok': True, 'uc': 'UC-011', 'read_only': True,
        'ready_for_import': False, 'mode_or_reason_inferred': False,
        'payment_or_invoice_written': False, 'original_document_verified': False,
        'private_bundle_sha256': hashlib.sha256(raw_zip).hexdigest(),
        'entry_sha256': {k: hashlib.sha256(v).hexdigest() for k, v in sorted(members.items())},
        'rectification_rows': len(rows), 'classification': counts,
        'candidate_count_distribution': candidate_counts,
        'candidate_original_slots': sum(int(k) * n for k, n in candidate_counts.items()),
        'candidate_sif_uuids_missing': missing_uuids,
        'payment_date_mismatch_rows': len(dates),
        'authoritative_fiscal_review_completed': False,
        'original_sql_snapshot_hashes_externally_verified': False,
    }


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(description=__doc__)
    ap.add_argument('--private-review-zip', required=True, type=Path)
    ns = ap.parse_args(argv)
    try:
        # Reuse the existing pinned private file guard from the owner's R
        # bundle builder. Do not fork a second path-security implementation.
        from build_uc011_target_review_bundle import private_csv_source
        path = private_csv_source(ns.private_review_zip, 'UNSAFE_PRIVATE_UC011_REVIEW_ZIP')
        if path.stat().st_size > MAX_ZIP:
            raise InvalidReviewBundle('INVALID_PRIVATE_UC011_REVIEW_BUNDLE')
        result = inspect_bytes(path.read_bytes())
        print(json.dumps(result, sort_keys=True))
        return 0
    except (ValueError, OSError, UnicodeError, csv.Error, zipfile.BadZipFile, RuntimeError, KeyError, TypeError, json.JSONDecodeError):
        # No invoice numbers, names, IDs, private paths or exception strings.
        print(json.dumps({'ok': False, 'ready_for_import': False,
                          'error_code': 'INVALID_PRIVATE_UC011_REVIEW_BUNDLE'}))
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
