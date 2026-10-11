#!/usr/bin/env python3
"""Offline audit of PrisMa's four DEVELOPMENT databases, from eight SELECT CSV files.

Requires Python 3.9+, no third-party packages and no MySQL cross-host join.
Does NOT connect to a database and NEVER mutates source data.
All output is aggregate counts (no exported student/payment identifiers).
"""
from __future__ import annotations
import argparse
import collections
import csv
import hashlib
import json
from pathlib import Path
from typing import Optional

NAMES = {
    'sif_incidents': {'SIF_INCIDENT_ID', 'UUID_INCIDENT', 'SIF_INCIDENT_ESTAT', 'SIF_INCIDENT_SEVERITAT'},
    'intra_notificacions': {'NOTIFICACIO_ID', 'ORIGEN_SISTEMA', 'ID_EVENT_ORIGEN', 'UUID_INCIDENCIA_SIF', 'ESTAT_ORIGEN', 'SEVERITAT'},
    'intra_notificacions_usuaris': {'NOTIFICACIO_ID', 'USUARI_ID'},
    'sif_factura': {'UUID_FACTURA', 'TIPUS_FACTURA', 'ESTAT_FACTURA', 'ESTAT_AEAT'},
    'sif_fact_rels': {'UUID_FACTURA', 'FACTURA_RELACIONADA', 'SOURCE_TYPE', 'SOURCE_ID'},
    'web_fact_rels': {'FACTURA_RELACIONADA', 'SIF_UUID_FACTURA', 'TIPUS_DOCUMENT'},
    'web_inscripcions': {'ID_INSC', 'FACTURA_RELACIONADA'},
    'gestio_factures': {'LEGACY_ID', 'FACTURA_RELACIONADA'},
}


def norm(value: Optional[str]) -> str:
    return (value or '').strip()


def code(value: Optional[str]) -> str:
    return norm(value).upper()


def uid(value: Optional[str]) -> str:
    return norm(value).lower()


def rows(folder: Path, key: str, problems: list[str], sha: dict[str, str]):
    filename = folder / (key + '.csv')
    if not filename.is_file():
        problems.append(f'missing:{filename.name}')
        return None
    data = filename.read_bytes()
    sha[filename.name] = hashlib.sha256(data).hexdigest()
    if b'\x00' in data:
        problems.append(f'binary_csv:{filename.name}')
        return None
    try:
        decoded = data.decode('utf-8-sig')
        # phpMyAdmin CSV normally uses comma+quoted headers.
        dialect = csv.Sniffer().sniff(decoded[:8192] or ',')
        values = list(csv.DictReader(decoded.splitlines(), dialect=dialect))
    except (UnicodeError, csv.Error, TypeError) as exc:
        problems.append(f'bad_csv:{filename.name}:{exc.__class__.__name__}')
        return None
    if not values and decoded.strip():
        # DictReader returns an empty list for a header-only CSV; that's valid.
        pass
    first = next(csv.reader(decoded.splitlines(), dialect=dialect), [])
    normalized_headers = [code(x) for x in first]
    missing = sorted(NAMES[key] - set(normalized_headers))
    if missing:
        problems.append(f'missing_columns:{filename.name}:{"|".join(missing)}')
        return None
    # Normalize exported header case, preserve values, never log raw rows.
    return [{code(k): v for k, v in row.items()} for row in values]


def reconcile(folder: Path):
    problems: list[str] = []
    sha: dict[str, str] = {}
    sources = {name: rows(folder, name, problems, sha) for name in NAMES}
    metric: dict[str, int] = {}
    for name, entries in sources.items():
        if entries is not None:
            metric[f'{name}.count'] = len(entries)

    inc = sources['sif_incidents']
    notif = sources['intra_notificacions']
    users = sources['intra_notificacions_usuaris']
    if inc is not None and notif is not None:
        byid = {norm(r['SIF_INCIDENT_ID']): r for r in inc}
        matching = set()
        seen = collections.Counter()
        wrong_state = wrong_severity = wrong_uuid = orphan = legacy_key = 0
        for n in notif:
            if code(n['ORIGEN_SISTEMA']) != 'SIF':
                continue
            origin = norm(n['ID_EVENT_ORIGEN'])
            seen[origin] += 1
            if not origin.startswith('INCIDENT:'):
                legacy_key += 1
                continue
            source_id = origin.split(':', 1)[1]
            record = byid.get(source_id)
            if record is None:
                orphan += 1
                continue
            matching.add(source_id)
            wrong_state += int(code(n['ESTAT_ORIGEN']) != code(record['SIF_INCIDENT_ESTAT']))
            wrong_severity += int(code(n['SEVERITAT']) != code(record['SIF_INCIDENT_SEVERITAT']))
            source_uuid, dest_uuid = uid(record['UUID_INCIDENT']), uid(n['UUID_INCIDENCIA_SIF'])
            wrong_uuid += int(source_uuid != dest_uuid)
        metric.update({
            'notif.source_incidents_without_projection': len(set(byid) - matching),
            'notif.orphan_source_id': orphan,
            'notif.legacy_origin_key_needs_mapping': legacy_key,
            'notif.duplicate_origin_key': sum(v - 1 for v in seen.values() if v > 1),
            'notif.stale_status': wrong_state,
            'notif.stale_severity': wrong_severity,
            'notif.uuid_mismatch': wrong_uuid,
        })
    if notif is not None and users is not None:
        recipient_count = collections.Counter(norm(u['NOTIFICACIO_ID']) for u in users)
        notifids = {norm(n['NOTIFICACIO_ID']) for n in notif}
        metric['notif.without_any_recipient'] = sum(
            1 for n in notif if code(n['ORIGEN_SISTEMA']) == 'SIF'
            and recipient_count[norm(n['NOTIFICACIO_ID'])] == 0
        )
        metric['notif.orphan_recipient_assignment'] = sum(
            1 for u in users if norm(u['NOTIFICACIO_ID']) not in notifids
        )
        metric['notif.duplicate_user_assignment'] = sum(
            n - 1 for n in collections.Counter(
                (norm(u['NOTIFICACIO_ID']), norm(u['USUARI_ID'])) for u in users
            ).values() if n > 1
        )
        # Actual permission/revocation needs role membership export or live E2E.

    sf = sources['sif_factura']
    sr = sources['sif_fact_rels']
    wr = sources['web_fact_rels']
    wi = sources['web_inscripcions']
    gf = sources['gestio_factures']
    if sf is not None:
        fact = {uid(r['UUID_FACTURA']): r for r in sf}
        metric['sif.historical_no_verifactu'] = sum(
            1 for r in sf if code(r['ESTAT_FACTURA']) == 'HISTORICAL'
            and code(r['ESTAT_AEAT']) == 'NO_VERIFACTU'
        )
        metric['sif.historical_aeat_mismatch'] = sum(
            1 for r in sf if code(r['ESTAT_FACTURA']) == 'HISTORICAL'
            and code(r['ESTAT_AEAT']) != 'NO_VERIFACTU'
        )
    if sf is not None and wr is not None:
        metric['invoice.web_uuid_missing_sif'] = sum(
            1 for r in wr if uid(r['SIF_UUID_FACTURA']) not in fact
        )
        metric['invoice.web_type_conflict'] = sum(
            1 for r in wr if uid(r['SIF_UUID_FACTURA']) in fact
            and code(r['TIPUS_DOCUMENT']) != (
                'RECTIFICATION' if code(fact[uid(r['SIF_UUID_FACTURA'])]['TIPUS_FACTURA']).startswith('R')
                else 'INVOICE'
            )
        )
        metric['invoice.duplicate_web_group_uuid'] = sum(
            n - 1 for n in collections.Counter(
                (norm(r['FACTURA_RELACIONADA']), uid(r['SIF_UUID_FACTURA'])) for r in wr
            ).values() if n > 1
        )
    if sr is not None and wr is not None:
        web_pairs = {(norm(r['FACTURA_RELACIONADA']), uid(r['SIF_UUID_FACTURA'])) for r in wr}
        sif_pairs = {(norm(r['FACTURA_RELACIONADA']), uid(r['UUID_FACTURA'])) for r in sr
                     if norm(r['FACTURA_RELACIONADA'])}
        metric['invoice.web_pair_not_in_sif_rels'] = len(web_pairs - sif_pairs)
        metric['invoice.sif_group_pair_not_in_web'] = len(sif_pairs - web_pairs)
    if sr is not None and wi is not None:
        inscs = {norm(r['ID_INSC']): norm(r['FACTURA_RELACIONADA']) for r in wi}
        metric['invoice.sif_inscription_missing_web'] = sum(
            1 for r in sr if code(r['SOURCE_TYPE']) == 'INSCRIPCIO'
            and norm(r['SOURCE_ID']) and norm(r['SOURCE_ID']) not in inscs
        )
        metric['invoice.sif_inscription_group_conflict'] = sum(
            1 for r in sr if code(r['SOURCE_TYPE']) == 'INSCRIPCIO'
            and norm(r['SOURCE_ID']) in inscs and norm(r['FACTURA_RELACIONADA'])
            and inscs[norm(r['SOURCE_ID'])]
            and inscs[norm(r['SOURCE_ID'])] != norm(r['FACTURA_RELACIONADA'])
        )
        groups = collections.Counter(norm(r['FACTURA_RELACIONADA']) for r in wi if norm(r['FACTURA_RELACIONADA']))
        metric['invoice.groups_with_multiple_inscriptions'] = sum(1 for v in groups.values() if v > 1)
    if gf is not None and wr is not None:
        web_groups = {norm(r['FACTURA_RELACIONADA']) for r in wr}
        metric['legacy.gestio_factura_group_without_web_bridge'] = sum(
            1 for r in gf if norm(r['FACTURA_RELACIONADA'])
            and norm(r['FACTURA_RELACIONADA']) not in web_groups
        )
        # Historical invoices can be valid without current WEB bridges.

    metrics_without_empty = {k: metric[k] for k in sorted(metric)}
    complete = not problems
    return {
        'ok_for_structural_reconciliation': complete,
        'source': 'user-exported CSV; no live database access',
        'status': 'LOCAL_CSV_RECONCILIATION_ONLY' if complete else 'INCOMPLETE_INPUT',
        'missing_or_invalid': problems,
        'input_sha256': dict(sorted(sha.items())),
        'counts': metrics_without_empty,
        'not_tested': [
            'SIF/INTRANET execution, user authorization and role revocation',
            'invoice semantic/amount/number reconciliation against actual legacy books',
            'historical factura_log mapping; no schema/rows supplied',
            'fiscal validation, MySQL migrations or AEAT transmission',
        ],
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('csv_directory', type=Path)
    parser.add_argument('--output', type=Path, help='Save machine-readable aggregated report')
    args = parser.parse_args()
    result = reconcile(args.csv_directory)
    text = json.dumps(result, ensure_ascii=False, indent=2, sort_keys=True)
    print(text)
    if args.output:
        args.output.write_text(text + '\n', encoding='utf-8')
    return 0 if result['ok_for_structural_reconciliation'] else 2


if __name__ == '__main__':
    raise SystemExit(main())
