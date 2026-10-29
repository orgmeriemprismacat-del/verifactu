# UC-069 · Contracte fiscal V1/V2 al SIF i preflight d'evidència obligatòria

**17/10/2026 · Implementat sobre la candidata principal #1067 (DRAFT) · NO-GO global.** Main de referència `489c2bcff4a1dae1b95c369c171e817f199a1142`. El canvi no introdueix cap nova aprovació fiscal, no modifica els guards d'IDOtro i no obre els sis endpoints INTRANET (continuen **HTTP 503 incondicional**). Cap merge, DDL, deploy, FTP o dades reals.

## 1. SIF: una previsualització UC004-V1 no pot incorporar identificació fiscal V2

**Defecte reproduït** amb el validador productiu exacte: `InvoiceBeforePaymentHttpInputValidator` deixava passar `billing_country`, `billing_id_type` i `billing_id_country` sota `UC004-V1` en mode preview, tot i que el client V1 històric no ofereix garantia del nou context d'identificació. `billing_document` ja requeria V2 i l'emissió V1 estava bloquejada; no hi ha evidència de factures reals errònies.

El guard [`909b94b`](https://github.com/orgmeriemprismacat-del/verifactu/commit/909b94bb415a72dd8e33f356b01f1d5a9fc3d987) limita V1 a preview consultiu, mantenint només observacions i la província que el client antic ja transportava. **Qualsevol** país fiscal, tipus, país documental o número corregit exigeix `UC004-V2`. També conserva la denegació de tota confirmació V1. El SIF rebutja amb 422, encara que un consumidor autenticat intenti saltar-se el dispatcher d'INTRANET. La UI no és la font d'autoritat.

- Validador antic Git blob `bf1823e4205f8900d11cb9afe017b7f24e8b2436`; actual `396b391e39fa82984986ee615c519d1cbc9733b1`.
- Runner focal real `sif/tests/run-uc069-v1-v2-declarations-no-db.php`, blob `e0a9c69a0c635286c81871ef4659e6a30cf3ffa8`.
- Unitat `sif/tests/Unit/InvoiceBeforePaymentHttpInputValidatorTest.php` ampliada, blob `1e5adcef322f95f87b33e573c0b11b964c5a63f3`.
- Runner transversal `sif/tests/run-uc069-v1-proxy-to-sif-no-db.php`, blob `27586c4c490c02ee83d92ede10bf29085b365d70`.

**Proves executades PHP 8.4.24 -n sobre blobs exactes amb git hash-object:** abans **8 PASS / 4 FAIL** sobre 12 casos; després **12 PASS / 0 FAIL**, incloent V1 consultiu, V1 província i V2 complet/confirmat. La prova transversal **12 PASS / 0 FAIL** sobre validador i dispatcher reals d'INTRANET més SIF, amb un client V1 *doble de registre*, no amb HMAC o HTTP. No sumar aquests casos com a 24 escenaris E2E diferents. [Evidència JSON detallada](../../05-proves-i-evidencies/UC-069/2026-10-17-sif-v1-fiscal-identity-contract.json).

## 2. Preflight d'UC-004: esquema fiscal i índex únic

La CLI `sif/scripts/preflight-invoice-before-payment-from-legacy.php` només revisava connectivitat SIF, la taula `invoice_before_payment_coverage` i les dues bases de dades legacy. **No podia donar NO-GO concret per absència de les taules obligatòries del callback UC-069**, `billing_profile_history` i `sif_audit_event`.

S'ha afegit `InvoiceBeforePaymentEvidenceSchemaPreflight::inspect(PDO)`, blob `26c051dc0e8676f304b2729f819cbe3313489050`. Només fa consultes `SHOW`; comprova les dues taules per nom exacte (sense fals positiu per comodins LIKE), **10 columnes del perfil**, **19 columnes d'auditoria** i la unicitat ordenada `(SUBJECT_TYPE, SUBJECT_ID, VERSION_NO)`. Aquest contracte coincideix amb la DDL canònica `2026_09_15_000003_add_functional_audit_control.sql`, blob `7853919c63bbe39d712ffb715c89f1283badbdd9`: **0 columnes requerides absents** i índex únic verificat estàticament.

El preflight real, blob anterior `32939c45f67164004fd011fbf343e7434594e418` i nou `86834c2a68f589b3c90bbadbfb1cd64f6116ebe3`, incorpora els cinc resultats de l'inspector a la seva resposta. **Si l'entorn és production, torna error abans de cap `ConnectionFactory::make`**, en lloc de consultar la BD malgrat informar `environment_not_production=false`. La prohibició d'execució a PROD no depèn del fet que les connexions siguin només lectura.

**Proves executades:** `php sif/tests/run-uc069-evidence-schema-preflight-no-db.php` sobre codi exacte i PDO sintètic: **17 PASS / 0 FAIL**, runner blob `5558ac6735281f9cc51e2a1994f5591d9aeb03f3`. La CLI completa s'ha executat només amb **configuració i ConnectionFactory falses**, sense cap connexió de xarxa: DEV amb esquema sintètic complet → `ok=true`, DEV sense auditoria → `ok=false`, i configuració `production` → error abans de connexions. Són simulacions, **no** el resultat de cap BD DEV/PRE/PROD real. [Manifest d'evidència i exclusions](../../05-proves-i-evidencies/UC-069/2026-10-17-preflight-fiscal-evidence-17-pass.json).

## 3. Estat d'integració i seguiment

`.github/workflows/uc069-v2-atomic-integrated.yml` ha incorporat els dos nous runners de contracte V1 i el runner d'esquema (aquest darrer amb PHP/PDO habilitat, sense `-n`); inclou lint del preflight i inspector. El codi pertany **només** a #1067, no a `main`.

La candidata #1067 ja conté el guard central de #1070, el client signat V2, el receptor fiscal atòmic, `billing_profile_history`, `sif_audit_event`, els errors/replay i la UI inactiva; les #1070/#1071 estan marcades superades. #1069 és el cutover de publicació posterior, DRAFT/BLOQUEJADA. #871, #1063 i #1065 són merged a main; no replicar-los aquí.

**Encara NO VERIFICAT:** tota la suite PHP/Node al mateix checkout ni CI remot amb passos executats, connectivitat física SIF/legacy, MySQL8/dues transaccions/rollback/replay, HMAC/CSRF/HTTP amb sessió real, PDFs/QR/XML/AEAT/SMTP, Redsys i entorn PRE/PROD. Les decisions fiscals internacionals i l'executor multireceptor #856 segueixen NO-GO. Aquestes proves requeriran una fase d'entorn controlada; no afirmar que han passat.

**Conclusió:** s'han resolt dos buits **executables** de la UC-069 sense migracions ni dades reals: eliminació de l'ambigüitat V1/V2 dins del SIF i verificació prèvia de les dependències de persistència fiscal. **UC-069 global encara no és GO ni desplegada.**

**Revalidació d'entorn (17/10/2026):** el preflight admet exclusivament `development`, `test`, `testing`, `preproduction` i `local`; noms desconeguts com `prod` es deneguen **abans de ConnectionFactory**. Font CLI blob `86834c2a68f589b3c90bbadbfb1cd64f6116ebe3`, runner d'esquema ampliat `9754e11686385474eed8959cc77da98a060800a3`: **17 PASS / 0 FAIL** amb PDO sintètic. Configuracions `production`, `prod` i `unknown` comprovades únicament amb factoria de connexió falsa; sense BD real ni activació.

**Paritat de motor transaccional / Unicode:** `SHOW TABLE STATUS` comprova ara **InnoDB i collation utf8mb4** a `billing_profile_history` i `sif_audit_event`. Una taula que existeixi però sigui `MyISAM` o només `utf8` provoca NO-GO, encara que columnes i índexs existeixin. La DDL canònica ja defineix ambdues taules `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4`. Simulacions locals noves: InnoDB absent → `sif_billing_profile_storage=false`; auditoria amb collation `utf8_general_ci` → `sif_audit_event_storage=false`. **17/17 PASS** del runner exacte publicat, sense inspeccionar cap BD real. [Evidència actualitzada](../../05-proves-i-evidencies/UC-069/2026-10-17-preflight-fiscal-evidence-17-pass.json).
