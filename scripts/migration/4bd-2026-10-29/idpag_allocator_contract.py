"""Shared lock and singleton contract for the existing WEB/INTRA allocator.

Kept separate so a structure-only release need not include a data backfill CLI.
"""
import re

ALLOCATOR_LOCK = 'prisma_inscripcions_idpag_allocator'

# The second name is the existing WEB-DEV spelling observed on 2026-11-06.
# Names alone never prove equivalence: exactly one enforced ID=1 CHECK is
# required. New DDL continues using the canonical first spelling.
SINGLETON_CHECK_NAMES = frozenset({
    'chk_idpag_sequence_singleton',
    'chk_idpag_seq_singleton',
})


def singleton_check_matches(checks):
    if not isinstance(checks, (list, tuple)) or len(checks) != 1:
        return False
    check = checks[0]
    if not isinstance(check, dict) or check.get('CONSTRAINT_NAME') not in SINGLETON_CHECK_NAMES \
            or check.get('ENFORCED') != 'YES' or not isinstance(check.get('CHECK_CLAUSE'), str):
        return False
    return re.sub(r'[\s`()]+', '', check['CHECK_CLAUSE']).lower() == 'id=1'
