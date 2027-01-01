from pathlib import Path
import re
r=Path(__file__).resolve().parents[1]
src='\n'.join((r/f).read_text() for f in ('economic.php','runtime.php','projection.php','cron.php'))
assert "START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY" in src
assert "MigrationCoverageSupport::read" in src
assert not re.search(r"['\"](?:INSERT|UPDATE|DELETE|REPLACE|ALTER|DROP|TRUNCATE|CREATE|GRANT)\s",src)
assert not re.search(r'->(?:commit|registerPayment|appendExisting|claim|refresh)\(',src)
assert "private/migration-economics-data" in src
assert "DEFERRED_NO_BACKFILL" in src
assert "FinalSifAudit::plans" in src and "ECON_PRIOR_PLAN_OVERLAP" in src
assert "HistoricalReceiptExactPartition::solve" in src
assert "apply_authorized'=>false" in src and "database_writes'=>0" in src
assert "ECON_RECEIPT_REUSED" in src and "ECON_JOURNAL_EXISTS" in src
assert "reviewed.jsonl" not in src and "review-info.json" not in src
assert "FROM cobraments" not in src and "FROM dates_cobraments" not in src
print('PASS static economics contract')
