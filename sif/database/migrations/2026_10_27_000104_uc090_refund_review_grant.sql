-- UC090 additive review-grant compatibility. PREPARED ONLY, NOT APPLIED.
-- Run AFTER 2026_10_27_000095_uc090_commercial_authorities.sql.
-- This ALTER is required if the original table was already installed with
-- its earlier check, because CREATE TABLE IF NOT EXISTS cannot update CHECKs.
-- No grant rows are created by this migration.
ALTER TABLE uc090_postpayment_reviewer_grant
    DROP CHECK chk_uc090_review_action,
    ADD CONSTRAINT chk_uc090_review_action CHECK (
        ACTION_CODE IN (
            'UC090_APPROVE_POSTPAY',
            'UC090_AUTHORIZE_PRICE',
            'UC090_ATTACH_PROOF',
            'UC090_REVIEW_PROOF',
            'UC090_AUTHORIZE_PAYER',
            'UC090_SETTLE_CREDIT',
            'UC090_SETTLE_REFUND'
        )
    );
-- Only separately approved and unrevoked case-specific actor grants may
-- authorize UC090_SETTLE_REFUND. CREDIT or fiscal approvals do not imply it.
