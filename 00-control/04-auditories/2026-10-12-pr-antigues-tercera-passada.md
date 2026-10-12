# Tercera passada de PR antigues — 12/10/2026

Continuació de DEC-PR-HYGIENE-2026-10-12-01. Encàrrec de Meriem «CONTINUA». Contrastar contingut, consolidar candidates pendents i preservar treball actiu. Base llegida: `d5c021bd49ca0753b984f7e4da744be64728af83` (ja inclou fusió #681). No canvia decisions funcionals o fiscals.

## Resultat d'inventari de contingut

128 parelles de fitxers de #474/#317/#343/#554/#597/#609: lectura de SHA completa per ruta i un sol rengle de contingut per limitar volum; el SHA és del blob, no del rengle. Patches íntegres recuperats i rutes crítiques UC-004 llegides completes. No equival a revisió funcional integral de 128 fitxers. PHP/MySQL no executats en aquesta passada.

| PR | Dictamen |
|---|---|
| #474 | CONSERVAR: 10 rutes absents de main i de #558, incloent migració identitat legacy/preflight/repo/proves; 2 serveis diferents. No substituir per #558. |
| #317 + #343 | CONSOLIDAR en una sola candidata actual UC-004 P06, conservant 32 blobs font exactes, més un únic camp nou al config actual. No copiar història antiga ni config antic. Tancar les fonts només després de verificar manifest i candidata oberta. DRAFT / NO-GO runtime. |
| #554 | CONSERVAR: 7 rutes absents, 9 diferents i 4 idèntiques; projecció del canvi de curs i migració de checks no completament absorbides. |
| #597 | CONSERVAR: 15 idèntiques, 10 absents, 9 diferents; hi ha plans de projecció WEB/notificacions i bootstrap no integrats, no duplicar migrations sense revisar #609. |
| #609 | CONSERVAR: 22 rutes absents, 5 diferents, 2 idèntiques; procés de notificacions i ACL pendent, no donar-lo per implementat pel sol endpoint SIF. |
| #578 | Pendent de contrast per mapatge de rutes antigues checkout-support/checkout-legacy → fonts canòniques; patch recuperat, no classificat com redundant en aquesta passada. |

## Consolidació UC-004 P06

Encàrrec de neteja autoritza consolidar candidates reversibles. Aquesta consolidació conserva exactament els 9 fitxers nous de #317 i els 23 de #343. Únic canvi a fitxer existent: afegir `internal_api.invoice_before_payment_document_signed_path` al `sif/config/sif.php` actual, sense substituir cap altra configuració. Manifest de SHAs i procedència versionat a la candidata. Els docs antics conserven el seu tall; no homologar proves antigues contra main nou.

Revisats endpoints status/download, projecció PDF, client HMAC i proxy; sessió/CSRF/roles i config actual són dependències explícites. `intranet/inc/comprovarSessio.php`, `Date.php`, `Intranet.php` i el runtime complet d'intranet s'han de resoldre/verificar abans d'activar. La carpeta intranet actual és parcial; no s'afegeixen stubs. Tests PHP/lint/MySQL/HTTP/CSP/browser i permisos reals segueixen pendents. Cap fusió funcional ni desplegament.

## Matriu de blobs al tall

| PR | Ruta | Blob font | Blob main | Comparació |
|---|---|---|---|---|
| #474 | documentacio/04-casos-us/UC-011/03-unicitat-origen-legat-2026-10-09.md | abb71ec5ecfcb89c6a5c4fa015e6568271a4b378 | ABSENT | ABSENT |
| #474 | sif/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql | 60f5281411f27442afe8833560b9d01886fac6db | ABSENT | ABSENT |
| #474 | sif/scripts/preflight-uc011-legacy-coverage.php | 3795ef392ffdc8b464194194241d84abc6d25a25 | ABSENT | ABSENT |
| #474 | sif/src/Database/MigrationRunner.php | d896ab8be5ddc173bd3e8696d013a5420e3c763b | e1485e75e7f55318acb3a53bd981bf949bac5434 | DIFERENT |
| #474 | sif/src/Repository/HistoricalInvoiceLegacyCoverageRepository.php | d3bd6c0b0a4c5cf56b4392e42ee84025c373d395 | ABSENT | ABSENT |
| #474 | sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php | 220bbc054336b73483418617940f4cfccf70b803 | ABSENT | ABSENT |
| #474 | sif/src/Service/HistoricalInvoiceMigrationService.php | e9a7c8d87b3e00212fa3740d75671955d331363c | 3a30f77e19b0f675ba2eb774ae186036e3cdfc07 | DIFERENT |
| #474 | sif/tests/Integration/HistoricalInvoiceLegacyIdentityTest.php | 527ebd7ada2bce17cf569950c25942279a9be1a6 | ABSENT | ABSENT |
| #474 | sif/tests/run-uc011-migration-gate-tests.php | 50a36b78decf332ebdffc83b12f7661542e73bcf | ABSENT | ABSENT |
| #474 | sif/tests/run-uc011-preflight-state-tests.php | 1f59a401594912eb1774d9b0ff0873314ace77d2 | ABSENT | ABSENT |
| #474 | sif/tests/run-uc011-sql-contract-tests.php | 8ad34181b9b091a317223a5cd0d5a2ed8dffa8e1 | ABSENT | ABSENT |
| #474 | sif/tests/run-uc011-tests.php | 702b39fdbd47c208277e4cc313ad8200798a8ad2 | ABSENT | ABSENT |
| #317 | 00-control/03-inventaris/uc004-p06-control-prs-i-gates-2026-10-09.md | 22be81d91f9aba36b484b6b6e44d19c4c4ada1fc | ABSENT | ABSENT |
| #317 | documentacio/04-casos-us/UC-004/03-p06-backend-proves-i-bloquejos.md | a5b33c5c1f422247d79c97c66855c4a7f3027d92 | ABSENT | ABSENT |
| #317 | documentacio/04-casos-us/UC-004/04-p06-intranet-js-diferencial.md | 7e7610c8639e7932f54b001f8152042d55306d46 | ABSENT | ABSENT |
| #317 | documentacio/04-casos-us/UC-004/08-p06-validacio-tipus-pdf-2026-10-10.md | 0b77fd9a2d9c2a3a0c28e411cc6ce36b4d43ba43 | ABSENT | ABSENT |
| #317 | sif/config/sif.php | a46470f38354595efe874b910275ae07b2b7e942 | 47983148b3ec1652a584aa28dfc816b610738bd3 | DIFERENT |
| #317 | sif/public/api/factures/before-payment-document.php | cb24509010a5cc884f98192c02a171f5571353f6 | ABSENT | ABSENT |
| #317 | sif/src/Service/InvoiceBeforePaymentDocumentProjectionService.php | bed0302d5c4c4764eb4eb6b6627ad2b58ec286a4 | ABSENT | ABSENT |
| #317 | sif/tests/Integration/InvoiceBeforePaymentDocumentHttpEndpointTest.php | d5067257d19b688fdf2c01b3465b96ad788db62b | ABSENT | ABSENT |
| #317 | sif/tests/Unit/InvoiceBeforePaymentDocumentProjectionServiceTest.php | 6372d843ee864125f856da638c0c7654db36e825 | ABSENT | ABSENT |
| #317 | sif/tests/run-uc004-p06-unit.php | c1ffb1663b5041811e2b2657c787cf41a4d9092d | ABSENT | ABSENT |
| #343 | documentacio/04-casos-us/UC-004/05-p06-intranet-integracio-i-proves.md | 2f1c48584aaa35ae5ea3e2ee34684b3f92dd6e34 | ABSENT | ABSENT |
| #343 | documentacio/04-casos-us/UC-004/06-p06-diagrames-cerca-i-document-fiscal.md | 867e20e58a93d7aa01dc644861abe2b1228debd0 | ABSENT | ABSENT |
| #343 | documentacio/04-casos-us/UC-004/09-p06-contracte-resposta-status-2026-10-10.md | d50730fd8b163d3c3cc513f63ecbe2ee85c6f9ae | ABSENT | ABSENT |
| #343 | intranet/SifInternalDocumentClient.php | 0e2544c989e4303e7fdfcc4dcb069c61c93f6fe6 | ABSENT | ABSENT |
| #343 | intranet/SifInvoiceBeforePaymentAccess.php | bb82d7e578a35ef996eb666007d3fb726732525c | ABSENT | ABSENT |
| #343 | intranet/SifUc004DocumentResponseGuard.php | 432861d3cc407a721af98737c13195c75a90859a | ABSENT | ABSENT |
| #343 | intranet/SifUc004InscriptionSearchHtml.php | fe1b165d6d11ecc9c76d4b8a9eee376fe3f094fb | ABSENT | ABSENT |
| #343 | intranet/SifUc004InscriptionSearchInput.php | 9f2587ed8d30befff07c02fe68712c53067d77af | ABSENT | ABSENT |
| #343 | intranet/SifUc004IssueRequestValidator.php | b728e490676c665c3f678bb856a8f605ed685778 | ABSENT | ABSENT |
| #343 | intranet/ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php | 0308820d0fbe48744579e6d0b1e88500649ee37f | ABSENT | ABSENT |
| #343 | intranet/ajax/alumnes/sifFacturaAbansPagar.php | 37f3b64c6689ce7be007d57ac0c2e76de9492757 | ABSENT | ABSENT |
| #343 | intranet/ajax/alumnes/sifFacturaAbansPagarDocument.php | 99b9d08b829bdf877fd10f64c90e3560ab49b5c8 | ABSENT | ABSENT |
| #343 | intranet/ajax/alumnes/sifFacturaAbansPagarEntitats.php | ac75cd51662bea10d52950ae44d95d003827c886 | ABSENT | ABSENT |
| #343 | intranet/ajax/alumnes/sifFacturaAbansPagarToken.php | 0a3814f16ae886a47f78561b156af5d2867a2e0b | ABSENT | ABSENT |
| #343 | intranet/alumnes-genera-factura-abans-pagar.php | 698036e8e315a8fa6b5bfe359b1a2cd3767d155c | ABSENT | ABSENT |
| #343 | intranet/js/alumnes-genera-factura-abans-pagar.js | 6cafed39bb47bfde319590709889b6d8a6bb5252 | ABSENT | ABSENT |
| #343 | intranet/tests/run-uc004-p06.sh | 88a0595239556dc4c6ee43374f5235b194e52161 | ABSENT | ABSENT |
| #343 | intranet/tests/test-uc004-access-document-client.php | 92b116c8a34c105b536e881493362720d034ba90 | ABSENT | ABSENT |
| #343 | intranet/tests/test-uc004-document-client-loopback.php | 1591edd4e98a94c75956f8b669dbb22c44dd4ccd | ABSENT | ABSENT |
| #343 | intranet/tests/test-uc004-document-response-guard.php | 86c7b5f6241d355a3199e121051bec51e169e406 | ABSENT | ABSENT |
| #343 | intranet/tests/test-uc004-inscription-search.php | 95ec0fad79d5104f137b0aa4828888d441838c38 | ABSENT | ABSENT |
| #343 | intranet/tests/test-uc004-issue-request-validator.php | 6a5a4afd25895ebe7e35646da8c4122b594952b7 | ABSENT | ABSENT |
| #343 | intranet/tests/test-uc004-p06-browser.cjs | 2db4c4e492c0a99272eae087b74c6ddf25b05705 | ABSENT | ABSENT |
| #554 | documentacio/05-bases-de-dades/AUDITORIA-INTRA-DEV-CURS-TRACABILITAT-I-NORMALITZACIO-2026-10-11.md | 06168c250aa3bd79507b976428f72b397f2d00b7 | 135f8b3a691733e626d2cccf79a0445a764ed33a | DIFERENT |
| #554 | documentacio/05-bases-de-dades/AUDITORIA-SEPARACIO-REAL-BD-WEB-INTRA-SIF-2026-10-11.md | 0e6cad4de1b19bebe04c55ef75947931b9be800c | ABSENT | ABSENT |
| #554 | documentacio/05-bases-de-dades/QA-ESQUEMES-GREENFIELD-2026-10-10.md | 74c9f3c16d0743f4a490f3dca695619211801ea7 | 9e6e047b26714b943d4a4ddc5d63b7302eb169c7 | DIFERENT |
| #554 | documentacio/05-bases-de-dades/UC071-PROJECCIO-MOTIU-CANVI-INTRANET-2026-10-11.md | 4f79cdf90c00e22e1b65cbeb8489914b0257f437 | ABSENT | ABSENT |
| #554 | documentacio/05-bases-de-dades/WEB-DEV-INVENTARI-I-CANVIS-ESTRUCTURALS-2026-10-11.md | 7294bc35f22ca36db35e7ccd931db57a87d128c2 | ABSENT | ABSENT |
| #554 | intranet/CourseChangeReasonProjector.php | 8d3e99c84683b9606bf031b3524a89e7db81c081 | 8b3d127acd81d87ebe209fd00d8e5af96f956664 | DIFERENT |
| #554 | intranet/README.md | 206a885c054f04b6ae16bbdb3c4fc33f13f36bad | c91f17108d8b8202ef426d051ca47c2b53f67503 | DIFERENT |
| #554 | intranet/ajax/alumnes/realitzarCanviCurs_CanviCurs.php | e5d33bea899530208ae9b518d84df9acdcac1054 | ABSENT | ABSENT |
| #554 | intranet/database/diagnostics/2026_10_11_intra_dev_13table_inventory_readonly.sql | 796d3f433a4b17954462f7adade640e788cb9e97 | 796d3f433a4b17954462f7adade640e788cb9e97 | IDÈNTIC |
| #554 | intranet/database/diagnostics/2026_10_11_intra_dev_course_change_schema_state_gate_readonly.sql | d5dfd412bb6c7f06ea715a814b2ee553e69eb79d | d5dfd412bb6c7f06ea715a814b2ee553e69eb79d | IDÈNTIC |
| #554 | intranet/database/diagnostics/2026_10_11_intra_dev_export_15tables_postflight_readonly.sql | b206dc89e018b83198c0eb762e3bb43827c69c94 | b206dc89e018b83198c0eb762e3bb43827c69c94 | IDÈNTIC |
| #554 | intranet/database/migrations/2026_10_11_000003_restore_missing_checks_intra_dev.sql | c6bb867f5eb009de3d902eb13d83c02d23a304fd | ABSENT | ABSENT |
| #554 | intranet/tests/check-uc071-course-change-projection-integration.php | 3bfd835fe3776ef173454e52d11ec06a29eb9b18 | ABSENT | ABSENT |
| #554 | intranet/tests/run-uc071-course-change-reason-projection.sh | 7020fb04d6564093edb50347d63b2de81dc4e671 | ABSENT | ABSENT |
| #554 | intranet/tests/test-uc071-course-change-reason-projector.php | ace6e1d20c5c3a860b40e589458c212d5e1cbfda | 2aad2306956e71d115bc5248074a44052e8db1dc | DIFERENT |
| #554 | scripts/check-greenfield-web-intra-sql.py | 08e8b6ce1989f50a25255a7a70396ba04813ffb5 | 0aac6b2a48425f4a397460f0ecd2a20190289e44 | DIFERENT |
| #554 | sif/src/Service/CourseChangeCommandService.php | 59b4e248c4318a7ca6e675bb0a1b995bd201a338 | 26a04ef003c507898bd1063d83589762f5b6deb2 | DIFERENT |
| #554 | sif/src/Service/CourseChangeEconomicExecutionService.php | 22b1f1c242a69a83a9d48ca647ac324dd230bd43 | 20c920879653da7abd1eb36ebb72358988fb884e | DIFERENT |
| #554 | web/database/diagnostics/2026_10_11_web_dev_inventory_readonly.sql | 5915e0e917a3524f2e3518f900d7653378cdab98 | 5915e0e917a3524f2e3518f900d7653378cdab98 | IDÈNTIC |
| #554 | web/database/schema-next/README.md | caceb00926524d34de83aed56ebefdeded93ffda | d76e5a88fc63852439607bc152ac0587f16d608e | DIFERENT |
| #597 | README.md | 04f36546b0c3229ef400f909e5a5262025ea87be | 51011a87515ec7f5d0dbf53163cdaeb4cf2cdda6 | DIFERENT |
| #597 | documentacio-pendent-validacio/04-estat-final/05-model-bd-sif.md | c5dad6437513806122e3b65b052dd3d8a1c97c86 | b6c664d606c90712794f84ab4e01298d94f6f956 | DIFERENT |
| #597 | documentacio-pendent-validacio/04-estat-final/17-estat-final-bd-relacions.md | a4fb55fb42b951c9fecd71cd8c9fa8e0b965ff7c | ce94c93a5490eefd30ac96167cae0a950b810d38 | DIFERENT |
| #597 | documentacio/05-bases-de-dades/ARQUITECTURA-OBJECTIU-WEB-INTRANET-2026-10-10.md | a1dc6727f51175e27a494459c6394126a8334440 | 917eee0138371ea0f18cb750d59eae0a4935265a | DIFERENT |
| #597 | documentacio/05-bases-de-dades/AUDITORIA-PONTS-PHP-4-BD-2026-10-11.md | 252bd862dc11b6822e7c24c9a6086d489010ab1f | 252bd862dc11b6822e7c24c9a6086d489010ab1f | IDÈNTIC |
| #597 | documentacio/05-bases-de-dades/DECISIO-FACTURA-LOG-LEGACY-I-TRACABILITAT-2026-10-11.md | e49b496886291e415c185538dcfb79100f5b2a24 | e49b496886291e415c185538dcfb79100f5b2a24 | IDÈNTIC |
| #597 | documentacio/05-bases-de-dades/DICCIONARI-FUNCIONAL-SIF-DEV-2026-10-11.md | b788bf25d06d61d1b1f576aaa63e8123be1c7643 | b788bf25d06d61d1b1f576aaa63e8123be1c7643 | IDÈNTIC |
| #597 | documentacio/05-bases-de-dades/IMPLEMENTACIO-TRES-CIRCUITS-DEV-2026-10-11.md | d1854137e38319e4e8b934bfacfb4610b48bd831 | d1854137e38319e4e8b934bfacfb4610b48bd831 | IDÈNTIC |
| #597 | documentacio/05-bases-de-dades/MAPA-RELACIONS-4-BD-DEV-2026-10-11.md | e4ed51d4f3c38a1ebdc22fe8d1f08293f487d9e7 | e4ed51d4f3c38a1ebdc22fe8d1f08293f487d9e7 | IDÈNTIC |
| #597 | documentacio/05-bases-de-dades/MAPA_RELACIONS_4_BD_DEV_2026-10-11.md | ed4e5f819677c6b38bb3d520d8cc00322fae974e | ed4e5f819677c6b38bb3d520d8cc00322fae974e | IDÈNTIC |
| #597 | documentacio/05-bases-de-dades/diagnostics/2026_10_11_4bd_cross_db_preflight_readonly.sql | 196f5c8d580633b235dfda6d0d7126293d662613 | 196f5c8d580633b235dfda6d0d7126293d662613 | IDÈNTIC |
| #597 | documentacio/05-bases-de-dades/diagnostics/2026_10_11_factures_multinscripcions_factura_log_readonly.sql | 627394184795a3a72e7234c66e8616d065fab507 | 627394184795a3a72e7234c66e8616d065fab507 | IDÈNTIC |
| #597 | documentacio/05-bases-de-dades/diagnostics/exports_4bd_2026_10_11/README.md | 9503119bedccba6cae0ced923decbcff4b6128e5 | 44f03704bc699e95df151d73a3d87c8b3357d32a | DIFERENT |
| #597 | documentacio/05-bases-de-dades/diagnostics/exports_4bd_2026_10_11/gestio_dev_readonly.sql | 69b6a05b4afcdd8182641d78601e60fd930090f5 | 69b6a05b4afcdd8182641d78601e60fd930090f5 | IDÈNTIC |
| #597 | documentacio/05-bases-de-dades/diagnostics/exports_4bd_2026_10_11/intra_dev_readonly.sql | 0987f7efecf7d26725893772a6b3848c1659e227 | 0987f7efecf7d26725893772a6b3848c1659e227 | IDÈNTIC |
| #597 | documentacio/05-bases-de-dades/diagnostics/exports_4bd_2026_10_11/reconcile_4bd.py | b10c307e7e7c1f021633d5d61e77b384fbfcc6cc | b10c307e7e7c1f021633d5d61e77b384fbfcc6cc | IDÈNTIC |
| #597 | documentacio/05-bases-de-dades/diagnostics/exports_4bd_2026_10_11/sif_dev_readonly.sql | e9b75dbeae27829502d50c08493099dd1fe11ebb | e9b75dbeae27829502d50c08493099dd1fe11ebb | IDÈNTIC |
| #597 | documentacio/05-bases-de-dades/diagnostics/exports_4bd_2026_10_11/test_reconcile_4bd.py | ad05b7d300b14d56e031de5c8ae38f9f86dee242 | ad05b7d300b14d56e031de5c8ae38f9f86dee242 | IDÈNTIC |
| #597 | documentacio/05-bases-de-dades/diagnostics/exports_4bd_2026_10_11/verification_ddl_2026_10_11.json | d35db5f9821865b595ed220e98dc006af73c152e | d35db5f9821865b595ed220e98dc006af73c152e | IDÈNTIC |
| #597 | documentacio/05-bases-de-dades/diagnostics/exports_4bd_2026_10_11/web_dev_readonly.sql | 2549d1070130e4c21f66be042a3918ed038f7af7 | 2549d1070130e4c21f66be042a3918ed038f7af7 | IDÈNTIC |
| #597 | documentacio/05-bases-de-dades/inventari_relacions_4bd_dev.csv | 59bc67d1e2cc761a39cf780d04937d7722af8163 | ABSENT | ABSENT |
| #597 | documentacio/05-bases-de-dades/inventari_taules_4bd_dev.csv | 43e55c587ace05ea67a7cd421d45e4b7a03adb13 | ABSENT | ABSENT |
| #597 | intranet/SifIncidentNotificationProjection.php | ab2205074804330e2c34e9ae789d9ff4008a6f5d | ABSENT | ABSENT |
| #597 | intranet/SifInternalApiClient.php | 5885e5a6636c031393889de3a07623e7c9a57838 | 6c94667ea16cafa7347476fb4d978ec16d4c108a | DIFERENT |
| #597 | intranet/database/diagnostics/2026_10_11_sif_notification_projection_postflight_readonly.sql | dc5b20be642b2b16a4b0e16caa6210a06c689c12 | ABSENT | ABSENT |
| #597 | intranet/database/migrations/2026_10_11_000003_add_notifications_greenfield.sql | 5130561646e5a15aae1fe0e468dcab9dc693ad52 | ABSENT | ABSENT |
| #597 | intranet/scripts/sync-sif-incidents.php | 78cf20eafe2bd31fe74519d7d917fe452ac99b90 | ABSENT | ABSENT |
| #597 | intranet/tests/test-sif-incident-notification-projection.php | c9ffbb262f4ab471d18e2d7933075bb33cdb347c | ABSENT | ABSENT |
| #597 | sif/database/README.md | 09ae75947669056c91ba55d58969aa003b1ea057 | 185c5afa885cb3a1b450021e8d2c5c03738b4a68 | DIFERENT |
| #597 | sif/database/bootstrap/sif_dev_full_2026-10-11.sql | aa50acd6de91de4f9d66e9c2166c16cbff257e6c | ABSENT | ABSENT |
| #597 | sif/public/api/incidents/manage.php | c65a4afb1ae184d82aa1ef834c0586bd4bbbcfae | 7b7e9887843db74b3e8b4109a9ee07d9f3f93640 | DIFERENT |
| #597 | sif/src/Service/IncidentLifecycleService.php | c854391ef1a4217ecf1bea208fd12fb9ab1d08f9 | cad2943830751fcc14d6907ba908dfd09f05cab9 | DIFERENT |
| #597 | sif/src/Service/WebInvoiceRelationProjectionPlan.php | 5d037a09b5a11f0c6f1a6cc95f0c63af03989d25 | ABSENT | ABSENT |
| #597 | sif/tests/Unit/WebInvoiceRelationProjectionPlanTest.php | b933418d4eef2edb0d92dbc9f80b7317ea87247c | ABSENT | ABSENT |
| #609 | documentacio/05-bases-de-dades/NOTIFICACIONS-INTRANET-I-SIF-2026-10-11.md | 9a1bb1e6e44eb9518e0a2e6a1ddd2d8bc728313f | ABSENT | ABSENT |
| #609 | documentacio/05-bases-de-dades/NOTIFICACIONS-SIF-SYNC-CONTRACTE-I-CUTOVER-2026-10-11.md | 5971abce9bfdd0912e5ed5481321427b209f2406 | ABSENT | ABSENT |
| #609 | intranet/IntranetErrorNotificationProducer.php | b0e0b106bc421f4f275f54cd66dbaeacbded3b8c | ABSENT | ABSENT |
| #609 | intranet/NotificacionsService.php | 162b12329ec70418a6d894a4e7c158e3f10e4cfe | ABSENT | ABSENT |
| #609 | intranet/NotificationAudienceResolver.php | 31a87d629cdbe6a371f851c68a0c74d282e46886 | ABSENT | ABSENT |
| #609 | intranet/SifIncidentNotificationBridge.php | dfee43bbc640608a46b71301d4389bfe6190c6c2 | ABSENT | ABSENT |
| #609 | intranet/SifIncidentSyncApplication.php | 40f3f0ad5fb09c1089dab7bd27c7ceaa9db2ac10 | ABSENT | ABSENT |
| #609 | intranet/SifIncidentSyncRunner.php | b80d4ad18f8731e78ecd6c8f8fd80935b01fe875 | ABSENT | ABSENT |
| #609 | intranet/SifInternalApiClient.php | 8369b54e986aed0e5729242c176eba9b88c053bf | 6c94667ea16cafa7347476fb4d978ec16d4c108a | DIFERENT |
| #609 | intranet/ajax/notificacions.php | a1df0d24dd169816db346bbcd97ce22853308528 | ABSENT | ABSENT |
| #609 | intranet/ajax/syncSifNotificacions.php | 0b6a050136d563a883488176a66de95eb4141ad9 | ABSENT | ABSENT |
| #609 | intranet/cli/sync-sif-notificacions.php | 016f46427626b775360c6e4d1a7ac510e2cb137e | ABSENT | ABSENT |
| #609 | intranet/database/diagnostics/2026_10_11_intra_dev_notificacions_postflight_readonly.sql | bfd769f962cdc9522f6a998d008c6e1899b74276 | ABSENT | ABSENT |
| #609 | intranet/database/diagnostics/2026_10_11_intra_dev_notificacions_preflight_readonly.sql | 74a4c852b6881869f52b4f8945beaba039340ef9 | 74a4c852b6881869f52b4f8945beaba039340ef9 | IDÈNTIC |
| #609 | intranet/database/diagnostics/2026_10_11_intra_dev_notification_audience_readonly.sql | 0c48ed2289a60123af4fb2e5d4ab608b9f1994f7 | 0c48ed2289a60123af4fb2e5d4ab608b9f1994f7 | IDÈNTIC |
| #609 | intranet/database/migrations/2026_10_11_000003_add_notificacions_and_recipients_dev.sql | 5ddcf039f2a8f30031be633350d992ffd1872062 | ABSENT | ABSENT |
| #609 | intranet/database/schema-next/README.md | b64321c917efe7e81e13ca23b4c25ebfd2f74826 | f5d8c1b45fd6d57aa9e45cacca9967b3e06b9208 | DIFERENT |
| #609 | intranet/js/notificacions.js | 9dcb3a4f52436e451fcd0b3eeb590a36ca69e58b | ABSENT | ABSENT |
| #609 | intranet/notificacions.php | 40869cd91c16edb984503674666b3aa4ee41e24b | ABSENT | ABSENT |
| #609 | intranet/tests/test-application-error-notification-producer.php | 86a054bc2fd66854dadfb78bbdf1d7dfe6de6895 | ABSENT | ABSENT |
| #609 | intranet/tests/test-notificacions-service.php | b542f78073bfeda7496ac7ecf5c0b86fbfa9b7c8 | ABSENT | ABSENT |
| #609 | intranet/tests/test-notification-cursor-canonical.php | 780276ebf949d74fe5ae11b1a3cfd1c28afd7a89 | ABSENT | ABSENT |
| #609 | intranet/tests/test-sif-incident-client-configuration.php | 14bb6e18aa671c4cbf1671db9f837758e0c96d3b | ABSENT | ABSENT |
| #609 | intranet/tests/test-sif-incident-notification-bridge.php | f47ad2926e602ec30d8c08f1410390fd202f6f40 | ABSENT | ABSENT |
| #609 | sif/database/diagnostics/2026_10_11_sif_dev_notification_sync_readonly.sql | a62350b7841d90d621b8a97b0b0a03b45a54197f | ABSENT | ABSENT |
| #609 | sif/public/api/incidents/manage.php | f7bb29912f3cad2cb9ca713d53b0f300df42741b | 7b7e9887843db74b3e8b4109a9ee07d9f3f93640 | DIFERENT |
| #609 | sif/src/Repository/IncidentRepository.php | 83812c081f6a68509af86a91faa70a171a2ce19f | 5d552c5e38661262b9d1ceba48f81ee6e151623f | DIFERENT |
| #609 | sif/src/Service/IncidentLifecycleService.php | 9bcf9cc80d69498eb783e1c2af82e01535473d5e | cad2943830751fcc14d6907ba908dfd09f05cab9 | DIFERENT |
| #609 | sif/tests/Integration/IncidentNotificationSyncPageTest.php | 67a5a1c48aa0df4b6de74217c9696394fdf93058 | ABSENT | ABSENT |


## Consolidació executada

- #703 oberta com a candidata UC-004 P06; head `7bf4e096dcd8e99e8df2b5f28ef51a629ed5efd1`. Verificats 32 blobs font exactes i config exactament igual al main de base més una línia. Diff: 35 fitxers, 0 línies eliminades. #317/#343 tancades amb enllaç a manifest i pendents; branques preservades. No merge funcional.
- #681 fusionada per un altre treball al commit `d5c021bd49ca0753b984f7e4da744be64728af83`. #633 contrastada ara: repo, test i runner són idèntics a main; migració antiga `2026_10_04_000001_create_enrollment_payment_flow_lock.sql` és idèntica per blob a `2026_10_12_000006_create_enrollment_payment_flow_lock.sql` (`b54ac79d5cb0ebe2e068e49eff447d4b1302b7c4`). No crear una segona migració amb el nom antic. #633 es pot tancar com a font íntegrament integrada via #681; proves reals dues connexions MySQL i E2E continuen pendents de la integració actual.

[PR #703](https://github.com/orgmeriemprismacat-del/verifactu/pull/703). Manifest de candidata: `documentacio/04-casos-us/UC-004/12-p06-source-manifest-2026-10-12.json`. Les 4 peces de #633 sumen 132 parelles/rutes contrastades en aquesta passada (una amb nou nom de migració). Total acumulat de les passades 2+3: 229 parelles/rutes; és contrast de contingut, no 229 tests.
