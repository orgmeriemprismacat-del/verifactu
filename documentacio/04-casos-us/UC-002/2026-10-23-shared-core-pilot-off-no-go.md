# UC-002 — composició del nucli transaccional compartit amb pilot desactivat

**Data:** 23/10/2026  
**Candidata font:** #1218 @ `a6f5f08b662330ddcc5346fb79a705db705da4f6` (arbre original conservat).  
**`main` de partida:** `f86554dbe0a27c79f0d792e3180fb30af29a0454`, amb #1231, #1240, #1241 i #1242 integrades.  
**Branca de revisió:** `integration/uc002-active-shared-core-review-20261023`.  
**Estat:** IMPLEMENTAT EN BRANCA / NO-GO / **NO FUSIONAR SENSE REVISIÓ DE L'ENDPOINT ACTIU I TESTS**. No s'ha fet cap canvi d'entorn, DDL, FTP, SMTP ni cobrament.

## Deltes reals

- `sif/public/api/payments/register.php`: adapta el mateix endpoint signat existent; **no crea un nou registre de diners**. El nou recorregut UC-002 requereix `SIF_UC002_ORDINARY_CORE_ENABLED=1` **i** entorn `development`/`test`/`preproduction` **i** `INTRANET + MANUAL/TRANSFERENCIA + CHARGE`. En PROD no es pot obrir amb el flag. Si el client envia `derive_enrollment_order` sense pilot, es rebutja abans de la transacció. Dins del pilot: verificació de família F1/A i origen sota lock, derivació d'assignacions, guard de replay de fracció UC-023 i postcommit WEB. Fora del pilot: contracte d'atribució i resposta de registre anteriors; no s'invoca la nova projecció.
- `PaymentEnrollmentFundAllocationService`: quart paràmetre opcional `$uc002Ordinary=false` (tots els cridadors anteriors mantenen el contracte). Només quan és `true`: import textual exacte, cobertura neta i descomptes, guard de lot original en replay, comprovació `ORDRE` i `CURRENCY`. Sense aquest quart paràmetre continua la consulta de línia anterior, sense recuperar lots ni endurir imports d'altres canals.
- `CourseLegacyPaymentSyncService`: la consulta de rebuts manuals posterior al lock WEB només s'executa dins el pilot no productiu. En mode normal manté la projecció llegat anterior.
- `SifPaymentWorkspace`: nova lectura/planificador en branca, però els consumidors econòmics d'intranet estan tancats amb 503. `SifInternalApiClient` afegeix una operació d'avís tipificada sense enviar SMTP. `SifInternalInstallmentClient` i `Uc023GenericInstallmentReplayGate` s'inclouen només com a dependències d'integració: **UC-023 continua propietària de la primera F1 i de la ruta dedicada**.
- Regressions versionades de capacitat neta, replay UC-023, projector i lectura; `sif/tests/run-uc002-shared-core-release-fence-no-db.php` és una **inspecció estàtica** de 13 condicions, no un test PHP/MySQL/HTTP executat.

## Separació amb altres fronts

`PaymentRepository` de #1218 només introdueix deltes nous d'UC-023, per la qual cosa **NO** es reemplaça a `main` en aquesta PR. `sif/public/api/payments/installment.php`, l'emissor primera F1 manual, el circuit banc/TPV `Passar pagaments`, UC-047 i UC-058 no s'integren ni es donen per completats. `SAVE_SEND` de notes conserva `HOLD_POLICY`, 403 i la resolució de correus al front d'intranet amb `getauthSecretaria()`; no deriva en un mail de rebut.

## Criteris de revisió abans del merge o cutover

1. Comprovar sintaxi i contractes natius PHP del **HEAD exacte**, especialment l'endpoint ja existent `register.php`, l'assignador compartit i el callback llegat. Comparar mode flag OFF amb `main` per a WEB/Redsys, especials i assignacions preexistents.
2. Reconciliar el contracte UC-023 replay-only amb el propietari #929/#1228/#1238 i assegurar que l'activació del pilot no envia una nova primera F1 pel registre genèric.
3. Mantenir `PaymentRepository` de `main` fins a integració propietària UC-023 i no atribuir als canvis d'UC-002 cobertures no verificades.
4. Executar a la fase ajornada #1239 les 24 suites definides, més el nou fence estructural i regressions relacionades; MySQL8 amb dos processos/rollback/ACK ambigu, HTTP ACL/CSRF/HMAC i navegador. **Cap PASS atribuït en aquesta composició.**
5. Només després d'acceptació conjunta es podrà proposar retirar el 503 d'intranet i activar els dos flags separats (registre ordinari i projecció WEB), amb migracions i grants revisats. Els GET antics continuen 410.

**L'estat del desenvolupament del cobrament ordinari sobre factura existent en #1218 és COMPLET EN BRANCA, però aquest lot no acredita ni autoritza el seu funcionament a `main`.**
