-- Structure-only prerequisite for a data migration target missing the sequence.
-- Same CREATE definition as 2026_10_14_idpag_sequence.sql; its highwater INSERT
-- is deliberately excluded. The guarded schema runner validates existing tables.
-- Do not initialize a counter or reserve an ID before historical imports finish.
CREATE TABLE IF NOT EXISTS idpag_sequence (
  ID TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  LAST_IDPAG BIGINT UNSIGNED NOT NULL,
  CONSTRAINT chk_idpag_sequence_singleton CHECK (ID = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
