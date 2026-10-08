# UC-014 — Reauditoria exhaustiva i hardening de frontera

**Data:** 08/10/2026  
**Base inicial auditada:** `main@a26e58f4959b41bea76d11e500c77c524067a331`  
**Base d'integració actual:** `main@8beb42d9582febcaacebf6aea1b50a69f8478c92` — 13 commits posteriors revisats, sense canvis als fitxers UC-014/REDSYS rellevants d'aquesta auditoria  
**Branca de correcció:** `fix/uc-014-p1-boundary-hardening-2026-10-08`  
**Àmbit:** fitxa funcional, PHP/JS ACTUAL, pont candidat, SIF, classes/seqüències/activitats ACTUAL/FINAL, traçabilitat, proves i portes de rollout.

## 1. Dictamen

El nucli SIF d'UC-014 continua implementat: intenció Redsys, callback validat, cua/worker, factura, `CHARGE`, `payment_allocation`, `EXTERNAL_ALLOCATION`, sync llegada, outbox i retorn read-only. La reauditoria ha reobert temporalment el tancament tècnic perquè la frontera navegador → checkout no quedava prou acreditada i perquè la documentació del 02/10 no incorporava completament els canvis posteriors de cutover/preproducció.

Estat 08/10:

| Bloc | Documentat | Implementat | Verificat | Pendent |
| --- | --- | --- | --- | --- |
| Link pagament/confirmació | revalidat | **hardening a branca:** AES-256-GCM + purpose + expiració; compat v1 temporal | tests incorporats al gate | executar gate real |
| POST final navegador | revalidat | **hardening a branca:** token HMAC 30 min IDPAG+ID_INSC | tests incorporats | executar gate real |
| Checkout URL/host | revalidat | configurable + host esperat | boundary incorporat | configurar entorn |
| Intenció SIF | sí | sí | CI històrica | Redsys real |
| Callback/cua/worker | sí | sí | CI històrica | Redsys real |
| Factura + CHARGE | sí | sí | CI històrica | preproducció real |
| EXTERNAL_ALLOCATION | sí | sí | PR #95: 841/0 | preproducció real |
| Sync llegada | sí | sí | E2E intern | preproducció real |
| Outbox | sí | productor sí | E2E intern | transport UC-58 |
| Retorn read-only | sí | sí | proves històriques | navegador preprod |
| NORMAL/DRAIN/CUTOVER | revalidat | sí | boundary històric | execució real |
| estat INVALID 0/1 | revalidat | **hardening a branca: fail-closed runtime** | boundary incorporat | executar gate |
| Gateway per entorn | revalidat | **host esperat a checkout/preflight** | boundary incorporat | configurar host real |
| Callback legacy duplicat | revalidat | **hardening a branca:** lock global + dedupe DS_ORDER + transacció + links v2 | tests estàtics incorporats | verificar engine real + gate |
| CI actual | sí | workflow existeix | **NO EXECUTAT**: runner_id=0, steps=[] | reexecució efectiva |
| Redsys real preprod | sí | tooling preparat | no | obligatori abans GO |

## 2. Troballes P1 i correcció

### P1-0 — una sola intenció CURS pendent per inscripció

La idempotència anterior estava centrada en `DS_ORDER`: dos submits abans de rebre callback podien generar ordres diferents per la mateixa inscripció. La branca 08/10 serialitza la creació amb un lock MySQL per `CURS + ID_INSC`, consulta només intencions **no notificades i no expirades** i reutilitza l’única activa conservant el mateix `DS_ORDER` i `EXPIRES_AT`. `SIF_REDSYS_COURSE_INTENT_TTL_SECONDS` limita la finestra (300..86400 s). Una intenció expirada sense cap fet bancari posterior deixa de bloquejar una nova ordre. Si arriba un callback autoritzat després d'expirar, es persisteix/reutilitza com `REVIEW`, s'obre incidència idempotent, no s'encua ni factura i es bloqueja una nova intenció del mateix `SOURCE_ID` fins a conciliació. Si hi ha una notificació `VALIDATED` encara no `PROCESSED`, es bloqueja una nova intenció. El ram Alumne PrisMa aplica la mateixa regla: reús mentre és activa i reemplaçament només després de denegació o expiració.

Proves afegides: reús d'intenció activa, substitució de l'expirada, bloqueig amb callback `VALIDATED` en procés, callback tardà → `REVIEW` persistent + incidència idempotent + duplicat idempotent, bloqueig d'un segon checkout amb `REVIEW`, status `REVIEW` i reús/denegació/expiració/revisió del ram Alumne PrisMa.

### P1-A — integritat del link legacy

Abans, els links nous usaven AES-128-CBC amb HMAC només del ciphertext; l'IV no quedava autenticat.

Corregit a la branca:

- `LegacyPaymentToken::issue()` emet `v2` amb AES-256-GCM.
- `purpose=payment|confirmation` entra com AAD.
- el plaintext v2 incorpora `ID + expires_at`; `UC014_COURSE_LINK_TTL_SECONDS` és obligatori per emetre i els tokens expirats fallen tancat.
- un token de confirmació no serveix com a token de pagament.
- v1 queda **desactivat per defecte**; només es pot obrir una finestra temporal explícita amb `UC014_LEGACY_LINK_V1_COMPAT_UNTIL` i el preflight impedeix DRAIN/CUTOVER mentre sigui activa.
- els emissors `enviarInscripcio.php` i `enviarInscripcio2.php` deixen de construir manualment l'envelope CBC.

### P1-B — POST directe amb IDPAG

Abans, `pagina_efectuar_pagament_automatic.php` podia arribar al gate amb un `IDPAG` aportat directament pel POST.

Corregit a la branca:

- `CourseCheckoutToken` HMAC, TTL 1800 s;
- token vinculat a `IDPAG + ID_INSC`;
- formulari el genera en servidor;
- checkout legacy i candidat el validen abans de BD;
- després del gate es contrasta `enrollment_id` rellegit amb el token;
- secret separat: `UC014_COURSE_CHECKOUT_HMAC_SECRET`.

### P1-C — endpoint de checkout hardcoded

Corregit:

- `UC014_COURSE_CHECKOUT_URL`;
- només HTTPS;
- host obligat a coincidir amb `SIF_REDSYS_EXPECTED_PAY_HOST`.

A preproducció la configuració prevista és `https://pay-pre.prisma.cat/confirmation/`.

### P1-D — estat impossible cutover=0/drain=1

El preflight ja el classificava `INVALID`, però el runtime no el rebutjava a totes les superfícies.

Corregit:

- checkout legacy;
- checkout candidat;
- callback legacy web;
- `doit.php`;
- callback candidat legacy;

fallen abans de dependències quan `cutover=0 && drain=1`.

### P1-F — callback legacy duplicat i cursa de numeració

La reauditoria no va trobar un `UNIQUE(num_comanda)` acreditat i un simple `SELECT` no resolia la concurrència. La branca 08/10 afegeix a `realitzaPagamentAutomatic.php` ACTUAL i als dos callbacks candidats:

- named lock MySQL global `uc014_redsys_legacy_course_callback` abans de qualsevol efecte;
- comprovació `factures.num_comanda = DS_ORDER` sota lock i retorn 200 si ja s’ha processat;
- una sola branca autoritzada alhora, cosa que serialitza també la numeració fiscal legacy entre ordres diferents;
- transacció DB després del guard, `commit` al final i `rollback` al catch;
- correus legacy convertits en accions diferides: només s'executen després del `COMMIT` i de `RELEASE_LOCK`; una fallada SMTP es registra i **no** provoca rollback de factura/cobrament;
- links de reintent emesos només amb `LegacyPaymentToken v2`, sense tornar a generar CBC antic;
- preflight que exigeix `factures` i `inscripcions` en engine transaccional (`InnoDB`/equivalent admès).

Això continua sent **fallback temporal**: el lock + dedupe evita repetir el mateix `DS_ORDER` i serialitza la numeració, però no converteix NORMAL legacy en idempotència per `ID_INSC`; dos checkouts legacy diferents iniciats abans del primer callback encara podrien tenir ordres diferents. La garantia d'«una sola intenció pendent per inscripció» és del circuit SIF. Per això el fallback s'ha de mantenir el mínim temps possible i només es considerarà verificat quan el gate s’executi i el preflight de l’entorn real acrediti els engines. La retirada al CUTOVER continua sent l’objectiu.

### P1-G — callback autoritzat tardà podia permetre un segon pagament

La primera versió del hardening rebutjava amb 409 un callback CURS autoritzat que arribava després d'`EXPIRES_AT`. Això evitava facturar automàticament, però no persistia cap notificació bloquejant: l'intent expirat deixava de sortir de `findUnnotifiedBySource()` i un checkout posterior podia crear una ordre nova mentre el cobrament tardà encara necessitava conciliació.

**Correcció 08/10:**

- el primer callback autoritzat tardà es persisteix a `redsys_notifications` amb `STATUS=REVIEW`;
- no es crea cap job de callback, factura, `CHARGE` ni `payment_allocation`;
- s'obre una incidència idempotent `REDSYS_CALLBACK_LATE_AUTHORIZED` per `DS_ORDER`;
- un duplicat equivalent reutilitza notificació/incidència;
- `RedsysCoursePaymentStatusService` exposa `REVIEW`;
- `RedsysCoursePaymentIntentService` bloqueja qualsevol nova intenció del mateix `SOURCE_ID` mentre existeixi una notificació `REVIEW`;
- el ram Alumne PrisMa tampoc substitueix un intent expirat si ja té notificació `REVIEW`.

Això evita el risc de doble cobrament mentre l'operador decideix com conciliar el pagament tardà. **Pendent operatiu P1:** avui el bloqueig és intencionadament fail-closed; cal definir una acció de resolució basada en evidència externa que decideixi si el cobrament es processa/imputa o si s'acredita devolució/no captura. Tancar només la incidència no modifica la notificació `REVIEW` ni ha de desbloquejar automàticament.

### P1-E — gateway Redsys només validat com HTTPS

Corregit:

- nova variable no secreta `SIF_REDSYS_EXPECTED_GATEWAY_HOST`;
- checkout candidat compara el host de `REDSYS_GATEWAY_URL`;
- preflight exigeix host configurat i coincidència;
- el valor real no es fixa a Git: s'ha de contrastar amb el TPV de l'entorn.

## 3. Evidència automatitzada existent

### PR #95

`SIF PHP MySQL tests`: **841 passed / 0 failed**.

També verds:

- SIF checks;
- UC-111 integration verification;
- UC-004 SIF secure flow checks.

Acredita especialment `CourseEnrollmentFundAllocationService` i l'atribució quantitativa per inscripció.

### Gate UC-014 històric

El workflow específic va executar:

`UC-014 selective suite: 125 passed, 0 failed`.

### Estat dels runs recents

Els runs UC-014 associats al hardening posterior i al `main` recent acaben en segons, amb:

- `runner_id=0`;
- `steps=[]`.

Per tant l'estat correcte és **NO EXECUTAT**, no “tests funcionals fallits”. La branca 08/10 no es pot declarar verificada fins tenir una execució efectiva.

## 4. Proves afegides al gate

S'incorporen al runner UC-014:

- `LegacyPaymentTokenTest`;
- `CourseCheckoutTokenTest`.

Cobertura nova:

- link v2 vàlid;
- v1 desactivat per defecte + finestra temporal/expirada;
- IV GCM manipulat → rebuig;
- cross-purpose confirmation/payment → rebuig;
- link v2 expirat → rebuig;
- emissió v2 sense `UC014_COURSE_LINK_TTL_SECONDS` → fail-closed;
- compatibilitat v1;
- checkout token IDPAG/ID_INSC;
- token manipulat;
- token caducat;
- secret absent/feble;
- POST checkout exigeix token abans del gate BD;
- `cutover=0/drain=1` fail-closed;
- expected gateway host;
- checkout URL i host d'entorn;
- preflight exigeix secret/URL/hosts.

## 5. PHP/JS i frontera de confiança

### P-CUR-01 / P-CUR-02

- JS extreu `keyEncr` i el passa codificat a AJAX.
- PHP valida `LegacyPaymentToken`.
- `PagamentCursAutomatic` rellegeix inscripció/curs de BD.
- el formulari rep `CourseCheckoutToken`.
- JS continua sent UX; no és autoritat econòmica/fiscal.

### P-CUR-03

Ordre de confiança:

1. mètode POST;
2. `CourseCheckoutToken::verify()`;
3. correspondència IDPAG del token amb POST;
4. gate BD;
5. correspondència ID_INSC del token amb BD;
6. saldo/fraccionament/descompte/JASOM de servidor;
7. configuració de host/gateway;
8. NORMAL / DRAIN / CUTOVER;
9. en CUTOVER, intenció SIF i import autoritatiu.

### P-CUR-04

El fallback valida signatura i context abans d'efectes i, a la branca 08/10, serialitza tots els callbacks autoritzats amb named lock global, deduplica `num_comanda=DS_ORDER` sota el lock i encapsula els efectes DB en transacció. Els correus no s'envien dins la transacció: es difereixen fins després del `COMMIT` i de l'alliberament del lock; si fallen, es registra l'error sense revertir la persistència econòmica. No es pressuposa cap `UNIQUE` inexistent. El preflight exigeix engine transaccional per `factures` i `inscripcions`; fins acreditar-ho a l'entorn, aquest hardening queda `IMPLEMENTAT / NO VERIFICAT`. El correu legacy continua sense retry durable; el model FINAL és UC-058/outbox.

### P0-I — factura UC-004 existent podia duplicar-se al callback Redsys

`RedsysCourseInvoiceService` cridava sempre `InvoiceService::issueInvoice()`. Una factura emesa abans del cobrament té una idempotency key diferent de `REDSYS|CURS|...|ORDER:<DS_ORDER>`, de manera que la idempotència de factura no impedia una segona factura per la mateixa inscripció.

**Correcció al PR #227:**

- `InvoiceBeforePaymentCoverageRepository::findCoveredInvoice()` exigeix cobertura completa dels orígens `INSCRIPCIO` i una única factura UC-004;
- si hi ha cobertura, `RedsysCourseInvoiceService` **no** crida `issueInvoice()`: usa `PaymentService::registerPayment()` amb clau `PAYMENT|REDSYS|ORDER:<DS_ORDER>` i allocation sobre la factura existent;
- si no hi ha cobertura, conserva l'emissió ordinària;
- `CourseEnrollmentFundAllocationService` deixa d'exigir `factura.TOTAL == tram`; valida la `payment_allocation` del cobrament i la capacitat restant de la línia d'inscripció;
- el worker general i el processador manual injecten explícitament cobertura + `PaymentService`;
- prova nova: factura UC-004 existent → Redsys → **1 factura, 1 cobrament, 1 allocation sobre la factura original**;
- prova parcial: factura prèvia 120 → cobraments 50 + 70 → una sola factura i dos moviments de fons amb suma 120.

Estat: **IMPLEMENTAT A BRANCA / REVERIFY PENDENT**. Això tanca RM-016 per al camí CURS d'UC-014, no automàticament per PACK/GRUP/REGAL/altres handlers.

### P1-H — worker Redsys sense fencing de claim ni contracte complet CURS

La dependència compartida UC-052 permetia que un worker A, recuperat com a obsolet i substituït per B, executés posteriorment `markProcessed/markRetry/markIncident` perquè els UPDATE només filtraven `ID + STATUS=PROCESSING`. També es podia marcar un job CURS `PROCESSED` amb un resultat sense `UUID_FACTURA` o `UUID_PAYMENT`.

**Correcció al PR #227:**

- `markProcessed`, `markRetry` i `markIncident` exigeixen `LOCKED_BY + ATTEMPTS` del claim vigent;
- una pèrdua de propietat llança `StaleRedsysJobClaimException`;
- `RedsysCallbackWorker` converteix aquesta situació en `STALE_ATTEMPT` sense reclassificar el job ni obrir una incidència falsa;
- per `SOURCE_TYPE=CURS`, el worker exigeix `ok=true`, `uuid_factura` i `uuid_payment` abans de `PROCESSED`; un resultat incomplet passa a `INCIDENT`;
- proves noves cobreixen worker A obsolet vs worker B i resultat CURS incomplet.

Això és **IMPLEMENTAT A BRANCA / PENDENT D'EXECUCIÓ EFECTIVA DEL GATE**.

## 6. UML/traçabilitat reconciliats

Actualitzats el 08/10:

- `uc-014-classes-actual-final.md`;
- `uc-014-sequencies-actual-final.md`;
- `uc-014-activitats-pagines-redsys-actual-final.md`.

Correccions principals:

- `random_int()`, no `time()`;
- MerchantURL sense GET funcional;
- `MerchantData` signat;
- `LegacyPaymentToken`;
- `CourseCheckoutToken`;
- checkout configurable;
- host esperat;
- NORMAL / DRAIN / CUTOVER / INVALID.

## 7. Variables noves/obligatòries

No secretes:

- `UC014_COURSE_CHECKOUT_URL`;
- `SIF_REDSYS_EXPECTED_PAY_HOST`;
- `SIF_REDSYS_EXPECTED_GATEWAY_HOST`;
- `UC014_LEGACY_LINK_V1_COMPAT_UNTIL` — buit per defecte; només migració temporal.
- `UC014_COURSE_LINK_TTL_SECONDS` — TTL dels links v2; valor explícit entre 300 segons i 1 any.
- `SIF_REDSYS_COURSE_INTENT_TTL_SECONDS` — TTL d'intenció CURS; 300..86400 segons (1800 recomanat/inicial).

Preflight legacy addicional: `legacy_factures_table`, `legacy_inscripcions_transactional` i `legacy_factures_transactional` han de ser verds abans de confiar en el fallback.

Secreta:

- `UC014_COURSE_CHECKOUT_HMAC_SECRET` (mínim 32 bytes/caràcters efectius de secret).

Es mantenen:

- `SIF_REDSYS_CALLBACK_URL`;
- `SIF_REDSYS_LEGACY_CALLBACK_URL`;
- `SIF_REDSYS_RETURN_BASE_URL`;
- `REDSYS_GATEWAY_URL`;
- merchant/terminal/key;
- API interna HMAC.

## 7.1 PR i verificació CI de la branca

S'ha obert el **PR #227** `fix(UC-014): tancar frontera navegador-checkout i reconciliar auditoria` en estat **draft**, base `main@8beb42d9582febcaacebf6aea1b50a69f8478c92`.

Head inicial del PR: `9fcc7177091d207d51249bc0cb318917655abe2a`.

Execucions observades sobre aquest head:

- `UC-014 SIF course checks` — run `37705155510`, job `113077647810`: `failure`, però `runner_id=0`, `runner_name=""`, `steps=[]`, durada aproximada 2 s.
- `SIF PHP MySQL tests` — run `37705155559`, job `113077647988`: mateix patró `runner_id=0`, `steps=[]`.
- els altres workflows disparats pel PR mostren el mateix tipus de finalització sense steps.

Conclusió: **NO EXECUTAT PER INFRAESTRUCTURA DE RUNNER**. No hi ha evidència d'un test PHP/MySQL fallit en aquesta branca, però tampoc hi ha evidència verda nova. El PR ha de continuar draft.

**Reintent manual 08/10:** s'ha ordenat reexecutar el job UC-014 del run `37776571126`. GitHub ha acceptat el rerun i ha creat el job `113310094437`, que ha tornat a finalitzar `failure` amb `steps=[]` i sense logs de test. Això confirma que el segon intent tampoc ha arribat a executar el runner/test suite.

## 8. Pendent abans de fusionar aquesta branca

1. Executar realment `php sif/tests/run-uc014-tests.php` o el workflow equivalent amb runner funcional.
2. Confirmar 0 fallades.
3. Revisar diff final, inclosa la garantia que SMTP queda fora de la secció crítica DB/lock, i fusionar.
4. Configurar `UC014_COURSE_CHECKOUT_HMAC_SECRET` al web i al host pay amb el mateix secret d'entorn, sense registrar-lo.
5. Configurar URL/hosts per preproducció.

## 9. Pendent d'acceptació operativa després del merge

1. Preflight curs + cua verds.
2. DRAIN real.
3. acreditar zero sessions TPV legacy en vol.
4. CUTOVER CONFIRMED.
5. operació Redsys real de proves.
6. callback → notificació → job → factura → CHARGE → allocations → sync → outbox.
7. callback duplicat.
8. parcial → complet.
9. retorn navegador PROCESSING/CONFIRMED/REJECTED/REVIEW.
10. procediment provat de conciliació per callbacks autoritzats tardans en `REVIEW`, amb evidència i decisió executable abans de qualsevol nou checkout.
10. rotació/configuració de secrets històrics.
11. UC-058 si el correu efectiu és requisit de GO.
12. retirada definitiva de facturació/numeració del callback legacy.

## 10. Estat formal

**DOCUMENTAT:** revalidat 08/10.  
**IMPLEMENTAT:** nucli SIF sí; hardening de frontera implementat a la branca 08/10.  
**VERIFICAT:** nucli/històric sí; hardening 08/10 **pendent d'execució efectiva del gate**.  
**PENDENT:** verificació CI actual + procediment de resolució `REVIEW` tardà + acceptació Redsys/preproducció + secrets/cutover/UC-058.

**Estat recomanat fins al gate verd:**  
`AUDIT_REOPENED_P1_HARDENING_IN_PR / CORE_IMPLEMENTED / REVERIFY_PENDING / OPERATIONAL_ACCEPTANCE_PENDING`.
