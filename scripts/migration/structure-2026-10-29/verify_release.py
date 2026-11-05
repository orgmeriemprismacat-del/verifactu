#!/usr/bin/env python3
"""Verify the extracted release manifest without network or database access."""
import argparse
import hashlib
import json
from pathlib import Path, PurePosixPath


def verify(root):
    root = Path(root).resolve()
    manifest = json.loads((root / 'RELEASE_MANIFEST.json').read_text())
    if manifest.get('format') != 'PRISMA_STRUCTURE_RELEASE_V1':
        raise ValueError('UNKNOWN_RELEASE_FORMAT')
    seen = set()
    for item in manifest['files']:
        name = item['path']
        relative = PurePosixPath(name)
        if relative.is_absolute() or '..' in relative.parts or name in seen:
            raise ValueError('UNSAFE_OR_DUPLICATE_RELEASE_PATH')
        seen.add(name)
        path = root / name
        if path.is_symlink() or root not in path.resolve().parents:
            raise ValueError('UNSAFE_RELEASE_FILE')
        data = path.read_bytes()
        if len(data) != item['bytes'] or hashlib.sha256(data).hexdigest() != item['sha256']:
            raise ValueError('RELEASE_FILE_CHANGED: ' + name)
    return {'ok': True, 'domain': manifest['domain'], 'verified_files': len(seen),
            'database_connected': False, 'hosting_applied': False}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--root', type=Path, default=Path('.'))
    args = parser.parse_args()
    try:
        print(json.dumps(verify(args.root)))
    except (ValueError, KeyError, OSError):
        raise SystemExit('RELEASE_INTEGRITY_FAILED')


if __name__ == '__main__':
    main()
