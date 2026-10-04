-- UC-027 / UC-072.
-- A cancellation decision may explicitly retain already collected funds.
-- NON_RETURN_EXIT consumes those funds from the enrollment ledger without
-- fabricating a REFUND, a credit balance or another bank transaction.

ALTER TABLE enrollment_fund_movement
    DROP CHECK chk_enrollment_fund_type,
    DROP CHECK chk_enrollment_fund_parties,
    ADD CONSTRAINT chk_enrollment_fund_type CHECK (
        MOVEMENT_TYPE IN (
            'EXTERNAL_ALLOCATION',
            'INTERNAL_TRANSFER',
            'REVERSAL',
            'COMPENSATION_ALLOCATION',
            'REFUND_EXIT',
            'CREDIT_CREATE',
            'NON_RETURN_EXIT'
        )
    ),
    ADD CONSTRAINT chk_enrollment_fund_parties CHECK (
        (MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
            AND ID_INSC_ORIGEN IS NULL
            AND ID_INSC_DESTI IS NOT NULL
            AND UUID_PAYMENT IS NOT NULL
            AND UUID_CREDIT IS NULL)
        OR
        (MOVEMENT_TYPE = 'COMPENSATION_ALLOCATION'
            AND ID_INSC_ORIGEN IS NULL
            AND ID_INSC_DESTI IS NOT NULL
            AND UUID_PAYMENT IS NOT NULL
            AND (
                UUID_CREDIT IS NULL
                OR (
                    UUID_CREDIT IS NOT NULL
                    AND UUID_FACTURA IS NOT NULL
                    AND ID_FACTURA_LINIA IS NOT NULL
                )
            ))
        OR
        (MOVEMENT_TYPE = 'INTERNAL_TRANSFER'
            AND ID_INSC_ORIGEN IS NOT NULL
            AND ID_INSC_DESTI IS NOT NULL
            AND ID_INSC_ORIGEN <> ID_INSC_DESTI
            AND UUID_CREDIT IS NULL)
        OR
        (MOVEMENT_TYPE = 'REFUND_EXIT'
            AND ID_INSC_ORIGEN IS NOT NULL
            AND ID_INSC_DESTI IS NULL
            AND UUID_PAYMENT IS NOT NULL
            AND UUID_CREDIT IS NULL)
        OR
        (MOVEMENT_TYPE = 'CREDIT_CREATE'
            AND ID_INSC_ORIGEN IS NOT NULL
            AND ID_INSC_DESTI IS NULL
            AND UUID_CREDIT IS NOT NULL)
        OR
        (MOVEMENT_TYPE = 'NON_RETURN_EXIT'
            AND ID_INSC_ORIGEN IS NOT NULL
            AND ID_INSC_DESTI IS NULL
            AND UUID_PAYMENT IS NULL
            AND UUID_CREDIT IS NULL
            AND UUID_FACTURA IS NULL
            AND ID_FACTURA_LINIA IS NULL)
        OR
        (MOVEMENT_TYPE = 'REVERSAL'
            AND REVERSES_UUID_MOVEMENT IS NOT NULL)
    );
