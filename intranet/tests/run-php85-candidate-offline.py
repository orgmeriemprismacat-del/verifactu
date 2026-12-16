#!/usr/bin/env python3
"""Offline candidate QA: explicit PHP 8.4 and 8.5, no deploy or live services."""
import argparse
import os
from pathlib import Path
import shutil
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
TESTS = ROOT / "tests"
TOOLS = ROOT / "tools"
PHP_TESTS = (
    "test-php85-array-boundaries.php",
    "test-php85-text-html.php",
    "test-php85-session-boundaries.php",
    "test-php85-legacy-objects.php",
    "test-php85-legacy-db-close.php",
    "test-php85-aula-boundaries.php",
    "test-php85-edition-boundaries.php",
    "test-php85-tutor-boundaries.php",
    "test-php85-communicate-boundaries.php",
    "test-php85-communicate-template-boundaries.php",
    "test-php85-certificate-read-boundaries.php",
    "test-php85-certificate-mail-boundaries.php",
    "test-phpmailer750-offline.php",
)
PHP_FLAGS = ["-d", "error_reporting=32767", "-d", "display_errors=stderr", "-d", "log_errors=0"]


def run(command, timeout=120):
    return subprocess.run(command, cwd=ROOT, capture_output=True, text=True,
                          encoding="utf-8", errors="replace", timeout=timeout, check=False)


def checked_binary(value, minor):
    binary = shutil.which(value)
    if not binary:
        raise ValueError(f"PHP 8.{minor}: executable not found: {value}")
    binary = os.path.abspath(binary)
    result = run([binary, *PHP_FLAGS, "-r", 'echo PHP_VERSION_ID, " ", PHP_SAPI;'], 15)
    if result.returncode or result.stderr:
        raise ValueError(f"PHP 8.{minor}: runtime probe failed")
    fields = result.stdout.split()
    if (len(fields) != 2 or not fields[0].isdigit() or fields[1] != "cli"
            or int(fields[0]) // 100 != 800 + minor):
        raise ValueError(f"Expected PHP 8.{minor} CLI, received {result.stdout.strip()!r}")
    return binary, fields[0]


def check(label, command, timeout=120):
    try:
        result = run(command, timeout)
    except (OSError, subprocess.TimeoutExpired) as exc:
        print(f"FAIL {label}: {type(exc).__name__}", flush=True)
        return False
    ok = result.returncode == 0 and not result.stderr.strip()
    print(f"{'PASS' if ok else 'FAIL'} {label} (exit={result.returncode})", flush=True)
    if result.stdout.strip():
        print(result.stdout.rstrip(), flush=True)
    if result.stderr.strip():
        print(result.stderr.rstrip(), flush=True)
    return ok


def lint(binary):
    total = failures = 0
    def walk_error(exc):
        nonlocal failures
        failures += 1
        print(f"UNVERIFIED directory traversal: {exc}", flush=True)

    for directory, dirs, names in os.walk(ROOT, followlinks=False, onerror=walk_error):
        for name in sorted(dirs):
            if (Path(directory) / name).is_symlink():
                dirs.remove(name)
                print(f"UNVERIFIED symlink directory: {Path(directory, name).relative_to(ROOT)}")
                failures += 1
        dirs.sort()
        for name in sorted(names):
            if not name.lower().endswith(".php"):
                continue
            path = Path(directory) / name
            if path.is_symlink():
                print(f"UNVERIFIED symlink PHP file: {path.relative_to(ROOT)}")
                failures += 1
                continue
            total += 1
            try:
                result = run([binary, *PHP_FLAGS, "-l", str(path)], 30)
                if result.returncode or result.stderr.strip():
                    failures += 1
                    print(f"FAIL lint {path.relative_to(ROOT)}: {result.stdout}{result.stderr}")
            except (OSError, subprocess.TimeoutExpired) as exc:
                failures += 1
                print(f"FAIL lint {path.relative_to(ROOT)}: {type(exc).__name__}")
    print(f"Lint: {total} files; {failures} failures/unverified paths", flush=True)
    return total > 0 and failures == 0


def suite(binary, version):
    print(f"\n=== PHP_VERSION_ID {version} ===", flush=True)
    results = [lint(binary)]
    results.append(check("runtime dependencies (CLI only)", [binary, *PHP_FLAGS,
                         str(TOOLS / "check-php85-runtime-dependencies.php")]))
    scanner = TOOLS / "check-php85-compatibility.php"
    results.append(check("candidate compatibility scan", [binary, *PHP_FLAGS, str(scanner)]))
    results.append(check("scanner fixtures", [sys.executable,
                         str(TESTS / "run-php85-compatibility-scanner.py"), str(scanner), binary]))
    for name in PHP_TESTS:
        results.append(check(name, [binary, *PHP_FLAGS, str(TESTS / name)]))
    for name in ("run-php85-http-stream.py", "run-php85-http-stream-clients.py"):
        results.append(check(name, [sys.executable, str(TESTS / name), binary], 150))
    print(f"Offline groups passed: {sum(results)}/{len(results)}", flush=True)
    return all(results)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--php84", required=True, help="PHP 8.4 CLI executable")
    parser.add_argument("--php85", required=True, help="PHP 8.5 CLI executable")
    args = parser.parse_args()
    # Verify both interpreters before starting any suite; never fall back to default PHP.
    try:
        runtimes = [checked_binary(args.php84, 4), checked_binary(args.php85, 5)]
    except (ValueError, OSError, subprocess.TimeoutExpired) as exc:
        print(f"UNVERIFIED: {exc}", file=sys.stderr)
        return 2
    print("Use only an isolated checkout without live credentials. HTTP fixtures are loopback only.")
    results = [suite(binary, version) for binary, version in runtimes]
    print("Offline QA:", "PASS" if all(results) else "FAIL")
    print("Not verified: FPM/hosting, PHPCompatibility, MySQL, SMTP delivery, functional HTTP, PDF and deployment.")
    return 0 if all(results) else 1


if __name__ == "__main__":
    sys.exit(main())
