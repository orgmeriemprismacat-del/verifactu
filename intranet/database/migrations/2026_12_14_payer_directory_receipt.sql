-- Candidate only, intra_dev. All three tables must use InnoDB.
CREATE TABLE intra_payer_directory_receipt (
    request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    entity_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
) ENGINE=InnoDB;
