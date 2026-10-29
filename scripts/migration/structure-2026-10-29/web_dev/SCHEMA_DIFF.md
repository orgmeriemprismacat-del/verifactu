# WEB: diferències estructurals contra el dump fixat

`web_dev (5).sql`, SHA256 `a2eed15fd013794088d3e9ed2e48a5c954c445c6b4de94606876d5e55bd0f4f3`.

Foto: 68 taules. Destí del contracte additiu: 89 taules. Els 34 passos més el CHECK IDPAG separat
no impliquen que el hosting actual conservi aquesta mateixa foto. El pla físic es refà abans d'aplicar.

El manifest conté tipus, defaults, nul·labilitat, collation, ordre dels índexs, CHECK, FK i triggers
complets. Aquest resum enumera els objectes; no substitueix la comparació física del runner.

## Taules absents al dump fixat

| Taula nova | Columnes | Índexs (inclou PK/UNIQUE) | CHECK | FK |
| --- | --- | --- | --- | --- |
| `course_enrollment_pricing_snapshot` | `BASE_AMOUNT`, `CREATED_AT`, `DISCOUNT_AMOUNT`, `DISCOUNT_CODE`, `DISCOUNT_KIND`, `DISCOUNT_MODE`, `DISCOUNT_PCT`, `IDPAG`, `ID_INSC`, `NET_AMOUNT`, `PROMOTION_REF_ID` | `PRIMARY`, `idx_course_pricing_idpag` | `chk_course_pricing_exact_net`, `chk_course_pricing_kind`, `chk_course_pricing_mode` | — |
| `group_enrollment_attempts` | `COMMITTED_AT`, `IDPAG`, `NOTIFICATION_CHECKED_AT`, `NOTIFICATION_STATUS`, `PAYLOAD_SHA256`, `REQUEST_KEY`, `RETURN_TOKEN` | `PRIMARY`, `uq_group_enrollment_idpag` | — | — |
| `fact_relation_maintenance_event` | `ACTOR_ID`, `ACTOR_ROLE`, `AFTER_JSON`, `BEFORE_JSON`, `CORRELATION_ID`, `INPUT_HASH`, `REASON_CODE`, `RECORDED_AT`, `RESULT_JSON`, `UUID_FACTURA`, `UUID_ITEM`, `UUID_RUN` | `PRIMARY`, `idx_uc044_web_invoice` | — | — |
| `sif_legacy_summary_state` | `ESTAT_COBRAMENT`, `NUM_VISIBLE`, `PROJECTION_KEY`, `SNAPSHOT_HASH`, `SOURCE_ID`, `SOURCE_TYPE`, `UPDATED_AT`, `UUID_FACTURA`, `VERSION_NO` | `PRIMARY`, `idx_sif_summary_source` | — | — |
| `sif_legacy_summary_history` | `ESTAT_COBRAMENT`, `NUM_VISIBLE`, `PROJECTION_KEY`, `RECORDED_AT`, `SNAPSHOT_HASH`, `SOURCE_ID`, `SOURCE_TYPE`, `UUID_FACTURA`, `VERSION_NO` | `PRIMARY`, `idx_sif_summary_history_source` | — | — |
| `course_enrollment_attempt_journal` | `ACADEMIC_LOCK_KEY`, `ATTEMPT_ID`, `CREATED_AT`, `ERROR_KIND`, `IDPAG`, `ID_INSC`, `STATE`, `UPDATED_AT` | `PRIMARY`, `idx_course_attempt_academic`, `idx_course_attempt_review` | `chk_course_attempt_identity`, `chk_course_attempt_persisted`, `chk_course_attempt_state` | — |
| `course_enrollment_temporal_snapshot` | `BASE_AMOUNT`, `CREATED_AT`, `CURS_SCOPE`, `DESCOMPTE_ID`, `DISCOUNT_AMOUNT`, `ENROLLMENT_COURSE_CODE`, `ENROLLMENT_EDITION`, `ENROLLMENT_HOURS`, `IDPAG`, `ID_INSC`, `ID_PREU`, `MES_SCOPE`, `NET_AMOUNT`, `PERCENTATGE`, `RULE_EVALUATED_AT_EPOCH`, `RULE_FINGERPRINT`, `RULE_VALID_FROM_EPOCH`, `RULE_VALID_TO_EPOCH`, `TIPUS` | `PRIMARY`, `idx_course_temporal_idpag` | `chk_course_temporal_evaluation`, `chk_course_temporal_money`, `chk_course_temporal_percent`, `chk_course_temporal_type`, `chk_course_temporal_window` | — |
| `uc020b_web_projection_receipt` | `CONFIRMATION_SHA256`, `DECISION_CODE`, `ID_INSC`, `NEW_NET`, `OLD_NET`, `PROPOSAL_SHA256`, `QUOTE_REVISION`, `RECEIPT_SHA256`, `RECORDED_AT_UTC`, `REQUEST_ID`, `TIPUS_DESC`, `UUID_OPERATION`, `UUID_VALIDATION`, `VALID_DESC` | `PRIMARY`, `idx_uc020b_operation`, `uq_uc020b_receipt`, `uq_uc020b_request`, `uq_uc020b_validation` | `chk_uc020b_receipt_amount`, `chk_uc020b_receipt_decision` | — |
| `uc107_confirmation_reissue_audit` | `ACTOR_ID`, `AUDIT_ID`, `CHANNEL`, `CREATED_AT`, `ENROLLMENT_ID`, `REQUEST_HASH`, `TOKEN_SHA256`, `VERIFICATION_REF` | `PRIMARY`, `uc107_reissue_actor_time`, `uc107_reissue_enrollment_time`, `uc107_reissue_request` | `chk_uc107_reissue_channel`, `chk_uc107_reissue_enrollment` | — |
| `uc107_enrollment_receipt` | `ACADEMIC_KEY`, `CHANNEL`, `CREATED_AT`, `IDPAG`, `ID_INSC`, `PAYLOAD_HASH`, `REQUEST_HASH`, `RESOLUTION_JSON`, `RETURN_TOKEN`, `STATUS`, `UPDATED_AT` | `PRIMARY`, `uc107_academic_status`, `uc107_idpag` | `uc107_attempt_status` | — |
| `usoc_enrollment_contract_quote` | `APPROVAL_REF`, `APPROVED_AT`, `APPROVED_BY`, `BASE_AMOUNT`, `CONTRACT_AMOUNT`, `CONTRACT_REF`, `COURSE_CODE`, `COURSE_MONTH`, `COURSE_YEAR`, `DISCOUNT_AMOUNT`, `ENTITY_AMOUNT`, `ID`, `IDPAG`, `ID_INSC`, `ID_PREU`, `STUDENT_AMOUNT`, `VALID_UNTIL` | `PRIMARY`, `idx_usoc_quote_idpag_price`, `uq_usoc_quote_inscription` | `chk_usoc_quote_amounts`, `chk_usoc_quote_ids`, `chk_usoc_quote_validity` | — |
| `usoc_enrollment_quote_revocation` | `QUOTE_ID`, `REVOCATION_REF`, `REVOKED_AT`, `REVOKED_BY` | `PRIMARY` | — | `fk_usoc_quote_revocation` |
| `usoc_secretary_denial_offer` | `BASE_AMOUNT`, `COURSE_CODE`, `COURSE_MONTH`, `COURSE_YEAR`, `CREATED_AT`, `DISCOUNT_AMOUNT`, `IDPAG`, `ID_INSC`, `ID_PREU`, `NET_AMOUNT`, `ORIGINAL_AMOUNT`, `ORIGINAL_MODEL`, `REQUEST_ID`, `TARGET_TYPE` | `PRIMARY`, `uq_usoc_denial_request` | `chk_usoc_denial_amounts`, `chk_usoc_denial_model`, `chk_usoc_denial_type` | — |
| `discount_documentary_projection` | `BASE_AMOUNT`, `CREATED_AT`, `DECISION`, `IDPAG`, `ID_INSC`, `ORIGINAL_AMOUNT`, `ORIGINAL_TYPE`, `REQUEST_ID`, `STATE`, `TARGET_AMOUNT`, `TARGET_TYPE`, `UUID_VALIDATION` | `PRIMARY`, `idx_uc116_documentary_state`, `uq_uc116_documentary_enrollment` | `chk_uc116_documentary_decision`, `chk_uc116_documentary_state`, `chk_uc116_documentary_target` | — |
| `discount_documentary_acceptance` | `ACCEPTED_AT`, `CAPABILITY_KIND`, `IDPAG`, `ID_INSC`, `ORIGINAL_AMOUNT`, `ORIGINAL_TYPE`, `RECEIPT_REQUEST_HASH`, `REQUEST_ID`, `REVIEW_REQUEST_ID`, `TARGET_AMOUNT`, `TARGET_TYPE`, `UUID_VALIDATION` | `PRIMARY`, `idx_uc116_accept_idpag`, `uq_uc116_accept_request` | `chk_uc116_accept_original`, `chk_uc116_accept_target`, `chk_uc116_capability_kind` | — |
| `course_enrollment_stacked_coupon_snapshot` | `BASE_AMOUNT`, `COMPOSITE_FINGERPRINT`, `COUPON_ACUM`, `COUPON_BASIS_AMOUNT`, `COUPON_CODE`, `COUPON_DISCOUNT_AMOUNT`, `COUPON_ID`, `COUPON_MODE`, `COUPON_PERCENT`, `COUPON_ROW_FINGERPRINT`, `CREATED_AT`, `FINAL_NET_AMOUNT`, `IDPAG`, `ID_INSC`, `QUOTE_FINGERPRINT`, `TEMPORAL_DISCOUNT_AMOUNT`, `TEMPORAL_NET_AMOUNT`, `TEMPORAL_RULE_FINGERPRINT`, `TOTAL_DISCOUNT_AMOUNT` | `PRIMARY`, `idx_course_stack_idpag` | `chk_course_stack_acum`, `chk_course_stack_first`, `chk_course_stack_mode`, `chk_course_stack_positive`, `chk_course_stack_second`, `chk_course_stack_total` | — |
| `usoc_affiliate_enrollment_price_snapshot` | `BASE_AMOUNT`, `COURSE_CODE`, `COURSE_HOURS`, `COURSE_MONTH`, `COURSE_YEAR`, `CREATED_AT`, `DISCOUNT_AMOUNT`, `DISCOUNT_REF_ID`, `IDPAG`, `ID_INSC`, `ID_PREU`, `NET_AMOUNT` | `PRIMARY`, `uq_uc019_affiliate_idpag` | `chk_uc019_affiliate_course`, `chk_uc019_affiliate_identity`, `chk_uc019_affiliate_money` | — |
| `uc020b_pending_enrollment_request` | `ACADEMIC_KEY`, `CREATED_AT`, `DISCOUNT_TYPE`, `GROSS_AMOUNT`, `ID_INSC`, `NET_AMOUNT`, `QUOTE_FINGERPRINT`, `REQUEST_HASH` | `PRIMARY`, `uq_uc020b_pending_academic`, `uq_uc020b_pending_insc` | `chk_uc020b_pending_amount`, `chk_uc020b_pending_type` | — |
| `uc002_payment_note_command` | `ACTION`, `ACTOR_SHA256`, `AFTER_SHA256`, `BEFORE_SHA256`, `COMMAND_UUID`, `CREATED_AT`, `ID_INSC`, `INTENT_SHA256` | `PRIMARY`, `idx_uc002_note_inscription` | `chk_uc002_note_action`, `chk_uc002_note_id` | — |
| `uc002_payment_note_outbox` | `COMMAND_UUID`, `CREATED_AT`, `ID_INSC`, `NOTES_SHA256`, `STATUS` | `PRIMARY`, `idx_uc002_note_hold` | `chk_uc002_note_hold` | `fk_uc002_note_outbox_command` |
| `uc091_group_quote_snapshot` | `ACCEPTANCE_TOKEN_SHA256`, `ACCEPTANCE_VERIFIED_AT`, `CREATED_AT`, `IDPAG`, `REQUEST_KEY`, `REVISION`, `SNAPSHOT_JSON`, `SNAPSHOT_SHA256` | `PRIMARY`, `uq_uc091_quote_request_key` | `chk_uc091_quote_json`, `chk_uc091_quote_revision` | — |

## Canvis de taules existents

| Taula | Addició | Propietats |
| --- | --- | --- |
| `inscripcions` | `USOC_PAYMENT_MODEL` | `varchar(32)`, nullable=YES, default=NULL |
| `descomptes` | `USOC_PAYMENT_MODEL` | `varchar(32)`, nullable=YES, default=NULL |
| `descomptes` | `USOC_COURSE_YEAR` | `smallint unsigned`, nullable=YES, default=NULL |
| `descomptes` | `USOC_CONTRACT_REF` | `varchar(180)`, nullable=YES, default=NULL |
| `descomptes` | `USOC_APPROVAL_REF` | `varchar(180)`, nullable=YES, default=NULL |
| `descomptes` | `USOC_APPROVED_BY` | `varchar(120)`, nullable=YES, default=NULL |
| `descomptes` | índex `idx_usoc_financing_tariff` | `(ID_PREU, TIPUS, USOC_PAYMENT_MODEL, USOC_COURSE_YEAR)`, no únic |
| `inscripcions` | `TIPUS_DOCUMENT` | `varchar(24)`, nullable=YES, default=NULL |
| `inscripcions` | `PAIS_EMISSOR_DOCUMENT` | `char(2)`, nullable=YES, default=NULL |
| `inscripcions` | ampliació guardada de `DNI` | `VARCHAR(max(30, longitud_actual)) NOT NULL`; conserva charset/collation/default/comentari |
| `web_sif_integration_outbox` | `SOURCE_SNAPSHOT_JSON` | `longtext`, nullable=YES, default=NULL |
| `web_sif_integration_outbox` | CHECK `chk_web_sif_source_snapshot_json` | `((`SOURCE_SNAPSHOT_JSON` is null) or json_valid(`SOURCE_SNAPSHOT_JSON`))` |
| `descomptes_grup` | índex `ix_uc091_group_tier_lookup` | `(ID_PREU, NUM_ALUMN_MIN, NUM_ALUMN_MAX, DATAI, DATAF)`, no únic |
| `idpag_sequence` | CHECK `chk_idpag_sequence_singleton` | `ID = 1`; fase guardada separada; no actualitza el comptador |

## Triggers nous

| Taula | Trigger | Moment / esdeveniment |
| --- | --- | --- |
| `fact_relation_maintenance_event` | `uc044_history_no_update` | BEFORE UPDATE |
| `fact_relation_maintenance_event` | `uc044_history_no_delete` | BEFORE DELETE |
| `course_enrollment_stacked_coupon_snapshot` | `trg_uc020c_stack_no_update` | BEFORE UPDATE |
| `course_enrollment_stacked_coupon_snapshot` | `trg_uc020c_stack_no_delete` | BEFORE DELETE |
| `usoc_affiliate_enrollment_price_snapshot` | `trg_uc019_affiliate_price_no_update` | BEFORE UPDATE |
| `usoc_affiliate_enrollment_price_snapshot` | `trg_uc019_affiliate_price_no_delete` | BEFORE DELETE |
| `course_enrollment_temporal_snapshot` | `trg_uc020c_temporal_no_update` | BEFORE UPDATE |
| `course_enrollment_temporal_snapshot` | `trg_uc020c_temporal_no_delete` | BEFORE DELETE |

## Dependències estructurals explícites

- `subscriptors`: el writer de `web/ajax/mailingNou.php` no té model canònic. En revisió; cap taula inventada.
- `factures`: dos callbacks legacy encara la consumeixen. És dependència de cutover SIF/UC011; no es crea a WEB.
- `uc106_campus_enrollment_binding`: migració expressament obsoleta, preservada com a comentaris i exclosa.
- Les 21 taules noves són infraestructura de runtime. Aquest paquet no reconstrueix snapshots històrics.
- No es crea cap FK interbase, UNIQUE global IDPAG, estat fiscal, consentiment ni hash nou.
