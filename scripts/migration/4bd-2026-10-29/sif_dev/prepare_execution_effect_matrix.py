#!/usr/bin/env python3
"""Compose the existing SIF inventories into a file-level execution review.

Offline metadata only. Reuse the structural exporter and its SQL inspection;
do not parse SQL again, split mixed files, connect, execute or adopt a ledger.
The matrix describes prerequisites and recovery work, never an execution gate.
"""
from __future__ import annotations

import argparse
import copy
import hashlib
import importlib.util
import json
from pathlib import Path
import sys

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[3]
STRUCTURE_REL = Path('scripts/migration/structure-2026-10-29/sif_dev')
NOTES = HERE / 'execution_effect_review_notes_current90.json'
C22_NOTES = HERE / 'execution_effect_review_notes_current90_c22.json'
C23_NOTES = HERE / 'execution_effect_review_notes_current90_c23.json'
C24_NOTES = HERE / 'execution_effect_review_notes_current90_c24.json'
C25_NOTES = HERE / 'execution_effect_review_notes_current90_c25.json'
C26_NOTES = HERE / 'execution_effect_review_notes_current90_c26.json'
C27_NOTES = HERE / 'execution_effect_review_notes_current90_c27.json'
C28_NOTES = HERE / 'execution_effect_review_notes_current90_c28.json'
C29_NOTES = HERE / 'execution_effect_review_notes_current90_c29.json'
C30_NOTES = HERE / 'execution_effect_review_notes_current90_c30.json'
CURRENT90_NOTES_SHA256 = '9bd46cb4ca49a5a245bb13d2116687f9bcc0a2aa1b2f997369536a0976bcb88a'
C22_NOTES_SHA256 = '322a605fce4833892ea0093f566648bbc193f7a3e63d3932fa1592c7a00a0635'
C22_MATRIX_REL = Path('documentacio/05-proves-i-evidencies/migracions-4bd-2026-10-29/matriu-efectes-sif-90-c22-2026-10-30.json')
C22_MATRIX_SHA256 = 'bef025c01952770435745e27c05ad97d0c30f5dfe3e81c4dd45a22aec2fd6c7a'
C23_NOTES_SHA256 = 'd232c6d39aac173103c72e354db17128acc2e7525fa69de5b3a835239b3c9d92'
C23_MATRIX_REL = Path('documentacio/05-proves-i-evidencies/migracions-4bd-2026-10-29/matriu-efectes-sif-90-c23-2026-10-30.json')
C23_MATRIX_SHA256 = 'e86db38236a82a660ea76e1c09d5ea929aa6033b8b0aa32195057fc3a0f6b09c'
C24_NOTES_SHA256 = '408deccc79b5d5dda7be2483e546a0150b7294e98aa6b7f9b718e51f2d2e6fd0'
C25_NOTES_SHA256 = '66bacb34b8228e50b4f65dc35d997803539763e7c9a0f3a7340147b226860caf'
C26_NOTES_SHA256 = '0c5bd6c94ed222c3ba2d64bec764cd2c8572fee26bbcf22be01435a413065115'
C27_NOTES_SHA256 = '38106efb96cc115c7dec9f45650a616903016f3fd7cd8dd39c918b7f53ca7e42'
C28_NOTES_SHA256 = '5ad5727df4d753f28df4ce6e6e061f50b2ce0ae8cfecd168af90c6d0c0ac8dff'
C29_NOTES_SHA256 = 'f026767555f7413c077aded32b2c50abff6f314548da28ddaaa733695bc6f495'
C31_NOTES = HERE / 'execution_effect_review_notes_current90_c31.json'
C30_NOTES_SHA256 = '523830679c8d3653d9a03c3e11e4725f1894d06595d5e3002eac354b8cc666e2'
C31_SCOPE = 'SOURCE_BINDING_ONLY_PRESERVE_C30_86_DOMAIN_4_TECHNICAL_SHARED_NO_NEW_AUTHORITY'
C31_GOVERNANCE_REL = Path('00-control/01-governanca/EXEC-MIGRACIO-TANCAMENT-PREPARACIO-I-LEDGER-WEB-2026-10-31-31.md')
C31_GOVERNANCE_SHA256 = '31f932e45cbc5f1da9eb8020d0c167b17bc8cb9eb4edccc4d7bcd5f5d0f9c099'
C31_SOURCE_UPDATE_PATHS = {'00-control/01-governanca/registre-decisions.md': ('aadd6d115942fdc2dac8fe4560bb07cbddb65bf5729a58dc447efd69ae0eb13d', 'c238cd6b58748af2d4002aebf25d2ca78196e37f24bd1d814a8f4f74f57afa55')}
C31_UPDATE_REASON = 'APPEND_EXEC31_PRESERVE_EXACT_EXISTING_DECISION_EXCERPTS_NO_AUTHORITY_CHANGE'
C32_NOTES = HERE / 'execution_effect_review_notes_current90_c32.json'
C31_NOTES_SHA256 = '1d8d35719d9d76293125956f481bea8435fe59121f613e72c95325f0d75fc78a'
C32_SCOPE = 'SOURCE_BINDING_ONLY_PRESERVE_C31_86_DOMAIN_4_TECHNICAL_SHARED_NO_NEW_AUTHORITY'
C32_GOVERNANCE_REL = Path('00-control/01-governanca/EXEC-MIGRACIO-COBERTURA-DESTINS-I-CONNEXIONS-2026-10-31-32.md')
C32_GOVERNANCE_SHA256 = '6da607524a7d985f22631c5f0f4cfb453a76198e2c054f553a0a36a4514d3002'
C32_GOVERNANCE_LINES = 63
C32_SOURCE_UPDATE_PATHS = {
    '00-control/01-governanca/registre-decisions.md': (
        'c238cd6b58748af2d4002aebf25d2ca78196e37f24bd1d814a8f4f74f57afa55',
        'd85ff990d6286fb76683c90a93b5ee19d45600ba37fd0e8e1fc39cc7677762a8'),
}
C32_UPDATE_REASON = 'APPEND_EXEC32_PRESERVE_EXACT_EXISTING_DECISION_EXCERPTS_NO_AUTHORITY_CHANGE'
C33_NOTES = HERE / 'execution_effect_review_notes_current90_c33.json'
C32_NOTES_SHA256 = '1904d14ba2260b05fffff1ccf0103c0cbb4363f0868c3613ad99987951293911'
C33_SCOPE = 'SOURCE_BINDING_ONLY_PRESERVE_C32_86_DOMAIN_4_TECHNICAL_SHARED_NO_NEW_AUTHORITY'
C33_GOVERNANCE_REL = Path('00-control/01-governanca/EXEC-MIGRACIO-VERIFICACIO-PAQUET-PREPARAT-2026-11-01-33.md')
C33_GOVERNANCE_SHA256 = 'fea862ff0611e2a6aeae9ad9ba62077021ecfb2c78b1dfb796c0bae4f795cb80'
C33_GOVERNANCE_LINES = 58
C33_SOURCE_UPDATE_PATHS = {
    '00-control/01-governanca/registre-decisions.md': (
        'd85ff990d6286fb76683c90a93b5ee19d45600ba37fd0e8e1fc39cc7677762a8',
        '4da0d98710e2d9aac78e65f1f2f13597c475db961a46b59ee9dc142d82594a2c'),
}
C33_UPDATE_REASON = 'APPEND_EXEC33_PRESERVE_EXACT_EXISTING_DECISION_EXCERPTS_NO_AUTHORITY_CHANGE'
C34_NOTES = HERE / 'execution_effect_review_notes_current90_c34.json'
C33_NOTES_SHA256 = 'b92302dd9ee05a115b43fc95a3fddd83b5a2ef0b32f32fff44f5c7d2790d4a21'
C34_SCOPE = 'SOURCE_BINDING_ONLY_PRESERVE_C33_86_DOMAIN_4_TECHNICAL_SHARED_NO_NEW_AUTHORITY'
C34_GOVERNANCE_REL = Path('00-control/01-governanca/EXEC-MIGRACIO-PLANS-ESTRUCTURALS-VINCULATS-SERVIDOR-2026-11-01-34.md')
C34_GOVERNANCE_SHA256 = '259772e0f1dffb0bb29ed09005acb46066f277bfecf662e2edc1abb377240227'
C34_GOVERNANCE_LINES = 56
C34_SOURCE_UPDATE_PATHS = {
    '00-control/01-governanca/registre-decisions.md': (
        '4da0d98710e2d9aac78e65f1f2f13597c475db961a46b59ee9dc142d82594a2c',
        '78f7645bc7ffaacf01eb037e0fb5d5c0b66908cb9da365b2159166743df6d294'),
}
C34_UPDATE_REASON = 'APPEND_EXEC34_PRESERVE_EXACT_EXISTING_DECISION_EXCERPTS_NO_AUTHORITY_CHANGE'
C35_NOTES = HERE / 'execution_effect_review_notes_current90_c35.json'
C34_NOTES_SHA256 = '69524b89fb087bb8447a68dc806593d7b2387a097b6c9bc050782b7a7f08f8ea'
C35_SCOPE = 'SOURCE_BINDING_ONLY_PRESERVE_C34_86_DOMAIN_4_TECHNICAL_SHARED_NO_NEW_AUTHORITY'
C35_GOVERNANCE_REL = Path('00-control/01-governanca/EXEC-MIGRACIO-CONSOLIDACIO-CONTRACTE-UC011-2026-11-03-35.md')
C35_GOVERNANCE_SHA256 = '8311bbc39acf1dd61f69a2040eda7345fa3c5cc95945cdb805095db53f9ee43b'
C35_GOVERNANCE_LINES = 53
C35_SOURCE_UPDATE_PATHS = {
    '00-control/01-governanca/registre-decisions.md': (
        '78f7645bc7ffaacf01eb037e0fb5d5c0b66908cb9da365b2159166743df6d294',
        'cc20a068b33132dda842d813c6dd11f16a631643f0d55fa03736344e96da6220'),
}
C35_UPDATE_REASON = 'APPEND_EXEC35_PRESERVE_EXACT_EXISTING_DECISION_EXCERPTS_NO_AUTHORITY_CHANGE'
C36_NOTES = HERE / 'execution_effect_review_notes_current90_c36.json'
C35_NOTES_SHA256 = '05d51968e00b4be17fb2b0f2f47a0d2f65d6a6eb2784d487cc3f05a6f13ef41c'
C36_SCOPE = 'SOURCE_BINDING_ONLY_PRESERVE_C35_86_DOMAIN_4_TECHNICAL_SHARED_NO_NEW_AUTHORITY'
C36_GOVERNANCE_REL = Path('00-control/01-governanca/EXEC-MIGRACIO-PERFIL-GLOBAL-I-EXCLUSIO-REVISADA-2026-11-03-36.md')
C36_GOVERNANCE_SHA256 = '9f400ca1031d79133353033bf85309b083d92a533b2463775715ff56d363e9d8'
C36_GOVERNANCE_LINES = 61
C36_SOURCE_UPDATE_PATHS = {
    '00-control/01-governanca/registre-decisions.md': (
        'cc20a068b33132dda842d813c6dd11f16a631643f0d55fa03736344e96da6220',
        'bca49f6273e16526f6be8d688b0ff371306f51a2555aaaa435cbc552f13ce0ba'),
}
C36_UPDATE_REASON = 'APPEND_EXEC36_PRESERVE_EXACT_EXISTING_DECISION_EXCERPTS_NO_AUTHORITY_CHANGE'
C37_NOTES = HERE / 'execution_effect_review_notes_current90_c37.json'
C36_NOTES_SHA256 = '661147f44be608116c8529f6e82f827b8bf976e31ca74f7af54618de9ec01a8f'
C37_SCOPE = 'SOURCE_BINDING_ONLY_PRESERVE_C36_86_DOMAIN_4_TECHNICAL_SHARED_NO_NEW_AUTHORITY'
C37_GOVERNANCE_REL = Path('00-control/01-governanca/EXEC-MIGRACIO-PREVALENCA-ARXIUS-I-ACTUALITZACIO-NOFISCAL-2026-11-03-37.md')
C37_GOVERNANCE_SHA256 = 'f59bd82a0b9a6e33e4607b02a4ddc9cd472a4f268b1fde6c62e36cd90aa0fcaa'
C37_GOVERNANCE_LINES = 81
C37_SOURCE_UPDATE_PATHS = {
    '00-control/01-governanca/registre-decisions.md': (
        'bca49f6273e16526f6be8d688b0ff371306f51a2555aaaa435cbc552f13ce0ba',
        '5a899b4dcae5cf6954279445afaf6a27e2b09b7c725e1ab9ac11f43593b57a23'),
}
C37_UPDATE_REASON = 'APPEND_EXEC37_PRESERVE_EXACT_EXISTING_DECISION_EXCERPTS_NO_SIF_AUTHORITY_CHANGE'
C38_NOTES = HERE / 'execution_effect_review_notes_current90_c38.json'
C37_NOTES_SHA256 = '4b62bade6fa514e487958ceb46051de986e661c7679386454f0312638b2ae571'
C38_SCOPE = 'SOURCE_BINDING_ONLY_PRESERVE_C37_86_DOMAIN_4_TECHNICAL_SHARED_NO_NEW_AUTHORITY'
C38_GOVERNANCE_REL = Path('00-control/01-governanca/EXEC-MIGRACIO-CONSOLIDACIO-BRANQUES-I-TANCAMENT-TECNIC-2026-11-04-38.md')
C38_GOVERNANCE_SHA256 = '738946902a9bf1bb4e64d3c424d59bd57812e0bff7de44758d38f5a928ef0bd5'
C38_GOVERNANCE_LINES = 78
C38_SOURCE_UPDATE_PATHS = {
    '00-control/01-governanca/registre-decisions.md': (
        '5a899b4dcae5cf6954279445afaf6a27e2b09b7c725e1ab9ac11f43593b57a23',
        '089b9633553764f503c7985fa13fb79c6ee23e2aa0c22caa6f5a0fa728ad6e18'),
}
C38_UPDATE_REASON = 'APPEND_EXEC38_PRESERVE_EXACT_EXISTING_DECISION_EXCERPTS_NO_SIF_AUTHORITY_CHANGE'
C39_NOTES = HERE / 'execution_effect_review_notes_current90_c39.json'
C38_NOTES_SHA256 = '34fa1f367b84ac3342512a7fd3056c7d4c5db4acb7e521567876534f2d5a34f5'
C39_SCOPE = 'SOURCE_BINDING_ONLY_PRESERVE_C38_86_DOMAIN_4_TECHNICAL_SHARED_NO_NEW_AUTHORITY'
C39_GOVERNANCE_REL = Path('00-control/01-governanca/EXEC-MIGRACIO-INTEGRACIO-MAIN-I-POSTFLIGHT-COMPLET-2026-11-04-39.md')
C39_GOVERNANCE_SHA256 = '51b920c7286b846699e35169b9729a6aa36ec43f0ecdf80d86ab57ae52eec08e'
C39_GOVERNANCE_LINES = 120
C39_SOURCE_UPDATE_PATHS = {'00-control/01-governanca/registre-decisions.md': ('089b9633553764f503c7985fa13fb79c6ee23e2aa0c22caa6f5a0fa728ad6e18',
                                                    '85f3d0b0e672d9c9e20919f1cf9a5bbe5c62118b1aa46e52f37df0c4cf58c472'),
 'sif/src/Repository/SifVersionRepository.php': ('506b6f1764bba762471a602a372662f2b1451d3f4c96dda8c38869649cdc65ed',
                                                 'bcb8ee893f92ab32fe447511bd8d1147a51f3df4c39d66cd9ebee8ebc3df5bb7')}
C39_EXACT_EXCERPT_RANGES = {'general:c22_uc082_governance': ([3403, 3430], [3531, 3558]),
 'general:c22_uc010_governance': ([2620, 2622], [2748, 2750]),
 'general:c22_uc010_consumer': ([159, 165], [184, 190]),
 'general:c22_uc010_version_consumer': ([153, 157], [178, 182]),
 'general:c22r2_step6_governance_0': ([2526, 2534], [2654, 2662]),
 'general:c22r2_step10_governance_0': ([2526, 2534], [2654, 2662])}
C39_UPDATE_REASON = 'REVIEWED_MAIN_INTEGRATION_EXACT_EXCERPTS_NO_SIF_AUTHORITY_CHANGE'
C40_NOTES = HERE / 'execution_effect_review_notes_current90_c40.json'
C39_NOTES_SHA256 = '0d5d798a3553ed855dc327f119ddc8971d9f1c86c9c194270b7bb658e5bfb456'
C40_SCOPE = 'SOURCE_BINDING_ONLY_PRESERVE_C39_86_DOMAIN_4_TECHNICAL_SHARED_NO_NEW_AUTHORITY'
C40_GOVERNANCE_REL = Path('00-control/01-governanca/EXEC-MIGRACIO-QUARANTENA-ROLS-I-REVISIO-FACTURES-2026-11-04-40.md')
C40_GOVERNANCE_SHA256 = '6a827195f2f53c7a28b6c3603ed171741eee744349d3af160e182452602f246e'
C40_GOVERNANCE_LINES = 157
C40_SOURCE_UPDATE_PATHS = {
    '00-control/01-governanca/registre-decisions.md': (
        '85f3d0b0e672d9c9e20919f1cf9a5bbe5c62118b1aa46e52f37df0c4cf58c472',
        '34e24850d9b28acbdea865a2b1ec9d9bfba456c2e85affaccbde9a926bc7a118'),
}
C40_UPDATE_REASON = 'APPEND_EXEC40_PRESERVE_EXACT_EXISTING_DECISION_EXCERPTS_NO_SIF_AUTHORITY_CHANGE'
C41_NOTES = HERE / 'execution_effect_review_notes_current90_c41.json'
C40_NOTES_SHA256 = '498f205c255396bfac63d9f4c28046f5be1f3f8eb34b8e6dc353b13dd4eb6b62'
C41_SCOPE = 'SOURCE_BINDING_ONLY_PRESERVE_C40_86_DOMAIN_4_TECHNICAL_SHARED_NO_NEW_AUTHORITY'
C41_GOVERNANCE_REL = Path('00-control/01-governanca/EXEC-MIGRACIO-COBERTURA-HISTORICA-I-ASSAIG-COMPLET-2026-11-04-41.md')
C41_GOVERNANCE_SHA256 = '07f0bf527ab3e0f6b72596d92f959545471caf4f9fae1cc26485320395ff3d15'
C41_GOVERNANCE_LINES = 204
C41_SOURCE_UPDATE_PATHS = {'00-control/01-governanca/registre-decisions.md': (
    '34e24850d9b28acbdea865a2b1ec9d9bfba456c2e85affaccbde9a926bc7a118',
    '1b85dcf97b1b72b76c9f6917d4a358e14e93879ea98176685aa0c68557c7a2ca')}
C41_EXACT_EXCERPT_RANGES = {
    'general:c22_uc082_governance': ([3531, 3558], [3534, 3561]),
    'general:c22_uc010_governance': ([2748, 2750], [2751, 2753]),
    'general:c22r2_step6_governance_0': ([2654, 2662], [2657, 2665]),
    'general:c22r2_step10_governance_0': ([2654, 2662], [2657, 2665]),
}
C41_UPDATE_REASON = 'REVIEWED_MAIN_PREPEND_AND_EXEC41_APPEND_EXACT_EXCERPTS_NO_SIF_SQL_AUTHORITY_CHANGE'
DEFAULT_REVIEW_PROFILE = 'current90-c41'
C43_REVIEW_PROFILE = 'current91-c43'
C43_NOTES = HERE / 'execution_effect_review_notes_current91_c43.json'
C43_CURRENT_PLAN = 'pending_current91_c43.json'
C41_NOTES_SHA256 = '1aa675df42b78ac4c0fb3c5375aa248b7cfb73b6cf3686c732287c40ab1d8520'
C43_CURRENT90_PLAN_SHA256 = '609e4417dd4c6b62defef4e35ea29241982ea288b2b7b692fa5d91f5e765a5f7'
C43_CANONICAL_INVENTORY_SHA256 = 'e361a5e3eeed8d688c40d8ec2e9447148003900880de7a2c629b4988aebaff90'
C43_GOVERNANCE_REL = Path('00-control/01-governanca/EXEC-MIGRACIO-PERMIS-HISTORIC-ACOTAT-I-CRONOLOGIA-RECTIFICATIVES-2026-11-04-43.md')
C43_GOVERNANCE_SHA256 = '34c5291ec4da74abe86a7d8954e9f2c4dcd4ccea33fdd5040c349cf08de51baa'
C43_SCOPE = 'EXACT_ADDITIVE_149_HOLD_PRESERVE_FIRST90_NO_IMPORT_OR_ISSUANCE_AUTHORITY'
# Closed, reviewed C43 references. Any later source change needs a separately
# reviewed SHA/range update; runtime never rebinds hashes or expands excerpts.
C43_SOURCE_UPDATE_PATHS = {'00-control/01-governanca/registre-decisions.md': '7eb6f828046c973ca3561045b24bc186af348eca7782a5cea3bf6381598d4d0e',
 'sif/src/Database/MigrationRunner.php': '4efc21d4fc2307af30e6b492d1e70145dbe1173a0172b24fcfd90590e5c5599b',
 'sif/src/Database/Uc010GovernancePrefixRecoveryGuard.php': '5bbf6977b1da5e38002db08a52820fe6456cf2999d3f86b23cf985548c5808cd',
 'sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php': 'ffc499780de1d6b983eca5544eb958bcc18be6e9620f09dad80617bba083f49a'}
C43_SOURCE_UPDATE_RANGES = {'general:runner_full_file': [1, 1284],
 'general:uc011_dispatch': [1, 1284],
 'general:bounded_prefix_executor': [1, 1284],
 'general:governance_prefix_recovery_contract': [1, 717],
 'general:dashboard_reviewed_profile_binding': [1, 1284],
 'general:c22_uc082_governance': [3534, 3561],
 'general:c22_uc010_governance': [2751, 2753],
 'general:c22_outbox_guard_dispatch': [1, 1284],
 'general:c22r2_step6_governance_0': [2657, 2665],
 'general:c22r2_step10_governance_0': [2657, 2665],
 'general:c23_uc011_qualified_coverage_read_contract': [1, 323],
 'file:2026_10_02_000033_allow_usoc_course_change_execution.sql:2': [1, 1284],
 'file:2026_10_04_000001_harden_uc010_version_governance.sql:1': [1, 1284],
 'file:2026_10_04_000002_harden_uc010_singleton_state.sql:2': [1, 1284],
 'file:2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql:1': [1, 1284],
 'file:2026_10_14_000001_add_web_invoice_relation_outbox.sql:1': [1, 1284]}
C43_ADDITIONAL_EVIDENCE = {'c43_governance_hold_contract': {'path': '00-control/01-governanca/EXEC-MIGRACIO-PERMIS-HISTORIC-ACOTAT-I-CRONOLOGIA-RECTIFICATIVES-2026-11-04-43.md',
                                  'lines': [1, 149],
                                  'anchor': '# '
                                            'EXEC-MIGRACIO-PERMIS-HISTORIC-ACOTAT-I-CRONOLOGIA-RECTIFICATIVES-2026-11-04-43',
                                  'expected_source_sha256': '34c5291ec4da74abe86a7d8954e9f2c4dcd4ccea33fdd5040c349cf08de51baa'},
 'c43_hold_migration_guard': {'path': 'sif/src/Database/HistoricalInvoiceCoexistenceHoldMigrationGuard.php',
                              'lines': [1, 256],
                              'anchor': 'final class HistoricalInvoiceCoexistenceHoldMigrationGuard',
                              'expected_source_sha256': '21e3beccfae1b9745035013c6d0bdd468401dfd4ebeb671d0f0b9d784332f6db'},
 'c43_hold_control': {'path': 'sif/src/Service/HistoricalInvoiceCoexistenceHold.php',
                      'lines': [1, 223],
                      'anchor': 'public function assertHeld',
                      'expected_source_sha256': 'fa74f3f558f3da3df71f4004f122147ec02bcdf8df1f42e473501f0705a4f603'},
 'c43_hold_runner_stage': {'path': 'sif/src/Database/MigrationRunner.php',
                           'lines': [1, 1284],
                           'anchor': 'public function migrateHistoricalCoexistenceHoldMigration',
                           'expected_source_sha256': '4efc21d4fc2307af30e6b492d1e70145dbe1173a0172b24fcfd90590e5c5599b'},
 'c43_sequence_consumer': {'path': 'sif/src/Repository/FiscalSequenceRepository.php',
                           'lines': [1, 31],
                           'anchor': 'public function next(',
                           'expected_source_sha256': 'eef7e21a673db5e4f63f22ed4f21d8000164e6452ca7918b0d4f382304213b57'},
 'c43_hold_schema_cli': {'path': 'sif/scripts/apply-structure-migration-prefix.php',
                         'lines': [1, 132],
                         'anchor': 'coexistence-hold-schema',
                         'expected_source_sha256': 'a48d919d34ef69c2dac47684d1ca17db38048bb5be25fd69176696b69cddc517'},
 'c43_structure_plan_boundary': {'path': 'sif/src/Database/StructureMigrationPlan.php',
                                 'lines': [1, 252],
                                 'anchor': 'supports_all_pending_migrations',
                                 'expected_source_sha256': 'f1aff6b6ace6245f8dbcf0cece437b9ddd6fb1972654abced8af4b50ecbdb179'}}
C43_SOURCE_UPDATE_REASONS = {
    '00-control/01-governanca/registre-decisions.md':
        'APPEND_C43_PRESERVE_PRIOR_DECISION_EXCERPTS_NO_OLD90_ROUTING_CHANGE',
    'sif/src/Database/MigrationRunner.php':
        'ADD_EXACT149_STAGE_KEEP_HISTORICAL90_AND_CANONICAL_LEDGER',
    'sif/src/Database/Uc010GovernancePrefixRecoveryGuard.php':
        'RECOGNIZE_ONLY_EXACT_UNREGISTERED149_SUFFIX_NO_OLD_PREFIX_EXPANSION',
    'sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php':
        'REVIEW_OWNER_HYBRID_15_GROUP_READINESS_KEEP_QUALIFIED_READS',
}
C30_SCOPE = 'SOURCE_BINDING_ONLY_PRESERVE_C29_86_DOMAIN_4_TECHNICAL_SHARED_NO_NEW_AUTHORITY'
C30_GOVERNANCE_REL = Path('00-control/01-governanca/EXEC-MIGRACIO-POSTFLIGHT-OFFLINE-UNIFICAT-2026-10-31-30.md')
C30_GOVERNANCE_SHA256 = 'bd861f3dc5457a079d571a5e5468401d09e47bab98381af8ffda22ac57412ccc'
C30_SOURCE_UPDATE_PATHS = {
    '00-control/01-governanca/registre-decisions.md': (
        '9a4f47758a7aff48a68ffe72e27afc413d3125f07752e314c0fda59abf661761',
        'aadd6d115942fdc2dac8fe4560bb07cbddb65bf5729a58dc447efd69ae0eb13d'),
}
C30_UPDATE_REASON = 'APPEND_EXEC30_PRESERVE_EXACT_EXISTING_DECISION_EXCERPTS_NO_AUTHORITY_CHANGE'
C29_SCOPE = 'SOURCE_BINDING_ONLY_PRESERVE_C28_86_DOMAIN_4_TECHNICAL_SHARED_NO_NEW_AUTHORITY'
C29_GOVERNANCE_REL = Path('00-control/01-governanca/EXEC-MIGRACIO-EQUIVALENCIA-TEMPORAL-CONCILIACIO-2026-10-30-29.md')
C29_GOVERNANCE_SHA256 = '697c4d57297c22069ab32092aa8c63481f0e281784496b7237673aebc0e4b905'
C29_SOURCE_UPDATE_PATHS = {
    '00-control/01-governanca/registre-decisions.md': (
        '3dca6dabc50c3aeb58b4091368f61c5d12b8202b351da7e3e1b37e7ada1c84e2',
        '9a4f47758a7aff48a68ffe72e27afc413d3125f07752e314c0fda59abf661761'),
}
C29_UPDATE_REASON = 'APPEND_EXEC29_PRESERVE_EXACT_EXISTING_DECISION_EXCERPTS_NO_AUTHORITY_CHANGE'
C28_SCOPE = 'SOURCE_BINDING_ONLY_PRESERVE_C27_86_DOMAIN_4_TECHNICAL_SHARED_NO_NEW_AUTHORITY'
C28_GOVERNANCE_REL = Path('00-control/01-governanca/EXEC-MIGRACIO-INTEGRITAT-PAQUET-PREPARAT-2026-10-30-28.md')
C28_GOVERNANCE_SHA256 = '75cbc71606b1e54fc443717f92b2715cb92a9b23f0251be085f30ae4adafa0e0'
C28_SOURCE_UPDATE_PATHS = {
    '00-control/01-governanca/registre-decisions.md': (
        'c970120fafa1ce8003567f364771e05024ee68d5a7917472d933f1c7b8e4c96c',
        '3dca6dabc50c3aeb58b4091368f61c5d12b8202b351da7e3e1b37e7ada1c84e2'),
}
C28_UPDATE_REASON = 'APPEND_EXEC28_PRESERVE_EXACT_EXISTING_DECISION_EXCERPTS_NO_AUTHORITY_CHANGE'
C28_SAFETY_UPDATE_KEYS = {
    'general:guard_interruption': 'interrupted migration',
    'general:uc010_dispatch': 'switch ($migrationFile)',
    'general:first_block_recovery_contract': 'public function firstBlockRecoverySql',
    'file:2026_10_02_000033_allow_usoc_course_change_execution.sql:1': 'USOC predecessor CHECK is missing',
    'file:2026_10_02_000033_allow_usoc_course_change_execution.sql:3': 'public function firstBlockRecoverySql',
    'file:2026_10_04_000001_harden_uc010_version_governance.sql:0': 'ACTIVE unique guard already exists without migration ledger entry',
    'file:2026_10_04_000001_harden_uc010_version_governance.sql:2': 'public function firstBlockRecoverySql',
    'file:2026_10_04_000002_harden_uc010_singleton_state.sql:1': 'NULL to ACTIVE pointer adoption requires material reconciliation',
    'file:2026_10_04_000002_harden_uc010_singleton_state.sql:3': 'public function firstBlockRecoverySql',
    'file:2026_10_08_000002_harden_uc010_single_activation.sql:0': 'Activation unique index already exists without migration ledger entry',
    'file:2026_10_08_000008_add_seed_migration_ledger.sql:0': 'Seed ledger table exists without migration ledger entry',
}
# Closed, named references only. This does not permit a filename-based rebase
# or bless a previously unhashed reference outside the single Gov key below.
C28_FULL_SOURCE_UPDATES = {key: {
    'previous_reference': {
        'path': 'sif/src/Database/Uc010MigrationSafetyGuard.php', 'lines': [1, 697],
        'anchor': anchor, 'expected_source_sha256': '72ac8186f298612687b16f9cad40c2be0450fbf8016a43e2b6944cb3b57c9813'},
    'previous_source_sha256': '72ac8186f298612687b16f9cad40c2be0450fbf8016a43e2b6944cb3b57c9813',
    'previous_source_evidence': {'git_commit': 'b231b004022c9f4733d79882191e079de47852bb',
        'verification_result_sha256': '4f567a2f671def204d0ededc97b1b954cdc34da89aef9436c3e2738a69a026e8'},
    'current_reference': {
        'path': 'sif/src/Database/Uc010MigrationSafetyGuard.php', 'lines': [1, 699],
        'anchor': anchor, 'expected_source_sha256': '81ee6741e0984c918e112d2f375a1867280a66a99e2e2260c0f0830c501cdacd'},
    'current_source_evidence': {'git_commit': '43d38e35dda540f297057eb1ea0f1fffc7ac33ec',
        'git_blob': '7a41ca40ca530dd42641973dd89783066a389e4b'},
    'range_policy': 'EXPLICIT_FULL_CURRENT_FILE',
    'reason': 'EXTERNAL_STRICT_SQLSTATE_TWO_NAMED_GUARDS_ONLY_NO_AUTHORITY_CHANGE',
} for key, anchor in C28_SAFETY_UPDATE_KEYS.items()}
C28_GOV_GUARD_UPDATE_KEY = 'general:governance_prefix_recovery_contract'
C28_FULL_SOURCE_UPDATES[C28_GOV_GUARD_UPDATE_KEY] = {
    'previous_reference': {'path': 'sif/src/Database/Uc010GovernancePrefixRecoveryGuard.php',
        'lines': [1, 706], 'anchor': 'public function assertSelectedExtraTrigger'},
    'previous_source_sha256': 'e620f664c09fa143340088956467cb6799989f94e828ef61c40dd8d3f52d90e4',
    'previous_source_evidence': {'git_commit': 'b231b004022c9f4733d79882191e079de47852bb',
        'verification_result_sha256': '4f567a2f671def204d0ededc97b1b954cdc34da89aef9436c3e2738a69a026e8'},
    'current_reference': {'path': 'sif/src/Database/Uc010GovernancePrefixRecoveryGuard.php',
        'lines': [1, 708], 'anchor': 'public function assertSelectedExtraTrigger',
        'expected_source_sha256': '565059a222d0b090b83d35cdeeb697308d8dcf43946ddc8500e647674964ff0c'},
    'current_source_evidence': {'git_commit': '43d38e35dda540f297057eb1ea0f1fffc7ac33ec',
        'git_blob': 'bb9acf74a4e9d36a0f9ccd54ce2b08980e201fc8'},
    'range_policy': 'EXPLICIT_FULL_CURRENT_FILE',
    'reason': 'EXTERNAL_STRICT_SQLSTATE_TWO_NAMED_GUARDS_ONLY_NO_AUTHORITY_CHANGE',
}
C27_SCOPE = 'SOURCE_BINDING_ONLY_PRESERVE_C26_86_DOMAIN_4_TECHNICAL_SHARED_NO_NEW_AUTHORITY'
C27_GOVERNANCE_REL = Path('00-control/01-governanca/EXEC-MIGRACIO-PREFLIGHT-COMPARTIT-I-REBUT-FINAL-2026-10-30-27.md')
C27_GOVERNANCE_SHA256 = '0120eab7dc7f54c0beba79d1ba5e94acfb1dfb6e9a0c5b4e125000b87c99d6c3'
C27_SOURCE_UPDATE_PATHS = {
    '00-control/01-governanca/registre-decisions.md': (
        '15c1ac2ce0d7821ac470e7ede9480105cf831153f1913e70534bb996ba5137c9',
        'c970120fafa1ce8003567f364771e05024ee68d5a7917472d933f1c7b8e4c96c'),
}
C27_UPDATE_REASON = 'APPEND_EXEC27_PRESERVE_EXACT_EXISTING_DECISION_EXCERPTS_NO_AUTHORITY_CHANGE'
C27_IDENTITY_UPDATE_KEY = 'general:technical_identity_backfill_contract'
C27_IDENTITY_FULL_FILE_UPDATE = {
    'previous_reference': {
        'path': 'sif/src/Database/HistoricalInvoiceIdentityMigrationRecoveryGuard.php',
        'lines': [1, 321], 'anchor': 'public function executionSql'},
    'previous_source_sha256': 'd8716d70c36bae804b6a9ef0b4a9295f0159ac6c6c9defae19e99cbbed4050d4',
    'previous_source_evidence': {
        'git_commit': 'bb411d6b462fff480332adf0ad5e98d2a5ac6f74',
        'verification_result_sha256': '562ba9394aedfebc3b5f60254a68fd79d936646be4118f8e92e949077c5c881f'},
    'current_reference': {
        'path': 'sif/src/Database/HistoricalInvoiceIdentityMigrationRecoveryGuard.php',
        'lines': [1, 324], 'anchor': 'public function executionSql',
        'expected_source_sha256': 'fa8639c6b90319b954226b75e800daefe803e1e5edad2844968b0d3949670f91'},
    'range_policy': 'EXPLICIT_FULL_CURRENT_FILE',
    'reason': 'EXTERNAL_STRICT_SQLSTATE_QUALIFICATION_PIN_ONE_PREVIOUSLY_UNHASHED_IDENTITY_GUARD_NO_AUTHORITY_CHANGE',
}
C26_SCOPE = 'SOURCE_BINDING_ONLY_PRESERVE_C25_86_DOMAIN_4_TECHNICAL_SHARED_NO_NEW_AUTHORITY'
C26_GOVERNANCE_REL = Path('00-control/01-governanca/EXEC-MIGRACIO-PREPARACIO-UC011-UNIFICADA-2026-10-30-26.md')
C26_GOVERNANCE_SHA256 = 'da3fca8f8cad7aae47928421f4b7bd50df006cb8967a93a4187baa209b496bc5'
C26_SOURCE_UPDATE_PATHS = {
    '00-control/01-governanca/registre-decisions.md': (
        '569f3c4e24cd0bb97196110f381ec33148cee1ec06fff7442fe1b3b444fc063e',
        '15c1ac2ce0d7821ac470e7ede9480105cf831153f1913e70534bb996ba5137c9'),
}
C26_UPDATE_REASON = 'APPEND_EXEC26_PRESERVE_EXACT_EXISTING_DECISION_EXCERPTS_NO_AUTHORITY_CHANGE'
C25_SCOPE = 'SOURCE_BINDING_ONLY_PRESERVE_C24_86_DOMAIN_4_TECHNICAL_SHARED_NO_NEW_AUTHORITY'
C25_GOVERNANCE_REL = Path('00-control/01-governanca/EXEC-MIGRACIO-COMPATIBILITAT-TRANSPORT-UC011-2026-10-30-25.md')
C25_GOVERNANCE_SHA256 = '78b2732783e6a358693573379bb290f88e75a62a8dd59f5b36714e6da0f26622'
C25_SOURCE_UPDATE_PATHS = {
    '00-control/01-governanca/registre-decisions.md': (
        '6db36fa39a430ba88202c25968a49e96cc85924ffeec1378280dea6b538f9f82',
        '569f3c4e24cd0bb97196110f381ec33148cee1ec06fff7442fe1b3b444fc063e'),
}
C25_UPDATE_REASON = 'APPEND_EXEC25_PRESERVE_EXACT_EXISTING_DECISION_EXCERPTS_NO_AUTHORITY_CHANGE'
C24_SCOPE = 'SOURCE_BINDING_ONLY_PRESERVE_C23_86_DOMAIN_4_TECHNICAL_SHARED_NO_NEW_AUTHORITY'
C24_GOVERNANCE_REL = Path('00-control/01-governanca/EXEC-MIGRACIO-CONTRACTES-HISTORICS-I-POSTFLIGHT-INTRA-2026-10-30-24.md')
C24_GOVERNANCE_SHA256 = '8fdc8ef4faef7bdfda2a402ef5b4ca57c9d2b97760f3e974dbb2f1c3508bf4df'
C24_SOURCE_UPDATE_PATHS = {
    '00-control/01-governanca/registre-decisions.md': (
        '8b428caae573ceab9b0dd5ffe0d6265011d155e8740cce36c5e0e124104db244',
        '6db36fa39a430ba88202c25968a49e96cc85924ffeec1378280dea6b538f9f82'),
}
C24_UPDATE_REASON = 'APPEND_EXEC24_PRESERVE_EXACT_EXISTING_DECISION_EXCERPTS_NO_AUTHORITY_CHANGE'
C23_DOMAIN_STEPS = {6, 10}
C23_SHARED_STEPS = {25, 32, 43, 88}
C23_SOURCE_OBSERVATION = {
    'reference_commit': 'd43da0a682b12fefea9e505b5ca2bb6f1cb5328e',
    'observed_main': 'f5a6c36573026dafb2991957c5b0c7aef90c75f9',
    'six_source_audit_sha256': '606182a117ac90a4c47efa97485635d61cc831150eb384102f17c769cd247504',
    'uc012_source_audit_sha256': '76b7d6c7842fa9ef57fbaa2dfd700d6e34ea229561fa030926aea2ed39d52bce',
    'remote_pr_metadata_sha256': '164306cd9019191a2011d9b632475e19e801cf6a3872410e7f9043dc32bdc5c0',
    'pr821': {'merged': True, 'merge_commit': '6a68f4aff499b8352dae782f6a2df4bc95f72369'},
    'pr140': {'merged': False, 'historic_conversion_approved': False},
    'pr603': {'merged': True, 'merge_commit': '8d5b188c24ca2fab1bdfd311eea4cf168c14eb3e'},
    'pr633': {'merged': False, 'recovered_by': 681},
    'pr681': {'merged': True, 'merge_commit': 'd5c021bd49ca0753b984f7e4da744be64728af83'},
    'pr1320': {'merged': True, 'merge_commit': 'c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45'},
    'pr1331': {'merged': True, 'merge_commit': '076bb4347e4a77bbe6ba485d1979fa9b9b08c9e5'},
    'issue705_historic_delta_review_is_separate': True,
    'remote_states_are_at_observation_time': True,
    'functional_fiscal_or_activation_approval_granted': False,
}
C23_SOURCE_UPDATE_PATHS = {
    'sif/src/Database/MigrationRunner.php': '3cd8d0df0855933b4ccad8741daa91583726e30f97b4e286873d76766678b800',
    'sif/src/Database/Uc010MigrationSafetyGuard.php': 'cb050846043ac455e84b7c92c7626197ade8defda0f65e775bc2f473c011081f',
    'sif/src/Database/StructureAdditivePrefixGuard.php': 'fade5c83ba9f2b98e5a8e63ce93b3b8502a390fe3bb3898e3a5c0a86bd8f2b94',
    'sif/src/Database/SifUnregisteredDashboardSchemaGuard.php': '6bb78b35b3ec809a5baaf492acb6ed6a7c806a1343f87264900c11ecfbdb602c',
    'sif/src/Database/UsocFundScopeMigrationGuard.php': 'a017ffb43f2084e3a92b3c46b4cdf5463381261ca60df61590e4e5226985a257',
    'sif/src/Database/StructureCheckTransitionGuard.php': '0c0fdcdeb2232f415bbb640c65a66d881f058f3c38cbc13e34e02ebb96cae8e8',
    'sif/src/Database/WebInvoiceRelationOutboxMigrationGuard.php': '6ca92c78b5ffc53dbfbc0d4bea95887c335c2bf08e08e3c6ed34820b87d8fba1',
    '00-control/01-governanca/registre-decisions.md': 'c7ce055f0e2f2e4b7d2a0b76ca5fafee2c66dedd2e3083b9e460d5a7b93abf32',
}
C22_REVIEWED_UNKNOWNS = {
    '2026_10_08_000001_add_debt_claim_case.sql': 6,
    '2026_10_08_000002_add_notification_cancellation.sql': 10,
    '2026_10_11_000001_add_sif_panel_dashboard.sql': 25,
    '2026_10_12_000006_create_enrollment_payment_flow_lock.sql': 32,
    '2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql': 43,
    '2026_10_29_000001_reconcile_existing_dashboard_checks.sql': 88,
}
C22_RUNTIME_EVIDENCE_UPDATES = {
    'runner_full_file': ('sif/src/Database/MigrationRunner.php', '$this->recordCanonicalMigration($record, $name, $file);',
        'b421ab2e20aabdf3fafcba76803a06b9803adfe74b5a562e38eee2649f62f611', 'ORDINARY_CAPACITY_GUARD_PRESERVE_CANONICAL_RUNNER_AND_LEDGER'),
    'uc011_dispatch': ('sif/src/Database/MigrationRunner.php', '2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql',
        'b421ab2e20aabdf3fafcba76803a06b9803adfe74b5a562e38eee2649f62f611', 'ORDINARY_CAPACITY_GUARD_PRESERVE_CANONICAL_RUNNER_AND_LEDGER'),
    'bounded_prefix_executor': ('sif/src/Database/MigrationRunner.php', 'public function migrateStructurePrefix',
        'b421ab2e20aabdf3fafcba76803a06b9803adfe74b5a562e38eee2649f62f611', 'ORDINARY_CAPACITY_GUARD_PRESERVE_CANONICAL_RUNNER_AND_LEDGER'),
    'dashboard_reviewed_profile_binding': ('sif/src/Database/MigrationRunner.php', 'private function structureDashboardProfileBinding',
        'b421ab2e20aabdf3fafcba76803a06b9803adfe74b5a562e38eee2649f62f611', 'ORDINARY_CAPACITY_GUARD_PRESERVE_CANONICAL_RUNNER_AND_LEDGER'),
    'c22_outbox_guard_dispatch': ('sif/src/Database/MigrationRunner.php', 'WebInvoiceRelationOutboxMigrationGuard::handles($name)',
        'b421ab2e20aabdf3fafcba76803a06b9803adfe74b5a562e38eee2649f62f611', 'ORDINARY_CAPACITY_GUARD_PRESERVE_CANONICAL_RUNNER_AND_LEDGER'),
    'capacity_repair_contract': ('sif/src/Database/Uc090ReviewerActionCapacityMigrationGuard.php', 'public function executionSql',
        '466cd2c30e671a7689b9f3178ccd4485335f408a2bdec57c4bee507064164adc', 'ORDINARY_CAPACITY_GUARD_PRESERVE_EXISTING_ACTIONS_AND_AUTHORITY'),
    'baseline_check_reconciliation_contract': ('sif/src/Database/SifBaselineCheckReconciliationGuard.php', 'public function executionStatements',
        '7e34bdab941b1ac06047d9addd2fb423f6dbda8ebb2135931628f99e7a2379c3', 'EXTRACT_SHARED_MANIFEST_PRESERVE_SAME_RUNTIME_RESPONSIBILITY'),
}
CURRENT_PLAN = 'pending_current90.json'
PRIOR_CURRENT_PLAN = 'pending_current.json'
BASELINE_CHECK_EXTENSION = '2026_10_30_000002_reconcile_registered_baseline_checks.sql'
ORIGINAL_BASELINE_SHA256 = 'c71011cdf859077aa965232a55d9999e8e6c08fd62cb87078dd1f1d7869a76f5'
PRIOR_CURRENT89_SHA256 = 'c66df6308dc159dfe1baf1d8147794b1c6e2239829eccf12e1fa5dc6b6af97ea'
PRIOR_NOTES89_SHA256 = 'b77611f44377b2984a3692bd4e301d1ea2dbdd690b74d40a479fb5eb3752a084'
from prepare_pending_migrations import (REVIEWED_EXTENSIONS, C43_REVIEWED_EXTENSIONS,
                                        COEXISTENCE_HOLD_EXTENSION)
FORMAT = 'PRISMA_SIF_EXECUTION_EFFECT_REVIEW_V1'


class Stop(RuntimeError):
    pass


def sha(raw):
    return hashlib.sha256(raw).hexdigest()


def exporter(repo):
    # This is the existing structural inspector, not a second SQL classifier.
    # Treat a comparison checkout as data; do not execute its Python sources.
    path = REPO / STRUCTURE_REL / 'export_structure_sources.py'
    spec = importlib.util.spec_from_file_location('prisma_existing_sif_structure_export', path)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def evidence(repo, ref):
    path = repo / ref['path']
    if path.is_symlink() or not path.is_file() or repo not in path.resolve().parents:
        raise Stop('EVIDENCE_SOURCE_OUTSIDE_CHECKOUT')
    raw = path.read_bytes()
    if ref.get('expected_source_sha256') is not None and sha(raw) != ref['expected_source_sha256']:
        raise Stop('EVIDENCE_SOURCE_BYTES_CHANGED')
    lines = raw.decode('utf8').splitlines()
    start, end = ref['lines']
    if not (1 <= start <= end <= len(lines)):
        raise Stop('EVIDENCE_LINE_RANGE_CHANGED')
    excerpt = '\n'.join(lines[start - 1:end])
    if ref['anchor'] not in excerpt:
        raise Stop('EVIDENCE_ANCHOR_CHANGED')
    return {**ref, 'source_sha256': sha(raw)}


def validate_review_notes_extension(parent, notes):
    """C22 appends documented routes; it cannot relabel C21 or grant authority."""
    extra = {'reviewed_parent_notes', 'routing_audit', 'reviewed_runtime_evidence_updates', 'reviewed_unknowns'}
    if set(notes) != set(parent) | extra:
        raise Stop('C22_REVIEW_NOTE_FIELDS_CHANGED')
    mutable = {'scope', 'evidence', 'owner_routing'}
    if any(notes[key] != value for key, value in parent.items() if key not in mutable):
        raise Stop('C22_PARENT_REVIEW_CONTENT_CHANGED')
    updates = notes['reviewed_runtime_evidence_updates']
    permitted = C22_RUNTIME_EVIDENCE_UPDATES
    if set(updates) != set(permitted):
        raise Stop('C22_RUNTIME_EVIDENCE_UPDATE_NOT_REVIEWED')
    for key, (path, anchor, previous_sha, reason) in permitted.items():
        update, old, new = updates[key], parent_runtime_reference(parent, path, anchor), notes['evidence'][key]
        if (update.get('previous_reference') != old or update.get('current_reference') != new
            or update.get('previous_source_sha256') != previous_sha
            or update.get('reason') != reason
            or new['path'] != path or new['anchor'] != anchor
            or not isinstance(new.get('expected_source_sha256'), str)
            or len(new['expected_source_sha256']) != 64):
            raise Stop('C22_RUNTIME_EVIDENCE_PROVENANCE_CHANGED')
    if (any(notes['evidence'].get(key) != value for key, value in parent['evidence'].items()
            if key not in permitted)
        or notes['owner_routing'][:len(parent['owner_routing'])] != parent['owner_routing']):
        raise Stop('C22_PARENT_EVIDENCE_OR_ROUTING_CHANGED')
    routed = {name for route in parent['owner_routing'] for name in route['migration_files']}
    newly_routed = set()
    for route in notes['owner_routing'][len(parent['owner_routing']):]:
        names = route['migration_files']
        roles = route.get('evidence_roles', {})
        if (not names or len(set(names)) != len(names) or routed.intersection(names)
            or newly_routed.intersection(names)
            or route.get('functional_approval_granted') is not False
            or route.get('execution_authority_granted') is not False
            or not route.get('responsibility') or not route.get('limits')
            or set(roles) != {'governance', 'migration_contract', 'consumer'}
            or any(not keys or not set(keys).issubset(route['evidence']) for keys in roles.values())
            or not set(route['evidence']).issubset(notes['evidence'])):
            raise Stop('C22_ROUTING_EVIDENCE_OR_AUTHORITY_INVALID')
        newly_routed.update(names)
    unknowns = notes['reviewed_unknowns']
    if set(unknowns) != set(C22_REVIEWED_UNKNOWNS):
        raise Stop('C22_REVIEWED_UNKNOWN_SET_CHANGED')
    for name, review in unknowns.items():
        roles = review.get('evidence_roles', {})
        if (name in routed or name in newly_routed
            or review.get('step') != C22_REVIEWED_UNKNOWNS[name]
            or review.get('status') != 'AUDITED_FUNCTIONAL_REVIEW_OWNER_NOT_ACCREDITED'
            or review.get('review_completed') is not True
            or not review.get('technical_review_owner') or not review.get('reason')
            or not review.get('required_action')
            or review.get('functional_approval_granted') is not False
            or review.get('execution_authority_granted') is not False
            or review.get('implementation_absence_inferred') is not False
            or set(roles) != {'governance', 'migration_contract', 'consumer'}
            or any(not keys or not set(keys).issubset(review['evidence']) for keys in roles.values())
            or not set(review['evidence']).issubset(notes['evidence'])):
            raise Stop('C22_REVIEWED_UNKNOWN_EVIDENCE_OR_AUTHORITY_INVALID')
    audit = notes['routing_audit']
    if (audit.get('previous_unknown_files') != 65
        or audit.get('newly_accredited_files') != len(newly_routed)
        or audit.get('remaining_unknown_files') != 65 - len(newly_routed)
        or audit.get('remaining_unknown_files') != len(unknowns)
        or audit.get('all_previous_unknown_files_reviewed') is not True
        or audit.get('not_yet_reviewed_files') != 0
        or audit.get('reviewed_unknown_steps') != sorted(C22_REVIEWED_UNKNOWNS.values())
        or audit.get('semantic_effects_approved') is not False
        or audit.get('application_allowed') is not False):
        raise Stop('C22_ROUTING_AUDIT_COUNTS_OR_AUTHORITY_INVALID')


def parent_runtime_reference(parent, path, anchor):
    refs = list(parent['evidence'].values()) + [ref for item in parent['files'].values()
        for ref in item.get('evidence', [])]
    matches = [ref for ref in refs if ref['path'] == path and ref['anchor'] == anchor]
    if not matches or any(ref != matches[0] for ref in matches):
        raise Stop('C22_PARENT_RUNTIME_REFERENCE_NOT_UNIQUE')
    return matches[0]


def current_runtime_reference(ref, notes):
    # Exact old-reference equality, not automatic range expansion or an alias
    # by filename. Original per-file notes remain unchanged in the new profile.
    for update in notes.get('reviewed_runtime_evidence_updates', {}).values():
        if ref == update['previous_reference']:
            ref = update['current_reference']
            break
    for layer in ('c23_reviewed_source_updates', 'c24_reviewed_source_updates',
                  'c25_reviewed_source_updates', 'c26_reviewed_source_updates', 'c27_reviewed_source_updates',
                  'c28_reviewed_source_updates', 'c29_reviewed_source_updates',
                  'c30_reviewed_source_updates', 'c31_reviewed_source_updates',
                  'c32_reviewed_source_updates', 'c33_reviewed_source_updates', 'c34_reviewed_source_updates', 'c35_reviewed_source_updates', 'c36_reviewed_source_updates', 'c37_reviewed_source_updates',
                  'c38_reviewed_source_updates', 'c39_reviewed_source_updates', 'c40_reviewed_source_updates', 'c41_reviewed_source_updates', 'c43_reviewed_source_updates'):
        for update in notes.get(layer, {}).values():
            if ref == update['previous_reference']:
                ref = update['current_reference']
                break
    return ref


def c22_reference_inventory(parent):
    refs = {'general:' + key: ref for key, ref in parent['evidence'].items()}
    refs.update({'file:' + name + ':' + str(index): current_runtime_reference(ref, parent)
                 for name, item in parent['files'].items()
                 for index, ref in enumerate(item.get('evidence', []))})
    return refs


def validate_c23_delta(parent, delta):
    required = {'format', 'scope', 'reviewed_parent_notes', 'evidence', 'additional_domain_routes',
                'technical_shared_routes', 'reviewed_source_updates', 'classification', 'source_observation'}
    if set(delta) != required or delta['format'] != 'PRISMA_SIF_EXECUTION_REVIEW_DELTA_C23_V1':
        raise Stop('C23_REVIEW_DELTA_FIELDS_CHANGED')
    if delta['reviewed_parent_notes'] != {'path': str(C22_NOTES.relative_to(REPO)),
            'sha256': C22_NOTES_SHA256, 'policy': 'IMMUTABLE_C22_PARENT_SEPARATE_C23_CLASSIFICATION'}:
        raise Stop('C23_PARENT_REVIEW_PROVENANCE_CHANGED')
    if set(delta['evidence']).intersection(parent['evidence']):
        raise Stop('C23_ADDITIONAL_EVIDENCE_REPLACES_PARENT_KEY')
    all_refs = {**parent['evidence'], **delta['evidence']}
    previous = set(parent['reviewed_unknowns'])
    selected = {'DOMAIN': set(), 'TECHNICAL_SHARED': set()}
    for kind, routes in [('DOMAIN', delta['additional_domain_routes']),
                         ('TECHNICAL_SHARED', delta['technical_shared_routes'])]:
        for route in routes:
            names = route.get('migration_files', [])
            roles = route.get('evidence_roles', {})
            route_fields = {'route', 'status', 'routing_classification', 'migration_files', 'evidence',
                'evidence_roles', 'responsibility', 'limits', 'functional_approval_granted', 'execution_authority_granted'}
            if kind == 'TECHNICAL_SHARED':
                route_fields |= {'is_functional_domain_route', 'requires_exclusive_functional_owner'}
            status = ('DOMAIN_SOURCE_REVIEW_ACCREDITED_NOT_FUNCTIONAL_APPROVAL' if kind == 'DOMAIN'
                      else 'SHARED_TECHNICAL_CONTRACT_ACCREDITED_NOT_FUNCTIONAL_ASSIGNMENT')
            if (set(route) != route_fields or route.get('status') != status
                or not names or len(set(names)) != len(names) or not set(names).issubset(previous)
                or set(names).intersection(selected['DOMAIN'] | selected['TECHNICAL_SHARED'])
                or route.get('routing_classification') != kind
                or route.get('functional_approval_granted') is not False
                or route.get('execution_authority_granted') is not False
                or not route.get('responsibility') or not route.get('limits')
                or set(roles) != {'governance', 'migration_contract', 'consumer'}
                or any(not keys or not set(keys).issubset(route.get('evidence', [])) for keys in roles.values())
                or not set(route.get('evidence', [])).issubset(all_refs)
                or (kind == 'TECHNICAL_SHARED' and
                    (route.get('is_functional_domain_route') is not False
                     or route.get('requires_exclusive_functional_owner') is not False))):
                raise Stop('C23_ROUTING_CLASSIFICATION_OR_AUTHORITY_INVALID')
            selected[kind].update(names)
    domain_steps = {parent['reviewed_unknowns'][name]['step'] for name in selected['DOMAIN']}
    shared_steps = {parent['reviewed_unknowns'][name]['step'] for name in selected['TECHNICAL_SHARED']}
    if (selected['DOMAIN'] | selected['TECHNICAL_SHARED'] != previous
        or domain_steps != C23_DOMAIN_STEPS or shared_steps != C23_SHARED_STEPS):
        raise Stop('C23_SIX_SOURCE_CLASSIFICATIONS_CHANGED')
    expected_counts = {'domain_review_routed_files': 86, 'technical_shared_review_routed_files': 4,
        'unreviewed_files': 0, 'unknown_review_routing_files': 0,
        'functional_effect_approvals_granted': 0, 'semantic_effects_approved': False,
        'application_allowed': False, 'ledger_adoption_allowed': False,
        'new_domain_steps': [6, 10], 'technical_shared_steps': [25, 32, 43, 88]}
    if delta['classification'] != expected_counts:
        raise Stop('C23_CLASSIFICATION_COUNTS_OR_APPROVAL_CHANGED')
    if delta['source_observation'] != C23_SOURCE_OBSERVATION:
        raise Stop('C23_SOURCE_OBSERVATION_PROVENANCE_CHANGED')
    parent_refs = c22_reference_inventory(parent)
    expected_updates = {key: ref for key, ref in parent_refs.items() if ref['path'] in C23_SOURCE_UPDATE_PATHS}
    if set(delta['reviewed_source_updates']) != set(expected_updates):
        raise Stop('C23_SOURCE_UPDATE_SET_CHANGED')
    for key, old in expected_updates.items():
        update = delta['reviewed_source_updates'][key]
        new = update.get('current_reference', {})
        if (set(update) != {'previous_reference', 'previous_source_sha256', 'current_reference', 'range_policy', 'reason'}
            or set(new) != {'path', 'lines', 'anchor', 'expected_source_sha256'}
            or update.get('previous_reference') != old
            or update.get('previous_source_sha256') != C23_SOURCE_UPDATE_PATHS[old['path']]
            or new.get('path') != old['path'] or new.get('anchor') != old['anchor']
            or not isinstance(new.get('expected_source_sha256'), str)
            or len(new['expected_source_sha256']) != 64
            or update.get('range_policy') not in {'EXPLICIT_FULL_CURRENT_FILE', 'PRESERVE_EXACT_LINES'}
            or (update['range_policy'] == 'PRESERVE_EXACT_LINES' and new.get('lines') != old['lines'])
            or not update.get('reason')):
            raise Stop('C23_SOURCE_UPDATE_PROVENANCE_CHANGED')


def expand_c23_notes(parent, delta):
    validate_c23_delta(parent, delta)
    notes = copy.deepcopy(parent)
    notes['scope'] = delta['scope']
    notes['evidence'].update(copy.deepcopy(delta['evidence']))
    for key, update in delta['reviewed_source_updates'].items():
        if key.startswith('general:'):
            notes['evidence'][key[len('general:'):]] = copy.deepcopy(update['current_reference'])
    notes['owner_routing'] += copy.deepcopy(delta['additional_domain_routes'])
    notes['technical_shared_routing'] = copy.deepcopy(delta['technical_shared_routes'])
    notes['c23_reviewed_source_updates'] = copy.deepcopy(delta['reviewed_source_updates'])
    notes['historical_c22_reviewed_unknowns'] = copy.deepcopy(parent['reviewed_unknowns'])
    notes['reviewed_unknowns'] = {}
    notes['c23_review'] = {key: copy.deepcopy(delta[key]) for key in
        ('reviewed_parent_notes', 'classification', 'source_observation')}
    return notes


def validate_source_binding_delta(parent, delta, *, edition, parent_edition,
                                 parent_notes, parent_sha, scope, governance,
                                 governance_sha, governance_lines, paths, reason):
    """Shared closed binding validator; each version supplies exact provenance."""
    prefix = 'C' + str(edition)
    fields = {'format', 'scope', 'reviewed_parent_notes', 'preserved_structural_snapshot',
              'evidence', 'reviewed_source_updates', 'classification_inherited', 'authority'}
    if (set(delta) != fields
        or delta['format'] != 'PRISMA_SIF_EXECUTION_SOURCE_BINDING_DELTA_' + prefix + '_V1'
        or delta['scope'] != scope):
        raise Stop(prefix + '_BINDING_DELTA_FIELDS_OR_SCOPE_CHANGED')
    if delta['reviewed_parent_notes'] != {
            'path': str(parent_notes.relative_to(REPO)), 'sha256': parent_sha,
            'policy': 'IMMUTABLE_C' + str(parent_edition) + '_NOTES_BINDINGS_ONLY_NO_ROUTING_CHANGE'}:
        raise Stop(prefix + '_PARENT_REVIEW_PROVENANCE_CHANGED')
    if delta['preserved_structural_snapshot'] != {
            'path': str(C23_MATRIX_REL), 'sha256': C23_MATRIX_SHA256,
            'policy': 'UNCHANGED_148_SQL_AND_90_FILE_SEMANTICS_NOT_CURRENT_BINDING_PROOF'}:
        raise Stop(prefix + '_STRUCTURAL_SNAPSHOT_PROVENANCE_CHANGED')
    if delta['classification_inherited'] != parent['c23_review']['classification']:
        raise Stop(prefix + '_INHERITED_CLASSIFICATION_CHANGED')
    if delta['authority'] != {
            'new_functional_routes': 0, 'source_observation_changed': False,
            'sql_source_changes': 0, 'semantic_effects_approved': False,
            'application_allowed': False, 'ledger_adoption_allowed': False}:
        raise Stop(prefix + '_AUTHORITY_OR_SOURCE_SCOPE_CHANGED')
    annex = delta['evidence']
    key = 'c' + str(edition) + '_governance_source_binding'
    if (set(annex) != {key}
        or set(annex).intersection(parent['evidence'])):
        raise Stop(prefix + '_ANNEX_SET_CHANGED')
    ref = annex[key]
    if (set(ref) != {'path', 'lines', 'anchor', 'expected_source_sha256'}
        or ref['path'] != str(governance)
        or ref['lines'] != [1, governance_lines]
        or ref['anchor'] != '# ' + governance.stem
        or ref['expected_source_sha256'] != governance_sha):
        raise Stop(prefix + '_GOVERNANCE_ANNEX_CHANGED')
    parent_refs = c22_reference_inventory(parent)
    expected = {key: ref for key, ref in parent_refs.items() if ref['path'] in paths}
    if set(delta['reviewed_source_updates']) != set(expected):
        raise Stop(prefix + '_SOURCE_UPDATE_SET_CHANGED')
    for key, old in expected.items():
        update = delta['reviewed_source_updates'][key]
        previous_sha, current_sha = paths[old['path']]
        if (set(update) != {'previous_reference', 'previous_source_sha256',
                           'current_reference', 'range_policy', 'reason'}
            or old.get('expected_source_sha256') != previous_sha
            or update['previous_reference'] != old
            or update['previous_source_sha256'] != previous_sha
            or update['current_reference'] != {**old, 'expected_source_sha256': current_sha}
            or update['range_policy'] != 'PRESERVE_EXACT_LINES'
            or update['reason'] != reason):
            raise Stop(prefix + '_SOURCE_UPDATE_PROVENANCE_CHANGED')


def validate_c24_delta(parent, delta):
    validate_source_binding_delta(parent, delta, edition=24, parent_edition=23,
        parent_notes=C23_NOTES, parent_sha=C23_NOTES_SHA256, scope=C24_SCOPE,
        governance=C24_GOVERNANCE_REL, governance_sha=C24_GOVERNANCE_SHA256,
        governance_lines=78, paths=C24_SOURCE_UPDATE_PATHS, reason=C24_UPDATE_REASON)


def validate_c25_delta(parent, delta):
    validate_source_binding_delta(parent, delta, edition=25, parent_edition=24,
        parent_notes=C24_NOTES, parent_sha=C24_NOTES_SHA256, scope=C25_SCOPE,
        governance=C25_GOVERNANCE_REL, governance_sha=C25_GOVERNANCE_SHA256,
        governance_lines=79, paths=C25_SOURCE_UPDATE_PATHS, reason=C25_UPDATE_REASON)


def validate_c26_delta(parent, delta):
    validate_source_binding_delta(parent, delta, edition=26, parent_edition=25,
        parent_notes=C25_NOTES, parent_sha=C25_NOTES_SHA256, scope=C26_SCOPE,
        governance=C26_GOVERNANCE_REL, governance_sha=C26_GOVERNANCE_SHA256,
        governance_lines=73, paths=C26_SOURCE_UPDATE_PATHS, reason=C26_UPDATE_REASON)


def validate_c27_delta(parent, delta):
    # This single old reference had no expected SHA. Its exact old bytes are
    # accredited by Git bb411 and retained R1, not inferred from its pathname.
    # Keep the shared validator strict for every other reference and edition.
    closed = copy.deepcopy(delta)
    updates = closed.get('reviewed_source_updates', {})
    identity = updates.pop(C27_IDENTITY_UPDATE_KEY, None)
    old = c22_reference_inventory(parent).get(C27_IDENTITY_UPDATE_KEY)
    if (identity != C27_IDENTITY_FULL_FILE_UPDATE
        or old != C27_IDENTITY_FULL_FILE_UPDATE['previous_reference']):
        raise Stop('C27_CLOSED_IDENTITY_SOURCE_UPDATE_CHANGED')
    validate_source_binding_delta(parent, closed, edition=27, parent_edition=26,
        parent_notes=C26_NOTES, parent_sha=C26_NOTES_SHA256, scope=C27_SCOPE,
        governance=C27_GOVERNANCE_REL, governance_sha=C27_GOVERNANCE_SHA256,
        governance_lines=125, paths=C27_SOURCE_UPDATE_PATHS, reason=C27_UPDATE_REASON)


def validate_c28_delta(parent, delta):
    closed = copy.deepcopy(delta)
    updates = closed.get('reviewed_source_updates', {})
    inventory = c22_reference_inventory(parent)
    for key, exact in C28_FULL_SOURCE_UPDATES.items():
        if updates.pop(key, None) != exact or inventory.get(key) != exact['previous_reference']:
            raise Stop('C28_CLOSED_GIT_PROVEN_SOURCE_UPDATE_CHANGED')
    validate_source_binding_delta(parent, closed, edition=28, parent_edition=27,
        parent_notes=C27_NOTES, parent_sha=C27_NOTES_SHA256, scope=C28_SCOPE,
        governance=C28_GOVERNANCE_REL, governance_sha=C28_GOVERNANCE_SHA256,
        governance_lines=109, paths=C28_SOURCE_UPDATE_PATHS, reason=C28_UPDATE_REASON)


def validate_c29_delta(parent, delta):
    validate_source_binding_delta(parent, delta, edition=29, parent_edition=28,
        parent_notes=C28_NOTES, parent_sha=C28_NOTES_SHA256, scope=C29_SCOPE,
        governance=C29_GOVERNANCE_REL, governance_sha=C29_GOVERNANCE_SHA256,
        governance_lines=80, paths=C29_SOURCE_UPDATE_PATHS, reason=C29_UPDATE_REASON)


def validate_c30_delta(parent, delta):
    validate_source_binding_delta(parent, delta, edition=30, parent_edition=29,
        parent_notes=C29_NOTES, parent_sha=C29_NOTES_SHA256, scope=C30_SCOPE,
        governance=C30_GOVERNANCE_REL, governance_sha=C30_GOVERNANCE_SHA256,
        governance_lines=85, paths=C30_SOURCE_UPDATE_PATHS, reason=C30_UPDATE_REASON)


def expand_c24_notes(parent, delta):
    validate_c24_delta(parent, delta)
    notes = copy.deepcopy(parent)
    notes['scope'] = delta['scope']
    notes['evidence'].update(copy.deepcopy(delta['evidence']))
    for key, update in delta['reviewed_source_updates'].items():
        if key.startswith('general:'):
            notes['evidence'][key[len('general:'):]] = copy.deepcopy(update['current_reference'])
    notes['c24_reviewed_source_updates'] = copy.deepcopy(delta['reviewed_source_updates'])
    notes['c24_review'] = {key: copy.deepcopy(delta[key]) for key in
        ('reviewed_parent_notes', 'preserved_structural_snapshot', 'classification_inherited', 'authority')}
    return notes


def expand_c25_notes(parent, delta):
    validate_c25_delta(parent, delta)
    notes = copy.deepcopy(parent)
    notes['scope'] = delta['scope']
    notes['evidence'].update(copy.deepcopy(delta['evidence']))
    for key, update in delta['reviewed_source_updates'].items():
        if key.startswith('general:'):
            notes['evidence'][key[len('general:'):]] = copy.deepcopy(update['current_reference'])
    notes['c25_reviewed_source_updates'] = copy.deepcopy(delta['reviewed_source_updates'])
    notes['c25_review'] = {key: copy.deepcopy(delta[key]) for key in
        ('reviewed_parent_notes', 'preserved_structural_snapshot', 'classification_inherited', 'authority')}
    return notes


def expand_c26_notes(parent, delta):
    validate_c26_delta(parent, delta)
    notes = copy.deepcopy(parent)
    notes['scope'] = delta['scope']
    notes['evidence'].update(copy.deepcopy(delta['evidence']))
    for key, update in delta['reviewed_source_updates'].items():
        if key.startswith('general:'):
            notes['evidence'][key[len('general:'):]] = copy.deepcopy(update['current_reference'])
    notes['c26_reviewed_source_updates'] = copy.deepcopy(delta['reviewed_source_updates'])
    notes['c26_review'] = {key: copy.deepcopy(delta[key]) for key in
        ('reviewed_parent_notes', 'preserved_structural_snapshot', 'classification_inherited', 'authority')}
    return notes


def expand_c27_notes(parent, delta):
    validate_c27_delta(parent, delta)
    notes = copy.deepcopy(parent)
    notes['scope'] = delta['scope']
    notes['evidence'].update(copy.deepcopy(delta['evidence']))
    for key, update in delta['reviewed_source_updates'].items():
        if key.startswith('general:'):
            notes['evidence'][key[len('general:'):]] = copy.deepcopy(update['current_reference'])
    notes['c27_reviewed_source_updates'] = copy.deepcopy(delta['reviewed_source_updates'])
    notes['c27_review'] = {key: copy.deepcopy(delta[key]) for key in
        ('reviewed_parent_notes', 'preserved_structural_snapshot', 'classification_inherited', 'authority')}
    return notes


def expand_c28_notes(parent, delta):
    validate_c28_delta(parent, delta)
    notes = copy.deepcopy(parent)
    notes['scope'] = delta['scope']
    notes['evidence'].update(copy.deepcopy(delta['evidence']))
    for key, update in delta['reviewed_source_updates'].items():
        if key.startswith('general:'):
            notes['evidence'][key[len('general:'):]] = copy.deepcopy(update['current_reference'])
    notes['c28_reviewed_source_updates'] = copy.deepcopy(delta['reviewed_source_updates'])
    notes['c28_review'] = {key: copy.deepcopy(delta[key]) for key in
        ('reviewed_parent_notes', 'preserved_structural_snapshot', 'classification_inherited', 'authority')}
    return notes


def expand_c29_notes(parent, delta):
    validate_c29_delta(parent, delta)
    notes = copy.deepcopy(parent)
    notes['scope'] = delta['scope']
    notes['evidence'].update(copy.deepcopy(delta['evidence']))
    for key, update in delta['reviewed_source_updates'].items():
        if key.startswith('general:'):
            notes['evidence'][key[len('general:'):]] = copy.deepcopy(update['current_reference'])
    notes['c29_reviewed_source_updates'] = copy.deepcopy(delta['reviewed_source_updates'])
    notes['c29_review'] = {key: copy.deepcopy(delta[key]) for key in
        ('reviewed_parent_notes', 'preserved_structural_snapshot', 'classification_inherited', 'authority')}
    return notes


def expand_c30_notes(parent, delta):
    validate_c30_delta(parent, delta)
    notes = copy.deepcopy(parent)
    notes['scope'] = delta['scope']
    notes['evidence'].update(copy.deepcopy(delta['evidence']))
    for key, update in delta['reviewed_source_updates'].items():
        if key.startswith('general:'):
            notes['evidence'][key[len('general:'):]] = copy.deepcopy(update['current_reference'])
    notes['c30_reviewed_source_updates'] = copy.deepcopy(delta['reviewed_source_updates'])
    notes['c30_review'] = {key: copy.deepcopy(delta[key]) for key in
        ('reviewed_parent_notes', 'preserved_structural_snapshot', 'classification_inherited', 'authority')}
    return notes


def load_c24_parent(repo):
    # Historical C23 bindings are read as data before the closed C24 rebase.
    # Validating their old registry SHA against C24 bytes first would reject
    # the exact append this descendant explicitly reviews. compose validates
    # every effective reference after this transformation, without a bypass.
    c22_path, c22_raw, c22 = load_review_notes(repo, 'current90-c22')
    if sha(c22_raw) != C22_NOTES_SHA256 or sha((repo / C22_MATRIX_REL).read_bytes()) != C22_MATRIX_SHA256:
        raise Stop('PUBLISHED_C22_REVIEW_NOT_PRESERVED')
    c23_raw = (repo / C23_NOTES.relative_to(REPO)).read_bytes()
    if sha(c23_raw) != C23_NOTES_SHA256 or sha((repo / C23_MATRIX_REL).read_bytes()) != C23_MATRIX_SHA256:
        raise Stop('PUBLISHED_C23_REVIEW_NOT_PRESERVED')
    return expand_c23_notes(c22, json.loads(c23_raw))


def load_review_notes(repo, review_profile):
    if review_profile == C43_REVIEW_PROFILE:
        path = repo / C43_NOTES.relative_to(REPO)
        raw = path.read_bytes()
        delta = json.loads(raw)
        if delta != json.loads(C43_NOTES.read_bytes()):
            raise Stop('COMPARISON_C43_REVIEW_NOTES_NOT_REVIEWED')
        parent_raw = (repo / C41_NOTES.relative_to(REPO)).read_bytes()
        if sha(parent_raw) != C41_NOTES_SHA256:
            raise Stop('PUBLISHED_C41_REVIEW_NOT_PRESERVED')
        parent = expand_c41_notes(load_c41_parent(repo), json.loads(parent_raw))
        notes = expand_c43_notes(parent, delta)
        for update in delta['reviewed_source_updates'].values():
            evidence(repo, update['current_reference'])
        for ref in delta['evidence'].values():
            evidence(repo, ref)
        return path, raw, notes
    profiles = {'current90': NOTES, 'current90-c22': C22_NOTES,
                'current90-c23': C23_NOTES, 'current90-c24': C24_NOTES,
                'current90-c25': C25_NOTES, 'current90-c26': C26_NOTES, 'current90-c27': C27_NOTES,
                'current90-c28': C28_NOTES, 'current90-c29': C29_NOTES,
                'current90-c30': C30_NOTES, 'current90-c31': C31_NOTES, 'current90-c32': C32_NOTES, 'current90-c33': C33_NOTES, 'current90-c34': C34_NOTES, 'current90-c35': C35_NOTES, 'current90-c36': C36_NOTES, 'current90-c37': C37_NOTES, 'current90-c38': C38_NOTES, 'current90-c39': C39_NOTES, 'current90-c40': C40_NOTES, 'current90-c41': C41_NOTES}
    if review_profile not in profiles:
        raise Stop('UNKNOWN_REVIEW_PROFILE')
    local = profiles[review_profile]
    path = repo / local.relative_to(REPO)
    raw = path.read_bytes()
    notes = json.loads(raw)
    if notes != json.loads(local.read_text()):
        raise Stop('COMPARISON_REVIEW_NOTES_NOT_REVIEWED')
    if review_profile == 'current90-c41':
        effective = expand_c41_notes(load_c41_parent(repo), notes)
        for update in notes['reviewed_source_updates'].values():
            evidence(repo, update['current_reference'])
        for ref in notes['evidence'].values():
            evidence(repo, ref)
        return path, raw, effective
    if review_profile == 'current90-c40':
        effective = expand_c40_notes(load_c40_parent(repo), notes)
        for update in notes['reviewed_source_updates'].values():
            evidence(repo, update['current_reference'])
        for ref in notes['evidence'].values():
            evidence(repo, ref)
        return path, raw, effective
    if review_profile == 'current90-c39':
        effective = expand_c39_notes(load_c39_parent(repo), notes)
        for update in notes['reviewed_source_updates'].values():
            evidence(repo, update['current_reference'])
        for ref in notes['evidence'].values():
            evidence(repo, ref)
        return path, raw, effective
    if review_profile == 'current90-c38':
        effective = expand_c38_notes(load_c38_parent(repo), notes)
        for update in notes['reviewed_source_updates'].values():
            evidence(repo, update['current_reference'])
        for ref in notes['evidence'].values():
            evidence(repo, ref)
        return path, raw, effective
    if review_profile == 'current90-c37':
        effective = expand_c37_notes(load_c37_parent(repo), notes)
        for update in notes['reviewed_source_updates'].values():
            evidence(repo, update['current_reference'])
        for ref in notes['evidence'].values():
            evidence(repo, ref)
        return path, raw, effective
    if review_profile == 'current90-c36':
        effective = expand_c36_notes(load_c36_parent(repo), notes)
        for update in notes['reviewed_source_updates'].values():
            evidence(repo, update['current_reference'])
        for ref in notes['evidence'].values():
            evidence(repo, ref)
        return path, raw, effective
    if review_profile == 'current90-c35':
        effective = expand_c35_notes(load_c35_parent(repo), notes)
        for update in notes['reviewed_source_updates'].values():
            evidence(repo, update['current_reference'])
        for ref in notes['evidence'].values():
            evidence(repo, ref)
        return path, raw, effective
    if review_profile == 'current90-c34':
        effective = expand_c34_notes(load_c34_parent(repo), notes)
        for update in notes['reviewed_source_updates'].values():
            evidence(repo, update['current_reference'])
        for ref in notes['evidence'].values():
            evidence(repo, ref)
        return path, raw, effective
    if review_profile == 'current90-c33':
        effective = expand_c33_notes(load_c33_parent(repo), notes)
        for update in notes['reviewed_source_updates'].values():
            evidence(repo, update['current_reference'])
        for ref in notes['evidence'].values():
            evidence(repo, ref)
        return path, raw, effective
    if review_profile == 'current90-c32':
        effective = expand_c32_notes(load_c32_parent(repo), notes)
        for update in notes['reviewed_source_updates'].values():
            evidence(repo, update['current_reference'])
        for ref in notes['evidence'].values():
            evidence(repo, ref)
        return path, raw, effective
    if review_profile == 'current90-c31':
        effective = expand_c31_notes(load_c31_parent(repo), notes)
        for update in notes['reviewed_source_updates'].values():
            evidence(repo, update['current_reference'])
        for ref in notes['evidence'].values():
            evidence(repo, ref)
        return path, raw, effective
    if review_profile == 'current90-c30':
        effective = expand_c30_notes(load_c30_parent(repo), notes)
        for update in notes['reviewed_source_updates'].values():
            evidence(repo, update['current_reference'])
        for ref in notes['evidence'].values():
            evidence(repo, ref)
        return path, raw, effective
    if review_profile == 'current90-c29':
        effective = expand_c29_notes(load_c29_parent(repo), notes)
        for update in notes['reviewed_source_updates'].values():
            evidence(repo, update['current_reference'])
        for ref in notes['evidence'].values():
            evidence(repo, ref)
        return path, raw, effective
    if review_profile == 'current90-c28':
        effective = expand_c28_notes(load_c28_parent(repo), notes)
        for update in notes['reviewed_source_updates'].values():
            ref = update['current_reference']
            evidence(repo, ref)
            if update['range_policy'] == 'EXPLICIT_FULL_CURRENT_FILE':
                if ref['lines'] != [1, len((repo / ref['path']).read_text().splitlines())]:
                    raise Stop('C28_EXPLICIT_FULL_FILE_RANGE_CHANGED')
        for ref in notes['evidence'].values():
            evidence(repo, ref)
        return path, raw, effective
    if review_profile == 'current90-c27':
        effective = expand_c27_notes(load_c27_parent(repo), notes)
        for update in notes['reviewed_source_updates'].values():
            ref = update['current_reference']
            evidence(repo, ref)
            if update['range_policy'] == 'EXPLICIT_FULL_CURRENT_FILE':
                if ref['lines'] != [1, len((repo / ref['path']).read_text().splitlines())]:
                    raise Stop('C27_EXPLICIT_FULL_FILE_RANGE_CHANGED')
        for ref in notes['evidence'].values():
            evidence(repo, ref)
        return path, raw, effective
    if review_profile == 'current90-c26':
        effective = expand_c26_notes(load_c26_parent(repo), notes)
        for update in notes['reviewed_source_updates'].values():
            evidence(repo, update['current_reference'])
        for ref in notes['evidence'].values():
            evidence(repo, ref)
        return path, raw, effective
    if review_profile == 'current90-c25':
        effective = expand_c25_notes(load_c25_parent(repo), notes)
        for update in notes['reviewed_source_updates'].values():
            evidence(repo, update['current_reference'])
        for ref in notes['evidence'].values():
            evidence(repo, ref)
        return path, raw, effective
    if review_profile == 'current90-c24':
        effective = expand_c24_notes(load_c24_parent(repo), notes)
        for update in notes['reviewed_source_updates'].values():
            evidence(repo, update['current_reference'])
        for ref in notes['evidence'].values():
            evidence(repo, ref)
        return path, raw, effective
    if review_profile in ('current90-c22', 'current90-c23'):
        if review_profile == 'current90-c23':
            c22_path, c22_raw, c22 = load_review_notes(repo, 'current90-c22')
            if sha(c22_raw) != C22_NOTES_SHA256:
                raise Stop('PUBLISHED_C22_REVIEW_NOTES_NOT_PRESERVED')
            matrix_raw = (repo / C22_MATRIX_REL).read_bytes()
            if sha(matrix_raw) != C22_MATRIX_SHA256:
                raise Stop('PUBLISHED_C22_REVIEW_MATRIX_NOT_PRESERVED')
            effective = expand_c23_notes(c22, notes)
            for update in notes['reviewed_source_updates'].values():
                ref = update['current_reference']
                evidence(repo, ref)
                if update['range_policy'] == 'EXPLICIT_FULL_CURRENT_FILE':
                    if ref['lines'] != [1, len((repo / ref['path']).read_text().splitlines())]:
                        raise Stop('C23_EXPLICIT_FULL_FILE_RANGE_CHANGED')
            return path, raw, effective
        parent_raw = (repo / NOTES.relative_to(REPO)).read_bytes()
        if sha(parent_raw) != CURRENT90_NOTES_SHA256:
            raise Stop('PUBLISHED_CURRENT90_REVIEW_NOTES_NOT_PRESERVED')
        if notes.get('reviewed_parent_notes') != {
            'path': str(NOTES.relative_to(REPO)), 'sha256': CURRENT90_NOTES_SHA256,
            'policy': 'PRESERVED_BYTES_APPEND_ONLY_ROUTING_EVIDENCE_NO_AUTHORITY_CHANGE'}:
            raise Stop('C22_PARENT_REVIEW_PROVENANCE_CHANGED')
        validate_review_notes_extension(json.loads(parent_raw), notes)
    return path, raw, notes


def load_c25_parent(repo):
    # Preserve the exact historical C24 delta as data; the descendant checks
    # all effective source bytes after applying its four closed replacements.
    parent = load_c24_parent(repo)
    raw = (repo / C24_NOTES.relative_to(REPO)).read_bytes()
    if sha(raw) != C24_NOTES_SHA256:
        raise Stop('PUBLISHED_C24_REVIEW_NOT_PRESERVED')
    return expand_c24_notes(parent, json.loads(raw))


def load_c26_parent(repo):
    parent = load_c25_parent(repo)
    raw = (repo / C25_NOTES.relative_to(REPO)).read_bytes()
    if sha(raw) != C25_NOTES_SHA256:
        raise Stop('PUBLISHED_C25_REVIEW_NOT_PRESERVED')
    return expand_c25_notes(parent, json.loads(raw))


def load_c27_parent(repo):
    parent = load_c26_parent(repo)
    raw = (repo / C26_NOTES.relative_to(REPO)).read_bytes()
    if sha(raw) != C26_NOTES_SHA256:
        raise Stop('PUBLISHED_C26_REVIEW_NOT_PRESERVED')
    return expand_c26_notes(parent, json.loads(raw))


def load_c28_parent(repo):
    parent = load_c27_parent(repo)
    raw = (repo / C27_NOTES.relative_to(REPO)).read_bytes()
    if sha(raw) != C27_NOTES_SHA256:
        raise Stop('PUBLISHED_C27_REVIEW_NOT_PRESERVED')
    return expand_c27_notes(parent, json.loads(raw))


def load_c29_parent(repo):
    # C28 remains immutable data; validate all effective bytes after the four
    # closed registry replacements, without loading an obsolete source profile.
    parent = load_c28_parent(repo)
    raw = (repo / C28_NOTES.relative_to(REPO)).read_bytes()
    if sha(raw) != C28_NOTES_SHA256:
        raise Stop('PUBLISHED_C28_REVIEW_NOT_PRESERVED')
    return expand_c28_notes(parent, json.loads(raw))


def load_c30_parent(repo):
    # C29 remains immutable data. All effective references are checked after
    # applying this profile's exact four registry replacements.
    parent = load_c29_parent(repo)
    raw = (repo / C29_NOTES.relative_to(REPO)).read_bytes()
    if sha(raw) != C29_NOTES_SHA256:
        raise Stop('PUBLISHED_C29_REVIEW_NOT_PRESERVED')
    return expand_c29_notes(parent, json.loads(raw))


def validate_c31_delta(parent, delta):
    validate_source_binding_delta(parent, delta, edition=31, parent_edition=30,
        parent_notes=C30_NOTES, parent_sha=C30_NOTES_SHA256, scope=C31_SCOPE,
        governance=C31_GOVERNANCE_REL, governance_sha=C31_GOVERNANCE_SHA256,
        governance_lines=89, paths=C31_SOURCE_UPDATE_PATHS, reason=C31_UPDATE_REASON)

def expand_c31_notes(parent, delta):
    validate_c31_delta(parent, delta)
    notes = copy.deepcopy(parent)
    notes['scope'] = delta['scope']
    notes['evidence'].update(copy.deepcopy(delta['evidence']))
    for key, update in delta['reviewed_source_updates'].items():
        if key.startswith('general:'):
            notes['evidence'][key[len('general:'):]] = copy.deepcopy(update['current_reference'])
    notes['c31_reviewed_source_updates'] = copy.deepcopy(delta['reviewed_source_updates'])
    notes['c31_review'] = {key: copy.deepcopy(delta[key]) for key in
        ('reviewed_parent_notes', 'preserved_structural_snapshot', 'classification_inherited', 'authority')}
    return notes

def load_c31_parent(repo):
    # C30 remains immutable data. All effective references are checked after
    # applying this profile's exact four registry replacements.
    parent = load_c30_parent(repo)
    raw = (repo / C30_NOTES.relative_to(REPO)).read_bytes()
    if sha(raw) != C30_NOTES_SHA256:
        raise Stop('PUBLISHED_C30_REVIEW_NOT_PRESERVED')
    return expand_c30_notes(parent, json.loads(raw))

def validate_c32_delta(parent, delta):
    validate_source_binding_delta(parent, delta, edition=32, parent_edition=31,
        parent_notes=C31_NOTES, parent_sha=C31_NOTES_SHA256, scope=C32_SCOPE,
        governance=C32_GOVERNANCE_REL, governance_sha=C32_GOVERNANCE_SHA256,
        governance_lines=C32_GOVERNANCE_LINES, paths=C32_SOURCE_UPDATE_PATHS, reason=C32_UPDATE_REASON)


def expand_c32_notes(parent, delta):
    validate_c32_delta(parent, delta)
    notes = copy.deepcopy(parent)
    notes['scope'] = delta['scope']
    notes['evidence'].update(copy.deepcopy(delta['evidence']))
    for key, update in delta['reviewed_source_updates'].items():
        if key.startswith('general:'):
            notes['evidence'][key[len('general:'):]] = copy.deepcopy(update['current_reference'])
    notes['c32_reviewed_source_updates'] = copy.deepcopy(delta['reviewed_source_updates'])
    notes['c32_review'] = {key: copy.deepcopy(delta[key]) for key in
        ('reviewed_parent_notes', 'preserved_structural_snapshot', 'classification_inherited', 'authority')}
    return notes


def load_c32_parent(repo):
    # C31 remains immutable data. Current evidence is checked only after this
    # descendant's four closed registry replacements, without a hash bypass.
    parent = load_c31_parent(repo)
    raw = (repo / C31_NOTES.relative_to(REPO)).read_bytes()
    if sha(raw) != C31_NOTES_SHA256:
        raise Stop('PUBLISHED_C31_REVIEW_NOT_PRESERVED')
    return expand_c31_notes(parent, json.loads(raw))


def validate_c33_delta(parent, delta):
    validate_source_binding_delta(parent, delta, edition=33, parent_edition=32,
        parent_notes=C32_NOTES, parent_sha=C32_NOTES_SHA256, scope=C33_SCOPE,
        governance=C33_GOVERNANCE_REL, governance_sha=C33_GOVERNANCE_SHA256,
        governance_lines=C33_GOVERNANCE_LINES, paths=C33_SOURCE_UPDATE_PATHS, reason=C33_UPDATE_REASON)


def expand_c33_notes(parent, delta):
    validate_c33_delta(parent, delta)
    notes = copy.deepcopy(parent)
    notes['scope'] = delta['scope']
    notes['evidence'].update(copy.deepcopy(delta['evidence']))
    for key, update in delta['reviewed_source_updates'].items():
        if key.startswith('general:'):
            notes['evidence'][key[len('general:'):]] = copy.deepcopy(update['current_reference'])
    notes['c33_reviewed_source_updates'] = copy.deepcopy(delta['reviewed_source_updates'])
    notes['c33_review'] = {key: copy.deepcopy(delta[key]) for key in
        ('reviewed_parent_notes', 'preserved_structural_snapshot', 'classification_inherited', 'authority')}
    return notes


def load_c33_parent(repo):
    # C32 remains immutable data. Current evidence is checked only after this
    # descendant's four closed registry replacements, without a hash bypass.
    parent = load_c32_parent(repo)
    raw = (repo / C32_NOTES.relative_to(REPO)).read_bytes()
    if sha(raw) != C32_NOTES_SHA256:
        raise Stop('PUBLISHED_C32_REVIEW_NOT_PRESERVED')
    return expand_c32_notes(parent, json.loads(raw))


def validate_c34_delta(parent, delta):
    validate_source_binding_delta(parent, delta, edition=34, parent_edition=33,
        parent_notes=C33_NOTES, parent_sha=C33_NOTES_SHA256, scope=C34_SCOPE,
        governance=C34_GOVERNANCE_REL, governance_sha=C34_GOVERNANCE_SHA256,
        governance_lines=C34_GOVERNANCE_LINES, paths=C34_SOURCE_UPDATE_PATHS, reason=C34_UPDATE_REASON)


def expand_c34_notes(parent, delta):
    validate_c34_delta(parent, delta)
    notes = copy.deepcopy(parent)
    notes['scope'] = delta['scope']
    notes['evidence'].update(copy.deepcopy(delta['evidence']))
    for key, update in delta['reviewed_source_updates'].items():
        if key.startswith('general:'):
            notes['evidence'][key[len('general:'):]] = copy.deepcopy(update['current_reference'])
    notes['c34_reviewed_source_updates'] = copy.deepcopy(delta['reviewed_source_updates'])
    notes['c34_review'] = {key: copy.deepcopy(delta[key]) for key in
        ('reviewed_parent_notes', 'preserved_structural_snapshot', 'classification_inherited', 'authority')}
    return notes


def load_c34_parent(repo):
    # C33 remains immutable data. Current evidence is checked only after this
    # descendant's four closed registry replacements, without a hash bypass.
    parent = load_c33_parent(repo)
    raw = (repo / C33_NOTES.relative_to(REPO)).read_bytes()
    if sha(raw) != C33_NOTES_SHA256:
        raise Stop('PUBLISHED_C33_REVIEW_NOT_PRESERVED')
    return expand_c33_notes(parent, json.loads(raw))


def validate_c35_delta(parent, delta):
    validate_source_binding_delta(parent, delta, edition=35, parent_edition=34,
        parent_notes=C34_NOTES, parent_sha=C34_NOTES_SHA256, scope=C35_SCOPE,
        governance=C35_GOVERNANCE_REL, governance_sha=C35_GOVERNANCE_SHA256,
        governance_lines=C35_GOVERNANCE_LINES, paths=C35_SOURCE_UPDATE_PATHS, reason=C35_UPDATE_REASON)


def expand_c35_notes(parent, delta):
    validate_c35_delta(parent, delta)
    notes = copy.deepcopy(parent)
    notes['scope'] = delta['scope']
    notes['evidence'].update(copy.deepcopy(delta['evidence']))
    for key, update in delta['reviewed_source_updates'].items():
        if key.startswith('general:'):
            notes['evidence'][key[len('general:'):]] = copy.deepcopy(update['current_reference'])
    notes['c35_reviewed_source_updates'] = copy.deepcopy(delta['reviewed_source_updates'])
    notes['c35_review'] = {key: copy.deepcopy(delta[key]) for key in
        ('reviewed_parent_notes', 'preserved_structural_snapshot', 'classification_inherited', 'authority')}
    return notes


def load_c35_parent(repo):
    # C34 stays immutable data. Apply only this descendant's four exact
    # registry replacements before checking the complete effective evidence.
    parent = load_c34_parent(repo)
    raw = (repo / C34_NOTES.relative_to(REPO)).read_bytes()
    if sha(raw) != C34_NOTES_SHA256:
        raise Stop('PUBLISHED_C34_REVIEW_NOT_PRESERVED')
    return expand_c34_notes(parent, json.loads(raw))


def validate_c36_delta(parent, delta):
    validate_source_binding_delta(parent, delta, edition=36, parent_edition=35,
        parent_notes=C35_NOTES, parent_sha=C35_NOTES_SHA256, scope=C36_SCOPE,
        governance=C36_GOVERNANCE_REL, governance_sha=C36_GOVERNANCE_SHA256,
        governance_lines=C36_GOVERNANCE_LINES, paths=C36_SOURCE_UPDATE_PATHS, reason=C36_UPDATE_REASON)


def expand_c36_notes(parent, delta):
    validate_c36_delta(parent, delta)
    notes = copy.deepcopy(parent)
    notes['scope'] = delta['scope']
    notes['evidence'].update(copy.deepcopy(delta['evidence']))
    for key, update in delta['reviewed_source_updates'].items():
        if key.startswith('general:'):
            notes['evidence'][key[len('general:'):]] = copy.deepcopy(update['current_reference'])
    notes['c36_reviewed_source_updates'] = copy.deepcopy(delta['reviewed_source_updates'])
    notes['c36_review'] = {key: copy.deepcopy(delta[key]) for key in
        ('reviewed_parent_notes', 'preserved_structural_snapshot', 'classification_inherited', 'authority')}
    return notes


def load_c36_parent(repo):
    # C35 stays immutable data. Apply only this descendant's four exact
    # registry replacements before checking the complete effective evidence.
    parent = load_c35_parent(repo)
    raw = (repo / C35_NOTES.relative_to(REPO)).read_bytes()
    if sha(raw) != C35_NOTES_SHA256:
        raise Stop('PUBLISHED_C35_REVIEW_NOT_PRESERVED')
    return expand_c35_notes(parent, json.loads(raw))


def validate_c37_delta(parent, delta):
    validate_source_binding_delta(parent, delta, edition=37, parent_edition=36,
        parent_notes=C36_NOTES, parent_sha=C36_NOTES_SHA256, scope=C37_SCOPE,
        governance=C37_GOVERNANCE_REL, governance_sha=C37_GOVERNANCE_SHA256,
        governance_lines=C37_GOVERNANCE_LINES, paths=C37_SOURCE_UPDATE_PATHS, reason=C37_UPDATE_REASON)


def expand_c37_notes(parent, delta):
    validate_c37_delta(parent, delta)
    notes = copy.deepcopy(parent)
    notes['scope'] = delta['scope']
    notes['evidence'].update(copy.deepcopy(delta['evidence']))
    for key, update in delta['reviewed_source_updates'].items():
        if key.startswith('general:'):
            notes['evidence'][key[len('general:'):]] = copy.deepcopy(update['current_reference'])
    notes['c37_reviewed_source_updates'] = copy.deepcopy(delta['reviewed_source_updates'])
    notes['c37_review'] = {key: copy.deepcopy(delta[key]) for key in
        ('reviewed_parent_notes', 'preserved_structural_snapshot', 'classification_inherited', 'authority')}
    return notes


def load_c37_parent(repo):
    # C36 stays immutable data. Apply only this descendant's four exact
    # registry replacements before checking the complete effective evidence.
    parent = load_c36_parent(repo)
    raw = (repo / C36_NOTES.relative_to(REPO)).read_bytes()
    if sha(raw) != C36_NOTES_SHA256:
        raise Stop('PUBLISHED_C36_REVIEW_NOT_PRESERVED')
    return expand_c36_notes(parent, json.loads(raw))


def validate_c38_delta(parent, delta):
    validate_source_binding_delta(parent, delta, edition=38, parent_edition=37,
        parent_notes=C37_NOTES, parent_sha=C37_NOTES_SHA256, scope=C38_SCOPE,
        governance=C38_GOVERNANCE_REL, governance_sha=C38_GOVERNANCE_SHA256,
        governance_lines=C38_GOVERNANCE_LINES, paths=C38_SOURCE_UPDATE_PATHS, reason=C38_UPDATE_REASON)


def expand_c38_notes(parent, delta):
    validate_c38_delta(parent, delta)
    notes = copy.deepcopy(parent)
    notes['scope'] = delta['scope']
    notes['evidence'].update(copy.deepcopy(delta['evidence']))
    for key, update in delta['reviewed_source_updates'].items():
        if key.startswith('general:'):
            notes['evidence'][key[len('general:'):]] = copy.deepcopy(update['current_reference'])
    notes['c38_reviewed_source_updates'] = copy.deepcopy(delta['reviewed_source_updates'])
    notes['c38_review'] = {key: copy.deepcopy(delta[key]) for key in
        ('reviewed_parent_notes', 'preserved_structural_snapshot', 'classification_inherited', 'authority')}
    return notes


def load_c38_parent(repo):
    # C37 stays immutable data. Apply only this descendant's four exact
    # registry replacements before checking the complete effective evidence.
    parent = load_c37_parent(repo)
    raw = (repo / C37_NOTES.relative_to(REPO)).read_bytes()
    if sha(raw) != C37_NOTES_SHA256:
        raise Stop('PUBLISHED_C37_REVIEW_NOT_PRESERVED')
    return expand_c37_notes(parent, json.loads(raw))


def validate_c39_delta(parent, delta):
    # Main's registry union and two UC010 consumers move exact existing
    # excerpts. Validate the common no-authority contract unchanged, then
    # allow only the six independently reviewed old/new ranges and SHA pairs.
    closed = copy.deepcopy(delta)
    updates = closed.get('reviewed_source_updates', {})
    closed['reviewed_source_updates'] = {}
    validate_source_binding_delta(parent, closed, edition=39, parent_edition=38,
        parent_notes=C38_NOTES, parent_sha=C38_NOTES_SHA256, scope=C39_SCOPE,
        governance=C39_GOVERNANCE_REL, governance_sha=C39_GOVERNANCE_SHA256,
        governance_lines=C39_GOVERNANCE_LINES, paths={}, reason=C39_UPDATE_REASON)
    inventory = c22_reference_inventory(parent)
    expected_keys = {key for key, ref in inventory.items()
                     if ref['path'] in C39_SOURCE_UPDATE_PATHS}
    if set(updates) != expected_keys or expected_keys != set(C39_EXACT_EXCERPT_RANGES):
        raise Stop('C39_SOURCE_UPDATE_SET_CHANGED')
    for key in expected_keys:
        old = inventory[key]
        previous_sha, current_sha = C39_SOURCE_UPDATE_PATHS[old['path']]
        previous_range, current_range = C39_EXACT_EXCERPT_RANGES[key]
        expected = {
            'previous_reference': old, 'previous_source_sha256': previous_sha,
            'current_reference': {**old, 'lines': current_range,
                                  'expected_source_sha256': current_sha},
            'range_policy': 'RELOCATE_EXACT_EXCERPT', 'reason': C39_UPDATE_REASON}
        if (old.get('expected_source_sha256') != previous_sha
            or old['lines'] != previous_range or updates[key] != expected):
            raise Stop('C39_SOURCE_UPDATE_PROVENANCE_CHANGED')


def expand_c39_notes(parent, delta):
    validate_c39_delta(parent, delta)
    notes = copy.deepcopy(parent)
    notes['scope'] = delta['scope']
    notes['evidence'].update(copy.deepcopy(delta['evidence']))
    for key, update in delta['reviewed_source_updates'].items():
        if key.startswith('general:'):
            notes['evidence'][key[len('general:'):]] = copy.deepcopy(update['current_reference'])
    notes['c39_reviewed_source_updates'] = copy.deepcopy(delta['reviewed_source_updates'])
    notes['c39_review'] = {key: copy.deepcopy(delta[key]) for key in
        ('reviewed_parent_notes', 'preserved_structural_snapshot', 'classification_inherited', 'authority')}
    return notes


def load_c39_parent(repo):
    # Published C38 notes remain immutable data, never old executable code.
    parent = load_c38_parent(repo)
    raw = (repo / C38_NOTES.relative_to(REPO)).read_bytes()
    if sha(raw) != C38_NOTES_SHA256:
        raise Stop('PUBLISHED_C38_REVIEW_NOT_PRESERVED')
    return expand_c38_notes(parent, json.loads(raw))


def validate_c40_delta(parent, delta):
    validate_source_binding_delta(parent, delta, edition=40, parent_edition=39,
        parent_notes=C39_NOTES, parent_sha=C39_NOTES_SHA256, scope=C40_SCOPE,
        governance=C40_GOVERNANCE_REL, governance_sha=C40_GOVERNANCE_SHA256,
        governance_lines=C40_GOVERNANCE_LINES, paths=C40_SOURCE_UPDATE_PATHS, reason=C40_UPDATE_REASON)


def expand_c40_notes(parent, delta):
    validate_c40_delta(parent, delta)
    notes = copy.deepcopy(parent)
    notes['scope'] = delta['scope']
    notes['evidence'].update(copy.deepcopy(delta['evidence']))
    for key, update in delta['reviewed_source_updates'].items():
        if key.startswith('general:'):
            notes['evidence'][key[len('general:'):]] = copy.deepcopy(update['current_reference'])
    notes['c40_reviewed_source_updates'] = copy.deepcopy(delta['reviewed_source_updates'])
    notes['c40_review'] = {key: copy.deepcopy(delta[key]) for key in
        ('reviewed_parent_notes', 'preserved_structural_snapshot', 'classification_inherited', 'authority')}
    return notes


def load_c40_parent(repo):
    # Published C39 bindings stay immutable data; execute only this inspector.
    parent = load_c39_parent(repo)
    raw = (repo / C39_NOTES.relative_to(REPO)).read_bytes()
    if sha(raw) != C39_NOTES_SHA256:
        raise Stop('PUBLISHED_C39_REVIEW_NOT_PRESERVED')
    return expand_c39_notes(parent, json.loads(raw))


def validate_c41_delta(parent, delta):
    # Four closed relocations preserve exact excerpts. The current complete
    # registry and annex are checked as source evidence, never as permission
    # to execute SQL or adopt ledger entries.
    closed = copy.deepcopy(delta)
    updates = closed.get('reviewed_source_updates', {})
    closed['reviewed_source_updates'] = {}
    validate_source_binding_delta(parent, closed, edition=41, parent_edition=40,
        parent_notes=C40_NOTES, parent_sha=C40_NOTES_SHA256, scope=C41_SCOPE,
        governance=C41_GOVERNANCE_REL, governance_sha=C41_GOVERNANCE_SHA256,
        governance_lines=C41_GOVERNANCE_LINES, paths={}, reason=C41_UPDATE_REASON)
    inventory = c22_reference_inventory(parent)
    expected_keys = {key for key, ref in inventory.items()
                     if ref['path'] in C41_SOURCE_UPDATE_PATHS}
    if set(updates) != expected_keys or expected_keys != set(C41_EXACT_EXCERPT_RANGES):
        raise Stop('C41_SOURCE_UPDATE_SET_CHANGED')
    for key in expected_keys:
        old = inventory[key]
        previous_sha, current_sha = C41_SOURCE_UPDATE_PATHS[old['path']]
        previous_range, current_range = C41_EXACT_EXCERPT_RANGES[key]
        expected = {
            'previous_reference': old, 'previous_source_sha256': previous_sha,
            'current_reference': {**old, 'lines': current_range,
                                  'expected_source_sha256': current_sha},
            'range_policy': 'RELOCATE_EXACT_EXCERPT', 'reason': C41_UPDATE_REASON}
        if (old.get('expected_source_sha256') != previous_sha
            or old['lines'] != previous_range or updates[key] != expected):
            raise Stop('C41_SOURCE_UPDATE_PROVENANCE_CHANGED')


def expand_c41_notes(parent, delta):
    validate_c41_delta(parent, delta)
    notes = copy.deepcopy(parent)
    notes['scope'] = delta['scope']
    notes['evidence'].update(copy.deepcopy(delta['evidence']))
    for key, update in delta['reviewed_source_updates'].items():
        if key.startswith('general:'):
            notes['evidence'][key[len('general:'):]] = copy.deepcopy(update['current_reference'])
    notes['c41_reviewed_source_updates'] = copy.deepcopy(delta['reviewed_source_updates'])
    notes['c41_review'] = {key: copy.deepcopy(delta[key]) for key in
        ('reviewed_parent_notes', 'preserved_structural_snapshot', 'classification_inherited', 'authority')}
    return notes


def load_c41_parent(repo):
    # Immutable C40 notes are source data; no historical Python is executed.
    parent = load_c40_parent(repo)
    raw = (repo / C40_NOTES.relative_to(REPO)).read_bytes()
    if sha(raw) != C40_NOTES_SHA256:
        raise Stop('PUBLISHED_C40_REVIEW_NOT_PRESERVED')
    return expand_c40_notes(parent, json.loads(raw))


def c43_technical_route():
    return {
        'route': 'SIF_HISTORICAL_COEXISTENCE_SHARED_TECHNICAL_HOLD',
        'status': 'SHARED_TECHNICAL_CONTRACT_ACCREDITED_NOT_FUNCTIONAL_ASSIGNMENT',
        'routing_classification': 'TECHNICAL_SHARED',
        'migration_files': [COEXISTENCE_HOLD_EXTENSION],
        'evidence': list(C43_ADDITIONAL_EVIDENCE),
        'evidence_roles': {
            'governance': ['c43_governance_hold_contract'],
            'migration_contract': ['c43_hold_migration_guard', 'c43_hold_runner_stage',
                                   'c43_hold_schema_cli', 'c43_structure_plan_boundary'],
            'consumer': ['c43_hold_control', 'c43_sequence_consumer']},
        'responsibility': 'Persistent shared number-allocation barrier used by the existing UC011 bounded coexistence permit; the canonical runner owns its additive DDL and ledger.',
        'limits': 'Empty/inactive by default. Source review neither activates the hold nor approves an import, issuance, cutover, counter change, fiscal hash, payment, worker quiescence or hosting deployment.',
        'functional_approval_granted': False, 'execution_authority_granted': False,
        'is_functional_domain_route': False, 'requires_exclusive_functional_owner': False}


def c43_extension_contract():
    return {'step': 91, 'migration_file': COEXISTENCE_HOLD_EXTENSION,
        'canonical_path': 'sif/database/migrations/' + COEXISTENCE_HOLD_EXTENSION,
        'sha256': C43_REVIEWED_EXTENSIONS[COEXISTENCE_HOLD_EXTENSION],
        'scope': 'ADDITIVE_TABLE_AND_TWO_ALLOCATION_TRIGGERS_EMPTY_BY_DEFAULT',
        'source_changes': 1, 'seed_rows': 0, 'automatic_activation': False,
        'ordinary_counters_or_fiscal_chain_changed': False}


def validate_c43_delta(parent, delta):
    required = {'format', 'scope', 'reviewed_parent_notes', 'preserved_current90_plan',
        'reviewed_canonical_source_inventory', 'evidence', 'reviewed_source_updates',
        'classification_inherited', 'extension', 'technical_shared_route', 'authority'}
    if (set(delta) != required
        or delta['format'] != 'PRISMA_SIF_EXECUTION_ADDITIVE_EXTENSION_C43_V1'
        or delta['scope'] != C43_SCOPE):
        raise Stop('C43_EXTENSION_FIELDS_OR_SCOPE_CHANGED')
    if delta['reviewed_parent_notes'] != {'path': str(C41_NOTES.relative_to(REPO)),
            'sha256': C41_NOTES_SHA256,
            'policy': 'IMMUTABLE_C41_90_FILE_CLASSIFICATION_ADD_EXACT_TECHNICAL_149_ONLY'}:
        raise Stop('C43_PARENT_REVIEW_PROVENANCE_CHANGED')
    if delta['preserved_current90_plan'] != {'path': str(STRUCTURE_REL / CURRENT_PLAN),
            'sha256': C43_CURRENT90_PLAN_SHA256, 'pending_files': 90,
            'policy': 'EXACT_FIRST90_RECORDS_PRESERVED_NOT_CURRENT_TARGET_PROOF'}:
        raise Stop('C43_PRIOR_PLAN_PROVENANCE_CHANGED')
    if delta['reviewed_canonical_source_inventory'] != {
            'files': 149, 'sha256': C43_CANONICAL_INVENTORY_SHA256}:
        raise Stop('C43_CANONICAL_INVENTORY_CHANGED')
    if (delta['classification_inherited'] != parent['c23_review']['classification']
        or delta['extension'] != c43_extension_contract()
        or delta['technical_shared_route'] != c43_technical_route()):
        raise Stop('C43_INHERITED_CLASSIFICATION_OR_EXACT_EXTENSION_CHANGED')
    if delta['authority'] != {'new_canonical_sql_sources': 1,
            'new_domain_routes': 0, 'functional_effect_approvals_granted': 0,
            'hold_row_activated': False, 'ordinary_issuance_activated': False,
            'historical_import_approved_by_inventory': False,
            'application_allowed': False, 'ledger_adoption_allowed': False,
            'semantic_effects_approved': False}:
        raise Stop('C43_INVENTORY_IS_NOT_ACTIVATION_OR_IMPORT_AUTHORITY')
    if (not C43_ADDITIONAL_EVIDENCE
        or delta['evidence'] != C43_ADDITIONAL_EVIDENCE
        or set(delta['evidence']).intersection(parent['evidence'])):
        raise Stop('C43_NEW_CONTRACT_EVIDENCE_CHANGED')
    inventory = c22_reference_inventory(parent)
    expected = {key: ref for key, ref in inventory.items()
                if ref['path'] in C43_SOURCE_UPDATE_PATHS}
    if (not expected or set(delta['reviewed_source_updates']) != set(expected)
        or set(C43_SOURCE_UPDATE_RANGES) != set(expected)):
        raise Stop('C43_CURRENT_SOURCE_UPDATE_SET_CHANGED')
    for key, old in expected.items():
        update = delta['reviewed_source_updates'][key]
        current = {**old, 'lines': C43_SOURCE_UPDATE_RANGES[key],
                   'expected_source_sha256': C43_SOURCE_UPDATE_PATHS[old['path']]}
        if (set(update) != {'previous_reference', 'previous_source_sha256',
                'current_reference', 'range_policy', 'reason'}
            or update['previous_reference'] != old
            or update['previous_source_sha256'] != old.get('expected_source_sha256')
            or update['current_reference'] != current
            or update['range_policy'] != 'EXPLICIT_C43_REVIEWED_CURRENT_SOURCE'
            or update['reason'] != C43_SOURCE_UPDATE_REASONS[old['path']]):
            raise Stop('C43_CURRENT_SOURCE_UPDATE_PROVENANCE_CHANGED')


def expand_c43_notes(parent, delta):
    validate_c43_delta(parent, delta)
    notes = copy.deepcopy(parent)
    notes['scope'] = C43_SCOPE
    notes['reviewed_canonical_source_inventory'] = copy.deepcopy(delta['reviewed_canonical_source_inventory'])
    notes['evidence'].update(copy.deepcopy(delta['evidence']))
    for key, update in delta['reviewed_source_updates'].items():
        if key.startswith('general:'):
            notes['evidence'][key[len('general:'):]] = copy.deepcopy(update['current_reference'])
    notes['technical_shared_routing'].append(copy.deepcopy(delta['technical_shared_route']))
    notes['files'][COEXISTENCE_HOLD_EXTENSION] = {
        'review': ['Review the empty singleton table and exact two allocation barriers with the canonical149 guard.',
                   'DDL registration does not activate the persistent hold; activation requires its separate locked plan and explicit confirmation.',
                   'The approved65-case permit still requires exact source/target/checkpoint proof; this inventory grants no import or cutover authority.'],
        'evidence': copy.deepcopy(list(delta['evidence'].values()))}
    notes['c43_reviewed_source_updates'] = copy.deepcopy(delta['reviewed_source_updates'])
    notes['c43_review'] = {key: copy.deepcopy(delta[key]) for key in
        ('reviewed_parent_notes', 'preserved_current90_plan', 'extension', 'authority')}
    return notes


def prerequisites(record, snapshot, creators):
    """Describe only the declarations already extracted by the existing exporter."""
    result = []
    seen = set()
    for obj in record['direct_structure_objects'] + record['literal_prepared_structure_objects']:
        targets = [(obj['table'], 'ALTER_OR_INDEX_TARGET')] if obj['kind'] != 'CREATE_TABLE' else []
        targets += [(table, 'DECLARED_FOREIGN_KEY_PARENT') for table in obj['references']]
        for table, relation in targets:
            key = (table, relation, tuple(obj['source_lines']))
            if key in seen:
                continue
            seen.add(key)
            prior = [x for x in creators.get(table, []) if x['step'] < record['step']]
            same = [x for x in creators.get(table, []) if x['step'] == record['step']]
            future = [x for x in creators.get(table, []) if x['step'] > record['step']]
            if table in snapshot['tables']:
                state = 'PRESENT_IN_INITIAL_SNAPSHOT_ONLY'
            elif prior:
                state = 'DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION'
            elif same:
                state = 'DECLARED_IN_SAME_FILE_REQUIRE_STATEMENT_ORDER_REVIEW'
            elif future:
                state = 'DECLARED_ONLY_BY_LATER_FILE_ORDER_REVIEW_REQUIRED'
            else:
                state = 'UNKNOWN_REQUIRES_OWNER_EVIDENCE'
            result.append({'table': table, 'relation': relation,
                           'source_lines': obj['source_lines'], 'state': state,
                           'earlier_declarations': prior, 'same_file_declarations': same,
                           'later_declarations': future,
                           'physical_compatibility_verified': False})
    return result


def reviewed_capacity_extension(existing, record, snapshot, repo):
    """Inspect only the exact appended source through the existing exporter.

    Original88 exported SQL/manifest remain immutable historical source-only
    artifacts. This closed extension emits metadata only, never a SQL copy.
    """
    name = record['migration_file']
    if REVIEWED_EXTENSIONS.get(name) != record['sha256'] or record['step'] != 89:
        raise Stop('UNREVIEWED_CURRENT_EXTENSION')
    path = repo / record['canonical_path']
    if path.is_symlink() or repo not in path.resolve().parents:
        raise Stop('CANONICAL_SOURCE_OUTSIDE_CHECKOUT')
    raw = path.read_bytes()
    if sha(raw) != record['sha256']:
        raise Stop('CANONICAL_SOURCE_CHANGED')
    sql = raw.decode('utf8')
    objects = [existing.describe(block, snapshot) for block in existing.ddl_blocks(sql)]
    if (len(objects) != 1 or objects[0]['kind'] != 'ALTER_TABLE'
        or objects[0]['table'] != 'uc090_postpayment_reviewer_grant'
        or objects[0]['declared_columns'] != ['ACTION_CODE']
        or not objects[0]['contains_modify'] or objects[0]['contains_drop']
        or record['data_write_targets'] != [] or record['prohibited_in_current_task']):
        raise Stop('REVIEWED_CAPACITY_EXTENSION_EFFECTS_CHANGED')
    return {**record,
        'classification': 'CANONICAL_CAPACITY_EXTENSION_REVIEW_REQUIRED',
        'application_allowed': False, 'exported_sql': None,
        'review_reasons': ['EXACT_CAPACITY_MODIFY_REQUIRES_CURRENT_METADATA_AND_PRESERVATION_REVIEW'],
        'direct_structure_objects': objects, 'literal_prepared_structure_objects': [],
        'metadata_dependent_structure_change': None,
        'trigger_definitions_referenced_only': [], 'drop_operations_omitted': 0,
        'dynamic_ddl_requires_canonical_source_review': False,
        'exported_sql_sha256': None,
        'extension_inventory_policy': 'EXACT_FILENAME_AND_SHA_ONLY_NOT_GENERIC_FUTURE_DDL'}


def reviewed_baseline_check_extension(existing, record, snapshot, repo):
    """Inventory the exact new conditional ADDs with the original exporter.

    A recorded baseline migration is not physical CHECK evidence. This source
    repairs only absent final constraints after canonical runtime qualification;
    this offline composer neither executes its prepared statements nor adopts
    historical checks by name. No original88 export or current89 artifact is
    rewritten, and no second SQL parser or structural executor is introduced.
    """
    name = record['migration_file']
    if (name != BASELINE_CHECK_EXTENSION or record['step'] != 90
        or REVIEWED_EXTENSIONS.get(name) != record['sha256']):
        raise Stop('UNREVIEWED_CURRENT_EXTENSION')
    path = repo / record['canonical_path']
    if path.is_symlink() or repo not in path.resolve().parents:
        raise Stop('CANONICAL_SOURCE_OUTSIDE_CHECKOUT')
    raw = path.read_bytes()
    if sha(raw) != record['sha256']:
        raise Stop('CANONICAL_SOURCE_CHANGED')
    sql = raw.decode('utf8')
    direct = [existing.describe(block, snapshot) for block in existing.ddl_blocks(sql)]
    literal = [existing.describe(block, snapshot) for block in existing.literal_ddl_blocks(sql)]
    if (direct or len(literal) != 53
        or any(obj['kind'] != 'ALTER_TABLE' or not obj['table_in_snapshot']
               or obj['declared_columns'] or obj['named_indexes'] or obj['has_primary_key']
               or obj['references'] or obj['contains_modify'] or obj['contains_drop']
               or len(obj['named_constraints']) != 1 for obj in literal)
        or len({obj['named_constraints'][0] for obj in literal}) != 53
        or 'PREPARE' not in existing.code_mask(sql).upper()
        or record['data_write_targets'] or record['prohibited_in_current_task']
        or record['requires_review'] is not True):
        raise Stop('REVIEWED_BASELINE_CHECK_EXTENSION_EFFECTS_CHANGED')
    return {**record,
        'classification': 'CANONICAL_REGISTERED_BASELINE_CHECK_RECONCILIATION_REVIEW_REQUIRED',
        'application_allowed': False, 'exported_sql': None,
        'review_reasons': ['REGISTERED_LEDGER_DOES_NOT_PROVE_PHYSICAL_FINAL_CHECKS',
                           'CURRENT_CLAUSE_ENFORCEMENT_COLLISION_AND_DATA_PREFLIGHT_REQUIRED'],
        'direct_structure_objects': [], 'literal_prepared_structure_objects': literal,
        'metadata_dependent_structure_change': {
            'tables': sorted({obj['table'] for obj in literal}),
            'operation': 'ADD_ONLY_ABSENT_REGISTERED_BASELINE_FINAL_CHECKS',
            'final_check_contracts': 53,
            'canonical_guard': 'sif/src/Database/SifBaselineCheckReconciliationGuard.php',
            'existing_exact_enforced_check_is_noop': True,
            'divergent_or_not_enforced_requires_review': True,
            'current_target_qualified': False},
        'trigger_definitions_referenced_only': [], 'drop_operations_omitted': 0,
        'dynamic_ddl_requires_canonical_source_review': True,
        'exported_sql_sha256': None,
        'extension_inventory_policy': 'EXACT_FILENAME_AND_SHA_ORDERED_APPEND_ONLY_NOT_GENERIC_FUTURE_DDL'}


def reviewed_coexistence_hold_extension(existing, record, snapshot, repo):
    """Describe only the reviewed149 source using the original DDL inspector.

    This is source metadata, not an activation or structural execution path.
    No SQL copy is emitted, and the singleton remains empty/inactive by default.
    """
    if (record['migration_file'] != COEXISTENCE_HOLD_EXTENSION or record['step'] != 91
        or record['canonical_path'] != 'sif/database/migrations/' + COEXISTENCE_HOLD_EXTENSION
        or record['sha256'] != C43_REVIEWED_EXTENSIONS[COEXISTENCE_HOLD_EXTENSION]):
        raise Stop('UNREVIEWED_C43_HOLD_EXTENSION')
    path = repo / record['canonical_path']
    if path.is_symlink() or repo not in path.resolve().parents:
        raise Stop('CANONICAL_SOURCE_OUTSIDE_CHECKOUT')
    raw = path.read_bytes()
    if sha(raw) != record['sha256']:
        raise Stop('CANONICAL_SOURCE_CHANGED')
    sql = raw.decode('utf8')
    direct = [existing.describe(block, snapshot) for block in existing.ddl_blocks(sql)]
    code = existing.code_mask(sql)
    triggers = existing.re.findall(r'\bCREATE\s+TRIGGER\s+' + existing.NAME, code, existing.re.I)
    forbidden = existing.re.search(
        r'(?mi)^\s*(?:DROP|TRUNCATE|INSERT\s+(?:IGNORE\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM|GRANT|REVOKE)\b', code)
    expected_columns = ['SINGLETON_ID', 'STATE', 'SERVER_UUID', 'TARGET_SCHEMA',
        'PERMIT_SHA256', 'DECISION_ID', 'POLICY_SHA256', 'SOURCE_SHA256', 'ACTIVATED_AT']
    if (len(direct) != 1 or direct[0]['kind'] != 'CREATE_TABLE'
        or direct[0]['table'] != 'historical_invoice_coexistence_hold'
        or direct[0]['declared_columns'] != expected_columns
        or direct[0]['named_constraints'] != ['chk_historical_coexistence_singleton', 'chk_historical_coexistence_state']
        or direct[0]['references'] or not direct[0]['has_primary_key']
        or direct[0]['contains_drop'] or direct[0]['contains_modify']
        or triggers != ['trg_fiscal_sequence_coexistence_insert', 'trg_fiscal_sequence_coexistence_update']
        or existing.literal_ddl_blocks(sql) or forbidden
        or record['data_write_targets'] or record['prohibited_in_current_task']
        or record['requires_review'] is not True):
        raise Stop('C43_HOLD_EXTENSION_EFFECTS_CHANGED')
    return {**record, 'classification': 'CANONICAL_ADDITIVE_COEXISTENCE_HOLD_REVIEW_REQUIRED',
        'application_allowed': False, 'exported_sql': None, 'exported_sql_sha256': None,
        'review_reasons': ['EXACT_EMPTY_SINGLETON_AND_TWO_ALLOCATION_BARRIERS_REQUIRE_CURRENT_PHYSICAL_QUALIFICATION',
                           'DDL_REGISTRATION_DOES_NOT_ACTIVATE_HOLD_OR_AUTHORIZE_IMPORT'],
        'direct_structure_objects': direct, 'literal_prepared_structure_objects': [],
        'metadata_dependent_structure_change': {
            'tables': ['fiscal_sequence', 'historical_invoice_coexistence_hold'],
            'operation': 'ADD_ONLY_ABSENT_EXACT_HOLD_TABLE_AND_TWO_TRIGGERS',
            'canonical_guard': 'sif/src/Database/HistoricalInvoiceCoexistenceHoldMigrationGuard.php',
            'required_existing_allocation_table': 'fiscal_sequence',
            'hold_activated_by_DDL': False, 'current_target_qualified': False},
        'trigger_definitions_referenced_only': triggers, 'drop_operations_omitted': 0,
        'dynamic_ddl_requires_canonical_source_review': False,
        'extension_inventory_policy': 'EXACT_C43_FILENAME_SHA_ORDER_AND_GUARD_NO_GENERIC_FUTURE_DDL'}


def effect_counts(rows):
    counts = {
        'files_with_drop': sum(bool(row['effects_from_existing_inventory']['drop_operations']) for row in rows),
        'files_with_persistent_data_writes': sum(bool(row['effects_from_existing_inventory']['persistent_data_write_targets']) for row in rows),
        'files_with_trigger_definitions': sum(bool(row['effects_from_existing_inventory']['trigger_definitions']) for row in rows),
        'files_with_dynamic_ddl': sum(bool(row['effects_from_existing_inventory']['dynamic_ddl']) for row in rows),
        'files_without_accredited_review_routing': sum(row['review_owner_routing'][0].get('status') == 'UNKNOWN' for row in rows),
    }
    if rows and 'routing_classification' in rows[0]:
        counts.update({
            'files_with_domain_review_routing': sum(row['routing_classification'] == 'DOMAIN' for row in rows),
            'files_with_technical_shared_review_routing': sum(row['routing_classification'] == 'TECHNICAL_SHARED' for row in rows),
            'files_unreviewed': sum(row['routing_classification'] == 'UNREVIEWED' for row in rows),
            'functional_effect_approvals_granted': 0})
    return counts


def compose(repo, reviewed_plan=None, expected_plan_sha256=None, *, review_profile=DEFAULT_REVIEW_PROFILE):
    repo = Path(repo).resolve()
    c43 = review_profile == C43_REVIEW_PROFILE
    extensions = C43_REVIEWED_EXTENSIONS if c43 else REVIEWED_EXTENSIONS
    expected_pending = 91 if c43 else 90
    structure_dir = repo / STRUCTURE_REL
    baseline_path = structure_dir / 'pending_baseline.json'
    baseline_raw = baseline_path.read_bytes()
    baseline = json.loads(baseline_raw)
    if (sha(baseline_raw) != ORIGINAL_BASELINE_SHA256
        or baseline != json.loads((REPO / STRUCTURE_REL / 'pending_baseline.json').read_text())):
        raise Stop('COMPARISON_BASELINE_NOT_REVIEWED')
    inventory_path = HERE / 'migration_ledger_gap_2026_10_28.json'
    inventory = json.loads(inventory_path.read_text())
    expected_names = sorted(inventory['applied_ledger_filenames'] + inventory['pending_unregistered_filenames'] + list(extensions))
    canonical_paths = sorted((repo / 'sif/database/migrations').glob('*.sql'))
    if len(expected_names) != len(set(expected_names)) or [x.name for x in canonical_paths] != expected_names:
        raise Stop('CANONICAL_FILE_INVENTORY_CHANGED')
    if any(x.is_symlink() or not x.is_file() for x in canonical_paths):
        raise Stop('CANONICAL_SOURCE_OUTSIDE_CHECKOUT')
    current_name = C43_CURRENT_PLAN if c43 else CURRENT_PLAN
    current_path = structure_dir / current_name
    current_raw = current_path.read_bytes()
    current = json.loads(current_raw)
    if (current != json.loads((REPO / STRUCTURE_REL / current_name).read_bytes())
        or current['files'][:88] != baseline['files']
        or current['pending_migration_count'] != expected_pending
        or current['source_applied_count'] != baseline['source_applied_count']
        or current['source_sif_sha256'] != baseline['source_sif_sha256']
        or current['application_allowed'] is not False):
        raise Stop('CURRENT_PLAN_NOT_REVIEWED_APPEND')
    preserved_current90_raw = None
    if c43:
        preserved_current90_raw = (structure_dir / CURRENT_PLAN).read_bytes()
        preserved_current90 = json.loads(preserved_current90_raw)
        if (sha(preserved_current90_raw) != C43_CURRENT90_PLAN_SHA256
            or preserved_current90['files'] != current['files'][:90]
            or current.get('review_profile') != C43_REVIEW_PROFILE
            or current['files'][90]['migration_file'] != COEXISTENCE_HOLD_EXTENSION):
            raise Stop('C43_CURRENT90_PLAN_NOT_PRESERVED')
    prior_path = structure_dir / PRIOR_CURRENT_PLAN
    prior_raw = prior_path.read_bytes()
    prior = json.loads(prior_raw)
    if (sha(prior_raw) != PRIOR_CURRENT89_SHA256
        or prior != json.loads((REPO / STRUCTURE_REL / PRIOR_CURRENT_PLAN).read_bytes())
        or prior['files'] != current['files'][:89]
        or prior['pending_migration_count'] != 89
        or prior['source_applied_count'] != current['source_applied_count']
        or prior['source_sif_sha256'] != current['source_sif_sha256']
        or prior['application_allowed'] is not False):
        raise Stop('PRIOR_CURRENT89_PLAN_NOT_PRESERVED')
    prior_notes_raw = (repo / NOTES.relative_to(REPO).with_name('execution_effect_review_notes_current.json')).read_bytes()
    if sha(prior_notes_raw) != PRIOR_NOTES89_SHA256:
        raise Stop('PRIOR_CURRENT89_REVIEW_NOTES_NOT_PRESERVED')
    if reviewed_plan is None:
        if expected_plan_sha256 is not None:
            raise Stop('EXPECTED_PLAN_SHA_REQUIRES_EXPLICIT_PLAN')
        reviewed_raw = current_raw
    else:
        reviewed_raw = Path(reviewed_plan).read_bytes()
        if not isinstance(expected_plan_sha256, str) or sha(reviewed_raw) != expected_plan_sha256:
            raise Stop('REVIEWED_PLAN_SHA_MISMATCH')
    reviewed = json.loads(reviewed_raw)
    if reviewed != current:
        raise Stop('REVIEWED_PLAN_DIFFERS_FROM_VERSIONED_CURRENT_PLAN')
    existing = exporter(repo)
    generated = existing.export(repo)
    generated_manifest = generated['structure_manifest.json']
    manifest_path = structure_dir / 'structure_manifest.json'
    if generated_manifest != manifest_path.read_text():
        raise Stop('EXISTING_STRUCTURE_MANIFEST_STALE')
    manifest = json.loads(generated_manifest)
    snapshot_path = structure_dir / 'snapshot_structure.json'
    snapshot = json.loads(snapshot_path.read_text())
    if snapshot != json.loads((REPO / STRUCTURE_REL / 'snapshot_structure.json').read_text()):
        raise Stop('COMPARISON_SNAPSHOT_NOT_REVIEWED')
    if snapshot['source_sha256'] != manifest['source_snapshot_sha256']:
        raise Stop('SNAPSHOT_SOURCE_PIN_CHANGED')
    records = manifest['files'] + [
        reviewed_capacity_extension(existing, current['files'][88], snapshot, repo),
        reviewed_baseline_check_extension(existing, current['files'][89], snapshot, repo)]
    if c43:
        records.append(reviewed_coexistence_hold_extension(existing, current['files'][90], snapshot, repo))
    names = [x['migration_file'] for x in records]
    if (len(records) != expected_pending or names != sorted(set(names)) or
            [x['step'] for x in records] != list(range(1, len(records) + 1)) or
            manifest['source_snapshot_sha256'] != reviewed['source_sif_sha256']
            or names != [record['migration_file'] for record in current['files']]):
        raise Stop('SOURCE_ORDER_OR_SNAPSHOT_CHANGED')
    notes_path, notes_raw, notes = load_review_notes(repo, review_profile)
    if notes['format'] != 'PRISMA_SIF_EXECUTION_REVIEW_NOTES_V1':
        raise Stop('UNKNOWN_REVIEW_NOTE_FORMAT')
    source_inventory = [[path.name, sha(path.read_bytes())] for path in canonical_paths]
    source_inventory_sha = sha(json.dumps(source_inventory, separators=(',', ':')).encode())
    expected_inventory = notes['reviewed_canonical_source_inventory']
    if (expected_inventory['files'] != len(canonical_paths) or
            expected_inventory['sha256'] != source_inventory_sha):
        raise Stop('REVIEWED_CANONICAL_SOURCE_BYTES_CHANGED')
    if not set(notes['files']).issubset(names):
        raise Stop('REVIEW_NOTE_REFERENCES_UNKNOWN_FILE')
    refs = {key: evidence(repo, value) for key, value in notes['evidence'].items()}
    routing = notes['owner_routing']
    if any(not set(item['migration_files']).issubset(names) for item in routing):
        raise Stop('OWNER_ROUTING_REFERENCES_UNKNOWN_FILE')
    if notes.get('reviewed_unknowns') is not None:
        if not set(notes['reviewed_unknowns']).issubset(names):
            raise Stop('REVIEWED_UNKNOWN_REFERENCES_UNKNOWN_FILE')
        original_routes = json.loads((repo / NOTES.relative_to(REPO)).read_bytes())['owner_routing']
        original_routed = {name for item in original_routes for name in item['migration_files']}
        covered = ({name for item in routing for name in item['migration_files']}
                   | {name for item in notes.get('technical_shared_routing', []) for name in item['migration_files']}
                   | set(notes['reviewed_unknowns']))
        prior_names = set(names[:90]) if c43 else set(names)
        prior_covered = covered - ({COEXISTENCE_HOLD_EXTENSION} if c43 else set())
        if (covered != set(names) or prior_covered != prior_names
            or len(prior_names - original_routed) != 65):
            raise Stop('C22_ROUTING_AUDIT_DOES_NOT_COVER_ALL_PREVIOUS_UNKNOWN_FILES')
    creators = {}
    for record in records:
        for obj in record['direct_structure_objects']:
            if obj['kind'] == 'CREATE_TABLE':
                creators.setdefault(obj['table'], []).append(
                    {'step': record['step'], 'migration_file': record['migration_file']})
    rows = []
    previous = None
    for record in records:
        name = record['migration_file']
        path = repo / record['canonical_path']
        if path.is_symlink() or repo not in path.resolve().parents:
            raise Stop('CANONICAL_SOURCE_OUTSIDE_CHECKOUT')
        raw = path.read_bytes()
        if sha(raw) != record['sha256']:
            raise Stop('CANONICAL_SOURCE_CHANGED')
        line_count = len(raw.decode('utf8').splitlines())
        special = notes['files'].get(name, {})
        local_refs = [evidence(repo, current_runtime_reference(ref, notes))
                      for ref in special.get('evidence', [])]
        owners = [{k: v for k, v in item.items() if k != 'migration_files'}
                  for item in routing if name in item['migration_files']]
        shared = [{k: v for k, v in item.items() if k != 'migration_files'}
                  for item in notes.get('technical_shared_routing', []) if name in item['migration_files']]
        for owner in owners:
            owner['evidence'] = [refs[key] for key in owner['evidence']]
            owner['execution_authority_granted'] = False
        for technical in shared:
            technical['evidence'] = [refs[key] for key in technical['evidence']]
            technical['execution_authority_granted'] = False
        blockers = ['OFFLINE_SOURCE_INVENTORY_IS_NOT_EXECUTION_AUTHORITY',
                    'COMPLETE_CURRENT_FILE_QUALIFICATION_REQUIRED']
        if record['drop_operations_omitted']:
            blockers.append('SOURCE_DROP_REQUIRES_EXACT_AUTHORIZATION_OR_QUALIFIED_DERIVATION')
        if record['data_write_targets']:
            blockers.append('PERSISTENT_DATA_EFFECT_REQUIRES_SPECIFIC_SCOPE_REVIEW')
        if record['dynamic_ddl_requires_canonical_source_review']:
            blockers.append('DYNAMIC_DDL_REQUIRES_METADATA_DEPENDENT_REVIEW')
        if record['existing_create_names'] or record['already_present_added_columns']:
            blockers.append('CURRENT_TARGET_PREEXISTING_OBJECT_EQUIVALENCE_NOT_CHECKED')
        if not owners and not shared:
            blockers.append('FUNCTIONAL_OWNER_NOT_ACCREDITED')
        if shared:
            blockers.append('SHARED_TECHNICAL_REVIEW_IS_NOT_FUNCTIONAL_EFFECT_APPROVAL')
        row = {
            'step': record['step'], 'migration_file': name,
            'canonical_full_file': {'path': record['canonical_path'], 'sha256': record['sha256'],
                                    'lines': [1, line_count],
                                    'scope': 'WHOLE_FILE_MUST_BE_REVIEWED_AND_REGISTERED_TOGETHER'},
            'runner_order_predecessor': previous,
            'runtime_owner': {'component': 'MigrationRunner', 'evidence': refs['runner_full_file']},
            'review_owner_routing': owners or [{'status': ('TECHNICAL_SHARED_SEPARATE_FROM_DOMAIN_REVIEW' if shared else 'UNKNOWN'),
                                                   'execution_authority_granted': False}],
            'effects_from_existing_inventory': {
                'direct_structure_objects': record['direct_structure_objects'],
                'literal_prepared_structure_objects': record['literal_prepared_structure_objects'],
                'metadata_dependent_structure_change': record['metadata_dependent_structure_change'],
                'persistent_data_write_targets': record['data_write_targets'],
                'trigger_definitions': record['trigger_definitions_referenced_only'],
                'drop_operations': record['drop_operations_omitted'],
                'dynamic_ddl': record['dynamic_ddl_requires_canonical_source_review'],
                'snapshot_replay_review': {key: record[key] for key in (
                    'existing_create_names', 'already_present_added_columns',
                    'missing_alter_targets', 'foreign_key_collation_issues')},
            },
            'declared_ddl_prerequisites': prerequisites(record, snapshot, creators),
            'dependency_scope': 'DECLARED_TABLE_AND_FOREIGN_KEY_DEPENDENCIES_ONLY_NOT_FULL_SQL_GRAPH',
            'preconditions': list(notes['common_preconditions']),
            'file_specific_review': special.get('review', []),
            'file_specific_evidence': local_refs,
            'partial_failure_recovery': {
                'status': 'CURRENT_TARGET_REVIEW_REQUIRED_NO_REPLAY_BY_OFFLINE_COMPOSER',
                'scope': 'THIS_OFFLINE_COMPOSER_NOT_CANONICAL_NATIVE_TEST_RESULTS',
                'steps': list(notes['common_recovery']),
                'evidence': [refs['runner_full_file'], refs['guard_interruption']],
                'rollback_or_replay_proven': False,
            },
            'blockers': blockers,
            'blocker_scope': 'UNINSPECTED_CURRENT_TARGET_PREREQUISITES_NOT_IMPLEMENTATION_GAPS',
            'application_allowed': False,
            'ledger_adoption_allowed': False, 'semantic_effects_approved': False,
        }
        if c43 or review_profile in ('current90-c23', 'current90-c24', 'current90-c25', 'current90-c26', 'current90-c27', 'current90-c28', 'current90-c29', 'current90-c30', 'current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
            row['routing_classification'] = 'DOMAIN' if owners else 'TECHNICAL_SHARED' if shared else 'UNREVIEWED'
            row['technical_shared_review_routing'] = shared
            row['review_assignment_is_not_functional_approval'] = True
            if name in notes['historical_c22_reviewed_unknowns']:
                row['historical_c22_audit'] = {
                    'previous_status': 'AUDITED_FUNCTIONAL_REVIEW_OWNER_NOT_ACCREDITED',
                    'preserved_parent_sha256': C22_NOTES_SHA256,
                    'superseded_only_for_source_review_classification': True}
        if name in notes.get('reviewed_unknowns', {}):
            audit = notes['reviewed_unknowns'][name]
            row['functional_routing_audit'] = {
                **audit, 'evidence': [refs[key] for key in audit['evidence']],
                'technical_owner_is_not_functional_owner_assignment': True}
        rows.append(row)
        previous = name
    first = rows[0]
    if first['effects_from_existing_inventory']['drop_operations'] < 1:
        raise Stop('FIRST_PENDING_DROP_BASELINE_CHANGED')
    report = {
        'format': FORMAT, 'mode': 'OFFLINE_SOURCE_REVIEW_ONLY',
        'original_pending_files': 88, 'reviewed_capacity_extension_step': 89,
        'registered_baseline_check_extension_step': 90,
        'original_88_exports_preserved': True,
        'prior_current89_plan_preserved': True,
        'offline_composer_does_not_execute_or_supply_native_results': True,
        'application_allowed': False, 'ledger_adoption_allowed': False,
        'source_file_coverage_complete': True, 'semantic_effects_approved': False,
        'complete_execution_dependency_graph_established': False,
        'partial_failure_recovery_proven': False,
        'partial_failure_recovery_proven_scope': 'THIS_OFFLINE_COMPOSER_ONLY_NOT_CANONICAL_NATIVE_TEST_RESULTS',
        'full_package_certified_complete': False, 'no_connections_made': True,
        'canonical_files': len(rows), 'snapshot_ledger_rows': reviewed['source_applied_count'],
        'all_canonical_source_files_checked': len(canonical_paths),
        'canonical_source_inventory_sha256': source_inventory_sha,
        'actual_database_ledger_revalidated': False,
        'snapshot_tables': snapshot['table_count'],
        'source_snapshot_sha256': manifest['source_snapshot_sha256'],
        'input_sha256': {'reviewed_plan': sha(reviewed_raw), 'versioned_structure_manifest': sha(manifest_path.read_bytes()),
                         'snapshot_structure': sha(snapshot_path.read_bytes()), 'review_notes': sha(notes_raw),
                         'existing_ledger_name_inventory': sha(inventory_path.read_bytes()),
                         'existing_exporter': sha((REPO / STRUCTURE_REL / 'export_structure_sources.py').read_bytes()),
                         'versioned_current_plan': sha(current_raw),
                         'preserved_prior_current89_plan': sha(prior_raw),
                         'preserved_prior_current89_review_notes': sha(prior_notes_raw),
                         'immutable_original_baseline': sha(baseline_raw),
                         'reviewed_extension_inventory_source': sha((HERE / 'prepare_pending_migrations.py').read_bytes())},
        'summary': effect_counts(rows),
        'original_88_summary': effect_counts(rows[:88]),
        'current_authorized_canonical_prefix': 0,
        'current_authorized_canonical_prefix_scope': 'REAL_ENVIRONMENT_APPLICATION_NOT_LAB_QUALIFICATION',
        'bounded_recovery_mode': {
            'canonical_runner_method': 'MigrationRunner::migrateStructurePrefix',
            'maximum_supported_initial_prefix': 90,
            'maximum_without_trigger_replacement': 14,
            'scope': 'FIRST_NINETY_LAB_ONLY_EMPTY_GOVERNANCE_PREFIX',
            'prefix_above14_isolated_lab_only': True,
            'source_evidence': [refs['bounded_prefix_executor'], refs['first_block_recovery_contract'],
                                refs['additive_prefix_recovery_contract'], refs['technical_identity_backfill_contract'],
                                refs['governance_prefix_recovery_contract'], refs['dashboard_prefix_recovery_contract'],
                                refs['check_transition_recovery_contract'], refs['intermediate_prefix_recovery_contract'],
                                refs['remaining_prefix_recovery_contract'], refs['capacity_repair_contract'],
                                refs['baseline_check_reconciliation_contract']],
            'ordinary_source_effects_and_prohibitions_unchanged': True,
            'current_target_qualified': False, 'all_pending_files_supported': True,
            'technical_qualification_is_not_business_or_import_authority': True,
            'check_transition_decision': 'EXEC-MIGRACIO-TRANSICIONS-CHECK-LAB-2026-10-30-20',
            'approved_check_replacement_steps': [38,78,80,84,85,86,87],
            'approved_check_names': ['chk_withdrawn_auth_state','chk_uc090_review_action'],
            'baseline_check_reconciliation_decision': 'EXEC-MIGRACIO-RECONCILIACIO-BASELINE-CHECKS-LAB-2026-10-30-21',
            'baseline_check_reconciliation_add_only': True,
            'registered_baseline_ledger_is_not_physical_check_equivalence': True,
            'drop_table_or_truncate_allowed': False,
            'application_allowed': False},
        'first_execution_blocker': {'migration_file': first['migration_file'],
                                    'reason': 'CURRENT_TARGET_NOT_INSPECTED_OR_AUTHORIZED_BY_OFFLINE_MATRIX',
                                    'raw_first_source_contains_drop_check': True,
                                    'source': first['canonical_full_file']},
        'general_evidence': refs, 'files': rows,
    }
    if review_profile == 'current90-c22':
        report['routing_review'] = {
            'profile': review_profile, 'notes_path': str(notes_path.relative_to(repo)),
            'preserved_parent': notes['reviewed_parent_notes'], **notes['routing_audit'],
            'reviewed_runtime_evidence_updates': notes['reviewed_runtime_evidence_updates'],
            'reviewed_unknown_file_count': len(notes['reviewed_unknowns']),
            'all_new_routes_have_governance_contract_and_consumer_evidence': True,
            'historical_pr_state_is_not_current_remote_verification': True,
            'unresolved_routing_is_not_automatically_missing_implementation': True}
    elif review_profile in ('current90-c23', 'current90-c24', 'current90-c25', 'current90-c26', 'current90-c27', 'current90-c28', 'current90-c29', 'current90-c30', 'current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
        report['routing_review'] = {
            'profile': review_profile, 'notes_path': str(notes_path.relative_to(repo)),
            **notes['c23_review'], 'reviewed_source_updates': notes['c23_reviewed_source_updates'],
            'all_90_source_review_assignments_classified': True,
            'domain_routing_does_not_approve_functional_effects': True,
            'shared_technical_routing_is_not_a_functional_owner_assignment': True,
            'historic140_data_conversion_or_operational_cutover_approved': False,
            'preserved_c22_matrix_sha256': C22_MATRIX_SHA256}
        report['input_sha256']['preserved_c22_review_notes'] = C22_NOTES_SHA256
        report['input_sha256']['preserved_c22_review_matrix'] = C22_MATRIX_SHA256
        if review_profile in ('current90-c24', 'current90-c25', 'current90-c26', 'current90-c27', 'current90-c28', 'current90-c29', 'current90-c30', 'current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
            report['routing_review']['c23_preserved_parent_notes'] = report['routing_review'].pop('reviewed_parent_notes')
            report['routing_review']['reviewed_source_updates_c23'] = report['routing_review'].pop('reviewed_source_updates')
            report['routing_review'].update(notes['c24_review'])
            report['routing_review']['reviewed_source_updates'] = notes['c24_reviewed_source_updates']
            report['routing_review']['no_new_routing_or_functional_authority'] = True
            report['input_sha256']['preserved_c23_review_notes'] = C23_NOTES_SHA256
            report['input_sha256']['preserved_c23_structural_snapshot'] = C23_MATRIX_SHA256
            if review_profile in ('current90-c25', 'current90-c26', 'current90-c27', 'current90-c28', 'current90-c29', 'current90-c30', 'current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
                report['routing_review']['c24_preserved_parent_notes'] = report['routing_review'].pop('reviewed_parent_notes')
                report['routing_review']['reviewed_source_updates_c24'] = report['routing_review'].pop('reviewed_source_updates')
                report['routing_review'].update(notes['c25_review'])
                report['routing_review']['reviewed_source_updates'] = notes['c25_reviewed_source_updates']
                report['input_sha256']['preserved_c24_review_notes'] = C24_NOTES_SHA256
                if review_profile in ('current90-c26', 'current90-c27', 'current90-c28', 'current90-c29', 'current90-c30', 'current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
                    report['routing_review']['c25_preserved_parent_notes'] = report['routing_review'].pop('reviewed_parent_notes')
                    report['routing_review']['reviewed_source_updates_c25'] = report['routing_review'].pop('reviewed_source_updates')
                    report['routing_review'].update(notes['c26_review'])
                    report['routing_review']['reviewed_source_updates'] = notes['c26_reviewed_source_updates']
                    report['input_sha256']['preserved_c25_review_notes'] = C25_NOTES_SHA256
                    if review_profile in ('current90-c27', 'current90-c28', 'current90-c29', 'current90-c30', 'current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
                        report['routing_review']['c26_preserved_parent_notes'] = report['routing_review'].pop('reviewed_parent_notes')
                        report['routing_review']['reviewed_source_updates_c26'] = report['routing_review'].pop('reviewed_source_updates')
                        report['routing_review'].update(notes['c27_review'])
                        report['routing_review']['reviewed_source_updates'] = notes['c27_reviewed_source_updates']
                        report['input_sha256']['preserved_c26_review_notes'] = C26_NOTES_SHA256
                        if review_profile in ('current90-c28', 'current90-c29', 'current90-c30', 'current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
                            report['routing_review']['c27_preserved_parent_notes'] = report['routing_review'].pop('reviewed_parent_notes')
                            report['routing_review']['reviewed_source_updates_c27'] = report['routing_review'].pop('reviewed_source_updates')
                            report['routing_review'].update(notes['c28_review'])
                            report['routing_review']['reviewed_source_updates'] = notes['c28_reviewed_source_updates']
                            report['input_sha256']['preserved_c27_review_notes'] = C27_NOTES_SHA256
                            if review_profile in ('current90-c29', 'current90-c30', 'current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
                                report['routing_review']['c28_preserved_parent_notes'] = report['routing_review'].pop('reviewed_parent_notes')
                                report['routing_review']['reviewed_source_updates_c28'] = report['routing_review'].pop('reviewed_source_updates')
                                report['routing_review'].update(notes['c29_review'])
                                report['routing_review']['reviewed_source_updates'] = notes['c29_reviewed_source_updates']
                                report['input_sha256']['preserved_c28_review_notes'] = C28_NOTES_SHA256
                                if review_profile in ('current90-c30', 'current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
                                    report['routing_review']['c29_preserved_parent_notes'] = report['routing_review'].pop('reviewed_parent_notes')
                                    report['routing_review']['reviewed_source_updates_c29'] = report['routing_review'].pop('reviewed_source_updates')
                                    report['routing_review'].update(notes['c30_review'])
                                    report['routing_review']['reviewed_source_updates'] = notes['c30_reviewed_source_updates']
                                    report['input_sha256']['preserved_c29_review_notes'] = C29_NOTES_SHA256
                                    if review_profile in ('current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
                                        report['routing_review']['c30_preserved_parent_notes'] = report['routing_review'].pop('reviewed_parent_notes')
                                        report['routing_review']['reviewed_source_updates_c30'] = report['routing_review'].pop('reviewed_source_updates')
                                        report['routing_review'].update(notes['c31_review'])
                                        report['routing_review']['reviewed_source_updates'] = notes['c31_reviewed_source_updates']
                                        report['input_sha256']['preserved_c30_review_notes'] = C30_NOTES_SHA256
                                        if review_profile in ('current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
                                            report['routing_review']['c31_preserved_parent_notes'] = report['routing_review'].pop('reviewed_parent_notes')
                                            report['routing_review']['reviewed_source_updates_c31'] = report['routing_review'].pop('reviewed_source_updates')
                                            report['routing_review'].update(notes['c32_review'])
                                            report['routing_review']['reviewed_source_updates'] = notes['c32_reviewed_source_updates']
                                            report['input_sha256']['preserved_c31_review_notes'] = C31_NOTES_SHA256
                                            if review_profile in ('current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
                                                report['routing_review']['c32_preserved_parent_notes'] = report['routing_review'].pop('reviewed_parent_notes')
                                                report['routing_review']['reviewed_source_updates_c32'] = report['routing_review'].pop('reviewed_source_updates')
                                                report['routing_review'].update(notes['c33_review'])
                                                report['routing_review']['reviewed_source_updates'] = notes['c33_reviewed_source_updates']
                                                report['input_sha256']['preserved_c32_review_notes'] = C32_NOTES_SHA256
                                                if review_profile in ('current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
                                                    report['routing_review']['c33_preserved_parent_notes'] = report['routing_review'].pop('reviewed_parent_notes')
                                                    report['routing_review']['reviewed_source_updates_c33'] = report['routing_review'].pop('reviewed_source_updates')
                                                    report['routing_review'].update(notes['c34_review'])
                                                    report['routing_review']['reviewed_source_updates'] = notes['c34_reviewed_source_updates']
                                                    report['input_sha256']['preserved_c33_review_notes'] = C33_NOTES_SHA256
                                                    if review_profile in ('current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
                                                        report['routing_review']['c34_preserved_parent_notes'] = report['routing_review'].pop('reviewed_parent_notes')
                                                        report['routing_review']['reviewed_source_updates_c34'] = report['routing_review'].pop('reviewed_source_updates')
                                                        report['routing_review'].update(notes['c35_review'])
                                                        report['routing_review']['reviewed_source_updates'] = notes['c35_reviewed_source_updates']
                                                        report['input_sha256']['preserved_c34_review_notes'] = C34_NOTES_SHA256
                                                        if review_profile in ('current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
                                                            report['routing_review']['c35_preserved_parent_notes'] = report['routing_review'].pop('reviewed_parent_notes')
                                                            report['routing_review']['reviewed_source_updates_c35'] = report['routing_review'].pop('reviewed_source_updates')
                                                            report['routing_review'].update(notes['c36_review'])
                                                            report['routing_review']['reviewed_source_updates'] = notes['c36_reviewed_source_updates']
                                                            report['input_sha256']['preserved_c35_review_notes'] = C35_NOTES_SHA256
                                                            if review_profile in ('current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
                                                                report['routing_review']['c36_preserved_parent_notes'] = report['routing_review'].pop('reviewed_parent_notes')
                                                                report['routing_review']['reviewed_source_updates_c36'] = report['routing_review'].pop('reviewed_source_updates')
                                                                report['routing_review'].update(notes['c37_review'])
                                                                report['routing_review']['reviewed_source_updates'] = notes['c37_reviewed_source_updates']
                                                                report['input_sha256']['preserved_c36_review_notes'] = C36_NOTES_SHA256
                                                                if review_profile in ('current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
                                                                    report['routing_review']['c37_preserved_parent_notes'] = report['routing_review'].pop('reviewed_parent_notes')
                                                                    report['routing_review']['reviewed_source_updates_c37'] = report['routing_review'].pop('reviewed_source_updates')
                                                                    report['routing_review'].update(notes['c38_review'])
                                                                    report['routing_review']['reviewed_source_updates'] = notes['c38_reviewed_source_updates']
                                                                    report['input_sha256']['preserved_c37_review_notes'] = C37_NOTES_SHA256
    if review_profile in ('current90-c39', 'current90-c40', 'current90-c41'):
        report['routing_review']['c38_preserved_parent_notes'] = report['routing_review'].pop('reviewed_parent_notes')
        report['routing_review']['reviewed_source_updates_c38'] = report['routing_review'].pop('reviewed_source_updates')
        report['routing_review'].update(notes['c39_review'])
        report['routing_review']['reviewed_source_updates'] = notes['c39_reviewed_source_updates']
        report['input_sha256']['preserved_c38_review_notes'] = C38_NOTES_SHA256
    if review_profile in ('current90-c40', 'current90-c41'):
        report['routing_review']['c39_preserved_parent_notes'] = report['routing_review'].pop('reviewed_parent_notes')
        report['routing_review']['reviewed_source_updates_c39'] = report['routing_review'].pop('reviewed_source_updates')
        report['routing_review'].update(notes['c40_review'])
        report['routing_review']['reviewed_source_updates'] = notes['c40_reviewed_source_updates']
        report['input_sha256']['preserved_c39_review_notes'] = C39_NOTES_SHA256
    if review_profile == 'current90-c41':
        report['routing_review']['c40_preserved_parent_notes'] = report['routing_review'].pop('reviewed_parent_notes')
        report['routing_review']['reviewed_source_updates_c40'] = report['routing_review'].pop('reviewed_source_updates')
        report['routing_review'].update(notes['c41_review'])
        report['routing_review']['reviewed_source_updates'] = notes['c41_reviewed_source_updates']
        report['input_sha256']['preserved_c40_review_notes'] = C40_NOTES_SHA256
    if c43:
        report['coexistence_hold_extension_step'] = 91
        report['prior_current90_plan_preserved'] = True
        report['first90_summary'] = effect_counts(rows[:90])
        report['bounded_recovery_mode']['all_pending_files_supported'] = False
        report['additive_coexistence_hold_stage'] = {
            'canonical_runner_method': 'MigrationRunner::migrateHistoricalCoexistenceHoldMigration',
            'read_only_planner_method': 'MigrationRunner::planHistoricalCoexistenceHoldMigration',
            'requires_exact_registered_predecessor_count': 148,
            'canonical_migration_file': COEXISTENCE_HOLD_EXTENSION,
            'canonical_migration_sha256': C43_REVIEWED_EXTENSIONS[COEXISTENCE_HOLD_EXTENSION],
            'source_evidence': [refs['c43_hold_runner_stage'], refs['c43_hold_migration_guard']],
            'seeds_executed': False, 'hold_activated_by_DDL': False,
            'current_target_qualified': False, 'application_allowed': False}
        report['routing_review'] = {
            'profile': C43_REVIEW_PROFILE, 'notes_path': str(notes_path.relative_to(repo)),
            **notes['c43_review'],
            'reviewed_source_updates': notes['c43_reviewed_source_updates'],
            'first90_classification_preserved': copy.deepcopy(notes['c23_review']['classification']),
            'new_technical_shared_review_files': 1,
            'all_91_source_review_assignments_classified': True,
            'routing_or_technical_source_review_is_not_import_or_activation_authority': True,
            'historical_current90_profiles_require_compatible_source_snapshots': True}
        report['input_sha256']['preserved_c41_review_notes'] = C41_NOTES_SHA256
        report['input_sha256']['preserved_prior_current90_plan'] = sha(preserved_current90_raw)
    return report


def markdown(report):
    if report.get('routing_review', {}).get('profile') == C43_REVIEW_PROFILE:
        return markdown_c43(report)
    summary = report['summary']
    lines = ['# Matriu executiva SIF: fonts pendents i revisió per fitxer', '',
             f"Inventari offline de {report['canonical_files']} fitxers:88 originals, ampliació de capacitat89 i reconciliació additiva de CHECK90. "
             'Sense connexió, execució, seeds o ledger. Reutilitza el manifest estructural original i el seu inspector; '
             'conserva els artefactes88/89 i no exporta SQL alternatiu dels dos fitxers nous.', '',
             f"Snapshot inicial: {report['snapshot_tables']} taules i {report['snapshot_ledger_rows']} migracions al ledger. "
             f"Fitxers amb DROP: {summary['files_with_drop']}; DML persistent: {summary['files_with_persistent_data_writes']}; "
             f"triggers: {summary['files_with_trigger_definitions']}; DDL dinàmic: {summary['files_with_dynamic_ddl']}. "
             f"Routing de revisió encara no acreditat per a {summary['files_without_accredited_review_routing']} fitxers.", '',
             '**Aplicació real autoritzada per aquest inventari: cap.** El mateix MigrationRunner implementa '
             'la qualificació tècnica1–90; per sobre14 només laboratoris aïllats, amb fonts i ledger canònics. '
             'EXEC17 limita les substitucions de cinc triggers; EXEC20 limita set substitucions de dos CHECK. '
             'Els efectes literals dels88 SQL originals continuen inventariats sense reclassificar-los. '
             'El25 pot conservar el dashboard legacy sense CHECK; el88 exigeix el resultat exacte dels vuit CHECK. '
             'El89 amplia ACTION_CODE de30 a64 sense concedir permisos o executar serveis UC090. '
             'El90 afegeix només els CHECK finals absents dels58 fitxers registrats, segons EXEC21; '
             'un ledger històric no acredita equivalència física. Les dades incompatibles queden en revisió. '
             'Aquest compositor no executa les proves natives ni acredita el destí actual.', '',
             'Els88 originals mantenen21 fitxers amb DROP,4 amb DML,12 amb triggers i3 amb DDL dinàmic. '
             'El90 afegeix un quart fitxer dinàmic al conjunt actual, sense nous DROP, DML o triggers.', '',
             'Presència inicial no acredita equivalència física, dependències completes o represa. '
             'El propietari funcional UNKNOWN requereix acreditació; el routing documentat tampoc autoritza aplicar.', '',
             '| Pas | Font canònica completa | Efectes inventariats | Routing acreditat | DDL prèviament declarat |',
             '| --- | --- | --- | --- | --- |']
    if report.get('routing_review', {}).get('profile') == 'current90-c22':
        audit = report['routing_review']
        lines[2:2] = [
            f"Continuació22: {audit['newly_accredited_files']} rutes addicionals acreditades amb decisions, "
            f"contractes i consumidors; UNKNOWN {audit['previous_unknown_files']} → {audit['remaining_unknown_files']}. "
            'Notes i matriu21 preservades. Rutar revisió no aprova efectes, permisos, fiscalitat, DDL o activació. '
            'Les referències de PR són evidència datada del dossier; aquest procés no consulta GitHub. '
            'Tots 65 UNKNOWN inicials estan revisats:59 tenen ruta acreditada i6 conserven UNKNOWN '
            'amb evidència i responsabilitat tècnica separada; cap queda pendent de primera lectura.', '']
    elif report.get('routing_review', {}).get('profile') in ('current90-c23', 'current90-c24', 'current90-c25', 'current90-c26', 'current90-c27', 'current90-c28', 'current90-c29', 'current90-c30', 'current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
        lines[2:2] = ['Continuació23:86 fitxers amb ruta de revisió de domini i4 amb revisió tècnica compartida '
            '(25/88 dashboard,32 mutex i43 prelude dinàmic). Cap font queda sense revisar. '
            '**Això no són90 aprovacions funcionals.** Les quatre rutes tècniques tenen camp i mètrica separats; '
            'no s’inventa un propietari funcional exclusiu. Les notes/matrius22 i els seus sis UNKNOWN auditats '
            'es preserven. La font224 de reclamacions és canònica; conversió històrica140, activació i permisos '
            'continuen separats. El compositor només llegeix fonts, sense connexió, SQL o adopció de ledger.', '']
        if report['routing_review']['profile'] in ('current90-c24', 'current90-c25', 'current90-c26', 'current90-c27', 'current90-c28', 'current90-c29', 'current90-c30', 'current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
            lines[2:2] = ['Continuació24: bindings de governança actualitzats explícitament, amb els rangs i anchors '
                'anteriors preservats. Classificació86/4, rutes, SQL i límits C23 inalterats. '
                'La matriu C23 continua com a snapshot estructural; aquest report privat acredita els bindings actuals, '
                'sense una nova aprovació funcional ni aplicació real.', '']
            if report['routing_review']['profile'] in ('current90-c25', 'current90-c26', 'current90-c27', 'current90-c28', 'current90-c29', 'current90-c30', 'current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
                lines[2:2] = ['Continuació25: quatre referències del registre rebasades amb SHA explícits i un annex '
                    'EXEC25. L’ajust de transport UC011 no modifica la classificació SIF86/4 ni aprova identitats, '
                    'regles financeres, importació o aplicació real. Notes C24 i snapshot estructural C23 preservats.', '']
                if report['routing_review']['profile'] in ('current90-c26', 'current90-c27', 'current90-c28', 'current90-c29', 'current90-c30', 'current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
                    lines[2:2] = ['Continuació26: quatre referències del registre rebasades amb SHA explícits i un annex '
                        'EXEC26. La composició del preparador UC011 no modifica els148 SQL, les90 fonts o la classificació '
                        '86/4. Notes C25 i les evidències anteriors es conserven, sense autoritat econòmica o fiscal nova.', '']
                    if report['routing_review']['profile'] in ('current90-c27', 'current90-c28', 'current90-c29', 'current90-c30', 'current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
                        lines[2:2] = ['Continuació27: quatre referències del registre rebasades amb SHA explícits i un annex '
                            'EXEC27; una única referència del guard d’identitat queda vinculada a la font externa exacta i '
                            'al fitxer complet324, amb prova anterior preservada. El preflight compartit i el rebut final '
                            'de preparació no alteren la classificació SIF86/4 '
                            'ni els148 SQL. Notes C26 i evidències anteriors preservades; cap aplicació real autoritzada.', '']
                        if report['routing_review']['profile'] in ('current90-c28', 'current90-c29', 'current90-c30', 'current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
                            lines[2:2] = ['Continuació28: onze referències completes del guard del primer bloc i una del '
                                'guard de governança vinculades als blobs Git exactes de la continuació externa, més quatre '
                                'fragments preservats del registre i l’annex EXEC28. Notes C27,148 SQL,90 fonts i86/4 '
                                'preservats. La qualificació SQLSTATE i la integritat del paquet preparat no concedeixen '
                                'autoritat funcional, permisos, importació ni aplicació real.', '']
                            if report['routing_review']['profile'] in ('current90-c29', 'current90-c30', 'current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
                                lines[2:2] = ['Continuació29: quatre referències del registre rebasades amb SHA explícits, '
                                    'rangs i anchors preservats, i l’annex EXEC29. L’equivalència temporal dels comparadors '
                                    'offline no altera els148 SQL, les90 fonts, la classificació86/4 o els guards heretats. '
                                    'Notes C28 i evidències anteriors preservades; cap autoritat funcional o aplicació real.', '']
                                if report['routing_review']['profile'] in ('current90-c30', 'current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
                                    lines[2:2] = ['Continuació30: quatre referències del registre rebasades amb SHA explícits, '
                                        'rangs i anchors preservats, i l’annex EXEC30. El postflight offline unificat reutilitza '
                                        'els reconciliadors existents i manté les revisions; no altera els148 SQL, les90 fonts '
                                        'o la classificació86/4. Notes C29 i guards heretats preservats; cap SQL, permís, '
                                        'importació fiscal o aplicació real autoritzada.', '']
    for row in report['files']:
        effects = row['effects_from_existing_inventory']
        tables = sorted({x['table'] for x in effects['direct_structure_objects'] + effects['literal_prepared_structure_objects']})
        bits = [', '.join(tables)] if tables else []
        if effects['drop_operations']: bits.append('DROP:' + str(effects['drop_operations']))
        if effects['persistent_data_write_targets']: bits.append('DML:' + ', '.join(effects['persistent_data_write_targets']))
        if effects['trigger_definitions']: bits.append('triggers:' + str(len(effects['trigger_definitions'])))
        if effects['dynamic_ddl']: bits.append('DDL dinàmic')
        owners = ', '.join(x.get('route', 'UNKNOWN') for x in row['review_owner_routing'])
        if 'functional_routing_audit' in row:
            owners = 'UNKNOWN AUDITAT; revisió tècnica: ' + row['functional_routing_audit']['technical_review_owner']
        if row.get('routing_classification') == 'TECHNICAL_SHARED':
            owners = 'TECHNICAL_SHARED: ' + ', '.join(x['route'] for x in row['technical_shared_review_routing'])
        dependencies = '; '.join(x['table'] + ': ' + x['state'] for x in row['declared_ddl_prerequisites']) or 'Revisar font completa'
        source = row['canonical_full_file']
        lines.append(f"| {row['step']} | [{row['migration_file']}](../../{source['path']}) | {'; '.join(bits) or 'Veure font completa'} | {owners} | {dependencies} |")
    lines += ['', '## Precondicions i recuperació', '',
              'Cada fitxer necessita inventari actual, prova d’equivalència, dades compatibles, '
              'guards canònics i autorització dels efectes complets. MySQL DDL fa commits implícits: '
              'una interrupció no implica rollback. El lock del runner només serialitza runners.', '',
              'Després d’un error: conservar el diagnòstic privat; aturar el procés; capturar estat de lectura '
              'de tots els objectes/dades del fitxer i ledger; revisar amb el propietari. '
              'No repetir DROP/UPDATE/CREATE, reparar dades o marcar aplicat manualment. '
              'Les proves natives de recuperació tenen evidències separades; aquest inventari no les executa ni les acredita.', '',
              '## Casos que exigeixen una revisió específica', '']
    for row in report['files']:
        if row['file_specific_review']:
            lines.append('**`' + row['migration_file'] + '`**')
            lines.append('')
            for note in row['file_specific_review']:
                lines.append('- ' + note)
            lines.append('')
    if report.get('routing_review', {}).get('profile') == 'current90-c22':
        lines += ['## UNKNOWN revisats amb evidència', '',
                  'Responsabilitat tècnica coneguda i consumidor present no acrediten un propietari funcional '
                  'exclusiu o una decisió arquitectònica pendent. No s’infereix absència d’implementació.', '']
        for row in report['files']:
            audit = row.get('functional_routing_audit')
            if audit is None:
                continue
            lines += [f"**Pas {row['step']} — `{row['migration_file']}`**", '',
                      'Revisió tècnica: ' + audit['technical_review_owner'] + '.', '',
                      audit['reason'], '', 'Acció necessària: ' + audit['required_action'], '',
                      'Evidència: ' + '; '.join(
                          f"[{ref['path']}:{ref['lines'][0]}](../../{ref['path']})"
                          for ref in audit['evidence']) + '.', '']
    elif report.get('routing_review', {}).get('profile') in ('current90-c23', 'current90-c24', 'current90-c25', 'current90-c26', 'current90-c27', 'current90-c28', 'current90-c29', 'current90-c30', 'current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
        lines += ['## Contractes tècnics compartits', '',
            'Aquestes quatre files tenen revisió acreditada del contracte físic compartit. '
            'No es compten com a rutes de domini funcional ni concedeixen permisos o activen consumidors.', '']
        for row in report['files']:
            for technical in row['technical_shared_review_routing']:
                lines += [f"**Pas {row['step']} — `{row['migration_file']}`**", '',
                    technical['responsibility'], '', technical['limits'], '',
                    'Evidència: ' + '; '.join(f"[{ref['path']}:{ref['lines'][0]}](../../{ref['path']})"
                        for ref in technical['evidence']) + '.', '']
    lines += ['[Procediment del compositor](MIGRACIO-SIF-MATRIU-EFECTES-2026-10-29.md). '
              'Sense migració real, adopció del ledger o certificació global.', '']
    if report.get('routing_review', {}).get('profile') in ('current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
        lines[2:2] = ['Continuació31: quatre fragments del registre i l’annex EXEC31 vinculats explícitament. '
                      'El contracte WEB nou buit i el diagnòstic GESTIO no alteren els148 SQL SIF, '
                      'les90 fonts o la classificació86/4. Cap autoritat funcional nova o habilitació DEV.', '']
    if report.get('routing_review', {}).get('profile') in ('current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
        lines[2:2] = ['Continuació32: quatre fragments del registre i l’annex EXEC32 vinculats explícitament. '
                      'La cobertura exhaustiva de destins i la selecció explícita de servidors no alteren '
                      'els148 SQL SIF, les90 fonts o la classificació86/4. Cap autoritat funcional nova, '
                      'aprovació de dades o habilitació DEV.', '']
    if report.get('routing_review', {}).get('profile') in ('current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
        lines[2:2] = ['Continuació33: quatre fragments del registre i l’annex EXEC33 vinculats explícitament. '
                      'La verificació offline del paquet preparat no altera els148 SQL SIF, les90 fonts '
                      'o la classificació86/4. Cap autoritat funcional nova, aprovació material, connexió '
                      'o habilitació DEV.', '']
    if report.get('routing_review', {}).get('profile') in ('current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
        lines[2:2] = ['Continuació34: quatre fragments del registre i l’annex EXEC34 vinculats explícitament. '
                      'La vinculació dels plans no fiscals a la identitat del servidor no altera els148 SQL SIF, '
                      'les90 fonts o la classificació86/4. Cap autoritat funcional nova, aprovació material, '
                      'connexió o habilitació DEV.', '']
    if report.get('routing_review', {}).get('profile') in ('current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
        lines[2:2] = ['Continuació35: quatre fragments del registre i l’annex EXEC35 vinculats explícitament. '
                      'El contracte de transport UC011 revisat no altera els148 SQL SIF, les90 fonts '
                      'o la classificació86/4. Cap autoritat funcional nova, importació fiscal, connexió '
                      'o habilitació DEV.', '']
    if report.get('routing_review', {}).get('profile') in ('current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
        lines[2:2] = ['Continuació36: quatre fragments del registre i l’annex EXEC36 vinculats explícitament. '
                      'El perfil global del runner i l’exclusió revisada de la intranet retirada no alteren '
                      'els148 SQL SIF, les90 fonts o la classificació86/4. Cap autoritat funcional nova, '
                      'permís, importació fiscal, connexió o habilitació DEV.', '']
    if report.get('routing_review', {}).get('profile') in ('current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
        lines[2:2] = ['Continuació37: quatre fragments del registre i EXEC37 vinculats explícitament. '
                      'La prevalença aprovada dels originals per als camps no fiscals no altera '
                      'els148 SQL SIF, les90 fonts o la classificació86/4. No autoritza modificar '
                      'factures històriques, importar dades fiscals, activar o aplicar a DEV.', '']
    if report.get('routing_review', {}).get('profile') in ('current90-c38', 'current90-c39', 'current90-c40', 'current90-c41'):
        lines[2:2] = ['Continuació38: quatre fragments del registre i EXEC38 vinculats explícitament. '
                      'La consolidació de branques i el tancament tècnic de polítiques existents no '
                      'alteren els148 SQL SIF, les90 fonts o la classificació86/4. Cap autoritat '
                      'fiscal nova, aplicació a DEV o merge a main.', '']
    if report.get('routing_review', {}).get('profile') in ('current90-c39', 'current90-c40', 'current90-c41'):
        lines[2:2] = ['Continuació39: sis fragments exactes reubicats després de la integració de main '
                      'i EXEC39 vinculats explícitament. Es preserven els148 SQL, les90 fonts '
                      'i la classificació86/4; no s’aprova cap efecte funcional, importació, '
                      'aplicació DEV o activació.', '']
    if report.get('routing_review', {}).get('profile') in ('current90-c40', 'current90-c41'):
        lines[2:2] = ['Continuació40: quatre fragments del registre i EXEC40 vinculats explícitament. '
                      'La preparació de permisos INTRA, de còpies administratives absents i de candidats '
                      'documentals des de la font original no altera els148 SQL SIF, les90 fonts o '
                      'la classificació86/4. El READ de navegació i l’autoritat d’origen confirmats '
                      'no autoritzen un writer fiscal, importacions, aplicació DEV o activació.', '']
    if report.get('routing_review', {}).get('profile') == 'current90-c41':
        lines[2:2] = ['Continuació41: quatre fragments exactes del registre reubicats després de main '
                      'i annex EXEC41 vinculats explícitament. Es preserven els148 SQL, les90 fonts '
                      'i la classificació86/4. Aquest inventari no habilita SQL a DEV, importació '
                      'històrica, activació o registre manual del ledger.', '']
    return '\n'.join(lines)


def markdown_c43(report):
    summary = report['summary']
    lines = ['# Matriu executiva SIF C43:149 fonts i91 pendents', '',
        'Perfil explícit `current91-c43`. Es conserven els148 SQL anteriors i les classificacions '
        'dels primers90 fitxers:86 rutes de domini i4 tècniques compartides. La font149 afegeix '
        'una cinquena ruta tècnica; aquest inventari no concedeix aprovacions funcionals.', '',
        'La migració149 només declara una taula singleton buida i dos triggers de bloqueig '
        "d'assignació de comptadors. No insereix cap hold ACTIVE, seed o registre fiscal i no "
        'modifica numeració o cadena. El mateix MigrationRunner qualifica i registra el fitxer '
        'complet després del postflight, amb148 predecessors exactes; el prefix històric continua '
        'acotat a90. Cap SQL alternatiu executable no és exportat.', '',
        "L'activació persistent exigeix el seu propi pla revisat i drenatge amb LOCK TABLES. "
        'No hi ha alliberament automàtic per caducitat. El permís UC011 dels65 casos continua '
        'requerint font, identitats, servidor, checkpoints i bloqueig efectiu qualificats. '
        'Aturar workers o xarxa i acreditar el hosting són comprovacions separades.', '',
        f"Fonts canòniques revisades: {report['all_canonical_source_files_checked']}; pendents: {report['canonical_files']}; "
        f"domini: {summary['files_with_domain_review_routing']}; tècniques compartides: {summary['files_with_technical_shared_review_routing']}. "
        'Aplicació, importació, activació i adopció manual de ledger autoritzades per aquest report: cap.', '',
        '| Pas | Font canònica | Ruta de revisió | Triggers declarats |',
        '| --- | --- | --- | --- |']
    for row in report['files']:
        triggers = ', '.join(row['effects_from_existing_inventory']['trigger_definitions']) or '—'
        lines.append(f"| {row['step']} | `{row['migration_file']}` | {row['routing_classification']} | {triggers} |")
    return '\n'.join(lines) + '\n'


def write_new(path, raw):
    # Metadata only; refuse replacement to preserve review provenance.
    target = Path(path)
    if target.is_symlink():
        raise Stop('OUTPUT_SYMLINK_REFUSED')
    with target.open('x', encoding='utf8') as stream:
        stream.write(raw)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--checkout', type=Path, default=REPO)
    parser.add_argument('--reviewed-plan', type=Path)
    parser.add_argument('--expected-plan-sha256')
    parser.add_argument('--review-profile', choices=('current90', 'current90-c22', 'current90-c23', 'current90-c24', 'current90-c25', 'current90-c26', 'current90-c27', 'current90-c28', 'current90-c29', 'current90-c30', 'current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38', 'current90-c39', 'current90-c40', 'current90-c41', C43_REVIEW_PROFILE), default=DEFAULT_REVIEW_PROFILE,
                        help='Default C41 remains historical; C43 is explicit opt-in. Historical profiles require compatible source checkouts.')
    parser.add_argument('--out-report', type=Path)
    parser.add_argument('--out-matrix', type=Path)
    args = parser.parse_args()
    try:
        for target in (args.out_report, args.out_matrix):
            if target is not None and (target.exists() or target.is_symlink()):
                raise Stop('REVIEW_OUTPUT_ALREADY_EXISTS')
        if args.out_report is not None and args.out_matrix is not None and args.out_report.resolve() == args.out_matrix.resolve():
            raise Stop('OUTPUT_PATHS_COLLIDE')
        report = compose(args.checkout, args.reviewed_plan, args.expected_plan_sha256,
                         review_profile=args.review_profile)
        if args.out_report is not None:
            write_new(args.out_report, json.dumps(report, ensure_ascii=False, indent=2) + '\n')
        if args.out_matrix is not None:
            write_new(args.out_matrix, markdown(report))
        print(json.dumps({'ok': True, 'files': report['canonical_files'], **report['summary'],
                          'current_authorized_canonical_prefix': 0, 'application_allowed': False}))
        return 0
    except (Stop, OSError, ValueError, KeyError, TypeError, RuntimeError):
        print(json.dumps({'ok': False, 'code': 'SIF_EFFECT_MATRIX_BLOCKED_REVIEW_INPUTS'}), file=sys.stderr)
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
