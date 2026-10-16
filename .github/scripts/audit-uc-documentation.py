#!/usr/bin/env python3
"""Audit existing UC references; repair only uniquely relocated documents."""
import argparse
import hashlib
import json
import re
from pathlib import Path


def digest(path):
    return hashlib.sha256(path.read_bytes().replace(b'\r\n', b'\n')).hexdigest()


def relocated(root, path):
    """An existing source always wins; no guessed replacement of code paths."""
    path = path.resolve()
    if not path.is_relative_to(root.resolve()) or path.exists():
        return None
    relative = path.relative_to(root.resolve()).as_posix()
    if not relative.startswith('documentacio/'):
        return None
    candidate = root / 'documentacio-pendent-validacio' / relative[len('documentacio/'):]
    return candidate if candidate.is_file() else None


def audit_file(root, path, repair=False):
    original = path.read_text(encoding='utf-8-sig')
    text = original
    changes = []

    def explicit(match):
        old = match.group(0)
        target = relocated(root, root / old)
        if target:
            new = target.relative_to(root).as_posix()
            changes.append({'old': old, 'new': new, 'kind': 'repository_path'})
            return new
        return old

    text = re.sub(r'(?<![\w/-])documentacio/[A-Za-z0-9_./-]+\.(?:md|json|sql|php|js)(?![\w.-])', explicit, text)

    def markdown(match):
        old = match.group(1)
        if '://' in old or old.startswith(('#', 'mailto:', 'data:')):
            return match.group(0)
        target_text, sep, anchor = old.strip('<>').partition('#')
        target = relocated(root, path.parent / target_text)
        if not target:
            return match.group(0)
        import os
        new = Path(os.path.relpath(target, path.parent)).as_posix() + (sep + anchor if sep else '')
        changes.append({'old': old, 'new': new, 'kind': 'markdown_link'})
        return '](' + new + ')'

    text = re.sub(r'\]\(([^)]+)\)', markdown, text)
    unresolved = []
    source_hashes = []
    for line_no, line in enumerate(text.splitlines(), 1):
        for target in re.findall(r'\]\(([^)]+)\)', line):
            if '://' in target or target.startswith(('#', 'mailto:', 'data:')):
                continue
            file_part = target.strip('<>').split('#')[0]
            if not (path.parent / file_part).resolve().exists():
                unresolved.append({'line': line_no, 'target': target, 'kind': 'markdown_link'})
        source = re.match(r'- (SRC-\d+)\s*\|\s*([^|]+?)\s*\|\s*SHA-256(-LF)?:\s*([0-9a-f]{64})', line)
        if source:
            source_id, reference, lf, expected = source.groups()
            target = (root / reference).resolve()
            if not target.is_relative_to(root.resolve()) or not target.is_file():
                unresolved.append({'line': line_no, 'target': reference, 'source_id': source_id, 'kind': 'source_manifest'})
            else:
                actual = digest(target) if lf else hashlib.sha256(target.read_bytes()).hexdigest()
                source_hashes.append({'source_id': source_id, 'path': reference, 'matches_current_checkout': expected == actual,
                                      'note': 'Diferència de hash pot correspondre a un tall històric; no invalida ni revalida per si sola la font.'})
    if repair and text != original:
        # Preserve BOM/newline convention of each existing document.
        data = path.read_bytes()
        newline = '\r\n' if b'\r\n' in data else '\n'
        output = text.replace('\r\n', '\n').replace('\n', newline).encode('utf-8')
        path.write_bytes((b'\xef\xbb\xbf' if data.startswith(b'\xef\xbb\xbf') else b'') + output)
    return {'path': path.relative_to(root).as_posix(), 'changes': changes, 'unresolved': unresolved,
            'source_hashes': source_hashes, 'status': 'REFERENCIES_COMPROVADES_NO_REVALIDACIO_SEMANTICA'}


def run(root, repair=False):
    base = root / 'documentacio/04-casos-us'
    catalogue = json.loads((base / 'cataleg.json').read_text(encoding='utf-8'))
    rows = []
    documents = {}
    for case in catalogue['cases']:
        data = json.loads((base / case['id'] / 'dossier.json').read_text(encoding='utf-8'))
        paths = sorted({item['path'] for item in data.get('historical_sources', []) + data.get('existing_sources', [])})
        for relative in paths:
            if relative not in documents:
                documents[relative] = audit_file(root, root / relative, repair)
        rows.append({'id': case['id'], 'title': case['title'], 'documents': paths,
                     'unresolved_reference_count': sum(len(documents[name]['unresolved']) for name in paths),
                     'status': 'REFERENCIES_COMPROVADES_CONTINGUT_PENDENT_REVISIO'})
    return {'date': '2026-10-16', 'scope': 'Referències de documentació existent dels 142 IDs; no auditoria semàntica completa ni prova funcional.',
            'canonical_cases': len(rows), 'unique_documents': len(documents),
            'relocated_references': sum(len(doc['changes']) for doc in documents.values()),
            'unresolved_reference_count': sum(len(doc['unresolved']) for doc in documents.values()),
            'repairs_applied': repair, 'cases': rows, 'documents': list(documents.values())}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--root', type=Path, default=Path(__file__).resolve().parents[2])
    parser.add_argument('--repair-moved-references', action='store_true')
    parser.add_argument('--report', type=Path)
    args = parser.parse_args()
    report = run(args.root, args.repair_moved_references)
    if args.report:
        args.report.write_text(json.dumps(report, ensure_ascii=False, indent=2) + '\n', encoding='utf-8', newline='\n')
    print(json.dumps({key: value for key, value in report.items() if key not in {'cases', 'documents'}}, ensure_ascii=False))


if __name__ == '__main__':
    main()
