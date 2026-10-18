# UC-023 — Gate de família fiscal activa per a fraccions noves (17/10/2026)

**Estat:** IMPLEMENTAT en #929 (sense merge a `main`), PROVAT LOCALMENT només en política pura, NO-GO operatiu. No s'ha modificat `codi-drive/`, `original/`, UI #903, secrets, DDL, flags, ni entorns.

## SHA, propietat i regles

- Main revisat en aquesta continuació: `89859625f94629c56d83649cf7c62358a962f22d` (16/10 22:16Z). PR #929 era `28289e9004adef212c078ba75b03e0a1150735fb` abans del lot; es preserva la procedència dels 22 fitxers anteriors.
- PR #903, consumidor d'UC-002/023: `fbb3e7977703031fc719317368dfbe58dc37216d`, OPEN/DRAFT. Els 503 de la pantalla i l'AJAX es mantenen; aquest canvi només és SIF.
- DEC-GOV-2026-10-11-01 i DEC-FRAC-2026-10-11-01/05: nova fracció sobre factura vàlidament emesa, sense F1 duplicada; rectificació, baixa i devolució no equivalen a un nou saldo disponible. El pagament confirmat històric conserva la seva identitat.

## Defecte i reparació executiva

`PaymentRepository::assertAllocationsWithinOutstanding` ja bloquejava `ESTAT_FACTURA=RECTIFIED`, sèrie R i tipus R, però podia acceptar un nou `INSTALLMENT_PAYMENT` sobre una factura original que seguia etiquetada `ISSUED` malgrat tenir fila a `factura_rectificacio`. També acceptava estats no emesos desconeguts si no eren literalment `RECTIFIED`. Aquests estats no constitueixen cobertura activa acreditada. No s'eliminen guards existents ni s'autoritza el càlcul de nova obligació després del lifecycle.

Ara, només per a **fraccions noves** etiquetades `INSTALLMENT_PAYMENT`:

1. `PaymentRepository` obté la factura amb `FOR UPDATE` dins la transacció de `PaymentService`. Consulta el vincle `factura_rectificacio.UUID_FACTURA_RECTIFICADA` amb lectura bloquejant `FOR UPDATE`. `InstallmentInvoiceEligibilityPolicy` exigeix `ESTAT_FACTURA=ISSUED`, tipus/sèrie fiscal no rectificatius i **cap rectificació vinculada**.
2. Una família inactive/rectificada retorna **409** abans d'INSERT de `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`, auditoria positiva o projecció. Cap redirecció automàtica cap a l'antiga F1.
3. `PaymentRepository::assertInstallmentAllocationsAllowed` exigeix `movement_type=CHARGE` per un `INSTALLMENT_PAYMENT` nou; REFUND i COMPENSATION tenen vies autoritzades separades. Validesa de tipus, import, matrícula i saldo existent continua.
4. El **replay** de la mateixa clau/payload sobre un pagament `CONFIRMED` ja creat passa per `PaymentService::reuseSameIdempotencyPayment` abans de la comprovació de fracció nova. No es reassigna un rebut antic per l'estat actual, ni s'emet una factura nova; el terminal REUSED pot registrar auditoria de consulta/reintent segons la ruta.
5. La lectura de vinculació és `SELECT ... FOR UPDATE` sobre una transacció de pagament existent, no una prova substitutiva de coherència de locks de tots els writers de rectificació; encara cal provar dos processos MySQL 8 i l'ordre de bloquejos a UC-021.

**SUPERADA PER aquest increment en branca** la conclusió del dossier 16/10 que la ruta nova només distingia `RECTIFIED` per text/serie. Continua vigent la prohibició de reactivar cobrament sobre famílies transformades fins que el flux econòmic #702 demostri cobertura i autorització reals. Això no reclassifica l'històric ni converteix aquesta PR en merged.

## Fitxers i proves

- `sif/src/Service/InstallmentInvoiceEligibilityPolicy.php`: política nova pura, blob `ede9b6a4543d7233eb656b4bc6510f2ac6c1bb26`.
- `sif/src/Repository/PaymentRepository.php`: política connectada sota locks; no escriu nous camps, no altera identitat/hash/replay.
- `sif/tests/Unit/InstallmentInvoiceEligibilityPolicyTest.php`: tres mètodes, blob `59f6518048eee34018dbf6b8955af15aceb126c2`.
- `sif/tests/Unit/InstallmentAllocationOwnershipCaseTest.php`: cobreix denegació REFUND/COMPENSATION abans de consultes o writes.
- `sif/tests/run-uc023-unit-no-db.php`: incorpora la nova classe a la suite.
- `sif/tests/Integration/ManualInstallmentPaymentServiceTest.php`: 3 casos afegits (cancel·lat, vincle rectificatiu, replay antic després de canvi d'estat).
- `sif/tests/Integration/InternalInstallmentPaymentGatewayTest.php`: 2 casos afegits (denegació/traça de workspace i replay immutable/lot únic).

**PASS executat en PHP CLI 8.4.24, en còpia local de quatre fitxers amb Git blob SHA idèntics a GitHub:** policy `ede9b6a4`, test `59f65180`, `Assert.php@d0d2e652`, `SifException.php@666b776e`; `php -l` de policy/test/Assert/excepció, 9 asserts funcionals de política i 3 mètodes unit executats, 0 falles. No s'ha reproduït PHP complet de `PaymentRepository` en local; per tant no es declara un PASS transaccional.

**NO EXECUTAT / no acreditat:** runner complet UC-023 (requereix `mbstring` nativa, absent localment), suites MySQL 8, canvi de factura concurrent, reintents/rollback amb BD, HMAC/nonce HTTP real, navegador, SMTP, PDF/QR/AEAT, PRE/PROD i deploy. GitHub Actions històricament mostra jobs sense passos executats; el resultat CI no prova els casos afegits.

## Criteris posteriors per activar

- Confirmar que l'usuari del SIF veu `factura_rectificacio` i `factura.ESTAT_FACTURA` al seu esquema aïllat i que l'índex de relació suporta el `FOR UPDATE`.
- Provar nova fracció sobre A/F1 ISSUED + fact_rels INSCRIPCIO, baixa/cancel·lació, rectificació en dues sessions, import sobrant, idempotència i lot immutable. Un error 409 no ha de crear CHARGE/assignació/lot; un replay antic confirmat ha de mantenir UUID.
- Executar `php sif/tests/run-uc023-unit-no-db.php` i les dues classes d'integració a MySQL 8, preservant l'E2E ajornat del hosting.
- Coordinació amb #903 per disponibilitat, notificació, projecció WEB i actor. No llevar 503/410, fer merge, migració o activar flags sense aprovació separada.

**Límit:** ni el preflight ni una prova unitaria decideixen cobertura d'un nou cobrament posterior a canvi/baixa/devolució; aquest subcas continua explícitament en #702.

## Continuació: mateix writer per a altes manuals i replay sense backfill

A la ruta directa existent `/api/payments/installment.php`, `registerByUuid/registerByNumVisible` podia confirmar una nova fracció sense crear-ne el lot de `enrollment_fund_movement`; només el workspace dedicat invocava el servei de fons. La correcció es fa **en la mateixa PR #929**, sense endpoint nou, ni tornar a utilitzar mutadors legacy.

- `ManualInstallmentPaymentService::persistForInvoice` instal·la sempre el callback **dins de `PaymentService::registerPayment`**. Per una alta nova (`idempotency_reused=false`), el callback reutilitza exactament `InstallmentEnrollmentFundAllocationService` per escriure un lot `EXTERNAL_ALLOCATION` de la mateixa matrícula/factura/import, abans de l'auditoria positiva. Si falla la línia d'origen o el writer de fons, el CHARGE, les assignacions i l'auditoria positiva fan rollback en la transacció del cobrament.
- Per a un replay directe `MANUAL|FRACCIO` històric, **no es creen lots retrospectius**. Es rellegeixen sota lock els lots preexistents del mateix UUID_PAYMENT. Si no n'hi ha exactament un compatible amb factura, matrícula i import, la resposta immutable manté el UUID original amb `fund_attribution_status=REVIEW_REQUIRED`. L'auditoria conserva `fund_attribution_review_required=true` als seus changesets/snapshots. Això no dona una nova autorització econòmica ni dona l'atribució per verificada.
- Per al replay **dedicat del workspace**, si el pagament històric ja existia però no tenia cap lot, s'atura amb **409** abans d'una creació artificial. Amb lot preexistent, la comprovació completa d'identitat en el mateix servei de fons reconcilia sense crear-ne un segon. Aquesta diferència entre la via històrica i la dedicada preserva el contracte de replay sense reparar dades d'amagat.
- El mateix contracte continua impedint un nou CHARGE sobre factura rectificada/cancel·lada o sense cobertura fiscal activa; el resultat d'un rebut antic no canvia retrospectivament perquè la factura es rectifiqui posteriorment.

**Tests afegits, encara NO EXECUTATS en MySQL:** els tests d'integració manuals ara exigeixen lots per cada fracció nova, absència de backfill al replay històric, `REVIEW_REQUIRED` quan manca procedència i rollback davant línia fiscal no atribuïble; el gateway incorpora el 409 de replay dedicat sense lot, amb el CHARGE antic intacte. El test unitari d'auditoria controla l'indicador `fund_attribution_review_required` sense alterar la identitat monetària. Aquesta continuació no ha pogut executar cap prova real de BD: els **PASS 9 escenaris / 3 mètodes** descrits a dalt són exclusivament de la política fiscal pura.

**SUPERADA PER aquest increment de #929** la nota anterior que la ruta MANUAL|FRACCIO nova conservava l'absència de writer de fons. El comportament antic de replays continua preservat (cap backfill). Falta E2E sota MySQL 8 i revisió de les dades històriques reals; no activar #903 ni eliminar 503 sense aquests gates.

## Continuació: identitat de rebuts directes i compatibilitat històrica

La clau antiga `MANUAL|FRACCIO|ID_INSC:...|DATA:...|IMPORT:...|USUARI:...` és determinista sense un identificador immutable de l'esdeveniment. Dues fraccions reals de 40 € el mateix dia, registrades pel mateix operador a la mateixa matrícula, no es poden distingir d'un reintent només amb aquestes dades. Una referència bancària diferent tampoc no converteix automàticament la clau de comanda en única.

**Correcció a `ManualInstallmentPaymentService::registerForInvoice`, sense renumerar registres previs:** si la clau és del format històric sense `operation_id` i **no existeix** una transacció amb aquella clau, la nova alta falla amb 422 i zero CHARGE/assignacions/lots. Si ja existeix, es conserva la ruta d'idempotència i la reconstrucció compatible de `provider_ref`; l'antic pagament es retorna amb el mateix UUID sense crear lots retrospectius, i `REVIEW_REQUIRED` quan la propietat no es pot acreditar. Per a una alta nova, el caller intern ha d'aportar `operation_id` immutable per rebut: `MANUAL|FRACCIO|EVENT:<id>`. No es creen ordre Redsys, DS_ORDER ni identitat sintètica per substituir l'evidència de pagament.

La ruta del workspace `UC023-WORKSPACE-V1` manté `INTRANET|PAGAMENT|COMMAND:<UUIDv4>` i no queda afectada per aquesta restricció de compatibilitat directa; la UI i l'AJAX #903 són propietat d'aquell front i romanen 503 fins a validació.

**Regressions preparades a la mateixa #929, NO EXECUTADES en MySQL:** nova alta directa sense `operation_id` retorna 422; dues fraccions amb esdeveniments diferents no col·lideixen; replay del rebut sense event ID ja existent conserva UUID, no afegeix fons i comunica REVIEW quan falten; les noves altes amb `operation_id` produeixen lots econòmics atòmics. Les proves unitàries pures de la política fiscal, executades abans d'aquest últim canvi, no validen per si soles aquest nou contracte.

**SUPERADA PER aquest canvi:** l'acceptació històrica de noves altes MANUAL|FRACCIO sense esdeveniment immutable. La compatibilitat de relectura de rebuts existents es conserva. Cal validar amb secretaria els orígens de dades i capacitat de proporcionar `operation_id` abans d'activar el canal directament.

## Verificació estàtica de la parella de locks de rectificació

He contrastat la ruta de cobrament proposada amb els writers de rectificació del `main` revisat: `ManualRectificationService` consulta `InvoiceRepository::findByUuid(..., true)` per bloquejar la factura original en la transacció d'emissió i, abans del commit, registra `factura_rectificacio` mitjançant `RectificationRepository::linkRectification` i marca l'original amb `markOriginalRectified`. El nou guard de `PaymentRepository` també bloqueja aquella fila original abans de comprovar la relació. Això **coordina l'accés a la mateixa factura** en el camí canònic inspeccionat, però no demostra per si sol la inexistència de writers alternatius ni evita la necessitat de prova real de concurrència i deadlocks.

Els fitxers de rectificació, `InvoiceRepository` i `PaymentService` **no s'han modificat**. No es crea un índex ni una migració nova sense gate d'esquema. Consultar EXPLAIN i les dues sessions MySQL 8 sobre dades sintètiques abans de donar GO a l'ús real.

## Increment de seguretat del 18/10 — referència real del cobrament directe

**SUPERADA PARCIALMENT PER aquest increment en #929:** l'acceptació de noves altes directes `MANUAL|FRACCIO|EVENT:` amb només el `provider_ref=FRACCIO|...` generat. Aquest `provider_ref` es manté per a la compatibilitat històrica i la idempotència, però no equival a una transferència o rebut extern acreditat.

A `ManualInstallmentPaymentService`, després de determinar `idempotency_reused`, **únicament per a CHARGE nous del canal directe** s'exigeix `reference` externa independent i `operation_id` immutable vàlid. El guard corre dins del callback de persistència **abans** del servei de lots; una referència absent, generada com a `FRACCIO|...`, amb controls, o un `DS_ORDER` de nova creació provoca excepció i rollback de la creació. Per al mateix `UUID_PAYMENT` ja confirmat o la conciliació d'un altre canal, no s'aplica una reconstrucció ni una referència nova: la validació d'import/assignacions idempotents preexistent continua decidint.

**PASS real de política (PHP 8.4.24, 18/10):** 5 mètodes unitaris, 0 FAIL, fitxers `ManualInstallmentReceiptIdentityPolicy.php@552a6f69` i `ManualInstallmentReceiptIdentityPolicyTest.php@e950ebdb`, juntament amb `Assert` i `SifException` de main, byte-idèntics als blobs GitHub. Regressions MySQL noves preparades en `ManualInstallmentPaymentServiceTest.php@01cb8650`, **NO EXECUTADES**. Evidència: [referència externa del rebut directe](../../05-proves-i-evidencies/UC-023/2026-10-18-referencia-externa-directe-php84.md).

**Límit explícit:** la referència declarada per un operador no és una font de prova bancària certificada. La primera fracció sense factura continua requerint un atestador comptable/provider verificat i un emissor fiscal MANUAL atòmic; no reutilitzar cap `DS_ORDER` simulat ni suprimir els 503.
