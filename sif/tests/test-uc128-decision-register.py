#!/usr/bin/env python3
"""Pure tests for the offline UC128 governance guard (no GitHub or network)."""
import importlib.util
from pathlib import Path
import subprocess
import sys
import tempfile

CHECKER = Path(__file__).resolve().parents[1] / "scripts/check-uc128-decision-register.py"
spec = importlib.util.spec_from_file_location("uc128_decision_checker", CHECKER)
module = importlib.util.module_from_spec(spec)
assert spec.loader is not None
spec.loader.exec_module(module)

MAIN = ("# Decisions\n"
    "## 2026 · DEC-UC069-CONFIRM-2026-10-16-01\n"
    "## 2026 · DEC-UC087-DADES-FACTURACIO-2026-10-16-01\n"
    "## 2026 · DEC-UC088-PAGAMENT-CONJUNT-MULTIRECEPTOR-2026-10-16-01\n"
    "Main decision remains intact\n")
UC128 = ("## 2026 · DEC-UC128-MINIM-2026-10-16-01\n"
    "Normalització postal avançada AJORNADA EXPRESSAMENT.\n")
VALID = MAIN + UC128
checks = 0

def expect(ok: bool, label: str) -> None:
    global checks
    if not ok:
        raise AssertionError(label)
    checks += 1

expect(module.check(MAIN, VALID) == [], "additive registry is accepted")
expect(module.check(MAIN, MAIN), "missing UC128 decision is rejected")
expect(module.check(MAIN, MAIN.replace("Main decision remains intact", "") + UC128),
       "missing canonical line is rejected")
expect(module.check(MAIN, MAIN.replace("DEC-UC087", "DELETED-UC087") + UC128),
       "replaced approved decision is rejected")
expect(module.check(MAIN, VALID + UC128), "duplicate UC128 header is rejected")
expect(module.check(MAIN, VALID.replace("AJORNADA", "BORRADA")),
       "postponement cannot silently disappear")

OTHER_DECISION = MAIN.replace(
    "Main decision remains intact",
    "Main decision remains intact\nNormalització postal avançada AJORNADA en una altra decisió",
) + UC128.replace("Normalització postal avançada AJORNADA EXPRESSAMENT.",
                  "Dades fiscals mínimes confirmades.")
expect(module.check(MAIN, OTHER_DECISION),
       "postal postponement in another decision cannot substitute the UC128 approval")
RELOCATED = VALID.replace("Normalització postal avançada AJORNADA EXPRESSAMENT.",
                         "Dades fiscals mínimes confirmades.\n## 2026 · ALTRES DECISIONS\n"
                         "Normalització postal avançada AJORNADA EXPRESSAMENT.")
expect(module.check(MAIN, RELOCATED),
       "a later section cannot supply UC128's postponed normalization")
expect(module.check(VALID, VALID) == [],
       "a main register already containing one approved UC128 entry is valid")
expect(module.check(MAIN, VALID.replace("AJORNADA", "ajornada")) == [],
       "lowercase spelling of the UC128 postponement remains valid")
expect(module.check(MAIN, VALID.replace(
    "Normalització postal avançada AJORNADA EXPRESSAMENT.",
    "Normalització postal avançada ACTIVADA. Una altra tasca AJORNADA.")),
    "unrelated postponement in the SAME UC128 section cannot misstate the postal decision")
expect(module.check(MAIN, VALID.replace(
    "Normalització postal avançada AJORNADA EXPRESSAMENT.",
    "Normalització postal avançada NO AJORNADA.")),
    "a negated deferral is never equivalent to postponement")
expect(module.check(MAIN, VALID.replace(
    "Normalització postal avançada AJORNADA EXPRESSAMENT.",
    "Normalització postal avançada pendent; una altra prova AJORNADA.")),
    "a separate sentence clause cannot provide the required deferral")
expect(module.check(MAIN, VALID.replace(
    "Normalització postal avançada AJORNADA EXPRESSAMENT.",
    "Normalització postal avançada **resta AJORNADA** fins a decisió.")) == [],
    "Markdown emphasis and a positive deferral phrase are supported")
expect(module.check(MAIN, ""), "empty candidate rejected")
expect(module.check("", VALID), "empty canonical rejected")
expect(module.check(MAIN, VALID.replace("UC069", "UC999")),
       "lost UC069 contract rejected")
with tempfile.TemporaryDirectory(prefix="uc128-decisions-") as temp:
    canonical, candidate = Path(temp) / "main.md", Path(temp) / "pr.md"
    canonical.write_text(MAIN, encoding="utf-8")
    candidate.write_text(VALID, encoding="utf-8")
    cmd = [sys.executable, str(CHECKER),
           "--main", str(canonical), "--candidate", str(candidate)]
    run = subprocess.run(cmd, capture_output=True, text=True, check=False)
    expect(run.returncode == 0 and "PASS" in run.stdout, "CLI success")
    candidate.write_text(VALID + UC128, encoding="utf-8")
    run = subprocess.run(cmd, capture_output=True, text=True, check=False)
    expect(run.returncode == 1 and "FAIL" in run.stderr, "CLI duplicate failure")
    run = subprocess.run(cmd[:-1] + [str(Path(temp) / "missing.md")],
                         capture_output=True, text=True, check=False)
    expect(run.returncode == 2 and "NO EXECUTAT" in run.stderr,
           "CLI missing canonical file never pretends success")
print(f"UC128 governance checker synthetic tests: {checks}/20 PASS")
