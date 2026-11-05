"""Shared lock identity for the existing WEB/INTRA IDPAG allocator.

Kept separate so a structure-only release need not include a data backfill CLI.
"""

ALLOCATOR_LOCK = 'prisma_inscripcions_idpag_allocator'
