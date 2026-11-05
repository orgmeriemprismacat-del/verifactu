#!/usr/bin/env python3
"""Reassemble a privately delivered archive; never connect to or migrate a DB.

The six transport files are byte ranges of the already sealed C46 archive.
This bootstrap stays outside that archive to avoid a recursive hash. Run it
beside PARTS_MANIFEST_PRIVATE.json, or specify --parts-dir and --out-private.
"""
from __future__ import annotations

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import sys
import tempfile

EXPECTED_MANIFEST_SHA256 = '717c61ddca4d62c94e0f9ec689ea7e5c2f878b96d33b27b70a4ceca29d820466'
FORMAT = 'C46_PRIVATE_ARCHIVE_TRANSPORT_PARTS_V1'
NAME = re.compile(r'[A-Za-z0-9][A-Za-z0-9._-]{0,199}\Z')
SHA = re.compile(r'[a-f0-9]{64}\Z')


class TransportError(Exception):
    pass


def require(condition, code):
    if not condition:
        raise TransportError(code)


def unique_object(pairs):
    result = {}
    for key, value in pairs:
        require(key not in result, 'DUPLICATE_MANIFEST_KEY')
        result[key] = value
    return result


def digest(path):
    value = hashlib.sha256()
    with path.open('rb') as stream:
        while chunk := stream.read(1024 * 1024):
            value.update(chunk)
    return value.hexdigest()


def file_identity(path):
    require(not path.is_symlink() and path.is_file(), 'REGULAR_INPUT_FILE_REQUIRED')
    value = path.stat()
    require(value.st_nlink == 1, 'INPUT_HARDLINK_REFUSED')
    return (value.st_dev, value.st_ino, value.st_size, value.st_mtime_ns, value.st_ctime_ns)


def assemble(parts_dir, out_private, expected_manifest):
    root = parts_dir.resolve(strict=True)
    require(root.is_dir(), 'PARTS_DIRECTORY_REQUIRED')
    require(not any((parent / '.git').exists() for parent in (root, *root.parents)),
            'PRIVATE_PARTS_OUTSIDE_GIT_REQUIRED')
    require(SHA.fullmatch(expected_manifest) is not None, 'EXTERNAL_MANIFEST_SHA256_REQUIRED')
    path = root / 'PARTS_MANIFEST_PRIVATE.json'
    identity = file_identity(path)
    require(identity[2] < 1024 * 1024, 'MANIFEST_TOO_LARGE')
    raw = path.read_bytes()
    require(hashlib.sha256(raw).hexdigest() == expected_manifest, 'PARTS_MANIFEST_SHA256_DIFFERS')
    require(file_identity(path) == identity, 'PARTS_MANIFEST_CHANGED')
    manifest = json.loads(raw, object_pairs_hook=unique_object)
    require(manifest.get('format') == FORMAT, 'PARTS_FORMAT_UNSUPPORTED')
    name = manifest.get('archive_name')
    archive_sha = manifest.get('archive_sha256')
    total = manifest.get('archive_bytes')
    parts = manifest.get('parts')
    require(isinstance(name, str) and NAME.fullmatch(name) and name.endswith('.zip'),
            'ARCHIVE_BASENAME_REQUIRED')
    require(isinstance(archive_sha, str) and SHA.fullmatch(archive_sha), 'ARCHIVE_SHA256_REQUIRED')
    require(type(total) is int and total > 0 and isinstance(parts, list) and bool(parts),
            'PARTS_INVENTORY_REQUIRED')
    inputs = []
    seen = set()
    for row in parts:
        require(isinstance(row, dict) and set(row) == {'name', 'bytes', 'sha256'},
                'PART_RECORD_INVALID')
        member = row['name']
        require(isinstance(member, str) and NAME.fullmatch(member) and member not in seen,
                'UNIQUE_PART_BASENAMES_REQUIRED')
        require(type(row['bytes']) is int and 0 < row['bytes'] <= 104857600,
                'PART_SIZE_INVALID')
        require(isinstance(row['sha256'], str) and SHA.fullmatch(row['sha256']),
                'PART_SHA256_REQUIRED')
        seen.add(member)
        source = root / member
        before = file_identity(source)
        require(before[2] == row['bytes'], 'PART_SIZE_DIFFERS')
        inputs.append((source, before, row))
    require(sum(row['bytes'] for _, _, row in inputs) == total, 'PART_TOTAL_DIFFERS')
    output = out_private.absolute() if out_private is not None else root / name
    require(output.parent.is_dir() and not output.is_symlink(), 'OUTPUT_DIRECTORY_REQUIRED')
    require(not any((parent / '.git').exists() for parent in (output.parent, *output.parent.parents)),
            'PRIVATE_OUTPUT_OUTSIDE_GIT_REQUIRED')
    require(output != path and all(output != source for source, _, _ in inputs),
            'OUTPUT_MUST_NOT_REPLACE_INPUTS')
    if output.exists():
        before = file_identity(output)
        require(before[2] == total and digest(output) == archive_sha,
                'EXISTING_OUTPUT_DIVERGES_NOT_OVERWRITTEN')
        require(file_identity(output) == before, 'EXISTING_OUTPUT_CHANGED')
        return {'status': 'EXISTING_ARCHIVE_VERIFIED_NOT_CHANGED', 'archive_name': name,
                'bytes': total, 'sha256': archive_sha, 'parts': len(parts)}
    temporary = None
    try:
        with tempfile.NamedTemporaryFile(prefix='.4bd-reassembling-', suffix='.partial',
                                         dir=output.parent, delete=False) as target:
            temporary = Path(target.name)
            os.chmod(temporary, 0o600)
            whole = hashlib.sha256()
            written = 0
            for source, before, row in inputs:
                require(file_identity(source) == before, 'PART_CHANGED_BEFORE_READ')
                part = hashlib.sha256()
                size = 0
                with source.open('rb') as stream:
                    while chunk := stream.read(1024 * 1024):
                        target.write(chunk)
                        whole.update(chunk)
                        part.update(chunk)
                        written += len(chunk)
                        size += len(chunk)
                require(file_identity(source) == before, 'PART_CHANGED_DURING_READ')
                require(size == row['bytes'] and part.hexdigest() == row['sha256'],
                        'PART_CONTENT_DIFFERS')
            require(written == total and whole.hexdigest() == archive_sha,
                    'REASSEMBLED_ARCHIVE_DIFFERS')
            target.flush()
            os.fsync(target.fileno())
        # Exclusive publication: an existing or concurrently created output is preserved.
        os.link(temporary, output)
        temporary.unlink()
        temporary = None
    finally:
        if temporary is not None:
            temporary.unlink(missing_ok=True)
    return {'status': 'ARCHIVE_REASSEMBLED_SHA256_VERIFIED', 'archive_name': name,
            'bytes': total, 'sha256': archive_sha, 'parts': len(parts)}


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--parts-dir', type=Path, default=Path(__file__).resolve().parent)
    parser.add_argument('--out-private', type=Path)
    parser.add_argument('--expected-manifest-sha256', default=EXPECTED_MANIFEST_SHA256)
    args = parser.parse_args(argv)
    try:
        result = assemble(args.parts_dir, args.out_private, args.expected_manifest_sha256)
    except Exception as exc:
        code = str(exc) if isinstance(exc, TransportError) else 'ARCHIVE_TRANSPORT_BLOCKED'
        print(json.dumps({'ok': False, 'error_code': code, 'database_connections': 0}), file=sys.stderr)
        return 2
    print(json.dumps({'ok': True, **result, 'database_connections': 0}))
    return 0


if __name__ == '__main__':
    raise SystemExit(main())
