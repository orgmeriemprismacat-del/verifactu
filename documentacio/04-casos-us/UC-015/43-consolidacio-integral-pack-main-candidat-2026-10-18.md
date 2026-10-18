# UC-015 · Integració candidata PACK WEB–PAY–SIF sobre main, sense merge

**Tall de reconciliació:** 18/10/2026, `main@2e896a69ed75921cf65d157b1264f8590341eec5`. **Candidat integrador propietari:** PR #1099, branca `integration/uc016-consolidacio-selectiva-20261017`. Rebase selectiu autoritzat només sobre la branca, **no** és un merge a `main` ni un desplegament. Seguir `AGENTS.md`, registre canònic i `DEC-GOV-UC-DEV-2026-10-16-01`: codi en branca, integració en main, proves, verificació i deploy tenen estats independents.

## Regles vigents, històric i procedència

- `DEC-FRAC-2026-10-11-01..06` i `DEC-INT-PACK-GRUP-2026-10-12-01`: un cobrament real = un CHARGE, amb assignacions de factura/inscripció per cobertura neta; descompte en línia separada i cèntims exactes. La factura única general de #240 és **SUPERADA PER** la decisió de cobertura fiscal.
- La implementació de `web/ajax/enviarInscripcioPack.php` + tres helpers comercials, proves i notificacions prové **literalment de #1138** (SHA d'antic HEAD `a0aca003e93d213328f66f665f292a5e3d8d5ada`, revalidada i reconstruïda en la pròpia #1138 sobre el `main` actual). La #1138 continua oberta: importar-ne blobs exactes a l'integrador **no significa que #1138 s'hagi fusionat**.
- Els imports de `RedsysPackInvoiceService.php` i la prova `PackMoneyExactnessTest.php` provenen **literalment de #1154**, encara PR oberta; no recórrer al `number_format((float))` de l'origen.
- El lector privat de gp2/V1 i regressió + dossier procedeixen **literalment de #1161**, també PR oberta. Clau `params.keyEncriptar` absent/buida → HTTP 503, no fals token invàlid 400.
- Retorn PAY–SIF/WEB, controls de sessió per `IDPAG`, API de consulta d'estat, protecció davant doble pagament i components GRUP/Pack: integrador #1099 basat en #1006, amb codi divergents conciliat selectivament. Dels **82 paths** de #1006, **81** són al delta integrador; el document restant `UC-015/35-revocacio-nonce-pack-idpag-2026-10-18.md` es preserva com a evidència del seu propietari, sense reintroduir el seu codi per damunt del #1099.
- **Correcció monetària pròpia del front propietari #1099**, documentada a [42-percentatge-pack-descriptiu-import-centims-2026-10-18.md](42-percentatge-pack-descriptiu-import-centims-2026-10-18.md): contrastar el percentatge descriptiu calculat a partir de `PACK_DISCOUNT`, no calcular descompte a partir de `PACK_DISCOUNT_PCT`.

**No tocar `original/` ni `codi-drive/`**, ni restaurar `realitzaPagamentPackAutomatic.php` legacy fiscal. Les diferències amb aquests orígens són sovint millores deliberades, no absències.

## Conciliació de les quatre rutes que divergien amb main

Entre `main@2d5d100555bb26e1e9e84a96ce5d5136bb31c919` (base #1099 precedent) i el `main` del tall actual, **152 commits i 230 rutes modificades**, només quatre coincidents amb els paths de la integradora:

1. `sif/config/pay-domain-deployment.json`: **unió additiva des de main**, no còpia de l'antic #1099: 969 SIF (964 a main + 5), 124 WEB, **681 WEB-runtime** (676 main + 2 integrador + 3 helpers #1138), totes rutes úniques. Preserva `DocumentDownloadId.php` i les noves dependències fiscals UC087 de `main`.
2. `sif/config/pay-web-dependencies.json`: unió de 76 rutes main amb 6 privades PAY, **82 rutes úniques**, conserva quatre helpers fiscals UC087 nous de main. No vincular PAY a còpies privades de codi-drive.
3. `web/inc/GroupBillingConfirmation.php`: es preserva el model multisesió per `IDPAG` de l'integrador **i** el reforç nou de `main`: revocació del nonce anterior *només* per la sessió/grup editat després d'un CSRF legítim, fins i tot amb nova dada fiscal invàlida, més nom de pagador Unicode i XML segur. No una implementació competidora d'UC128.
4. `web/pagina_confirmar_facturacio_grup.php`: es preserva el guard `GroupBillingHandoffPolicy` (WEB→PAY només mateix entorn, confirmació posterior PAY→PAY), tipus POST i pagador editable `nif` del front UC016, sense perdre la recuperació 422, camps de document fiscal i resum a pantalla del nou `main`. Els POST arrays no es poden convertir en text abans dels guards.

**Cap altra ruta del delta propietari #1099** ha estat substituïda per una versió antiga de `main`. Els fitxers canònics no modificats per la integradora s'hereten del nou `main`.

## Recorregut executable i límits

1. Catàleg WEB i POST `enviarInscripcioPack.php`: preus autoritatius en cèntims per `PackEnrollmentMoneyAllocator`, reserva `IDPAG`, `RID/RH1` no falsejables, `inscripcions` amb `PACK_ORDINAL` i preu/descompte/net, primer SMTP intern de recuperació pre-insert, COMMIT i avisos postcommit independents amb codi d'incidència en resultat ambigu. Idempotència d'UC107 sense crear una segona alta quan no se sap si MySQL ha fet COMMIT.
2. Enllaç privat gp2/V1, intercanvi a cookie opaca PAY, consumidor de lectura i errors controlats. No activar cutover ni acceptar secret absent.
3. Validació server-authoritative `PackPaymentGate`: unitat fiscal per `IDPAG`, components/ordre i imports comercials exactes, no arrodoniment de descompte monetari des de `PACK_DISCOUNT_PCT`. Confirmació editable amb CSRF i nonce/IDPAG; pagador declarat no s'identifica amb el titular bancari ni necessàriament amb receptor fiscal.
4. Intenció signada PAY→SIF, `DS_ORDER` confirmat, callback Redsys signat, cua i worker; només crear un CHARGE i assignacions atribuïdes segons ledger, traça `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`, `factura`, `factura_linia`, relacions, outbox. La projecció WEB es fa després d'acreditar cobertura SIF.
5. Retorn i estat PAY–SIF només lectura vinculats a intent/sessió; no confondre pàgina de retorn, success del banc o SMTP amb pagament/factura definitiva. Dades inconsistents o fracàs recuperable → REVIEW, mai segona ordre o factura per conjectura.

**Límits obligatoris:** `SharedReceiptWorkerBridge` a main/candidat segueix amb `SharedSingleRecipientWorkerBoundary::assertSupported`: el motor fiscal **N receptors / N F1 / 1 CHARGE no existeix encara**. #856 és propietària del preflight/consentiment F-01, sense executor fiscal multireceptor complet, pendent validació fiscal. #899 conserva l'owner del pagador precharge; #945 conserva el confirmador PACK i defectes POST arrays, documentats per handoff. Cap política fiscal nova ni canvi de flags aquí.

## Proves / declaració de fi de desenvolupament

- **PASS efectivament executat localment amb PHP 8.4.24:** l'algorisme monetari aïllat sobre fórmula exacta d'enters: 10 casos de frontera + 100.000 propietats PASS (no és el runner complet). La #1161 acredita proves sintètiques pròpies del lector, no execució d'aquest integrador.
- **PENDENT d'execució en checkout íntegre sense entorn real:** `php web/tests/uc015_pack_fraction_checkout_test.php`; `php web/tests/uc015_pack_enrollment_money_no_db.php`; `php web/tests/uc015_gp2_cookie_denial_no_db_test.php`; `php web/tests/uc016_group_billing_session_isolation_no_db.php`; `node sif/tests/uc016_shared_consolidation_contract.test.cjs`; `node sif/tests/uc016-main-manifest-union-check.cjs --self-test`; `node sif/scripts/check-uc015-pack-release.cjs --strict`; `php -l` del codi modificat en un checkout real. Cap PASS inventat.
- **NO EXECUTAR sense BD específica de proves:** `sif/tests/run-uc015-tests.php` crida `TestDatabase::fresh()`. Proves MySQL8 dues connexions, replays, Redsys TEST signat, outbox SMTP, PDF/QR/AEAT, WEB-DEV/PAY-DEV, PRE i PROD dependran de dades/configuració d'entorn i autorització formal.
- CI amb `runner_id=0`, `steps=[]` és **NO EXECUTAT / fallada infra**, no prova PHP funcional FAIL. No activar `SIF_SHARED_RECEIPT_ATOMIC_ENABLED`, `SIF_REDSYS_PACK_FRACTION_CHECKOUT_ENABLED`, ni cap token cutover.

## Estat i gates posteriors

**Codi PACK de destinatari fiscal únic:** candidat integrat en branca quan existeixen tots els fitxers de la unió, **no és main ni GO**; falta verificar-ne conjuntament la compatibilitat funcional. **Multi-receptor:** pendent de desenvolupament real (no només proves). La certificació final del cas d'ús exigeix comprovació del HEAD exacte, integració autoritzada, proves de codi i després E2E de l'entorn, sense DDL/FTP/merge per aquesta tasca.


## Addenda final de reconciliació — 18/10/2026, nous deltes propietaris i manifest físic

**SUPERADA PER AQUESTA ADDENDA** la fotografia anterior de 178 fitxers com a HEAD final de la candidata; era el primer tall d'integració. Les traces històriques anteriors es conserven. **Main fixat `2e896a69ed75921cf65d157b1264f8590341eec5`**; la candidata continua en una branca oberta/DRAFT.

### Deltes UC-015 que faltaven en la primera integració

- **PR #1006 — consentiment fiscal immutable per IDPAG.** Comparació byte a byte del total de 82 paths de #1006 amb la integradora: després de la unió principal només quedaven vuit blobs divergents, sis dels quals eren diferències intencionades (manifest, workflow, catàleg, gate monetari + test i checkout compartit). Els **dos que faltaven funcionalment** eren `web/inc/PackBillingConfirmation.php@ec9f0bc423625f903ef0a4f710206cf521b47183` i `web/tests/uc015_pack_parallel_checkouts_test.php@d333ab9dde9b584a1cbde88ac129bfed3ea54ee9`. S'han recuperat **literalment** de #1006, sense reimplementar la política: quan un actor amb CSRF vàlid intenta canviar dades fiscals i la validació falla, l'antic nonce només d'aquest `IDPAG` deixa de ser pagable. Un CSRF forjat NO el revoca; les altres pestanyes PACK mantenen el seu consentiment. Tests de les dues variants (entrades modernes i legacy de sessió) presents en el runner #1006. El checkout combinat conserva els controls GRUP reforçats i no recupera els antics fallbacks de pagament.
- **PR #945 — confirmador PACK.** S'ha portat literalment el blob `web/pagina_confirmar_facturacio_pack.php@daa7bdfb8f7c3777da582cc6c270361de382e48f`, amb forma POST de `pack_checkout_token`, `idPag` i selector de fase validada **abans de HMAC/SELECT/obertura de sessió** i recuperació editable 422 tipada. Procedència i traçabilitat a [44-pack-confirmacio-post-shape-2026-10-18.md](44-pack-confirmacio-post-shape-2026-10-18.md), còpia literal del front #945. La prova concreta del perímetre integrat és `web/tests/uc015_pack_billing_post_owner_contract.cjs` i queda connectada a `.github/workflows/uc015-pack-verified-return.yml` perquè s'executi quan GitHub disposi d'un runner. No cal duplicar la resta de confirmadors UC128.
- **UC-016 compartida:** els guards de `GroupBillingConfirmation` mantenen la revocació després de CSRF validat, protecció XML/Unicode i aïllament entre `IDPAG`; el nou límit de transferència del nom és 600 bytes com a sostre per admetre fins a 150 caràcters UTF-8, **amb límit de caràcters real i seguretat a la política central**. Es conserva la recuperació fiscal 422 i el handoff WEB→PAY del mateix entorn.

### Inventari comprovable de codi físic (estàtic, sense desplegar)

**SHA candidat examinat:** `2829392f6e096be772d6fc449edfef8c2ec138d3`. Arbre SIF `c05ed8fd304484462389bcc4dee6f277d9643466` i WEB `4923aca59706fc33c8f599ca6166fec05c5fcce3`, recuperats amb l'API Git Trees recursiva completa (`truncated=false`). El manifest `sif/config/pay-domain-deployment.json@1b6199362896ab06da905e834bab058fa0340fdf` i deps `sif/config/pay-web-dependencies.json@d69be0b1903aa978ff2265eca8602f06ff149df4` s'han contrastat **ruta a ruta**:

| Inventari | Declarades | Present com a blob | Absents | Duplicats |
|---|---:|---:|---:|---:|
| SIF | 969 | 969 | 0 | 0 |
| WEB | 124 | 124 | 0 | 0 |
| WEB-runtime | 681 | 681 | 0 | 0 |
| PAY privat | 82 | 82 | 0 | 0 |

El test físic de rutes és **PASS ESTÀTIC**, però no demostra autoload correcte, sintaxi, credencials, permissos hosting, MySQL, integració ni paquet desplegat. La revisió estàtica dels marcadors d'entrada del confirmador PACK també va donar **10/10 comprovacions PASS sobre el blob real de GitHub** (no s'ha executat el runner Node original en un checkout complet). Les proves PHP/Node normals requeriran el checkout; CI no n'acredita l'execució si `runner_id=0` i `steps=[]`.

### Límits que no s'han esborrat amb aquesta unió

El runtime SIF continua exigint `SharedSingleRecipientWorkerBoundary::assertSupported`: un PACK amb diversos destinataris fiscals **encara requereix un executor N F1 / un CHARGE real**, no només el planner o preflight de #856; s'ha d'impedir l'activació mentre no estigui implementat i fiscalment validat. #899 manté la frontera pendent de pagador precharge, amb atribució de fons separada de receptor fiscal. Continua NO EXECUTAT el procés end-to-end real amb MySQL8, dues connexions, Redsys TEST, SMTP/outbox, PDF/QR/AEAT, DEV/PRE/PROD. La numeració i el registre fiscal només s'executaran amb transacció SIF i controls habituals; **aquest canvi no ha creat ni modificat cap taula, certificat, flag, factura, pagament ni registre real**.


## Continuació 18/10/2026 — guards pures F-01 i lectura PAY amb clau única

**SUPERADA PER aquesta continuació** la fotografia de deltes de 178/190 fitxers com a HEAD final de la PR integradora. El tall vigent és el head real de [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099), que cal consultar abans de qualsevol fusió, sobre `main@2e896a69ed75921cf65d157b1264f8590341eec5`. Es mantenen els SHA i inventaris històrics anteriors com a evidències, no s'esborren.

- **F-01/UC-088:** sis blobs exactes dels fronts [#1164](https://github.com/orgmeriemprismacat-del/verifactu/pull/1164) (partició per NIF canònic de nou caràcters) i [#1174](https://github.com/orgmeriemprismacat-del/verifactu/pull/1174) (cada assignació de factura i cada lot `enrollment_fund_movement` amb el mateix `UUID_PAYMENT` immutable), incloent proves unitàries i documentació UC-088. [Dossier de procedència i límits](45-contractes-purs-f01-uc088-2026-10-18.md). No s'ha creat una implementació competidora i **aquests guards encara no constitueixen un executor fiscal**. `SharedSingleRecipientWorkerBoundary` continua impedint el cobrament PACK multi-receptor.
- **GP2/V1, clau activa única:** del front propietari [#1161](https://github.com/orgmeriemprismacat-del/verifactu/pull/1161) s'ha importat literalment `web/ajax/mostrar_pagina_pagament_grup_automatic.php@15e032439b16389da7d2e976c63a226134a0ab77`. El SELECT `params(keyEncriptar)` queda limitat a dues files, requereix un `fetch() === true` i un segon `fetch() === null`. Cap fila, secret buit/espais, dues claus actives o error de lectura -> HTTP 503 temporal, **no** fals HTTP 400 d'enllaç caducat. Regressió versionada `web/tests/uc015_gp2_cookie_denial_no_db_test.php@1fdbfe039501b98fa722e7555b475cbda4164b6f`; workflow nou `.github/workflows/uc015-gp2-reader-no-db.yml@64c1702e9451f9da11c3bd445a9b70fdfd00e688`. Referència detallada: [dossier de lectura PAY](41-lector-pay-clau-absent-consolidacio-2026-10-18.md).
- **Tests i evidència nova:** [JSON de comprovació](../../05-proves-i-evidencies/UC-015/2026-10-18-f01-gp2-owner-guards-no-db.json). Set blobs de propietaris revalidats SHA exactes (7/7, revisió estàtica PASS); `php -l` **PASS** sobre una còpia local del lector amb `git hash-object` exacte `15e032439b16389da7d2e976c63a226134a0ab77`; guard de doble `fetch()` en PHP 8.4.24 aïllat **8/8 PASS**, **no** és el runner versionat ni un PAY/HTTP real. GitHub Actions run `39168645231` (PAY), `39168645385` (F01) i `39168645165` (integració) acaben `failure` amb `runner_id=0` i `steps=[]`, per tant **NO EXECUTAT (infraestructura CI)**, no es pot deduir FAIL funcional.
- **Main, mancances i permisos:** actualment només les PR candidates contenen aquesta unió; cap merge, webhook, TPV, SMTP, DDL/FTP, migració, AEAT o activació. Una vegada autoritzada la integració, verificar el lliurament físic PAY del mateix entorn i les dades reals; MySQL8 de proves aïllada, concurrència i replays, Redsys signat, outbox, PDF/QR i validació AEAT segueixen **NO EXECUTATS**. La manca de servei d'emissió N F1/1 CHARGE és un **pendent real de codi**, no una prova ajornada.


## Continuació 18/10/2026 — proves pures natives d'alta PACK sobre blobs exactes

**Resultats executats en un entorn local PHP 8.4.24, sense BD, xarxa, SMTP, TPV ni AEAT, en aquest tall de la PR #1099:**

| Runner original | Blob Git verificat | PASS / FAIL |
| --- | --- | --- |
| `web/tests/uc015_pack_enrollment_money_no_db.php` | `5a6ad132e2b8d03136981aa0af1cc2d17f79dfe8` | **44/44 PASS** |
| `web/tests/uc015_pack_enrollment_money_property_no_db.php` | `3a75914b762b3934a7ceff79e4eb89cf645d34b1` | **10.000/10.000 PASS** |
| `web/tests/uc015_pack_request_fingerprint_no_db.php` | `80d80ee9c533f296f1a8d39c2c2fd794818d0141` | **2.024/2.024 PASS** |
| `web/tests/uc015_pack_postcommit_mail_no_db.php` | `ce5044007eba4654a4beea2f6f1d1c3bb96b9423` | **20/20 PASS** |

**Total 12.088 comprovacions PASS / 0 FAIL** dels quatre runners exactes, no una afirmació de 12.088 escenaris independents de cobrament. Els helpers `PackEnrollmentMoneyAllocator.php@0f03cffc5c9f12b969073a84ad841fbc7b1e3b32`, `PackEnrollmentRequestFingerprint.php@7752a841766dbedbe59a71321e6ffc7ad95a9de4` i `PackEnrollmentPostCommitMailer.php@0ded50f3ec02866a225011615ba5488b4166cb4c`, i els quatre runners, es van copiar en un arbre local mínim i verificar via `git hash-object` contra els blobs originals de GitHub. **PHP lint 6/6 PASS** per als tres helpers i tres dels quatre runners rellegits, més el setè fitxer versionat revisat; aquesta frase només declara les sis verificacions exactes que es van conservar com a evidència, no es converteix en certificació del lector ni de tot el projecte. El test post-COMMIT utilitza un emissor SMTP fictici: prova que no s'envien correus abans de COMMIT i que els errors posteriors no alteren el resultat econòmic; **no garanteix una notificació duradora o un outbox amb reintents automàtics**.

L'entrada procedimental real `web/ajax/enviarInscripcioPack.php` encara necessita E2E sobre transaccions InnoDB i recuperació després del COMMIT amb MySQL8 en entorn aïllat; aquestes suites **NO EXECUTADES** en aquesta continuació. Les proves no cobreixen Redsys, callback signat, treballadors, estat del cobrament, PDF/QR/AEAT, ni multireceptor fiscal. Evidència estructurada actualitzada a [2026-10-18-f01-gp2-owner-guards-no-db.json](../../05-proves-i-evidencies/UC-015/2026-10-18-f01-gp2-owner-guards-no-db.json).

**SUPERADA PER aquests resultats** la declaració històrica «totes les proves sense BD de l'alta PACK són NO EXECUTADES», però únicament per aquests quatre runners. El NO-GO d'entorn i executor fiscal multireceptor continua.
