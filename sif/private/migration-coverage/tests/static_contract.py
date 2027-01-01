"""Static checks only. Run locally; PHP contract runner is a separate test."""
import json
import re
from pathlib import Path
from collections import Counter

root = Path(__file__).resolve().parents[1]
cat = json.loads((root / "catalog.json").read_text())
assert cat["format"] == "PRISMA_MIGRATION_COVERAGE_CATALOG_V1"
assert re.fullmatch(r"[a-f0-9]{40}", cat["source_commit"])
assert cat["definition_files"] == 221
assert tuple(cat["roles"]) == ("GESTIO", "WEB", "SIF")
assert len(cat["roles"]["SIF"]) == 200 and len(cat["roles"]["WEB"]) == 104
assert sum(e["lane"] == "RETAIN_MAPPED_ORIGINAL" for e in cat["roles"]["WEB"].values()) == 61
assert cat["roles"]["WEB"]["inscripcions"]["lane"] == "MIGRATE_ORIGINAL"
assert cat["roles"]["WEB"]["fact_rels"]["lane"] == "MIGRATE_ORIGINAL"
assert cat["roles"]["WEB"]["params"]["lane"] == "INITIALIZE_OR_VERIFY"
for role in ("WEB", "SIF"):
    for name, e in cat["roles"][role].items():
        assert re.fullmatch(r"[A-Za-z0-9_]{1,64}", name), (role, name)
        assert e["owner"] and e["why"] and isinstance(e["source"], list)
        assert not any(".." in file or not file.endswith(".sql") for file in e["definitions"])
for name in ("factura_registres", "fiscal_queue", "redsys_callback_queue", "notification_outbox"):
    assert cat["roles"]["SIF"][name]["lane"] == "NATIVE_ONLY", name
for name in ("prisma_migration_v3",):
    assert all(cat["roles"][role][name]["lane"] == "LOCAL_LEDGER" for role in ("WEB", "SIF"))
assert cat["roles"]["WEB"]["prisma_web_origin"]["lane"] == "LOCAL_LEDGER"
sql = (root / "coverage.php").read_text()
cron = (root / "cron.php").read_text()
support = (root / "audit-support.php").read_text()
assert "MigrationCoverageSupport::read" in sql and "MigrationCoverageSupport::connect" in cron
assert "MigrationLiveAnalysis::readSql" in support and "START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY" in support
assert "final-sif-audit.php" not in cron and "produccio/jobs.php" not in cron and "preparation.php" not in cron
assert "MigrationAnalysisDb::open" in cron and "START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY" in cron
assert "apply_authorized'=>false" in sql and "database_writes'=>0" in sql
assert "private/migration-coverage-data" in cron and "coverage.local.php" in (root / ".gitignore").read_text()
assert "migration-report.json" in cron and "reconstruction-backlog.json" in cron
assert "WAITING_FOR_MIGRATION_COVERAGE_REVIEW" in cron
for file in (sql, cron, support):
    assert not re.search(r"['\"](?:INSERT|UPDATE|DELETE|REPLACE|ALTER|DROP|TRUNCATE|CREATE|GRANT)\s", file)
assert "COVERAGE_PIN_CHANGED" in cron and "COVERAGE_SCHEMA_DRIFT" in cron
assert "COVERAGE_UNEXPECTED_EARLY_EXIT" in cron
assert "NO_FISCAL_CLAIM_PENDING_UNOBSERVABLE" in sql
for role, tables in cat["roles"].items():
    print(role, len(tables), dict(Counter(e["lane"] for e in tables.values())))
print("PASS static coverage contract (not PHP lint or MySQL verification)")
