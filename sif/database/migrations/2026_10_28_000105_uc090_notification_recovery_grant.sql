-- PREPARED ONLY. No grant is created and no flag is enabled.
-- Apply after UC090 000095/000104, under separate deployment authorization.
ALTER TABLE uc090_postpayment_reviewer_grant
    DROP CHECK chk_uc090_review_action,
    ADD CONSTRAINT chk_uc090_review_action CHECK (ACTION_CODE IN (
        'UC090_APPROVE_POSTPAY','UC090_AUTHORIZE_PRICE','UC090_ATTACH_PROOF',
        'UC090_REVIEW_PROOF','UC090_AUTHORIZE_PAYER','UC090_SETTLE_CREDIT',
        'UC090_SETTLE_REFUND','UC090_RECONCILE_NOTIFICATION'
    ));
-- An explicit unrevoked case+actor grant is required in addition to the
-- configured reconciliation role. This never grants a right to resend email.
