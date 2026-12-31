# UC-014 — compra i cobrament de CURS: estat revalidat

> **31/12/2026 · Timeout de creació d'intenció CURS DEV:** evidència d'un intent nou que es persisteix 3s després de l'error de transport al límit anterior de 10s. Correctiva autoritzada de 30s totals només a PAY DEV pinat (5s de connexió, cap reintent automàtic, TLS/HMAC/controls intactes), diagnòstics temporals privats i mirall WEB/PAY. [DEC-UC014-DEV-TRANSPORT-DEADLINE-2026-12-31-01](../../../00-control/01-governanca/DEC-UC014-DEV-TRANSPORT-DEADLINE-2026-12-31-01.md). Causa SQL precisa i validació de hosting pendents; no es canvia la caducitat ni es confirma un cobrament.


> **UC-1764 / CURS · revalidació 16/11/2026:** [la funcionalitat OTP de CURS i pagador alternatiu consta fusionada a `main`](../UC-1764/03-revalidacio-main-esquema-i-auditoria-2026-11-16.md) (#1768/#1777/#1781/#1782), però falta prova funcional de l'accés, del 503, sessions, SMTP i Redsys al hosting. El model de fraccionament UC-014 és independent i no s'ha alterat. Les notes de 14/11 que diuen «en branca» reflecteixen l'estat anterior a la fusió.


> **16/11/2026 — Reintentar un pagament Redsys finalment denegat:** PAY-DEV podia bloquejar un segon TPV perquè `redsys_notifications.STATUS=ERROR` no alliberava la intenció comercial `INTENT_CREATED`. La nova via `SignedDeniedCourseIntentRetirement` només permet retirar la comanda CURS anterior quan `SignedDeniedCourseIntentProof` verifica una **única** evidència signada `CAPTURED`, codi bancari de refús final, imports/ordre/moneda coherents, zero CHARGE, claim, cua i factura i cap altre intent no resolt. En transacció amb source/DS_ORDER lock, desa la jubilació, passa l'ordre antiga a `CANCELLED` i deixa la mateixa operació `READY_FOR_PAYMENT`, perquè el circuit ordinari creï un **nou** `DS_ORDER`. Els intents en REVIEW, autoritzats o amb resultat dubtós continuen bloquejats. Sense canvis PRE/PROD; proves native PHP/MySQL8, TPV i publicació FTP pendents. Referència de l'error reportada: `9ee6b0cb3319e596`; sense correlació del log no és diagnòstic complet. [Decisió](../../../00-control/01-governanca/DEC-UC014-REDSYS-DENEGAT-REINTENT-2026-11-16-01.md).


> **Revisió UC-1764 · 14/11/2026:** la fitxa històrica CURS de main s'amplia amb [model funcional del codi temporal](../UC-1764/README.md), [contracte HTTP](../../03-contractes-i-integracions/PAY-ACCESS-OTP-CONTRACTE-2026-11-14.md), [QA](../UC-1764/02-matriu-proves-i-traçabilitat-2026-11-14.md) i [runbook DEV](../../07-operacio-i-desplegaments/PAY-ACCESS-OTP-DEV-2026-11-14.md). El nou control previ a fiscalitat no altera les decisions de fraccionament, DS_ORDER ni els workers; candidat de CURS/DEV en branca, no runtime integrat.


> **Ampliació CURS/PAY · 14/11/2026 (UC-1764):** [UML actualitzat d'accés amb codi temporal, autorització Secretaria, dades i estats](21-uml-acces-codi-temporal-2026-11-14.md) i [diccionari `payment_access_*`](../../05-bases-de-dades/PAYMENT-ACCESS-OTP-UC1764-2026-11-14.md). Nova capa d'accés **en branca**, no en `main`; no anul·la el recorregut existent de pagament. DDL declarat instal·lat a la BD per la responsable, sense contrast SQL ni E2E.


> **ESTAT CANÒNIC DE DOCUMENTACIÓ · 17/10/2026 · lectura de `main@c2082d981f7520846b4a1c17286139a3be7a3457`:** el recorregut de cobrament **CURS ordinari** té les peces de desenvolupament inspeccionades **integrades** a main, inclosa [#959](https://github.com/orgmeriemprismacat-del/verifactu/pull/959) (renderitzat d'`importPagare` en fraccions i límit al pendent), fusionada com `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`. També consten fusionades #947, #951 i #952. **SUPERADES** les notes inferiors que descriuen aquestes PR com a pendents o que indiquen que el fraccionament encara no funciona a main. **Això és només estat de desenvolupament versionat:** execució E2E/SQL/Redsys/SMTP/AEAT, verificació de hosting, migracions aplicades, flags, FTP i GO continuen no acreditats. No canvia ni les decisions fiscals ni els estats d'altres UC.
>
> **Documents canònics actualitzats:** [fitxa funcional vigent](01-fitxa-funcional-vigent-2026-10-17.md) · [UML vigents: casos d'ús, classes, seqüències, activitats i estats](18-uml-vigent-2026-10-17.md) · [activitats UML per pàgina i consumidor](20-activitats-per-pagina-2026-10-17.md) · [matriu codi/proves, pendents i gates](19-matriu-documental-i-proves-2026-10-17.md). Els documents antics d'aquest dossier i de `documentacio-pendent-validacio/` es conserven com a **fotografies històriques**, sense imposar-ne els estats anteriors al main actual.



> **REVISIÓ ESTÀTICA POSTERIOR · 16/10/2026 · base `main@ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1`:** la reauditoria de formulari/plantilla ha detectat un **defecte de codi real en el fraccionament**: `[INPUT_FRACC]` es prepara però no es renderitza a `textManeresPagarVersioWebTargeta.php`; el límit visual `#import` també utilitza el preu original i no el pendent. Correcció selectiva **EN BRANCA, PENDENT DE FUSIÓ**, documentada a [revalidació de fraccions](2026-10-16-revalidacio-fraccionament-formulari.md). **SUPERADA PARCIALMENT** la conclusió inferior de «desenvolupament complet»: els serveis de cobrament estan integrats, però el desenvolupament del formulari UC-014 **NO ESTÀ TANCAT A MAIN** en aquest tall. Les proves/hosting continuen ajornats i no són la causa d'aquest pendent.



> **ESTAT CANÒNIC DE DESENVOLUPAMENT · 16/10/2026 · integració #952:** les PR #949, #835, #838, #875, #909, #947 i #951 estan fusionades a `main`; la PR #952 incorpora a `main`, en el mateix merge que publica aquesta nota, el contracte estricte d'identitat/import/UUID de l'outbox de CURS i la regressió associada. **Quan #952 consti `merged=true`, el desenvolupament conegut del cobrament ordinari UC-014 queda COMPLET/INTEGRAT**: checkout i dades fiscals, intenció, pagament total/fraccions, factura prèvia o mixta, Redsys/worker/ledger, projecció WEB, outbox i retorn consultable. Aquesta qualificació és per revisió de codi i fusions verificades, **no equival a prova funcional ni desplegament**. `original/` i `codi-drive/` són històrics, no font de codi pendent.
>
> **VALIDACIÓ I OPERACIÓ AJORNADES per indicació de la responsable:** PHP/Node/MySQL/E2E, Redsys sandbox, SMTP, AEAT i evidències d'entorn; migració additiva #838 versionada, **no aplicada**; flags de tall/worker OFF, cap FTP o producció. No presentar aquests gates com a funcionalitats per programar ni com a proves PASS. El cas UC-014a/TALLER i la resta de variants/UC externes mantenen els seus estats separats.
>
> Les notes datades de sota («#947/#951/#952 en branca», «#949 no integrat», «#835/#838 no integrat» i «retorn sense consulta») queden **SUPERADES PER aquest estat canònic després de fusionar #952**; es preserven literalment com a antecedents. Detall: [revalidació de fusions](2026-10-16-revalidacio-postmerge-cinc-pr.md), [frontera d'identitats de notificació](2026-10-16-notificacio-curs-identitat-import-exacte.md) i [enduriment PAY](2026-10-16-curl-configuracio-fail-closed.md).


> **REVALIDACIÓ D'INTEGRACIÓ · 16/10/2026 · `main@94c00768ee1e04074305431adf3d19035f5b4e6d`:** #947 ha estat **fusionada** (transport cURL fail-closed, confirmació de `billing` retornada, pantalla de pagament i bindings exactes). #949/#835/#838/#875/#909 continuen integrades. #951 (consulta terminal CURS) i #952 (validació estricta de notificacions) són encara propostes de codi a data d'aquest tall; no comptar-les com a `main` fins a la seva fusió. Les notes inferiors que descriuen #947 com a draft o que indiquen «cap de les tres PR fusionada» queden **SUPERADES PER aquest estat** i es conserven com a antecedents. Les proves i evidències d'entorn continuen ajornades i els flags operatius no s'han activat.



> **DESENVOLUPAMENT PENDENT D'INTEGRACIÓ · 16/10/2026:** #947 (client HMAC/cURL, comprovació de `billing` abans de guardar el retorn i inicialització/lectura SQL exacta de la pàgina de pagament), #951 (lectura terminal de notificació CURS sense SMTP) i #952 (IDPAG, import, DS_ORDER i UUID exactes al productor d'outbox CURS) tenen implementacions publicades en PR separades. **Cap d'aquestes tres PR està fusionada** al tall; no comptar el seu codi com a `main`. Un cop integrades sense regressions de codi, es podrà reavaluar el tancament **del desenvolupament** d'UC-014 ordinària sense exigir encara les proves d'entorn ajornades. Això no amplia UC-014 a l'alta UC-001, descomptes UC-020, altres canals o operació fiscal general.

> **ESTAT ACTUAL REVALIDAT · 16/10/2026 · `main@ec5b776ce2a7c9146a2577744c2adc0c705aa092`:** [#949](https://github.com/orgmeriemprismacat-del/verifactu/pull/949), [#835](https://github.com/orgmeriemprismacat-del/verifactu/pull/835), [#838](https://github.com/orgmeriemprismacat-del/verifactu/pull/838), [#875](https://github.com/orgmeriemprismacat-del/verifactu/pull/875) i [#909](https://github.com/orgmeriemprismacat-del/verifactu/pull/909) estan **FUSIONADES**. Preflight de comerç, cèntims exactes, outbox `web.fact_rels`, correlació `DS_ORDER` i preflight de notificació són **codi integrat**, no feina pendent de promoció. La migració de #838 només és **versionada, NO aplicada**; flags desactivats i cap E2E de pagament/SMTP/AEAT acreditat. [#947](https://github.com/orgmeriemprismacat-del/verifactu/pull/947) (fallada cURL) **encara està en draft i fora de main**. [Dossier postmerge](2026-10-16-revalidacio-postmerge-cinc-pr.md). Les notes inferiors «#949 encara no integrat», «#835/#838 en branca» i «retorn HTML sense consulta SIF» queden **SUPERADES PER aquesta revalidació**, però els seus talls històrics es preserven. **UC-014 OBERTA · NO-GO d'activació**; proves ajornades expressament.

> **CANVI PROPOSAT · 16/10/2026 · [#949](https://github.com/orgmeriemprismacat-del/verifactu/pull/949), encara NO integrat a main:** preflight de credencials TPV abans de la intenció SIF i correcció de l'import visible (saldo actual, no preu total) sense floats. [Dossier i procedència](2026-10-16-preflight-tpv-i-import-visible.md). La nota sobre el càlcul visual antic queda **SUPERADA PER #949 únicament un cop fusionada**; el codi vigent de main és el del tall inferior. Proves expressament ajornades; UC-014 encara oberta/NO-GO.

> **ESTAT ACTUAL — 15/10/2026, `main@1cb000ca7ad280925fe8afdd026760b13161458c`:** la PR [#913](https://github.com/orgmeriemprismacat-del/verifactu/pull/913) està **FUSIONADA** (retorn WEB/PAY segur, client PAY→SIF estricte i proves de contracte). **No equival a compra E2E funcional ni desplegament.** Les proves natives/CI de l'últim SHA, MySQL, Redsys sandbox, retorn al navegador i emails reals NO estan acreditats. Cal distingir flags/cutover i migracions del codi versionat. **Dictamen: UC-014 parcial, NO-GO PRE/PROD.** Vegeu [auditoria postmerge](2026-10-15-auditoria-postmerge-compra-curs.md). La nota candidata anterior queda SUPERADA PER aquesta actualització; el cos del dossier conserva el seu tall històric.


> **Nota històrica SUPERADA PER l'estat actual anterior — 15/10/2026, candidata en branca al tall:** consolidació sobre `main@d2ce24affc851bea13b449323e6aaa77aab842ba` de la reconciliació WEB/PAY #904 (`445a4073a47dfe117b71e51eeed69b8e5697f4f5`) i del client estricte PAY→SIF #874 (`574c6c11839bfd9e91da0140596a3ab7dbf7833e`), amb prova creuada d'intenció i retorn #885. Consulteu [`2026-10-15-consolidacio-904-874.md`](./2026-10-15-consolidacio-904-874.md). Cap desplegament, flag ni E2E acreditat. Es conserva el text històric de revalidació següent.

**Tall de codi: 14/10/2026, `main` `78e6878c15b86092f80fc294c69df74a97a77d6c`.**
**Estat: implementació integrada parcialment verificada; UC oberta, NO-GO d'activació/desplegament.**

Aquesta fitxa cobreix el cobrament d'una inscripció ordinària de CURS ja autoritzada: pagament complet, fraccions, cobrament d'una factura prèvia i rebut mixt. No acredita l'alta inicial d'UC-001 ni les variants USOC, Alumne PrisMa, JASOM, GRUP, PACK, REGAL o TALLER. UC-014a/#779 continua ajornada; no es reobre aquí.

## Fonts vigents i antecedents

L'[auditoria del 14/10](2026-10-14-auditoria-consolidacio-client-pay.md) conté els SHA, el recorregut inspeccionat, la comparació amb `codi-drive`/`original`, les dependències i les proves executades. L'[evidència local](2026-10-14-evidencia-contracte-client.json) lliga ordres, resultats, sortides i hashes als fitxers provats.

**Estat tècnic de la fitxa anterior: SUPERADA PER aquesta fitxa i l'auditoria del 14/10.** El [README històric del tall del 09/10](README-historic-tall-2026-10-09.md) es conserva byte a byte, amb blob `3c1dbcbb649015c27859349c083877447f5cb4b2`. No fer servir aquell inventari d'absències per descriure el `main` actual. Les valoracions temporals de branca dels documents datats de sota són antecedents; les seves regles aprovades i verificacions pendents no queden derogades per aquesta actualització.

- [Contracte de checkout PAY–SIF](08-checkout-canonical-pay-sif-2026-10-12.md): `DEC-UC014-PAY-INTENT-2026-10-12`.
- [Confirmació fiscal prèvia](09-confirmacio-facturacio-2026-10-12.md): `DEC-PAY-BILLING-CONFIRM-2026-10-12-01`.
- [Fraccionament vigent](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md): un cobrament no implica necessàriament una factura nova ni una factura única.
- [Procediment E2E ajornat](09-verificacio-e2e-checkout-pay-2026-10-12.md): manté els límits d'autorització, FTPS/navegador/phpMyAdmin i la separació de les proves destructives.

## Recorregut canònic

`PagamentCursAutomatic` → POST PAY `/confirmarFacturacioAuto/` → guard del token i autorització a BD → sessió/CSRF/confirmació fiscal i pagador separat → POST `/efectPagAuto/` → client intern HMAC → `/api/redsys/course-intent.php` → intenció immutable i ordre Redsys → callback signat → cua → worker CLI → liquidació SIF → projecció de saldo WEB → productor d'outbox.

El worker de `main` està connectat amb `RedsysCourseSettlementHandler`, `RedsysCourseInvoiceService`, `PaymentService`, `CourseLegacyPaymentSyncService` i `CoursePaymentNotificationService`. La PR #812 està **fusionada**: el guard de factura prèvia i la projecció de saldo no són funcionalitat absent. Es cobra la cobertura existent i només s'emet pel descobert, segons el planificador compartit. El reintent posterior al commit reutilitza el rebut original; un error de projecció o correu no autoritza un segon cobrament.

El retorn HTML OK no confirma econòmicament el pagament: la pàgina i el seu JS inspeccionats mostren un estat pendent, sense consulta d'estat SIF. No restaurar `order`/`idPag` en query des de `codi-drive`. El servei d'estat intern existeix, però això no acredita un retorn visual connectat.

## Estat per capa

| Capa | Estat al tall |
| --- | --- |
| Token, confirmació fiscal, intenció SIF i liquidació CURS | Integrats; recorregut inspeccionat estàticament, E2E no executat aquí |
| Client `SifRedsysCourseIntentClient.php` | Correcció acotada en aquesta branca: identitat, import, terminal, ordre i moneda de resposta sense conversions permissives; 76/76 casos offline |
| Projecció `inscripcions.PAGAMENT` | Integrada; no confondre-la amb el writer de documents WEB |
| Precisió monetària i repartiment de descomptes | Front #835, encara en branca al tall |
| Writer durable de `web.fact_rels` | Front #838, encara en branca al tall |
| Custòdia de callbacks antics i guards d'evidència signada | Front #839, encara en branca al tall |
| Productor `notification_outbox` CURS | Integrat; el destinatari actual es resol des del correu de la inscripció |
| Consumer SMTP privat / adjunt PDF verificat | Front #841, encara en branca; enviar un correu no s'ha provat aquí |
| PDF/QR, AEAT, MySQL real, cron i navegador | NO EXECUTAT en aquesta auditoria; cap GO implícit |

## Regressió disponible sense BD

En un executor local/CI aïllat, **no al hosting com a URL pública**:

```text
php -n web/tests/uc014_course_intent_client_contract_test.php
php -n sif/tests/run-course-billing-confirmation-pure.php
```

Resultats d'aquesta tasca: **76/76** casos del client i **9/9** comprovacions del runner existent. També s'han invocat les **5/5** proves unitàries existents de `CourseBillingConfirmationPolicyTest` amb un harness local sense bootstrap de BD. Són bateries amb cobertura parcialment coincident, no una prova E2E de 90 escenaris diferents. El test nou contra el client original produeix **47 PASS / 29 FAIL**; contra la correcció, **76 PASS / 0 FAIL**. No s'han publicat runners duplicats.

La suite `sif/tests/run-uc014-tests.php` crida `TestDatabase::fresh()` i continua **NO EXECUTADA** aquí. Requereix executor i BD de proves aïllats amb autorització. No s'han fet merge, FTP, desplegament, migracions, canvis de flags, peticions a Redsys/AEAT ni enviaments SMTP.


## Seguiment 30/12/2026 · fraccionament històric

[Conciliació històrica DEV: cobertura exacta, enllaços i diagnòstic per IDPAG](2026-12-30-conciliacio-historica-fraccions-dev.md). Correcció en mode transitori sense activar flags ni migrar. La matrícula 125449 necessita encara contrastar els 10 EUR de WEB amb l'evidència original; les regressions locals no equivalen a acceptació del TPV.
