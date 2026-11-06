"""Build one self-contained PHP CLI file from pinned canonical sources."""
import argparse
import base64
import hashlib
import io
import json
from pathlib import Path
import zipfile

EXPECTED = {
    'scripts/migration/4bd-2026-10-29/additive_schema_runner.py': 'f9aef23646d17adef01620760511a95ffc5f8d3e80d71be7be90b9f69e9b8a9c',
    'scripts/migration/4bd-2026-10-29/idpag_allocator_contract.py': 'ee3f8626a1936a1f68632852d87ff46e1049406b24380df6dcf33f66b0f1cf5a',
    'scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py': '50f3ecd2af6ac38c844a16a79f3b8822a20ec9830d8d0f6404ecc60bf065d369',
    'scripts/migration/4bd-2026-10-29/prepare_idpag_sequence_schema.py': 'c59bf4c5247d995f548f36cec1ef3c5c1cb570ad9f50d91a200316320cb7c7f4',
    'scripts/migration/4bd-2026-10-29/reconcile_idpag_highwater.py': 'bb52f8b43945a4a903796353852303960115bc1f751f044ca1f78fc6e2a596fd',
    'web/database/migrations/2026_10_14_idpag_sequence.sql': 'a75af80d4ce14f0fab54ae480bcbc085721792b450059534efc25f56886d29f0',
    'web/database/migrations/2026_10_29_idpag_sequence_missing_table.sql': '64c49742cda3ebf14f0efa8a4967c26d220e91e7659f832dc61e67f0ea4625da',
    'web/database/migrations/2026_10_29_idpag_sequence_singleton_guard.sql': '1700401972377855c1614862c92d3e16f67be947c95ec9a063eaf25a75a6b1e9',
}


RELATION_SQL = 'scripts/migration/4bd-2026-10-29/web_dev/07_nonfiscal_integrity_prepostflight_readonly.sql'
RELATION_MODULE = 'scripts/migration/data-panel/idpag-readonly/web_relationships_readonly.py'
RELATION_SQL_SHA = 'b447f333574821e3d10a7866a6ed8e0833f1cd65ff4eb0bd01e05e0749b99625'
ADAPTER_SOURCE_COMMIT = 'de689b4ea72ecf611bdb8ac25afe567c70000606'


def render_python(repo, kind='idpag'):
    if kind not in ('idpag', 'relations'):
        raise ValueError('Unknown diagnostic kind')
    expected_sources = dict(EXPECTED)
    source_bytes = {name: (repo / name).read_bytes() for name in EXPECTED}
    if kind == 'relations':
        expected_sources[RELATION_SQL] = RELATION_SQL_SHA
        source_bytes[RELATION_SQL] = (repo / RELATION_SQL).read_bytes()
        module = (Path(__file__).parent / 'web_relationships_readonly.py').read_bytes()
        expected_sources[RELATION_MODULE] = hashlib.sha256(module).hexdigest()
        source_bytes[RELATION_MODULE] = module
    memory = io.BytesIO()
    with zipfile.ZipFile(memory, 'w', compression=zipfile.ZIP_DEFLATED) as bundle:
        for name, expected in sorted(expected_sources.items()):
            raw = source_bytes[name]
            if hashlib.sha256(raw).hexdigest() != expected:
                raise ValueError('Canonical source changed: ' + name)
            info = zipfile.ZipInfo(name, date_time=(2026, 11, 6, 0, 0, 0))
            info.compress_type = zipfile.ZIP_DEFLATED
            bundle.writestr(info, raw)
    raw = memory.getvalue()
    source = (Path(__file__).parent / 'diagnostic.py').read_text()
    return source.replace('@@BUNDLE_BASE64@@', base64.b64encode(raw).decode()).replace(
        '@@BUNDLE_SHA256@@', hashlib.sha256(raw).hexdigest()).replace(
        '@@SOURCE_HASHES@@', json.dumps(expected_sources, separators=(',', ':'))).replace(
        '@@DIAGNOSTIC_KIND@@', kind).replace('@@ADAPTER_SOURCE_COMMIT@@', ADAPTER_SOURCE_COMMIT)


def build(repo, destination, kind='idpag'):
    python = render_python(repo, kind)
    compile(python, 'embedded_idpag_diagnostic', 'exec')
    template = (Path(__file__).parent / 'comprova-idpag.php.in').read_text()
    assert template.count('__PYTHON_SOURCE__') == 1
    output = 'diagnosi-relacions.json' if kind == 'relations' else 'diagnosi-idpag.json'
    for marker, value in {
        '__DIAGNOSTIC_OUTPUT__': output, '__DIAGNOSTIC_PREFIX__': output[:-5],
        '__DIAGNOSTIC_ACTION__': 'check-' + kind + '-readonly',
        '__DIAGNOSTIC_REVISION__': '1' if kind == 'relations' else '3',
    }.items():
        template = template.replace(marker, value)
    destination.parent.mkdir(parents=True, exist_ok=True)
    destination.write_text(template.replace('__PYTHON_SOURCE__', python))
    destination.chmod(0o600)
    return hashlib.sha256(destination.read_bytes()).hexdigest()


if __name__ == '__main__':
    p = argparse.ArgumentParser()
    p.add_argument('source_repo', type=Path)
    p.add_argument('output', type=Path)
    p.add_argument('--kind', choices=('idpag', 'relations'), default='idpag')
    a = p.parse_args()
    print(build(a.source_repo, a.output, a.kind))
