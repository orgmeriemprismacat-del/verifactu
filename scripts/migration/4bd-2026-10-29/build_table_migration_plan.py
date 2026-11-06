#!/usr/bin/env python3
"""Compile the reviewed table/column migration map from pinned private schemas.

DDL and source code only. No DB connection, row evaluation or migration execution.
The public result contains schema metadata, classifications and evidence hashes;
private input paths and SQL default literals are deliberately omitted.
"""
from __future__ import annotations
import argparse
from collections import Counter
import copy
import fnmatch
import hashlib
import json
from pathlib import Path
import re
import sys

import additive_schema_runner as ddl
import private_io
import sif_snapshot

HERE=Path(__file__).resolve().parent
REPO=HERE.parents[2]
COMPONENTS=('academic.json','economic.json','gestio_admin.json','intra.json','web_content.json')
SCHEMAS={'legacy_gestio':'gestio','intranet_original':'intranet_prisma',
         'web_dev':'web_dev','gestio_dev':'gestio_dev','intra_dev':'intra_dev','sif_dev':'sif_dev'}
CLASSIFICATIONS={'COPY','COPY_AND_DERIVE','SPLIT','OWNER_HANDOFF','EXCLUDE','REVIEW'}
IDENT=re.compile(r'^[A-Za-z_][A-Za-z_0-9]*$')
COLUMN=re.compile(r'^\s*(?:`([^`]+)`|([A-Za-z_][A-Za-z_0-9]*))\s+(.+)$',re.S)
NON_COLUMNS={'PRIMARY','UNIQUE','KEY','INDEX','CONSTRAINT','FOREIGN','CHECK','FULLTEXT','SPATIAL'}

class Stop(RuntimeError):pass

CURRENT_C45_PROFILE='current91-c45'
CURRENT_C45_PROFILE_FILE=HERE/'current_source_profile_c45.json'
CURRENT_C46_PROFILE='current91-c46'
CURRENT_C46_PROFILE_FILE=HERE/'current_source_profile_c46.json'
CURRENT_C50_PROFILE='current91-c50'
CURRENT_C50_PROFILE_FILE=HERE/'current_source_profile_c50.json'
CURRENT_C51_PROFILE='current91-c51'
CURRENT_C51_PROFILE_FILE=HERE/'current_source_profile_c51.json'
C43_CODE_INPUTS_DIGEST='d22ac34943ae891dcf3cbd353f7dfc3348b65044de14a0bd12887eaea4d2455b'
C43_RUNTIME_DIGEST='ea7c0038de1bf090201f199fb5d6324f1351cf13d976de22a989cd048cb312c8'
C43_CONTRACT_DIGEST='3260d47a3bd41f1a7b8deb92acf34c5b466b663aa80ff1d18f798240e2ab9d28'
C45_AUTHORITY=('00-control/01-governanca/EXEC-MIGRACIO-PONT-DOCUMENTAL-I-CONCILIACIO-FONTS-2026-11-05-45.md',
               '44e3e0a5163d77cbbbb09ecedff18e680bbfe4d2a4bd41ccd37bcc7ae80dd804')
C45_REBINDINGS={
 '00-control/01-governanca/registre-decisions.md':('7eb6f828046c973ca3561045b24bc186af348eca7782a5cea3bf6381598d4d0e','60e90fbbbbcb16b53b19eb1ff2399977c936a58672336458a411ffacd2935c2d'),
 'sif/src/Repository/HistoricalInvoiceMigrationRepository.php':('33973dbb22038daf3f384d19854a37a1a06f29ba1413a4ebc82e3e3b7c2281c1','c25958c71a14e3e828ca9a5cba64f04983506ace893e6b618d0037afc28d7578'),
 'web/app/inc/PublicGenericContentPage.php':('fff0261850c0c38987f5ac7e92a481400ecf847f4ad2585c5efe9cdb67da4466','e5b7794ebdeb23439f4a3ee103f8e3f7a22b540b8ee707b30ffd6db552e226f6'),
}
C45_REFERENCE_REBINDINGS={'sif/src/Service/WebSifInvoiceBridgeReadService.php':
    {'before':'c368d1529a281a7cae4881d19011c736e87a3fa7be990f1873c8fff262e8eacb',
     'after':'7b50d0af90c826a6c3417bfaf59b5f6f62dc287d236a4d48413580e303530783'}}
C46_AUTHORITY=('00-control/01-governanca/EXEC-MIGRACIO-LOT-DOCUMENTAL-R10-SEPARAT-2026-11-05-46.md',
               'f2b19735dc4ba0458e45870f72ddadf779e95f218fa7061dc05110557e5c2265')
C46_ADDITIONAL_AUTHORITIES={
 '00-control/01-governanca/EXEC-MIGRACIO-RETORNS-LEGACY-ACREDITATS-2026-11-05-47.md':
    '246461f21975effd2a0e2c991dbd52e9abc92f16ca4460e14ba321dade942767',
 '00-control/01-governanca/EXEC-MIGRACIO-BESCANVIS-REGAL-PREPAGATS-2026-11-05-48.md':
    '49fbd41c5121f97b776fc715b792a64819e22b651dd0ae3d03953dfb2cc233d7',
 '00-control/01-governanca/EXEC-MIGRACIO-RETORNS-RESIDUALS-ACREDITATS-2026-11-05-49.md':
    '2ae59b7b085a68339f7b648213ce2bcf78f6fe36890e230e7184c862d35b37ae'}
C46_REBINDINGS={**C45_REBINDINGS,
 '00-control/01-governanca/registre-decisions.md':(C45_REBINDINGS['00-control/01-governanca/registre-decisions.md'][0],
    '25ea79b1e48ce15ebee510f838663620ecc0041a90f15970ee32813b1b4d10fd')}
C46_REFERENCE_REBINDINGS={'sif/src/Service/WebSifInvoiceBridgeReadService.php':
    {'before':C45_REFERENCE_REBINDINGS['sif/src/Service/WebSifInvoiceBridgeReadService.php']['before'],
     'after':'b4cf49fe78ec979ccc799affb03024fa2aa1678ca555d9e3b136c19a6ff8a499'}}
C50_PARENT_PROFILE={'profile':CURRENT_C46_PROFILE,
    'path':'scripts/migration/4bd-2026-10-29/current_source_profile_c46.json',
    'sha256':'50caca236b576722d9d191b6e4e8c81d1597d8cdef8259308c85d1ed59755d64'}
C50_AUTHORITY=('00-control/01-governanca/EXEC-MIGRACIO-DOCUMENTS-RESIDUALS-I-FAMILIES-COMPLETES-2026-11-05-50.md',
    '6b32f58defecaa3fea7a994730765b863789c2fd7c1b409135ae61f6fb9bd270')
C50_ADDITIONAL_AUTHORITIES={C46_AUTHORITY[0]:C46_AUTHORITY[1],**C46_ADDITIONAL_AUTHORITIES,
    '00-control/01-governanca/DEC-UC011-HISTORICAL-BEFOREPAYMENT-ARCHIVE8-2026-11-05-01.md':
        '4f4d611a3206b828437f30002c56934e652c16ab31de73071e989d50bbb3ce01',
    '00-control/01-governanca/DEC-UC011-HISTORICAL-R-CLASSIFICATION-2026-11-05-02.md':
        'a94b7ff4b421f096ee79e024ae28141b65c7ff80981d66dc1b8ef413c678dbf2',
    '00-control/01-governanca/DEC-UC011-HISTORICAL-R-CLASSIFICATION-ADDENDUM-2026-11-05-03.md':
        '1a04a87bb5c448adcf950925fb91a1d60a45340b7affe0d297b295052b994cda',
    '00-control/01-governanca/DEC-UC011-HISTORICAL-DUPLICATE-ANNULMENTS-2026-11-05-01.md':
        '0c877c11a2ede332fcbef0a6c9544f46ffa63f702360178c476723a5a7cb04c1',
    '00-control/01-governanca/DEC-UC011-HISTORICAL-LINEAGE-CORRECTION-2026-11-05-01.md':
        '791da4c8a78bbf68e41a855f1e2dab2b4b833183600b480b3ba94c7710be3e95'}
C50_REBINDINGS={**C46_REBINDINGS,
    '00-control/01-governanca/registre-decisions.md':(
        C46_REBINDINGS['00-control/01-governanca/registre-decisions.md'][0],
        'df5edff77ebde55e1e1569bb2d87f2a7357d9af2b7ee536b05b1e81587fffa77'),
    'sif/scripts/process-historical-invoice-migration.php':(
        'ae5be6b690749e04d69bfb1acfa38f779c222e8d6853608511fdabaa07c24782',
        '5e56a55be29a0ae0c97da5209bef1ebc012ecdeb67c99858ddbf0d266b02270d')}
C50_RUNTIME_REBINDINGS={
    '../../../sif/src/Service/HistoricalInvoiceMigrationService.php':{
        'before':'9cc669fb12d226447e130eec0f945746dc8198a7e69a10d3f066f69ef236aa9a',
        'after':'7661cefc15b7a2e07e7996c2a8d06795dc718ded5d0d2f82bc7a481d321ba793'},
    '../../../sif/scripts/process-historical-invoice-migration.php':{
        'before':C50_REBINDINGS['sif/scripts/process-historical-invoice-migration.php'][0],
        'after':C50_REBINDINGS['sif/scripts/process-historical-invoice-migration.php'][1]}}
C50_CONTRACT_REBINDINGS={
    '../../../sif/src/Repository/InvoiceReadRepository.php':{
        'before':'51a24fe059616b6fb4e8b84609a4ce4b81343142130c806416c7432f4596921a',
        'after':'8ccd6c5c4a6642b974d1a4b8101a675ed8928e468096cdffca9febeca04a038a'}}
C50_ADDITIONAL_SOURCE_PINS={
    "sif/src/Contract/InvoiceVisibilityPolicyInterface.php": "6c76d7866932a2123e1c8c756a6ae77bb7cf2d925d12d10f1512556c6c980271",
    "sif/src/Domain/DecimalAmount.php": "a89f9f0b12158607bd522c37c331a8270f385a0bb64478c1e82015b4b6df8a2a",
    "sif/src/Repository/PaymentActionEventWriter.php": "8fed2860227142d7fcd88fd4f46250c897456de81865ddda3e7fefde48ec5ca4",
    "sif/src/Service/InvoiceQueryCriteriaValidator.php": "45e3e2f5133d45bed712967d531a8d1271c610d8dd7a9ec9a07c0579fd880584",
    "sif/src/Service/PaymentActionAttempt.php": "3a5676dbb3472f5c28efe436d80680a98a5f72471651883e548144db622453b1",
    "sif/src/Service/PaymentActionGateway.php": "9926c4386a16853983abf39c0b0f77f71bee331e1ac1cbb320d6b6ab0f1663ae",
    "sif/src/Service/RectificationDecisionFingerprint.php": "12dc49f441a0432dc3d7854697d25671c59985e32908fe247c3c136b1ad6d7a0",
    "sif/src/Service/ResolvedInvoiceVisibilityPolicy.php": "d4d82ada33cb12785daa9e1ad3af7a8c0bc1c88e216b038521e3ccb59e310c8d",
    "scripts/migration/compare_4bd_reproduction.py": "a3a768b83cbe1857996437c4be29a8844a822eeb7ece1a30d523a8fcf1ead389",
    "sif/config/pay-domain-deployment.json": "72d91971a8787a1a6908fa8297a3fa23243774dbcd0af81f5b824cc5029dc821",
    "sif/database/diagnostics/2026_11_05_uc011_historical_source_closure_readonly.sql": "ee547668e32733f221fa02c81b614564099835b520a6960c56e8d4fa9bb97db3",
    "sif/scripts/annotate-historical-invoice-duplicates.php": "11804bf49f83ca42df5db7a14eac47ec549cb8b35e43a767c2da7db86ad85633",
    "sif/scripts/postflight-uc011-historical-source-closure.php": "8e0c0ac60e8501b67e10b91da93df6155ed011b40f4a6f554a257eab29b971e8",
    "sif/scripts/process-historical-lineage-annotations.php": "a53c31e63237bce56c981ad573d0113d84afb3c92cb6ff7862fe04a2b94b4e74",
    "sif/src/Service/HistoricalInvoiceDuplicateAnnotationPolicy.php": "8a4d6325860db857acead7b0dc8270b6d9ff46cd44ad6bc5daf95056527c6d32",
    "sif/src/Service/HistoricalInvoiceDuplicateAnnotationService.php": "1718a8e75fb346801f539c61eae92f325d6e40c1a47f58f4aecb068554740b41",
    "sif/src/Service/HistoricalInvoiceDuplicateReadModel.php": "fed97cbcd33b5a605752e30966c722ba4cf7a304532b8828ed3ec65f85ed135f",
    "sif/src/Service/HistoricalInvoiceFiniteArchivePermit.php": "2ee75020235c237cf92f7f03b1f02e7772f24b625cbd27714770af85bd44382e",
    "sif/src/Service/HistoricalInvoiceGlobalPostflight.php": "b1218b455c0eda44165b048900e0cc879b75536d17105d7f1d49f913bb32ea0d",
    "sif/src/Service/HistoricalInvoiceLineageCorrectionPermit.php": "5fa61f629819343b5d58199cbd45f6eace5318af1cf45d69e6383de6685c1d54",
    "sif/src/Service/HistoricalInvoiceLineageCorrectionReadModel.php": "2c5fd44f76a4c3ff30860aa0331dae7ad4bf03ceab957bc160fb3b474af8f88d",
    "sif/src/Service/HistoricalInvoiceLineageCorrectionService.php": "4397a0a36b505e99a141d1dafd74db281150ac6c9d7e944a535d1ab4724e9b4e",
    "sif/src/Service/InvoiceQueryService.php": "59ce865daa70494aa3f6c24d725a7abcc45c4f3377a6bad45ed0bed48b94fb7d",
    "sif/src/Service/WebInvoiceHistoricalPlanPreparation.php": "17431cbbf3a46fda0a902f5e651b3382b0da9e40d20b60d952c01204e2ca8a44",
    "sif/src/Service/WebSifInvoiceBridgePlanner.php": "40c37bee3d5dbf556978e4fad87c9603f521163b8f8fc0dd394f3c8fe3dfec51"
}
C50_REFERENCE_REBINDINGS={
    "sif/src/Service/WebSifInvoiceBridgeReadService.php": {
        "before": "c368d1529a281a7cae4881d19011c736e87a3fa7be990f1873c8fff262e8eacb",
        "after": "1eb3eee13d2f7a80eca0b39513d705b2bc034a83510d1e4482639df4f874bbc3"
    },
    "sif/src/Repository/StudentEconomicReadRepository.php": {
        "before": "20b66a7805128489d80c4aace5e9bc35d0fc66723ae71e3f54582f1a3743deba",
        "after": "64ff0dfe1037c1169fad148158805f7781ddfcdbb86389fb6aed58553142789e"
    },
    "sif/src/Service/StudentEconomicReadService.php": {
        "before": "df04543024b5124cf1db89b66a33df28e08cf25bca6aa38107babbb167993ce7",
        "after": "d00a0114c53c4dac2485a45d634329cc50abc96d76a4c151159dc91e36894331"
    }
}

C50_REFERENCE_EVIDENCE_REBINDINGS={
    'explicit_enrollment_sources:0':{
        'path':'sif/src/Service/WebSifInvoiceBridgeReadService.php',
        'anchor':"'INSCRIPCIO'",'before_lines':[59,97],'after_lines':[161,199]},
    'invoice_relation_uuid:0':{
        'path':'sif/src/Service/WebSifInvoiceBridgeReadService.php',
        'anchor':'WHERE UUID_FACTURA','before_lines':[37,61],'after_lines':[144,168]}}


C51_PARENT_PROFILE={'profile':CURRENT_C50_PROFILE,
    'path':'scripts/migration/4bd-2026-10-29/current_source_profile_c50.json',
    'sha256':'8849d3bfc18edf7e7ddd4df5928fa363fc317aacffeba36680f331c7bc5f5d97'}
C51_AUTHORITY=('00-control/01-governanca/EXEC-MIGRACIO-APLICACIO-DEV-ACOTADA-2026-11-06-51.md',
    'b8cd2325d45d38a317acaf6f0c15d05cd9110dbe2d50d4dedc4f82833c0e3485')
C51_ADDITIONAL_AUTHORITIES={C50_AUTHORITY[0]:C50_AUTHORITY[1],**C50_ADDITIONAL_AUTHORITIES}
C51_REBINDINGS={'00-control/01-governanca/registre-decisions.md': ('7eb6f828046c973ca3561045b24bc186af348eca7782a5cea3bf6381598d4d0e',
                                                    '1bd70e091b8154b71d6178cf5cfdb4ba92a7121fdeea6ecfeabb00efc2ce6832'),
 'sif/scripts/process-historical-invoice-migration.php': ('ae5be6b690749e04d69bfb1acfa38f779c222e8d6853608511fdabaa07c24782',
                                                          '5e56a55be29a0ae0c97da5209bef1ebc012ecdeb67c99858ddbf0d266b02270d'),
 'sif/src/Database/MigrationRunner.php': ('4efc21d4fc2307af30e6b492d1e70145dbe1173a0172b24fcfd90590e5c5599b',
                                          '97028bec5b6c4f4b4e68ec8d6fe3b88af45e027bd53e769b8121b786e72dc3f0'),
 'sif/src/Repository/HistoricalInvoiceMigrationRepository.php': ('33973dbb22038daf3f384d19854a37a1a06f29ba1413a4ebc82e3e3b7c2281c1',
                                                                 'c25958c71a14e3e828ca9a5cba64f04983506ace893e6b618d0037afc28d7578'),
 'web/app/inc/PublicGenericContentPage.php': ('fff0261850c0c38987f5ac7e92a481400ecf847f4ad2585c5efe9cdb67da4466',
                                              'e5b7794ebdeb23439f4a3ee103f8e3f7a22b540b8ee707b30ffd6db552e226f6')}
C51_RUNTIME_REBINDINGS={'../../../sif/scripts/apply-structure-migration-prefix.php': {'after': '43896901faf5ae69f5126443066899e620462fac292099a1789b2ceee0ab8405',
                                                               'before': 'a48d919d34ef69c2dac47684d1ca17db38048bb5be25fd69176696b69cddc517'},
 '../../../sif/scripts/process-historical-invoice-migration.php': {'after': '5e56a55be29a0ae0c97da5209bef1ebc012ecdeb67c99858ddbf0d266b02270d',
                                                                   'before': 'ae5be6b690749e04d69bfb1acfa38f779c222e8d6853608511fdabaa07c24782'},
 '../../../sif/src/Database/HistoricalInvoiceCoexistenceHoldMigrationGuard.php': {'after': '7d9ba5d250e790ee3634335a3f259f711e58fe428a7199e0aa6fddd49ecf2e61',
                                                                                  'before': '21e3beccfae1b9745035013c6d0bdd468401dfd4ebeb671d0f0b9d784332f6db'},
 '../../../sif/src/Database/MigrationRunner.php': {'after': '97028bec5b6c4f4b4e68ec8d6fe3b88af45e027bd53e769b8121b786e72dc3f0',
                                                   'before': '4efc21d4fc2307af30e6b492d1e70145dbe1173a0172b24fcfd90590e5c5599b'},
 '../../../sif/src/Database/StructureAdditivePrefixGuard.php': {'after': 'b3eb1792a9409f21ed0027a6b12f874aa01461f79cd2461c26a0e9243b561497',
                                                                'before': 'b2cde754a6cf9063d2000c243349c3f1b167bc5b298014d9f07dfb6e3b8862f4'},
 '../../../sif/src/Database/StructureCheckTransitionGuard.php': {'after': 'fd2ba696093c33268f5032091b15054e849eb873f4bb7fbe38cdd5a96f85efc9',
                                                                 'before': '0c0fdcdeb2232f415bbb640c65a66d881f058f3c38cbc13e34e02ebb96cae8e8'},
 '../../../sif/src/Database/StructureRemainingPrefixGuard.php': {'after': 'e2af8a856ac80b622b244b68b8427472c83e097d520fa5689cd3cacfa8167e18',
                                                                 'before': '46a2f45ec8866806b624d32b2ccd42758344fd3ae170004221e7dd49f1305283'},
 '../../../sif/src/Database/Uc010GovernancePrefixRecoveryGuard.php': {'after': '40ff303629c653ae75a8fc8e10e962186d8cfe5d1aa6958840ece61863aa46b6',
                                                                      'before': '5bbf6977b1da5e38002db08a52820fe6456cf2999d3f86b23cf985548c5808cd'},
 '../../../sif/src/Database/Uc010MigrationSafetyGuard.php': {'after': '1b2c25b7abbdf17b72df5141908d70b9b1f87594e057658e63b978e8bee435d2',
                                                             'before': '81ee6741e0984c918e112d2f375a1867280a66a99e2e2260c0f0830c501cdacd'},
 '../../../sif/src/Database/Uc090ReviewerActionCapacityMigrationGuard.php': {'after': '3be84475ac3d79a1bcb5cca0d1a937cac3f3043f31d448b1a9b9f5928d036da6',
                                                                             'before': '4627ee99666a8a1b569b10b1cb07c095a42e7d21717bbfc8a6ab5dfae14e1986'},
 '../../../sif/src/Service/HistoricalInvoiceMigrationService.php': {'after': '7661cefc15b7a2e07e7996c2a8d06795dc718ded5d0d2f82bc7a481d321ba793',
                                                                    'before': '9cc669fb12d226447e130eec0f945746dc8198a7e69a10d3f066f69ef236aa9a'}}
C51_ADDITIONAL_SOURCE_PINS={'scripts/migration/4bd-2026-10-29/current_source_profile_c46.json': '50caca236b576722d9d191b6e4e8c81d1597d8cdef8259308c85d1ed59755d64',
 'scripts/migration/compare_4bd_reproduction.py': 'a2b29ca076dd20b975164c4c3ff14b27a281308c8c789cbc309b994453369bd2',
 'sif/config/pay-domain-deployment.json': '72d91971a8787a1a6908fa8297a3fa23243774dbcd0af81f5b824cc5029dc821',
 'sif/database/diagnostics/2026_11_05_uc011_historical_source_closure_readonly.sql': 'ee547668e32733f221fa02c81b614564099835b520a6960c56e8d4fa9bb97db3',
 'sif/scripts/annotate-historical-invoice-duplicates.php': '11804bf49f83ca42df5db7a14eac47ec549cb8b35e43a767c2da7db86ad85633',
 'sif/scripts/postflight-uc011-historical-source-closure.php': '8e0c0ac60e8501b67e10b91da93df6155ed011b40f4a6f554a257eab29b971e8',
 'sif/scripts/process-historical-lineage-annotations.php': 'a53c31e63237bce56c981ad573d0113d84afb3c92cb6ff7862fe04a2b94b4e74',
 'sif/src/Contract/InvoiceVisibilityPolicyInterface.php': '6c76d7866932a2123e1c8c756a6ae77bb7cf2d925d12d10f1512556c6c980271',
 'sif/src/Database/StructureDevTransitionAuthority.php': 'acfd4f9da46763b99fed8bf5848a15eafcf8f2b88ffe224bcd7bfbf154742516',
 'sif/src/Domain/DecimalAmount.php': 'a89f9f0b12158607bd522c37c331a8270f385a0bb64478c1e82015b4b6df8a2a',
 'sif/src/Repository/PaymentActionEventWriter.php': '8fed2860227142d7fcd88fd4f46250c897456de81865ddda3e7fefde48ec5ca4',
 'sif/src/Service/HistoricalInvoiceDuplicateAnnotationPolicy.php': '8a4d6325860db857acead7b0dc8270b6d9ff46cd44ad6bc5daf95056527c6d32',
 'sif/src/Service/HistoricalInvoiceDuplicateAnnotationService.php': '1718a8e75fb346801f539c61eae92f325d6e40c1a47f58f4aecb068554740b41',
 'sif/src/Service/HistoricalInvoiceDuplicateReadModel.php': 'fed97cbcd33b5a605752e30966c722ba4cf7a304532b8828ed3ec65f85ed135f',
 'sif/src/Service/HistoricalInvoiceFiniteArchivePermit.php': '2ee75020235c237cf92f7f03b1f02e7772f24b625cbd27714770af85bd44382e',
 'sif/src/Service/HistoricalInvoiceGlobalPostflight.php': 'b1218b455c0eda44165b048900e0cc879b75536d17105d7f1d49f913bb32ea0d',
 'sif/src/Service/HistoricalInvoiceLineageCorrectionPermit.php': '5fa61f629819343b5d58199cbd45f6eace5318af1cf45d69e6383de6685c1d54',
 'sif/src/Service/HistoricalInvoiceLineageCorrectionReadModel.php': '2c5fd44f76a4c3ff30860aa0331dae7ad4bf03ceab957bc160fb3b474af8f88d',
 'sif/src/Service/HistoricalInvoiceLineageCorrectionService.php': '4397a0a36b505e99a141d1dafd74db281150ac6c9d7e944a535d1ab4724e9b4e',
 'sif/src/Service/InvoiceQueryCriteriaValidator.php': '45e3e2f5133d45bed712967d531a8d1271c610d8dd7a9ec9a07c0579fd880584',
 'sif/src/Service/InvoiceQueryService.php': '59ce865daa70494aa3f6c24d725a7abcc45c4f3377a6bad45ed0bed48b94fb7d',
 'sif/src/Service/PaymentActionAttempt.php': '3a5676dbb3472f5c28efe436d80680a98a5f72471651883e548144db622453b1',
 'sif/src/Service/PaymentActionGateway.php': '9926c4386a16853983abf39c0b0f77f71bee331e1ac1cbb320d6b6ab0f1663ae',
 'sif/src/Service/RectificationDecisionFingerprint.php': '12dc49f441a0432dc3d7854697d25671c59985e32908fe247c3c136b1ad6d7a0',
 'sif/src/Service/ResolvedInvoiceVisibilityPolicy.php': 'd4d82ada33cb12785daa9e1ad3af7a8c0bc1c88e216b038521e3ccb59e310c8d',
 'sif/src/Service/WebInvoiceHistoricalPlanPreparation.php': '17431cbbf3a46fda0a902f5e651b3382b0da9e40d20b60d952c01204e2ca8a44',
 'sif/src/Service/WebSifInvoiceBridgePlanner.php': '40c37bee3d5dbf556978e4fad87c9603f521163b8f8fc0dd394f3c8fe3dfec51'}
C51_LIMITS={
    'SQL_inventory_changed':False,
    'canonical_runner_or_ledger_changed':True,
    'canonical_runner_extension':'EXACT_REVIEWED_DEV_TRANSITION_AUTHORITY',
    'canonical_ledger_semantics_changed':False,
    'effective_PHP_contract_rebindings':1,
    'frozen_contract58_map_preserved':True,
    'historical_sources_and_artifacts_rewritten':False,
    'new_business_authority':False,
    'development_DROP_approval_embedded':False,
    'old90_is_not_complete_C51_operational_source_closure':True}

def sha(path):
    return sif_snapshot.sha256(path)

def fingerprint(value):
    return hashlib.sha256(json.dumps(value,sort_keys=True,separators=(',',':'),ensure_ascii=False).encode()).hexdigest()

def current_source_profile(profile='current91-c43',external_sha256=None,*,repo=REPO):
    """Qualify a named, closed source overlay without modifying historical pins."""
    if profile=='current91-c43':
        if external_sha256 is not None:raise Stop('C43_DEFAULT_DOES_NOT_ACCEPT_C45_PROFILE_HASH')
        return None
    if profile not in (CURRENT_C45_PROFILE,CURRENT_C46_PROFILE,CURRENT_C50_PROFILE,CURRENT_C51_PROFILE):
        raise Stop('EXPLICIT_C45_SOURCE_PROFILE_SHA256_REQUIRED')
    tag=profile.rsplit('-',1)[1].upper()
    c50_family=tag in ('C50','C51')
    parent_info=C51_PARENT_PROFILE if tag=='C51' else C50_PARENT_PROFILE
    runtime_changes=C51_RUNTIME_REBINDINGS if tag=='C51' else C50_RUNTIME_REBINDINGS
    authority={'C45':C45_AUTHORITY,'C46':C46_AUTHORITY,'C50':C50_AUTHORITY,'C51':C51_AUTHORITY}[tag]
    additional_authorities={'C45':{},'C46':C46_ADDITIONAL_AUTHORITIES,
                            'C50':C50_ADDITIONAL_AUTHORITIES,'C51':C51_ADDITIONAL_AUTHORITIES}[tag]
    rebindings={'C45':C45_REBINDINGS,'C46':C46_REBINDINGS,'C50':C50_REBINDINGS,'C51':C51_REBINDINGS}[tag]
    reference_rebindings={'C45':C45_REFERENCE_REBINDINGS,'C46':C46_REFERENCE_REBINDINGS,
                          'C50':C50_REFERENCE_REBINDINGS,'C51':C50_REFERENCE_REBINDINGS}[tag]
    additional_sources=(C51_ADDITIONAL_SOURCE_PINS if tag=='C51' else C50_ADDITIONAL_SOURCE_PINS) if c50_family else {}
    if not isinstance(external_sha256,str) or re.fullmatch('[a-f0-9]{64}',external_sha256) is None:
        raise Stop('EXPLICIT_'+tag+'_SOURCE_PROFILE_SHA256_REQUIRED')
    path=Path(repo)/('scripts/migration/4bd-2026-10-29/current_source_profile_'+tag.lower()+'.json')
    if path.is_symlink() or not path.is_file() or sha(path)!=external_sha256:raise Stop(tag+'_SOURCE_PROFILE_HASH_CHANGED')
    if c50_family:
        def unique_profile_pairs(pairs):
            result={}
            for key,value in pairs:
                if key in result:raise Stop(tag+'_SOURCE_PROFILE_DUPLICATE_KEY')
                result[key]=value
            return result
        document=json.loads(path.read_text(),object_pairs_hook=unique_profile_pairs)
    else:document=json.loads(path.read_text())
    if document.get('format')!='PRISMA_REVIEWED_CURRENT_SOURCE_PROFILE_V1' or document.get('profile')!=profile or \
       document.get('canonical_base')!='b09f9272d346cfb4f387a211ea3e6f71e151e852' or \
       document.get('authority')!={'path':authority[0],'sha256':authority[1]}:
        raise Stop(tag+'_SOURCE_PROFILE_AUTHORITY_CHANGED')
    if document.get('additional_authorities',{})!=additional_authorities:
        raise Stop(tag+'_SOURCE_PROFILE_ADDITIONAL_AUTHORITIES_CHANGED')
    if c50_family:
        if document.get('parent_profile')!=parent_info:
            raise Stop(tag+'_SOURCE_PROFILE_PARENT_CHANGED')
        parent=Path(repo)/parent_info['path']
        if parent.is_symlink() or not parent.is_file() or sha(parent)!=parent_info['sha256']:
            raise Stop(tag+'_FROZEN_PARENT_PROFILE_CHANGED')
        parent_document=json.loads(parent.read_text())
        if document.get('additional_source_pins')!=additional_sources:
            raise Stop(tag+'_UNREVIEWED_ADDITIONAL_SOURCE')
        if document.get('runtime_rebindings')!=runtime_changes:
            raise Stop(tag+'_UNREVIEWED_RUNTIME_REBINDING')
    if tag=='C51' and document.get('limits')!=C51_LIMITS:
        raise Stop('C51_REVIEWED_LIMITS_CHANGED')
    baseline=document.get('baseline_code_inputs',{})
    runtime_baseline=document.get('baseline_runtime_pins',{})
    contracts=document.get('contract_pins',{})
    if len(baseline)!=350 or fingerprint(baseline)!=C43_CODE_INPUTS_DIGEST or \
       len(runtime_baseline)!=90 or fingerprint(runtime_baseline)!=C43_RUNTIME_DIGEST or \
       len(contracts)!=58 or fingerprint(contracts)!=C43_CONTRACT_DIGEST:
        raise Stop(tag+'_FROZEN_C43_BASELINE_CHANGED')
    effective_contracts=dict(contracts)
    if c50_family:
        if document.get('contract_rebindings')!=C50_CONTRACT_REBINDINGS:
            raise Stop(tag+'_UNREVIEWED_CONTRACT_REBINDING')
        for name,change in C50_CONTRACT_REBINDINGS.items():
            if contracts.get(name)!=change['before'] or parent_document['contract_pins'].get(name)!=change['before']:
                raise Stop(tag+'_CONTRACT_REBINDING_BASELINE_CHANGED')
            effective_contracts[name]=change['after']
    wanted={key:{'before':old,'after':new} for key,(old,new) in rebindings.items()}
    if document.get('code_rebindings')!=wanted:raise Stop(tag+'_UNREVIEWED_CODE_REBINDING')
    if document.get('reference_php_rebindings')!=reference_rebindings:raise Stop(tag+'_UNREVIEWED_REFERENCE_REBINDING')
    if c50_family and document.get('reference_evidence_rebindings')!=C50_REFERENCE_EVIDENCE_REBINDINGS:
        raise Stop(tag+'_UNREVIEWED_REFERENCE_EVIDENCE_REBINDING')
    current=dict(baseline)
    for key,(old,new) in rebindings.items():
        if current.get(key)!=old:raise Stop(tag+'_REBINDING_BASELINE_CHANGED')
        current[key]=new
    runtime=document.get('runtime_pins',{})
    allowed={'build_table_migration_plan.py','prepare_four_db_migration.py','reconcile_current_references.py',
             '../../../sif/src/Repository/HistoricalInvoiceMigrationRepository.php'}
    if c50_family:allowed|=set(runtime_changes)
    if set(runtime)!=set(runtime_baseline) or {key for key in runtime if runtime[key]!=runtime_baseline[key]}!=allowed or \
       runtime.get('../../../sif/src/Repository/HistoricalInvoiceMigrationRepository.php')!=rebindings['sif/src/Repository/HistoricalInvoiceMigrationRepository.php'][1]:
        raise Stop(tag+'_UNREVIEWED_RUNTIME_DELTA')
    if c50_family:
        for name,change in runtime_changes.items():
            parent_expected=(C50_RUNTIME_REBINDINGS[name]['after'] if tag=='C51' and name in C50_RUNTIME_REBINDINGS else change['before'])
            if parent_document['runtime_pins'].get(name)!=parent_expected or runtime.get(name)!=change['after']:
                raise Stop(tag+'_UNREVIEWED_RUNTIME_REBINDING')
    # The preparer is itself one catalog evidence source. Its explicit profile
    # implementation is bound by the 90-runtime inventory, without a hash cycle.
    implementation_rebindings={'scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py':
        {'before':baseline['scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py'],
         'after':runtime['prepare_four_db_migration.py']}}
    current['scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py']=runtime['prepare_four_db_migration.py']
    here=Path(repo)/'scripts/migration/4bd-2026-10-29'
    for names,base in ((current,Path(repo)),(runtime,here),(effective_contracts,here),
                       ({key:value['after'] for key,value in reference_rebindings.items()},Path(repo)),
                       ({authority[0]:authority[1],**additional_authorities},Path(repo)),
                       (additional_sources,Path(repo))):
        for name,digest in names.items():
            target=base/name
            if not isinstance(digest,str) or re.fullmatch('[a-f0-9]{64}',digest) is None or target.is_symlink() or not target.is_file() or sha(target)!=digest:
                raise Stop(tag+'_CURRENT_SOURCE_CHANGED:'+name)
            if c50_family and Path(repo).resolve() not in target.resolve(strict=True).parents:
                raise Stop(tag+'_CURRENT_SOURCE_OUTSIDE_CHECKOUT:'+name)
    for directory in ('sif/database/migrations','gestio/database/migrations'):
        expected={name for name in current if name.startswith(directory+'/')}
        actual={str(p.relative_to(repo)) for p in (Path(repo)/directory).glob('*.sql')}
        if actual!=expected:raise Stop(tag+'_CANONICAL_SQL_INVENTORY_CHANGED')
    binding={'profile':profile,'sha256':external_sha256,'authority':document['authority'],
            'canonical_base':document['canonical_base'],'code_input_count':350,'runtime_pin_count':90,
            'contract_pin_count':58,'code_rebindings':wanted,
            'reference_php_rebindings':reference_rebindings,
            'implementation_code_rebindings':implementation_rebindings,'new_business_authority':False}
    if additional_authorities:binding['additional_authorities']=dict(additional_authorities)
    if c50_family:
        binding['parent_profile']=dict(parent_info)
        binding['runtime_rebindings']=copy.deepcopy(runtime_changes)
        binding['contract_rebindings']=copy.deepcopy(C50_CONTRACT_REBINDINGS)
        binding['reference_evidence_rebindings']=copy.deepcopy(C50_REFERENCE_EVIDENCE_REBINDINGS)
        binding['additional_source_pins']=dict(additional_sources)
    return binding

def rebound_components(components,binding):
    if binding is None:return components
    result=copy.deepcopy(components)
    for _,document in result:
        for path,digest in list(document.get('consumer_code_sha256',{}).items()):
            if path in binding['code_rebindings']:
                old,new=(binding['code_rebindings'][path][key] for key in ('before','after'))
                if digest!=old:raise Stop(binding['profile'].rsplit('-',1)[1].upper()+'_DECLARED_CONSUMER_BASELINE_CHANGED')
                document['consumer_code_sha256'][path]=new
    return result

def split_items(text,separator=','):
    result=[];start=0;depth=0;quote=None;i=0
    while i<len(text):
        c=text[i]
        if quote:
            if c=='\\':i+=1
            elif c==quote:
                if i+1<len(text) and text[i+1]==quote:i+=1
                else:quote=None
        elif c in "'\"`":quote=c
        elif c=='(':depth+=1
        elif c==')':
            depth-=1
            if depth<0:raise Stop('UNBALANCED_SCHEMA_PARENTHESES')
        elif c==separator and depth==0:result.append(text[start:i].strip());start=i+1
        i+=1
    if quote or depth:raise Stop('UNBALANCED_SCHEMA_DEFINITION')
    result.append(text[start:].strip())
    return [x for x in result if x]

def close_parenthesis(text,start):
    depth=0;quote=None;i=start
    while i<len(text):
        c=text[i]
        if quote:
            if c=='\\':i+=1
            elif c==quote:
                if i+1<len(text) and text[i+1]==quote:i+=1
                else:quote=None
        elif c in "'\"`":quote=c
        elif c=='(':depth+=1
        elif c==')':
            depth-=1
            if depth==0:return i
        i+=1
    raise Stop('UNTERMINATED_SCHEMA_PARENTHESES')

def mask_literals(text):
    # Preserve layout for metadata keyword searches, without treating words in
    # a COMMENT/default string as a column declaration attribute.
    return re.sub(r"'(?:\\.|''|[^'\\])*'|\"(?:\\.|\"\"|[^\"\\])*\"",lambda m:' '*len(m[0]),text,flags=re.S)

def column_definition(name,definition,state='PHYSICAL',origin=None):
    head=re.match(r'^([A-Za-z]+)(?:\s+(precision|varying))?',definition,re.I)
    if not head:raise Stop('COLUMN_TYPE_UNPARSEABLE')
    end=head.end();base=head[1].lower()
    if end<len(definition) and definition[end]=='(':end=close_parenthesis(definition,end)+1
    tail=re.match(r'(?:\s+(?:UNSIGNED|ZEROFILL))*',definition[end:],re.I)
    end+=tail.end()
    typ=definition[:end].strip().lower()
    attrs=definition[end:];masked=mask_literals(attrs)
    nullable=not bool(re.search(r'\bNOT\s+NULL\b',masked,re.I))
    default=re.search(r'\bDEFAULT\b',masked,re.I)
    default_kind='NONE';default_hash=None
    if default:
        raw=attrs[default.end():].strip();literal=re.match(r"'(?:\\.|''|[^'\\])*'|\"(?:\\.|\"\"|[^\"\\])*\"|[^\s,]+",raw,re.S)
        if not literal:raise Stop('DEFAULT_UNPARSEABLE')
        token=literal[0]
        default_kind='NULL' if token.upper()=='NULL' else ('EXPRESSION' if re.match(r'CURRENT_TIMESTAMP|NOW\(|\(',token,re.I) else 'LITERAL')
        default_hash=hashlib.sha256(token.encode()).hexdigest()
    return {'name':name,'type':typ,'data_type':base,'nullable':nullable,
            'default_kind':default_kind,'default_sha256':default_hash,
            'auto_increment':bool(re.search(r'\bAUTO_INCREMENT\b',masked,re.I)),
            'generated':bool(re.search(r'\bGENERATED\b|\bAS\s*\(',masked,re.I)),
            'schema_state':state,'definition_sources':[origin] if origin else []}

def table_name(sql,command):
    pattern=(r'^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?' if command=='CREATE' else r'^ALTER\s+TABLE\s+')
    match=re.match(pattern+r'`?([A-Za-z_][A-Za-z_0-9]*)`?\s*',sql,re.I)
    return match

def create_definition(sql,state='PHYSICAL',origin=None):
    match=table_name(sql,'CREATE')
    if not match:raise Stop('CREATE_TABLE_NAME_UNPARSEABLE')
    start=sql.find('(',match.end())
    if start<0:raise Stop('CREATE_TABLE_BODY_MISSING')
    end=close_parenthesis(sql,start)
    columns={};primary=[]
    for item in split_items(sql[start+1:end]):
        col=COLUMN.match(item)
        if col and (col[1] or col[2]).upper() not in NON_COLUMNS:
            name=col[1] or col[2]
            if name.casefold() in {x.casefold() for x in columns}:raise Stop('DUPLICATED_PHYSICAL_COLUMN')
            columns[name]=column_definition(name,col[3],state,origin)
            if re.search(r'\bPRIMARY\s+KEY\b',mask_literals(col[3]),re.I):primary.append(name)
        else:
            pk=re.search(r'\bPRIMARY\s+KEY\s*\((.+)\)',item,re.I|re.S)
            if pk:primary=key_columns(pk[1])
    if not columns:raise Stop('CREATE_TABLE_WITHOUT_COLUMNS')
    for key in primary:
        found=lookup(columns,key)
        if found is None:raise Stop('PRIMARY_COLUMN_MISSING')
        columns[found]['nullable']=False
    return match[1],{'columns':columns,'primary_key':primary,'schema_state':state,'definition_sources':[origin] if origin else []}

def key_columns(text):
    result=[]
    for item in split_items(text):
        m=re.match(r'`([^`]+)`|([A-Za-z_][A-Za-z_0-9]*)',item)
        if not m:raise Stop('PRIMARY_KEY_EXPRESSION_UNSUPPORTED')
        result.append(m[1] or m[2])
    return result

def lookup(mapping,wanted):
    matches=[name for name in mapping if name.casefold()==str(wanted).casefold()]
    if len(matches)>1:raise Stop('CASE_AMBIGUOUS_SCHEMA_NAME')
    return matches[0] if matches else None

def alter_definition(tables,sql,*,state='PHYSICAL',origin=None,pending_only=False):
    match=table_name(sql,'ALTER')
    if not match:raise Stop('ALTER_TABLE_NAME_UNPARSEABLE')
    name=lookup(tables,match[1])
    if name is None:
        if pending_only:return
        raise Stop('ALTER_TABLE_WITHOUT_CREATE')
    target=tables[name]
    for action in split_items(sql[match.end():]):
        add=re.match(r'^ADD\s+(?:COLUMN\s+)?(?:IF\s+NOT\s+EXISTS\s+)?(.*)$',action,re.I|re.S)
        modify=re.match(r'^MODIFY\s+(?:COLUMN\s+)?(.*)$',action,re.I|re.S)
        change=re.match(r'^CHANGE\s+(?:COLUMN\s+)?(?:`([^`]+)`|([A-Za-z_][A-Za-z_0-9]*))\s+(.*)$',action,re.I|re.S)
        column_text=add[1] if add else (modify[1] if modify else (change[3] if change else None))
        col=COLUMN.match(column_text or '')
        if col and (col[1] or col[2]).upper() not in NON_COLUMNS:
            column=col[1] or col[2];current=lookup(target['columns'],column)
            if pending_only and (not add or current is not None):continue
            metadata=column_definition(column,col[3],state,origin)
            if change:
                old=lookup(target['columns'],change[1] or change[2])
                if old is None:raise Stop('CHANGE_OLD_COLUMN_MISSING')
                del target['columns'][old]
            elif current is not None:
                if add and not pending_only:raise Stop('DUPLICATE_ADD_COLUMN_IN_DUMP')
                if current==column:
                    target['columns'][column]=metadata
                    continue
                target['columns']={column if k==current else k:metadata if k==current else v for k,v in target['columns'].items()}
                continue
            target['columns'][column]=metadata
        elif not pending_only:
            pk=re.match(r'^ADD\s+PRIMARY\s+KEY\s*\((.+)\)',action,re.I|re.S)
            if pk:
                target['primary_key']=key_columns(pk[1])
                for key in target['primary_key']:
                    field=lookup(target['columns'],key)
                    if field is None:raise Stop('PRIMARY_COLUMN_MISSING')
                    target['columns'][field]['nullable']=False
        if not pending_only and re.match(r'^(?:DROP|RENAME|ALTER\s+COLUMN)\b',action,re.I):
            raise Stop('UNSUPPORTED_PHYSICAL_COLUMN_ALTER')
        # INDEX, FK and CHECK definitions are not column additions. Their exact
        # compatibility remains checked by the canonical structural executors.


def ddl_statements_from_stream(stream):
    active=[]
    for line in stream:
        if not active:
            if re.match(r'^\s*(?:CREATE TABLE|ALTER TABLE)\s',line,re.I):active=[line]
        else:active.append(line)
        if active and line.rstrip().endswith(';'):
            parsed=ddl.statements(''.join(active))
            if len(parsed)!=1:raise Stop('AMBIGUOUS_DUMP_DDL')
            yield parsed[0];active=[]
    if active:raise Stop('UNTERMINATED_DUMP_DDL')


def inventory(path):
    tables={};count=0
    with sif_snapshot.open_sql(path) as stream:
        for sql in ddl_statements_from_stream(stream):
            count+=1
            if re.match(r'^CREATE\s+TABLE\b',sql,re.I):
                name,table=create_definition(sql)
                if lookup(tables,name) is not None:raise Stop('DUPLICATED_DUMP_CREATE')
                tables[name]=table
            else:alter_definition(tables,sql)
    if not tables:raise Stop('NO_PHYSICAL_TABLES_FOUND')
    return {'tables':tables,'ddl_statement_count':count}


def planned_catalogs(catalogs,repo=REPO):
    result=copy.deepcopy(catalogs)
    # These exact contracts describe planned WEB/INTRA CREATE+ALTER metadata;
    # do not infer a complete new schema merely from CREATE IF NOT EXISTS.
    for domain in ('web','intra'):
        if domain+'_dev' not in result:continue
        path=repo/'scripts/migration/4bd-2026-10-29'/(domain+'_schema_contract.json')
        if not path.is_file():continue
        contract=json.loads(path.read_text());tables=result[domain+'_dev']['tables']
        for op in contract['operations']:
            canonical=repo/op['source']
            if not canonical.is_file() or sha(canonical)!=op['source_sha256']:raise Stop('CANONICAL_SCHEMA_CONTRACT_SHA_CHANGED')
            if op['kind'] not in ('CREATE','ALTER'):continue
            found=lookup(tables,op['table'])
            if op['kind']=='CREATE' and found is not None:continue
            if op['kind']=='ALTER' and found is None:continue
            if found is None:
                found=op['table'];tables[found]={'columns':{},'primary_key':[],'schema_state':'DDL_PENDING','definition_sources':[]}
            table=tables[found]
            for item in op['expected'].get('columns',[]):
                name=item['COLUMN_NAME'];existing=lookup(table['columns'],name)
                if existing is not None:continue
                default=item.get('COLUMN_DEFAULT')
                metadata={'name':name,'type':item['COLUMN_TYPE'],'data_type':item['COLUMN_TYPE'].split('(',1)[0].split()[0],
                    'nullable':item['IS_NULLABLE']=='YES','default_kind':'CATALOG_NULL' if default is None else 'CATALOG_VALUE',
                    'default_sha256':fingerprint(default) if default is not None else None,
                    'auto_increment':'auto_increment' in str(item.get('EXTRA','')).lower(),
                    'generated':bool(item.get('GENERATION_EXPRESSION')),'schema_state':'DDL_PENDING','definition_sources':[op['source']]}
                table['columns'][name]=metadata
            if op['source'] not in table['definition_sources']:table['definition_sources'].append(op['source'])
            if op['kind']=='CREATE':
                table['primary_key']=[x['COLUMN_NAME'] for x in op['expected'].get('indexes',[]) if x['INDEX_NAME']=='PRIMARY']
    # Canonical tables/ADDs absent from SIF/GESTIO snapshots are definitions
    # available for a later reviewed owner phase, never proof that DDL ran.
    for schema,directory in (('sif_dev','sif/database/migrations'),('gestio_dev','gestio/database/migrations')):
        if schema not in result:continue
        tables=result[schema]['tables']
        for path in sorted((repo/directory).glob('*.sql')):
            with path.open(encoding='utf8') as stream:
                for sql in ddl_statements_from_stream(stream):
                    origin=str(path.relative_to(repo))
                    if re.match(r'^CREATE\s+TABLE\b',sql,re.I):
                        name,table=create_definition(sql,'DDL_PENDING',origin)
                        if lookup(tables,name) is None:tables[name]=table
                    else:alter_definition(tables,sql,state='DDL_PENDING',origin=origin,pending_only=True)
    return result


def evidence_paths(value):
    if isinstance(value,dict):
        if isinstance(value.get('path'),str):yield value['path']
        for child in value.values():yield from evidence_paths(child)
    elif isinstance(value,list):
        for child in value:yield from evidence_paths(child)


def resolve_evidence(path,repo,owner_checkout=None):
    clean=re.sub(r':\d+(?:[-–]\d+)?$','',path)
    if Path(clean).is_absolute() or '..' in Path(clean).parts:raise Stop('EVIDENCE_PATH_NOT_REPOSITORY_RELATIVE')
    local=repo/clean
    if local.is_file():return clean,sha(local),'CANDIDATE_REPOSITORY'
    if owner_checkout is not None and (owner_checkout/clean).is_file():
        # Record the bytes actually read. A supplied checkout is not necessarily
        # the old e5de snapshot; reviewed commit provenance belongs to the owner
        # contract, not a hardcoded label on every fallback source file.
        return clean,sha(owner_checkout/clean),'UC011_OWNER_CHECKOUT_CONTENT_HASHED'
    raise Stop('EVIDENCE_FILE_NOT_FOUND:'+clean)


def physical_table(catalogs,qualified):
    if not isinstance(qualified,str) or qualified.count('.')!=1:return None,None,None
    schema,name=qualified.split('.')
    if schema not in catalogs:return None,None,None
    actual=name if name in catalogs[schema]['tables'] else None
    return schema,actual,catalogs[schema]['tables'][actual] if actual else None


def policy_objects(catalogs,qualified):
    """Resolve table/column policies and glob scopes without changing policy.

    Table names remain case sensitive; MySQL column identifiers match without
    case. Missing patterns are explicit review evidence, not invented models.
    """
    if not isinstance(qualified,str):return 'UNRESOLVED_POLICY_TARGET',[]
    parts=qualified.split('.')
    if len(parts) not in (2,3):return 'UNRESOLVED_POLICY_TARGET',[]
    schema,table_pattern=parts[:2]
    has_glob=lambda value:any(c in value for c in '*?[')
    kind=('TABLE_PATTERN' if has_glob(table_pattern) else 'TABLE') if len(parts)==2 else ('COLUMN_PATTERN' if has_glob(parts[2]) or has_glob(table_pattern) else 'COLUMN')
    if schema not in catalogs:return kind,[]
    matches=[]
    for table,definition in sorted(catalogs[schema]['tables'].items()):
        if not fnmatch.fnmatchcase(table,table_pattern):continue
        if len(parts)==2:
            matches.append({'name':schema+'.'+table,'object_kind':'TABLE',
                'schema_state':definition['schema_state'],'definition_sources':definition.get('definition_sources',[])})
            continue
        column_pattern=parts[2]
        for column,metadata in definition['columns'].items():
            if not fnmatch.fnmatchcase(column.casefold(),column_pattern.casefold()):continue
            match={'name':schema+'.'+table+'.'+column,'object_kind':'COLUMN',
                'schema_state':metadata['schema_state'],'definition_sources':metadata.get('definition_sources',[])}
            if kind=='COLUMN' and column!=column_pattern:match.update(case_alias=True,declared_column=column_pattern,physical_column=column)
            matches.append(match)
    return kind,matches


def omission_policy(column):
    if column['auto_increment'] or column['generated']:return 'DATABASE_GENERATED_TECHNICAL_VALUE'
    if column['nullable']:return 'KEEP_NULL_OR_REVIEWED_DATABASE_DEFAULT_NO_HISTORICAL_SYNTHESIS'
    if column['default_kind'] not in ('NONE','CATALOG_NULL'):return 'DATABASE_DEFAULT_REQUIRES_DOMAIN_POLICY'
    return 'REQUIRED_EXTERNAL_INPUT_NOT_AUTOMATICALLY_INVENTED'


def target_table_inventory(target_catalogs,table_rules,new_policies):
    """Account for every planned target without inventing its data policy.

    Source classification and target coverage are different obligations. A
    target without an explicit source route or whole-table history policy
    remains owner review, even when its name resembles an outbox or its DDL
    has defaults. Column policies document only their columns. This metadata
    report neither reads rows nor proves an empty/populated table is correct.
    """
    source_routes={};table_policies={};column_policies={}
    for rule in sorted(table_rules,key=lambda item:item['source']):
        for target in sorted(set(rule.get('targets',[]))):
            indices=[number for number,item in enumerate(rule.get('field_rules',[]))
                     if item.get('target')==target]
            implementations=sorted({item['implementation'] for item in rule.get('field_rules',[])
                                    if item.get('target')==target and item.get('implementation')})
            source_routes.setdefault(target,[]).append({
                'source':rule['source'],'classification':rule['classification'],
                'preparation_status':rule.get('preparation_status','REVIEW'),
                'historical_policy':rule.get('historical_policy'),
                'field_rule_indices':indices,'implementations':implementations})
    for number,policy in enumerate(new_policies):
        reference={'policy_index':number,'target':policy.get('target'),
                   'component':policy.get('component'),
                   'history_policy':policy.get('history_policy'),
                   'reason':policy.get('reason'),'evidence':copy.deepcopy(policy.get('evidence',[]))}
        for obj in policy.get('matched_objects',[]):
            if obj['object_kind']=='TABLE':
                table_policies.setdefault(obj['name'],[]).append(copy.deepcopy(reference))
            elif obj['object_kind']=='COLUMN':
                target,column=obj['name'].rsplit('.',1)
                column_policies.setdefault(target,[]).append({**copy.deepcopy(reference),'column':column})
    tables=[];by_schema={}
    for schema,catalog in sorted(target_catalogs.items()):
        for name,definition in sorted(catalog['tables'].items()):
            target=schema+'.'+name
            routes=source_routes.get(target,[]);policies=table_policies.get(target,[])
            known_source=any(route['classification'] in CLASSIFICATIONS-{'EXCLUDE'} for route in routes)
            known_policy=any(isinstance(policy['history_policy'],str) and policy['history_policy'].strip()
                             for policy in policies)
            coverage_known=known_source or known_policy
            status=('EXPLICIT_SOURCE_ROUTE_AND_TABLE_POLICY' if known_source and known_policy else
                    'EXPLICIT_SOURCE_ROUTE' if known_source else
                    'EXPLICIT_TABLE_POLICY' if known_policy else 'OWNER_DATA_REVIEW_REQUIRED')
            definitions=set(definition.get('definition_sources',[]))
            for column in definition['columns'].values():definitions.update(column.get('definition_sources',[]))
            tables.append({'target':target,'schema_state':definition['schema_state'],
                'definition_sources':sorted(definitions),
                'column_count':len(definition['columns']),
                'primary_key':copy.deepcopy(definition.get('primary_key',[])),
                'source_routes':routes,'table_policies':policies,
                'column_policies':column_policies.get(target,[]),
                'coverage_status':status,'coverage_known':coverage_known,
                'row_counts':None,'data_status':'NOT_ASSESSED_METADATA_ONLY',
                'all_data_migrated':False,'historical_empty_state_inferred':False})
            counts=by_schema.setdefault(schema,{'target_tables':0,'coverage_known':0,
                                               'owner_data_review_required':0})
            counts['target_tables']+=1
            counts['coverage_known' if coverage_known else 'owner_data_review_required']+=1
    unknown=[row['target'] for row in tables if not row['coverage_known']]
    return {'format':'PRISMA_TARGET_TABLE_COVERAGE_V1',
        'scope':'PLANNED_TARGET_CATALOGS_NOT_LIVE_PHYSICAL_ATTESTATION',
        'rows':tables,'counts':{'target_tables_expected':sum(len(c['tables']) for c in target_catalogs.values()),
            'target_tables_represented':len(tables),'coverage_known':len(tables)-len(unknown),
            'owner_data_review_required':len(unknown),'by_schema':by_schema},
        'complete_target_inventory':True,'complete_target_disposition':not unknown,
        'owner_review_codes':['TARGET_TABLE_DATA_POLICY_REVIEW:'+name for name in unknown],
        'unknown_target_policy':'OWNER_DATA_REVIEW_REQUIRED',
        'column_policy_is_not_whole_table_coverage':True,
        'nonempty_is_not_a_migration_completion_criterion':True,
        'all_data_migrated':False,'row_counts_collected':False,
        'no_database_connection':True,'no_historical_data_synthesis':True,
        'application_allowed':False}


def compile_plan(source_catalogs,target_catalogs,components,*,repo=REPO,owner_checkout=None,
                 sources_sha256=None,component_sha256=None):
    expected={schema+'.'+name for schema,inv in source_catalogs.items() for name in inv['tables']}
    combined={**source_catalogs,**target_catalogs}
    rows=[];seen=set();blockers=[];reviews=[];aliases=[];evidence={};new_policies=[]
    for component_name,component in components:
        for declared_path,declared_digest in component.get('consumer_code_sha256',{}).items():
            try:
                _,actual_digest,_=resolve_evidence(declared_path,repo,owner_checkout)
                if actual_digest!=declared_digest:blockers.append('DECLARED_CONSUMER_EVIDENCE_SHA_CHANGED:'+declared_path)
            except Stop as error:blockers.append(str(error))
        for ref in evidence_paths(component):
            try:
                path,digest,authority=resolve_evidence(ref,repo,owner_checkout)
                if path in evidence and evidence[path]['sha256']!=digest:raise Stop('EVIDENCE_AUTHORITY_COLLISION:'+path)
                evidence[path]={'sha256':digest,'authority':authority}
            except Stop as error:blockers.append(str(error))
        for policy in component.get('new_tables_policy',[]):
            item=copy.deepcopy(policy);item['component']=component_name
            kind,objects=policy_objects(combined,item.get('target'))
            item['target_kind']=kind;item['matched_objects']=objects
            states={obj['schema_state'] for obj in objects}
            item['schema_state']=next(iter(states)) if len(states)==1 else ('MIXED_PHYSICAL_AND_DDL_PENDING' if states else 'MISSING_NO_CANONICAL_DDL')
            for obj in objects:
                if obj.get('case_alias'):
                    aliases.append({'kind':'POLICY_COLUMN_CASE_ALIAS','table':obj['name'].rsplit('.',1)[0],
                                    'declared':obj['declared_column'],'physical':obj['physical_column']})
            if not objects:reviews.append('NEW_MODEL_WITHOUT_CANONICAL_DDL:'+str(item.get('target')))
            new_policies.append(item)
        for original in component.get('source_rules',[]):
            source=original.get('source')
            if source in seen:blockers.append('DUPLICATED_SOURCE_TABLE_CLASSIFICATION:'+str(source));continue
            seen.add(source)
            if source not in expected:blockers.append('SOURCE_TABLE_NOT_IN_PINNED_SCHEMA:'+str(source));continue
            if original.get('classification') not in CLASSIFICATIONS:blockers.append('UNKNOWN_TABLE_CLASSIFICATION:'+str(source))
            _,_,src=physical_table(source_catalogs,source)
            row=copy.deepcopy(original);row['component']=component_name
            if not original.get('decision_evidence'):blockers.append('TABLE_DECISION_EVIDENCE_MISSING:'+source)
            row['physical_source']={'primary_key':src['primary_key'],'columns':src['columns']}
            dispositions={name:{'source_column':metadata,'actions':[]} for name,metadata in src['columns'].items()}
            target_only=[];mapped_targets={};valid_rules=[]
            original_rules=original.get('field_rules',[])
            if original.get('classification')=='EXCLUDE' and not original_rules:
                if not original.get('historical_policy'):blockers.append('EXCLUDED_TABLE_RETENTION_POLICY_MISSING:'+source)
                original_rules=[{'source_fields':list(src['columns']),'target':None,'target_fields':[],
                    'rule':'TABLE_EXCLUSION_PRESERVES_ALL_ORIGINAL_COLUMNS_IN_SOURCE_CUSTODY',
                    'status':'NOT_REQUIRED','reason':original.get('historical_policy','')}]
            for number,rule in enumerate(original_rules):
                item=copy.deepcopy(rule);source_fields=item.get('source_fields',[]);target_fields=item.get('target_fields',[])
                if not isinstance(source_fields,list) or not isinstance(target_fields,list):
                    blockers.append('INVALID_FIELD_RULE_ARRAY:'+source+':'+str(number));continue
                if len({str(x).casefold() for x in source_fields})!=len(source_fields):blockers.append('DUPLICATED_SOURCE_FIELD_IN_RULE:'+source+':'+str(number))
                canonical_source=[]
                for field in source_fields:
                    actual=lookup(src['columns'],field)
                    if actual is None:blockers.append('UNKNOWN_SOURCE_FIELD:'+source+'.'+str(field));continue
                    if actual!=field:aliases.append({'kind':'SOURCE_COLUMN_CASE_ALIAS','table':source,'declared':field,'physical':actual})
                    canonical_source.append(actual)
                target=item.get('target');dst=None
                if target is None:
                    if original.get('classification')!='EXCLUDE' or target_fields:
                        blockers.append('FIELD_WITHOUT_EXPLICIT_DISPOSITION:'+source+':'+str(number))
                else:
                    _,_,dst=physical_table(target_catalogs,target)
                    if dst is None:blockers.append('UNKNOWN_TARGET_TABLE:'+str(target))
                canonical_target=[]
                for field in target_fields:
                    actual=lookup(dst['columns'],field) if dst else None
                    if actual is None:blockers.append('UNKNOWN_TARGET_FIELD:'+str(target)+'.'+str(field));continue
                    if actual!=field:aliases.append({'kind':'TARGET_COLUMN_CASE_ALIAS','table':target,'declared':field,'physical':actual})
                    canonical_target.append(actual)
                    mapped_targets.setdefault(target,set()).add(actual)
                item['source_fields_physical']=canonical_source;item['target_fields_physical']=canonical_target
                item['target_schema_state']=dst['schema_state'] if dst else ('SOURCE_CUSTODY_ONLY' if target is None else 'MISSING')
                item['mapping_kind']='PAIRED_FIELDS' if canonical_source and len(canonical_source)==len(canonical_target) else ('EXTERNAL_OR_TECHNICAL_INPUT' if not canonical_source else ('RETAIN_SOURCE_NO_COPY' if target is None else 'DERIVATION_GROUP'))
                valid_rules.append(item)
                for index,field in enumerate(canonical_source):
                    action={'rule_index':number,'mapping_kind':item['mapping_kind'],'target':target,'status':rule.get('status','REVIEW')}
                    if item['mapping_kind']=='PAIRED_FIELDS':action['target_fields']=[canonical_target[index]]
                    else:action.update(source_field_group=canonical_source,target_field_group=canonical_target)
                    dispositions[field]['actions'].append(action)
                if not canonical_source:target_only.append(number)
            for name,item in dispositions.items():
                if not item['actions']:blockers.append('UNMAPPED_SOURCE_COLUMN:'+source+'.'+name)
            row['field_rules']=valid_rules;row['column_dispositions']=dispositions;row['external_or_technical_rule_indices']=target_only
            extra={}
            for target in original.get('targets',[]):
                _,_,dst=physical_table(target_catalogs,target)
                if dst is None:
                    blockers.append('UNKNOWN_DECLARED_TARGET_TABLE:'+str(target));continue
                extra[target]=[]
                for name,column in dst['columns'].items():
                    if name in mapped_targets.get(target,set()):continue
                    policy=omission_policy(column)
                    extra[target].append({'column':column,'policy':policy})
                    direct_target=target.split('.',1)[1].casefold()==source.split('.',1)[1].casefold()
                    if policy=='REQUIRED_EXTERNAL_INPUT_NOT_AUTOMATICALLY_INVENTED' and direct_target and original.get('classification') in ('COPY','COPY_AND_DERIVE'):
                        blockers.append('REQUIRED_DIRECT_TARGET_COLUMN_UNMAPPED:'+target+'.'+name)
                if dst['schema_state']=='DDL_PENDING':reviews.append('TARGET_DDL_PENDING:'+target)
            row['target_extra_columns']=extra
            row['source_field_count']=len(dispositions);row['source_fields_classified']=sum(bool(x['actions']) for x in dispositions.values())
            row['preparation_status']='EXCLUDED_WITH_SOURCE_CUSTODY' if row['classification']=='EXCLUDE' else ('OWNER_CONTROLLED_REVIEW' if row['classification']=='OWNER_HANDOFF' else ('REVIEW' if row['classification']=='REVIEW' or row.get('open_items') or any(f.get('status') in ('MISSING','REVIEW') for f in valid_rules) else 'IMPLEMENTED_FOR_CONTROLLED_REVIEW'))
            rows.append(row)
    for source in sorted(expected-seen):blockers.append('SOURCE_TABLE_NOT_CLASSIFIED:'+source)
    counts=Counter(row['classification'] for row in rows)
    phases=[
      {'order':1,'id':'CLASSIFY_AND_VERIFY_EVIDENCE','action':'Classify every original table and column against approved decisions, physical schemas and canonical consumer code. Stop for any blocker.'},
      {'order':2,'id':'PREPARE_ADDITIVE_STRUCTURE','action':'Review physical WEB/INTRA contracts, GESTIO engine and IDPAG guards, SIF canonical pending phases. No bootstrap/replay of populated destination and no manual ledger.'},
      {'order':3,'id':'DIRECT_COPY_NONFISCAL','action':'Prepare/dry-run/apply reviewed PK-preserving missing rows; keep divergent tables in review and verify original IDs/values. Credentials/configuration use explicitly inert/reviewed projection.'},
      {'order':4,'id':'TARGET_RBAC_ONE_TO_MANY','action':'Re-export actual populated target, split known legacy role tokens with existing owner script and explicit permission-meaning review; do not generate grants from unknown roles.'},
      {'order':5,'id':'HISTORICAL_COMMERCIAL_EVIDENCE_REVIEW','action':'Keep legacy commercial fields and evidence. Derive only rules explicitly supported by original frozen evidence; runtime-only snapshots/outboxes/intents receive no fabricated history.'},
      {'order':6,'id':'UC011_OWNER_HANDOFF','action':'Export and reconcile original invoice IDs with existing SIF UUID/lines/claims/documents through PR870 owner; no second importer, historical modification, payment/fiscal hash or AEAT synthesis.'},
      {'order':7,'id':'POSTFLIGHT_AND_REPORT','action':'Verify counts, exact values, lineage/orphans, journal replay and excluded/conflicted rows. Keep environment functional validation and future controlled application separate.'}]
    return {'format':'PRISMA_TABLE_MIGRATION_PLAN_V1','sources_sha256':sources_sha256 or {},
      'component_sha256':component_sha256 or {},'evidence_files_sha256':dict(sorted(evidence.items())),
      'table_rules':sorted(rows,key=lambda x:x['source']),'new_tables_policy':new_policies,
      'target_table_coverage':target_table_inventory(target_catalogs,rows,new_policies),
      'column_aliases':aliases,'counts':{'source_tables_expected':len(expected),'source_tables_classified':len(rows),
       'source_columns_expected':sum(len(t['columns']) for inv in source_catalogs.values() for t in inv['tables'].values()),
       'source_columns_classified':sum(r['source_fields_classified'] for r in rows),'by_classification':dict(sorted(counts.items()))},
      'blocker_codes':sorted(set(blockers)),'review_codes':sorted(set(reviews)),
      'ordered_phases':phases,'complete_source_classification':not blockers,
      'ready_for_deployment':False,'application_allowed':False,'no_database_connection':True,
      'no_source_rows_read_or_published':True,'no_historical_operational_or_fiscal_synthesis':True}


def build_from_inputs(inputs,scope='all',components_dir=HERE/'audit_components',*,repo=REPO,owner_checkout=None,
                      source_profile='current91-c43',source_profile_sha256=None):
    if scope not in ('all','intra'):raise Stop('UNKNOWN_CLASSIFICATION_SCOPE')
    required=set(SCHEMAS) if scope=='all' else {'intranet_original','intra_dev'}
    if set(inputs)!=required:raise Stop('CLASSIFICATION_INPUT_SET_INCOMPLETE')
    source_binding=current_source_profile(source_profile,source_profile_sha256,repo=repo)
    inputs={key:private_io.outside(path) for key,path in inputs.items()}
    components_dir=Path(components_dir)
    if source_binding is not None and components_dir.resolve()!=(Path(repo)/'scripts/migration/4bd-2026-10-29/audit_components').resolve():
        raise Stop('C45_CANONICAL_COMPONENT_DIRECTORY_REQUIRED')
    manifest=json.loads((repo/'scripts/migration/4bd-2026-10-29/source_snapshots_2026_10_29.json').read_text())['sources']
    hashes={}
    for key,path in inputs.items():
        record=manifest[key];digest=sha(path)
        if digest not in {x['sha256'] for x in (record,*record.get('accepted_alternatives',[]))}:raise Stop('PINNED_INPUT_SHA_CHANGED:'+key)
        hashes[key]=digest
    component_names=COMPONENTS if scope=='all' else ('intra.json',)
    missing=[name for name in component_names if not (components_dir/name).is_file()]
    if missing:raise Stop('AUDIT_COMPONENTS_INCOMPLETE:'+','.join(missing))
    component_hashes={name:sha(components_dir/name) for name in component_names}
    components=rebound_components([(name,json.loads((components_dir/name).read_text())) for name in component_names],source_binding)
    catalogs={SCHEMAS[key]:inventory(path) for key,path in inputs.items()}
    if len(catalogs['intranet_prisma']['tables'])!=14 or (scope=='all' and len(catalogs['gestio']['tables'])!=81):raise Stop('UNEXPECTED_ORIGINAL_TABLE_INVENTORY')
    targets=planned_catalogs({k:v for k,v in catalogs.items() if k.endswith('_dev')},repo)
    sources={k:v for k,v in catalogs.items() if k in ('gestio','intranet_prisma')}
    result=compile_plan(sources,targets,components,repo=repo,owner_checkout=owner_checkout,sources_sha256=hashes,component_sha256=component_hashes)
    if any(sha(path)!=hashes[key] for key,path in inputs.items()):raise Stop('INPUT_CHANGED_DURING_PLAN')
    if any(sha(components_dir/name)!=digest for name,digest in component_hashes.items()):raise Stop('AUDIT_COMPONENT_CHANGED_DURING_PLAN')
    if source_binding is not None:
        if current_source_profile(source_profile,source_profile_sha256,repo=repo)!=source_binding:raise Stop('C45_SOURCE_PROFILE_CHANGED_DURING_PLAN')
        result['current_source_profile']=source_binding
    result['scope']=scope
    result['all_95_source_tables_in_scope']=scope=='all'
    result['physical_schema_counts']={name:{'tables':len(inv['tables']),'columns':sum(len(t['columns']) for t in inv['tables'].values()),'ddl_statements':inv['ddl_statement_count']} for name,inv in catalogs.items()}
    return result


def build(source_dir,components_dir=HERE/'audit_components',*,scope='all',repo=REPO,owner_checkout=None,
          source_profile='current91-c43',source_profile_sha256=None):
    source_dir=private_io.outside(source_dir)
    manifest=json.loads((repo/'scripts/migration/4bd-2026-10-29/source_snapshots_2026_10_29.json').read_text())['sources']
    required=set(SCHEMAS) if scope=='all' else {'intranet_original','intra_dev'}
    inputs={}
    for key in required:
        record=manifest[key];options=[source_dir/x['filename'] for x in (record,*record.get('accepted_alternatives',[]))]
        present=[p for p in options if p.is_file()]
        if len(present)!=1:raise Stop('MISSING_OR_AMBIGUOUS_PINNED_INPUT:'+key)
        inputs[key]=present[0]
    return build_from_inputs(inputs,scope,components_dir,repo=repo,owner_checkout=owner_checkout,
        source_profile=source_profile,source_profile_sha256=source_profile_sha256)


def render_target_counts_sql(plan,schema):
    """Emit literal SELECT-only exact counts for an already-qualified schema.

    Never query information_schema.TABLE_ROWS: its estimates cannot account
    for records. A missing table must fail visibly, not be reported as zero.
    This renderer cannot establish permissions, snapshot coherence or row
    equivalence; its result is only one input to the later postflight.
    """
    if not isinstance(schema,str) or IDENT.fullmatch(schema) is None:
        raise Stop('TARGET_COUNT_SCHEMA_IDENTIFIER_INVALID')
    inventory=plan.get('target_table_coverage')
    if not isinstance(inventory,dict) or inventory.get('format')!='PRISMA_TARGET_TABLE_COVERAGE_V1':
        raise Stop('TARGET_COUNT_TABLE_INVENTORY_REQUIRED')
    tables=[];seen=set();schemas=set()
    for record in inventory['rows']:
        qualified=record.get('target')
        if not isinstance(qualified,str) or qualified.count('.')!=1:
            raise Stop('TARGET_COUNT_TABLE_IDENTIFIER_INVALID')
        domain,table=qualified.split('.')
        if IDENT.fullmatch(domain) is None or IDENT.fullmatch(table) is None:
            raise Stop('TARGET_COUNT_TABLE_IDENTIFIER_INVALID')
        if qualified in seen:raise Stop('TARGET_COUNT_DUPLICATED_TABLE')
        seen.add(qualified);schemas.add(domain)
        if domain==schema:tables.append(table)
    if schema not in schemas:raise Stop('TARGET_COUNT_SCHEMA_NOT_IN_INVENTORY')
    lines=['-- SELECT-only exact row counts; generated from the reviewed planned target inventory.',
        '-- Execute only AFTER all selected structure is applied and with separate environment authorization.',
        '-- Requires a consistent snapshot and reviewed writer quiescence; this SQL does not establish either.',
        '-- A missing table is an error, never zero. Counts alone do not prove all data migrated or reconciled.',
        '-- Empty runtime/policy tables may be correct; do not create records just to make these counts positive.',
        '-- No USE, DDL, DML, seeds, ledger writes or fiscal activation.', '']
    selects=["SELECT '"+schema+'.'+table+"' AS target_table, COUNT(*) AS row_count FROM `"+schema+'`.`'+table+'`'
             for table in sorted(tables)]
    return '\n'.join(lines)+'\nUNION ALL\n'.join(selects)+';\n'


def render_markdown(plan):
    lines=['# Pla de migració per taula i columna','',
      'Classificació segons decisions, codi consumidor i esquemes privats pinats. Preparació; cap SQL executat ni aplicació a DEV.',
      '',f"Taules: {plan['counts']['source_tables_classified']}/{plan['counts']['source_tables_expected']}. Camps: {plan['counts']['source_columns_classified']}/{plan['counts']['source_columns_expected']}.",
      '', '| Origen | Classe | Destins | Camps classificats | Estat |','|---|---|---|---:|---|']
    for row in plan['table_rules']:
        lines.append('| '+row['source']+' | '+row['classification']+' | '+', '.join(row.get('targets',[]))+' | '+str(row['source_fields_classified'])+'/'+str(row['source_field_count'])+' | '+row['preparation_status']+' |')
    inventory=plan.get('target_table_coverage')
    if inventory:
        counts=inventory['counts']
        lines+=['','## Inventari complet dels destins planificats','',
            str(counts['target_tables_represented'])+'/'+str(counts['target_tables_expected'])+' taules representades; '+
            str(counts['coverage_known'])+' amb ruta d’origen o política de taula explícita i '+
            str(counts['owner_data_review_required'])+' pendents de disposició del propietari.',
            'És cobertura de metadades, no prova de dades migrades ni de l’estat actual del servidor. Una política de columna no classifica tota la taula. No cal omplir taules runtime amb història inventada.',
            '', '| Destí | Estat estructural | Cobertura de dades | Orígens | Política de taula |',
            '|---|---|---|---|---|']
        for row in inventory['rows']:
            lines.append('| '+row['target']+' | '+row['schema_state']+' | '+row['coverage_status']+' | '+
                ', '.join(route['source'] for route in row['source_routes'])+' | '+
                ', '.join(str(policy['history_policy']) for policy in row['table_policies'])+' |')
    lines+=['','## Ordre de treball','']
    for phase in plan['ordered_phases']:lines.append(str(phase['order'])+'. **'+phase['id']+'** — '+phase['action'])
    lines+=['','## Bloquejos de classificació','']
    lines.extend('- `'+code+'`' for code in plan['blocker_codes'])
    if not plan['blocker_codes']:lines.append('Cap camp o taula d’origen sense classificació acreditada. Això no autoritza importar ni activar circuits.')
    lines+=['','## Revisions i DDL pendent','']
    lines.extend('- `'+code+'`' for code in plan['review_codes'])
    lines+=['','El JSON associat conserva totes les correspondències camp a camp, els grups de derivació, els camps nous que es deixen per defecte/NULL, i els SHA de les fonts i evidències. Cap valor de files ni ruta privada s’hi publica.','']
    return '\n'.join(lines)


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source-dir',type=Path,required=True)
    parser.add_argument('--components-dir',type=Path,default=HERE/'audit_components')
    parser.add_argument('--owner-checkout',type=Path)
    parser.add_argument('--scope',choices=('all','intra'),default='all')
    parser.add_argument('--source-profile',choices=('current91-c43',CURRENT_C45_PROFILE,CURRENT_C46_PROFILE,CURRENT_C50_PROFILE,CURRENT_C51_PROFILE),default='current91-c43')
    parser.add_argument('--source-profile-sha256')
    parser.add_argument('--out-json',type=Path,required=True);parser.add_argument('--out-md',type=Path,required=True)
    args=parser.parse_args()
    try:
        result=build(args.source_dir,args.components_dir,scope=args.scope,owner_checkout=args.owner_checkout,
            source_profile=args.source_profile,source_profile_sha256=args.source_profile_sha256)
        for path in (args.out_json,args.out_md):
            if path.exists():raise Stop('OUTPUT_ALREADY_EXISTS')
            path.parent.mkdir(parents=True,exist_ok=True)
        args.out_json.write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n')
        args.out_md.write_text(render_markdown(result))
        print(json.dumps({'ok':not result['blocker_codes'],'counts':result['counts'],'blockers':len(result['blocker_codes']),'review_codes':len(result['review_codes']),'no_sql_executed':True}))
        return 2 if result['blocker_codes'] else 0
    except Exception as error:
        code=str(error) if isinstance(error,Stop) else 'PLAN_BLOCKED_REVIEW_INPUTS'
        print(json.dumps({'ok':False,'code':code,'no_sql_executed':True}),file=sys.stderr);return 2
if __name__=='__main__':raise SystemExit(main())
