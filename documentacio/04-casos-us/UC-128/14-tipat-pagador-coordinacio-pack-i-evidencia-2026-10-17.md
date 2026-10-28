# UC-128 · Tipat del pagador, confirmació PACK propietària i evidència d'execució (17/10/2026)

> **Estat funcional del lot mínim: IMPLEMENTAT EN BRANQUES COORDINADES / NO INTEGRAT A MAIN.** Aquest document **SUPERA PARCIALMENT** els dossiers [08](08-ordre-autenticacio-abans-recuperacio-2026-10-16.md) i [12](12-pagador-visible-recuperacio-pack-i-limits-2026-10-17.md) pel defecte PACK pendent de *codi*: ja s'ha corregit en el seu successor [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006), no pas a main. Manté l'històric, totes les proves al seu SHA i els bloquejos d'integració i entorn.

## Tall i decisions

- Repositori `orgmeriemprismacat-del/verifactu`, main `e3d5c96187f775ad2e154fab5a8975ff9ccbfcda` abans de documentar; #945 propietària CURS/GRUP/REGAL i les quatre pàgines; #1006 propietària confirmador PACK i sessions per IDPAG. Ambdues DRAFT sense merge, #945 amb conflictes i #1006 candidata mergeable però no autoritzada.
- Normes `AGENTS.md`, `DEC-GOV-2026-10-11-01` i `DEC-PAY-BILLING-CONFIRM-2026-10-12-01` de main. `DEC-UC128-MINIM-2026-10-16-01` segueix a la candidata #945, no integrada. S'exigeix confirmar receptor fiscal abans del snapshot i distingir-lo del pagador declarat. Dades `BILLING_*` de factura emesa, PDF i intenció congelada són immutables.
- **No es reactiva el normalitzador postal CP–població**: catàleg/versionat, propostes i reconciliació geogràfica estan ajornats expressament. No fabricar províncies, dades fiscals ni autoritzacions internacionals.

## Correcció executora pròpia #945

Les quatre pàgines acceptaven alguns valors del pagador com a array de `$_POST` i després feien `(string)`. Això els convertia en `"Array"`, que pot ser visible com a nom o superar el regex genèric de document declarat (`ARRAY` té cinc lletres) sense reflectir cap declaració humana real. Es tracta d'un defecte de tipat abans de congelar consentiment, **no** d'una nova política fiscal.

Els confirmadors CURS, GRUP i REGAL rebutgen `name/document` que no siguin cadenes **abans** de transformar-los o emetre CSRF/nonce. Les quatre pàgines PAY rebutgen tipus POST no textuals a l'obertura, i GRUP/PACK també als camps editables `payer_name/payer_document` abans de classificar una resposta 422. La denegació és conservadora: **409 sense formulari de recuperació, nonce ni intenció**. Les dades textuals fiscalment corregibles amb token i CSRF legítims continuen retornant el 422 editable existent. No s'ha alterat el contracte signat SIF ni la factura immutable.

| Fitxer publicat a #945 | Blob SHA a la branca | Estat |
| --- | --- | --- |
| `web/inc/CourseBillingConfirmation.php` | `204a6f874f1d2d946dd2b4a9b698784d1f688fb3` | ADAPTAT, tipat + visibilitat, confirmació CURS |
| `web/inc/GroupBillingConfirmation.php` | `0114fda6f0bbf15e1d90446ac514d676db345b59` | ADAPTAT, tipat del pagador inicial i editat |
| `web/inc/GiftBillingConfirmation.php` | `deffc8744b53d8caf079d03185d030a1257b882b` | ADAPTAT, tipat del pagador REGAL |
| `web/pagina_confirmar_facturacio_automatic.php` | `4d402db07b81343ec789b86e12b8e3fdee4a7e6e` | ADAPTADA, camps inicials declarats |
| `web/pagina_confirmar_facturacio_grup.php` | `3131c77a0e00532590d1a598c5afb12a0c1c4c9c` | ADAPTADA, camps inicials i editables |
| `web/pagina_confirmar_facturacio_pack.php` | `b15e8b36197227de031bbf83c31e19dfe0e503ed` | ADAPTADA, **només plantilla**, no confirmador #1006 |
| `web/pagina_confirmar_facturacio_regal.php` | `e18958d1745e2a6f353d48e041e378b54c0e0169` | ADAPTADA, camps inicials REGAL |
| `web/tests/uc128_pay_session_smoke_no_db.php` | `3cd52179458f93b5ebb33b320fabed5452850ef4` | AMPLIAT: dos controls nous d'array |
| `web/tests/uc128_form_recovery_test.py` | `6f0dbef01cb70cecefa6da87e6f00a6ad50b7bc5` | AMPLIAT: **218 comprovacions preparades**, no executades |

**Codi coordinat, no duplicat:** #1003 tancada sense merge és SUPERADA PER #1006. La mateixa #1006 incorpora el model multi-PACK de #1003 i ara corregeix l'ordre `CSRF → normalize`, tanca sessió en error i obliga nom/document textuals i nom visible. Fitxer `web/inc/PackBillingConfirmation.php@4d84ef4b86e7ea867845dcd77595d8462cee0aa7`; regressió `web/tests/uc015_pack_parallel_checkouts_test.php@fe4ff329afe2b3bf9ffb17f844e77c251538be36` (**33 preparades**); [dossier del propietari](https://github.com/orgmeriemprismacat-del/verifactu/blob/feat/uc015-pack-verified-return-status-20261016/documentacio/04-casos-us/UC-015/17-uc128-csrf-before-recovery-and-payer-2026-10-17.md). No es modifica aquest fitxer des de #945.

## Recorregut i recuperació auditats

1. **WEB**: alta/inscripció i dades acadèmiques del canal, `web/ajax/enviarInscripcio.php` ja adaptat respecte a `codi-drive` i `original`. `poblacions_validar` no valida postalment les dades del receptor.
2. **PAY**: token/scope HMAC, sessió/CSRF, confirmació fiscal editable, pagador declarat diferent de receptor, comprovació de presència Unicode i tipus POST; només després nonce temporal i pas d'intenció. CURS/GRUP/REGAL a #945; PACK amb confirmador #1006. El cas `billing_id_country[]=FR` o `payer_document[]=12345678Z` es denega abans de renderitzar 422.
3. **SIF**: API signada revalida `confirmed_billing`, `declared_payer`, `confirmed_at`, abast, tipus documental i imutabilitat d'intenció. Les classes delegades Group/Pack/Gift reutilitzen la mateixa política mínima; l'operador INTRANET usa #944/#852 i la identificació internacional té el gate de #942 OFF. No donar per fusionades aquestes peces.
4. **Postpagament**: Redsys signat, worker, emissor, `InvoiceRepository`, controls fiscals, documents PDF/QR, AEAT/outbox i notificacions depenen dels altres fronts. El retorn del navegador no confirma càrrec. Reintents amb `DS_ORDER` divergent requereixen conciliació, mai mutació de `BILLING_*`, PDF o dades congelades.
5. **Errors**: CSRF/token/sessió/abast incorrectes → 409; camp fiscal corregible amb autorització real → 422 editable sense nonce; document estranger no autoritzat → revisió sense cobrar; dades postals conegudament contradictòries → pendent del criteri de revisió humana; factura ja emesa → classificar via UC-120/074/005 sense editar directament.

## Execució i límits

**239/239 PASS executats realment** amb PHP 8.4.24 en un checkout aïllat:

- `web/tests/uc128_billing_minimum_test.php` **43/43 PASS**.
- `web/tests/uc128_pay_session_smoke_no_db.php` **12/12 PASS**, inclou arrays de pagador, CSRF, 422, nonce i reús de confirmació; token i sessió sintètics.
- `sif/tests/run-uc128-fiscal-address-pure.php` **49/49 PASS**.
- `sif/tests/run-uc128-delegated-fiscal-address-pure.php` **135/135 PASS**, policies GRUP/PACK/REGAL.

Els fitxers PHP de negoci i runners rellevants s'han comprovat amb `git hash-object` contra els blobs exactes de GitHub. `php -l` PASS per CourseBillingConfirmation i el smoke modificats. El **catàleg país UC087 ES/FR** del checkout és un doble local i no la font completa, encara que el guard principal d'identificació és idèntic al GitHub. Els PASS no acrediten HTTP, permisos d'empresa, MySQL, firmes HMAC reals ni validesa fiscal definitiva. [Evidència JSON del tall](../../05-proves-i-evidencies/UC-128/2026-10-17-payer-shape-239-pass.json).

**NO EXECUTAT al nou HEAD:** runner de render de quatre pàgines amb 218 casos, node/CSP complet, regressió PACK #1006 amb 33 casos i el seu test base 10, MySQL/locks, HTTP/TLS/cookies i HMAC de servei reals, Redsys/worker/callback, PDFs/QR/XML/AEAT, SMTP i hosting. No atribuir els PASS històrics de #1003/#1006 al seu nou HEAD.

## Estat per fitxer i decisions

- **JA CONSOLIDATS** a main: inscripció WEB en el seu paper acadèmic; `InvoicePayloadValidator` com a guard fiscal genèric, `InvoiceRepository` com a escriptor fiscal; endpoint d'edició directa legacy a INTRANET substituït per HTTP 410 sense UPDATE.
- **ADAPTATS/PENDENTS DE PROMOCIÓ**: confirmadors i quatre pàgines #945; confirmador PACK #1006; controls de l'operador #944/#852; classificació fiscal #942; preflight multireceptor #856.
- **PENDENT DE DETERMINAR**: consumidors de `LegacyCourseInvoicePayloadBuilder` que poden recórrer al fallback acadèmic sense `confirmed_billing`. L'entrada canònica de nova intenció CURS el proporciona; les rutes legacy s'han de classificar abans de trencar compatibilitat, sense restaurar cap escriptura retirada.
- **AJORNAT EXPRESSAMENT**: validació geogràfica externa de coherència CP/població, propostes normalitzades i propagació de discrepàncies. No confondre ajornament amb camp obligatori absent.

**Conclusions:** fase mínima UC-128 reforçada i implementada en les candidates propietàries, **sense fusionar a main**. Resta integració coherent i revalidació de la cadena, decisions fiscals de variants i proves de l'entorn posterior. **UC-128 GLOBAL PARCIAL / NO-GO**. Cap merge, rebase, desplegament, FTP, SQL, dades reals, secrets ni flags.

## Addenda · límit del fallback CURS contrastat amb el worker actual

**Main reconsultat** `e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`. `sif/scripts/process-redsys-callback-queue.php@8d05b39845751d936058ed3b21fbce33f5613c08` construeix `RedsysCourseSettlementHandler` sobre `RedsysCourseInvoiceService`. `RedsysCoursePaymentIntentService@120b9152edd9351a20370314e3f23589eb877171` exigeix `CourseBillingConfirmationPolicy::normalize`, assigna `confirmed_billing/declared_payer/billing_confirmed_at` al context, i el desa en la nova intenció. `RedsysCourseSettlementHandler@4e017c7c3ad8da5db3d1f7f2ae28358310894e74` treballa sobre el snapshot signat/frozen i delega l'emissió al servei canònic.

**Diferència important:** `LegacyCourseInvoicePayloadBuilder@84e74296781706bf9a029667448b5d601957c046` preserva fallback a les dades acadèmiques si no hi ha `confirmed_billing`, i `RedsysCourseInvoiceService@fe1dabfcd694cc8cdea72980c795b6af461d4b2b` encara declara el mètode públic històric `issueFromValidatedNotification`. El worker canònic inspeccionat **no crida aquest mètode públic legacy**: fa servir `issueFromIntentSnapshot` a través del settlement. Això **redueix el risc de la nova intenció**, però no demostra per si sol la inexistència de consumidors històrics/externs. No retirar-lo ni obligar confirmació retroactiva sense decisió i revisió de les ordres pendents. La via fiscal legacy roman **PENDENT DE DETERMINAR**, no es classifica com a absent ni com a provada E2E.

Aquesta és **revisió estàtica PASS de la connexió dels símbols**, no execució del worker, MySQL o Redsys. Manté NO-GO d'integració/entorn i no altera el codi.
