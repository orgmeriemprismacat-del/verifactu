#!/usr/bin/env python3
"""Package private C43 inputs for the existing offline tools; never run SQL.

The canonical application is obtained separately at the reviewed commit. Owner
PHP files are immutable evidence only. Existing C43 reports and manifests are
copied byte for byte; relocation is handled by a new offline rerun, never edits.
"""
from __future__ import annotations

import argparse
from contextlib import contextmanager
from dataclasses import dataclass
import hashlib
import importlib
import io
import json
import os
from pathlib import Path, PurePosixPath
import re
import stat
import sys
import time
import zipfile

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[1]
CANONICAL = HERE / '4bd-2026-10-29'
ROOT = 'kit-C44'
MANIFEST_NAME = 'reproduction_manifest.json'
OWNER_REF = '126b54e3f1051af3ef550e44be46d2d2eb60da3c'
CODE_BASE = 'b09f9272d346cfb4f387a211ea3e6f71e151e852'
REPORT_SHA = 'e9eb72bc6338bf6490e3a4b9d9fa39fe7f0e4030616a383eada0b2aea399187d'
PRIMARY_ROOT = 'migracio-C43'
PREPARED_DIR = PRIMARY_ROOT + '/preparat/continuation43-prepared-r1'
REPORT_MEMBER = PREPARED_DIR + '/preparation_report.json'
PRIMARY_MANIFEST = PRIMARY_ROOT + '/ARCHIVE_CONTENTS_SHA256.json'
HEX = re.compile(r'[0-9a-f]{64}\Z')
BLOCK = 1024 * 1024


class PackagingError(ValueError):
    pass


def require(condition, code):
    if not condition:
        raise PackagingError(code)


def sha256_file(path):
    digest = hashlib.sha256()
    with Path(path).open('rb') as stream:
        for block in iter(lambda: stream.read(BLOCK), b''):
            digest.update(block)
    return digest.hexdigest()


def safe_relative(name):
    require(isinstance(name, str) and name and '\\' not in name and '\x00' not in name,
            'UNSAFE_MEMBER_PATH')
    value = name[:-1] if name.endswith('/') else name
    require(value and not PurePosixPath(value).is_absolute() and
            all(part not in ('', '.', '..') and ':' not in part
                for part in value.split('/')), 'UNSAFE_MEMBER_PATH')
    return value


def file_identity(path):
    path = Path(path).absolute()
    require(not any(item.is_symlink() for item in (path, *path.parents)),
            'SYMLINK_INPUT_REFUSED')
    info = path.stat()
    require(stat.S_ISREG(info.st_mode) and info.st_nlink == 1,
            'INPUT_MUST_BE_SINGLE_REGULAR_FILE')
    return (info.st_dev, info.st_ino, info.st_size, info.st_mtime_ns,
            info.st_ctime_ns, info.st_mode, info.st_nlink)


def unique_json(raw):
    def pairs(items):
        result = {}
        for key, value in items:
            require(key not in result, 'DUPLICATE_JSON_KEY')
            result[key] = value
        return result
    return json.loads(raw, object_pairs_hook=pairs)


def canonical_helpers(canonical_checkout):
    root = Path(canonical_checkout).absolute()
    require(root.is_dir() and not any(p.is_symlink() for p in (root, *root.parents)),
            'CANONICAL_CHECKOUT_MUST_BE_REGULAR_DIRECTORY')
    canonical = root / 'scripts/migration/4bd-2026-10-29'
    for name in ('prepare_four_db_migration', 'prepare_uc011_material_handoff'):
        loaded = sys.modules.get(name)
        require(loaded is None or Path(loaded.__file__).resolve() == canonical / (name + '.py'),
                'DIFFERENT_CANONICAL_CONTEXT_ALREADY_LOADED')
    if str(canonical) not in sys.path:
        sys.path.insert(0, str(canonical))
    return (importlib.import_module('prepare_four_db_migration'),
            importlib.import_module('prepare_uc011_material_handoff'))


def classification_code_pins(binding, catalog, component_documents):
    """Keep the old catalog and declared consumer hashes authoritative."""
    require(binding['components'] == catalog['component_sha256'],
            'C43_CLASSIFIER_COMPONENTS_DIFFER')
    evidence = binding['evidence']
    by_path = {}
    for item in evidence.values():
        require(item['authority'] == 'CANDIDATE_REPOSITORY',
                'OWNER_FALLBACK_IN_CANONICAL_CODE_CLOSURE')
        name = safe_relative(item['path'])
        require(name not in by_path or by_path[name] == item['sha256'],
                'CLASSIFIER_EVIDENCE_COLLISION')
        by_path[name] = item['sha256']
    for name, expected in catalog['evidence_files_sha256'].items():
        require(expected['authority'] == 'CANDIDATE_REPOSITORY' and
                by_path.get(name) == expected['sha256'], 'C43_CATALOG_EVIDENCE_DIFFERS')
    require(set(component_documents) == set(binding['components']),
            'CLASSIFIER_COMPONENT_DOCUMENT_SET_DIFFERS')
    for document in component_documents.values():
        for reference, expected in document.get('consumer_code_sha256', {}).items():
            require(reference in evidence and evidence[reference]['sha256'] == expected,
                    'DECLARED_CONSUMER_CODE_DIFFERS')
    result = {}
    def add(name, digest):
        safe_relative(name)
        require(isinstance(digest, str) and HEX.fullmatch(digest), 'INVALID_CODE_SHA')
        require(name not in result or result[name] == digest, 'CODE_INPUT_PIN_COLLISION')
        result[name] = digest
    for name, digest in binding['components'].items():
        add('scripts/migration/4bd-2026-10-29/audit_components/' + name, digest)
    for name, digest in by_path.items():
        add(name, digest)
    for name, digest in binding['canonical_sql'].items():
        add(name, digest)
    return dict(sorted(result.items()))


def validated_code_inventory(pipeline, canonical_checkout, owner_checkout, primary):
    binding = pipeline._classification_input_binding('all', owner_checkout)
    with zipfile.ZipFile(primary['path']) as archive:
        catalog = unique_json(archive.read(PREPARED_DIR + '/table_migration_plan.json'))
    base = Path(canonical_checkout) / 'scripts/migration/4bd-2026-10-29/audit_components'
    documents = {}
    for name, expected in binding['components'].items():
        path = base / safe_relative(name)
        record = disk_record(name, path, expected)
        raw = path.read_bytes()
        require(hashlib.sha256(raw).hexdigest() == record.sha256 and
                file_identity(path) == record.identity, 'CLASSIFIER_COMPONENT_CHANGED')
        documents[name] = unique_json(raw)
    pins = classification_code_pins(binding, catalog, documents)
    require(len(pins) == 350, 'C43_CODE_INPUT_PIN_COUNT_DIFFERS')
    return pins


def validate_zip_members(archive):
    seen = set()
    files = {}
    for info in archive.infolist():
        clean = safe_relative(info.filename)
        require(clean not in seen, 'DUPLICATE_OR_COLLIDING_ZIP_MEMBER')
        seen.add(clean)
        mode = info.external_attr >> 16
        require(not stat.S_ISLNK(mode) and not info.flag_bits & 1,
                'SYMLINK_OR_ENCRYPTED_ZIP_MEMBER')
        if info.is_dir():
            require(clean == PRIMARY_ROOT or clean.startswith(PRIMARY_ROOT + '/'),
                    'PRIMARY_DIRECTORY_OUTSIDE_ROOT')
            require(stat.S_IMODE(mode) == 0o700 and
                    stat.S_IFMT(mode) in (0, stat.S_IFDIR), 'UNSAFE_ZIP_DIRECTORY_MODE')
        else:
            require(stat.S_IMODE(mode) == 0o600 and
                    stat.S_IFMT(mode) in (0, stat.S_IFREG), 'UNSAFE_ZIP_FILE_MODE')
            require(clean.startswith(PRIMARY_ROOT + '/'), 'PRIMARY_MEMBER_OUTSIDE_ROOT')
            files[clean] = info
    for name in files:
        require(not any(parent.as_posix() in files
                        for parent in PurePosixPath(name).parents),
                'FILE_DIRECTORY_COLLISION')
    return files


def validate_reference_pins(report, runtime_pins, contract_pins):
    require(report.get('implementation_sha256') == runtime_pins and
            report.get('contract_sha256') == contract_pins,
            'REFERENCE_CODE_OR_CONTRACT_PINS_DIFFER')


def validate_primary_archive(path, expected_sha256, runtime_pins, contract_pins,
                             expected_report_sha256=REPORT_SHA):
    """Validate the old release in place, without extraction or rebinding it."""
    require(isinstance(expected_sha256, str) and HEX.fullmatch(expected_sha256),
            'EXTERNAL_PRIMARY_SHA_REQUIRED')
    path = Path(path).absolute()
    before = file_identity(path)
    require(sha256_file(path) == expected_sha256, 'PRIMARY_ARCHIVE_SHA_DIFFERS')
    with zipfile.ZipFile(path) as archive:
        members = validate_zip_members(archive)
        directories = {safe_relative(info.filename) for info in archive.infolist()
                       if info.is_dir()}
        require(PRIMARY_MANIFEST in members and REPORT_MEMBER in members,
                'PRIMARY_MARKERS_MISSING')
        document = unique_json(archive.read(PRIMARY_MANIFEST))
        require(document.get('format') == 'PRISMA_C43_PRIVATE_ARCHIVE_MANIFEST_V1' and
                isinstance(document.get('files'), dict), 'PRIMARY_MANIFEST_FORMAT')
        require(set(document['files']) == set(members) - {PRIMARY_MANIFEST},
                'PRIMARY_MANIFEST_FILE_SET_DIFFERS')
        records = {}
        for name, info in members.items():
            digest = hashlib.sha256()
            size = 0
            with archive.open(info) as stream:
                for block in iter(lambda: stream.read(BLOCK), b''):
                    digest.update(block)
                    size += len(block)
            record = {'sha256': digest.hexdigest(), 'bytes': size}
            if name != PRIMARY_MANIFEST:
                expected = document['files'][name]
                require(isinstance(expected, dict) and expected.get('mode') == '0600' and
                        expected.get('sha256') == record['sha256'] and
                        expected.get('bytes') == size, 'PRIMARY_MEMBER_SHA_OR_SIZE_DIFFERS')
            records[name] = record
        require(records[REPORT_MEMBER]['sha256'] == expected_report_sha256,
                'REFERENCE_REPORT_SHA_DIFFERS')
        report = unique_json(archive.read(REPORT_MEMBER))
        validate_reference_pins(report, runtime_pins, contract_pins)
    require(file_identity(path) == before and sha256_file(path) == expected_sha256,
            'PRIMARY_ARCHIVE_CHANGED_DURING_VALIDATION')
    return {'path': path, 'identity': before, 'sha256': expected_sha256,
            'files': records, 'directories': directories, 'report': report}


@dataclass
class Record:
    name: str
    sha256: str
    size: int
    path: Path | None = None
    member: str | None = None
    data: bytes | None = None
    identity: tuple | None = None


def disk_record(name, path, expected_sha256=None):
    safe_relative(name)
    path = Path(path).absolute()
    before = file_identity(path)
    digest = sha256_file(path)
    require(expected_sha256 is None or digest == expected_sha256, 'INPUT_SHA_DIFFERS')
    require(file_identity(path) == before, 'INPUT_CHANGED_DURING_HASH')
    return Record(name, digest, before[2], path=path, identity=before)


def tree_records(directory, prefix):
    directory = Path(directory).absolute()
    require(directory.is_dir() and not any(p.is_symlink()
            for p in (directory, *directory.parents)), 'UNSAFE_INPUT_DIRECTORY')
    result = []
    for path in sorted(directory.rglob('*')):
        require(not path.is_symlink(), 'SUPPLEMENT_SYMLINK_REFUSED')
        if path.is_dir():
            continue
        result.append(disk_record(prefix + '/' + path.relative_to(directory).as_posix(), path))
    require(result, 'SUPPLEMENT_INPUT_CLOSURE_EMPTY')
    return result


def tree_inventory(directory):
    root = Path(directory).absolute()
    require(root.is_dir() and not any(p.is_symlink() for p in (root, *root.parents)),
            'UNSAFE_INPUT_DIRECTORY')
    result = {}
    for path in (root, *sorted(root.rglob('*'))):
        require(not path.is_symlink(), 'SUPPLEMENT_SYMLINK_REFUSED')
        info = path.stat()
        require(stat.S_ISDIR(info.st_mode) or stat.S_ISREG(info.st_mode),
                'SPECIAL_INPUT_FILE_REFUSED')
        result[path.relative_to(root).as_posix()] = (
            info.st_dev, info.st_ino, info.st_size, info.st_mtime_ns,
            info.st_ctime_ns, info.st_mode, info.st_nlink)
    return result


def validate_supplement_manifest(records, prefix):
    by_name = {record.name[len(prefix) + 1:]: record for record in records}
    require('manifest.json' in by_name, 'SUPPLEMENT_MANIFEST_MISSING')
    raw = by_name['manifest.json'].path.read_bytes()
    require(hashlib.sha256(raw).hexdigest() == by_name['manifest.json'].sha256,
            'SUPPLEMENT_MANIFEST_CHANGED')
    document = unique_json(raw)
    require(document.get('format') == 'PRISMA_C44_REVIEWED_SUPPLEMENT_INPUT_CLOSURE_V1' and
            isinstance(document.get('files'), list), 'SUPPLEMENT_MANIFEST_FORMAT')
    declared = {}
    for item in document['files']:
        name = safe_relative(item['file'])
        require(name not in declared, 'SUPPLEMENT_DUPLICATE_FILE')
        declared[name] = item
    require(set(declared) == set(by_name) - {'manifest.json'},
            'SUPPLEMENT_FILE_SET_DIFFERS')
    for name, item in declared.items():
        require(item.get('sha256') == by_name[name].sha256 and
                item.get('bytes') == by_name[name].size, 'SUPPLEMENT_FILE_SHA_OR_SIZE_DIFFERS')


def directory_info(name):
    info = zipfile.ZipInfo(name.rstrip('/') + '/')
    info.create_system = 3
    info.external_attr = (stat.S_IFDIR | 0o700) << 16 | 0x10
    return info


def file_info(name):
    info = zipfile.ZipInfo(name)
    info.create_system = 3
    info.external_attr = (stat.S_IFREG | 0o600) << 16
    info.compress_type = zipfile.ZIP_STORED if name.lower().endswith('.zip') else zipfile.ZIP_DEFLATED
    info._compresslevel = 6
    return info


@contextmanager
def record_stream(record, primary):
    if record.member is not None:
        with primary.open(record.member) as stream:
            yield stream
    elif record.path is not None:
        with record.path.open('rb') as stream:
            yield stream
    else:
        yield io.BytesIO(record.data)


def _write_record(archive, record, primary):
    digest = hashlib.sha256()
    size = 0
    with record_stream(record, primary) as source, archive.open(
            file_info(ROOT + '/' + record.name), 'w', force_zip64=True) as output:
        for block in iter(lambda: source.read(BLOCK), b''):
            output.write(block)
            digest.update(block)
            size += len(block)
    require(size == record.size and digest.hexdigest() == record.sha256,
            'SOURCE_CHANGED_DURING_PACKAGING')


def readme_bytes():
    return ("""# Kit privat C44 de reproducció offline

Conté dades personals i pot contenir configuració original sensible. Conservar
fora de Git i del webroot, en una carpeta privada. No aplicar cap SQL a DEV.
No inclou una segona aplicació: cal el checkout canònic revisat, amb el codi de
base C43 """ + CODE_BASE + """ i les eines C44 publicades.

Extreure amb umask 077; directoris 0700 i fitxers 0600. Els reports originals
C43 es conserven byte per byte. Les seves rutes històriques no es reescriuen.
El launcher genera sortides NOVES i vincula correctament les rutes actuals.

Des del checkout amb les eines C44, consultar:
  python3 scripts/migration/reproduce_4bd_release.py --help

Crear separadament un worktree canònic immutable:
  git worktree add --detach /RUTA/CANONICA/C43 """ + CODE_BASE + """

Exemple d'inspecció (SHA_MANIFEST és el SHA extern lliurat amb el kit):
  python3 scripts/migration/reproduce_4bd_release.py --mode inspect \\
    --canonical-checkout /RUTA/CANONICA/C43 \\
    --kit-root /RUTA/PRIVADA/kit-C44 --expected-manifest-sha256 SHA_MANIFEST
Per verificar el subpaquet original, seleccionar --mode verify-prepared.
Per --mode prepare o --mode postflight afegir --out-private amb una ruta NOVA,
fora dels dos checkouts. Conservar els permisos 0700/0600 en extreure.

Amb el SHA extern de reproduction_manifest.json lliurat separadament, usar
el launcher per inspeccionar el kit, verificar el subpaquet C43, repetir prepare
i repetir postflight en directoris privats nous. Prepare reutilitza els sis
originals i els 32 fitxers owner126b només com a evidència. Postflight copia els
quatre exports intactes a la sortida i crea un manifest V2 nou amb rutes
relatives; el V2 original del kit és una plantilla immutable de procedència.

Els fitxers sources/reference-code són referències immutables, no codi per
desplegar. La procedència suplementària conserva fets, inputs i productors
antics per revisar; no executar aquests scripts antics ni reutilitzar permisos,
UUID, signatures o holds de LAB en altres servidors. La requalificació actual
és separada de la custòdia dels artefactes històrics.

Aquest kit reprodueix preparació i comparacions de fitxers, no les actuacions
SQL del laboratori. No necessita cap connexió a BD, desplegament o activació
fiscal. REVIEW és un resultat vàlid de postflight; no significa tota la història
migrada ni autorització d'aplicació real. El pont documental històric continua
sota la propietat UC011 i les revisions materials continuen explícites.
""").encode('utf8')


def build(source_dir, owner_checkout, primary_archive, expected_primary_sha256,
          current_targets_manifest, expected_current_targets_manifest_sha256,
          out_private, reviewed_supplement_inputs, canonical_checkout):
    started = time.monotonic()
    canonical_checkout = Path(canonical_checkout).absolute()
    pipeline, material = canonical_helpers(canonical_checkout)
    runtime, contracts = pipeline.preparation_source_pins()
    require(len(runtime) == 90 and len(contracts) == 58, 'C43_REFERENCE_PIN_COUNTS_DIFFER')
    primary = validate_primary_archive(primary_archive, expected_primary_sha256,
                                       runtime, contracts)
    code_pins = validated_code_inventory(pipeline, canonical_checkout, owner_checkout, primary)
    code_records = [disk_record(name, canonical_checkout / name, digest)
                    for name, digest in code_pins.items()]
    source_dir = Path(source_dir).absolute()
    source_pins = unique_json(pipeline.POSTFLIGHT_PINS.read_bytes())['sources']
    inputs = {}
    for logical, pin in sorted(source_pins.items()):
        candidates = [source_dir / entry['filename'] for entry in
                      (pin, *pin.get('accepted_alternatives', []))]
        selected = [p for p in candidates if p.is_file()]
        require(len(selected) == 1, 'SOURCE_DELIVERY_MISSING_OR_AMBIGUOUS')
        file_identity(selected[0])
        inputs[logical] = selected[0]
    source_hashes = pipeline.validate_inputs(inputs, 'all')
    require(len(inputs) == 6, 'EXACT_SIX_ORIGINALS_REQUIRED')
    owner = material.owner_contract(owner_checkout, OWNER_REF)
    owner_files = owner['reviewed_owner_files']
    require(len(owner_files) == 32 and owner['adapter']['owner_contract_status'] ==
            'REVIEWED_SOURCE_PROFILE_MATCH', 'REVIEWED_OWNER_PROFILE_REQUIRED')
    current = pipeline.load_current_targets_manifest(
        current_targets_manifest, expected_current_targets_manifest_sha256)
    require(current.get('source_context', {}).get('kind') == 'ISOLATED_LABORATORY',
            'LABORATORY_V2_TARGETS_REQUIRED')
    records = [Record(name, item['sha256'], item['bytes'], member=name)
               for name, item in primary['files'].items()]
    for logical, path in sorted(inputs.items()):
        records.append(disk_record('sources/originals/' + path.name, path,
                                   source_hashes[logical]))
    owner_checkout = Path(owner_checkout).absolute()
    for relative, digest in sorted(owner_files.items()):
        safe_relative(relative)
        records.append(disk_record('sources/uc011-reviewed-profile/' + relative,
                                   owner_checkout / relative, digest))
    target_files = {}
    for logical, path in sorted(current['targets'].items()):
        relative = 'lab/targets/' + logical + '-' + path.name
        target_files[logical] = relative
        records.append(disk_record(relative, path, current['hashes'][logical]))
    template = 'lab/current_targets_manifest_c43_lab_v2.json'
    records.append(disk_record(template, current['manifest_path'],
                               expected_current_targets_manifest_sha256))
    supplement_before = tree_inventory(reviewed_supplement_inputs)
    supplements = tree_records(reviewed_supplement_inputs,
                               'sources/reviewed-supplement-provenance')
    validate_supplement_manifest(supplements, 'sources/reviewed-supplement-provenance')
    require(not any(r.sha256 in set(source_hashes.values()) for r in supplements),
            'SUPPLEMENT_DUPLICATES_ORIGINAL_DUMP')
    records.extend(supplements)
    reference = material.SOURCE_ARCHIVE_RENDERER
    reference_path = canonical_checkout / reference
    # The canonical checkout must contain the immutable original reference;
    # this packager never modifies original/ or performs lazy Git/network fetches.
    record = disk_record('sources/reference-code/' + reference, reference_path,
                         material.SOURCE_ARCHIVE_RENDERER_SHA256)
    records.append(record)
    reference_code_files = {reference: {'sha256': record.sha256, 'bytes': record.size,
                                       'delivery_path': record.name}}
    readme = readme_bytes()
    records.append(Record('README_REPRODUCTION_PRIVATE.md', hashlib.sha256(readme).hexdigest(),
                          len(readme), data=readme))
    require(len({r.name for r in records}) == len(records), 'DUPLICATE_KIT_MEMBER')
    manifest = {
        'format': 'PRISMA_4BD_REPRODUCTION_KIT_V1',
        'files': {r.name: {'sha256': r.sha256, 'bytes': r.size}
                  for r in sorted(records, key=lambda r: r.name)},
        'source_dir': 'sources/originals',
        'owner_checkout': 'sources/uc011-reviewed-profile', 'owner_ref': OWNER_REF,
        'reviewed_supplement_provenance': 'sources/reviewed-supplement-provenance',
        'reference_code_files': reference_code_files,
        'prepared_dir': PREPARED_DIR, 'prepared_report_sha256': REPORT_SHA,
        'current_targets': {'template': template,
                            'template_sha256': expected_current_targets_manifest_sha256,
                            'target_files': target_files},
        'intra_as_of': '2026-11-04 16:00:00',
        'reference_runtime_pins': runtime, 'reference_contract_pins': contracts,
        'repo_code_input_pins': code_pins,
        'code_public_base': CODE_BASE,
    }
    raw = (json.dumps(manifest, ensure_ascii=False, sort_keys=True, indent=2) + '\n').encode('utf8')
    manifest_sha = hashlib.sha256(raw).hexdigest()
    records.append(Record(MANIFEST_NAME, manifest_sha, len(raw), data=raw))
    output = Path(out_private).absolute()
    require(not output.exists() and not any(p.is_symlink() for p in (output, *output.parents)),
            'PRIVATE_OUTPUT_MUST_BE_NEW')
    require(not any(output == base or base in output.parents
                    for base in (REPO, canonical_checkout)),
            'PRIVATE_OUTPUT_MUST_BE_OUTSIDE_CHECKOUTS')
    pipeline.private_io.directory(output)
    archive_path = output / 'reproduction-kit-C44_PRIVATE.zip'
    directories = {ROOT, *(ROOT + '/' + name for name in primary['directories'])}
    directories.update(ROOT + '/sources/reviewed-supplement-provenance/' +
                       path.relative_to(Path(reviewed_supplement_inputs)).as_posix()
                       for path in Path(reviewed_supplement_inputs).rglob('*')
                       if path.is_dir())
    for record in records:
        directories.update(p.as_posix() for p in
                           (PurePosixPath(ROOT) / record.name).parents if p.as_posix() != '.')
    with zipfile.ZipFile(primary['path']) as old, zipfile.ZipFile(
            archive_path, 'x', compression=zipfile.ZIP_DEFLATED,
            compresslevel=6, allowZip64=True) as archive:
        archive_path.chmod(0o600)
        for directory in sorted(directories):
            archive.writestr(directory_info(directory), b'')
        for record in sorted(records, key=lambda r: r.name):
            _write_record(archive, record, old)
    archive_path.chmod(0o600)
    wanted = {ROOT + '/' + r.name: r for r in records}
    with zipfile.ZipFile(archive_path) as archive:
        infos = archive.infolist()
        require(len({i.filename for i in infos}) == len(infos), 'DUPLICATE_OUTPUT_MEMBER')
        require({i.filename for i in infos if not i.is_dir()} == set(wanted),
                'OUTPUT_FILE_SET_DIFFERS')
        for info in infos:
            require(stat.S_IMODE(info.external_attr >> 16) ==
                    (0o700 if info.is_dir() else 0o600), 'OUTPUT_MODE_DIFFERS')
            if info.is_dir():
                continue
            digest = hashlib.sha256()
            size = 0
            with archive.open(info) as stream:
                for block in iter(lambda: stream.read(BLOCK), b''):
                    digest.update(block)
                    size += len(block)
            record = wanted[info.filename]
            require(size == record.size and digest.hexdigest() == record.sha256,
                    'OUTPUT_MEMBER_ROUNDTRIP_DIFFERS')
    for record in records:
        if record.path is not None:
            require(file_identity(record.path) == record.identity and
                    sha256_file(record.path) == record.sha256,
                    'INPUT_CHANGED_DURING_BUILD')
    require(file_identity(primary['path']) == primary['identity'] and
            sha256_file(primary['path']) == primary['sha256'], 'PRIMARY_CHANGED_DURING_BUILD')
    validate_reference_pins(primary['report'], *pipeline.preparation_source_pins())
    material.owner_contract(owner_checkout, OWNER_REF)
    for record in code_records:
        require(file_identity(record.path) == record.identity and
                sha256_file(record.path) == record.sha256,
                'CANONICAL_CODE_INPUT_CHANGED_DURING_BUILD')
    require(tree_inventory(reviewed_supplement_inputs) == supplement_before,
            'SUPPLEMENT_TREE_CHANGED_DURING_BUILD')
    receipt = {'format': 'PRISMA_4BD_REPRODUCTION_PACKAGING_RECEIPT_V1',
               'status': 'PASS_PRIVATE_KIT_BYTE_ROUNDTRIP',
               'archive': str(archive_path), 'archive_bytes': archive_path.stat().st_size,
               'archive_sha256': sha256_file(archive_path),
               'manifest_sha256': manifest_sha, 'files': len(records),
               'source_files': len(inputs), 'owner_reference_files': len(owner_files),
               'current_target_files': len(target_files), 'runtime_pins': len(runtime),
               'contract_pins': len(contracts), 'source_bytes_and_identities_unchanged': True,
               'repo_code_input_pins': len(code_pins),
               'canonical_application_copied': False, 'SQL_or_DB_connections': False,
               'seconds': round(time.monotonic() - started, 3)}
    pipeline.private_io.write(output / 'packaging_receipt.json',
                              json.dumps(receipt, indent=2) + '\n')
    return receipt


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    for name in ('source-dir', 'owner-checkout', 'primary-archive',
                 'current-targets-manifest', 'out-private', 'reviewed-supplement-inputs',
                 'canonical-checkout'):
        parser.add_argument('--' + name, type=Path, required=True)
    parser.add_argument('--expected-primary-sha256', required=True)
    parser.add_argument('--expected-current-targets-manifest-sha256', required=True)
    args = parser.parse_args(argv)
    try:
        receipt = build(**vars(args))
    except Exception:
        print(json.dumps({'ok': False, 'code': 'PRIVATE_REPRODUCTION_PACKAGING_BLOCKED'}),
              file=sys.stderr)
        return 2
    print(json.dumps({k: receipt[k] for k in ('status', 'archive_bytes', 'archive_sha256',
                     'manifest_sha256', 'files', 'source_files', 'owner_reference_files',
                     'current_target_files', 'runtime_pins', 'contract_pins')}))
    return 0


if __name__ == '__main__':
    raise SystemExit(main())
