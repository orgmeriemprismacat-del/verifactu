# UC-058 — Auditoria de l'outbox i inspecció privada de només lectura (16/10/2026)

> **GATE PAY RECUPERAT EN BRANCA #1020 · 21/10/2026:** aquest candidat parteix de `main@c9b69d6da6f746131402725da030fc81cc83a681`; el manifest PAY de main (blob `97af56ef41c3b03c002fc9d0aed8d137c8bb585b`, 964 entrades SIF) és preservat íntegrament i incorpora **només 2 rutes privades** (966 en branca, exactament 1 cadascuna) per a l'inspector: `scripts/inspect-notification-outbox.php` i `src/Service/NotificationOutboxStatusInspector.php`. Les referències més avall al bloqueig `0/2` descriuen el **main històric i són SUPERADES PER** aquest tall de branca; el gate de manifest queda PASS estructural **a la candidata**, no a main. Cap builder PAY, PHP/Node natiu, permisos d'host ni E2E executats; sense merge, flags, DDL, FTP ni deploy. El manifest és compartit amb #976/#1099/#1115: abans de fusionar cal reconciliar qualsevol modificació concurrent, sense perdre cap ruta.

> **RECONCILIACIÓ DEL LECTOR · 20/10/2026 · `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`:** la #1020 manté el lector PHP, el CLI i les regressions propis sense duplicar consumidors. El manifest PAY vigent a la base és blob `97af56ef41c3b03c002fc9d0aed8d137c8bb585b` amb 964 rutes SIF i 0/2 rutes de l'inspector. No s'ha editat el manifest compartit: segueix el bloqueig [#1165](https://github.com/orgmeriemprismacat-del/verifactu/issues/1165). Les notes inferiors amb blobs `2baaa...` o `cb9ebd...` són fotografies **SUPERADES PER** aquesta revalidació, preservades com a històric. [Dossier actual](2026-10-20-inspector-readonly-main0e2d.md). NO EXECUTAT PHP, Node natiu, MySQL, SMTP o hosting; cap merge, DDL, FTP ni activació.

> **RECONCILIACIÓ SELECTIVA 18/10/2026 · #1020 sobre `main@4373d23079c819a4cda4d4c48468ed105eaf46a3`:** els dos PHP runtime de consulta i les dues regressions del lector es preserven exactes. `sif/config/pay-domain-deployment.json` del main fixat (blob `cb9ebd762c54d9fe8ab5ed67f104870d9acdeff7`, **963** rutes SIF) manté **0/2** entrades necessàries. **NO** s'ha modificat aquest manifest compartit; bloqueig [#1165](https://github.com/orgmeriemprismacat-del/verifactu/issues/1165). Els SHAs antics i la titularitat de #902 com a PR pendent queden **SUPERATS PER** aquest tall (ja fusionada). Sense merge, FTP, DDL, flags ni enviament; PHP/MySQL/SMTP i Node natiu ajornats.

## Revalidació 18/10/2026 · main actual 2d5d1005

**Base revisada:** `main@2d5d100555bb26e1e9e84a96ce5d5136bb31c919` (74 commits posteriors al rebase #1020 anterior). La mateixa [PR #1020](https://github.com/orgmeriemprismacat-del/verifactu/pull/1020) es reconstrueix selectivament amb els seus cinc blobs anteriors preservats, sense importar els fronts #969, #903 o #976 ni canviar `original/` / `codi-drive/`. Font arxivada: `archive/uc058-inspector-pre-rebase-20261018-0bbe86bf` @ `0bbe86bf102fbd27e8e1b66abfa0d121b62c5966`. Aquest tall **SUPERADA PER** les notes de SHA més antigues d'aquest dossier quant a la base de GitHub.

**Bloqueig real de paquet:** el manifest PAY a main, blob `2baaa37e0c4ff285035df63fb8f01d74091ce966`, té **0/2** entrades del lector privat. No se'l modifica, ja que és compartit amb diverses PR. S'incorpora un [gate explícit, test sense BD i evidència](2026-10-18-inspector-gate-manifest-pay.md). Fins que el propietari del manifest conciliï `src/Service/NotificationOutboxStatusInspector.php` i `scripts/inspect-notification-outbox.php` exactament una vegada, #1020 no és candidata a release PAY. **No confondre codi implementat en PR amb paquet físic ni desplegament.**

**Proves:** el contracte de manifest està escrit, no executat amb Node natiu; la comparació V8 amb el manifest GitHub mostra FAIL esperat de packaging (entrades absents) i PASS del control sintètic si s'hi afegeixen. Lint i proves PHP/MySQL/SMTP/hosting expressament ajornades. Cap merge, FTP, DDL ni flags.


> **Continuació i rebase selectiva · 18/10/2026 · main@f6bb6fc926494f4ce4bb77bff9c37a749f186116:** #1020 es reconstrueix amb els mateixos cinc blobs de codi/documentació/evidència del tall anterior i **0 fitxers propis modificats per main** durant els 23 commits intermedis. Els dos PHP runtime del lector segueixen sense estar inclosos al manifest PAY. **#969 té activitat posterior al seu rebase anterior** i es deixa al seu front: no copiar, substituir ni donar-ne per integrat el contingut. Es preserven les dades antigues d'aquest dossier com a històric **SUPERAT PER aquesta nota quant al SHA**. Proves V8 ja fetes, PHP/MySQL/SMTP no executades. Cap merge, DDL, FTP, flag ni deploy.


## Revalidació 18/10/2026 — main actualitzat sense modificar els altres fronts

**Tall actual de main:** `6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6`. Aquesta nota és **posterior** al dossier original del 16/10; totes les referències de sota a `main@d86dbe48...` i a #902 com a PR pendent són un **tall històric SUPERAT PER aquesta revalidació**, no l'estat vigent. La reconstrucció de la nostra branca #1020 sobre aquest main és una **rebase selectiva sense merge**; la font pre-rebase íntegra queda en `archive/uc058-inspector-pre-rebase-20261018-a66a6a5` amb HEAD `a66a6a5105aa36385c9b5ae5eb7a74748a8028cc`. No es creen vies operatives noves ni es modifiquen `original/` o `codi-drive/`.

- [#902](https://github.com/orgmeriemprismacat-del/verifactu/pull/902) **FUSIONADA**, merge SHA `89859625f94629c56d83649cf7c62358a962f22d`: el compositor i el worker suplementari PACK/REGAL són a `main`, amb `sif/scripts/run-payment-notifications.php` i dependències al manifest PAY. El worker suplementari integrat també inclou el template `GROUP_RECEIPT_CONFIRMED` (commits de UC-016), amb condicions pròpies de receptor responsable, cobrament confirmat i **sense PDFs de tercers**. Això no acredita el productor E2E ni el cutover complet de GRUP; [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) continua en branca amb abast de GRUP i altres dependències.
- [#909](https://github.com/orgmeriemprismacat-del/verifactu/pull/909) i [#951](https://github.com/orgmeriemprismacat-del/verifactu/pull/951) continuen **integrades** per CURS. [#969](https://github.com/orgmeriemprismacat-del/verifactu/pull/969), HEAD `fcdc879fcf33d2548b53a648577750b0c07a04a5`, **segueix OPEN/DRAFT, no integrada**: propietat exclusiva d'extensió CURS, batch, `--dry-run`, versió i rebut històric. Les decisions aprovades i registrades a la seva branca **encara no consten a main**; no s'ha sobreescrit el registre canònic d'aquest main.
- **Inspectors en aquest lot:** el nou `NotificationOutboxStatusInspector` és consulta *genèrica*; `SENT` es descriu com a **acceptació pel canal** (no necessàriament SMTP, ni prova de recepció). Manté `SENDING` ambigu, mai reenviament automàtic; exposa només metadades reduïdes. És un consumidor read-only, no una porta operativa ni un gestor de retries.
- **Manifest:** `sif/config/pay-domain-deployment.json` de main incorpora els workers suplementaris però **no** `src/Service/NotificationOutboxStatusInspector.php` ni `scripts/inspect-notification-outbox.php`. És propietat compartida de diversos fronts oberts (#976, #1099, #1115 i altres); no l'hem editat en una implementació competidora. Cal reconciliar additivament aquestes **dues rutes**, validar el builder i els permisos CLI quan el propietari del manifest prepari un lot autoritzat. Sense això no es presumeix desplegable al hosting.
- **Verificació:** els 15 checks V8 del tall anterior van ser comprovacions estructurals, no tests PHP. **Revalidació nova:** 20 checks estructurals PASS / 0 FAIL sobre els blobs de la branca rebasada, amb evidència versionada a [`2026-10-18-inspector-readonly-contract-v8.json`](../../05-proves-i-evidencies/UC-058/2026-10-18-inspector-readonly-contract-v8.json). Cap d'aquestes assercions és execució PHP. La relectura i comparació de blobs després de reconstruir la branca són verificacions estructurals noves, independents. `php -l`, regressió PHP, MySQL, SMTP i E2E **NO EXECUTATS**, en observança de l'ajornament exprés vigent. Cap flag, DDL, FTP, merge ni desplegament.

### Anotació d'estat de fitxers a 18/10/2026

| Component | Estat canònic |
| --- | --- |
| `NotificationOutboxRepository`, `NotificationOutboxDeliveryService` | **JA CONSOLIDAT** (sense canvi en main) |
| `PrivatePaymentNotificationWorker`, `NotificationMailComposer`, `run-payment-notifications.php` | **JA CONSOLIDAT** en main; proves d'entorn pendents |
| `process-course-notification-outbox.php` i productor CURS | **CONSOLIDACIÓ PARCIAL** en main; ampliacions de #969 encara en branca |
| `NotificationOutboxStatusInspector.php`, CLI i regressió | **IMPLEMENTAT EN BRANCA #1020**, pendent integració autoritzada |
| Manifest PAY compartit | **PENDENT DE PROMOCIÓ** de les dues entrades del lector per front del manifest |
| Fitxa i UML a `documentacio-pendent-validacio/` | **HISTÒRIC NO PROMOCIONAT** sense revalidació UC global |

---


**Abast:** gestor d'outbox de notificacions SIF i dependències estrictament relacionades; no es crea cap segon consumidor SMTP. **Main auditat:** `d86dbe48e24dc3156296b071f99cc0354ad4f418`. Treball selectiu propi: `audit/uc058-outbox-inspection-20261016` (aquesta branca). **Estat:** implementat només en branca, NO integrat/no desplegat, NO-GO operatiu global.

## Governança i versions

Revisats `AGENTS.md`, `README.md`, `documentacio/README.md`, `sif/README.md`, `sif/config/ENVIRONMENTS.md`, `00-control/01-governanca/registre-decisions.md` i `PROTOCOL-DECISIONS-2026-10-11.md`. Respectar la decisió `DEC-UC014-PAY-PHPMAILER-2026-10-14-04`, la bústia QA de DEV, els límits de transport i l'estricta jerarquia `SUPERADA PER`.

- **Integrades a main:** [#909](https://github.com/orgmeriemprismacat-del/verifactu/pull/909) (preparació de plantilla/SMTP abans del claim CURS) i [#951](https://github.com/orgmeriemprismacat-del/verifactu/pull/951) (consulta de `SENT/SENDING/FAILED/CANCELLED` sense WEB/SMTP). La [fitxa canònica](README.md) conté antecedents que ja es declaren SUPERATS PER la nota d'integració del 16/10; no reescriure la història.
- **Només en PR, no integrades:** [#969](https://github.com/orgmeriemprismacat-del/verifactu/pull/969), HEAD `fcdc879fcf33d2548b53a648577750b0c07a04a5` (CURS: versió v1 estricta, entorns normalitzats, dry-run, lot, replay històric). La branca té 2 commits propis i, en comparar amb el main auditat, **102 commits per darrere**. Les decisions `DEC-UC058-BATCH-PRECLAIM-2026-10-16-01` i `DEC-UC058-HISTORICAL-RECEIPT-2026-10-16-02` consten al registre **d'aquesta PR** com a aprovades i implementades en branca; no consten encara a `main`, ni s'han repetit/aprovat en aquest lot. Abans de fusionar-la cal conciliació selectiva amb main i el registre actual, no substituir-lo amb la versió antiga.
- **Altres fronts propietaris:** [#902](https://github.com/orgmeriemprismacat-del/verifactu/pull/902), HEAD `7bd5c3344b1dd2eb8cb10776cbb77b44ed3b34e1`, transport PACK/compra REGAL + manifest PAY; [#882](https://github.com/orgmeriemprismacat-del/verifactu/pull/882), HEAD `2eadce6db2aa0f5c8c7e531a8e16fb552a156231`, i [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), HEAD `38583e0042d39bc80a21445cb16ef46a42892dc5`, productor/recuperació GRUP. Cap d'aquests fitxers propietaris no s'ha modificat aquí.

## Recorregut auditat (estàtic, no equival a E2E)

1. Productors `CoursePaymentNotificationService`, `PackPaymentNotificationService`, `GiftPaymentNotificationService`, `GroupPaymentNotificationService` i els bundles de reserva/bescanvi REGAL creen missatges amb `NotificationOutboxRepository::enqueue()`, hash del destinatari, versió i clau d'idempotència. Cal comprovar per canal la ruta invocant, transacció real i confirmació de cobrament; la presència de la classe no garanteix connexió. PACK/GRUP tenen vies de liquidació compartida que admeten callback dins del commit SIF; REGAL conserva punts postcommit pendents de recuperació del front propietari.
2. `notification_outbox` conserva missatge/estat/dades congelades i `notification_delivery_attempt` conserva intent/canal/estat/resultat. Esquemes a `sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql` i cancel·lació a `2026_10_08_000002_add_notification_cancellation.sql`. **La presència dels DDL a Git no acredita migracions aplicades al hosting.**
3. `NotificationOutboxDeliveryService::claim` bloqueja sota transacció (journal UC-111 abans de fila outbox quan aplica), deixa un intent `SENDING` i només un claim positiu autoritza el transport. `complete()` marca `SENT` davant acceptació SMTP acreditada o `FAILED` davant no-acceptació coneguda. `cancelPending()` conserva traça d'obsolescència.
4. CURS té worker privat `sif/scripts/process-course-notification-outbox.php`, hash SHA-256 revalidat amb inscripció WEB, vendor PHPMailer propi PAY, redirecció DEV a `SIF_DEV_SMTP_TEST_RECIPIENT` i ordenació preclaim integrada #909/#951. El lot/dry-run/replay de #969 **no** és funcionalitat de main. El worker CURS no adjunta PDF.
5. Error abans del claim: no es pot marcar `SENDING` si manca WEB/SMTP/plantilla; l'automatització de la selecció i errors repetits de main té límits documentats. Error/timeout després de claim: `SENDING` ambigu, **no reenviament automàtic**. `FAILED` exigeix revisió; `SENT` acredita acceptació del canal, no lliurament o lectura pel destinatari. Un enllaç o PDF requereix els seus permisos i artefactes verificats.
6. Altres plantilles: #902 prepara transport PACK i compra REGAL sense CURS; GRUP té propietaris #882/#976; reserva/bescanvi REGAL, USOC, TALLER, avisos UC-111 i panell SIF/INTRANET tenen contractes propis. `DashboardNotificationService` tracta la safata `sif_panel_notification`, **no** és el journal SMTP de `notification_outbox`.

## Matriu de procedència i classificació

| Fitxer o família | SHA / referència revisada | Classificació |
| --- | --- | --- |
| `sif/src/Repository/NotificationOutboxRepository.php` | main blob `40e45329e0ce462b345871d7519d4a52abc56282` | **JA CONSOLIDAT**; alta idempotent |
| `sif/src/Service/NotificationOutboxDeliveryService.php` | main blob `635a8767f80a9d8749b7c7062c2bfe478f0f28ad` | **JA CONSOLIDAT**; claim, complete, cancel i journal |
| `sif/tests/Integration/NotificationOutboxDeliveryServiceTest.php` | main blob `6111a563e7663749748e0f9a43ca4c7c0d958c41` | **JA CONSOLIDAT**; proves MySQL no executades aquí |
| `sif/scripts/process-course-notification-outbox.php` | main blob `191537d9479b36836d36429fbec5cd25cd6c3162` | **JA CONSOLIDAT PARCIAL** a main; **PENDENT DE PROMOCIÓ** funcionalitats de #969 (blob `f5009ba8cda9bafc47336c39ed01e8f32ff375d5`) |
| `sif/src/Service/CoursePaymentNotificationService.php` | main blob `945c7c8be60f951d1670d2df5d994d5e27c587fb` | **JA CONSOLIDAT PARCIAL**; replay històric **PENDENT DE PROMOCIÓ** #969 |
| `sif/src/Service/{Pack,Gift,Group}PaymentNotificationService.php` | main; propietat específica per canal | **JA CONSOLIDAT PARCIAL**; transport/recuperació encara de #902/#882/#976 |
| `sif/scripts/run-payment-notifications.php` i `NotificationMailComposer/Transport` | #902; no al main consultat | **PENDENT DE PROMOCIÓ**; no duplicar |
| `sif/src/Service/NotificationOutboxStatusInspector.php` | nou d'aquest lot | **ADAPTAT / NOU EN BRANCA**; lector genèric acotat |
| `sif/scripts/inspect-notification-outbox.php` | nou d'aquest lot | **ADAPTAT / NOU EN BRANCA**; CLI privat read-only |
| `sif/tests/run-uc058-status-inspector-pure.php` | nou d'aquest lot | **ADAPTAT / NOU EN BRANCA**; regressió sintètica, pendent execució |
| `sif/config/pay-domain-deployment.json` | main blob `c1d4e4d2e8cdb4696edaf2f9117a37e2e5d70082` | **PENDENT DE PROMOCIÓ/REVISIÓ** de dues entrades del nou lector per **propietari #902**; cap segon manifest |
| `codi-drive/web-actual/MailSMTPComvive.php` | blob `8fd9d1f625a2045cdd628df88b906d6d7f6894df` | **SUBSTITUÏT com a patró SIF**; `send()` en constructor |
| `original/web/MailSMTPComvive.php` | blob `012059c0c2a08b19b1662c77a4097c76810ae7cd` | **HISTÒRIC** immutable; no copiar |
| `web/MailSMTPComvive.php` | main blob `a94b99f3219e5c91923721722d3acc64a2125c33` | **PENDENT DE DETERMINAR** per canal WEB; no retirar dins UC-058 |
| Fitxa antiga `documentacio-pendent-validacio/06-fitxes-funcionals/uc-058.md` i UML | document històric no revalidat | **SUBSTITUÏT PARCIALMENT COM A DIAGNÒSTIC** per main/README actual; conservar sense promoció global |

Les divergències del llegat amb SIF **no impliquen per si soles un error**: corresponen a canals i contractes diferents; només es rebutja copiar el patró de correu amb efecte de constructor al worker SIF.

## Nou lot implementat: consulta SIF informativa sense efectes

L'outbox tenia `claim/complete`, però no una consulta genèrica privada i independent de transport per examinar les metadades dels intents en una incidència. S'afegeixen un servei reutilitzable i un CLI **fora de `sif/public/`**. Invocació prevista (no executada):

```sh
php sif/scripts/inspect-notification-outbox.php 11111111-1111-4111-8111-111111111111
```

Accepta exactament un UUID vàlid i torna JSON de només observació: plantilla, versió, estat, disposició, si requereix revisió, temps i **màxim cinc** intents recents amb estat/codi sanititzat i només un indicador de presència de referència del proveïdor. No retorna `PAYLOAD_JSON`, correu, hash, `PROVIDER_REF` ni `ERROR_DETAIL`; no fa `claim`, `complete`, `cancel`, ni transport, documents, fiscalitat o enviament. Només SELECT de negoci; la factoria de connexió executa `SET NAMES utf8mb4` a nivell de sessió. La consulta són dues lectures sense snapshot transaccional i pot veure una cursa: `consistent_snapshot=false`. `SENDING` i `FAILED` són de revisió manual, `SENT` no significa recepció acreditada. Cap operació correctiva automàtica.

**Límit crític:** nova classe/CLI estan només en branca. El manifest PAY està en el front #902. Si se'n vol l'ús al hosting, el propietari del manifest haurà d'afegir `src/Service/NotificationOutboxStatusInspector.php` i `scripts/inspect-notification-outbox.php` dins la llista PAY i passar el preflight del builder; no editar en competència. Desplegament i drets CLI del compte operador requereixen autorització separada.

## Proves i evidència — estats independents

- **Revisió estàtica real:** comparativa GitHub de main/#969 i fitxers canònics, DDL, codi legacy i propietat PR. El test de contracte estructural V8 del nou lector, si s'executa, ha de registrar resultat independent dels de PHP.
- **Prova PHP escrita, encara NO EXECUTADA per ajornament exprés vigent:** `php sif/tests/run-uc058-status-inspector-pure.php`, amb PDO simulat: consulta únicament SELECT, UUID correcte, cinc intents màxim, presència de ref sense exposar-la, `SENDING`, `SENT`, `FAILED`, `CANCELLED`, desconegut i absent. `php -l` dels tres nous PHP també ajornat.
- **NO EXECUTAT (gate d'entorn):** MySQL8/pdo_mysql de `NotificationOutboxDeliveryServiceTest`, migracions efectives, dos workers reals, bloquejos de journal, SMTP sandbox/captura, fallada preclaim, timeout i accident postacceptació, prova PAY-DEV/TEST/PRE, PDF/QR, Redsys i E2E. No declarar CI PASS sense jobs/steps efectius.
- **NO AUTORITZAT:** merge, deploy, FTP, migracions BD, flags i enviament real.

## Dependències i criteris de sortida

1. **#969:** reconciliar amb main nou i `registre-decisions.md`, preservar aprovacions i tests propis, no copiar versions antigues; executar els casos ajornats quan s'autoritzi. Sense això el worker CURS complet és només candidat en PR.
2. **#902:** garantir un sol consumidor per plantilla; reconciliar manifest i incloure el lector privat si és necessari operativament. No suposar PDF READY només per outbox. Tractar la finestra fiscal-postcommit REGAL en el seu front.
3. **#882/#976:** integrar productor GRUP i transport quan tingui pròpia evidència, sense competir aquí.
4. **Entorn i govern:** verificar esquema `notification_outbox/notification_delivery_attempt`, cancel·lació, permisos de lectura i correlació d'intents; definir procediment humà d'incident `SENDING` amb evidència externa. Les proves i desplegaments requereixen aprovació separada.

**Resultat d'aquest lot:** implementació **parcial** del diagnòstic, documentada i versionada en branca pròpia; **UC-058 global NO TANCADA**. Cap merge ni canvi d'entorn.
