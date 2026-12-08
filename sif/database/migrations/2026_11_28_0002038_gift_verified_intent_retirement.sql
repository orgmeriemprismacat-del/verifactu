-- UC-017 / #2038. Candidate only; review physical schema before applying.
-- REGAL uses SOURCE_ID = regal.ID, not an enrollment IDPAG.
-- All existing CURS/PACK/GRUP/USOC proof identities remain unchanged.
ALTER TABLE redsys_verified_intent_retirement
    MODIFY COLUMN IDPAG BIGINT UNSIGNED NULL;
