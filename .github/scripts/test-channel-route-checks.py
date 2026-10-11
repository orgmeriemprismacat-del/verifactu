#!/usr/bin/env python3
"""Isolated fail-closed regression tests for run-channel-route-checks.sh.

Fixtures contain stub channel runners. They do NOT assert that real project suites pass.
"""
import os
from pathlib import Path
import shutil
import subprocess
import tempfile

SOURCE = Path(__file__).with_name("run-channel-route-checks.sh")
RUNNERS = (
    "intranet/tests/run-uc001-boundary.sh",
    "intranet/tests/run-uc002-tombstones.sh",
    "intranet/tests/run-uc007-read-boundary.sh",
    "intranet/tests/run-uc012-claim-batch-result.sh",
    "intranet/tests/run-uc012-claim-http-contract.sh",
    "intranet/tests/run-uc012-guard.sh",
    "web/tests/run_uc108_transport_checks.sh",
    "web/tests/run_uc108_backend_boundary_checks.sh",
    "codi-drive/web-actual/tests/run_uc108_checks.sh",
    "codi-drive/intranet-actual/tests/run_ao_checks.sh",
    "codi-drive/intranet-actual/tests/run_uc004_sif_checks.sh",
)


def write(root: Path, relative: str, content: str) -> Path:
    target = root / relative
    target.parent.mkdir(parents=True, exist_ok=True)
    target.write_text(content, encoding="utf-8")
    return target


def check_case(name: str, mutation=None, should_pass=False) -> None:
    with tempfile.TemporaryDirectory(prefix="channel-smoke-test-") as temporary:
        root = Path(temporary)
        script = root / ".github/scripts/run-channel-route-checks.sh"
        script.parent.mkdir(parents=True)
        shutil.copyfile(SOURCE, script)
        for runner in RUNNERS:
            write(root, runner, "#!/bin/sh\nexit 0\n")
        for channel in ("intranet", "web"):
            write(root, f"{channel}/fixture.php", '<?php echo "ok";\n')
            write(root, f"{channel}/fixture.js", 'console.log("ok");\n')
        write(root, "codi-drive/pay-prisma-cat-canvis-verifactu/fixture.php", '<?php echo "ok";\n')
        env = os.environ.copy()
        if mutation:
            mutation(root, env)
        result = subprocess.run(
            ["bash", str(script)], capture_output=True, text=True,
            env=env, timeout=40, check=False,
        )
        ok = (result.returncode == 0) == should_pass
        if not ok:
            raise AssertionError(
                f"{name}: expected {'PASS' if should_pass else 'FAIL'}, "
                f"exit={result.returncode}\n{result.stdout}\n{result.stderr}"
            )
        print(f"PASS: {name} (exit={result.returncode})")


def bad_find(root: Path, env: dict) -> None:
    tool = write(root, "fake-bin/find", '#!/bin/sh\necho "forced failure" >&2\nexit 12\n')
    tool.chmod(0o755)
    env["PATH"] = str(tool.parent) + os.pathsep + env.get("PATH", "")


def main() -> None:
    if not shutil.which("php") or not shutil.which("node"):
        raise RuntimeError("PHP and Node are required for isolated runner tests")
    check_case("valid fixture", should_pass=True)
    check_case("PHP syntax failure", lambda root, _: write(root, "web/fixture.php", "<?php function (\n"))
    check_case("JavaScript syntax failure", lambda root, _: write(root, "intranet/fixture.js", "const = ;\n"))
    check_case("empty PHP sources", lambda root, _: (root / "web/fixture.php").unlink())
    check_case("missing runner", lambda root, _: (root / RUNNERS[0]).unlink())
    check_case("missing checkout directory", lambda root, _: shutil.rmtree(root / "codi-drive/pay-prisma-cat-canvis-verifactu"))
    check_case("failed source enumeration", bad_find)
    check_case("failed child suite", lambda root, _: write(root, RUNNERS[6], "#!/bin/sh\nexit 23\n"))
    check_case("missing UC-108 backend runner", lambda root, _: (root / RUNNERS[7]).unlink())
    check_case("failed UC-108 backend suite", lambda root, _: write(root, RUNNERS[7], "#!/bin/sh\nexit 42\n"))
    print("PASS: 10 isolated channel runner regression cases (NOT the real channel suites)")


if __name__ == "__main__":
    main()
