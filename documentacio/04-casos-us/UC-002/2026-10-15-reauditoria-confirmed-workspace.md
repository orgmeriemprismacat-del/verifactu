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
