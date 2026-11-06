# Frozen parent source bytes for the C43 test fixture

These nine `.php.txt` files are immutable public source data from PR #1410
commit `ad52b85c8975f7ef1f15210df092a0295ee4a375` (C50 R7). Their exact hashes
are the corresponding entries in the frozen `current_source_profile_c50.json`
runtime map. They complement the four existing C43 source-data fixtures.

`test_sif_effect_matrix_c43.py` first qualifies the complete live C51 profile,
then copies these bytes only into a discarded C43 evidence fixture as data.
It checks every hash and qualifies the current C51 profile again afterwards.
These files are never executed, included or autoloaded as PHP. They are not a
second MigrationRunner, an application dependency or a source for execution.
The current C51 runner and guards are exercised by the separate native suite.

No historical C43 review notes, source hashes, SQL or classifications are
rewritten to make the historical review fit the changed C51 implementation.
