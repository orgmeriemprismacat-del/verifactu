# UC-012 — Bloquejos de coherència: replay de cobrament i factures compartides

**Revisió estàtica del 09/10/2026.** Font principal: PR [#224](https://github.com/orgmeriemprismacat-del/verifactu/pull/224), head `1de72fc81b3ecca094cf9d43c182307cb9e6a180`, no fusionada. No hi ha cap resultat d'execució MySQL ni desplegament verificat. Aquest document **no** autoritza cap canvi de migració ni cutover.

## F-012-REPLAY-01 — Reús d'esdeveniment sense comparar la nova petició (BLOQUEJANT)

**Evidència d'implementació:**
- `sif/src/Service/DebtClaimLifecycleService.php`, `resolveAfterPayment()`, aproximadament línies 653-723: forma la clau `UC012|PAYMENT|{uuid_payment}`, consulta `findEventByIdempotencyKey` i, si existeix, retorna immediatament `case` i `event` del primer registre. Aquesta branca **no** compara el nou `source_id`, `uuid_factura` ni `outstanding_after`.
- `sif/src/Repository/DebtClaimCaseRepository.php`, `recordPaymentLink()`, aproximadament línies 343-400: sí genera hash de `uuid_payment`, `uuid_factura` i `outstanding_after` i rebutja payload contradictori; però en la branca anterior aquest mètode no s'executa.
- `sif/tests/Integration/DebtClaimLifecycleServiceTest.php`, `testFullPaymentClosesClaimAndPaymentReplayKeepsSameClosedCase()`, línies 321-366: prova reús **amb el mateix input**, no cobreix una reutilització contraditòria d'identitat o saldo.

**Risc:** un reintent signat, però associat accidentalment a una altra inscripció/factura o amb nou saldo, pot rebre l'expedient anterior sense cap conflicte. No s'afirma que el cas s'hagi produït ni que un actor sense rol pugui explotar-ho; sí que el contracte d'idempotència de la UC ha de comparar peticions equivalents.

**Correcció exigida:** abans de retornar el registre existent, tornar a verificar la identitat canònica de l'expedient i factura; comparar el payload econòmic normatiu (o mantenir el hash d'un payload canònic complet). Si divergeix: resposta tipificada `CONFLICT` sense exposar un case aliè ni aplicar side effects. Per imports, normalització decimal exacta en cèntims.

## F-012-GROUP-01 — Un cas per ID_INSC vs una obligació compartida (BLOQUEJANT DE DISSENY)

**Evidència d'implementació:**
- `SifInternalDebtClaimClient::prepareNotice()` envia `source_type=LEGACY_INSCRIPTION` i `source_id=idInsc`.
- `DebtClaimCaseRepository::openOrReuse()` calcula `OPEN_CASE_KEY='DEBT_CLAIM|'.SOURCE_TYPE.'|'.SOURCE_ID` (aprox. línies 25-47).
- `DebtClaimLifecycleService::resolveAfterPayment()` consulta `findOpenBySource($db,'LEGACY_INSCRIPTION',$sourceId,true)` i enllaça/regularitza **aquell únic expedient**.
- `sif/public/api/claim-payments/register.php` usa `ClaimPaymentBalanceGuard::outstandingBalance` sobre el `UUID_FACTURA` fiscal i passa `source_inscription_id` i saldo a `resolveAfterPayment` després del commit econòmic.

**Control existent a `main` (UC-024, verificat per lectura de codi):** `sif/src/Repository/ClaimPaymentInvoiceLinkRepository.php`, `assertMatches()`, consulta `fact_rels` per `SOURCE_TYPE='INSCRIPCIO'` i `RELATION_TYPE='ORIGIN'` i compta les inscripcions diferents de la factura. Si el recompte és diferent d'1, retorna `SifException::conflict` (HTTP 409): **`Claim payment invoice has multiple inscription origins and requires explicit allocation`**. Això aplica a `resolveUniqueOriginForInscription()`, `assertUuidMatches()` i `assertNumVisibleMatches()`, cridats des de `sif/public/api/claim-payments/register.php` **abans del cobrament econòmic**. En conseqüència, **aquest endpoint no hauria de registrar una imputació compartida implícita**. No hi ha prova d'execució d'aquest contracte en MySQL durant aquesta auditoria ni evidència de producció.

**Test ja escrit a `main` (UC-024):** `sif/tests/Integration/ClaimPaymentInvoiceLinkRepositoryTest.php::testRejectsInvoiceWithMultipleInscriptionOrigins()` construeix una segona relació `fact_rels` i espera `SifException` 409. **TEST ESCRIT, NO EXECUTAT en aquesta auditoria.**

**Risc pendent, ara delimitat:** la facturació de grup/empresa **no queda resolta**: aquest flux rebutja les factures amb múltiples orígens, de manera que cal dissenyar una imputació explícita per pagador, factura, participants i obligacions. Si en el futur s'habilita un altre canal o s'elimina el guard, es podria tancar un sol case i mantenir reclamacions pendents d'altres inscripcions; no presumir que aquest cas ja es produeix a través de l'API actual. Verificar a banda altres canals de cobrament.

**Decisió d'arquitectura pendent:** establir si la unitat de reclamació és l'**obligació del pagador/factura** o una inscripció concreta. Quan factura i pagador existeixen, han de ser els identificadors autoritatius per evitar N reclamacions econòmiques d'un sol deute; en llegat sense factura cal una equivalència explícita i traçable. No fusionar cegament l'esquema invoice-centric #140 amb l'esquema source-centric #224: les seves claus i taules són incompatibles, tal com recull `00-inventari-estats-i-bloquejos.md`.

## Proves necessàries, absents del contracte actual

| ID | Escenari amb fixtures sintètiques | Acceptació | Estat |
| --- | --- | --- | --- |
| UC12-RP-01 | `UUID_PAYMENT` i input idèntics, case tancat | Retorna mateix event/case, sense segon registre | **ESCRIT** a #224; **EXECUCIÓ NO VERIFICADA** |
| UC12-RP-02 | Mateix `UUID_PAYMENT`, `source_id` diferent | `CONFLICT`, cap informació d'expedient aliè | **CORRECCIÓ PROPOSADA A #337, TESTS ESCRITS; NO EXECUTATS** |
| UC12-RP-03 | Mateix `UUID_PAYMENT`, `UUID_FACTURA` diferent | `CONFLICT`, zero mutacions | **CORRECCIÓ PROPOSADA A #337, TESTS ESCRITS; NO EXECUTATS** |
| UC12-RP-04 | Mateix `UUID_PAYMENT`, `outstanding_after` diferent | Reconciliació/CONFLICT segons contracte aprovat; no acceptació silenciosa | **CORRECCIÓ PROPOSADA A #337, TESTS ESCRITS; NO EXECUTATS** |
| UC12-GR-00 | Factura F amb dos orígens A+B enviada a l'API UC-024 sense imputació explícita | `409` abans del moviment; no es registra cap pagament implícit | **TEST ESCRIT a `main` (UC-024); EXECUCIÓ NO VERIFICADA** |
| UC12-GR-01 | Factura empresa F amb inscripcions A+B i dos cases oberts; futur ingrés explícitament imputat | Cap avís reclamable per deute F després de saldo zero; casos consolidats/tancats segons model | **PENDENT MODEL D'IMPUTACIÓ I E2E** |
| UC12-GR-02 | Mateix F, ingrés parcial | Deute real restant, expedients/avisos compatibles amb el mateix pagador | **PENDENT MODEL I E2E** |
| UC12-GR-03 | Avís pending d'un participant i cobrament total per un altre | Cancel·lació de qualsevol avís pendent de la mateixa obligació; no SMTP obsolet | **PENDENT MODEL I E2E** |


## Evolució 09/10 — PR #337, reparació proposada i límits de prova

[PR #337](https://github.com/orgmeriemprismacat-del/verifactu/pull/337) és una **PR en esborrany dirigida a la branca de #224**, no a `main`. Head `c58ee439a89501f0ddd1cb7eb2ade9daa5f41a01`; diff verificat de només quatre fitxers:
- `sif/src/Service/DebtClaimLifecycleService.php` (blob `f64afcafc00aa4019c165f2a72e359725d0d9968`): comprovació de `SOURCE_TYPE` i `SOURCE_ID` abans de reús; crida a la validació de hash canònic del repositori per `uuid_payment`, `uuid_factura` i `outstanding_after`; confirmació del mateix case.
- `sif/tests/Integration/DebtClaimLifecycleServiceTest.php` (blob `1308748e2c1d45dc7b3cc89d62ad060dc03adadb`): replays equivalents/contradictoris i verificació d'un sol event.
- `sif/tests/Contract/uc012-payment-replay-no-db.php` (blob `e89afebfe33039021b0bdb0af101345cf9f2a09e`): nou contracte aïllat amb **9 escenaris definits**, el servei i repositori reals, i un fake de PDO que rebutja escriptures SQL.
- `sif/tests/run-uc012-replay-no-db.sh` (blob `54e1d43d51d5e69526da3f5801c52f2723125a2f`): runner previst per `php -l` i 9 escenaris sense MySQL.

**Important:** 9 escenaris **ESCRITS** no són 9 escenaris superats. Els tres workflows associats al commit head de #337 — `SIF checks` (`37922471558`), `SIF PHP MySQL tests` (`37922471735`), `UC-004 SIF secure flow checks` (`37922471542`) — consten com a `failure`, però els jobs no tenen passos consultables i els logs retornen `BlobNotFound`. **No es pot concloure ni error funcional ni PASS.** Tampoc s'ha executat MySQL 8, SMTP ni una prova d'empresa/grup real.

**Nou gate de semàntica temporal:** `claim-payments/register.php` recalcula el saldo després de registrar el moviment; si després hi ha altres cobraments i es reintenta un pagament antic, el saldo actual pot diferir del saldo històric emmagatzemat. El nou check proposat a #337 és deliberadament **fail-closed a 409/reconciliació**; validar aquesta decisió de producte per no provocar falses incidències en reintents legítims amb múltiples pagaments successius. No acceptar tampoc replays silenciosos amb dades econòmiques canviades.

**ESTAT DEL LOT:** implementació proposada en branca; tests escrits, execució no acreditada; #224 i #140 encara NO-GO. El risc `F-012-GROUP-01` continua sense correcció.

## Actualització posterior — Control de l'expedient al repositori i proves de #337

**Branca candidata:** `fix/uc-012-payment-replay-invariants-2026-10-09`, [PR #337](https://github.com/orgmeriemprismacat-del/verifactu/pull/337), head `7aceda69ee0612ffa856609a09e75ba970aa89a6` en aquesta inspecció. **Base de PR:** `fix/uc-012-entrega-2026-10-08` / #224. L'apartat anterior amb 4 fitxers i 9 escenaris descriu la versió inicial de #337; l'estat posterior és **5 fitxers i 10 escenaris escrits**.

### Canvi específic de seguretat i invariants
- `sif/src/Repository/DebtClaimCaseRepository.php`, blob `c29bb1e22d0ccbc5fa9e53413ab5c39d724227c0`: abans de retornar un `PAYMENT_LINK` ja existent, exigeix que `existing['UUID_CASE'] === uuidCase`, a més de l'event type i el hash econòmic. Una crida directa al repositori amb el mateix pagament però expedient diferent ha de generar 409 sense mutació.
- `sif/src/Service/DebtClaimLifecycleService.php`, blob `f64afcafc00aa4019c165f2a72e359725d0d9968`: comprova inscripció al fast path i torna a passar per `recordPaymentLink()` perquè validi la identitat i el hash, fins i tot amb case tancat.
- Test d'integració candidat `sif/tests/Integration/DebtClaimLifecycleServiceTest.php`, blob `28a0377fad3e2640007d3d7d50e29ee326d121cf`: comprova reús idèntic, divergències, saldo equivalent i reutilització directa a expedient diferent.
- Contracte candidat `sif/tests/Contract/uc012-payment-replay-no-db.php`, blob `9f3b36cd97e280c00ca768b654dd0dac0a9a9396`: **10 escenaris definits**, dels quals 9 travessen el servei i 1 invoca directament el repositori amb un fake de PDO que només accepta SELECT. Runner `sif/tests/run-uc012-replay-no-db.sh`, blob `248e36aded49e7f408f35ba853dcd6d119178799`: lint de servei, repositori, integració i contracte.

### Comprovacions acreditades i límits
La inspecció del commit de #337 contra la base de #224 ha donat **20/20 assertions estàtiques** sobre presència de comparacions d'identitat, hash, tests i runner; el diff afegeix 5 fitxers modificats/creats, sense SQL ni `original/`. **Són comprovacions del text de codi, NO execució dels tests PHP.**

Contenidor de l'auditoria: PHP CLI 8.4.24 i PDO base disponibles, però `pdo_mysql` i `mbstring` **no instal·lats**, i cap accés DNS a `github.com` per obtenir el repositori privat. L'ús de `php sif/tests/run-tests.php` en un host extern requereix una base `sif_test*` localhost, aïllada i descartable: `TestDatabase::fresh()` aplica migracions i fa `TRUNCATE` de les taules de prova. No executar en cap BD de dades valuoses.

**Estat de la correcció:** IMPLEMENTAT a branca, DOCUMENTAT a main, COMPROVAT ESTÀTICAMENT; **PROVES PHP 10/10 NO EXECUTADES, MySQL/SMTP/E2E NO VERIFICATS**. No promoure a #224 ni a main fins a prova reproduïble. Continua el gate funcional de factures compartides i la decisió sobre reintents d'un cobrament antic amb saldo posterior canviat.

## Lot provat i fusionat — PR #372 (09/10/2026)

**Fet i verificat**: [PR #372](https://github.com/orgmeriemprismacat-del/verifactu/pull/372), merge `main@18b089b6984f4f8e2b12b0d0568117aab716613d`. Aquesta PR **no és** la #337: extreu a `main` només el component pur de comprovació d'identitat, sense connectar-lo als serveis ni endpoints que encara són a la candidata.

| Fitxer integrat a `main` | Blob SHA verificat |
| --- | --- |
| `sif/src/Domain/DebtClaimPaymentReplayInvariant.php` | `26bf32ff0bf24ee8ee2d21100c91003002260ad7` |
| `sif/tests/Contract/uc012-payment-replay-invariant-no-db.php` | `b227f2effce77542cf8c7eced40ca07c4d446e08` |
| `sif/tests/run-uc012-replay-invariant-no-db.sh` | `ab617e3b76a65b32dd45bf553ac5522606c23f22` |

**Execució real en CLI PHP 8.4.24** del runner anterior, amb comprovació de SHA dels tres fitxers locals comparats amb els blobs GitHub: `php -l` sense errors (helper + test), `UC-012 pure replay invariants: 15 passed, 0 failed`. Cobertura: inscripció/origen, expedient `UUID_CASE`, tipus d'esdeveniment i igualtat del hash del payload; casos invàlids rebutjats com a 409. Aquest **PASS de 15** no substitueix els **10 escenaris del servei+repo** afegits a la candidata #337, que encara **NO s'han pogut executar**, ni els tests MySQL.

**Consumidors de la candidata #337:** `DebtClaimLifecycleService::resolveAfterPayment()` i `DebtClaimCaseRepository::recordPaymentLink()` importen `DebtClaimPaymentReplayInvariant` a la branca `fix/uc-012-payment-replay-invariants-2026-10-09`. No atribuir aquests consumidors a `main`: només la classe pura és allà. La PR #337 és draft i apunta a la branca de #224, encara no a main.

**Gate d'acceptació restant:** executar `bash sif/tests/run-uc012-replay-no-db.sh` sobre el checkout **complet de #337**; executar suite en MySQL 8 `sif_test*` descartable (fa TRUNCATE) i verificar col·lisions/transaccions i reintent històric després de nous cobraments. Resoldre model factura/pagador compartit, integració pròrrogues i migracions incompatibles #140/#224 abans de desplegar. **UC-012 GLOBAL: NO-GO**.

## Dependències i criteri de decisió

- UC-016, UC-118 (grups); UC-024 (cobrament de reclamació); UC-082 (relació factura/inscripcions i projecció legacy); UC-058 (outbox), UC-096 (pròrrogues).
- Cap prova local del guard UC-012 (`PR #322`, 40/40) cobreix aquests casos: aquell helper només valida frontera HTTP/permisos. No extrapolar.
- **NO-GO del model de claims:** no integrar #140/#224 ni migracions claim, ni habilitar `SIF_DEBT_CLAIM_LIFECYCLE_ENABLED=1` fins que s'acordi la clau de deute canònica, es resolgui el replay i es passin aquestes proves i les MR-12 del paquet d'acceptació.

**Font addicional UC-024 contrastada a `main`:** `sif/src/Repository/ClaimPaymentInvoiceLinkRepository.php` blob `d9f8d50a307c799fb3fdf43cdf248ce1d29bb1ec`; test d'integració amb multi-origen `sif/tests/Integration/ClaimPaymentInvoiceLinkRepositoryTest.php` blob `86218dc9034890009d083ee0aec61e250648d654`. Els blobs acrediten el codi, **no** l'execució del test.

**Fonts de codi i SHA Git:** `DebtClaimLifecycleService.php` blob `4e7f36f36e9f08f07a966712f49c09f685da42f4`; `DebtClaimCaseRepository.php` blob `d8db7bba70b3b68072c80465b11bea953c15fd3e`; `SifInternalDebtClaimClient.php` blob `cd192a0f7ca52500e7f69ca6b5b2ce5f098ff19a`; `sif/tests/Integration/DebtClaimLifecycleServiceTest.php` blob `8147efb8a2bc2254691cf9bff2e7b48e19ed8e83`; API de cobrament blob `7f9d6247e6e2e8f2c50da58b84cf57a75dbce09e`.
