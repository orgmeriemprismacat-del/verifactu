# UC-047 · Compatibilitat OFF/ON del projector WEB després de SIF PACK

**Data:** 26/10/2026 · **Propietat:** PR [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946) · **HEAD de codi inicial auditat:** `ad1cd95e12013554069e59195584e9f6846e1314` · **HEAD després de les correccions i proves:** `3e61bd03e9b05e30545cecfee14fb7da84e4802c`.

**Dependència:** PACK íntegre d'un sol receptor de la [#1311](https://github.com/orgmeriemprismacat-del/verifactu/pull/1311), sense importar-hi codi de UC-047 ni el multireceptor de UC-088. Contracte preexistent `SIF_UC047_WEB_WRITE_ENABLED`: només el valor literal `1` activa el resum durable i l'escriptor WEB independent. No es crea cap decisió fiscal nova ni s'aprova desplegament.

## Error confirmat en el candidat propietari

El blob anterior `RedsysLegacySyncingProcessor.php@dbf9ebbc0f7c61c29f5e8ef59df9cdd5fb7eb8ff` exigia `summaryWriter()` a qualsevol rebut projectable sense consultar el flag. Sense una tercera connexió WEB, un PACK amb F1+CHARGE confirmats podia fallar després del commit fiscal fins i tot amb UC-047 OFF. La versió antiga de `LegacySyncService.php@9b7aefe80311eaaab34834c430f9eab328a78127` denegava totes les crides legacy de cinc arguments, independentment del flag. Aquest comportament era incompatible amb el tall voluntari ja existent a `main`.

## Implementació acotada feta a la branca #946

1. `sif/src/Service/RedsysLegacySyncingProcessor.php@98219479dc479f6542db1a897b9025a457c0c826`: calcula `$uc047Enabled = getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1'`. Els controls addicionals de SIF/UUID i de connexió WEB d'escriptura dedicada s'apliquen **abans de projectar diners quan ON**. Amb OFF, conserva el circuit comercial ja existent per PACK, GRUP, CURS i deute retirat; només la projecció durable nova queda inactiva. La branca no genera una segona F1, CHARGE ni DS_ORDER.
2. `sif/src/Service/LegacySyncService.php@4e8923275faee2d150bbb77205d301e6cd479d95`: amb OFF i sense `sifDb` explícit, la crida legacy de cinc arguments torna a projectar només els marcadors de `INSCRIPCIO` i `REGAL` per repositori existent, sense suplantar el journal. Amb ON, rebutja 409 aquesta crida sense context SIF, i la projecció versionada es manté al camí amb context fiscal explícit.
3. Les proves existents que exerciten UC-047 ON (`uc047-worker-writer-preflight-no-db.php`, `run-uc047-postcommit-no-db.php` i el test de CURS) fixen ara el flag explícitament i el restauren quan cal. El preflight incorpora cinc casos OFF: PACK, shared receipt, withdrawn-debt, CURS i flag truthy no literal.
4. Test nou `sif/tests/Contract/uc047-pack-cutover-legacy-summary-no-db.php`: 9 afirmacions definides sobre **el servei i repositori PHP reals**, amb PDOStatement simulat; OFF accepta marcadors legacy controlats i ON denega el bypass del SIF. Connectat als dos runners UC-047 i al lint del workflow.

**Còpia de seguretat:** `archive/uc047-946-before-off-on-reconcile-20261026-ad1cd95e` (HEAD anterior intacte). No s'ha modificat `main` ni els fitxers de la #1311.

## Evidència delimitada

- **PASS 12/12 controls estructurals** llegint els blobs remots efectius de GitHub: ordre de projecció, guard literal ON/OFF, escriptor independent ON, test actual, tests de regressió existents i wiring dels runners/CI.
- **PASS PHP 8.4.24, 9/9**, sobre una reproducció focal del bloc OFF/ON del mètode `syncAfterSifSuccess` amb repositori simulat. **No és el fitxer complet de producció ni el nou runner publicat**, i no pot certificar la suite completa.
- **NO EXECUTAT:** PHP lint dels fitxers complets de #946, el nou contracte original del repo, suite focal UC-047 completa, PHP unit de CURS, MySQL8 amb dues sessions, cursor de journal/recovery, callback Redsys, SMTP, AEAT, builder PAY ni HTTP/E2E. La infraestructura Actions no està iniciant runners (jobs amb 0 passos).

## Integració selectiva pendent

La #946 continua DRAFT, i encara conté canvis d'altres fitxers UC-047 i diferències amb el `main` actual. **No fer merge en bloc** ni promoure l'executor de #946 cap a #1311 sense reconciliació de SHA. Abans de GO: execució real del test OFF/ON i del runner del processador, comparació de les dependències `Uc047LegacyWebWriterConnection`, `LegacySummaryRecoveryService` i journal, integració selectiva que conservi els canvis de `main`, i finalment proves WEB-DEV/PAY-DEV. La verificació de DEV i el desplegament són portes independents.
