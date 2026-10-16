#!/usr/bin/env python3
"""Index canonical UC documentation in place; preserve functional/UML sources."""
import argparse
import importlib.util
import json
import re
from collections import Counter
from pathlib import Path

import sys
sys.dont_write_bytecode = True

spec = importlib.util.spec_from_file_location('uc_docs', Path(__file__).with_name('check-uc-documentation.py'))
guard = importlib.util.module_from_spec(spec)
spec.loader.exec_module(guard)
DATE = '2026-10-16'
RECON = '00-control/03-inventaris/reconciliacio-uc-2026-10-12/reconciliacio.json'
MASTER = 'documentacio-pendent-validacio/04-estat-final/33-casos-us-sif.md'
HISTORY = 'documentacio-pendent-validacio/07-uml-integrat'
TASKS = (
    ('P01', 'Llegir i revalidar antecedents, abast i variants.'),
    ('P02', 'Recuperar decisions i PR vigents, amb dependències i font d’aprovació.'),
    ('P03', 'Inventariar pàgines, apartats, actors i permisos efectius.'),
    ('P04', 'Contrastar codi, mètodes, dades, transaccions i integracions per commit.'),
    ('P05', 'Completar fitxa i matriu de traçabilitat amb fonts concretes.'),
    ('P06', 'Revisar UML DESENVOLUPAT i FINAL per acció; justificar NO_APLICA si pertoqui.'),
    ('P07', 'Executar proves pertinents i vincular-ne evidències i límits.'),
    ('P08', 'Revisar diferències, decisions pendents i criteri de tancament separat del desplegament.'),
)


def write(path, text):
    path.write_text(text, encoding='utf-8', newline='\n')


def write_json(path, data):
    write(path, json.dumps(data, ensure_ascii=False, indent=2) + '\n')


def historical_sources(root, row):
    sheet = guard.local_file(root, row['historical_sheet'])
    if not row['historical_sheet'].startswith('documentacio-pendent-validacio/06-fitxes-funcionals/'):
        raise ValueError('Unexpected historical sheet location')
    prefix = 'uc-' + row['id'][3:]
    diagrams = sorted(p for p in (root / HISTORY).glob(prefix + '*.md')
                      if re.match(re.escape(prefix) + r'(?:-|\.md$)', p.name))
    sources = []
    for path in [sheet, *diagrams]:
        sources.append({'path': path.relative_to(root).as_posix(),
                        'label': 'Fitxa funcional històrica' if path == sheet else path.stem,
                        'status': 'NO_REVALIDAT', 'sha256_lf': guard.sha256_lf(path)})
    return sources


def source_links(sources):
    return '\n'.join('- ' + guard.link('../../../' + item['path'], item['label']) + ' — NO REVALIDAT.' for item in sources)


def existing_sources(root, row):
    """Retained documents in documentacio/ also belong in the source inventory."""
    prefix = 'uc-' + row['id'][3:]
    result = []
    for area in ('06-fitxes-funcionals', '07-uml-integrat'):
        for path in sorted((root / 'documentacio' / area).glob(prefix + '*.md')):
            if re.match(re.escape(prefix) + r'(?:-|\.md$)', path.name):
                result.append({'path': path.relative_to(root).as_posix(),
                               'label': path.stem, 'status': 'NO_REVALIDAT',
                               'sha256_lf': guard.sha256_lf(path)})
    return result


def reference_artifacts(root, sources):
    """Locate existing documents; presence and currency remain separate."""
    patterns = {
        'casos_us': r'\busecase\b|^#{1,6}[^\n]*casos? d[’\x27]?\s*[úu]s',
        'classes': r'classDiagram|^\s*class\s+\w+\s*\{',
        'sequencia': r'sequenceDiagram|^\s*participant\s',
        'activitats': r'^#{1,6}[^\n]*activitat|^\s*start\s*$',
        'estats': r'stateDiagram|^\s*state\s+|^#{1,6}[^\n]*(?:diagrama|uml)[^\n]*estats',
        'components': r'^\s*component\s+|^#{1,6}[^\n]*(?:diagrama|uml)[^\n]*components',
    }
    dedicated = {'classes': 'classes', 'sequencia': 'sequenc', 'activitats': 'activitat',
                 'estats': 'estats', 'components': 'components', 'casos_us': 'casos-us'}
    sheet = next(source for source in sources if '/06-fitxes-funcionals/' in source['path'])
    artifacts = {'fitxa': {'path': None, 'source_path': sheet['path'],
                         'status': 'REFERENCIA_NO_REVALIDADA',
                         'note': 'La fitxa funcional ja existeix; pendent de revalidar-ne la vigència i el contingut, no de crear-la.'}}
    uml = [source for source in sources if '/07-uml-integrat/' in source['path']]
    for key, label, _ in guard.KINDS:
        candidates = [source for source in uml if re.search(patterns[key],
                      (root / source['path']).read_text(encoding='utf-8-sig'), re.I | re.M)]
        candidates.sort(key=lambda source: (
            0 if dedicated[key] in Path(source['path']).name else 1,
            0 if source['path'].startswith('documentacio/') else 1,
            1 if re.search(r'auditoria|revalidacio|plantilla|inventari|hardening', Path(source['path']).name) else 0,
            source['path']))
        if candidates:
            artifacts[key] = {'path': None, 'source_path': candidates[0]['path'],
                              'status': 'REFERENCIA_NO_REVALIDADA',
                              'note': 'Document o apartat UML existent localitzat; pendent de revalidar-ne abast, vistes i vigència.'}
        else:
            artifacts[key] = {'path': None, 'status': 'PENDENT',
                              'note': 'Peça específica no localitzada per nom/notació en els antecedents indexats; cal comprovar-la manualment.'}
    return artifacts


def create_reference_index(root, folder, row, sources):
    folder.mkdir(exist_ok=True)
    artifacts = reference_artifacts(root, sources)
    gallery = [f"# {row['id']} · UML existent\n\n[Portada](README.md) · [Pla de revisió](02-tracabilitat-i-pendents.md)\n\nAquest índex obre els documents que ja existeixen a les altres carpetes. **Document existent pendent de revalidació** no vol dir diagrama absent. No es copien ni substitueixen les fonts originals.\n\n| Peça | Document existent | Estat |\n| --- | --- | --- |\n"]
    for key, label, _ in guard.KINDS:
        item = artifacts[key]
        gallery.append(f"| {label} | {guard.artifact_text(item)} | {item['status']} |\n")
    gallery.append('\n## Tots els documents integrats i complementaris\n\n' + source_links([source for source in sources if '/07-uml-integrat/' in source['path']]) + '\n\nLa presència de notació o d’un apartat és una localització documental, no una revalidació del contingut ni del desplegament.\n')
    write(folder / '01-uml.md', ''.join(gallery))
    trace = f"# {row['id']} · Pla de revisió de documentació existent\n\n**REFERÈNCIES INDEXADES · CONTINGUT PENDENT DE REVALIDACIÓ.** La fitxa i l’UML ja estan escrits en les rutes enllaçades. Aquest dossier els agrupa sense crear una segona fitxa o una segona sèrie de diagrames buits.\n\n[Portada](README.md) · [Fitxa funcional existent](../../../{artifacts['fitxa']['source_path']}) · [Índex UML existent](01-uml.md)\n\n## Documents existents\n\n{source_links(sources)}\n\n## Feina que continua pendent\n\n| Pas | Feina | Estat |\n| --- | --- | --- |\n"
    trace += ''.join(f'| {key} | {task} | PENDENT DE REVISIÓ |\n' for key, task in TASKS)
    trace += '\n## Criteri de revisió\n\nDistingir ORIGINAL, ACTUAL PRODUCCIÓ, DESENVOLUPAT i FINAL segons les fonts de cada document. Revisar contingut, decisions, commit i proves; no repetir de zero allò que ja existeix. Les peces no localitzades per l’índex requereixen cerca manual abans de donar-les per absents. No s’ha auditat el runtime ni canviat decisions funcionals en aquesta indexació.\n'
    write(folder / '02-tracabilitat-i-pendents.md', trace)
    return {
        'format_version': 1, 'uc': row['id'], 'catalogue_id': row['id'], 'title': row['title'],
        'profile': 'reference-v1', 'navigation_date': DATE,
        'scope_note': '**DOCUMENTACIÓ EXISTENT INDEXADA · VIGÈNCIA PENDENT DE REVALIDAR.** Els enllaços principals obren la fitxa i els UML de les seves carpetes originals. Aquest dossier només agrupa referències i feina pendent; no substitueix el material existent ni n’aprova el contingut.',
        'artifacts': artifacts, 'gallery': '01-uml.md', 'viewer': None, 'render_manifest': None,
        'evidence': [{'path': '02-tracabilitat-i-pendents.md', 'label': 'Pla de revisió i referències', 'note': 'Índex de documents existents i feina pendent; sense nova prova funcional.'}],
        'pending_note': 'Revalidar la documentació existent amb les decisions, PR, codi i proves vigents. Només completar o crear allò que es confirmi que manca després de llegir els documents. No confondre existència documental amb vigència, implementació o desplegament.',
        'previous_readme': None,
        'documents': [{'path': '01-uml.md', 'label': 'Índex de UML existents'}, {'path': '02-tracabilitat-i-pendents.md', 'label': 'Pla de revisió i referències'}],
        'historical_sources': [source for source in sources if source['path'].startswith('documentacio-pendent-validacio/')],
        'existing_sources': [source for source in sources if source['path'].startswith('documentacio/')],
        'preparation': {'date': DATE, 'status': 'REFERENCIES_INDEXADES_PENDENTS_REVISIO',
                        'tasks': [{'id': key, 'task': task, 'status': 'PENDENT'} for key, task in TASKS]},
    }


def prepare(root, apply=False):
    base = root / 'documentacio/04-casos-us'
    reconciliation = json.loads(guard.local_file(root, RECON).read_text(encoding='utf-8-sig'))
    rows = reconciliation['rows']
    ids = [row['id'] for row in rows]
    master_ids = {f'UC-{int(n):03d}{suffix}' for n, suffix in re.findall(r'^\|\s*UC-(\d{1,3})([a-z]?)\s*\|', guard.local_file(root, MASTER).read_text(encoding='utf-8-sig'), re.M)}
    if len(ids) != 142 or len(set(ids)) != 142 or set(ids) != master_ids:
        raise ValueError('Canonical sources disagree or no longer contain exactly 142 IDs; reconcile before preparing')
    if {uc for uc in ids if not re.search(r'[a-z]$', uc)} != {f'UC-{n:03d}' for n in range(1, 130)}:
        raise ValueError('Numeric catalogue differs from 001–129')
    sources = {row['id']: historical_sources(root, row) for row in rows}
    retained = {row['id']: existing_sources(root, row) for row in rows}
    existing = {p.name for p in base.glob('UC-*') if p.is_dir()}
    shared = sorted(existing - set(ids))
    if shared != ['UC-015-016']:
        raise ValueError('Unknown noncanonical dossier; classify before preparing')
    missing = set(ids) - existing
    print(f'Canonical: 142 IDs (129 numeric, 13 variants); existing individual: {len(existing & set(ids))}; new reference indexes: {len(missing)}; shared: {len(shared)}.')
    if not apply:
        return {'planned_new': len(missing)}
    for row in rows:
        folder = base / row['id']
        if folder.exists():
            # Refuse to adopt an unmanaged/incomplete directory silently.
            data = json.loads((folder / 'dossier.json').read_text(encoding='utf-8'))
            data['catalogue_id'] = row['id']
            data['historical_sources'] = sources[row['id']]
            data['existing_sources'] = retained[row['id']]
            if data['profile'] == 'index-v1':
                fallback = reference_artifacts(root, retained[row['id']] + sources[row['id']])
                for key, item in data['artifacts'].items():
                    if not item['path'] and not item.get('source_path') and fallback[key].get('source_path'):
                        data['artifacts'][key] = fallback[key]
        else:
            data = create_reference_index(root, folder, row, retained[row['id']] + sources[row['id']])
        write_json(folder / 'dossier.json', data)
        write(folder / 'README.md', guard.render_index(data))
    catalogue = {
        'date': DATE, 'expected_count': 142, 'numeric_count': 129, 'variant_count': 13,
        'source_baseline': reconciliation['baseline'],
        'sources': [{'path': path, 'kind': kind, 'sha256_lf': guard.sha256_lf(root / path)}
                    for path, kind in [(RECON, 'reconciliation_rows'), (MASTER, 'uc_table')]],
        'shared_dossiers': shared,
        'cases': [{'id': row['id'], 'title': row['title'], 'dossier': row['id'] + '/README.md'} for row in rows],
        'not_included': 'Candidats sense ID, famílies candidates i ampliacions de la reconciliació: no són UC noves aprovades.'}
    write_json(base / 'cataleg.json', catalogue)
    profiles = Counter(json.loads((base / uc / 'dossier.json').read_text(encoding='utf-8'))['profile'] for uc in ids)
    index = '# Dossiers dels casos d’ús · Catàleg complet\n\n[Format comú i plantilles](../00-governanca-documental/format-dossiers-uc-v1.md) · [Catàleg verificable](cataleg.json) · [Preparació i límits](../00-governanca-documental/preparacio-cataleg-uc-2026-10-16.md).\n\n'
    index += f'**142 identificadors canònics: 129 casos numèrics i 13 variants.** Tots tenen dossier propi; UC-015-016 es conserva com a dossier compartit i no suma un identificador canònic. Preparació del {DATE}.\n\n'
    index += f"{profiles['reference-v1']} índexs amb enllaç directe a fitxes i UML ja existents en altres carpetes; {profiles['index-v1']} dossiers heretats indexats; {profiles['rendered-v1']} dossiers amb UML renderitzat i contingut encara parcial. Les referències no revaliden el contingut, però no representen peces absents.\n\n"
    if (root / 'documentacio/00-governanca-documental/revisio-funcional-139-uc-2026-10-16.md').is_file():
        index += '**Continuació del 16/10:** [primera passada funcional parcial dels altres 139 casos](../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.md). Observacions específiques, components, dependències i criteris; no és tancament exhaustiu ni certificació de proves/entorn.\n\n'
    if (root / 'documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.md').is_file():
        index += '**Contrast de flux posterior:** [correccions directes de fitxes i cobertura UML](../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.md). Deu casos amb tres fragments gràfics DESENVOLUPAT reescrits i SVG; revisió gràfica detallada dels altres 129 encara pendent.\n\n'
    index += '| UC | Denominació canònica | Perfil | Antecedents |\n| --- | --- | --- | --- |\n'
    for row in rows:
        data = json.loads((base / row['id'] / 'dossier.json').read_text(encoding='utf-8'))
        index += f"| [{row['id']}]({row['id']}/README.md) | {row['title'].replace('|', '/')} | `{data['profile']}` | {len(data['historical_sources'])} referències NO REVALIDADES |\n"
    index += '\n## Dossier compartit\n\n- [UC-015-016 · circuits compartits PACK/GRUP](UC-015-016/README.md). No és un nou ID.\n\n## Fora del catàleg\n\nEls [candidats, ampliacions i casos sense ID](../../00-control/03-inventaris/reconciliacio-uc-2026-10-12/casos-fora-cataleg.md) es conserven pendents de formalitzar. No s’han creat IDs ni decidit el seu tractament.\n'
    write(base / 'README.md', index)
    return {'created': len(missing), 'canonical_dossiers': 142, 'shared_dossiers': len(shared), 'profiles': dict(profiles)}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--root', type=Path, default=Path(__file__).resolve().parents[2])
    parser.add_argument('--write', action='store_true', help='Create missing reference indexes and update only common indexes/manifests')
    args = parser.parse_args()
    print(json.dumps(prepare(args.root, args.write), ensure_ascii=False))


if __name__ == '__main__':
    main()
