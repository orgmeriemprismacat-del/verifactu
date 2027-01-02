#!/usr/bin/env python3
"""Offline index for independently audited ORIGINAL CBC payment URLs.

No connection, DB, secret, email address, OTP or runtime write. Never use
visitor-submitted URLs as evidence; the administrative CSV is the trust root.
"""
import argparse
import base64
import csv
import hashlib
import pathlib
import re
import sys
import urllib.parse

CONTEXT = "PRISMA|PAY|LEGACY-LINK-EVIDENCE|1|"
HOSTS = {
    "production": {"prisma.cat", "www.prisma.cat", "pay.prisma.cat"},
    "development": {"web-dev.prisma.cat", "pay-dev.prisma.cat"},
    "preproduction": {"web-pre.prisma.cat", "pay-pre.prisma.cat"},
}
ROUTES = {"CURS": "pagament", "PACK": "pagaments", "GRUP": "pagaments",
          "REGAL": "regal/pagament"}
MAX_SHARD_BYTES = 2_097_152


def original_token(url, environment, source):
    if not isinstance(url, str) or not url or len(url) > 4096:
        raise ValueError("Invalid URL")
    if any(ord(c) <= 32 or ord(c) == 127 for c in url):
        raise ValueError("Invalid URL")
    parts = urllib.parse.urlsplit(url)
    if (parts.scheme not in ("http", "https")
            or parts.netloc.lower() not in HOSTS[environment]
            or parts.query):
        raise ValueError("Invalid URL scope")
    route = ROUTES[source]
    prefix = "/" + route + "/"
    if parts.fragment:
        if parts.path not in (prefix, prefix[:-1]):
            raise ValueError("Invalid fragment route")
        raw = parts.fragment
    else:
        if not parts.path.startswith(prefix):
            raise ValueError("Invalid direct route")
        raw = parts.path[len(prefix):]
    token = urllib.parse.unquote(raw, errors="strict")
    if len(token) > 2048 or not re.fullmatch(r"[A-Za-z0-9+/]+={0,2}", token):
        raise ValueError("Not a legacy CBC token")
    decoded = base64.b64decode(token, validate=True)
    if (len(decoded) < 64 or (len(decoded) - 48) % 16
            or base64.b64encode(decoded).decode("ascii") != token):
        raise ValueError("Invalid legacy CBC token")
    return route, token


def build_index(rows, environment):
    if environment not in HOSTS:
        raise ValueError("Invalid environment")
    index = {}
    for number, row in enumerate(rows, start=2):
        try:
            if set(row) != {"source", "idpag", "url"} or None in row.values():
                raise ValueError("Invalid fields")
            source, idpag, url = row["source"], row["idpag"], row["url"]
            if (source not in ROUTES or not re.fullmatch(r"[1-9][0-9]{0,18}", idpag)
                    or int(idpag) > 9223372036854775807):
                raise ValueError("Invalid identity")
            route, token = original_token(url, environment, source)
            digest = hashlib.sha256(
                (CONTEXT + environment + "|" + route + "|" + token).encode("ascii")
            ).hexdigest()
            value = (source, idpag)
            if digest in index and index[digest] != value:
                raise ValueError("Conflicting audited identity")
            index[digest] = value
        except (ValueError, KeyError, TypeError, UnicodeError) as exc:
            # Do not echo original links, IDPAG, addresses or fingerprints.
            raise ValueError(f"Incorrect evidence at CSV row {number}") from None
    if not index:
        raise ValueError("No audited evidence")
    shards = {}
    for digest, (source, idpag) in sorted(index.items()):
        shards.setdefault(digest[:2], []).append(f"{digest}\t{source}\t{idpag}\n")
    data = {prefix: "".join(lines).encode("ascii") for prefix, lines in shards.items()}
    if any(len(shard) > MAX_SHARD_BYTES for shard in data.values()):
        raise ValueError("Evidence shard exceeds reader limit")
    return data, len(index)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--environment", choices=HOSTS, required=True)
    parser.add_argument("--input", type=pathlib.Path, required=True,
                        help="Private CSV with independently audited original links")
    parser.add_argument("--output", type=pathlib.Path, required=True,
                        help="New, nonexisting offline output directory")
    args = parser.parse_args()
    try:
        if args.output.exists() or args.output.is_symlink():
            raise ValueError("Output directory must not already exist")
        with args.input.open(encoding="utf-8-sig", newline="") as file:
            rows = csv.DictReader(file, strict=True)
            if rows.fieldnames is None or sorted(rows.fieldnames) != ["idpag", "source", "url"]:
                raise ValueError("CSV header must be source,idpag,url")
            shards, count = build_index(rows, args.environment)
        target = args.output / args.environment
        args.output.mkdir(mode=0o700)
        target.mkdir(mode=0o700)
        for prefix, data in shards.items():
            (target / (prefix + ".tsv")).write_bytes(data)
        print(f"Audited original links: {count}; private shards: {len(shards)}")
    except (OSError, ValueError, csv.Error, UnicodeError):
        print("Evidence preparation failed. Check input scope, CSV and output directory.", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
