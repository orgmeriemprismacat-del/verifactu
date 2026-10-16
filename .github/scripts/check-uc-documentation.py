#!/usr/bin/env python3
"""Validate shared UC navigation and rendered assets; never certify UC semantics."""
import argparse
import hashlib
import json
import re
import sys
import xml.etree.ElementTree as ET
from pathlib import Path

KINDS = (
    ('casos_us', "Casos d'ús", '03-casos-us'),
    ('classes', 'Classes', '04-classes'),
    ('sequencia', 'Seqüència', '05-sequencia'),
    ('activitats', 'Activitats', '06-activitats'),
    ('estats', 'Estats', '07-estats'),
    ('components', 'Components', '08-components'),
)
STATUSES = {'REVISAT_PARCIAL', 'REFERENCIA_NO_REVALIDADA', 'PENDENT', 'NO_APLICA'}
SECTIONS = ('Identificació i estat', 'Fitxa funcional', 'UML',
            'Traçabilitat, proves i evidències', 'Pendents i criteri de tancament',
            'Documents conservats')
FITXA_SECTIONS = (
    'Metadades i fonts', 'Objectiu, abast i variants', 'Actors, rols i permisos',
    'Precondicions', 'Entrades', 'Regles i càlculs', 'Flux principal',
    'Alternatives, errors i recuperació', 'Sortides i postcondicions',
    'Pàgines, apartats i codi', 'Dades, transaccions i integracions',
    'Efectes fiscals i econòmics', 'Comunicacions i privacitat',
    'Auditoria, concurrència i idempotència', 'Acceptació, proves i evidència',
    'Decisions, dependències i pendents',
)


def sha256(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def sha256_lf(path):
    """Source-reference hash stable across text checkouts on Windows/Linux."""
    return hashlib.sha256(path.read_bytes().replace(b'\r\n', b'\n')).hexdigest()


def local_file(folder, relative):
    if not isinstance(relative, str) or not relative or '\\' in relative:
        raise ValueError('Expected a nonempty relative POSIX path')
    if re.match(r'^[a-zA-Z][a-zA-Z0-9+.-]*:', relative) or relative.startswith('/'):
        raise ValueError('Remote/absolute paths are forbidden')
    path = (folder / relative).resolve()
    if not path.is_relative_to(folder.resolve()) or not path.is_file():
        raise ValueError(f'Missing file or path outside dossier: {relative}')
    return path


def link(path, label):
    return f'[{label}](<{path}>)' if ' ' in path else f'[{label}]({path})'


def artifact_text(item):
    if item.get('source_path'):
        return link('../../../' + item['source_path'], 'Document existent')
    return link(item['path'], 'Obrir document') if item['path'] else '**PENDENT**' if item['status'] == 'PENDENT' else '**NO APLICA**'


def render_index(data):
    out = [f"# {data['uc']} · {data['title']}\n\n",
           '## Identificació i estat\n\n',
           f"Format documental: **UC v1** · Perfil: `{data['profile']}` · Revisió de portada: **{data['navigation_date']}**.\n\n",
           data['scope_note'] + '\n\n',
           '**DOCUMENTAT / IMPLEMENTAT / PROVAT / VERIFICAT / DESPLEGAT:** consultar les evidències del tall indicat a cada document. La conformitat de format no certifica exactitud funcional, proves o producció.\n\n',
           '[Norma i plantilla comunes](../../00-governanca-documental/format-dossiers-uc-v1.md) · [Manifest del dossier](dossier.json).\n\n',
           '## Fitxa funcional\n\n']
    fitxa = data['artifacts']['fitxa']
    out += [artifact_text(fitxa), f" — **{fitxa['status']}**. {fitxa['note']}\n\n",
            '## UML\n\n', '| Peça | Document | Estat i cobertura |\n| --- | --- | --- |\n']
    for key, label, _ in KINDS:
        item = data['artifacts'][key]
        out.append(f"| {label} | {artifact_text(item)} | **{item['status']}** · {item['note']} |\n")
    if data.get('gallery'):
        out.append('\n' + link(data['gallery'], 'Galeria amb tots els diagrames visibles') + '.\n')
    if data.get('viewer'):
        out.append('\n' + link(data['viewer'], 'Visor HTML complementari descarregable') + '. A GitHub, consultar els documents Markdown i SVG de la taula; el fitxer HTML no es publica com a web automàticament.\n')
    out += ['\n## Traçabilitat, proves i evidències\n\n']
    if not data['evidence']:
        out.append('**PENDENT de revisió específica.** Consultar els documents conservats; no s\'atribueix cap prova nova en aquesta homogeneïtzació.\n')
    for item in data['evidence']:
        out.append(f"- {link(item['path'], item['label'])}: {item['note']}\n")
    if data.get('existing_sources'):
        out.append('\nDocuments existents conservats a `documentacio/`, pendents de revalidació en aquest lot:\n\n')
        for item in data['existing_sources']:
            out.append(f"- {link('../../../' + item['path'], item['label'])} — {item['status']}.\n")
    if data.get('historical_sources'):
        out.append('\nAntecedents enllaçats, **sense promoció ni revalidació del contingut històric**:\n\n')
        for item in data['historical_sources']:
            out.append(f"- {link('../../../' + item['path'], item['label'])} — {item['status']}.\n")
    out += ['\n## Pendents i criteri de tancament\n\n', data['pending_note'] + '\n\n',
            'Les peces PENDENT o REFERENCIA_NO_REVALIDADA requereixen revisió de contingut. El control automàtic exigeix un pendent explícit; no el dona per resolt.\n\n',
            '## Documents conservats\n\n']
    previous = data.get('previous_readme')
    if previous:
        out.append(f"{link(previous['path'], 'Portada anterior conservada íntegra')} · SHA-256 `{previous['sha256']}`. La nova portada substitueix només la navegació; les decisions, els estats i els límits del contingut anterior no queden derogats.\n\n")
    for item in data['documents']:
        out.append(f"- {link(item['path'], item['label'])}\n")
    return ''.join(out)


def validate_svg(path):
    text = path.read_text(encoding='utf-8')
    if '<!DOCTYPE' in text.upper() or '<!ENTITY' in text.upper():
        raise ValueError(f'Unsafe XML declaration: {path.name}')
    node = ET.fromstring(text)
    if node.tag.rsplit('}', 1)[-1] != 'svg':
        raise ValueError(f'Not SVG: {path.name}')
    for element in node.iter():
        tag = element.tag.rsplit('}', 1)[-1]
        if tag in {'script', 'foreignObject', 'iframe', 'animate', 'set'}:
            raise ValueError(f'Active/nonportable SVG element {tag}: {path.name}')
        for attr, value in element.attrib.items():
            name = attr.rsplit('}', 1)[-1].lower()
            if name.startswith('on') or (name in {'href', 'src'} and not value.startswith('#')):
                raise ValueError(f'Active/external SVG attribute: {path.name}')
    if re.search(r'@import|url\(\s*[\'\"]?(?:https?:|//|file:|data:)', text, re.I):
        raise ValueError(f'External SVG resource: {path.name}')


def validate_dossier(folder):
    errors = []
    try:
        data = json.loads((folder / 'dossier.json').read_text(encoding='utf-8'))
        if data['format_version'] != 1 or data['profile'] not in {'index-v1', 'rendered-v1', 'scaffold-v1', 'reference-v1'}:
            raise ValueError('Unknown format/profile')
        if data['uc'] != folder.name or not re.fullmatch(r'UC-\d{3}(?:-\d{3})?[a-z]?', data['uc']):
            raise ValueError('UC identity differs from folder')
        for field in ['title', 'scope_note', 'pending_note', 'navigation_date']:
            if not isinstance(data[field], str) or not data[field].strip() or '{{' in data[field]:
                raise ValueError(f'Missing/unfilled {field}')
        if not re.fullmatch(r'\d{4}-\d{2}-\d{2}', data['navigation_date']):
            raise ValueError('Invalid navigation date')
        if set(data['artifacts']) != {'fitxa', *(key for key, _, _ in KINDS)}:
            raise ValueError('The seven artifact slots are required')
        for key, item in data['artifacts'].items():
            if item['status'] not in STATUSES or not isinstance(item['note'], str) or not item['note'].strip():
                raise ValueError(f'{key}: invalid status or missing reason')
            if '|' in item['note'] or '\n' in item['note']:
                raise ValueError(f'{key}: note would break common table')
            if item.get('source_path'):
                known = {source['path'] for source in data.get('historical_sources', []) + data.get('existing_sources', [])}
                allowed = ('documentacio-pendent-validacio/', 'documentacio/06-fitxes-funcionals/', 'documentacio/07-uml-integrat/')
                if item['source_path'] not in known or not item['source_path'].startswith(allowed):
                    raise ValueError(f'{key}: source must be a registered historical document')
                local_file(folder.parents[2], item['source_path'])
                if item['status'] != 'REFERENCIA_NO_REVALIDADA':
                    raise ValueError(f'{key}: historical presence does not establish a reviewed status')
            elif item['path']:
                local_file(folder, item['path'])
            elif item['status'] not in {'PENDENT', 'NO_APLICA'}:
                raise ValueError(f'{key}: document required for claimed status')
        for optional in ('gallery', 'viewer'):
            if data.get(optional):
                local_file(folder, data[optional])
        for item in data['documents'] + data['evidence']:
            local_file(folder, item['path'])
            if not item['label'].strip():
                raise ValueError('Missing descriptive link label')
        for source in data.get('historical_sources', []):
            if not source['path'].startswith('documentacio-pendent-validacio/'):
                raise ValueError('Historical reference must stay in the historical documentation tree')
            historical = local_file(folder.parents[2], source['path'])
            if source['status'] != 'NO_REVALIDAT' or sha256_lf(historical) != source['sha256_lf']:
                raise ValueError('Historical reference status/hash mismatch')
        for source in data.get('existing_sources', []):
            if not source['path'].startswith(('documentacio/06-fitxes-funcionals/', 'documentacio/07-uml-integrat/')):
                raise ValueError('Retained reference must stay in the existing functional/UML trees')
            retained = local_file(folder.parents[2], source['path'])
            if source['status'] != 'NO_REVALIDAT' or sha256_lf(retained) != source['sha256_lf']:
                raise ValueError('Retained reference status/hash mismatch')
        previous = data.get('previous_readme')
        if previous and sha256(local_file(folder, previous['path'])) != previous['sha256']:
            raise ValueError('Previous README changed: custody hash mismatch')
        readme = (folder / 'README.md').read_text(encoding='utf-8')
        if readme != render_index(data):
            raise ValueError('README differs from common format; update dossier.json and use --write-index')
        if re.findall(r'^## (.+)$', readme, re.M) != list(SECTIONS):
            raise ValueError('Common sections/order differ')
        if re.search(r'https?://(?:localhost|127\.0\.0\.1)|file://|[A-Z]:[\\/]', readme, re.I):
            raise ValueError('README depends on a local machine')
        if data['profile'] in {'rendered-v1', 'scaffold-v1'}:
            fitxa = local_file(folder, data['artifacts']['fitxa']['path']).read_text(encoding='utf-8')
            expected_headings = [f'{i}. {label}' for i, label in enumerate(FITXA_SECTIONS, 1)]
            if re.findall(r'^## (.+)$', fitxa, re.M) != expected_headings:
                raise ValueError('Functional card differs from the sixteen common sections')
        if data['profile'] == 'scaffold-v1':
            if not data.get('historical_sources') or not data.get('catalogue_id'):
                raise ValueError('Scaffold needs canonical ID and historical references')
            if any(item['status'] != 'PENDENT' for item in data['artifacts'].values()):
                raise ValueError('Scaffold must not claim reviewed/completed artifacts')
            for key, _, _ in KINDS:
                doc = local_file(folder, data['artifacts'][key]['path']).read_text(encoding='utf-8')
                if '## DESENVOLUPAT' not in doc or '## FINAL' not in doc or 'PENDENT' not in doc:
                    raise ValueError('Scaffold UML needs separate pending developed/final sections')
        if data['profile'] == 'reference-v1':
            if not data.get('historical_sources') or not data.get('catalogue_id'):
                raise ValueError('Reference index needs canonical ID and historical documents')
            for key, item in data['artifacts'].items():
                if item['path'] or item['status'] not in {'PENDENT', 'REFERENCIA_NO_REVALIDADA'}:
                    raise ValueError('Reference index must link existing documents without duplicate local templates')
                if item['status'] == 'REFERENCIA_NO_REVALIDADA' and not item.get('source_path'):
                    raise ValueError('An existing artifact must link its source')
        if data['profile'] == 'rendered-v1':
            manifest = json.loads(local_file(folder, data['render_manifest']).read_text(encoding='utf-8'))
            if manifest['uc'] != data['uc']:
                raise ValueError('Render manifest UC mismatch')
            style = folder.parent.parent / '00-governanca-documental/mermaid-config.json'
            if manifest['style_profile'] != 'uc-v1' or sha256(style) != manifest['style_config_sha256']:
                raise ValueError('Common render style changed; regenerate assets and evidence')
            expected = {stem + '-' + view for key, _, stem in KINDS
                        if data['artifacts'][key]['status'] != 'NO_APLICA' for view in ('actual', 'final')}
            rows = manifest['diagrams']
            if len(rows) != len(expected) or {row['stem'] for row in rows} != expected:
                raise ValueError('Missing/duplicate developed or final render')
            for row in rows:
                source = local_file(folder, row['source'])
                svg = local_file(folder, row['svg'])
                if sha256(source) != row['source_sha256'] or sha256(svg) != row['svg_sha256']:
                    raise ValueError(f'Render hash mismatch: {row["stem"]}')
                validate_svg(svg)
                key = next(key for key, _, stem in KINDS if row['stem'].startswith(stem + '-'))
                doc = local_file(folder, data['artifacts'][key]['path']).read_text(encoding='utf-8')
                if row['svg'] not in doc or row['source'] not in doc:
                    raise ValueError(f'SVG and source not linked in type document: {row["stem"]}')
    except (OSError, ValueError, KeyError, TypeError, ET.ParseError, StopIteration) as exc:
        errors.append(f'{folder.name}: {exc}')
    return errors


def validate_catalogue(root, folders):
    errors = []
    try:
        base = root / 'documentacio/04-casos-us'
        data = json.loads((base / 'cataleg.json').read_text(encoding='utf-8'))
        ids = [item['id'] for item in data['cases']]
        if len(ids) != data['expected_count'] or len(ids) != len(set(ids)):
            raise ValueError('Catalogue count/duplicate mismatch')
        if any(not re.fullmatch(r'UC-\d{3}[a-z]?', uc) for uc in ids):
            raise ValueError('Invalid canonical ID or variant')
        for source in data['sources']:
            path = local_file(root, source['path'])
            if sha256_lf(path) != source['sha256_lf']:
                raise ValueError('Catalogue source hash mismatch')
            if source['kind'] == 'reconciliation_rows':
                source_ids = {row['id'] for row in json.loads(path.read_text(encoding='utf-8-sig'))['rows']}
            elif source['kind'] == 'uc_table':
                source_ids = {f'UC-{int(n):03d}{suffix}' for n, suffix in
                              re.findall(r'^\|\s*UC-(\d{1,3})([a-z]?)\s*\|', path.read_text(encoding='utf-8-sig'), re.M)}
            else:
                raise ValueError('Unknown catalogue source kind')
            if source_ids != set(ids):
                raise ValueError('Catalogue differs from canonical source IDs')
        if not data['sources']:
            raise ValueError('Canonical catalogue sources are required')
        shared = set(data['shared_dossiers'])
        if shared & set(ids):
            raise ValueError('Shared dossier cannot count as a canonical case')
        declared = set(ids) | shared
        present = {folder.name for folder in folders}
        if declared != present:
            raise ValueError(f'Catalogue dossier coverage mismatch: missing={sorted(declared-present)}, unregistered={sorted(present-declared)}')
        for case in data['cases']:
            if case['dossier'] != case['id'] + '/README.md' or not case['title'].strip():
                raise ValueError('Case must have its own exact dossier and title')
            local_file(base, case['dossier'])
            dossier = json.loads((base / case['id'] / 'dossier.json').read_text(encoding='utf-8'))
            if dossier.get('catalogue_id') != case['id']:
                raise ValueError('Dossier canonical identity differs from catalogue')
    except (OSError, ValueError, KeyError, TypeError) as exc:
        errors.append(f'Catalogue: {exc}')
    return errors


def check_all(root):
    base = root / 'documentacio/04-casos-us'
    folders = sorted(p for p in base.iterdir() if p.is_dir() and p.name.startswith('UC-'))
    if not folders:
        return ['No UC dossiers found'], 0
    return ([error for folder in folders for error in validate_dossier(folder)]
            + validate_catalogue(root, folders)), len(folders)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--root', type=Path, default=Path(__file__).resolve().parents[2])
    parser.add_argument('--write-index', action='store_true', help='Explicitly regenerate README from each dossier.json')
    args = parser.parse_args()
    if args.write_index:
        for folder in sorted((args.root / 'documentacio/04-casos-us').glob('UC-*')):
            if folder.is_dir():
                data = json.loads((folder / 'dossier.json').read_text(encoding='utf-8'))
                (folder / 'README.md').write_text(render_index(data), encoding='utf-8', newline='\n')
    errors, count = check_all(args.root)
    if errors:
        print('\n'.join(errors), file=sys.stderr)
        return 1
    print(f'PASS: {count} UC dossiers follow format v1; content/runtime completeness is not certified.')
    return 0


if __name__ == '__main__':
    sys.exit(main())
