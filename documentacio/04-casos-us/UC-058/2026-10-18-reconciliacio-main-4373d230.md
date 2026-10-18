# UC-058 · Reconciliació selectiva de la candidata CURS sobre main@4373d230

**Data:** 18/10/2026. **Base fixada:** `main@4373d23079c819a4cda4d4c48468ed105eaf46a3`. **Font #969:** `74c55381510afe309bc95ed0f00ab68b27ab8753` (DRAFT, no integrada a la base). **Còpia recuperable:** `archive/uc058-course-pre-reconcile-20261018-74c55381`. Aquesta reconstrucció es prepara sobre main sense efectuar cap merge, DDL, FTP, desplegament, activació ni SMTP.

## Abast i procedència

El compare entre `main@2d5d1005` (base antiga de #969) i la nova base dona **92 commits de main** i només **un solapament de path** en els 18 fitxers propis de #969: `00-control/01-governanca/registre-decisions.md`. Cap dels PHP, tests, README de scripts, dossiers UC-058 o evidències V8 propis no ha estat modificat per aquests 92 commits.

La reconstrucció importa selectivament els 18 fitxers propis de #969: 16 es preserven amb contingut exacte (PHP, proves, dossiers i evidències), i 2 reben adaptacions documentals: la fitxa `documentacio/04-casos-us/UC-058/README.md` guanya una nota de vigència sense suprimir antecedents i el registre transversal de decisions es reconcilia sobre el registre **actual** de main en comptes de copiar l'antic.

**Decisions recuperades:** `DEC-UC058-BATCH-PRECLAIM-2026-10-16-01` i `DEC-UC058-HISTORICAL-RECEIPT-2026-10-16-02`, aprovades el 16/10, amb les alternatives, límits i `SUPERADA PER` originals. El registre de base SHA blob `15eaa05ba2370419836795209e28c7f3ba966011` reté també les decisions incorporades per altres fronts, entre elles `DEC-UC078-FORMATS-2026-10-16-01` i `DEC-UC128-MINIM-2026-10-16-01`. El registre modificat continua **en candidata**, mai autoritat de main abans d'integració expressament autoritzada.

## Recorregut funcional candidat CURS

`process-redsys-callback-queue.php` → `RedsysLegacySyncingProcessor` → sincronització cobrament WEB → `CoursePaymentNotificationService::enqueue` → `notification_outbox` → `process-course-notification-outbox.php` (CLI privat) → `NotificationOutboxDeliveryService::claim` → `notification_delivery_attempt` → SMTP → `complete` o SENDING ambigu.

La candidata reconeix `SENT/SENDING/FAILED/CANCELLED` com a consulta d'estat prèvia a WEB/SMTP; valida `TEMPLATE_VERSION=v1`, destinatari/hash, normalitza `SIF_ENV`, exigeix bústia QA DEV per SMTP, permet `--dry-run` explícit sense transport, i processa un lot fix de fins a 20 PENDING vençuts quan no hi ha UUID. Davant un error preclaim deixa PENDING/NEXT_ATTEMPT_AT intactes i continua el lot; quan s'ha iniciat `claim` i hi ha error, atura el lot. Després del claim positiu rellegeix la fila SIF i el destinatari WEB abans de `send`. Una deriva pretransport coneguda es completa com a FAILED/PRE_SEND_CONFLICT; un resultat SMTP desconegut conserva SENDING i exigeix revisió humana. Sense transacció distribuïda WEB–SIF–SMTP.

El replay conserva la fotografia acumulativa persistent dels imports del rebut històric i no substitueix el saldo original amb un de posterior; els dos formats de correu identifiquen aquest abast temporal. CURS no adjunta PDF ni introdueix noves operacions fiscals.

## Dependències fora de propietat

- [#1020](https://github.com/orgmeriemprismacat-del/verifactu/pull/1020): inspector genèric de només lectura, CLI i regressions; font separada i NO integrada. Les dues entrades del seu manifest continuen [pendents del front de publicació PAY, issue #1165](https://github.com/orgmeriemprismacat-del/verifactu/issues/1165).
- #902 està integrada a main i és propietària del transport suplementari PACK/REGAL. No s'ha creat un altre worker ni s'han editat els seus serveis.
- #903 té la plantilla `MANUAL_COURSE_RECEIPT` (sense DS_ORDER); no equiparar-la a `COURSE_PAYMENT_CONFIRMED` de Redsys.
- #976 conserva GRUP i els components compartits; la presència d'un compositor a main no és prova E2E ni cutover GRUP.
- `codi-drive/` i `original/` es mantenen immutables. `MailSMTPComvive` amb send al constructor no es recupera al SIF.

## Verificació i límits

**PASS — inspecció estructural:** contrast de fitxers i SHAs, propietat de les dependències, seqüència preclaim/postclaim, versions, clau idempotent i persistència de decisions sobre la base. **No equival a executar PHP**.

**NO EXECUTAT per ajornament exprés:** `php -l`, contractes/runners PHP, proves MySQL 8, dos workers, SMTP fake o real, captura, Redsys, PDF/QR, AEAT, E2E, hosting i builder PAY. Aquest dossier tampoc acredita paritat executada de release.

**Gates pendents:** compare definitiu de HEAD, comprovació de decisions i paths davant un nou main si avança; autorització de merge separada; pruebas PHP/MySQL/SMTP i operació de DEV/PRE; dependencies d'UC-002/016/047/111; configuració i permisos d'entorn. **UC-058 global PARCIAL / NO-GO**, sense fusionar ni desplegar.
