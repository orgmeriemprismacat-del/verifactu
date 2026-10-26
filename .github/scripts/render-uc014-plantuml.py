#!/usr/bin/env python3
"""Render only canonical UC-014 PlantUML diagrams; never access application services."""
from __future__ import annotations

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import sys
from datetime import datetime, timezone
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parents[2]
SOURCES = {
    "18-uml-vigent-2026-10-17.md": 7,
    "20-activitats-per-pagina-2026-10-17.md": 8,
}
DOCS = ROOT / "documentacio/04-casos-us/UC-014"
FENCE = re.compile(r"^~~~plantuml[ \t]*\r?\n(.*?)^~~~[ \t]*$", re.MULTILINE | re.DOTALL)


def digest(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def command(args: list[str], timeout: int = 120) -> dict:
    try:
        run = subprocess.run(args, capture_output=True, text=True, timeout=timeout, cwd=ROOT, check=False)
        return {"exit_code": run.returncode, "stdout": run.stdout[-5000:], "stderr": run.stderr[-5000:]}
    except (OSError, subprocess.TimeoutExpired) as exc:
        return {"exit_code": None, "stdout": "", "stderr": str(exc)}


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--output-dir", default="uc014-plantuml-artifacts")
    parser.add_argument("--extract-only", action="store_true", help="Do not claim a PlantUML render")
    args = parser.parse_args()

    out = Path(args.output_dir).resolve()
    out.mkdir(parents=True, exist_ok=True)
    engine = command(["plantuml", "-version"]) if not args.extract_only else None
    graphviz = command(["dot", "-V"]) if not args.extract_only else None
    results = []
    counts = {}
    errors = []

    for source_name, expected in SOURCES.items():
        document = DOCS / source_name
        if not document.is_file():
            errors.append("Missing source: " + str(document.relative_to(ROOT)))
            continue
        raw = document.read_bytes()
        content = raw.decode("utf-8")
        matches = list(FENCE.finditer(content))
        counts[source_name] = len(matches)
        if len(matches) != expected:
            errors.append(f"{source_name}: expected {expected} diagrams, found {len(matches)}")
        for index, match in enumerate(matches, start=1):
            source = match.group(1).strip() + "\n"
            heading_matches = re.findall(r"^##[ \t]+(.+)$", content[:match.start()], flags=re.MULTILINE)
            heading = heading_matches[-1] if heading_matches else "(unknown)"
            identifier = ("core" if source_name.startswith("18-") else "screen") + f"-{index:02d}"
            path = out / f"uc014-{identifier}.puml"
            path.write_text(source, encoding="utf-8")
            row = {
                "id": identifier,
                "source": str(document.relative_to(ROOT)),
                "heading": heading,
                "source_document_sha256": digest(raw),
                "plantuml_source_sha256": digest(source.encode("utf-8")),
                "puml": path.name,
                "status": "NOT_RENDERED" if args.extract_only else "PENDING",
            }
            if source.count("@startuml") != 1 or source.count("@enduml") != 1:
                row["status"] = "FAIL"
                row["error"] = "Unpaired or duplicate @startuml/@enduml"
            elif not args.extract_only:
                validation = command(["plantuml", "-checkonly", "-charset", "UTF-8", str(path)])
                row["syntax_check"] = validation
                if validation["exit_code"] != 0:
                    row["status"] = "FAIL"
                    row["error"] = "PlantUML syntax check unavailable or failed"
                else:
                    rendering = command(["plantuml", "-tsvg", "-charset", "UTF-8", str(path)])
                    row["render_command"] = rendering
                    svg = path.with_suffix(".svg")
                    if rendering["exit_code"] != 0 or not svg.exists():
                        row["status"] = "FAIL"
                        row["error"] = "PlantUML did not produce SVG"
                    else:
                        data = svg.read_bytes()
                        try:
                            tree = ET.fromstring(data)
                            valid_xml = tree.tag.endswith("}svg") or tree.tag == "svg"
                        except ET.ParseError:
                            valid_xml = False
                        error_marker = any(s in data for s in (b"Syntax Error", b"Error line", b"Some diagrams contain errors"))
                        if not valid_xml or error_marker or len(data) < 150:
                            row["status"] = "FAIL"
                            row["error"] = "SVG invalid or contains PlantUML error marker"
                        else:
                            row["status"] = "PASS"
                            row["svg"] = svg.name
                            row["svg_sha256"] = digest(data)
                            row["svg_bytes"] = len(data)
            results.append(row)

    status = "FAIL" if errors or any(r["status"] == "FAIL" for r in results) else (
        "EXTRACTED_ONLY" if args.extract_only else "PASS"
    )
    if not args.extract_only and (engine is None or engine["exit_code"] != 0):
        status = "BLOCKED_ENGINE" if not any(r["status"] == "PASS" for r in results) else "FAIL"
    record = {
        "uc": "UC-014",
        "status": status,
        "timestamp_utc": datetime.now(timezone.utc).isoformat(),
        "commit": os.environ.get("GITHUB_SHA") or command(["git", "rev-parse", "HEAD"])["stdout"].strip(),
        "ci_run": (f"https://github.com/{os.environ['GITHUB_REPOSITORY']}/actions/runs/{os.environ['GITHUB_RUN_ID']}"
                   if os.environ.get("GITHUB_REPOSITORY") and os.environ.get("GITHUB_RUN_ID") else None),
        "plantuml_version": engine,
        "graphviz_version": graphviz,
        "sources": counts,
        "expected_diagrams": sum(SOURCES.values()),
        "recorded_diagrams": len(results),
        "errors": errors,
        "diagrams": results,
        "restrictions": "No HTTP, DB, Redsys, SMTP, AEAT, migrations or environment changes",
    }
    (out / "render-result.json").write_text(json.dumps(record, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    summary = [
        "# UC-014 PlantUML",
        "",
        f"Status: **{status}**; recorded: **{len(results)}/15**.",
        f"Commit: `{record['commit']}`.",
        "",
        "| Diagram | Section | Status | SVG |",
        "| --- | --- | --- | --- |",
    ]
    for r in results:
        summary.append(f"| {r['id']} | {r['heading'].replace('|', '/')} | {r['status']} | {r.get('svg', '—')} |")
    if errors:
        summary.extend(["", "Errors:"] + [f"- {e}" for e in errors])
    (out / "render-result.md").write_text("\n".join(summary) + "\n", encoding="utf-8")
    print("\n".join(summary))
    return 0 if status in ("PASS", "EXTRACTED_ONLY") else 1


if __name__ == "__main__":
    sys.exit(main())
