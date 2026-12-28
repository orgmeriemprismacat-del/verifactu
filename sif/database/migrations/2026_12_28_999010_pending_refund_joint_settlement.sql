-- FAC044: one immutable UC028 registration and physical REFUND may settle
-- several independently authorized cases. Preserve the existing case-event FK
-- and uniqueness. UC028's external claim and payment idempotency remain the
-- unique physical identity; the service verifies the complete child set.
-- Apply before using signed multi-case receipts. No flag changes.
ALTER TABLE pending_refund_settlement
    DROP PRIMARY KEY,
    DROP INDEX uuid_payment,
    ADD PRIMARY KEY (registration_id, case_id),
    ADD UNIQUE KEY by_payment_case (uuid_payment, case_id);
