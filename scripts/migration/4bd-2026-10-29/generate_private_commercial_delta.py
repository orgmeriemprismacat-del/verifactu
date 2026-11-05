#!/usr/bin/env python3
"""Offline WEB_DEV/GESTIO_DEV missing-PK data migrations from verified phpMyAdmin dumps.

This is source code only: never commit the generated SQL or raw dumps. The
program does not connect to MySQL and never mutates source files.
"""
from __future__ import annotations

import argparse
from contextlib import contextmanager
import hashlib
import json
import re
import sys
from collections import Counter, defaultdict
from pathlib import Path
import private_io
from nonfiscal_batch_runner import (decode_sql, contextual_date_match,
                                   administrative_shape, Stop as ScalarStop)
from sif_snapshot import open_sql

HEADER = re.compile(
    r"^INSERT INTO `([^`]+)` \((`[^`]+`(?:\s*,\s*`[^`]+`)*)\) VALUES"
    r"(?: (?P<inline>\(.*\));)?\s*$"
)
IDENT = re.compile(r"`([^`]+)`")
STRING = re.compile(r"'(?:\\.|[^'\\])*'\Z", re.S)
NUMBER = re.compile(r"-?(?:\d+)(?:\.\d+)?\Z")
ZERO_DATE = re.compile(r"^'0000-00-00(?: 00:00:00(?:\.000000)?)?'$")
UC011_REVIEW_ONLY=frozenset({'factures','facts_rels'})
LEGACY_OUT_OF_SCOPE=frozenset({'intranet'})
MAX_FIELD = 16 * 1024 * 1024
ALLOWED = re.compile(r"[A-Za-z0-9_ ]{1,64}\Z")
CREATE_TABLE = re.compile(r"^CREATE TABLE `([^`]+)` \(")
COLUMN_TYPE = re.compile(r"^\s+`([^`]+)`\s+([A-Za-z]+)\b(.*)")
TEMPORAL_PRECISION = re.compile(r"\(\s*([0-6])\s*\)(?=\s|,|$)")
TEMPORAL_ATTRIBUTES = re.compile(
    r"(?:NOT\s+NULL\b|NULL\b|DEFAULT\b|ON\s+UPDATE\b|COMMENT\b|"
    r"PRIMARY\s+KEY\b|UNIQUE\b|INVISIBLE\b|VISIBLE\b|GENERATED\b|AS\b|,?$)", re.I)
INTEGER_TYPES = frozenset({'tinyint','smallint','mediumint','int','integer','bigint'})
TEXT_TYPES = frozenset({'char','varchar','tinytext','text','mediumtext','longtext'})
INTEGER_LITERAL = re.compile(r"-?\d+\Z")

class Stop(RuntimeError):
    pass

def ident(s):
    if not ALLOWED.fullmatch(s) or s.strip() != s:
        raise Stop("Unsupported identifier")
    return "`" + s + "`"

def parse_tuple(row):
    if not row.startswith("(") or not row.endswith(")"):
        raise Stop("Invalid VALUES tuple")
    text = row[1:-1]
    in_quote = escape = False
    nesting = 0
    result = []
    start = 0
    for i, ch in enumerate(text):
        if in_quote:
            if escape:
                escape = False
            elif ch == "\\":
                escape = True
            elif ch == "'":
                in_quote = False
        elif ch == "'":
            in_quote = True
        elif ch == "(":
            nesting += 1
        elif ch == ")":
            nesting -= 1
            if nesting < 0:
                raise Stop("Unexpected parenthesis")
        elif ch == "," and nesting == 0:
            result.append(text[start:i].strip())
            start = i + 1
    if in_quote or nesting:
        raise Stop("Unclosed SQL literal")
    result.append(text[start:].strip())
    for value in result:
        if len(value) > MAX_FIELD or not (value == "NULL" or NUMBER.fullmatch(value)
                                             or STRING.fullmatch(value)):
            raise Stop("Unsafe or unsupported SQL scalar")
    return result

def stream_dump_rows(stream,eligible):
    """Read phpMyAdmin blocks or complete single-row mysqldump INSERTs.

    Both layouts share the exact tuple/scalar parser. No row literal is
    rewritten or evaluated; native extended INSERTs remain unsupported.
    """
    table=None;cols=None
    for line_no, line in enumerate(stream, 1):
        line = line.rstrip("\r\n")
        if table is None:
            head = HEADER.fullmatch(line)
            if head:
                inline = head.group('inline')
                table = head.group(1)
                cols = tuple(IDENT.findall(head.group(2)))
                if not cols or len(cols) != len(set(cols)):
                    raise Stop("Invalid/duplicate source column list")
                if inline is not None:
                    if table in eligible:
                        values = parse_tuple(inline)
                        if len(values) != len(cols):
                            raise Stop("Source column/value count mismatch at line " + str(line_no))
                        yield table, dict(zip(cols, values))
                    table, cols = None, None
            elif line.startswith("INSERT INTO "):
                raise Stop("Unsupported INSERT layout in dump at line " + str(line_no))
            continue
        stripped = line.strip()
        if not stripped and cols is not None:
            continue
        if not stripped.startswith("(") or not line.endswith((",", ";")):
            raise Stop("Multiline/unsupported VALUES at line " + str(line_no))
        if table in eligible:
            # Large SIF custody/attachment blocks are not inputs to this
            # projection. Keep checking block boundaries without materializing
            # or tokenizing unrelated personal/JSON payloads.
            values = parse_tuple(stripped[:-1])
            if len(values) != len(cols):
                raise Stop("Source column/value count mismatch at line " + str(line_no))
            yield table, dict(zip(cols, values))
        if line.endswith(";"):
            table, cols = None, None
    if table is not None:
        raise Stop("Unterminated source INSERT")

def dump_rows(path,eligible):
    with path.open('r',encoding='utf8',errors='strict',newline='') as stream:
        yield from stream_dump_rows(stream,eligible)

def sha256(path):
    h = hashlib.sha256()
    with path.open("rb") as stream:
        for chunk in iter(lambda: stream.read(1024 * 1024), b""):
            h.update(chunk)
    return h.hexdigest()

def value_digest(record, cols):
    return hashlib.sha256("\x1f".join(record.get(c, "__COLUMN_ABSENT__") for c in cols).encode("utf-8")).hexdigest()

def dump_column_metadata(path):
    """Read base types and declared temporal precision in the same CREATE pass.

    A bare DATETIME/TIMESTAMP declares precision zero. An unrecognized argument
    remains unknown; DATE has no fractional precision. No row value supplies
    missing physical metadata.
    """
    result={}; table=None
    with path.open('r',encoding='utf8',errors='strict') as stream:
        for line in stream:
            head=CREATE_TABLE.match(line)
            if head:
                table=head.group(1);result[table]={}
            elif table is not None:
                column=COLUMN_TYPE.match(line)
                if column:
                    dtype=column.group(2).lower();suffix=column.group(3).strip()
                    precision=None;valid=False
                    if dtype in ('datetime','timestamp'):
                        if suffix.startswith('('):
                            declared=TEMPORAL_PRECISION.match(suffix)
                            if declared and TEMPORAL_ATTRIBUTES.match(suffix[declared.end():].strip()):
                                precision=int(declared.group(1));valid=True
                        elif TEMPORAL_ATTRIBUTES.match(suffix):
                            precision=0;valid=True
                    elif dtype=='date':
                        valid=TEMPORAL_ATTRIBUTES.match(suffix) is not None
                    result[table][column.group(1)]={'DATA_TYPE':dtype,
                        'DATETIME_PRECISION':precision,'TEMPORAL_DECLARATION_VALID':valid}
                if line.rstrip().endswith(';'):table=None
    return result


def _base_column_types(metadata):
    return {table:{column:item['DATA_TYPE'] for column,item in columns.items()}
            for table,columns in metadata.items()}


def dump_column_types(path):
    """Keep the existing base-type API for callers that need no precision."""
    return _base_column_types(dump_column_metadata(path))


class _ProjectionColumnSource:
    """Reuse CREATE/header grammars while collecting metadata, never row values."""
    def __init__(self, path):
        self.path, self.headers = path, []
        self._header_identities = set()

    @contextmanager
    def open(self, *args, **kwargs):
        def metadata_lines(stream):
            for line in stream:
                text = line.rstrip('\r\n')
                header = HEADER.fullmatch(text)
                if header:
                    columns = tuple(IDENT.findall(header.group(2)))
                    if not columns or len(columns) != len(set(columns)):
                        raise Stop('DUMP_PROJECTION_INVALID_INSERT_COLUMNS')
                    identity = (header.group(1), columns)
                    if identity not in self._header_identities:
                        self._header_identities.add(identity)
                        self.headers.append(identity)
                elif text.startswith('INSERT INTO '):
                    raise Stop('DUMP_PROJECTION_UNSUPPORTED_INSERT_LAYOUT')
                yield line
        with open_sql(self.path) as stream:
            yield metadata_lines(stream)


def validate_dump_projection(path, required_columns=None):
    """Validate a complete SQL/ZIP export before any eligible-table filtering.

    Every INSERT must name a declared table and only its declared columns,
    including unrelated tables whose values are never decoded. Required tables
    may be empty, but must have DDL and all required fields in each INSERT.
    This is projection coverage, not a complete schema or freshness certificate.
    The existing fragment-only dump_rows/stream_dump_rows APIs stay unchanged.
    """
    required = {table: set(columns) for table, columns in (required_columns or {}).items()}
    metadata = _ProjectionColumnSource(path)
    column_metadata = dump_column_metadata(metadata)
    physical = _base_column_types(column_metadata)
    for table, columns in required.items():
        if table not in physical or not columns.issubset(physical[table]):
            raise Stop('DUMP_PROJECTION_DDL_COVERAGE_INCOMPLETE')
    for table, columns in metadata.headers:
        if table not in physical:
            raise Stop('DUMP_PROJECTION_INSERT_TABLE_WITHOUT_DDL')
        if not set(columns).issubset(physical[table]):
            raise Stop('DUMP_PROJECTION_INSERT_HEADER_DIFFERS_FROM_DDL')
        if not required.get(table, set()).issubset(columns):
            raise Stop('DUMP_PROJECTION_INSERT_COLUMN_COVERAGE_INCOMPLETE')
    return {'column_types': physical, 'column_metadata': column_metadata,
            'required_column_coverage': {table: sorted(columns)
                                         for table, columns in sorted(required.items())}}


def checked_dump_rows(path, eligible, required_columns=None):
    """Read a complete export with shared metadata checks before filtering."""
    validate_dump_projection(path, required_columns)
    with open_sql(path) as stream:
        yield from stream_dump_rows(stream, eligible)

def _temporal_literals_match(before,after,source_metadata,target_metadata):
    dtype=source_metadata.get('DATA_TYPE')
    if dtype!=target_metadata.get('DATA_TYPE') or dtype not in ('date','datetime','timestamp'):
        return False
    for metadata in (source_metadata,target_metadata):
        if metadata.get('TEMPORAL_DECLARATION_VALID') is not True:return False
        if dtype!='date' and (type(metadata.get('DATETIME_PRECISION')) is not int or
                             not 0<=metadata['DATETIME_PRECISION']<=6):
            return False
    try:
        wanted,actual=decode_sql(before),decode_sql(after)
    except ScalarStop:
        return False
    if not isinstance(wanted,str) or not isinstance(actual,str):return False
    # Both physical precisions must represent both literals exactly. Reuse the
    # runner's comparison, including its zero-date and text/date distinction.
    return (contextual_date_match(actual,wanted,source_metadata) and
            contextual_date_match(actual,wanted,target_metadata))


def records_match(source,current,columns,source_types,target_types,
                  source_metadata=None,target_metadata=None):
    """Compare conservatively after a physically declared int-to-text change.

    An integer column exported as 123 and its VARCHAR successor exported as
    '123' have the same projected value. A text value '00123' keeps its zeroes;
    NULL, empty text and zero remain different. Same declared temporal types may
    differ only in exact fractional padding supported by both precisions. The
    second return value continues to mean integer-to-text projection only.
    """
    projected=False
    for column in columns:
        before,after=source[column],current[column]
        if before==after:continue
        if _temporal_literals_match(before,after,(source_metadata or {}).get(column,{}),
                                    (target_metadata or {}).get(column,{})):
            continue
        if (source_types.get(column) in INTEGER_TYPES
                and target_types.get(column) in TEXT_TYPES
                and INTEGER_LITERAL.fullmatch(before)):
            try:decoded=decode_sql(after)
            except ScalarStop:return False,False
            if isinstance(decoded,str) and str(int(before))==decoded:
                projected=True;continue
        return False,False
    return True,projected

def key_of(record, cols):
    if not all(col in record for col in cols):
        raise Stop("Missing declared PK column")
    return tuple(record[col] for col in cols)

def sql_insert(table, record, key):
    cols = list(record)
    if not all(ALLOWED.fullmatch(x) and x.strip() == x for x in cols):
        raise Stop("Unsafe target column")
    values = ", ".join(record[col] for col in cols)
    columns = ", ".join(ident(col) for col in cols)
    guard = " AND ".join("t." + ident(col) + " = " + record[col] for col in key)
    if any(record[col] == "NULL" for col in key):
        raise Stop("NULL primary key is invalid")
    return ("INSERT INTO " + ident(table) + " (" + columns + ")\n"
            "SELECT " + values + " FROM DUAL WHERE NOT EXISTS (\n"
            " SELECT 1 FROM " + ident(table) + " AS t WHERE " + guard + ");\n")

def build(source_path, web_path, admin_path, out, map_path, allow_zero_dates=False, *, on_conflict=None):
    for path in (source_path,web_path,admin_path):private_io.outside(path)
    private_io.outside(out)
    if out.exists():raise Stop("PRIVATE_OUTPUT_ALREADY_EXISTS")
    meta = json.loads(map_path.read_text(encoding="utf-8"))
    # This old GESTIO table belongs to a retired, separate intranet. Custom or
    # stale PK maps cannot bring it into the current migration circuit.
    allowed = {db:{table:pk for table,pk in tables.items() if table not in LEGACY_OUT_OF_SCOPE}
               for db,tables in meta["target_primary_keys"].items()}
    selected = set(allowed["web_dev"]) | set(allowed["gestio_dev"])
    if len(selected) != sum(map(len, allowed.values())):
        raise Stop("Ambiguous target ownership")
    output = {}
    source_metadata=dump_column_metadata(source_path)
    target_metadata={'web_dev':dump_column_metadata(web_path),
                     'gestio_dev':dump_column_metadata(admin_path)}
    source_types=_base_column_types(source_metadata)
    target_types={db:_base_column_types(metadata) for db,metadata in target_metadata.items()}
    projected_matches=Counter()
    indexes = {table: {} for table in selected}
    destination_count=Counter()
    source_count = Counter()
    seen_source = {table: set() for table in selected}
    # Target snapshots are authoritative for existing DEV IDs.
    for db, path in (("web_dev", web_path), ("gestio_dev", admin_path)):
        names = set(allowed[db])
        for table, record in dump_rows(path, names):
            key = key_of(record, allowed[db][table])
            if key in indexes[table]:
                raise Stop("Duplicate PK in DEV: " + table)
            indexes[table][key] = record
            destination_count[db+"."+table]+=1
    staging = defaultdict(list)
    stats = defaultdict(Counter)
    review = []
    for table, record in dump_rows(source_path, selected):
        db = "web_dev" if table in allowed["web_dev"] else "gestio_dev"
        key = key_of(record, allowed[db][table])
        if key in seen_source[table]:
            raise Stop("Duplicate PK in origin: " + table)
        seen_source[table].add(key)
        source_count[table] += 1
        try:administrative_shape(db,table,list(record))
        except ScalarStop:raise Stop('ADMINISTRATIVE_TABLE_SHAPE_REQUIRES_REVIEW') from None
        current = indexes[table].get(key)
        if table in UC011_REVIEW_ONLY:
            stats[db + "." + table]["uc011_review_only"] += 1
            continue
        if current is None and table == "params":
            # Never copy production encryption keys, endpoints or runtime secrets.
            stats[db + "." + table]["secrets_review"] += 1
            review.append({"table": db + "." + table, "pk_sha256":
                          hashlib.sha256(repr(key).encode()).hexdigest()[:24],
                          "reason": "secret_or_operational_config_not_auto_migrated"})
            continue
        if current is not None:
            if set(record)-set(current):
                stats[db + "." + table]["source_columns_absent_in_target_review"] += 1
                if on_conflict is not None:
                    on_conflict(db, table, dict(record), list(allowed[db][table]),
                                'source_columns_absent_in_target_review')
                continue
            common = [col for col in record if col in current]
            matching,projected=records_match(record,current,common,
                source_types.get(table,{}),target_types[db].get(table,{}),
                source_metadata.get(table,{}),target_metadata[db].get(table,{}))
            status = "matching" if matching else "changed_existing"
            if projected:projected_matches[db+"."+table]+=1
            stats[db + "." + table][status] += 1
            if status == 'changed_existing' and on_conflict is not None:
                on_conflict(db, table, dict(record), list(allowed[db][table]), status)
            continue
        if not allow_zero_dates and any(ZERO_DATE.fullmatch(value) for value in record.values()):
            stats[db + "." + table]["zero_date_review"] += 1
            review.append({"table": db + "." + table, "pk_sha256":
                          hashlib.sha256(repr(key).encode()).hexdigest()[:24],
                          "reason": "zero_date_needs_explicit_mysql_policy"})
            continue
        staging[(db, table)].append(sql_insert(table, record, allowed[db][table]))
        stats[db + "." + table]["missing"] += 1
    # Fail if all source data is absent unexpectedly: no silent green report.
    if sum(source_count.values()) == 0:
        raise Stop("No source INSERT rows found")
    out=private_io.directory(out)
    for db in ("web_dev", "gestio_dev"):
        (out / db).mkdir(parents=True,mode=0o700)
    sql_files_sha256 = {}
    for (db, table), statements in sorted(staging.items()):
        output_path = out / db / ("delta_missing_" + table + ".sql")
        contents = [
            "-- PRIVATE SQL generated from reviewed exports; NEVER COMMIT or deploy to production.",
            "-- Target rows with existing PK are never overwritten. Compare against live preflight.",
            "USE " + ident(db) + ";",
            "SET NAMES utf8mb4;",
            "SET SESSION time_zone='+00:00';",
            "SET SESSION sql_mode='STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO';",
            "START TRANSACTION;",
            *statements,
            "COMMIT;",
        ]
        private_io.write(output_path,"\n".join(contents) + "\n")
        sql_files_sha256[output_path.relative_to(out).as_posix()] = sha256(output_path)
    summary = {
        "mode": "OFFLINE_GENERATED_NOT_APPLIED",
        "input_sha256": {source_path.name: sha256(source_path),
                         web_path.name: sha256(web_path), admin_path.name: sha256(admin_path)},
        "source_rows_by_table": dict(sorted(source_count.items())),
        "destination_rows_by_table": dict(sorted(destination_count.items())),
        "target_only_rows_by_table": {db+"."+table:sum(key not in seen_source[table] for key in indexes[table]) for db,tables in allowed.items() for table in tables},
        "uc011_review_only_tables": sorted(UC011_REVIEW_ONLY),
        "zero_date_policy":"preserve-legacy" if allow_zero_dates else "review",
        "files_created": sum(1 for _ in staging),
        "rows_missing": {db: sum(v["missing"] for name, v in stats.items()
                                if name.startswith(db + ".")) for db in ("web_dev", "gestio_dev")},
        "rows_changed_existing_not_overwritten": sum(v["changed_existing"] for v in stats.values()),
        "comparison_policy":"EXACT_LITERALS_OR_DECLARED_INTEGER_TO_TEXT_OR_EXACT_TEMPORAL_EQUIVALENCE",
        "rows_same_after_integer_to_text_projection_by_table":dict(sorted(projected_matches.items())),
        "zero_date_review_count": sum(v["zero_date_review"] for v in stats.values()),
        "review_zero_dates": review,
        "by_table": dict(sorted((k, dict(v)) for k, v in stats.items())),
        "excluded": sorted(set(meta.get("source_not_migrated", [])) | LEGACY_OUT_OF_SCOPE),
        "unresolved_tables": meta.get("review_only_tables", {}),
        "sql_files_sha256": dict(sorted(sql_files_sha256.items())),
        "safe_to_execute_unreviewed": False,
    }
    private_io.write(out / "delta_report.json",json.dumps(summary, ensure_ascii=False, indent=2) + "\n")
    return summary

def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--source-gestio", type=Path, required=True)
    p.add_argument("--web-dev", type=Path, required=True)
    p.add_argument("--gestio-dev", type=Path, required=True)
    p.add_argument("--out-private", type=Path, required=True)
    p.add_argument("--pk-map", type=Path, default=Path(__file__).with_name("verified_pk_map.json"))
    p.add_argument("--confirm-private-output", action="store_true")
    p.add_argument("--allow-historical-zero-dates",action="store_true")
    a = p.parse_args()
    if not a.confirm_private_output:
        p.error("Generated SQL contains personal data: pass --confirm-private-output")
    directory = Path(__file__).resolve().parent
    if a.out_private.resolve() == private_io.REPO or private_io.REPO in a.out_private.resolve().parents:
        p.error("Private SQL must be written OUTSIDE the repository")
    manifest = json.loads((Path(__file__).with_name("source_snapshots_2026_10_29.json")).read_text())
    pairs = [("legacy_gestio", a.source_gestio), ("web_dev", a.web_dev), ("gestio_dev", a.gestio_dev)]
    for source_name, source_path in pairs:
        wanted = manifest["sources"][source_name]["sha256"]
        if sha256(source_path) != wanted:
            p.error("Input SHA256 differs from pinned reviewed snapshot: " + source_name)
    try:
        print(json.dumps(build(a.source_gestio, a.web_dev, a.gestio_dev,
                               a.out_private, a.pk_map,a.allow_historical_zero_dates)["rows_missing"]))
        return 0
    except (OSError, ValueError, KeyError, Stop) as exc:
        print("NO-GO " + str(exc), file=sys.stderr)
        return 2

if __name__ == "__main__":
    raise SystemExit(main())
