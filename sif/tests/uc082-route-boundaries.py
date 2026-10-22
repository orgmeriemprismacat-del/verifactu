"""Execute disabled/method guards of real PHP routes; no HTTP/session/DB claim."""
from pathlib import Path
import json
import os
import subprocess

root = Path(__file__).resolve().parents[1]
cases = [
    ("public/api/reconciliation/legacy-batch.php", "GET", 405),
    ("public/api/reconciliation/legacy-batch.php", "POST", 503),
    ("public/sif/reconciliacio/actions.php", "GET", 405),
    ("public/sif/reconciliacio/actions.php", "POST", 503),
    ("public/sif/reconciliacio/index.php", "GET", 503),
    ("public/sif/reconciliacio/index.php", "POST", 405),
]
env = dict(os.environ)
env.pop("SIF_UC082_ENABLED", None)
code = '$_SERVER["REQUEST_METHOD"]=$argv[1]; require $argv[2]; fwrite(STDERR,"STATUS=".http_response_code());'
for route, method, expected in cases:
    result = subprocess.run(["php", "-r", code, method, str(root / route)],
                            env=env, text=True, capture_output=True, timeout=10)
    assert result.returncode == 0, result.stderr
    assert result.stderr == f"STATUS={expected}", result.stderr
    if route.endswith("legacy-batch.php") or route.endswith("actions.php"):
        assert json.loads(result.stdout)["ok"] is False
    assert "Warning" not in result.stdout and "Fatal" not in result.stdout
    print(f"PASS {route} {method} -> {expected} before configuration/PDO")
print("6 PASS / 0 FAIL; PHP GUARDS ONLY")
