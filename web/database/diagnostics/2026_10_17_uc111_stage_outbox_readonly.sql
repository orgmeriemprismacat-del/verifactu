-- UC-111 A111-01: WEB staging outbox preflight (READ ONLY).
-- Run separately against the selected WEB physical DB; no cross-host JOIN.
-- Do not execute for a schema that lacks the outbox table: inspect TABLES first.
SELECT DATABASE() AS selected_web_database;
SELECT TABLE_NAME,ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME IN ('inscripcions','recent_titulat','web_sif_integration_outbox')
ORDER BY TABLE_NAME;

-- Both single-column full-length UNIQUE indexes must exist for runtime GO.
SELECT INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='web_sif_integration_outbox'
ORDER BY INDEX_NAME, SEQ_IN_INDEX;

-- Run the following aggregates ONLY once the table exists and is reviewed.
-- No enrollment IDs, NIF, names, tokens, HMAC keys or event payloads exposed.
SELECT STATUS,COUNT(*) AS operations
FROM web_sif_integration_outbox
WHERE SOURCE_KIND='INSCRIPCIO'
  AND EVENT_KIND='NOVICE_JASOM_STAGE_REQUESTED'
GROUP BY STATUS ORDER BY STATUS;

-- ACK without an authoritative PAY operation UUID is not a safe receipt.
SELECT COUNT(*) AS ack_missing_uuid
FROM web_sif_integration_outbox
WHERE SOURCE_KIND='INSCRIPCIO'
  AND EVENT_KIND='NOVICE_JASOM_STAGE_REQUESTED'
  AND STATUS='ACKNOWLEDGED'
  AND (ACK_RESOURCE_UUID IS NULL OR ACK_RESOURCE_UUID='');

-- Every outbox intent belongs to a durable JASOM+novice row. COUNT only.
SELECT COUNT(*) AS orphan_staging_intents
FROM web_sif_integration_outbox o
LEFT JOIN inscripcions i ON i.ID=CAST(o.SOURCE_ID AS UNSIGNED)
LEFT JOIN recent_titulat r ON r.ID_INSC=i.ID
WHERE o.SOURCE_KIND='INSCRIPCIO'
  AND o.EVENT_KIND='NOVICE_JASOM_STAGE_REQUESTED'
  AND (i.ID IS NULL OR i.CURS<>'JASOM' OR r.ID_INSC IS NULL);

-- UC-111 / 20-10-2026: replay UC107 cannot trust STATUS alone.
-- Run ONLY after schema inventory confirms outbox and its full column shape.
-- Counts only; never return tokens, payment IDs, names, DNI or fiscal data.
SELECT COUNT(*) AS replay_outbox_state_incoherent
FROM web_sif_integration_outbox o
WHERE o.SOURCE_KIND='INSCRIPCIO'
  AND o.EVENT_KIND='NOVICE_JASOM_STAGE_REQUESTED'
  AND (
    (o.STATUS='PENDING' AND
      (o.CLAIM_TOKEN IS NOT NULL OR o.ACK_RESOURCE_UUID IS NOT NULL
       OR o.ATTEMPTS >= 5))
    OR (o.STATUS='PROCESSING' AND
      (o.CLAIM_TOKEN IS NULL OR o.ACK_RESOURCE_UUID IS NOT NULL
       OR o.ATTEMPTS NOT BETWEEN 1 AND 5))
    OR (o.STATUS='ACKNOWLEDGED' AND
      (o.ACK_RESOURCE_UUID IS NULL OR o.CLAIM_TOKEN IS NOT NULL
       OR o.ATTEMPTS NOT BETWEEN 1 AND 5))
    OR o.STATUS NOT IN ('PENDING','PROCESSING','ACKNOWLEDGED',
                        'REVIEW_REQUIRED','FAILED')
  );

-- Same WEB physical database only: these fields must agree before a
-- committed JASOM UC107 receipt can be replayed. Non-canonical/NULL values
-- are counted as incidents instead of being cast to a valid participant.
SELECT COUNT(DISTINCT o.ID) AS replay_origin_incoherent
FROM web_sif_integration_outbox o
LEFT JOIN inscripcions i
  ON o.SOURCE_ID REGEXP '^[1-9][0-9]*$'
 AND i.ID=CAST(o.SOURCE_ID AS UNSIGNED)
LEFT JOIN recent_titulat r ON r.ID_INSC=i.ID
LEFT JOIN uc107_enrollment_receipt receipt ON receipt.ID_INSC=i.ID
WHERE o.SOURCE_KIND='INSCRIPCIO'
  AND o.EVENT_KIND='NOVICE_JASOM_STAGE_REQUESTED'
  AND (
    i.ID IS NULL OR i.CURS IS NULL OR i.CURS<>'JASOM'
    OR i.`INSC CURS` IS NULL OR i.`INSC CURS` NOT IN (0,1)
    OR r.ID_INSC IS NULL OR r.VALIDAT IS NULL OR r.VALIDAT NOT IN (0,1,2)
    OR receipt.ID_INSC IS NULL OR receipt.CHANNEL IS NULL
    OR receipt.CHANNEL<>'CURS'
    OR receipt.STATUS IS NULL OR receipt.STATUS<>'COMMITTED'
    OR i.IDPAG IS NULL OR i.IDPAG<=0
    OR NOT (i.IDPAG <=> receipt.IDPAG)
    OR NOT (o.SNAPSHOT_SHA256 <=>
            SHA2(CONCAT('uc111:stage-intent:v1|',i.ID,'|',i.IDPAG),256))
  );

-- Operators classify these terminal outcomes; do not reset/repost them.
SELECT STATUS,COUNT(*) AS requires_operator_review
FROM web_sif_integration_outbox
WHERE SOURCE_KIND='INSCRIPCIO'
  AND EVENT_KIND='NOVICE_JASOM_STAGE_REQUESTED'
  AND STATUS IN ('REVIEW_REQUIRED','FAILED')
GROUP BY STATUS ORDER BY STATUS;

-- A duplicate recent_titulat/UC107 receipt makes the replay JOIN ambiguous.
-- COUNT(*)=1 is mandatory in the runtime, even if every joined value matches.
SELECT COUNT(*) AS replay_ambiguous_join_sources
FROM (
  SELECT o.ID
  FROM web_sif_integration_outbox o
  JOIN inscripcions i ON i.ID=CAST(o.SOURCE_ID AS UNSIGNED)
  JOIN recent_titulat r ON r.ID_INSC=i.ID
  JOIN uc107_enrollment_receipt receipt ON receipt.ID_INSC=i.ID
  WHERE o.SOURCE_KIND='INSCRIPCIO'
    AND o.EVENT_KIND='NOVICE_JASOM_STAGE_REQUESTED'
    AND o.SOURCE_ID REGEXP '^[1-9][0-9]*$'
  GROUP BY o.ID HAVING COUNT(*)<>1
) AS ambiguous_replay_sources;
