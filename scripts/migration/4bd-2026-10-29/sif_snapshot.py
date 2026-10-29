"""Stream a private SIF SQL/ZIP snapshot without extracting or executing SQL."""
from contextlib import contextmanager
import hashlib
import io
from pathlib import Path
import zipfile


def sha256(path):
    digest = hashlib.sha256()
    with Path(path).open('rb') as source:
        for block in iter(lambda: source.read(1024 * 1024), b''):
            digest.update(block)
    return digest.hexdigest()


def matches_snapshot(path, record):
    """Accept only an explicitly pinned delivery; never infer ZIP/SQL equivalence."""
    accepted = [record, *record.get('accepted_alternatives', [])]
    digest = sha256(path)
    return any(digest == candidate['sha256'] for candidate in accepted)


@contextmanager
def open_sql(path):
    """Yield strict UTF-8 text from SQL, or the single SQL member of a ZIP."""
    path = Path(path)
    if path.suffix.lower() == '.sql':
        with path.open(encoding='utf8', errors='strict') as stream:
            yield stream
    elif path.suffix.lower() == '.zip':
        with zipfile.ZipFile(path) as archive:
            names = [name for name in archive.namelist()
                     if name.lower().endswith('.sql') and not name.endswith('/')]
            if len(names) != 1:
                raise ValueError('EXPECTED_SINGLE_SIF_SQL_MEMBER')
            with archive.open(names[0]) as raw:
                with io.TextIOWrapper(raw, encoding='utf8', errors='strict') as stream:
                    yield stream
    else:
        raise ValueError('UNSUPPORTED_SIF_SNAPSHOT_FORMAT')
