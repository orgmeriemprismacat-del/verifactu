-- UC090 existing action-code capacity; no grants, business data or fiscal effects.
-- Follow the complete canonical prefix through 2026_10_29_000001.
-- Existing CHECK/PK/FK remain in force; historical grants retain their values.
ALTER TABLE uc090_postpayment_reviewer_grant
    MODIFY COLUMN ACTION_CODE VARCHAR(64)
        CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL;
