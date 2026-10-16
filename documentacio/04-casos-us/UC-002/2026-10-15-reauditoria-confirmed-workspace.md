# UC-002 · Reauditoria del saldo del workspace (15/10/2026)

**Tall de `main` previ al canvi:** `d2ce24affc851bea13b449323e6aaa77aab842ba`.
**Estat:** correcció focalitzada en branca, sense cutover i sense GO funcional/entorn. **No s'ha fusionat ni desplegat aquesta PR.**

## Procedència i regla vigent

Consultats `AGENTS.md`, protocol `DEC-GOV-2026-10-11-01`, registre de decisions i `DEC-FRAC-2026-10-11-01..06`. Aquest canvi no crea cap regla fiscal ni decisió comercial: la projecció només pot considerar cobraments/devolucions **CONFIRMED** en el saldo efectiu, però conserva els altres moviments a la cronologia per a conciliació. La consulta `InvoiceReadRepository::findPayments` ja retorna `ESTAT` i inclou moviments no confirmats. No s'ha de filtrar la cronologia al repositori de lectura.

`intranet/SifPaymentWorkspace.php`: blob inicial `06d007416e9bbb8e924ebd4006e7bc3d97d63867`, idèntic a `codi-drive/intranet-actual/SifPaymentWorkspace.php` al tall anterior. El fitxer `original/intranet/ajax/alumnes/efectuarPagament.php` és un mutador GET obsolet i **no es recupera**. `original/` i `codi-drive/` no s'han modificat.

**SUPERADA PER aquest contrast, només respecte a l'estat de les branques:** la descripció del 13/10 que qualifica #821 com a DRAFT no fusionada. GitHub acredita #821 fusionada a `6a68f4aff499b8352dae782f6a2df4bc95f72369`; conserva les fonts i els deltes pendents #738/#751, sense afirmar-ne cobertura íntegra.

## Recorregut comprovat

- `intranet/alumnes-pagaments.php` i `intranet/ajax/alumnes/efectuarPagament.php` retornen **503 incondicional abans de dependències/sessió/config** a aquest tall. Lògica posterior de CSRF, rols, HMAC, lectura i cobrament **no executable per aquesta via**. Cap modificació del 503.
- `SifInternalApiClient::viewInvoice` → `/api/factures/query.php` → `InvoiceQueryService`/`InvoiceReadRepository::findPayments` (inclou `ESTAT`) → `SifPaymentWorkspace::projectInvoiceView`/decisió → handler. Proves HTTP/sessió/permís/CSRF no fetes.
- La frontera SIF `/api/payments/register.php` continua diferenciada i present: POST HMAC/rol, validació, `PaymentActionGateway` i `PaymentService`, `payment_transaction`, `payment_allocation` i, si el payload aporta atribució, `enrollment_fund_movement`. Rebut/alias/idempotència reusats sense crear una altra F1 per cobrar factura preexistent; no s'ha executat el recorregut MySQL.
- Es conserven `410` dels dos mutadors antics del modal. Els consumidors del modal i notificació «desar/enviar» continuen pendents de substitució funcional: un tombstone no equival a un flux acabat.
- No es toquen outbox, transport ni PDF/QR. #841 és una font tancada sense merge, ara amb candidata #902 (DRAFT); main ja té el consumer de CURS. **No atribuïm aquests productors de correus a UC-002 manual sense traçar-los**. #838 writer de `web.fact_rels` continua DRAFT; no implica que el dump històric del 13/10 sigui buit o pendent.

## Defecte i correcció aplicada

La projecció anterior comptava `CHARGE` o `COMPENSATION` amb `ESTAT=PENDING/FAILED` i `REFUND=PENDING`, canviant indegudament el pendent i el routing d'excés a UC-104. Exemples: factura 100 €, `CHARGE PENDING=100` → pendent 0 erroni; factura 100 € cobrada i `REFUND PENDING=60` → pendent 60 erroni. La correcció afegeix una condició fail-closed `ESTAT=CONFIRMED` abans de sumar/restar i preserva **totes** les files `payments`, documents i relacions.

No s'ha eliminat cap 503, 410 ni guard d'atribució. No hi ha escriptura fiscal, migració ni activació.

## Proves reproduïdes localment

PHP CLI 8.4.24:
- Blob canònic abans: `php intranet/tests/uc002-confirmed-projection-test.php --source-root <baseline>` → **12 PASS, 14 FAIL** (contraprova esperada).
- Helper corregit (regressió de 26 casos directament a la classe real) → **26 PASS, 0 FAIL** amb els bytes de la correcció. Comprèn pendents, fallits, refunds, compensacions, cronologia, documents, `UC-104`, reinvocació pura i línies amb diverses assignacions.
- Harness complementari de gateway i `TransactionRunner` amb PDO simulat: **14 PASS, 0 FAIL** al paquet local del 14/10; **no es publica en aquesta PR** ni acredita MySQL.
- `php -l` del helper i test: PASS. Comparació de blob original amb `main`: idèntic al punt de tall.

**NO EXECUTAT:** suite SIF global, MySQL, dues connexions, HMAC/HTTP, navegador, SMTP, PDF/AEAT, PRE i hosting. La instal·lació CLI no inclou `pdo_mysql` ni `mbstring`.

## Bloquejos funcionals que no resol aquest increment

1. **F-123 workspace:** dependències de sessió i assets; mapa de consumidors; permisos i CSRF amb HTTP; eliminació autoritzada del 503 només quan tot el circuit sigui executable.
2. **Ledger ordinari per inscripció:** el builder del workspace no proporciona sempre `enrollment_allocations` mentre `PaymentEnrollmentFundAllocationService::assertAttributionContract` el requereix per a factura amb cobertura INSCRIPCIO. No retirar guard; construir pla autoritatiu i provar fracccions/replay/concurrència.
3. **UC-024:** `CLAIM_PAYMENT` de workspace pot arribar al registre genèric i és rebutjat; exigeix endpoint i mapping dedicats, sense duplicar UC-012.
4. **Precisió monetària de l'adaptador:** `SifPaymentWorkspace::cents` encara usa `round((float)*100)`. Pendència separada de la correcció del filtre `ESTAT`; revisar amb els propietaris de precisió i la decisió `DEC-SIF-2026-10-12` abans de modificar.
5. **Documents/notificacions:** productors de cobrament manual i substitució del modal «desar i enviar» no acreditats; #902/UC-019 separat. Un error SMTP mai pot repetir `registerPayment`.
6. **Dades i entorns:** valors secrets per BD independents, versions d'esquema, saldo real, doble cobrament, rollback i recuperació post-commit; requeriments de `sif_test` i E2E PRE, sense executar-los. GitHub Actions sense passos útils: **NO EXECUTAT**, no s'ha atribuït FAIL a la lògica PHP.

## Estat de lliurament

**DOCUMENTAT:** aquest dossier amb antecedents conservats.
**IMPLEMENTAT:** helper i prova focalitzats a la branca.
**PROVAT:** només la regressió local de 26 escenaris i els controls descrits.
**VERIFICAT:** hashes dels blobs i revisió estàtica; cap validació d'entorn.
**DESPLEGAT:** NO. **UC-002 continua PARCIAL / NO-GO.**

No se solapa la correcció de saldo amb #898/#901 (Redsys), #838 (writer WEB), #902 (correus) ni #899 (pagador PACK/GRUP). No fer merge, FTP, BD o flags sense autorització expressa.

## Addenda 16/10/2026 — precisió i execució sobre blobs publicats

**Nou tall de main revisat:** ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1. La versió de main del helper continua sent 06d007416e9bbb8e924ebd4006e7bc3d97d63867; la pàgina i l'AJAX del workspace continuen amb 503 incondicional. Aquesta PR no n'elimina el bloqueig.

### Segona correcció, acotada al helper de saldo

El mètode SifPaymentWorkspace::cents feia round(float*100), amount() dividia cèntims per 100 amb float, i money() convertia imports SQL malformats silenciosament a 0.00. S'ha substituït aquest camí per un parser decimal exacte i format amb intdiv/residu, sense round ni number_format amb float. Es valida un màxim de deu dígits sencers i dues decimals. Es rebutgen floats, subcèntims, exponent, totals malformats i imports fora de rang; es manté compatibilitat de coma a l'entrada manual. Els moviments no CONFIRMED continuen a la cronologia, però no canvien els diners efectius. Un CHARGE CONFIRMED de valor invàlid provoca error, no zero.

L'adaptador JS actual envia l'import manual amb el valor string de .val(). Aquest increment no modifica el validador econòmic compartit, l'API de registre ni el tractament fiscal dels altres canals. És una aplicació tècnica de la traçabilitat i precisió de DEC-FRAC-2026-10-11-01..06, coherent amb la regla de no arrodonir de DEC-SIF-2026-10-12; no implica nova aprovació fiscal.

### Evidència nova executada en PHP 8.4.24

- Helper publicat, Git blob e2acb78fbe55c5d7aa2f3992fb8ad92ac4d02b74: php -l PASS.
- Test publicat, Git blob 1689bf6fa47ea4dabf8c09cfd61fb2253a09e562: php -l PASS; runner aïllat **57 PASS / 0 FAIL**. Els 26 casos de saldo anteriors hi estan inclosos.
- Runner canònic de tombstones, Git blob 1ba0b286bf18a1c976b96c642ab621d99f356600: bash -n PASS i nova invocació del test focalitzat; **runner complet NO EXECUTAT**.
- Casos afegits: 0,29 / 0,58 / 1,13 EUR, límit 9999999999,99, saldo residual de cèntim, devolució negativa, import en coma, floats, subcèntims, notació científica i registres corruptes.

**Dependències separades i sense implementació competidora:** #911 UC-024 corregeix imports de reclamacions; #927 UC-086 revisa auditoria; #838 writer WEB i #902 SMTP són fronts independents. No s'han editat llurs fitxers. #738 i #751 preserven pendents d'atribució per inscripció, consumidor intranet i modal de notificació.

**NO EXECUTAT:** checkout complet/suite global, MySQL multi-connexió, HTTP HMAC/CSRF/sessió, navegador, Redsys, SMTP, AEAT o PRE/PROD. Cap merge, desplegament, migració, secret o flag. UC-002 continua parcial i NO-GO.

### Addenda de frontera UC-024 (16/10/2026)

A l'antic builder SifPaymentWorkspace::decide, marcar is_claim=true o derivar una factura amb variant RECLAMACIO permetia mutation_allowed=true, tot i que el handler acabava enviant CLAIM_PAYMENT al registre genèric UC-002, que ho rebutja. Això no habilitava un cobrament de reclamació, però presentava erròniament una mutació com autoritzada. Ara decide retorna ROUTE_CLAIM_PAYMENT / UC-24 / mutation_allowed=false, i buildPaymentPayload no pot construir un payload de reclamació per a registerPayment. És una protecció local de frontera, sense crear endpoint ni duplicar l'executor UC-024 de #911. Quan UC-024 disposi d'adaptador autenticat, caldrà provar-lo i connectar-lo explícitament; aquesta derivació és deliberadament NO-GO.

Evidència addicional executada sobre els blobs publicats: **60 PASS / 0 FAIL** en el runner offline, incloent reclamació explícita, inferida de les relacions de factura i rebuig de construcció de payload genèric. Helper blob 58e698c0294b63de8d276f9607b9bd664d6c8d35; test blob 3e86d6902305682c7120c21b891573a75e343a05. Lint PHP PASS per a tots dos. El recompte anterior de 57 continua com a fotografia històrica del commit previ; no és el recompte final.

L'execució real de reclamar, fer pagaments, enviar correus o fer el cutover continua bloquejada, i les suites d'entorn no s'han executat. No s'ha retirat 503/410, ni s'han modificat secrets, BD, flags, codi-drive o original.
