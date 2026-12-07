-- UC-090 addon to 000100 notification outbox. PREPARED, NOT APPLIED.
-- No contact address, personal identity, message body, financial transfer or
-- secret lease token is persisted by this migration. Previous 000090, 000092
-- and 000100 UC090 migrations must be present before application.
ALTER TABLE uc090_notification_outbox
    ADD COLUMN RECIPIENT_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD COLUMN AUTHORIZATION_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD COLUMN DELIVERY_LEASE_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD COLUMN PROVIDER_ACK_HASH CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD COLUMN SENT_AT DATETIME(6) NULL,
    ADD CONSTRAINT chk_uc090_delivery_verified_fields CHECK (
        (STATUS = 'PENDING' AND RECIPIENT_HASH IS NULL AND AUTHORIZATION_HASH IS NULL
            AND DELIVERY_LEASE_HASH IS NULL AND PROVIDER_ACK_HASH IS NULL AND SENT_AT IS NULL)
        OR (STATUS = 'SENDING' AND RECIPIENT_HASH IS NOT NULL AND AUTHORIZATION_HASH IS NOT NULL
            AND DELIVERY_LEASE_HASH IS NOT NULL AND PROVIDER_ACK_HASH IS NULL AND SENT_AT IS NULL)
        OR (STATUS = 'SENT' AND RECIPIENT_HASH IS NOT NULL AND AUTHORIZATION_HASH IS NOT NULL
            AND DELIVERY_LEASE_HASH IS NOT NULL AND PROVIDER_ACK_HASH IS NOT NULL AND SENT_AT IS NOT NULL)
        OR (STATUS = 'REVIEW_REQUIRED' AND PROVIDER_ACK_HASH IS NULL)
    );
-- No cron or dispatcher auto-enabled. A SENDING timeout remains ambiguous and
-- is not reclaimed by claim(); reconcile provider-side idempotency externally.
