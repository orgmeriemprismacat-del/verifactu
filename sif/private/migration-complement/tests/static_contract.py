from pathlib import Path
import re
root=Path(__file__).resolve().parents[1]
src=(root/'complement.php').read_text()
cron=(root/'cron.php').read_text()
assert "const USER_MANUAL=['promocions','codis_errors_web','tramitsDep']" in src
assert "const EXCLUDED=['provincies','keywords']" in src
assert "DEFERRED_NO_BACKFILL" in src
assert "MigrationCoverageSupport::read" in src
assert "START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY" in cron
assert "private/migration-complement-data" in cron
assert "missing-web-selects.sql" in cron and "private-residual-review.json" in cron
for file in (src,cron):
    assert not re.search(r"['\"](?:INSERT|UPDATE|DELETE|REPLACE|ALTER|DROP|TRUNCATE|CREATE|GRANT)\s",file)
assert "COMPLEMENT_COLLATION_REVIEW" in src and "COMPLEMENT_PIN_CHANGED" in cron
assert "COMPLEMENT_SCHEMA_DRIFT" in cron and "COMPLEMENT_NEW_RUN_REQUIRED" in cron
assert "plan_membership_verified'=>false" in src
assert "credit_balance_observed_count" in cron
assert (root/'manual-key-queries.sql').read_text().count('SELECT ')==10
print('PASS static complement contract')
