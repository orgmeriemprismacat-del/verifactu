-- WEB DEV. PAY must read this field before any linked identity write is enabled.
ALTER TABLE inscripcions
    ADD COLUMN PAY_IDENTITY_EPOCH BIGINT UNSIGNED NOT NULL DEFAULT 0;
