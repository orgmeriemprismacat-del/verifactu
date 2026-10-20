#!/usr/bin/env python3
"""Fail-closed offline comparison of UC-128 decision records with canonical main.

The checker does not edit Git, approve decisions, or call external services.
It guards against accidentally promoting a stale branch-wide register.
"""
from __future__ import annotations

import argparse
from pathlib import Path
import re
import sys


UC128_ID = "DEC-UC128-MINIM-2026-10-16-01"
CANONICAL_REFERENCES = (
    "DEC-UC069-CONFIRM-2026-10-16-01",
    "DEC-UC087-DADES-FACTURACIO-2026-10-16-01",
    "DEC-UC088-PAGAMENT-CONJUNT-MULTIRECEPTOR-2026-10-16-01",
)


def missing_canonical_lines(main_text: str, candidate_text: str) -> list[tuple[int, str]]:
    """Return missing/reordered nonblank lines, preserving duplicates and order."""
    candidate = candidate_text.splitlines()
    cursor = 0
    missing: list[tuple[int, str]] = []
    for line_no, line in enumerate(main_text.splitlines(), 1):
        if not line.strip():
            continue
        while cursor < len(candidate) and candidate[cursor] != line:
            cursor += 1
        if cursor == len(candidate):
            missing.append((line_no, line))
            # Continue diagnostic scanning rather than silently ignoring losses.
            cursor = len(candidate)
        else:
            cursor += 1
    return missing


def check(main_text: str, candidate_text: str) -> list[str]:
    errors: list[str] = []
    if not main_text.strip() or not candidate_text.strip():
        return ["Empty canonical or candidate decision register"]

    missing = missing_canonical_lines(main_text, candidate_text)
    if missing:
        preview = "; ".join(f"main:{line_no} {line[:90]}" for line_no, line in missing[:3])
        errors.append(f"Canonical main decisions removed or reordered ({len(missing)} lines): {preview}")

    for reference in CANONICAL_REFERENCES:
        if reference not in main_text:
            errors.append(f"Canonical main is missing expected approved context: {reference}")
        if reference not in candidate_text:
            errors.append(f"Candidate is missing approved context: {reference}")

    headers = [
        line for line in candidate_text.splitlines()
        if re.match(r"^#{2,4}\s+.*" + re.escape(UC128_ID) + r"\b", line)
    ]
    if len(headers) != 1:
        errors.append(f"Expected exactly one UC-128 decision header; found {len(headers)}")
    # Check the *approved UC128 section*, not any unrelated reference to
    # postponed work elsewhere in the shared decision register.
    if len(headers) == 1:
        lines = candidate_text.splitlines()
        start = next(i for i, line in enumerate(lines) if line == headers[0])
        level = len(headers[0]) - len(headers[0].lstrip("#"))
        end = len(lines)
        for i in range(start + 1, len(lines)):
            match = re.match(r"^(#{1,4})\s+", lines[i])
            if match and len(match.group(1)) <= level:
                end = i
                break
        section = "\n".join(lines[start:end]).casefold()
        # Keep deferral attached to its subject within one sentence.  Seeing
        # "AJORNADA" elsewhere in the same UC128 section is not approval.
        deferred = False
        for match in re.finditer(
            r"\bnormalització\s+postal\s+avançada\b([^\n.!?;]{0,160})\bajornada\b",
            section,
        ):
            if not re.search(r"\b(?:no|mai|sense|activada|obligatòria)\b", match.group(1)):
                deferred = True
                break
        if not deferred:
            errors.append("UC-128 approved decision must explicitly defer advanced postal normalization")
    return errors


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--main", type=Path, required=True, help="Canonical main registry text")
    parser.add_argument("--candidate", type=Path, required=True, help="PR registry text")
    args = parser.parse_args()
    for filename in (args.main, args.candidate):
        if not filename.is_file():
            print(f"NO EXECUTAT: missing decision register {filename}", file=sys.stderr)
            return 2
    errors = check(args.main.read_text(encoding="utf-8"),
                   args.candidate.read_text(encoding="utf-8"))
    if errors:
        for error in errors:
            print(f"FAIL: {error}", file=sys.stderr)
        return 1
    print("UC128 decision registry: PASS (canonical main preserved; one UC128 entry)")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
