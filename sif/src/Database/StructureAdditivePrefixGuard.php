<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

/** Closed, SELECT-only qualification of immutable additive prefix files. */
final class StructureAdditivePrefixGuard
{
    public function __construct(private ?StructureDevTransitionAuthority $devTransitionAuthority = null) {}

    private const SOURCES = [
        '2026_10_04_000033_serialize_usoc_validation_by_inscription.sql' => 'f0fe7e85a596e111d64f1a68ab835b0390027c2f9fd95e9e5eee7d8c938358aa',
        '2026_10_08_000001_add_aeat_attempt_release_id.sql' => 'd90ede3d48f167cf498c61ae54e479f9c3bc77980a90fb173619b42719038bd9',
        '2026_10_08_000001_add_debt_claim_case.sql' => '07768d268f5ce2477b9ed9d3cd61b4f5192ab32ee53677fb32dee153c389878b',
        '2026_10_08_000001_guard_active_usoc_course_change.sql' => '90a34d9fe5deef281ec0b2476b53e171eb07bc00035493520a46e9e407e8ae86',
        '2026_10_08_000002_add_notification_cancellation.sql' => 'dbd6ddbd1dd010b155e59783a2eef1197ce8912366814d16c16cf5738eb7225b',
        '2026_10_08_000008_add_seed_migration_ledger.sql' => 'ca8ff02e16e3660e368be8ef61c14b456aed4db5a93db18e7ba91c107165f5c6',
        '2026_10_09_000038_add_novice_secretary_decision_journal.sql' => '46b03ea3a1b52dfce93a0f36d3aff058bf1e7a604d550093dfbba8badd802ae1',
        '2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql' => '80fca2a81f50fa8b1c51eac856a00da324509046201e13396f45d565efcda648',
        '2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql' => '8a67c5d96128caeeb064ae46ccc9d4dfac3bcf32b947246ac75422f6d55bb601',
        '2026_10_11_000001_index_uc074_approval_lookup.sql' => '0b113aa68d5f83bc794ee74c37d13220f296072fc966fb4ebd0404aa1e344512',
        '2026_10_11_000002_add_commercial_course_invoice_coverage.sql' => '1a5428a82b20478d2c0199f0e1e23e632bc38974a76aa34a787cf7f78907cc53',
        '2026_10_11_000002_add_redsys_course_balance_lock.sql' => '355674897ce1da4b90b3db66e349e9ee5f460d8e1684dbc82495b8e74de369f4',
        '2026_10_11_000002_course_redsys_fiscal_links.sql' => '4f05770fabc0ccefec39976fdcc334a473628e6ff665f5f87b00758986930972',
        '2026_10_11_000003_course_receipt_invoice_allocations.sql' => 'b025fa97f2df2774470995eea29ad1e336cb1e8cf830dee0d72455252d3f4707',
        '2026_10_12_000005_shared_receipt_fund_ownership.sql' => 'cad8d21f97592c5e80516f9b8665bd5236ae2775014167ec38f304275976bf6f',
        '2026_10_12_000006_create_enrollment_payment_flow_lock.sql' => '14985006264c49ad15de9271d01d0a3a7c89b7e090c56d36e9fac6c0cab1fb4c',
        '2026_10_12_000007_shared_verified_receipt_owner.sql' => 'ec8c0d48cefddadb2d3d3764a24fe275209ad507fcb056de294c43fec7e365f2',
        '2026_10_12_000008_manual_shared_receipt_payer_source.sql' => '9f671ff6cffe9373bcba0569c79615bddd01dcce0d13fb29de53a43756d8ac0f',
        '2026_10_12_000010_add_redsys_intent_revocation.sql' => '01a623ac5c61f583c1ef7518708401124d876edfabd30a4155a56a795bfef24e',
        '2026_10_12_000011_add_payment_link_source_block.sql' => 'e148d0d34f34d30009730541b64c0864c72e730f58406e3569fbf0ccdae6689e',
        '2026_10_12_000012_add_withdrawn_course_debt_authorization.sql' => '1074b0d1384f557ac36f01fc990f3026c82bcb4c2fc707370ebfc56e186ae3b2',
    ];
    /** Eleven audited CREATE-only sources27–37; native MySQL8.0.40 contract.
     * No historical invoice, bank receipt, ownership or authorization backfill.
     * The literals deliberately retain INT/BIGINT and ASCII/ascii_bin differences.
     */
    private const COMMERCIAL_CREATES = [
        '2026_10_11_000002_add_commercial_course_invoice_coverage.sql' => [
            'table'=>'commercial_course_invoice_coverage',
            'columns'=>[
                'UUID_FACTURA'=>['char(36)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'UUID_OPERATION'=>['char(36)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'SOURCE_TYPE'=>['varchar(40)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'SOURCE_ID'=>['varchar(80)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'COVERED_AMOUNT'=>['decimal(12,2)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'ISSUANCE_KEY'=>['varchar(100)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'BILLING_NIF_CIF'=>['varchar(20)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'CREATED_AT'=>['datetime','NO','CURRENT_TIMESTAMP','DEFAULT_GENERATED','','utf8mb4_unicode_ci','utf8mb4'],
            ],
            'indexes'=>['idx_course_invoice_coverage_operation'=>[false,['UUID_OPERATION']],'idx_course_invoice_coverage_source'=>[false,['SOURCE_TYPE','SOURCE_ID']],'PRIMARY'=>[true,['UUID_FACTURA']],'uq_course_invoice_coverage_issue'=>[true,['ISSUANCE_KEY']]],
            'foreign'=>[
                ['CONSTRAINT_NAME'=>'fk_course_invoice_coverage_invoice','COLUMN_NAME'=>'UUID_FACTURA','ORDINAL_POSITION'=>1,'POSITION_IN_UNIQUE_CONSTRAINT'=>1,'REFERENCED_TABLE_NAME'=>'factura','REFERENCED_COLUMN_NAME'=>'UUID_FACTURA','SAME_SCHEMA'=>1,'UPDATE_RULE'=>'NO ACTION','DELETE_RULE'=>'NO ACTION','MATCH_OPTION'=>'NONE'],
                ['CONSTRAINT_NAME'=>'fk_course_invoice_coverage_operation','COLUMN_NAME'=>'UUID_OPERATION','ORDINAL_POSITION'=>1,'POSITION_IN_UNIQUE_CONSTRAINT'=>1,'REFERENCED_TABLE_NAME'=>'commercial_operation','REFERENCED_COLUMN_NAME'=>'UUID_OPERATION','SAME_SCHEMA'=>1,'UPDATE_RULE'=>'NO ACTION','DELETE_RULE'=>'NO ACTION','MATCH_OPTION'=>'NONE'],
            ],
            'checks'=>[
            ],
        ],
        '2026_10_11_000002_add_redsys_course_balance_lock.sql' => [
            'table'=>'redsys_course_balance_lock',
            'columns'=>[
                'ID_INSC'=>['bigint','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'IDPAG'=>['int','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'CONTRACT_TOTAL'=>['decimal(12,2)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'CREATED_AT'=>['datetime','NO','CURRENT_TIMESTAMP','DEFAULT_GENERATED','','utf8mb4_unicode_ci','utf8mb4'],
            ],
            'indexes'=>['idx_redsys_course_balance_idpag'=>[false,['IDPAG']],'PRIMARY'=>[true,['ID_INSC']]],
            'foreign'=>[
            ],
            'checks'=>[
            ],
        ],
        '2026_10_11_000002_course_redsys_fiscal_links.sql' => [
            'table'=>'course_payment_fiscal_link',
            'columns'=>[
                'DS_ORDER'=>['varchar(40)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'ID_INSC'=>['bigint','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'IDPAG'=>['bigint','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'UUID_FACTURA'=>['char(36)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'UUID_PAYMENT'=>['char(36)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'IMPORT'=>['decimal(12,2)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'TOTAL_CONTRACTE'=>['decimal(12,2)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'FISCAL_TYPE'=>['varchar(32)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'CREATED_AT'=>['datetime(6)','NO','CURRENT_TIMESTAMP(6)','DEFAULT_GENERATED','','utf8mb4_unicode_ci','utf8mb4'],
            ],
            'indexes'=>['idx_course_payment_fiscal_enrolment'=>[false,['ID_INSC','CREATED_AT']],'idx_course_payment_fiscal_idpag'=>[false,['IDPAG','CREATED_AT']],'idx_course_payment_fiscal_invoice'=>[false,['UUID_FACTURA']],'PRIMARY'=>[true,['DS_ORDER']],'uq_course_payment_fiscal_payment'=>[true,['UUID_PAYMENT']]],
            'foreign'=>[
                ['CONSTRAINT_NAME'=>'fk_course_payment_fiscal_invoice','COLUMN_NAME'=>'UUID_FACTURA','ORDINAL_POSITION'=>1,'POSITION_IN_UNIQUE_CONSTRAINT'=>1,'REFERENCED_TABLE_NAME'=>'factura','REFERENCED_COLUMN_NAME'=>'UUID_FACTURA','SAME_SCHEMA'=>1,'UPDATE_RULE'=>'NO ACTION','DELETE_RULE'=>'NO ACTION','MATCH_OPTION'=>'NONE'],
                ['CONSTRAINT_NAME'=>'fk_course_payment_fiscal_payment','COLUMN_NAME'=>'UUID_PAYMENT','ORDINAL_POSITION'=>1,'POSITION_IN_UNIQUE_CONSTRAINT'=>1,'REFERENCED_TABLE_NAME'=>'payment_transaction','REFERENCED_COLUMN_NAME'=>'UUID_PAYMENT','SAME_SCHEMA'=>1,'UPDATE_RULE'=>'NO ACTION','DELETE_RULE'=>'NO ACTION','MATCH_OPTION'=>'NONE'],
            ],
            'checks'=>[
                'chk_course_payment_fiscal_positive'=>'((`IMPORT` > 0) and (`TOTAL_CONTRACTE` >= `IMPORT`))',
                'chk_course_payment_fiscal_type'=>'(`FISCAL_TYPE` in (_utf8mb4\'ADVANCE\',_utf8mb4\'INSTALLMENT_INVOICE\',_utf8mb4\'FULL_PAYMENT_INVOICE\',_utf8mb4\'INVOICE_COLLECTION\'))',
            ],
        ],
        '2026_10_11_000003_course_receipt_invoice_allocations.sql' => [
            'table'=>'course_payment_fiscal_allocation',
            'columns'=>[
                'DS_ORDER'=>['varchar(40)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'UUID_FACTURA'=>['char(36)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'IMPORT_ASSIGNAT'=>['decimal(12,2)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'FISCAL_TYPE'=>['varchar(32)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
            ],
            'indexes'=>['fk_course_receipt_allocation_invoice'=>[false,['UUID_FACTURA']],'PRIMARY'=>[true,['DS_ORDER','UUID_FACTURA']]],
            'foreign'=>[
                ['CONSTRAINT_NAME'=>'fk_course_receipt_allocation_header','COLUMN_NAME'=>'DS_ORDER','ORDINAL_POSITION'=>1,'POSITION_IN_UNIQUE_CONSTRAINT'=>1,'REFERENCED_TABLE_NAME'=>'course_payment_fiscal_link','REFERENCED_COLUMN_NAME'=>'DS_ORDER','SAME_SCHEMA'=>1,'UPDATE_RULE'=>'NO ACTION','DELETE_RULE'=>'NO ACTION','MATCH_OPTION'=>'NONE'],
                ['CONSTRAINT_NAME'=>'fk_course_receipt_allocation_invoice','COLUMN_NAME'=>'UUID_FACTURA','ORDINAL_POSITION'=>1,'POSITION_IN_UNIQUE_CONSTRAINT'=>1,'REFERENCED_TABLE_NAME'=>'factura','REFERENCED_COLUMN_NAME'=>'UUID_FACTURA','SAME_SCHEMA'=>1,'UPDATE_RULE'=>'NO ACTION','DELETE_RULE'=>'NO ACTION','MATCH_OPTION'=>'NONE'],
            ],
            'checks'=>[
                'chk_course_receipt_allocation_positive'=>'(`IMPORT_ASSIGNAT` > 0)',
                'chk_course_receipt_allocation_type'=>'(`FISCAL_TYPE` in (_utf8mb4\'ADVANCE\',_utf8mb4\'INSTALLMENT_INVOICE\',_utf8mb4\'FULL_PAYMENT_INVOICE\',_utf8mb4\'INVOICE_COLLECTION\'))',
            ],
        ],
        '2026_10_12_000005_shared_receipt_fund_ownership.sql' => [
            'table'=>'shared_receipt_fund_ownership',
            'columns'=>[
                'UUID_MOVEMENT'=>['char(36)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'UUID_PAYMENT'=>['char(36)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'SOURCE_TYPE'=>['varchar(8)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'PAYER_TYPE'=>['varchar(10)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'PAYER_REF'=>['varchar(120)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'FUND_OWNER_TYPE'=>['varchar(10)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'FUND_OWNER_REF'=>['varchar(120)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'OWNERSHIP_BASIS'=>['varchar(20)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'EVIDENCE_REF'=>['varchar(120)','YES',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'CREATED_AT'=>['datetime(6)','NO','CURRENT_TIMESTAMP(6)','DEFAULT_GENERATED','','utf8mb4_unicode_ci','utf8mb4'],
            ],
            'indexes'=>['idx_shared_receipt_owner_payment'=>[false,['UUID_PAYMENT','CREATED_AT']],'PRIMARY'=>[true,['UUID_MOVEMENT']]],
            'foreign'=>[
                ['CONSTRAINT_NAME'=>'fk_shared_receipt_owner_movement','COLUMN_NAME'=>'UUID_MOVEMENT','ORDINAL_POSITION'=>1,'POSITION_IN_UNIQUE_CONSTRAINT'=>1,'REFERENCED_TABLE_NAME'=>'enrollment_fund_movement','REFERENCED_COLUMN_NAME'=>'UUID_MOVEMENT','SAME_SCHEMA'=>1,'UPDATE_RULE'=>'NO ACTION','DELETE_RULE'=>'NO ACTION','MATCH_OPTION'=>'NONE'],
                ['CONSTRAINT_NAME'=>'fk_shared_receipt_owner_payment','COLUMN_NAME'=>'UUID_PAYMENT','ORDINAL_POSITION'=>1,'POSITION_IN_UNIQUE_CONSTRAINT'=>1,'REFERENCED_TABLE_NAME'=>'payment_transaction','REFERENCED_COLUMN_NAME'=>'UUID_PAYMENT','SAME_SCHEMA'=>1,'UPDATE_RULE'=>'NO ACTION','DELETE_RULE'=>'NO ACTION','MATCH_OPTION'=>'NONE'],
            ],
            'checks'=>[
                'chk_shared_receipt_owner_evidence'=>'(((`OWNERSHIP_BASIS` = _utf8mb4\'DIRECT\') and (`PAYER_TYPE` = `FUND_OWNER_TYPE`) and (`PAYER_REF` = `FUND_OWNER_REF`)) or ((`OWNERSHIP_BASIS` in (_utf8mb4\'THIRD_PARTY\',_utf8mb4\'ASSIGNMENT\')) and (`EVIDENCE_REF` is not null) and (char_length(`EVIDENCE_REF`) > 0)))',
                'chk_shared_receipt_owner_parties'=>'((`PAYER_TYPE` in (_utf8mb4\'PERSON\',_utf8mb4\'ENTITY\')) and (`FUND_OWNER_TYPE` in (_utf8mb4\'PERSON\',_utf8mb4\'ENTITY\')) and (char_length(`PAYER_REF`) > 0) and (char_length(`FUND_OWNER_REF`) > 0))',
                'chk_shared_receipt_owner_source'=>'(`SOURCE_TYPE` in (_utf8mb4\'PACK\',_utf8mb4\'GRUP\'))',
            ],
        ],
        '2026_10_12_000006_create_enrollment_payment_flow_lock.sql' => [
            'table'=>'enrollment_payment_flow_lock',
            'columns'=>[
                'SOURCE_TYPE'=>['varchar(30)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'SOURCE_ID'=>['bigint','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'CREATED_AT'=>['datetime','NO','CURRENT_TIMESTAMP','DEFAULT_GENERATED','','utf8mb4_unicode_ci','utf8mb4'],
                'UPDATED_AT'=>['datetime','NO','CURRENT_TIMESTAMP','DEFAULT_GENERATED on update CURRENT_TIMESTAMP','','utf8mb4_unicode_ci','utf8mb4'],
            ],
            'indexes'=>['PRIMARY'=>[true,['SOURCE_TYPE','SOURCE_ID']]],
            'foreign'=>[
            ],
            'checks'=>[
            ],
        ],
        '2026_10_12_000007_shared_verified_receipt_owner.sql' => [
            'table'=>'shared_receipt_verified_owner',
            'columns'=>[
                'DS_ORDER'=>['varchar(40)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'UUID_OPERATION'=>['char(36)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'IDPAG'=>['int','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'ID_INSC'=>['int','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'PAYER_TYPE'=>['varchar(10)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'PAYER_REF'=>['varchar(120)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'OWNER_TYPE'=>['varchar(10)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'OWNER_REF'=>['varchar(120)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'OWNERSHIP_BASIS'=>['varchar(20)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'EVIDENCE_SOURCE'=>['varchar(30)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'EVIDENCE_REF'=>['varchar(120)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'VERIFIED_BY'=>['varchar(120)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'VERIFIED_AT'=>['datetime(6)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
            ],
            'indexes'=>['idx_verified_shared_owner_operation'=>[false,['UUID_OPERATION','IDPAG']],'PRIMARY'=>[true,['DS_ORDER','ID_INSC']]],
            'foreign'=>[
                ['CONSTRAINT_NAME'=>'fk_verified_shared_owner_intent','COLUMN_NAME'=>'DS_ORDER','ORDINAL_POSITION'=>1,'POSITION_IN_UNIQUE_CONSTRAINT'=>1,'REFERENCED_TABLE_NAME'=>'redsys_payment_intent','REFERENCED_COLUMN_NAME'=>'DS_ORDER','SAME_SCHEMA'=>1,'UPDATE_RULE'=>'NO ACTION','DELETE_RULE'=>'NO ACTION','MATCH_OPTION'=>'NONE'],
                ['CONSTRAINT_NAME'=>'fk_verified_shared_owner_operation','COLUMN_NAME'=>'UUID_OPERATION','ORDINAL_POSITION'=>1,'POSITION_IN_UNIQUE_CONSTRAINT'=>1,'REFERENCED_TABLE_NAME'=>'commercial_operation','REFERENCED_COLUMN_NAME'=>'UUID_OPERATION','SAME_SCHEMA'=>1,'UPDATE_RULE'=>'NO ACTION','DELETE_RULE'=>'NO ACTION','MATCH_OPTION'=>'NONE'],
            ],
            'checks'=>[
                'chk_verified_owner_basis'=>'(((`OWNERSHIP_BASIS` = _utf8mb4\'DIRECT\') and (`PAYER_TYPE` = `OWNER_TYPE`) and (`PAYER_REF` = `OWNER_REF`)) or ((`OWNERSHIP_BASIS` in (_utf8mb4\'THIRD_PARTY\',_utf8mb4\'ASSIGNMENT\')) and (char_length(`EVIDENCE_REF`) > 0)))',
                'chk_verified_owner_identity'=>'((`IDPAG` > 0) and (`ID_INSC` > 0) and (`PAYER_TYPE` in (_utf8mb4\'PERSON\',_utf8mb4\'ENTITY\')) and (`OWNER_TYPE` in (_utf8mb4\'PERSON\',_utf8mb4\'ENTITY\')) and (char_length(`PAYER_REF`) > 0) and (char_length(`OWNER_REF`) > 0))',
                'chk_verified_owner_origin'=>'((`EVIDENCE_SOURCE` in (_utf8mb4\'PROVIDER_VERIFIED\',_utf8mb4\'ACCOUNTING_APPROVED\')) and (char_length(`EVIDENCE_REF`) > 0) and (char_length(`VERIFIED_BY`) > 0))',
            ],
        ],
        '2026_10_12_000008_manual_shared_receipt_payer_source.sql' => [
            'table'=>'manual_shared_receipt_payer_source',
            'columns'=>[
                'RECEIPT_TYPE'=>['varchar(16)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'RECEIPT_ID'=>['varchar(120)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'SOURCE_TYPE'=>['varchar(8)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'UUID_OPERATION'=>['char(36)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'IDPAG'=>['int','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'PAYER_TYPE'=>['varchar(10)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'PAYER_REF'=>['varchar(120)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'RECORDED_BY'=>['varchar(120)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'RECORDED_AT'=>['datetime(6)','NO','CURRENT_TIMESTAMP(6)','DEFAULT_GENERATED','','utf8mb4_unicode_ci','utf8mb4'],
            ],
            'indexes'=>['idx_manual_shared_payer_operation'=>[false,['UUID_OPERATION','IDPAG']],'PRIMARY'=>[true,['RECEIPT_TYPE','RECEIPT_ID']]],
            'foreign'=>[
            ],
            'checks'=>[
                'chk_manual_shared_payer_identity'=>'((`PAYER_TYPE` in (_utf8mb4\'PERSON\',_utf8mb4\'ENTITY\')) and (char_length(trim(`PAYER_REF`)) > 0) and (char_length(trim(`RECORDED_BY`)) > 0))',
                'chk_manual_shared_payer_receipt'=>'((`RECEIPT_TYPE` in (_utf8mb4\'BANK_REFERENCE\',_utf8mb4\'PROVIDER_REF\')) and (char_length(`RECEIPT_ID`) > 0) and (`SOURCE_TYPE` in (_utf8mb4\'PACK\',_utf8mb4\'GRUP\')) and (`IDPAG` > 0))',
            ],
        ],
        '2026_10_12_000010_add_redsys_intent_revocation.sql' => [
            'table'=>'redsys_payment_intent_revocation',
            'columns'=>[
                'UUID_INTENT'=>['char(36)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'DS_ORDER'=>['varchar(40)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'IDPAG'=>['int','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'SOURCE_TYPE'=>['varchar(30)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'SOURCE_ID'=>['varchar(64)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'REASON_CODE'=>['varchar(40)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'ACTOR_ID'=>['varchar(120)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'REVOKED_AT'=>['datetime(6)','NO','CURRENT_TIMESTAMP(6)','DEFAULT_GENERATED','','utf8mb4_unicode_ci','utf8mb4'],
            ],
            'indexes'=>['idx_redsys_intent_revocation_source'=>[false,['SOURCE_TYPE','SOURCE_ID','REVOKED_AT']],'PRIMARY'=>[true,['UUID_INTENT']],'uq_redsys_intent_revocation_order'=>[true,['DS_ORDER']]],
            'foreign'=>[
                ['CONSTRAINT_NAME'=>'fk_redsys_intent_revocation','COLUMN_NAME'=>'UUID_INTENT','ORDINAL_POSITION'=>1,'POSITION_IN_UNIQUE_CONSTRAINT'=>1,'REFERENCED_TABLE_NAME'=>'redsys_payment_intent','REFERENCED_COLUMN_NAME'=>'UUID_INTENT','SAME_SCHEMA'=>1,'UPDATE_RULE'=>'NO ACTION','DELETE_RULE'=>'NO ACTION','MATCH_OPTION'=>'NONE'],
            ],
            'checks'=>[
                'chk_redsys_intent_revocation_reason'=>'(`REASON_CODE` in (_utf8mb4\'WITHDRAWAL\',_utf8mb4\'COURSE_CHANGE\',_utf8mb4\'PAYER_TRANSFER\',_utf8mb4\'ADMIN_INVALIDATION\'))',
            ],
        ],
        '2026_10_12_000011_add_payment_link_source_block.sql' => [
            'table'=>'payment_link_source_block',
            'columns'=>[
                'ID'=>['bigint unsigned','NO',null,'auto_increment','','utf8mb4_unicode_ci','utf8mb4'],
                'SOURCE_TYPE'=>['varchar(30)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'SOURCE_ID'=>['varchar(64)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'IDPAG'=>['int','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'REASON_CODE'=>['varchar(40)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'ACTOR_ID'=>['varchar(120)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'BLOCKED_AT'=>['datetime(6)','NO','CURRENT_TIMESTAMP(6)','DEFAULT_GENERATED','','utf8mb4_unicode_ci','utf8mb4'],
            ],
            'indexes'=>['idx_link_block_payment_group'=>[false,['IDPAG','BLOCKED_AT']],'PRIMARY'=>[true,['ID']],'uq_link_block_scope'=>[true,['SOURCE_TYPE','SOURCE_ID','IDPAG']]],
            'foreign'=>[
            ],
            'checks'=>[
                'chk_link_block_reason'=>'(`REASON_CODE` in (_utf8mb4\'WITHDRAWAL\',_utf8mb4\'COURSE_CHANGE\',_utf8mb4\'PAYER_TRANSFER\',_utf8mb4\'ADMIN_INVALIDATION\'))',
                'chk_link_block_source'=>'(`SOURCE_TYPE` in (_utf8mb4\'CURS\',_utf8mb4\'USOC_ALUMNE\'))',
            ],
        ],
        '2026_10_12_000012_add_withdrawn_course_debt_authorization.sql' => [
            'table'=>'withdrawn_course_debt_authorization',
            'columns'=>[
                'UUID_AUTH'=>['char(36)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'ID_INSC'=>['bigint','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'IDPAG'=>['int','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'UUID_FACTURA'=>['char(36)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'AMOUNT'=>['decimal(12,2)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'SNAPSHOT_SHA256'=>['char(64)','NO',null,'','','ascii_bin','ascii'],
                'STATE'=>['varchar(40)','NO','PREPARED_NOT_PAYABLE','','','utf8mb4_unicode_ci','utf8mb4'],
                'ACTOR_ID'=>['varchar(120)','NO',null,'','','utf8mb4_unicode_ci','utf8mb4'],
                'CREATED_AT'=>['datetime(6)','NO','CURRENT_TIMESTAMP(6)','DEFAULT_GENERATED','','utf8mb4_unicode_ci','utf8mb4'],
                'UPDATED_AT'=>['datetime(6)','NO','CURRENT_TIMESTAMP(6)','DEFAULT_GENERATED on update CURRENT_TIMESTAMP(6)','','utf8mb4_unicode_ci','utf8mb4'],
                'ACTIVE_ID_INSC'=>['bigint','YES',null,'STORED GENERATED','(case when (`STATE` = _utf8mb4\'PREPARED_NOT_PAYABLE\') then `ID_INSC` else NULL end)','utf8mb4_unicode_ci','utf8mb4'],
            ],
            'indexes'=>['idx_withdrawn_auth_invoice'=>[false,['UUID_FACTURA','STATE']],'idx_withdrawn_auth_legacy'=>[false,['ID_INSC','IDPAG']],'PRIMARY'=>[true,['UUID_AUTH']],'uq_withdrawn_active_origin'=>[true,['ACTIVE_ID_INSC']]],
            'foreign'=>[
                ['CONSTRAINT_NAME'=>'fk_withdrawn_auth_invoice','COLUMN_NAME'=>'UUID_FACTURA','ORDINAL_POSITION'=>1,'POSITION_IN_UNIQUE_CONSTRAINT'=>1,'REFERENCED_TABLE_NAME'=>'factura','REFERENCED_COLUMN_NAME'=>'UUID_FACTURA','SAME_SCHEMA'=>1,'UPDATE_RULE'=>'NO ACTION','DELETE_RULE'=>'NO ACTION','MATCH_OPTION'=>'NONE'],
            ],
            'checks'=>[
                'chk_withdrawn_auth_amount'=>'(`AMOUNT` > 0)',
                'chk_withdrawn_auth_state'=>'(`STATE` in (_utf8mb4\'PREPARED_NOT_PAYABLE\',_utf8mb4\'CANCELLED\',_utf8mb4\'REVIEW_REQUIRED\'))',
            ],
        ],
    ];

    private const JOURNAL_CREATE = '2026_10_09_000038_add_novice_secretary_decision_journal.sql';
    private const JOURNAL_HASH = '2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql';
    private const JOURNAL_INDEX = '2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql';

    public static function supports(string $migrationFile): bool
    { return isset(self::SOURCES[$migrationFile]) || StructureIntermediatePrefixGuard::supports($migrationFile); }

    public function executionSql(\PDO $db, string $file, array $selectedOriginalNames=[]): string
    {
        if (StructureIntermediatePrefixGuard::supports(basename($file))) {
            return (new StructureIntermediatePrefixGuard())->executionSql($db,$file,$selectedOriginalNames);
        }
        $actions = $this->actions($db, $file, $selectedOriginalNames);
        return $actions === [] ? 'DO 0' : implode("\n\n", $actions);
    }

    /** Fragmented additive recovery: no concatenated multi-statement PDO::exec. */
    public function executionStatements(\PDO $db,string $file,array $selectedOriginalNames=[]): array
    {
        return $this->actions($db,$file,$selectedOriginalNames);
    }

    public function assertAfter(\PDO $db, string $file, array $selectedOriginalNames=[]): void
    {
        if (StructureIntermediatePrefixGuard::supports(basename($file))) {
            (new StructureIntermediatePrefixGuard())->assertAfter($db,$file,$selectedOriginalNames);
            return;
        }
        $this->need($this->actions($db, $file, $selectedOriginalNames) === [],
            'complete physical contract is not present; no canonical ledger record permitted');
    }

    private function actions(\PDO $db, string $file, array $selected): array
    {
        $name = basename($file);
        $this->need(self::supports($name) && is_file($file) && !is_link($file), 'unsupported source');
        $source = file_get_contents($file);
        $this->need(is_string($source) && hash_equals(self::SOURCES[$name], hash('sha256', $source)),
            'immutable source changed');
        $lines = explode("\n", $source);
        $fragment = static fn (int $first, int $last): string =>
            trim(implode("\n", array_slice($lines, $first - 1, $last - $first + 1)));
        if ($selected!==[]) {
            Uc010GovernancePrefixRecoveryGuard::assertOriginalSelectedPrefix($selected);
            $this->need(in_array($name,$selected,true), 'source is outside selected original prefix');
        }
        if (isset(self::COMMERCIAL_CREATES[$name])) return $this->commercialCreate($db,$name,$source,$selected);
        if ($name === '2026_10_08_000001_add_debt_claim_case.sql') return $this->debt($db, $fragment);
        if ($name === '2026_10_08_000002_add_notification_cancellation.sql') return $this->notificationCancellation($db, $fragment);
        if ($name === '2026_10_08_000008_add_seed_migration_ledger.sql') return $this->seedLedgerStructure($db, $fragment);
        if (in_array($name,[self::JOURNAL_CREATE,self::JOURNAL_HASH,self::JOURNAL_INDEX],true)) {
            return $this->journal($db,$name,$fragment,$selected);
        }
        if ($name === '2026_10_11_000001_index_uc074_approval_lookup.sql') {
            return $this->approvalLookup($db,$fragment,$selected);
        }

        $validation = $name === '2026_10_04_000033_serialize_usoc_validation_by_inscription.sql';
        $aeat = $name === '2026_10_08_000001_add_aeat_attempt_release_id.sql';
        $table = $validation ? 'usoc_validation_decision' : ($aeat ? 'aeat_submission_attempt' : 'usoc_lifecycle_execution');
        // The two legacy USOC dumps spell out each existing text column's
        // unicode_ci collation but omit the table default. Their canonical ADD
        // inherits that default. Qualify only the two observed MySQL8 defaults;
        // never convert an existing column or rewrite the immutable ADD.
        $tableCollation = $this->table($db, $table, false,
            $aeat ? ['utf8mb4_unicode_ci'] : ['utf8mb4_unicode_ci','utf8mb4_0900_ai_ci']);
        $this->noTriggers($db, [$table]);
        $columns = $this->columns($db, $table);
        $base = $aeat ? ['ENVIRONMENT'=>['varchar(20)','NO'], 'ENDPOINT_CODE'=>['varchar(80)','NO']]
            : ['ID_INSC'=>['bigint','NO'], 'STATE'=>['varchar(30)','NO']];
        if (!$validation && !$aeat) $base += ['IDPAG'=>['bigint','NO'], 'OPERATION'=>['varchar(30)','NO']];
        foreach ($base as $column => [$type,$nullable]) {
            $this->need(isset($columns[$column]), 'base column absent: '.$table.'.'.$column);
            $this->column($columns[$column], $column, $type, $nullable);
        }
        if ($validation) {
            $column = 'ACTIVE_ID_INSC'; $type = 'bigint'; $index = 'uq_usoc_validation_active_inscription';
            $expression = "(case when (`STATE` = _utf8mb4'REQUESTED') then `ID_INSC` else NULL end)";
            $this->zero($db, "SELECT COUNT(*) FROM (SELECT ID_INSC FROM usoc_validation_decision
                WHERE STATE='REQUESTED' GROUP BY ID_INSC HAVING COUNT(*)>1) AS conflicting_keys",
                'duplicate requested inscription keys');
        } elseif ($aeat) {
            $column = 'RELEASE_ID'; $type = 'varchar(128)'; $index = 'idx_aeat_attempt_release'; $expression = '';
        } else {
            $column = 'ACTIVE_COURSE_CHANGE_KEY'; $type = 'varchar(100)'; $index = 'uq_usoc_lifecycle_active_course_change';
            $expression = "(case when ((`OPERATION` = _utf8mb4'COURSE_CHANGE') and (`STATE` in (_utf8mb4'REQUESTED',_utf8mb4'REVIEW_REQUIRED'))) then concat(`ID_INSC`,_utf8mb4':',`IDPAG`) else NULL end)";
            $this->zero($db, "SELECT COUNT(*) FROM (SELECT CONCAT(ID_INSC, ':', IDPAG) AS ACTIVE_KEY
                FROM usoc_lifecycle_execution WHERE OPERATION='COURSE_CHANGE'
                AND STATE IN ('REQUESTED','REVIEW_REQUIRED') GROUP BY ACTIVE_KEY HAVING COUNT(*)>1) AS conflicting_keys",
                'duplicate active course-change keys');
        }
        $present = isset($columns[$column]);
        if ($present) {
            $this->column($columns[$column], $column, $type, 'YES', null,
                $aeat ? '' : 'STORED GENERATED', $expression, $tableCollation);
            $expectedOrdinal = $aeat ? $columns['ENDPOINT_CODE']['ORDINAL_POSITION'] + 1 : count($columns);
            $this->need($columns[$column]['ORDINAL_POSITION'] === $expectedOrdinal, 'new column ordinal differs');
        }
        $indexes = $this->indexes($db, $table);
        $indexed = isset($indexes[$index]);
        if ($indexed) $this->index($indexes[$index], $index, $aeat ? ['ENVIRONMENT','RELEASE_ID'] : [$column], !$aeat);
        $this->need(!$indexed || $present, 'index exists without its required column');
        if ($validation && $present && $indexed) {
            $this->need((new UsocValidationSerializationSchemaInspector())->inspect($db)['ready'] === true,
                'existing serialization inspector rejects final contract');
        }
        $clauses = [];
        if (!$present) {
            $clauses[] = rtrim($fragment(2, $validation ? 5 : ($aeat ? 2 : 10)), ',');
        }
        if (!$indexed) $clauses[] = rtrim($fragment($validation ? 6 : ($aeat ? 3 : 11), $validation ? 6 : ($aeat ? 3 : 11)), ';');
        return $clauses === [] ? [] : ["ALTER TABLE $table\n    ".implode(",\n    ", $clauses).';'];
    }


    /** Qualify each closed CREATE atomically; no adoption by table name. */
    private function commercialCreate(\PDO $db, string $name, string $source, array $selected): array
    {
        $this->need($selected!==[] && in_array($name,$selected,true),
            'commercial CREATE requires selected original prefix');
        $spec=self::COMMERCIAL_CREATES[$name];$table=$spec['table'];
        $present=$this->table($db,$table,true);
        if ($present && $name==='2026_10_12_000012_add_withdrawn_course_debt_authorization.sql'
            && in_array('2026_10_12_000013_withdrawn_debt_restricted_pay_link.sql',$selected,true)) {
            (new StructureCheckTransitionGuard($this->devTransitionAuthority))->assertWithdrawnReplay($db,$selected);
            return [];
        }
        $this->noTriggers($db,[$table]);
        foreach ($spec['foreign'] as $foreign) {
            $parent=$foreign['REFERENCED_TABLE_NAME'];
            // The original enrollment_fund_movement DDL omits a table
            // collation but explicitly keeps UUID_MOVEMENT unicode_ci.
            // Permit only these two observed defaults for this named parent;
            // the referenced column/complete unique key stay exact below.
            $parentCollations=$parent==='enrollment_fund_movement'
                ?['utf8mb4_unicode_ci','utf8mb4_0900_ai_ci']:['utf8mb4_unicode_ci'];
            if ($parent==='course_payment_fiscal_link') {
                $predecessor='2026_10_11_000002_course_redsys_fiscal_links.sql';
                $this->closedSource($predecessor);
                $actions=$this->commercialCreate($db,$predecessor,
                    file_get_contents(dirname(__DIR__,2).'/database/migrations/'.$predecessor),$selected);
                $this->need(!$present || $actions===[],
                    'existing commercial allocation has no qualified physical header');
            }
            if (!$this->table($db,$parent,true,$parentCollations)) {
                // Source30 depends on source29. Forecast only the exact earlier
                // selected CREATE; execution/postflight require the real parent.
                $predecessor='2026_10_11_000002_course_redsys_fiscal_links.sql';
                $this->need(!$present && $table==='course_payment_fiscal_allocation'
                    && $parent==='course_payment_fiscal_link' && in_array($predecessor,$selected,true),
                    'commercial FK predecessor absent: '.$parent);
                $this->closedSource($predecessor);
                $this->commercialCreate($db,$predecessor,
                    file_get_contents(dirname(__DIR__,2).'/database/migrations/'.$predecessor),$selected);
                continue;
            }
            $this->noTriggers($db,[$parent]);
            $columns=$this->columns($db,$parent);$field=$foreign['REFERENCED_COLUMN_NAME'];
            $this->need(isset($columns[$field]),'commercial FK parent column absent: '.$parent.'.'.$field);
            $type=$field==='DS_ORDER'?'varchar(40)':'char(36)';
            $this->column($columns[$field],$field,$type,'NO');
            $unique=false;
            foreach ($this->indexes($db,$parent) as $key=>$parts) {
                if (count($parts)===1 && $parts[0]['COLUMN_NAME']===$field && $parts[0]['NON_UNIQUE']===0) {
                    $this->index($parts,$key,[$field],true);$unique=true;
                }
            }
            $this->need($unique,'commercial FK parent full unique key differs: '.$parent.'.'.$field);
        }
        if (!$present) {
            $names=[...array_column($spec['foreign'],'CONSTRAINT_NAME'),...array_keys($spec['checks'])];
            if ($names!==[]) {
                $in=implode(',',array_fill(0,count($names),'?'));
                $this->need($this->rows($db,"SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
                    WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME IN ($in)",$names)===[],
                    'commercial schema-wide constraint name collision');
            }
            return [trim($source)];
        }
        $columns=$this->columns($db,$table);
        $this->need(array_keys($columns)===array_keys($spec['columns']),
            'commercial column set/order differs: '.$table);
        $ordinal=0;
        foreach ($spec['columns'] as $field=>$definition) {
            $this->column($columns[$field],$field,...$definition);
            $this->need($columns[$field]['ORDINAL_POSITION']===++$ordinal,
                'commercial column ordinal differs: '.$table.'.'.$field);
        }
        $indexes=$this->indexes($db,$table);
        $keys=array_keys($indexes);$wanted=array_keys($spec['indexes']);sort($keys);sort($wanted);
        $this->need($keys===$wanted,'commercial index set differs: '.$table);
        foreach ($spec['indexes'] as $key=>[$unique,$parts]) $this->index($indexes[$key],$key,$parts,$unique);
        $foreign=$this->rows($db,"SELECT k.CONSTRAINT_NAME,k.COLUMN_NAME,k.ORDINAL_POSITION,
            k.POSITION_IN_UNIQUE_CONSTRAINT,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,
            (k.REFERENCED_TABLE_SCHEMA=DATABASE()) AS SAME_SCHEMA,r.UPDATE_RULE,r.DELETE_RULE,r.MATCH_OPTION
            FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r
              ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME
            WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=? AND k.REFERENCED_TABLE_NAME IS NOT NULL
            ORDER BY k.CONSTRAINT_NAME,k.ORDINAL_POSITION",[$table]);
        $this->need($foreign===$spec['foreign'],'commercial FK set/target/actions differ: '.$table);
        foreach ($spec['foreign'] as $fk) {
            $child=$fk['COLUMN_NAME'];$parent=$fk['REFERENCED_TABLE_NAME'];$key=$fk['REFERENCED_COLUMN_NAME'];
            $this->zero($db,"SELECT COUNT(*) FROM `$table` c LEFT JOIN `$parent` p ON c.`$child`=p.`$key`
                WHERE c.`$child` IS NOT NULL AND p.`$key` IS NULL",'commercial pre-existing FK orphan: '.$table);
        }
        $checks=$this->rows($db,"SELECT t.CONSTRAINT_NAME,t.ENFORCED,c.CHECK_CLAUSE
            FROM information_schema.TABLE_CONSTRAINTS t JOIN information_schema.CHECK_CONSTRAINTS c
              ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME
            WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME=? AND t.CONSTRAINT_TYPE='CHECK'",[$table]);
        $this->need(count($checks)===count($spec['checks']),'commercial CHECK set differs: '.$table);
        foreach ($checks as $check) {
            $key=$check['CONSTRAINT_NAME'];
            $this->need(isset($spec['checks'][$key]) && $check['ENFORCED']==='YES'
                && $this->expression($check['CHECK_CLAUSE'],$spec['checks'][$key]),
                'commercial CHECK definition/enforcement differs: '.$table.'.'.$key);
            $predicate=$spec['checks'][$key];
            $this->zero($db,"SELECT COUNT(*) FROM `$table` WHERE NOT ($predicate)",
                'commercial pre-existing CHECK violation: '.$table.'.'.$key);
        }
        return [];
    }

    /** Exact predecessor CREATE and the two selected additive extensions only. */
    private function journal(\PDO $db, string $name, \Closure $fragment, array $selected): array
    {
        $table='novice_secretary_decision_journal';
        $create=$this->closedSource(self::JOURNAL_CREATE);
        $allowHash=$name!==self::JOURNAL_CREATE || in_array(self::JOURNAL_HASH,$selected,true);
        $allowIndex=$name===self::JOURNAL_INDEX || in_array(self::JOURNAL_INDEX,$selected,true);
        if ($allowHash) $this->closedSource(self::JOURNAL_HASH);
        if ($allowIndex) $this->closedSource(self::JOURNAL_INDEX);
        $this->table($db,'commercial_operation',false);
        $this->noTriggers($db,['commercial_operation',$table]);
        $parent=$this->columns($db,'commercial_operation');
        $this->need(isset($parent['UUID_OPERATION']), 'journal parent UUID absent');
        $this->column($parent['UUID_OPERATION'],'UUID_OPERATION','char(36)','NO');
        $unique=false;
        foreach ($this->indexes($db,'commercial_operation') as $key=>$parts) {
            if (count($parts)===1 && $parts[0]['COLUMN_NAME']==='UUID_OPERATION' && $parts[0]['NON_UNIQUE']===0) {
                $this->index($parts,$key,['UUID_OPERATION'],true);$unique=true;
            }
        }
        $this->need($unique,'journal parent UUID unique key differs');
        $present=$this->table($db,$table,true);
        if (!$present) {
            $this->need($this->rows($db,"SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
                WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME IN
                ('fk_uc111_decision_operation','chk_uc111_decision_desired','chk_uc111_decision_state',
                 'chk_uc111_decision_legacy','chk_uc111_decision_sif')")===[], 'journal constraint name collision');
            if ($name===self::JOURNAL_CREATE) return [$create(6,40)];
            // Forecast only this closed, earlier selected CREATE. The runner
            // rechecks registered22 before executing23/24; assertAfter cannot
            // accept this nonempty future ALTER while the table is absent.
            $this->need($selected!==[] && in_array(self::JOURNAL_CREATE,$selected,true),
                'journal predecessor table is absent outside qualified original selection');
            return [$fragment(4,6)];
        }
        $columns=$this->journalTable($db,$allowHash,$allowIndex);
        if ($name===self::JOURNAL_CREATE) return [];
        $clauses=[];
        if ($name===self::JOURNAL_HASH) {
            if (!isset($columns['STUDENT_RECIPIENT_HASH'])) $clauses[]=rtrim($fragment(5,5),',');
            if (!isset($columns['SECRETARY_RECIPIENT_HASH'])) $clauses[]=rtrim($fragment(6,6),';');
        } else {
            $indexes=$this->indexes($db,$table);
            if (!isset($indexes['idx_uc111_journal_student_notice'])) $clauses[]=rtrim($fragment(5,5),',');
            if (!isset($indexes['idx_uc111_journal_secretary_notice'])) $clauses[]=rtrim($fragment(6,6),';');
        }
        return $clauses===[]?[]:["ALTER TABLE $table\n    ".implode(",\n    ",$clauses).';'];
    }

    private function journalTable(\PDO $db, bool $allowHash, bool $allowIndex): array
    {
        $table='novice_secretary_decision_journal';
        $spec=[
            'UUID_JOURNAL'=>['char(36)','NO'],'REQUEST_ID'=>['varchar(120)','NO'],
            'UUID_OPERATION'=>['char(36)','NO'],'ID_INSC'=>['bigint','NO'],
            'DESIRED_VALIDAT'=>['tinyint','NO'],'ACTOR_ID'=>['varchar(100)','NO'],
            'REQUEST_FINGERPRINT'=>['char(64)','NO'],'STATE'=>['varchar(30)','NO','REQUESTED'],
            'LEGACY_OBSERVED_VALIDAT'=>['tinyint','YES'],'SIF_OBSERVED_DECISION'=>['varchar(20)','YES'],
            'STUDENT_UUID_NOTIFICATION'=>['char(36)','YES'],'SECRETARY_UUID_NOTIFICATION'=>['char(36)','YES'],
            'REVIEW_REASON'=>['varchar(120)','YES'],
            'REQUESTED_AT'=>['datetime(6)','NO','CURRENT_TIMESTAMP(6)','DEFAULT_GENERATED'],
            'LEGACY_CONFIRMED_AT'=>['datetime(6)','YES'],'SIF_CONFIRMED_AT'=>['datetime(6)','YES'],
            'OUTBOX_CONFIRMED_AT'=>['datetime(6)','YES'],'LAST_CHECKED_AT'=>['datetime(6)','YES'],
        ];
        $columns=$this->columns($db,$table);
        $student=isset($columns['STUDENT_RECIPIENT_HASH']);
        $secretary=isset($columns['SECRETARY_RECIPIENT_HASH']);
        $this->need(!$secretary || $student,'reverse partial journal recipient fields require review');
        if ($student || $secretary) $this->need($allowHash,'journal recipient fields are outside selected source context');
        if ($student) $spec['STUDENT_RECIPIENT_HASH']=['char(64)','YES'];
        if ($secretary) $spec['SECRETARY_RECIPIENT_HASH']=['char(64)','YES'];
        $this->need(array_keys($columns)===array_keys($spec),'journal column set/order differs');
        $ordinal=0;
        foreach ($spec as $field=>$definition) {
            $this->column($columns[$field],$field,...$definition);
            $this->need($columns[$field]['ORDINAL_POSITION']===++$ordinal,'journal column ordinal differs');
        }
        $indexSpec=[
            'PRIMARY'=>[true,['UUID_JOURNAL']],
            'uq_uc111_decision_request'=>[true,['REQUEST_ID']],
            'uq_uc111_decision_enrollment'=>[true,['ID_INSC']],
            'uq_uc111_decision_operation'=>[true,['UUID_OPERATION']],
            'idx_uc111_decision_state'=>[false,['STATE','REQUESTED_AT']],
        ];
        $indexes=$this->indexes($db,$table);
        foreach (['idx_uc111_journal_student_notice'=>'STUDENT_UUID_NOTIFICATION',
            'idx_uc111_journal_secretary_notice'=>'SECRETARY_UUID_NOTIFICATION'] as $key=>$field) {
            if (isset($indexes[$key])) {
                $this->need($allowIndex,'journal lookup index is outside selected source context');
                $indexSpec[$key]=[false,[$field]];
            }
        }
        $keys=array_keys($indexes);$wanted=array_keys($indexSpec);sort($keys);sort($wanted);
        $this->need($keys===$wanted,'journal index set differs');
        foreach ($indexSpec as $key=>[$unique,$fields]) $this->index($indexes[$key],$key,$fields,$unique);
        $foreign=$this->rows($db,"SELECT k.CONSTRAINT_NAME,k.COLUMN_NAME,k.ORDINAL_POSITION,
            k.POSITION_IN_UNIQUE_CONSTRAINT,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,
            (k.REFERENCED_TABLE_SCHEMA=DATABASE()) AS SAME_SCHEMA,r.UPDATE_RULE,r.DELETE_RULE,r.MATCH_OPTION
            FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r
              ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME
            WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=? AND k.REFERENCED_TABLE_NAME IS NOT NULL",[$table]);
        $this->need($foreign===[['CONSTRAINT_NAME'=>'fk_uc111_decision_operation','COLUMN_NAME'=>'UUID_OPERATION',
            'ORDINAL_POSITION'=>1,'POSITION_IN_UNIQUE_CONSTRAINT'=>1,'REFERENCED_TABLE_NAME'=>'commercial_operation',
            'REFERENCED_COLUMN_NAME'=>'UUID_OPERATION','SAME_SCHEMA'=>1,'UPDATE_RULE'=>'NO ACTION',
            'DELETE_RULE'=>'NO ACTION','MATCH_OPTION'=>'NONE']], 'journal foreign key differs');
        $checks=[
            'chk_uc111_decision_desired'=>"(`DESIRED_VALIDAT` in (1,2))",
            'chk_uc111_decision_state'=>"(`STATE` in (_utf8mb4'REQUESTED',_utf8mb4'LEGACY_COMMITTED',_utf8mb4'SIF_PROJECTED',_utf8mb4'OUTBOX_QUEUED',_utf8mb4'REVIEW_REQUIRED'))",
            'chk_uc111_decision_legacy'=>"((`LEGACY_OBSERVED_VALIDAT` is null) or (`LEGACY_OBSERVED_VALIDAT` in (1,2)))",
            'chk_uc111_decision_sif'=>"((`SIF_OBSERVED_DECISION` is null) or (`SIF_OBSERVED_DECISION` in (_utf8mb4'VALIDATED',_utf8mb4'REJECTED')))",
        ];
        $actual=$this->rows($db,"SELECT t.CONSTRAINT_NAME,t.ENFORCED,c.CHECK_CLAUSE
            FROM information_schema.TABLE_CONSTRAINTS t JOIN information_schema.CHECK_CONSTRAINTS c
              ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME
            WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME=? AND t.CONSTRAINT_TYPE='CHECK'",[$table]);
        $this->need(count($actual)===count($checks),'journal CHECK set differs');
        foreach ($actual as $row) {
            $key=$row['CONSTRAINT_NAME'];
            $this->need(isset($checks[$key]) && $row['ENFORCED']==='YES'
                && $this->expression($row['CHECK_CLAUSE'],$checks[$key]),'journal CHECK definition differs');
            unset($checks[$key]);
        }
        // NULL historical recipient hashes are valid schema state. Do not
        // inspect, synthesize or backfill message recipients or checkpoints.
        return $columns;
    }

    private function approvalLookup(\PDO $db, \Closure $fragment, array $selected): array
    {
        $this->need($selected!==[],'audit lookup requires selected original trace provenance');
        (new Uc010GovernancePrefixRecoveryGuard($this->devTransitionAuthority))->assertSelectedAuditTraceTriggers($db,$selected);
        $this->table($db,'sif_audit_event',false);
        $columns=$this->columns($db,'sif_audit_event');
        foreach (['ID'=>['bigint','NO',null,'auto_increment'],
            'ACTION'=>['varchar(80)','NO'],'REQUEST_ID'=>['varchar(120)','NO']] as $field=>$spec) {
            $this->need(isset($columns[$field]),'audit lookup base column absent');
            $this->column($columns[$field],$field,...$spec);
        }
        $indexes=$this->indexes($db,'sif_audit_event');
        $this->need(isset($indexes['PRIMARY']),'audit primary key absent');
        $this->index($indexes['PRIMARY'],'PRIMARY',['ID'],true);
        $key='idx_sif_audit_uc074_lookup';
        if (isset($indexes[$key])) {
            $this->index($indexes[$key],$key,['ACTION','REQUEST_ID','ID'],false);
            return [];
        }
        return [$fragment(6,7)];
    }

    private function closedSource(string $name): \Closure
    {
        $path=dirname(__DIR__,2).'/database/migrations/'.$name;
        $this->need(isset(self::SOURCES[$name]) && is_file($path) && !is_link($path),'closed predecessor source absent');
        $raw=file_get_contents($path);
        $this->need(is_string($raw) && hash_equals(self::SOURCES[$name],hash('sha256',$raw)),
            'closed predecessor source changed');
        $lines=explode("\n",$raw);
        return static fn(int $first,int $last):string=>trim(implode("\n",array_slice($lines,$first-1,$last-$first+1)));
    }

    /** Structure only: neither validate, execute nor manufacture a seed record. */
    private function seedLedgerStructure(\PDO $db, \Closure $fragment): array
    {
        $table = 'sif_seed_migration';
        $present = $this->table($db, $table, true);
        $this->noTriggers($db, [$table]);
        if (!$present) return [$fragment(4,8)];
        $spec = [
            'SEED_FILE'=>['varchar(255)','NO'],
            'SHA256'=>['char(64)','NO'],
            'APPLIED_AT'=>['datetime','NO','CURRENT_TIMESTAMP','DEFAULT_GENERATED'],
        ];
        $columns = $this->columns($db, $table);
        $this->need(array_keys($columns) === array_keys($spec), 'seed ledger column set/order differs');
        $ordinal = 0;
        foreach ($spec as $name => $definition) {
            $this->column($columns[$name], $name, ...$definition);
            $this->need($columns[$name]['ORDINAL_POSITION'] === ++$ordinal, 'seed ledger column ordinal differs');
        }
        $indexes = $this->indexes($db, $table);
        $this->need(array_keys($indexes) === ['PRIMARY'], 'seed ledger index set differs');
        $this->index($indexes['PRIMARY'], 'PRIMARY', ['SEED_FILE'], true);
        $this->need($this->rows($db, 'SELECT CONSTRAINT_NAME,CONSTRAINT_TYPE FROM information_schema.TABLE_CONSTRAINTS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY CONSTRAINT_NAME', [$table]) === [
                ['CONSTRAINT_NAME'=>'PRIMARY','CONSTRAINT_TYPE'=>'PRIMARY KEY'],
            ], 'seed ledger constraint set differs');
        // Existing rows are deliberately untouched. The canonical runner still
        // validates their SEED_FILE/SHA256 against its original seed inventory.
        return [];
    }

    private function notificationCancellation(\PDO $db, \Closure $fragment): array
    {
        $table = 'notification_outbox';
        $collation = $this->table($db, $table, false, ['utf8mb4_unicode_ci','utf8mb4_0900_ai_ci']);
        $this->noTriggers($db, [$table]);
        $columns = $this->columns($db, $table);
        foreach ([
            'ID'=>['bigint','NO',null,'auto_increment'],
            'UUID_NOTIFICATION'=>['char(36)','NO'],
            'STATUS'=>['varchar(30)','NO','PENDING'],
            'NEXT_ATTEMPT_AT'=>['datetime(6)','YES'],
            'PAYLOAD_JSON'=>['json','NO'],
            'SENT_AT'=>['datetime(6)','YES'],
        ] as $name => $definition) {
            $this->need(isset($columns[$name]), 'outbox base column absent: '.$name);
            $this->column($columns[$name], $name, ...$definition);
        }
        $indexes = $this->indexes($db, $table);
        $this->need(isset($indexes['PRIMARY']), 'outbox primary key absent');
        $this->index($indexes['PRIMARY'], 'PRIMARY', ['ID'], true);
        $uniqueNotification = false;
        foreach ($indexes as $name => $rows) {
            if (count($rows) === 1 && $rows[0]['COLUMN_NAME'] === 'UUID_NOTIFICATION' && $rows[0]['NON_UNIQUE'] === 0) {
                $this->index($rows, $name, ['UUID_NOTIFICATION'], true);
                $uniqueNotification = true;
            }
            foreach ($rows as $row) {
                $referencesNewColumn = in_array($row['COLUMN_NAME'], ['CANCELLED_AT','CANCEL_REASON'], true)
                    || $this->mentionsCancellationColumn($row['EXPRESSION']);
                $this->need(!$referencesNewColumn, 'noncanonical index on cancellation metadata');
            }
        }
        $this->need($uniqueNotification, 'outbox notification UUID unique key differs');
        // Unrelated, preexisting CHECKs are outside this ADD. A CHECK which
        // mentions either new field is extra behavior not created by the source.
        foreach ($this->rows($db, "SELECT c.CHECK_CLAUSE FROM information_schema.TABLE_CONSTRAINTS t
            JOIN information_schema.CHECK_CONSTRAINTS c ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA
            AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME WHERE t.TABLE_SCHEMA=DATABASE()
            AND t.TABLE_NAME=? AND t.CONSTRAINT_TYPE='CHECK'", [$table]) as $row) {
            $this->need(is_string($row['CHECK_CLAUSE'])
                && !$this->mentionsCancellationColumn($row['CHECK_CLAUSE']), 'noncanonical CHECK on cancellation metadata');
        }
        $at = isset($columns['CANCELLED_AT']);
        $reason = isset($columns['CANCEL_REASON']);
        if ($at) $this->column($columns['CANCELLED_AT'], 'CANCELLED_AT', 'datetime(6)', 'YES');
        if ($reason) $this->column($columns['CANCEL_REASON'], 'CANCEL_REASON', 'varchar(120)', 'YES', null, '', '', $collation);
        $this->need(!$reason || $at, 'reverse partial cancellation metadata requires column-order review');
        if ($at) {
            $this->need($columns['CANCELLED_AT']['ORDINAL_POSITION'] === count($columns) - ($reason ? 1 : 0),
                'cancellation timestamp is not in the canonical append position');
        }
        if ($reason) {
            $this->need($columns['CANCEL_REASON']['ORDINAL_POSITION'] === count($columns),
                'cancellation reason is not in the canonical append position');
        }
        if (!$at) return [$fragment(6,8)];
        if (!$reason) return ['ALTER TABLE notification_outbox'."\n    ".$fragment(8,8)];
        return [];
    }

    private function mentionsCancellationColumn(mixed $expression): bool
    {
        // Conservative closed-name check, not a SQL parser or equivalence rule.
        // A name appearing even inside a literal remains review rather than
        // granting an exception to unknown index/CHECK behavior.
        return is_string($expression) && (stripos($expression, 'CANCELLED_AT') !== false
            || stripos($expression, 'CANCEL_REASON') !== false);
    }

    private function debt(\PDO $db, \Closure $fragment): array
    {
        $this->table($db, 'factura', false);
        $this->noTriggers($db, ['factura','debt_claim_case','debt_claim_event']);
        $parent = $this->columns($db, 'factura');
        $this->need(isset($parent['UUID_FACTURA']), 'invoice parent UUID absent');
        $this->column($parent['UUID_FACTURA'], 'UUID_FACTURA', 'char(36)', 'NO');
        $unique = false;
        foreach ($this->indexes($db, 'factura') as $name => $rows) {
            if (count($rows) === 1 && $rows[0]['COLUMN_NAME'] === 'UUID_FACTURA' && $rows[0]['NON_UNIQUE'] === 0) {
                $this->index($rows, $name, ['UUID_FACTURA'], true); $unique = true;
            }
        }
        $this->need($unique, 'invoice UUID parent has no exact full visible unique key');
        $actions = [];
        $casePresent = $this->table($db, 'debt_claim_case', true);
        $eventPresent = $this->table($db, 'debt_claim_event', true);
        $this->need(!$eventPresent || $casePresent, 'event exists without its case parent');
        foreach (['debt_claim_case'=>[$casePresent,5,42], 'debt_claim_event'=>[$eventPresent,44,80]] as $table => [$present,$start,$end]) {
            if ($present) $this->debtTable($db, $table);
            else {
                $names = $table === 'debt_claim_case'
                    ? ['fk_debt_claim_invoice','chk_debt_claim_state','chk_debt_claim_stage']
                    : ['fk_debt_claim_event_case','chk_debt_claim_event_type','chk_debt_claim_event_stage','chk_debt_claim_event_result'];
                $in = implode(',', array_fill(0, count($names), '?'));
                $this->need($this->rows($db, "SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
                    WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME IN ($in)", $names) === [],
                    'constraint name collision before CREATE');
                $actions[] = $fragment($start, $end);
            }
        }
        return $actions;
    }

    private function debtTable(\PDO $db, string $table): void
    {
        $case = $table === 'debt_claim_case';
        $spec = $case ? [
            'UUID_CASE'=>['char(36)','NO'], 'OPEN_CASE_KEY'=>['varchar(220)','YES'],
            'SOURCE_TYPE'=>['varchar(40)','NO'], 'SOURCE_ID'=>['varchar(120)','NO'],
            'UUID_FACTURA'=>['char(36)','YES'], 'PAYER_TYPE'=>['varchar(30)','YES'],
            'PAYER_KEY_HASH'=>['char(64)','YES'], 'STATE'=>['varchar(30)','NO'],
            'CURRENT_STAGE'=>['varchar(30)','NO'], 'POLICY_VERSION'=>['varchar(40)','NO'],
            'REASON_CODE'=>['varchar(80)','NO'], 'CORRELATION_ID'=>['varchar(120)','NO'],
            'LAST_NOTICE_AT'=>['datetime(6)','YES'], 'NEXT_ACTION_AT'=>['datetime(6)','YES'],
            'ACTOR_ID'=>['varchar(120)','NO'], 'ACTOR_ROLES'=>['varchar(500)','YES'],
            'LOCK_VERSION'=>['bigint','NO','1'],
            'CREATED_AT'=>['datetime(6)','NO','CURRENT_TIMESTAMP(6)','DEFAULT_GENERATED'],
            'UPDATED_AT'=>['datetime(6)','NO','CURRENT_TIMESTAMP(6)','DEFAULT_GENERATED on update CURRENT_TIMESTAMP(6)'],
            'CLOSED_AT'=>['datetime(6)','YES'],
        ] : [
            'UUID_EVENT'=>['char(36)','NO'], 'UUID_CASE'=>['char(36)','NO'],
            'IDEMPOTENCY_KEY'=>['varchar(180)','NO'], 'REQUEST_ID'=>['varchar(120)','NO'],
            'EVENT_TYPE'=>['varchar(40)','NO'], 'STAGE'=>['varchar(30)','NO'], 'RESULT'=>['varchar(30)','NO'],
            'PAYLOAD_HASH'=>['char(64)','NO'], 'PAYLOAD_JSON'=>['json','NO'], 'RESULT_JSON'=>['json','YES'],
            'ACTOR_ID'=>['varchar(120)','NO'], 'ACTOR_ROLE'=>['varchar(100)','YES'],
            'SOURCE_CHANNEL'=>['varchar(30)','NO'], 'CORRELATION_ID'=>['varchar(120)','NO'],
            'OCCURRED_AT'=>['datetime(6)','NO'], 'COMPLETED_AT'=>['datetime(6)','YES'],
            'RECORDED_AT'=>['datetime(6)','NO','CURRENT_TIMESTAMP(6)','DEFAULT_GENERATED'],
        ];
        $columns = $this->columns($db, $table);
        $this->need(array_keys($columns) === array_keys($spec), 'debt table column set/order differs: '.$table);
        $ordinal = 0;
        foreach ($spec as $name => $definition) {
            $this->column($columns[$name], $name, ...$definition);
            $this->need($columns[$name]['ORDINAL_POSITION'] === ++$ordinal, 'debt column ordinal differs');
        }
        $indexSpec = $case ? [
            'PRIMARY'=>[true,['UUID_CASE']], 'OPEN_CASE_KEY'=>[true,['OPEN_CASE_KEY']],
            'idx_debt_claim_source'=>[false,['SOURCE_TYPE','SOURCE_ID','STATE']],
            'idx_debt_claim_invoice'=>[false,['UUID_FACTURA','STATE']],
            'idx_debt_claim_next_action'=>[false,['STATE','NEXT_ACTION_AT']],
            'idx_debt_claim_correlation'=>[false,['CORRELATION_ID']],
        ] : [
            'PRIMARY'=>[true,['UUID_EVENT']], 'IDEMPOTENCY_KEY'=>[true,['IDEMPOTENCY_KEY']],
            'idx_debt_claim_event_case'=>[false,['UUID_CASE','RECORDED_AT']],
            'idx_debt_claim_event_result'=>[false,['RESULT','RECORDED_AT']],
            'idx_debt_claim_event_request'=>[false,['REQUEST_ID']],
            'idx_debt_claim_event_correlation'=>[false,['CORRELATION_ID']],
        ];
        $indexes = $this->indexes($db, $table);
        $keys = array_keys($indexes); $wanted = array_keys($indexSpec); sort($keys); sort($wanted);
        $this->need($keys === $wanted, 'debt table index set differs');
        foreach ($indexSpec as $name => [$unique,$parts]) $this->index($indexes[$name], $name, $parts, $unique);
        $fkName = $case ? 'fk_debt_claim_invoice' : 'fk_debt_claim_event_case';
        $foreign = $this->rows($db, "SELECT k.CONSTRAINT_NAME,k.COLUMN_NAME,k.ORDINAL_POSITION,
            k.POSITION_IN_UNIQUE_CONSTRAINT,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,
            (k.REFERENCED_TABLE_SCHEMA=DATABASE()) AS SAME_SCHEMA,r.UPDATE_RULE,r.DELETE_RULE,r.MATCH_OPTION
            FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r
            ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME
            WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=? AND k.REFERENCED_TABLE_NAME IS NOT NULL", [$table]);
        $this->need(count($foreign) === 1, 'debt table FK set differs');
        $fk = $foreign[0];
        $this->need($fk === [
            'CONSTRAINT_NAME'=>$fkName, 'COLUMN_NAME'=>$case ? 'UUID_FACTURA' : 'UUID_CASE',
            'ORDINAL_POSITION'=>1, 'POSITION_IN_UNIQUE_CONSTRAINT'=>1,
            'REFERENCED_TABLE_NAME'=>$case ? 'factura' : 'debt_claim_case',
            'REFERENCED_COLUMN_NAME'=>$case ? 'UUID_FACTURA' : 'UUID_CASE', 'SAME_SCHEMA'=>1,
            'UPDATE_RULE'=>'NO ACTION','DELETE_RULE'=>'NO ACTION','MATCH_OPTION'=>'NONE',
        ], 'debt FK target/actions differ');
        $checks = $case ? [
            'chk_debt_claim_state'=>"(`STATE` in (_utf8mb4'OPEN',_utf8mb4'PAUSED',_utf8mb4'REVIEW_REQUIRED',_utf8mb4'CLOSED'))",
            'chk_debt_claim_stage'=>"(`CURRENT_STAGE` in (_utf8mb4'FIRST',_utf8mb4'COURSE_END',_utf8mb4'FINAL',_utf8mb4'DEFAULTER'))",
        ] : [
            'chk_debt_claim_event_type'=>"(`EVENT_TYPE` in (_utf8mb4'NOTICE',_utf8mb4'PAYMENT_LINK',_utf8mb4'CASE_STATE'))",
            'chk_debt_claim_event_stage'=>"(`STAGE` in (_utf8mb4'FIRST',_utf8mb4'COURSE_END',_utf8mb4'FINAL',_utf8mb4'DEFAULTER'))",
            'chk_debt_claim_event_result'=>"(`RESULT` in (_utf8mb4'REQUESTED',_utf8mb4'APPLIED',_utf8mb4'FAILED',_utf8mb4'REVIEW_REQUIRED'))",
        ];
        $rows = $this->rows($db, "SELECT t.CONSTRAINT_NAME,t.ENFORCED,c.CHECK_CLAUSE
            FROM information_schema.TABLE_CONSTRAINTS t JOIN information_schema.CHECK_CONSTRAINTS c
            ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME
            WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME=? AND t.CONSTRAINT_TYPE='CHECK'", [$table]);
        $this->need(count($rows) === count($checks), 'debt CHECK set differs');
        foreach ($rows as $row) {
            $name = $row['CONSTRAINT_NAME'];
            $this->need(isset($checks[$name]) && $row['ENFORCED'] === 'YES'
                && $this->expression($row['CHECK_CLAUSE'], $checks[$name]), 'debt CHECK differs: '.$name);
            unset($checks[$name]);
        }
        // Imported rows may predate FK enforcement. Metadata and the current
        // FOREIGN_KEY_CHECKS value do not retroactively prove those relations.
        if ($case) {
            $this->zero($db, 'SELECT COUNT(*) FROM debt_claim_case AS c
                WHERE c.UUID_FACTURA IS NOT NULL AND NOT EXISTS
                (SELECT 1 FROM factura AS p WHERE p.UUID_FACTURA=c.UUID_FACTURA)',
                'pre-existing debt case invoice FK orphan');
        } else {
            $this->zero($db, 'SELECT COUNT(*) FROM debt_claim_event AS e
                WHERE NOT EXISTS
                (SELECT 1 FROM debt_claim_case AS c WHERE c.UUID_CASE=e.UUID_CASE)',
                'pre-existing debt event case FK orphan');
        }
    }

    private function table(\PDO $db, string $table, bool $optional,
        array $collations = ['utf8mb4_unicode_ci']): string|false
    {
        $rows = $this->rows($db, 'SELECT TABLE_TYPE,ENGINE,TABLE_COLLATION,CREATE_OPTIONS,TABLE_COMMENT
            FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]);
        if ($optional && $rows === []) return false;
        $this->need(count($rows) === 1 && in_array($rows[0]['TABLE_COLLATION'] ?? null, $collations, true),
            'unknown table default collation: '.$table);
        $this->need($rows === [['TABLE_TYPE'=>'BASE TABLE','ENGINE'=>'InnoDB','TABLE_COLLATION'=>$rows[0]['TABLE_COLLATION'],
            'CREATE_OPTIONS'=>'','TABLE_COMMENT'=>'']], 'unknown table engine/collation/options: '.$table);
        return $rows[0]['TABLE_COLLATION'];
    }

    private function noTriggers(\PDO $db, array $tables): void
    {
        (new DirectTriggerMetadataVisibility())->assertForTables($db, $tables, true);
        $in = implode(',', array_fill(0, count($tables), '?'));
        $this->need($this->rows($db, "SELECT TRIGGER_NAME FROM information_schema.TRIGGERS
            WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN ($in)", $tables) === [],
            'existing trigger requires separate qualification');
    }

    private function columns(\PDO $db, string $table): array
    {
        $result = [];
        foreach ($this->rows($db, 'SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,
            GENERATION_EXPRESSION,CHARACTER_SET_NAME,COLLATION_NAME,COLUMN_COMMENT,ORDINAL_POSITION
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION', [$table]) as $row) {
            $this->need(!isset($result[$row['COLUMN_NAME']]), 'duplicate column metadata');
            $result[$row['COLUMN_NAME']] = $row;
        }
        return $result;
    }

    private function column(array $row, string $name, string $type, string $nullable,
        ?string $default = null, string $extra = '', string $expression = '',
        string $textCollation = 'utf8mb4_unicode_ci', string $textCharset = 'utf8mb4'): void
    {
        $text = str_starts_with($type, 'varchar(') || str_starts_with($type, 'char(');
        $actualDefault = $row['COLUMN_DEFAULT'] ?? null;
        $defaults = $default === 'CURRENT_TIMESTAMP(6)' ? ['CURRENT_TIMESTAMP(6)','current_timestamp(6)'] : [$default];
        $this->need(array_keys($row) === ['COLUMN_NAME','COLUMN_TYPE','IS_NULLABLE','COLUMN_DEFAULT','EXTRA',
            'GENERATION_EXPRESSION','CHARACTER_SET_NAME','COLLATION_NAME','COLUMN_COMMENT','ORDINAL_POSITION']
            && $row['COLUMN_NAME'] === $name && $row['COLUMN_TYPE'] === $type && $row['IS_NULLABLE'] === $nullable
            && in_array($actualDefault, $defaults, true) && strtolower($row['EXTRA']) === strtolower($extra)
            && $this->expression($row['GENERATION_EXPRESSION'], $expression)
            && $row['CHARACTER_SET_NAME'] === ($text ? $textCharset : null)
            && $row['COLLATION_NAME'] === ($text ? $textCollation : null) && $row['COLUMN_COMMENT'] === ''
            && is_int($row['ORDINAL_POSITION']) && $row['ORDINAL_POSITION'] >= 1,
            'column definition differs: '.$name);
    }

    private function indexes(\PDO $db, string $table): array
    {
        $result = [];
        foreach ($this->rows($db, 'SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,COLLATION,
            INDEX_TYPE,IS_VISIBLE,EXPRESSION,INDEX_COMMENT,PACKED FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY INDEX_NAME,SEQ_IN_INDEX', [$table]) as $row) {
            $result[$row['INDEX_NAME']][] = $row;
        }
        return $result;
    }

    private function index(array $rows, string $name, array $columns, bool $unique): void
    {
        $expected = [];
        foreach ($columns as $i => $column) $expected[] = ['INDEX_NAME'=>$name,'NON_UNIQUE'=>$unique ? 0 : 1,
            'SEQ_IN_INDEX'=>$i+1,'COLUMN_NAME'=>$column,'SUB_PART'=>null,'COLLATION'=>'A','INDEX_TYPE'=>'BTREE',
            'IS_VISIBLE'=>'YES','EXPRESSION'=>null,'INDEX_COMMENT'=>'','PACKED'=>null];
        $this->need($rows === $expected, 'index definition differs: '.$name);
    }

    private function expression(mixed $actual, string $expected): bool
    {
        // Only closed native quote-boundary serialization variants are accepted.
        return is_string($actual) && in_array($actual, [$expected,str_replace("'", "\\'", $expected)], true);
    }

    private function zero(\PDO $db, string $sql, string $message): void
    {
        $rows = $this->rows($db, $sql);
        $this->need(count($rows) === 1 && count($rows[0]) === 1
            && in_array(array_values($rows[0])[0], [0,'0'], true), $message);
    }

    private function rows(\PDO $db, string $sql, array $params = []): array
    {
        $statement = $db->prepare($sql);
        $this->need($statement instanceof \PDOStatement && $statement->execute($params) === true, 'metadata query failed');
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        $this->need(is_array($rows) && array_is_list($rows), 'metadata result is not qualified');
        foreach ($rows as $row) $this->need(is_array($row), 'metadata row is not qualified');
        return $rows;
    }

    private function need(bool $condition, string $reason): void
    { if (!$condition) throw new \RuntimeException('SIF additive prefix REVIEW: '.$reason); }
}
