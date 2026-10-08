# UC-014 — Pla de tall final Redsys cap al SIF

**Data inicial:** 30/09/2026 · **Revalidació:** 08/10/2026  
**Objectiu:** retirar l'autoritat fiscal dels callbacks llegats `doit.php` / `realitzaPagamentAutomatic.php` sense perdre sincronització econòmica ni efectes acadèmics.

## Estat actual acreditat

Ja està integrat a `main`:
- intenció Redsys autoritativa de curs;
- `DS_ORDER` generat al servidor;
- validació reforçada de signatura, ordre i import als callbacks candidats;
- callback SIF, cua i worker;
- emissió via `RedsysCourseInvoiceService` + `InvoiceService`;
- `CourseLegacyPaymentSyncService`;
- productor durable `CoursePaymentNotificationService` → `notification_outbox` per cobrament CURS, idempotent per `DS_ORDER`;
- wiring de `CourseLegacyPaymentSyncService` dins `RedsysLegacySyncingProcessor`;
- prova `RedsysLegacySyncingProcessorCourseTest`;
- prova `RedsysCourseEndToEndSimulatedTest`, que cobreix pagament complet + callback duplicat i parcial → complet;
- verificador `verify-redsys-course-preproduction.php` amb dry-run per defecte i execució explícita;
- prova `RedsysCoursePreproductionBoundaryTest`, que blinda fail-closed, `--execute`, sync llegada completa i sanitització d'evidències;
- cutover explícit amb `SIF_REDSYS_COURSE_CUTOVER_ENABLED` + `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED` i prova `RedsysCourseCutoverBoundaryTest`; `cutover=1/drain=0` bloqueja nous checkouts però manté callbacks llegats en vol, i només `cutover=1/drain=1` activa la MerchantURL SIF i fa que `doit.php` / `realitzaPagamentAutomatic.php` responguin 410 abans de qualsevol efecte;
- retorn navegador read-only via `RedsysCoursePaymentStatusService`, `course-status.php` i client HMAC del pont candidat;
- proves `RedsysCoursePaymentStatusServiceTest` i `RedsysCourseReturnBoundaryTest`, que impedeixen convertir URLOK/URLKO en autoritat de pagament;
- CI verd del wiring, E2E intern, fund allocation i boundaries de preproducció UC-014: PR #95 amb `SIF PHP MySQL tests` **841 passed / 0 failed**, `SIF checks`, `UC-111 integration verification` i `UC-004 SIF secure flow checks` verds.

Això acredita un **E2E intern simulat** amb MySQL SIF real de test, la projecció llegada controlada i el **tooling de preproducció fail-closed**. **No acredita encara** una transacció contra Redsys/preproducció real ni el tall productiu.

## Hardening de frontera revalidat 08/10/2026

Abans d'executar el tall, la frontera navegador → checkout exigeix també:

- links nous de pagament/confirmació emesos com `LegacyPaymentToken v2` AES-256-GCM amb `purpose` i `expires_at`; `UC014_COURSE_LINK_TTL_SECONDS` és obligatori i els links v1 només es mantenen com a compatibilitat transitòria explícita;
- `CourseCheckoutToken` HMAC de curta durada vinculat a `IDPAG + ID_INSC`, verificat abans de BD al checkout;
- intenció CURS amb `EXPIRES_AT` server-side (`SIF_REDSYS_COURSE_INTENT_TTL_SECONDS`): doble submit reutilitza només l'activa, l'expirada permet una nova ordre i un callback autoritzat tardà entra a revisió/incidència;
- `UC014_COURSE_CHECKOUT_URL` HTTPS amb host igual a `SIF_REDSYS_EXPECTED_PAY_HOST`;
- `UC014_COURSE_CHECKOUT_HMAC_SECRET` compartit només entre emissor/verificador de l'entorn;
- `UC014_LEGACY_LINK_V1_COMPAT_UNTIL` buit abans d'entrar a DRAIN/CUTOVER;
- `SIF_REDSYS_EXPECTED_GATEWAY_HOST` coincident amb el host real de `REDSYS_GATEWAY_URL`;
- `cutover=0/drain=1` tractat com a configuració **INVALID** i rebutjat en runtime.

Aquests canvis són a `fix/uc-014-p1-boundary-hardening-2026-10-08` / PR #227 i **no s'han de considerar verificats/fusionables fins que el gate UC-014 s'executi realment i quedi verd**. Abans de desplegar el codi al web emissor, cal preparar les variables compartides de link/checkout tant a `www.prisma.cat` com a `pay-pre/pay`; el codi nou falla tancat si no hi són. Els runs recents sense runner/steps no compten com una fallada funcional ni com una verificació.

## Pas 1 — preproducció

Configuració concreta de l'entorn: [UC-014 — Configuració segura de preproducció a pay-pre.prisma.cat](uc-014-config-preproduccio-pay-pre-2026-10-04.md).

1. **Abans de desplegar el codi**, configurar `www.prisma.cat` i `pay-pre.prisma.cat` amb `SIF_REDSYS_EXPECTED_PAY_HOST`, `UC014_COURSE_CHECKOUT_URL`, `UC014_COURSE_LINK_TTL_SECONDS`, `UC014_COURSE_CHECKOUT_HMAC_SECRET` i, només si cal migrar links ja enviats, `UC014_LEGACY_LINK_V1_COMPAT_UNTIL`. El secret de checkout ha de coincidir entre emissor i verificador. Després configurar `sif_test*` / preproducció amb BD SIF i legacy separades. Configurar també `UC014_COURSE_LINK_TTL_SECONDS` i `SIF_REDSYS_COURSE_INTENT_TTL_SECONDS` amb la política aprovada del link de curs i deixar `UC014_LEGACY_LINK_V1_COMPAT_UNTIL` buit abans de DRAIN/CUTOVER. Configurar `SIF_REDSYS_EXPECTED_PAY_HOST` amb el host canònic de pagament/SIF de l'entorn; `SIF_REDSYS_CALLBACK_URL` amb la URL HTTPS del callback SIF del mateix host, `SIF_INTERNAL_API_BASE_URL` amb la base HTTPS del mateix host, `SIF_REDSYS_LEGACY_CALLBACK_URL` amb el callback legacy del **mateix host** mentre `cutover=0`, `SIF_REDSYS_RETURN_BASE_URL` amb la base HTTPS dels retorns OK/KO del **mateix host** i `REDSYS_GATEWAY_URL` amb l'endpoint Redsys de l'entorn; mantenir `SIF_REDSYS_COURSE_CUTOVER_ENABLED=0` i `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0` fins que els preflights siguin verds.
2. Rotar qualsevol credencial Redsys històrica potencialment exposada i configurar credencials exclusivament via secret store/entorn: `REDSYS_MERCHANT_CODE`, `SIF_REDSYS_MERCHANT_CODE` (o fallback explícit al mateix `REDSYS_MERCHANT_CODE`), `REDSYS_MERCHANT_KEY`, `REDSYS_TERMINAL`, `SIF_REDSYS_MERCHANT_KEY`, `SIF_INTERNAL_API_KEY_ID` i `SIF_INTERNAL_API_SECRET`. Les claus Redsys del pont i del callback SIF han de correspondre al mateix comerç/entorn, sense registrar-ne el valor. Verificar que el codi desplegat no conté literals.
3. Crear una intenció de curs ordinari amb l'endpoint/script SIF de prova (no mitjançant un checkout NORMAL, que deliberadament no crea intencions SIF).
4. Comprovar:
   - una sola fila a `redsys_payment_intent`;
   - `EXPECTED_AMOUNT` igual al saldo pendent autoritatiu;
   - snapshot amb inscripció, curs i context de pagament.
5. Simular callback autoritzat contra `sif/public/api/redsys/callback.php`.
6. Verificar:
   - notificació `VALIDATED`;
   - job `QUEUED`;
   - cap factura abans del worker.
7. Executar worker.
8. Verificar:
   - una sola factura;
   - un sol `CHARGE`;
   - una sola `payment_allocation`;
   - un sol `enrollment_fund_movement` `EXTERNAL_ALLOCATION` per `DS_ORDER + ID_INSC`, amb el mateix import del tram i UUIDs de factura/pagament;
   - job `PROCESSED`;
   - projecció llegada coherent a `inscripcions.PAGAMENT`;
   - una ordre `notification_outbox` `COURSE_PAYMENT_CONFIRMED` amb `UUID_NOTIFICATION`, sense email/DNI/nom al payload.
9. Repetir amb:
   - pagament parcial;
   - pagament complet;
   - callback duplicat, comprovant que no crea una segona factura, `CHARGE`, `payment_allocation`, `EXTERNAL_ALLOCATION` ni ordre d'outbox;
   - reintent de worker;
   - payload/import/order incompatible;
   - alumne morós `M -> 1` només quan queda totalment pagat.
10. Reexecutar el worker/sync i confirmar idempotència.
11. Iniciar el tall en dues fases. Primer posar `SIF_REDSYS_COURSE_CUTOVER_ENABLED=1` i mantenir `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0`: **DRAIN és un estat vàlid del preflight**; no s'ha de crear cap nova intenció ni sessió TPV, però els callbacks llegats ja iniciats han de continuar entrant.
12. Confirmar que no queda cap sessió TPV llegada en vol (finestra definida operativament + revisió de logs/DS_ORDER pendents). Llavors posar `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1`: el checkout candidat passa a MerchantURL SIF i els checkouts/callbacks llegats responen 410.
13. Fer un pagament Redsys de proves i comprovar el retorn navegador: primer pot mostrar `PROCESSING`, però només ha de mostrar `CONFIRMED` quan la cua sigui `PROCESSED` i existeixin `UUID_FACTURA` + `UUID_PAYMENT`.
14. Comprovar també el retorn `REJECTED` i un cas `REVIEW`; una fallada de consulta no pot mostrar èxit.

## Pas 2 — tall de MerchantURL

Només quan les proves anteriors siguin verdes i el retorn autoritatiu també hagi estat contrastat en preproducció. El tall final exigeix com a mínim: `REDSYS_GATEWAY_URL=<https://...>`, `SIF_REDSYS_CALLBACK_URL=<https://.../api/redsys/callback.php>` (segons document root), `SIF_REDSYS_RETURN_BASE_URL=<https://host-pay-entorn>`, `SIF_REDSYS_EXPECTED_PAY_HOST=<host-pay-entorn>`, `SIF_REDSYS_COURSE_CUTOVER_ENABLED=1` i `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1`, a més de les credencials Redsys/API interna. Amb `cutover=0`, el candidat exigeix també `SIF_REDSYS_LEGACY_CALLBACK_URL`; cap d'aquestes URLs pot quedar implícitament hardcodejada a producció.

```text
pagina_efectuar_pagament_automatic.php
        ↓
Redsys
        ↓
sif/public/api/redsys/callback.php
        ↓
redsys_notifications
        ↓
redsys_callback_queue
        ↓
worker
        ↓
InvoiceService + payment_transaction
        ↓
RedsysLegacySyncingProcessor
        ↓
CourseLegacyPaymentSyncService
        ↓
inscripcions
```

## Pas 3 — retirada de l'autoritat fiscal llegada

Quan `SIF_REDSYS_COURSE_CUTOVER_ENABLED=1` **i** `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1`, els callbacks candidats `doit.php` i `realitzaPagamentAutomatic.php` responen HTTP 410 abans de carregar dependències o executar efectes. Amb `cutover=1/drain=0`, continuen acceptant només els callbacks llegats ja iniciats mentre els nous checkouts queden bloquejats. Quan el callback SIF estigui actiu i acreditat:
- `doit.php` i `realitzaPagamentAutomatic.php` deixen d'emetre factures;
- no calculen numeració fiscal;
- no creen cobraments fiscals;
- no poden fer un segon efecte per callback duplicat;
- poden quedar temporalment només com a via de rollback controlat mentre no s'hagi fet la retirada definitiva. El rollback previ a la retirada permanent consisteix a tornar `SIF_REDSYS_COURSE_CUTOVER_ENABLED=0` i `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0`; no s'ha d'utilitzar després d'eliminar l'autoritat fiscal llegada.

## Evidències obligatòries

Per cada prova conservar:
- commit SHA;
- entorn;
- `DS_ORDER`;
- UUID de la intenció;
- UUID de factura;
- UUID de pagament;
- estat del job;
- files afectades a `inscripcions`;
- resultat esperat / resultat obtingut;
- logs o captures sense secrets;
- evidència de rotació/configuració de credencials sense copiar-ne el valor;
- evidència de link v2 dins TTL, link caducat rebutjat i cross-purpose rebutjat;
- evidència d'intenció activa reutilitzada, intenció expirada reemplaçada i callback tardà enviat a revisió;
- evidència que, mentre el fallback existeixi, la BD fa COMMIT i allibera el named lock abans d'executar els correus legacy.

## Criteri de tancament

UC-014 només passa a **TANCAT AMB EVIDÈNCIA** quan:
- la MerchantURL apunta al callback SIF a l'entorn objectiu;
- callback i worker processen `CURS`;
- parcial/complet són coherents;
- cada tram confirmat té exactament un `EXTERNAL_ALLOCATION` coherent amb factura, línia i `CHARGE`, i el parcial→complet suma l'import contractual esperat;
- callback duplicat no duplica factura ni cobrament;
- la sincronització llegada és idempotent;
- la frontera link/checkout rebutja expiració, cross-purpose i POST sense token o amb identitat divergent;
- el productor de notificació deixa una única ordre durable per `DS_ORDER` i el preflight acredita `notification_outbox`;
- abans del tall productiu s'ha decidit/implementat la política UC-58 de lliurament dels correus que deixa d'enviar el callback llegat;
- els callbacks llegats ja no tenen autoritat fiscal;
- la prova end-to-end de preproducció queda adjunta amb evidències;
- els retorns OK/KO consulten l'estat SIF i no poden presentar `CONFIRMED` només pel redirect del navegador.


## Execució assistida

Abans de qualsevol tall:

```bash
php sif/scripts/preflight-redsys-course.php
php sif/scripts/preflight-redsys-callback-queue.php
```

Amb una notificació Redsys de preproducció ja validada:

```bash
php sif/scripts/verify-redsys-course-preproduction.php <DS_ORDER>
```

Això només fa **dry-run**.

Per executar emissió/cobrament a `test` o `preproduction`:

```bash
php sif/scripts/verify-redsys-course-preproduction.php <DS_ORDER> --execute
```

Per incloure la projecció llegada:

```bash
php sif/scripts/verify-redsys-course-preproduction.php <DS_ORDER> --execute --sync-legacy
```

El verificador rebutja qualsevol entorn diferent de `test` o `preproduction`.

L'evidència s'ha de conservar amb la plantilla [UC-014 — Plantilla d'evidència de preproducció](uc-014-plantilla-evidencia-preproduccio.md).


## Dependència operativa UC-58

El tall fiscal ja no necessita que el callback llegat enviï correus, perquè UC-014 deixa el fet de notificació de pagament de curs a `notification_outbox`. Però **no hi ha encara worker/transport genèric acreditat que lliuri aquesta ordre**. Per tant, un GO de preproducció pot validar la creació durable de l'avís, però el GO productiu ha de mantenir-se condicionat a UC-58 si es vol conservar el correu operatiu a alumne/gestió sense regressió funcional.


## Revalidació de hardening fallback 02/10

La branca d'auditoria 02/10 afegeix una protecció temporal del fallback mentre encara existeixi:

- `FRACCIONAT` rellegit al servidor i import parcial rebutjat quan no correspon;
- outputs del checkout sanejats;
- merchant code/key via entorn;
- signatura, `Ds_Order` i `Ds_Amount` validats abans d'efectes;
- cap correu de depuració pre-validació;
- `RedsysCourseLegacyFallbackBoundaryTest`.

Aquesta protecció **no substitueix el cutover SIF**. El fallback deduplica el mateix `DS_ORDER` sota lock, però no ofereix la garantia SIF d'una única intenció pendent per `ID_INSC`; per tant NORMAL és una finestra transitòria, no l'estat final segur. El hardening queda consolidat al tancament fusionat del PR #118 i al gate canònic incorporat pel PR #153. En la segona passada del 02/10, el pont candidat deixa també d'hardcodejar el gateway Redsys, el path HMAC de `course-intent` queda declarat explícitament i `preflight-redsys-course.php` exigeix entorn test/preproduction, callback/gateway HTTPS, clau/secret de l'API interna i paths signats coherents amb els clients del pont.


## Tall en dues fases i drenatge de sessions legacy

El canvi de MerchantURL no s'ha de fer de forma atòmica mentre hi pugui haver un TPV llegat obert al navegador.

1. **NORMAL:** `cutover=0`, `drain=0`. Flux legacy/rollback disponible; el checkout candidat **no crea intencions SIF** mentre la MerchantURL encara és llegada, evitant `PENDING` orfes.
2. **DRAIN:** `cutover=1`, `drain=0`. Es bloquegen nous checkouts (503), però els callbacks llegats en vol encara es processen.
3. **CUTOVER CONFIRMAT:** `cutover=1`, `drain=1`. El candidat utilitza callback SIF i checkout/callback llegats queden retirats (410).
4. **ROLLBACK abans de retirada definitiva:** tornar `cutover=0` i `drain=0` només si s'ha verificat que la configuració i les sessions en vol ho permeten.

Aquesta seqüència evita que un pagament iniciat abans del canvi rebi un 410 abans de ser reconciliat.
