# UC-091 / UC-016 — quota acceptada WEB i saldo fiscal SIF bloquejat (27/10/2026)

**Estat:** CODI EN BRANCA DRAFT, **NO-GO** d'integració funcional/desplegament.
**Base propietària UC-016:** PR #1099 @ `701d17a22eb9cf5f3315e412dcbe052151b95132`.
**Origen selectiu del contracte UC-091:** PR #1291 @ `ed5072f746a34da114eddc54e16125c86159deb3` (12 blobs code/tests); WEB consumer a #1328; sincronització SIF/WEB a #1364.
**Decisions vigents:** DEC-FRAC-2026-10-11-01..06, DEC-INT-PACK-GRUP-2026-10-12-01, receptor fiscal únic per pagament UC-088; no s'inventa prioritat de trams `CURS/MES` ni una qualificació fiscal nova.

## Codi efectivament implementat

`RedsysGroupPaymentIntentService::create()` conserva el camí antic quan el nou flag és OFF. Quan `SIF_UC091_GROUP_LOCKED_PREFLIGHT_ENABLED=1`, **només DEV/TEST i amb `SIF_SHARED_RECEIPT_ATOMIC_ENABLED=1`**, exigeix:

1. Conexions PDO **diferents** de WEB i SIF, amb origen PAY intern; WEB inicia `SET TRANSACTION ISOLATION LEVEL REPEATABLE READ` i `beginTransaction()` abans de carregar les matrícules si no té transacció pròpia. La verificació posterior exigeix transacció activa i instrumentada, esquema `web_dev` o `web_test`. Les transaccions externes es respecten, sense `COMMIT` implícit.
2. `Uc091GroupCommercialPreflight::previewAndBuild()`: lectura WEB amb `FOR SHARE` del journal immutable `uc091_group_quote_snapshot`, hash acceptat GET→POST, empremta final de matrícula, membres físics, edició i imports; reconstrueix `IMPORT_BASE`, `DESC_IMPORT`, `TOTAL` i `pricing.rule_hash` amb la tarifa real acceptada, abans d'`GroupInvoiceCommercialStager`. **No introdueix cap saldo «0.00» fictici ni `uc091_payment_source_id`**; aquesta proposta només és comercial i no autoritza cap ordre bancària.
3. El stager UC-016 crea/recupera els seus registres comercials dins la **mateixa transacció SIF encara no confirmada**; no altera l'emissor fiscal ni `DS_ORDER`. S'aplica tota la política existent de receptor, idempotència, factura prèvia i PAY confirmat.
4. La ruta compartida obté `SharedInstallmentCommercialCoverageRepository::lockForNewInvoice()` amb `FOR UPDATE` sobre operació, línies, factures i assignacions. El **`fiscal.paid_before` bloquejat** i `fiscal.contract_total` han de coincidir amb la projecció anterior, independentment de l'oferta comercial.
5. `Uc091GroupLockedPreIntentBoundary::verify()` rep aquest SIF bloquejat, torna a llegir l'oferta WEB dins la transacció oberta i executa `prepareAndBuild()` amb el saldo SIF **real**. Comprova l'actual `invoicePayload` ja staged: imports base/descompte/net, línies i relacions `GRUP + ID_INSC`, totals, receptor, `uuid_operation`, `idpag`, `paid_before`, fingerprints de tarifa/resum/alta. Només llavors trasllada les empremtes a l'snapshot bancari.
6. `RedsysGroupPaymentIntentService` continua el mateix guard bancari i només després pot generar `DS_ORDER`. Una discrepància provoca excepció abans del generador i rollback de les escriptures SIF **si el servei és propietari de la transacció**; si l'obre un caller superior, aquest ha d'executar el rollback. La transacció WEB pròpia és només de lectura i es tanca amb rollback, també en fallada. **No es promet atomicitat distribuïda WEB/SIF.**

## Contractes nous/fitxers

- `sif/src/Service/Uc091FrozenGroupQuoteContract.php`: separa `verifyCommercial` sense diners bancaris de `verify` específic de fracció i saldo real.
- `sif/src/Repository/Uc091FrozenGroupQuoteReader.php`: `readCommercial` retorna material comercial i membres autenticats, `read` afegeix verificació de cobrament sota cobertura SIF.
- `sif/src/Service/Uc091FrozenGroupSnapshotEnricher.php`: `enrichCommercial` reconstrueix línies reals; `enrich` comprova després l'esdeveniment fiscal.
- `sif/src/Service/Uc091GroupCommercialPreflight.php`: `previewAndBuild` sense saldo fals i `prepareAndBuild` final amb saldo bloquejat.
- `sif/src/Service/Uc091GroupLockedPreIntentBoundary.php`: barrera d'integritat i opt-in restrictiu.
- `sif/src/Service/RedsysGroupPaymentIntentService.php`: cablejat transaccional al productor **real** de GRUP de #1099.
- Regressions PHP del contracte, lector i preflight, nou test pur de barrera i contracte estàtic Node de l'ordre abans de `DS_ORDER`. Manifest SIF additiu amb 6 classes, flag en plantilla OFF i `scripts/uc091-uc016-locked-native-gate.cjs`.

## Proves i estat real

**Publicat/comprovat:** hashes Git dels fitxers; 27/27 comprovacions estructurals del recorregut i 11/11 escanejos lèxics de delimitadors PHP sobre els blobs de la branca, sense errors. **AQUESTS NO SÓN `php -l`, tests PHP CLI, MySQL8 ni navegador.**

**Preparat, però pendent d'execució sobre el checkout complet:**

```bash
node scripts/uc091-uc016-locked-native-gate.cjs --self-test
node scripts/uc091-uc016-locked-native-gate.cjs
```

El segon executor comprova el manifest PAY, 7 sintaxis PHP, 8 runners PHP i el contracte Node (**16 jobs**). Exigeix Node 22/PHP 8 i el codi complet; no infereix cap GO E2E de la suite offline.

## Bloquejos per a DEV/GO

1. Reconciliar les dependències no fusionades #1291/#1328/#1364 (WEB writer, GET→POST HMAC, SQL `uc091_group_quote_snapshot`, permisos, índex de `descomptes_grup`, lector d'edició `CURS/MES`). No copiar-les de `codi-drive`, ni aplicar DDL sense l'auditoria WEB.
2. Fer `php -l` natiu de tot el HEAD i executar els 16 jobs, incloses primeres/segones fraccions amb descompte i canvi de matrícules (cap prova nativa acreditada aquest tall).
3. Provar a MySQL8 real **dues connexions concurrents**: reserva IDPAG, phantom de nous membres, edició de tram durant el checkout, read committed rebutjat, pagament existent, feblesa d'índex, error SQL tardà, rollback SIF i resposta HTTP perduda. Validar que el propietari del writer transaccional controla rollback quan no és propi.
4. Validar `SIF_ENV`, `sif_dev` i `web_dev`, grants de lectura `performance_schema`, secret HMAC d'entorn WEB, el flag doble de desenvolupament i el cutover independent. Per defecte **OFF**, també en PRE/PROD.
5. E2E WEB-DEV → PAY-DEV → SIF: curs/edició/membres, consentiment, PAY receptor fiscal, primera/segona fracció, `DS_ORDER` únic, replay idempotent, callback signat, worker, factura i document amb descompte. **PENDENT VALIDACIÓ FISCAL** de variants de receptor/rectificativa.
6. Reconciliar la branca de #1099 amb `main` avançat i el manifest de #1328. Aquest canvi no és per si mateix un desplegament ni promoció d'una release.

**PROHIBIT interpretar el flag com a autorització:** cap merge a `main`, DDL, FTP, SMTP real, Redsys, AEAT, cobrament o activació s'ha realitzat en aquesta feina.
