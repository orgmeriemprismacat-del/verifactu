> **14/12/2026 · Reconciliació de la PR #1957:** base `main` `e087b897b329ecec5bf5c972782d4028f562fac5`, preservant els 73 paths candidats, inclosos els quatre commits concurrents de ruta neta, paginació i projecció WEB candidata. Cinc solapaments resolts per addició: registre, README, allowlist privada runtime, frontera pública i `.htaccess`. Inventari CUR-012/CUR-013 actualitzat. DRAFT / NO-GO: no activació, SMTP, DDL, cron, FTP ni canvi fiscal. Pendent validar l'URL neta i ACL de l'entorn, el contracte durador d'accés de pagament i repetir QA sobre el tall conciliat. Els resultats antics no es declaren reexecutats. [PR #1957](https://github.com/orgmeriemprismacat-del/verifactu/pull/1957).

> **23/11/2026 · PR #1957 sincronitzada amb main:** merge segur `6a95fec23643e327d4c1aa83d2904b9ce9116ca8`, amb les dues entrades noves del registre de decisions WEB preservades juntament amb totes les decisions INTRA. La comprovació posterior confirma `behind=0`, PR oberta i DRAFT. No s'ha integrat a main ni s'ha activat res. [PR #1957](https://github.com/orgmeriemprismacat-del/verifactu/pull/1957).

> **23/11/2026 · PR #1957 — QA de resguard i hash de destinatari:** revisat el codi original `sendMsgAvisCursosPendents()`: l'alumne i el resguard reben **el mateix missatge acadèmic**, però el Reply-To de l'alumne és el compte SMTP de Secretaria (no la bústia `resguard.secretaria@`), i el del resguard és el correu de l'alumne. Nova classe `IntranetPendingNoticeQaEnvelope` composa la còpia de prova amb ambdós headers `To` i `Reply-To` redirigits **sempre a QA**, identifica la còpia de Secretaria i exigeix tant la clau d'idempotència com el `RECIPIENT_SHA256` persistent de l'outbox. Transport i worker hi passen aquest hash; impedeix canvis de correu entre la cua i l'SMTP. **28/28 tests PHP natius PASS** sobre `IntranetPendingNoticeQaEnvelope.php` (blob `fb679fda4c4d0748f96125682118ac0c33523843`), `IntranetPendingNoticeOutboxPolicy.php` (blob `b4fc9083aefddacfe092934a3e9a6664c3e5e0b0`) i `tests/intra-pending-notice-qa-envelope-no-db.php` (blob `161d54871d967d6844f26e2d2271670dbc7f50cc`), tots verificats amb `git hash-object`. No SMTP ni MySQL executats. [Runbook](../documentacio/07-operacio-i-desplegaments/INTRA-AVISOS-SIF-2026-11-20.md).

> **22/11/2026 · Preflight SQL de només lectura:** el fitxer `intranet/database/diagnostics/PENDING_COURSE_NOTICE_PREFLIGHT_READ_ONLY_20261122.sql` permet al DBA revisar `intra_dev`, `apartats.ROLS_ENVIAR_MSG`, l'existència de l'outbox, columnes, claus i triggers sense cap DDL. **No executat**; és previ a la possible aplicació de la migració de PR #1957. [Runbook](../documentacio/07-operacio-i-desplegaments/INTRA-AVISOS-SIF-2026-11-20.md).

> **22/11/2026 · PR #1957, preflight Comvive sense arguments:** `intranet/scripts/qa-pending-course-notice-check.php` és un fitxer PHP **CLI, sense paràmetres**, preparat per a una execució puntual des del Cron de Comvive si invoca PHP CLI. Comparteix `IntranetPendingNoticeQaPreflight` amb el mode antic `--check`: inspecciona PHPMailer/configuració, `intra_dev` i comptadors sense tocar ni SMTP ni files. Ambdós flags d'enviament poden continuar OFF. **15/15 proves PHP 8.4 PASS** de sortida amb blobs SHA verificats; cap execució real a Comvive/MySQL. `--once` segueix separat i deshabilitat sense flags. [Runbook](../documentacio/07-operacio-i-desplegaments/INTRA-AVISOS-SIF-2026-11-20.md).

> **22/11/2026 · PR #1957 — preflight i esquema de cua protegits:** `--check` funciona amb flags de cua i SMTP QA **OFF**, només si la configuració privada i el PHP CLI DEV són vàlids; `--once` segueix bloquejat sense ambdós flags ON. Nou `IntranetPendingNoticeOutboxSchemaGuard` vigila InnoDB, índex UNIQUE d'idempotència, camps, ENUM, collations i triggers visibles abans d'obrir l'outbox tant del preparador com del worker. **18/18 proves PHP 8.4 PASS** de metadades, sobre els blobs exactes SHA verificats. Cal inspecció DBA dels triggers reals (poden ser invisibles al compte limitat). Sense DB real, SMTP, DDL, cron ni desplegament. [Runbook](../documentacio/07-operacio-i-desplegaments/INTRA-AVISOS-SIF-2026-11-20.md).

> **21/11/2026 · Preflight del worker QA sense SSH, PR #1957:** afegit `--check` a `intranet/scripts/qa-pending-course-notice-worker.php` per executar-lo com a **tasca PHP CLI puntual des del panell de Cron de Comvive** (si admet aquesta modalitat). Només comprova configuració/llibreria, connexió a `intra_dev` i comptadors de cua; no fa `CLAIM`, SMTP ni escriptures. La còpia QA de Secretaria té prioritat sobre la matrícula següent. **`php -l` OK** del script comparat amb el blob `034d474ce8a70de7720719aa796b3c1a6bcfd4f5` de GitHub. Sense cron activat, ni execució real a Comvive.

> **21/11/2026 · PR #1957 — bloqueig de l'enllaç de pagament en correus:** `CourseCheckoutToken` del WEB caduca en 30 minuts i es representa a `/pagament/#v1...`. No incloure aquest fragment a correus rutinaris que es poden llegir tard. `UC107` de confirmació V2 exigeix verificació del titular, no es pot reciclar com a enllaç automàtic. `IntranetPendingNoticePaymentLinkPolicy` reconeix aquests formats però els marca `NO_EMAIL_SAFE`; `IntranetRoutinePaymentInstructions` no pot adjuntar-los a un `PENDING`. `HOLD_PAYMENT_LINK` segueix retingut fins a definir accés durador amb codi. **47/47 proves PHP 8.4.24 PASS** (33 + 14), amb SHA verificat. La PR s'ha sincronitzat amb `main` per merge de canvis sense solapament, sense integrar-se. [Diagnòstic](../00-control/01-governanca/DEC-INTRA-AVISOS-ENLLAC-PAGAMENT-CORREU-2026-11-21-06.md).

> **20/11/2026 · Verificació fase 4:** s'han executat **22/22 comprovacions PHP 8.4** de la política QA i el guard de canvis WEB, sobre blobs GitHub verificats amb `git hash-object`. També **18/18 comprovacions estructurals** i sintaxi JS. No s'ha executat MySQL, SMTP, HTTP ni el worker a Comvive. [Runbook](../documentacio/07-operacio-i-desplegaments/INTRA-AVISOS-SIF-2026-11-20.md).

> **20/11/2026 · PR #1957, fase 4 — worker QA només al CLI:** `intranet/scripts/qa-pending-course-notice-worker.php --once` prova un sol destinatari per execució, **sempre redirigit** a `INTRA_PENDING_NOTICE_SMTP_QA_TO`. Compte SQL independent de `SELECT,UPDATE`, flags `INTRA_PENDING_NOTICE_QUEUE_ENABLED` i `INTRA_PENDING_NOTICE_SMTP_QA_ENABLED` OFF per defecte, preflight de PHPMailer abans del claim. `QA_SENT` / `QA_QUEUED` separen acceptacions de prova de `SENT` real, sense tocar `correu_pendent_inici`. No hi ha DDL executat, SMTP realitzat, cron ni desplegament. [Decisió](../00-control/01-governanca/DEC-INTRA-AVISOS-WORKER-QA-2026-11-20-05.md) · [Runbook](../documentacio/07-operacio-i-desplegaments/INTRA-AVISOS-SIF-2026-11-20.md).

> **20/11/2026 · PR #1957, fase 3 — cua acadèmica individual candidata:** nou esquema `intra_pending_course_notice_outbox` a `intra_dev` (DDL no executat), registre d'intencions `SELECT/INSERT` idempotent amb compte separat, permís actual `apartats.ROLS_ENVIAR_MSG` i flag addicional `INTRA_PENDING_NOTICE_QUEUE_ENABLED=1` OFF per defecte. Els avisos amb pagament pendent es retenen fins que hi hagi un token UC-106 verificat; intents SMTP incerts no es reenvien. La còpia de Secretaria queda `WAIT_STUDENT`. S'ha afegit `intranet/scripts/pending-course-notice-queue-inspect.php` (CLI i només comptadors). **Sense SMTP, worker, cron activat, DDL executat, modificacions WEB/SIF ni desplegament.** [Decisió tècnica](../00-control/01-governanca/DEC-INTRA-AVISOS-CUA-INDIVIDUAL-2026-11-20-04.md) · [Runbook](../documentacio/07-operacio-i-desplegaments/INTRA-AVISOS-SIF-2026-11-20.md).

> **20/11/2026 · Avís de cursos pendents, paritat original (PR #1957, fase 2):** l'original només selecciona `curs.ESTAT='P'` amb `INSC CURS='0'`, no tots els alumnes amb deutes. Actualitzat el lector per edicions pendents, `correu_pendent_inici`, observacions i selecció inicial; nou compositor de correu individual i POST de previsualització que rellegeix matrícula/curs a WEB. L'antic avís global té indicador diferent (`correu_pendent_inici_gen`) i tutors: **no fusionar-los ni enviar res fins a validar el seu propi flux**. Els mètodes de preparació de correu **no envien SMTP**, no toquen WEB/SIF ni creen tokens. [Runbook](../documentacio/07-operacio-i-desplegaments/INTRA-AVISOS-SIF-2026-11-20.md).

> **20/11/2026 · Plantilla original de pagament preparada, sense enviar correus:** `IntranetRoutinePaymentInstructions` pot afegir el bloc conservat `missatgeTextManeresPagar.php` a un missatge original únicament quan WEB indica pendent i un servei autoritzat aporta l'enllaç individual UC-106 per a l'entorn correcte. Retorna intacte el missatge si WEB indica pagament complet; denega REVIEW, URL externes, enllaços absents i duplicats. **20/20 comprovacions PHP 8.4 PASS**, extensió `mbstring` no necessària. Encara no connectat a cap worker ni enviament real; PR #1957 continua candidata.

> **20/11/2026 · Ampliació dels avisos de cursos pendents, PR #1957:** afegits llistat de matrícules filtrable per codi de curs/any/mes, paginació limitada, detecció d'IDPAG compartit, selecció d'alumnes i esborrany del bloc complementari de pagament per als casos WEB `PENDING`. Llistat i detall comparteixen `A_PAGAR`/`PAGAMENT`. **No s'han reactivat els enviaments, les observacions ni les plantilles completes originals**; el bloc i l'enllaç individual requereixen revisió abans d'enviar. PHP 8.4.24: 17 comprovacions de filtres/contractes PASS amb blobs coincidents, sintaxi JS verificada; MySQL/HTTP/UI/FTP pendents. [Runbook](../documentacio/07-operacio-i-desplegaments/INTRA-AVISOS-SIF-2026-11-20.md).

> **20/11/2026 · Regla general aprovada de lectures de pagaments:** prioritzar `WEB.inscripcions.A_PAGAR` i `PAGAMENT` a les funcionalitats de la intranet quan les dades siguin suficients; consultar el SIF només si cal per manca de fiabilitat, casos especials o operacions fiscals. No canviar la font autoritativa dels cobraments ni les seves escriptures. [Decisió transversal](../00-control/01-governanca/DEC-INTRA-CONSULTES-PAGAMENTS-WEB-FIRST-2026-11-20-03.md). Implementació actual limitada als avisos en PR #1957 (DRAFT, sense desplegament).

> **20/11/2026 · Correcció de la previsualització d'avisos — WEB-first (DEC-INTRA-AVISOS-WEB-FIRST-2026-11-20-02):** el primer tall de #1957 ja no exigeix factura ni model FULL SIF. La comprovació rutinària utilitza `web_dev.inscripcions.A_PAGAR/PAGAMENT` mitjançant lector SELECT-only, detecta pagament complet, parcial, sense pagament o import zero, i bloqueja casos especials/incoherents. SIF només per a reclamacions formals i conflictes econòmics. **Segueix sense SMTP ni enviaments, flag OFF, proves d'entorn i desplegament pendents.** [Decisió](../00-control/01-governanca/DEC-INTRA-AVISOS-WEB-FIRST-2026-11-20-02.md).

> **HISTÒRIC · SUPERAT PER DEC-INTRA-AVISOS-WEB-FIRST-2026-11-20-02 — 20/11/2026 · Primera proposta SIF-only:** nova pantalla DEV de consulta econòmica per matrícula, alimentada per SIF UC-042 amb projecció FULL i política conservadora (PENDING/COVERED/REVIEW), vinculada al menú original d'`apartats`. El nou AJAX només admet POST, CSRF, sessió i permisos actuals; no restaura els GET històrics que enviaven correus. El flag `INTRA_PENDING_NOTICE_PREVIEW_ENABLED` queda desactivat i cal també el gate SIF. **Implementació parcial en branca, sense SMTP ni recuperació dels altres apartats, proves natives/HTTP/FTP pendents.** [Decisió](../00-control/01-governanca/DEC-INTRA-AVISOS-LECTURA-SIF-2026-11-20-01.md) · [Runbook](../documentacio/07-operacio-i-desplegaments/INTRA-AVISOS-SIF-2026-11-20.md).

> **15/11/2026 · Alertes vermelles i diagnòstic d'errors del gestor d'enllaços:** decisió visual acordada: errors vermells com la resta d'INTRANET-DEV, confirmacions verdes i informació blava. El 503 actual és genèric; el codi candidat diferencia causa INTRA/configuració/comunicació/SIF i retorna una referència segura correlacionada amb el log. No cal canviar rols ni factures. Sense causa real verificada al hosting ni FTP fet. [Decisió](../00-control/01-governanca/DEC-UC006-ALERTES-ERRORS-2026-11-15-01.md) · [Runbook](../documentacio/07-operacio-i-desplegaments/INTRA-DEV-BLOQUEJAR-ENLLAC-2026-11-10.md).

> **15/11/2026 · CSRF d'anul·lació d'enllaços (integrat a `main`):** identificat el rebuig previ a SIF quan la capçalera `X-CSRF-Token` manca o no coincideix amb la sessió. El codi integrat envia també `csrf_token` per JSON i exigeix que **tots** els tokens rebuts coincideixin amb el token de sessió; diagnòstic sense secrets i missatge per recarregar sense reintentar anul·lacions. No s'ha confirmat encara la causa exacta del hosting ni s'ha desplegat. [Decisió d'integració](../00-control/01-governanca/DEC-UC006-INTRA-CSRF-TRANSPORT-2026-11-15-01.md).

> **15/11/2026 · Errors de sessió i accés a INTRA DEV:** component HTML d'error reutilitzable dins del **mateix layout del login d'INTRA DEV** (no WEB/PAY), i codis HTTP preservats; aplicat primer a les dues vistes de Validar descomptes i a l'Històric. Les denegacions no canvien la sessió ni les ACL i els endpoints AJAX continuen intactes. [Decisió](../00-control/01-governanca/DEC-INTRA-ERROR-PAGE-2026-11-15-01.md). Implementat i provat localment; HTTP real, FTP i desplegament pendents.

> **14/11/2026 · Paritat visual de l'anul·lació d'enllaços (UC-006/021):** la correcció de la PR #1742 s'ha conciliat selectivament amb el `main` del 14/11, preservant els canvis nous de validació de descomptes i la safata de notificacions. La pantalla recupera la capçalera `card-blau`, els formularis i els botons habituals de PrisMa, amb CSS exclusiu. Sessió, ACL d'`apartats`, AJAX i SIF inalterats. Proves d'entorn/HTTP i desplegament FTP pendents. [Guia](../documentacio/07-operacio-i-desplegaments/INTRA-DEV-BLOQUEJAR-ENLLAC-2026-11-10.md).

> **Validar descomptes · 13/11/2026:** original conservat i [segona vista funcional, visor privat i disponibilitat actualitzable](../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DESCOMPTES-PREFLIGHT-2026-11-13.md). Mateix circuit, permisos i reintents; avisos per destinatari i diagnòstic privat sense enviaments. Proves locals; hosting, FTP i SMTP real no acreditats.

> **Notificacions · continuació 12/11/2026, PR #1691:** hooks WEB/INTRANET connectats a registre privat i consumidor CLI; feed WEB HTTPS/HMAC, reintents sense duplicats, API amb sessió aïllada, rols revalidats i càrrega de més avisos. [Proves locals, dependències i aplicació pendent](../documentacio/07-operacio-i-desplegaments/INTRA-DEV-NOTIFICACIONS-COMPLECIO-2026-11-12.md). **SUPERADA PARCIALMENT** la nota del 11/11 sobre productors pendents; no implica merge, SMTP, DDL, activació ni desplegament.

> **Notificacions INTRA DEV (11/11/2026, PR #1691 DRAFT):** la safata nova depèn de l'apartat `/notificacions/` (ruta neta, NO `.php`) i dels rols numèrics reals de `apartats.ROLS_VISUALITZAR` / `usuaris.ROLS`; la sincronització manual exigeix `ROLS_EDITAR`. Campana i safata reutilitzen el despatxador i la UI existents. La BD `intra_dev` conté les dues taules, `ORIGEN_UPDATED_AT` i els índexs, però **zero notificacions**; no reimportar DDL. El rol `SUPERADMIN` té zero assignacions normalitzades; s'ha preparat un preflight de rols legacy i una proposta inicial de prova acotada a `Meriem`, sense execució ni concessió automàtica. Correu d'errors actual intacte; productor WEB/INTRANET encara no connectat i SIF sync desactivat. [Decisió](../00-control/01-governanca/DEC-INTRA-NOTIFICACIONS-ROL-RUTA-2026-11-11-01.md) · [Guia](../documentacio/07-operacio-i-desplegaments/INTRA-DEV-NOTIFICACIONS-PREPARACIO-2026-11-11.md). **Sense merge, HTTP real, SMTP, DDL, flags ni deploy.**

> **Validar descomptes · correcció de pantalla 12/11/2026:** restaurades les dues taules originals (recent titulat i descomptes), columnes i SÍ/NO + ENVIA per alumne. L’històric existent passa a **Dades → Històric → Validació de descomptes**, `/dades/historic/validacio-descomptes/`, amb READ propi. **SUPERADA PARCIALMENT** la disposició visual del lliurament #1673. [Decisió](../00-control/01-governanca/DEC-INTRA-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12-02.md) · [proves locals, migració de menú i límits](../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12.md). Hosting i migració real pendents.

> **12/11/2026 · Integració de l'enllaç de Facturació:** codi de la PR #1690 reconciliat amb les noves versions de `main` sense perdre canvis posteriors de Validar descomptes. La nova URL de navegació és `/facturacio/gestio-pagaments/anullar-enllac-pagament/`, i la clau d'ACL segueix essent `apartats.URL='/facturacio-sif-bloquejar-enllac.php'`. FTP, SQL i comprovacions HTTP a DEV continuen sent independents del merge. [Runbook](../documentacio/07-operacio-i-desplegaments/INTRA-DEV-BLOQUEJAR-ENLLAC-2026-11-10.md).

> **Validar descomptes · 12/11/2026:** correcció d’accés amb `apartats` verificada de nou al SIF, pantalla al shell DEV, READ/WRITE separat, cua de novells i workers SMTP/cron preparats. **411 comprovacions locals PASS; hosting/FTP i paritat documental/correus pendents.** [Posada en servei i límits](../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DESCOMPTES-POSADA-EN-SERVEI-2026-11-12.md). Continua la PR #1673; aquesta nota supera els pendents de codi d’autorització i cua de les notes anteriors.

> **UC-006/021 · Anul·lació d'enllaços PAY a INTRA DEV (10/11/2026, candidata PR #1674):** nova entrada de Facturació → Gestió de pagaments a intra_dev.apartats; permisos VIEW+EDIT de la ruta exacta i alta inicial exclusiva SUPERADMIN, gestionables amb «Gestionar accessos». Pàgina integrada al shell DEV, controls històrics de baixa preservats amb gates operatius propis, preflight ID_INSC/IDPAG, HMAC cap al SIF amb comprovació independent de l'ACL sobre intra_dev i guard de revocacions persistent en DEV/TEST. **En branca, SQL no executat i HTTP/BDD/FTP no verificats; NO-GO PRE/PROD.** [Decisió](../00-control/01-governanca/DEC-UC006-INTRA-REVOCACIO-MENU-ACL-2026-11-10-01.md) · [Runbook](../documentacio/07-operacio-i-desplegaments/INTRA-DEV-BLOQUEJAR-ENLLAC-2026-11-10.md).

> **Topologia de la Intranet (conciliada amb #1431 després de #1554):** DEV `https://intranet-dev.prisma.cat/`, PRE `https://intranet-pre.prisma.cat/`, PROD `https://intranet.prisma.cat/`. Cada host té URL a l'arrel; DEV exigeix `intranet/public/` com a DocumentRoot en el codi de control d'accés. PRE ha de verificar el seu propi DocumentRoot i cookies al servidor. No restaurar `/intranet-dev/` ni `/intranet-pre/`. [Decisió](../00-control/01-governanca/DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02.md). Validació HTTP/login i manifest V2 pendents (#1576).

> **UC-007 · DESENVOLUPAMENT COMPLET A MAIN (28/10/2026):** consulta interna i entrada de matrícula F01–F07/AL16–AL18 DEV/TEST integrades per #1395 a `94a80d08f6ea42491c2eeb2452df22e2c1f03a6f`. [Certificació, dependències i límits](../documentacio/04-casos-us/UC-007/2026-10-28-integracio-main.md). **SUPERADA PARCIALMENT PER aquest tancament** la nota de candidata/main pendent següent. Codi comprovat estàticament al merge; proves prèvies no reexecutades. Configuració/hosting i #444/#1376/#696 continuen separats; sense desplegament ni activació.

> **UC-007 · compleció del recorregut de consulta (28/10/2026, candidata #1395):**
> proxy amb ID exacte/envelope lligat a UUID; controller amb MINIMAL coherent,
> selecció vigent i modals sense cursa; entrada de matrícula des de Consulta
> alumne independent d'UC116; PDFs històrics només READY/ARCHIVED.
> [Recorregut, propietaris, matriu, 208 casos nous PASS i límits](../documentacio/04-casos-us/UC-007/2026-10-28-desenvolupament-complet.md).
> `preflight-uc007-invoice-query.php` diagnostica només entorn del procés i
> fitxers locals: 46 dependències del gate, 48 amb UC005, i comprovació separada
> dels dos imports de composició UC049. `safe_to_deploy=false` sempre.
> [Fragment de rutes de referència](uc007-apache-routes.example.conf), sense
> instal·lació ni validació Apache. SUPERATS PARCIALMENT els recomptes/pins i
> pendents de codi UC007 dels talls històrics inferiors. Main pendent
> d'integració; #444/#1376/#696 ajornats; cap merge ni activació.

> **UC-006 · baixa ordinària completada localment (27/10/2026):**
> `alumnes-baixa-sif.php`, JS i dos endpoints canònics; petició conservada,
> economia SIF abans de l'acadèmic, baixa WEB i retirada dels dos campus amb
> recuperació. 184/184 selectius MySQL/SIF, 23/23 HTTP i 5/5 navegador.
> [Contracte, dependències i configuració](../documentacio/04-casos-us/UC-006/16-complecio-implementacio-2026-10-27.md).
> Flag sense activar; hosting i desplegament pendents. F-03/finançament USOC
> conserven els seus circuits i gates.

> **UC130 · Continuació 25/10/2026 en revisió:** confirmació fiscal inicial, pont al consumidor canònic CURS, intents/enllaços i fraccions amb requestId estable; paquet explícit, plantilles privades i preflight. [Dossier 19](../documentacio/04-casos-us/UC-130/19-consum-economic-consentiment-i-enllacos-2026-10-25.md) · [paquet/hosting 18](../documentacio/04-casos-us/UC-130/18-hosting-package-preflight-2026-10-25.md). El consumidor és una dependència en PR acompanyant basada en #976, encara no integrat a main. SUPERADES PARCIALMENT les notes de consumidor sense implementar que segueixen; es conserva l'històric. Proves locals acotades, sense certificació del release PAY complet, hosting ni desplegament.

> **UC130 · checkout selectiu sobre main (26/10/2026):** [consumidor CURS, consentiment, fraccions/replay i launch PAY dins el mateix arbre de fonts](../documentacio/04-casos-us/UC-130/25-checkout-selectiu-main-2026-10-26.md). Preparat/provat localment, desactivat i pendent de validació DEV; no requereix importar tot #1099/#1319.

> **Continuació UC-130 en #1315 DRAFT:** [protocol SIF/WEB concret, adscripció UC107 reprenable, snapshot/outbox econòmic i prova navegador→PHP→MySQL](../documentacio/04-casos-us/UC-130/16-coordinacio-handoffs-uc107-i-http-integrat-2026-10-24.md).
> Protocol global candidat pendent revisió tècnica, inclosos triggers/grants/càrrega. No activat ni desplegat.

> **UC-130 · Pantalla i backend persistents en PR #1315 DRAFT (24/10/2026):**
> entrada `uc130-groups.php`, API JSON, esborranys/versions/pactes, confirmació conjunta
> MySQL, idempotència, bloqueig de primer cobrament i historial.
> [Implementació, instal·lació privada i límits](../documentacio/04-casos-us/UC-130/13-pantalla-i-backend-persistent-2026-10-24.md) ·
> [Matriu GI i proves locals](../documentacio/04-casos-us/UC-130/14-matriu-verificacio-implementacio-2026-10-24.md).
> Fonts INTRA/WEB/SIF reals, no dades sintètiques a la pantalla. Runtime/flags sense activar;
> DDL de hosting sense aplicar. Confirmació 503 si manca el protocol de protecció
> davant cobrament concurrent; snapshot comercial nou pendent de consum econòmic. NO desplegat.

> **UC-116 · Consulta de descomptes i històrics (17/10/2026, PR #1114):** la Consulta alumne presenta el descompte i l'estat registrats al WEB per matrícula; la Validació de descomptes inclou un històric de tipus 5–8, encara sense expedient `UC116_DOC`. Font autoritativa de lectura: `inscripcions`; rols comercials autoritzats segons `usuaris.ROLS` i `rols(ID,ROL)` d'Intranet (Secretaria, Gestió, Facturació), mai nombres inventats. Cap accés a justificants privats ni modificació fiscal. Les categories 5–8 s'han contrastat amb `codi-drive/intranet-actual/Intranet.php`; categoria 8 és violència de gènere (la icona històrica de monoparental era incorrecta). [Dossier i decisions](../documentacio/04-casos-us/UC-116/17-consulta-intranet-i-historic-descomptes-2026-10-17.md). **Codi en branca, proves i verificació ajornades a validació global; sense merge ni desplegament.**

> **UC-106/33c · Control PHP privat integrat (17/10/2026):** PR [#1124](https://github.com/orgmeriemprismacat-del/verifactu/pull/1124) fusionada (`d5ebdc7d5f488fa60d816cbabbca93e0ca8a0946`). El lector de Secretaria i els tres punts Moodle rebutgen fitxers privats resolts per symlink cap al subarbre públic del canal. Preflight read-only CLI publicat i **84/84 PASS PHP offline**, sense proves de BD ni host real. [Dossier UC106/33c](../documentacio/04-casos-us/UC-106/33-symlink-php-privat-i-preflight-secretaria-2026-10-17.md). **SUPERADA PER aquesta nota** la descripció anterior en branca. Es conserva intacta la nota UC-116 d'aquest README. Sense desplegament, NO-GO operatiu.

> **UC-106/33b · Secretaria i PHP compartit privat (17/10/2026):** quatre punts d'entrada UC106 protegits contra symlinks per fitxer dins del DocumentRoot; **84/84 PASS PHP natius offline** (48 preflight + 36 GET/POST amb sentinella de quatre rutes), sense dades o connexions reals. [Dossier UC106/33b](../documentacio/04-casos-us/UC-106/33-symlink-php-privat-i-preflight-secretaria-2026-10-17.md) i [evidència](../documentacio/05-proves-i-evidencies/UC-106/2026-10-17-private-php-targets-secretary-preflight.json). **SUPERADA PARCIALMENT** la nota precedent de proves per executar només per aquesta prova de symlink; segueix NO-GO d'entorn, binding VERIFIED, banc i fiscal. La nota UC116 més recent es conserva íntegra per damunt d'aquest apartat.

> **UC-106/33 · Revisió de symlinks privats i preflight (17/10/2026):** `enllac-pagament-curs.php` resol ara **cada PHP privat** de WEB per descartar symlinks cap a la intranet pública abans de carregar el pont. [Preflight CLI de Secretaria](scripts/uc106-secretary-preflight.php) amb checks exclusivament de fitxers/extensions, sense sessions, secrets ni BD, **no incloure'l en FTP/DocumentRoot públic**; [dossier UC106/33](../documentacio/04-casos-us/UC-106/33-symlink-php-privat-i-preflight-secretaria-2026-10-17.md). Tests PHP de preflight **32 + 16 PASS**, canvi del PHP de ruta pendent de reexecució nativa amb nova fixture; el codi no és host verificat ni desplegat.

> **UC-106/32b · Enllaç de Secretaria integrat (17/10/2026):** PR [#1104](https://github.com/orgmeriemprismacat-del/verifactu/pull/1104) fusionada a main, SHA `620a308eb0c33970d322ab2c30ff8444ca90c6a5`. Autorització de la pàgina `/alumnes/mostrar-alumne/` abans del codi privat WEB, mètode GET abans de la sessió i directori WEB fora del DocumentRoot/symlink públic. [Prova PHP local 116/116 PASS](../documentacio/05-proves-i-evidencies/UC-106/2026-10-17-secretaria-private-link-native.json) · [dossier UC106/32](../documentacio/04-casos-us/UC-106/32-secretaria-auth-private-code-order-2026-10-17.md). **SUPERADA PER aquesta nota** la referència històrica a PR candidata; queda NO-GO de hosting/BD/dades reals, sense desplegament.

> **UC-106/32 · Enllaç segur de Secretaria (17/10/2026, candidat):** el productor `enllac-pagament-curs.php` rebutja mètodes no GET **abans** del PHP de sessió, torna a exigir `LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/')` abans d'incloure el codi privat WEB, i rebutja la ruta de codi WEB sota `intranet/`, també si és un symlink. No s'introdueix cap permís fiscal nou ni es canvia la matrícula/IDPAG. [Dossier UC106/32](../documentacio/04-casos-us/UC-106/32-secretaria-auth-private-code-order-2026-10-17.md) · [prova PHP real 116/116 PASS](../documentacio/05-proves-i-evidencies/UC-106/2026-10-17-secretaria-private-link-native.json). **Pendent validació d'entorn/host i integració de la PR**, sense FTP/flags/DDL/desplegament.

# Intranet principal amb VeriFactu

**Objectiu aprovat (14/10/2026, ratificat 07/12/2026):** `intranet/` ha de contenir **tot el codi de la intranet principal amb VeriFactu integrat**, inclòs el codi conservat sense modificacions. [DEC-INTRANET-CODI-COMPLET-2026-10-14-01](../00-control/01-governanca/DEC-INTRANET-CODI-COMPLET-2026-10-14.md). Les notes de lots d'aquest README són evidències dels seus talls, no una certificació de completitud.

**UC-076 · consumidor específic en branca (26/10/2026, #1316):**
`uc076-registre-subsanacio.php` i l'adaptador POST del mateix nom a
`ajax/alumnes/` consumeixen el contracte real SIF de proposta/aprovació/execució/
consulta. Referències estables i sessió duradora permeten recuperar respostes
perdudes i traspassar una aprovació a l'executor. No genera payloads AEAT ni
classifica altres tractaments. OFF i llistes de permisos/causes buides per
defecte. [Rutes, configuració i límits d'integració](../documentacio/04-casos-us/UC-076/05-consumidor-intranet-2026-10-26.md).
L'enllaç des de la pantalla comuna es manté al seu front propietari; no integrat
a main ni desplegat.

> **UC-106 · HTML canònic integrat al codi (16/10/2026):** `alumnes-mostrar-alumne.php` promogut de `codi-drive/intranet-actual/` (blob `83d6165b3e0fb243e475cbf5663b0dd6cc316e69`) preservant CSRF, sessions i flags de UC042, canvis, baixes, USOC i UC111; nou script `js/uc106-course-payment-navigation.js` al modal amb relectura/autorització al servidor. Vegeu [UC-106/16](../documentacio/04-casos-us/UC-106/16-dues-pantalles-canoniques-2026-10-16.md). **No s'ha fet cutover del monòlit JS**, no s'ha desplegat ni verificat l'entorn. Els recursos històrics absents del checkout parcial s'han de confrontar amb la instal·lació. No confondre amb GO funcional, fiscal ni de permisos.



**UC-001, cercadors i històric (12/10/2026):** [lectors selectius WEB/GESTIO amb política FULL](../documentacio/04-casos-us/UC-001/32-cercadors-i-historic-separat-2026-10-12.md). Tres adapters POST, sense objecte Intranet serialitzat ni escriptures. 128 comprovacions HTTP/MySQL locals, 185 assertions de quatre regressions i10 lints PASS. `ConnexioGestio` exigeix configuració externa i només DEV/TEST; cap fallback cap a WEB o PROD. Resten5/42 dependències i proves del canal complet. Fixture SQL només per a test sintètic. Part del lot ja observada al commit4a828, nous deltes locals per pujada manual; no desplegat.

**UC-001, increment de formulari (12/10/2026):** [adaptador GET restringit, renderer i errors genèrics](../documentacio/04-casos-us/UC-001/30-continuacio-formulari-i-precisio-2026-10-12.md). Sense dispatch Intranet legacy, amb sessió/rol/origen/flags/pins. Canal local 63/63 PASS; 8/39 prerequisits absents, pàgina completa encara bloquejada. Nous canvis locals per revisió i pujada manual; cap activació. La nota següent és la fotografia del lot anterior.

**UC-001, continuació local 12/10/2026:** [dossier de sessió/canal/dependències](../documentacio/04-casos-us/UC-001/24-canal-sessio-i-dependencies-2026-10-12.md). Els connectors mínims de lectura no substitueixen les classes legacy d'escriptura. Els proxies nous només es preparen per DEV/TEST amb flags i pins explícits; PRE/PROD bloquejats. 10/38 dependències de pantalla absents; no és un paquet desplegable. Canvis locals pendents de revisió/publicació manual.

**Decisió actual (11/10/2026):** `motiu_canvi` es manté per traçabilitat del motiu de canvi de curs i es prepara el vincle únic amb `course_change_event` del SIF. `model_calendaris` queda exclosa del nou greenfield. **15 taules** per instal·lació nova; les importacions antigues amb la taula obsoleta poden quedar en **16** i no s'han d'esborrar automàticament. [Auditoria i procediment actual](../documentacio/05-bases-de-dades/AUDITORIA-INTRA-DEV-CURS-TRACABILITAT-I-NORMALITZACIO-2026-10-11.md).


**Model recomanat per INTRANET nova (10/10/2026):** [15 taules greenfield InnoDB/utf8mb4, amb rols/permisos i journal SIF](../documentacio/05-bases-de-dades/ARQUITECTURA-OBJECTIU-WEB-INTRANET-2026-10-10.md). Els scripts de `intranet/database/bootstrap/` segueixen sent una alternativa de reproducció estricta legacy (14 taules MyISAM). **No executar totes dues variants** a `intra_dev`/`intra_pre`. La BD productiva `intranet_prisma` no es modifica.


**Bases de dades INTRANET:** `intra_dev` i `intra_pre` estan comunicades com a buides; els [dos imports structure-only des de `intranet_prisma`](../documentacio/05-bases-de-dades/BOOTSTRAP-WEB-INTRANET-DEV-PRE-2026-10-10.md) creen 14 taules per destí. Cap import s'ha executat als servidors.



> **Bases de dades (confirmació 10/10/2026):** [Noms de les bases de dades i separació d'entorns](../documentacio/05-bases-de-dades/CATALEG-DEV-TEST-PRE-2026-10-10.md). PAY = `sif_dev`/`sif_test`/`sif_pre`/`factures`; WEB = `web_dev`/`web_pre`/`gestio`; INTRANET = `intra_dev`/`intra_pre`/`intranet_prisma`. WEB i INTRANET **no tenen una BD TEST independent confirmada**. La nomenclatura no acredita connexions ni migracions desplegades.

**ESTAT: migració parcial; no és una aplicació completa ni un paquet autoritzat per desplegar.**

La limitació anterior a codi «modificat o nou» queda **SUPERADA PER [DEC-INTRANET-CODI-COMPLET-2026-10-14-01](../00-control/01-governanca/DEC-INTRANET-CODI-COMPLET-2026-10-14.md)**. El destí final inclou codi conservat, adaptat i nou i les dependències revisades necessàries. El traspàs es fa selectivament, contrastant `original/intranet/`, `codi-drive/intranet-actual/` i els canvis vigents de `main`, sense restaurar mutadors fiscals substituïts. `original/` queda immutable; `codi-drive/` continua essent una còpia de comparació, i `sif/` no es trasllada ni es modifica per reorganitzar canals.

## Primer bloc: UC-002 — retirades de dos mutadors GET

Els fitxers següents són `HTTP 410 Gone` autònoms que **no requereixen cap classe, BD, sessió ni include**:

- `ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php`
- `ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php`

Cada fitxer és còpia bit a bit (mateix SHA de blob) del **canvi desenvolupat** a la branca `fix/uc-002-payment-workspace-cutover-2026-10-08` / PR #242. A la còpia de `main` els mateixos noms encara són mutadors legacy per `GET`. **No** s'ha alterat aquella còpia ni l'original.

Els endpoints no substitueixen per si sols el workspace de pagaments; faltaria integrar la pantalla, JS, token CSRF, autorització i contracte SIF, així com confirmar els consumidors dels endpoints antics.

## Bloqueig de cutover identificat (UC-002)

**NO_GO de desplegament** mentre no s'hagi substituït el consumidor `codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js` (referenciat per `alumnes-mostrar-alumne.php`) que fa `GET` als dos endpoints des del modal, amb operacions `save` i `save-send`. També hi ha còpies `.min.js` i `-prova.js` que requereixen delimitació d'ús.

[Traçabilitat exacta de pàgina, funcions i línies](../documentacio/04-casos-us/UC-002/01-consumidors-get-pagaments-2026-10-09.md). No n'hi ha prou amb mostrar 410: cal garantir la substitució del flux i que la notificació legítima no desapareix ni es duplica.

## Prova local reproduïble

```bash
bash intranet/tests/run-uc002-tombstones.sh
```

Fa `php -l` sobre tots dos fitxers i els invoca amb mètodes GET/POST simulats en PHP CLI, comprovant `http_response_code() = 410`, resposta JSON amb `ok=false`, `mutation_performed=false` i ruta del nou workspace. No executa SQL, correus ni pagaments.

**Límit:** una prova CLI no certifica la configuració Apache/nginx, rewrites, permisos, consumidors JS ni funcionalitat E2E amb BD i SIF. No publicar aquests fitxers en un servidor sense planificació del cutover i proves de regressió.

## Referència de procedència i estat

- [Matriu de procedència, SHA, proves i bloquejos](../00-control/03-inventaris/uc002-tombstones-intranet-2026-10-09.md).
- [Auditoria documental UC-002](../documentacio/04-casos-us/UC-002/00-auditoria-baseline-cobrament-2026-10-09.md).
- [PR original de la correcció #242](https://github.com/orgmeriemprismacat-del/verifactu/pull/242).

Aquests fitxers són **IMPLEMENTATS A BRANCA / VALIDATS EN PROVA LOCAL AÏLLADA**. L'estat de producció és **PENDENT**; `main` no acredita el desplegament real. Cap usuari final els hauria d'utilitzar com a prova que ja s'ha retirat la mutació legacy.

## Segon bloc compartit: UC-001 — frontera SIF de factures

S'han incorporat a `intranet/` `LegacyInvoiceMutationAuthorization.php` (PR #281), `SifAuthenticatedActor.php`, `SifInternalApiClient.php` i `SifLegacyInvoiceMutationGuard.php`. Són components compartits i **no tenen encara endpoints migrats que els consumeixin**. Les classes d'actor i client són còpies bit a bit del desenvolupament de `codi-drive/`; el guard nou exigeix contracte de resposta SIF `ok=true` per no permetre una mutació llegada amb una resposta ambigua. **No desplegar aquesta carpeta com una intranet funcional.**

Tests locals acotats:

```bash
bash intranet/tests/run-uc001-boundary.sh
```

**Evidència i límit:** [lot 2 UC-001](../documentacio/04-casos-us/UC-001/05-frontera-compartida-intranet-sif-2026-10-09.md). 36 proves unitàries locals (amb fake de client SIF), sense HTTP, MySQL ni validació del client real; cal executar-les en còpia completa abans d'activar-los. El cutover dels AJAX de factures i dels clients UC-005/007 segueix **NO-GO**.

## Tercer bloc preparatori: UC-001 — CSRF de sessió (encara sense endpoints)

`IntranetMutationCsrf.php` afegeix tokens de 32 bytes per sessió i àmbit amb TTL 7200 s, validació de `POST` i `X-CSRF-Token` i comparació constant-time. `intranet/tests/test-uc001-intranet-mutation-csrf.php`: 16/16 proves CLI PHP 8.4.24 locals, SHA Git del blob nou comprovat. Runner `intranet/tests/run-uc001-boundary.sh` ampliat, però la suite completa i CI del head **no** s'han executat. **Cap endpoint l'utilitza encara**; sense promocionar JS, `original/`, `codi-drive/` o `sif/`. [Traça i gate del lot 4](../documentacio/04-casos-us/UC-001/07-csrf-preparacio-i-integracio-2026-10-09.md). Control de concurrència, sessió/rol i UC-005/007 segueixen pendents. Producció **NO VERIFICAT**; NO-GO de cutover.

## UC-001 · Enduriment posterior del guard SIF (lot 6, 09/10)

`SifLegacyInvoiceMutationGuard` **ja no és un bypass silenciós** quan `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS` no està activada: `assertLegacyMutationAllowed`, `assertLegacyEnrollmentAllowed` i `assertLegacyRelationAllowed` retornen error **503**. Si la protecció està activada però UC-007 no, també 503; si SIF demostra cobertura, 409. És un canvi del **codi preparat**, no dels servidors desplegats. `test-uc001-sif-boundary.php` actualitzat: **28/28 casos locals PHP 8.4.24 amb client stub**, SHA PHP exactes comprovats, sense HTTP ni MySQL. El canvi altera intencionadament la semàntica de la flag 0 per a futurs consumidors: revisar regressions UC-002/005/007 abans de cutover. [Detall, UML i limitacions](../documentacio/04-casos-us/UC-001/09-guard-configuracio-fail-closed-2026-10-09.md).

## UC-001 · Lot 7: resposta de cerca SIF incompleta no autoritza mutació

El guard compartit ara requereix els quatre camps reals `ok`, `results`, `count`, `has_more` després de rebre HTTP 2xx: `count` enter igual al nombre de resultats i `has_more` booleà explícit. La manca de metadades o inconsistències provoca 503; una factura coberta continua en 409. El test `test-uc001-sif-boundary.php` incorpora 10 casos dirigits nous i actualitza les fixtures de cobertura. **Encara no s'ha executat en aquest lot la suite completa ni s'ha desplegat**; la consulta per si sola no fa transaccional el writer llegat. [Dossier 10](../documentacio/04-casos-us/UC-001/10-g013-contracte-resposta-sif-2026-10-09.md).

## UC-001 · Lot 8: retirada preparada dels dos AJAX de factura, sense deploy

`ajax/alumnes/guardarDadesFactura_Factures.php` i `ajax/alumnes/anularFactura_Factures.php` són **noves versions 410** que no inclouen `Intranet.php`, no contacten MySQL/SIF i no executen cap writer. La protecció bloqueja l'operació obsoleta si els fitxers substitueixen les rutes realment; **NO s'han desplegat ni s'ha substituït el consumidor**. Contracte `ok=false`, `error_code=LEGACY_INVOICE_MUTATION_RETIRED`, `action`, `mutation_performed=false`. Tests `bash intranet/tests/run-uc001-legacy-tombstones.sh` amb **6/6 PASS en PHP CLI local** (GET/POST/PUT cadascun), SHA Git comprovats; no HTTP real ni MySQL.

**PROHIBIT DESPLEGAR EL LOT AÏLLAT:** les crides residuals dels JS d'`alumnes-factura.php` i `alumnes-mostrar-alumne.php`, el flux de rectificació UC-005/UC-074 i consultes UC-007 necessiten tall coordinat. El 410 pot impedir accions operatives legítimes si no s'ha habilitat el nou flux. [Dossier/porta d'acceptació](../documentacio/04-casos-us/UC-001/11-tall-endpoints-legacy-http410-2026-10-09.md). Es confirma ara `original/intranet/Intranet.php` existent (blob `1d7ff...`), sense modificar-lo.

## UC-001 · Lot 9: bloqueig verificable dels consumidors JS encara llegats

`intranet/tests/Uc001LegacyConsumerCutoverGate.php` i `check-uc001-consumer-cutover.php` inspeccionen originals, JS desenvolupats, pàgina i dos tombstones del lot 8 sense fer cap mutació. El CLI, executat en un **checkout complet**, retorna JSON (camins/SHA/línies) i exit **2** si observa residus, **3** si està estàticament net però exigeix E2E. No pot retornar exit 0. `test-uc001-consumer-cutover-gate.php` està al runner UC-001: **22/22 PASS locals PHP 8.4.24**, blobs verificats.

Segons blobs Git reals, el JS desenvolupat encara conté la crida a l'endpoint d'anul·lació a :1053, el modal residual a :1029 i un missatge d'èxit antic a :1067. **No promoure el fitxer complet de `codi-drive/`** ni desplegar els tombstones del lot 8 sense adaptar la interfície, provar UC-005/007 i preparar el tractament de factures històriques. [Dossier lot 9](../documentacio/04-casos-us/UC-001/12-consumidors-js-gate-no-go-2026-10-09.md).

## UC-001 · Lot 10: JavaScript de factures staged, encara sense pàgina integrada

`js/alumnes-factura.js` és còpia del candidat `codi-drive/intranet-actual/js/alumnes-factura.js` blob `967395873d063b2b6564c331878c4b9e6a7a02bf` **només amb el modal i POST d'anul·lació llegada eliminats** (bloc de 100 línies). El resultat SHA `38787edc91fa63657fc6f551d97f86b452448188` manté exactament el prefix/sufix i tots els fluxos UC-005/007 existents; no s'ha copiat cap fitxer de `sif/` o dels altres portals. No hi ha `intranet/alumnes-factura.php` migrat que l'invoqui: **no desplegar aquest JS aïlladament**.

`tests/Uc001StagedInvoiceJsAudit.php` i `check-uc001-staged-invoice-js.php` validen la SHA origen, l'única regió retirada, els marcadors de facturació/consulta i el bloqueig de les rutes llegades; sempre NO-GO (exit 2 bloquejos, exit 3 fonts mancants o E2E pendent). Test de fixtures `tests/test-uc001-staged-invoice-js.php`: **25/25 PASS locals PHP 8.4.24**; runner UC-001 ampliat. El navegador, Node per a tot el JS, la pàgina, UC-005/007, MySQL i preproducció encara no estan verificats. [Dossier lot 10](../documentacio/04-casos-us/UC-001/13-js-staging-sense-anullacio-legacy-2026-10-10.md).

## UC-001 · Lot 11: pàgina de factures amb preflight de seguretat, encara NO-GO

`alumnes-factura.php` està preparada però **retorna per defecte HTTP 503 JSON** sense consultar sessió ni mostrar la pantalla o un token. `Uc001InvoicePageCutoverGate.php` exigeix *simultàniament* `SIF_UC001_INVOICE_PAGE_ENABLED=1`, `SIF_UC007_QUERY_ENABLED=1`, `SIF_UC005_RECTIFICATION_UI_ENABLED=1` i `SIF_UC001_APPROVED_JS_BLOB=38787edc91fa63657fc6f551d97f86b452448188`; també requereix 26 fitxers no buits i verifica SHA Git del JS staged i dels dos mutadors 410. Cap flag ni path es configura aquí o a producció.

Quan les dependències siguin presents, la pàgina encara haurà de passar `LegacyInvoiceReadContext::open` (sessió + autorització de lectura) i `SifRectificationAccess::resolve` (rol UC-005 d'edició) abans d'obtenir un CSRF; les fallades retornen 401/403/503 sense filtrar dades internes. **Això és codi preparatori, no una autorització per activar el flag.** Falten 9 endpoints AJAX de consulta/rectificació/document al directori `intranet/ajax/alumnes/`, més dependències compartides de UC-005/007; no copiar-les sense coordinació.

Proves: `php intranet/tests/test-uc001-invoice-page-cutover.php` (fixtures temporals), `bash intranet/tests/run-uc001-invoice-page-disabled.sh` (GET/POST/PUT 503), `php intranet/tests/check-uc001-invoice-page-cutover.php` (JSON release gate **exit 2 o 3, mai 0**). El smoke equivalent sobre codi byte-idèntic PHP 8.4.24 ha passat **3/3**, lint d'ambdós PASS; fixture complet, HTTP real, navegador, MySQL, SIF i PREPROD pendents. [Dossier lot 11](../documentacio/04-casos-us/UC-001/14-pagina-cutover-fail-closed-2026-10-10.md).

## UC-001 · Lot 12: consulta per a lectors i control separat de UC-005

L'edició/rectificació no és una condició per consultar la pàgina: amb preflight complet i `LegacyInvoiceReadContext::open` autoritzat, un **403 únicament d'edició UC-005** es converteix en mode lectura (`enabled=false`, CSRF buit). `Uc001InvoicePageActorMode.php` genera CSRF només quan UC-005 valida l'actor; 401/5xx i errors imprevistos continuen fail-closed. La pàgina **revalida lectura UC-007 després de refrescar rols**. Quan el gate passa, només GET és permès: POST/PUT/HEAD retornen 405 sense sessió ni token.

Nou gate de **27 dependències**, inclòs el helper lector, sense activar cap flag. Prova de política PHP local amb fitxers byte-idèntics a GitHub: **21/21 PASS**. Test nou de runtime simulat amb còpia de la pàgina i stubs **escrit però pendent d'execució completa**; cap MySQL/SIF/HTTP servidor/PREPROD. [Dossier lot 12](../documentacio/04-casos-us/UC-001/16-rol-lector-vs-editor-i-get-only-2026-10-10.md). **No desplegar encara**.

## UC-001 · Lot 13: flags de consulta UC-007 independents de la rectificació UC-005

La pàgina staged necessita `SIF_UC001_INVOICE_PAGE_ENABLED=1` i `SIF_UC007_QUERY_ENABLED=1` per consultar. **No** necessita `SIF_UC005_RECTIFICATION_UI_ENABLED=1`: absent/buit/0 significa lectura, sense exigir el servei ni l'endpoint UC-005 (preflight de **25** fitxers, pins del JS i dos 410 inclosos). Només `SIF_UC005_RECTIFICATION_UI_ENABLED=1` habilita comprovar l'accés secundari d'edició i augmenta el preflight a **27** fitxers. Valors ambigus del flag (true, yes, ON, 1 amb espais) es rebutgen per evitar desalineament amb el proxy UC-005. Amb flag 0, la pàgina **no fa include** de `SifRectificationAccess.php` ni demana CSRF, encara que l'operador tingui rol d'edició.

Continua `safe_to_deploy=false`: en l'arbre disponible queden **16 dependències absents de lectura**, no executades ni promovudes; cap flag s'ha activat. Els tests de preflight i runtime mock s'han ampliat per comprovar 25/27 dependències, flags invàlids i UC-005 absent. [Dossier lot 13](../documentacio/04-casos-us/UC-001/16-flags-uc007-uc005-independent-2026-10-10.md). Ni els tests estàtics ni el merge de preparació equivalen a un GO de PREPROD/PROD.

## UC-001 · Lot 14: recursos de navegador ara formen part del preflight

El gate d'entrada `Uc001InvoicePageCutoverGate.php` verifica, a més dels controladors fiscals, **`ajax/mostrarMain.php`, `js/general.js` i sis CSS locals** que la pàgina carrega efectivament. Sense algun d'aquests recursos es bloqueja el rendering amb el mateix 503 fail-closed; no es carreguen HTML/CSRF. Recompte revisat: **33 prerequisits en mode només consulta, 35 amb UC-005**. Al `main` inspeccionat del lot hi ha **24 absents** en mode consulta (9 presents), incloent-hi els 8 nous; no canvia cap flag ni endpoint de consulta.

`tests/test-uc001-page-browser-assets.php` comprova el contracte entre les referències de pàgina/JS i la llista del gate, més comportament de fitxers absents/buits; incorporat al runner. **35/35 PASS locals amb PHP 8.4.24**, gate i test byte-idèntics a la branca, amb JS d'assaig reduït i marcador del JS real contrastat a GitHub. No equival a E2E ni a un checkout complet. [Dossier lot 14](../documentacio/04-casos-us/UC-001/16-gate-assets-navegador-2026-10-10.md). **NO-GO, no activar**.

## UC-001 · Lot 16: pin de versió i aprovació per a la frontera de sessió

El preflight de `alumnes-factura.php` NO accepta simplement una còpia no buida de `inc/comprovarSessio.php` o `LegacyInvoiceReadContext.php`: requereix **dos valors de SHA Git blob revisats explícitament** a `SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB` i `SIF_UC001_APPROVED_READ_CONTEXT_BLOB`. Sense els dos valors, amb format incorrecte o quan els bytes instal·lats no coincideixen: `NO_GO_INCOMPLETE_PAGE` / HTTP 503 i `safe_to_deploy=false`. No s'ha configurat cap pin operatiu ni es considera aprovada la PR draft #409/#417 d'UC-007. Aquest pin detecta canvis de versió però **no demostra la seguretat del codi, autenticació criptogràfica o l'autorització real**; Git SHA-1 no és una prova criptogràfica de confiança davant actors adversaris.

`tests/test-uc001-session-approval-pins.php` conté **28 comprovacions PHP reals, totes PASS** en PHP 8.4.24 local amb gate i test exactament byte-idèntics als fitxers GitHub; el runner UC-001 l'executa. El test ampliat de preflight també comprova aprovar/denegar els dos components amb fixtures, però no s'ha executat íntegrament sobre checkout real. Encara faltaven 24 dependències en mode lector al lot 14; no s'han promogut els endpoints UC-007/005. [Dossier lot 16](../documentacio/04-casos-us/UC-001/18-pins-sessio-context-read-2026-10-10.md). **NO-GO.**

## UC-008 · Candidata sobre main amb entrades desactivades

La consolidació de #315 conserva client signat sense redireccions, token de launch, pàgina, dos AJAX, CSS/JS i proves. `SifIncidentPanelRuntimeGate` retorna **503 abans de carregar sessió** amb flag absent/0 o fora de DEV; flag exacta 1 i bootstrap present són requisits tècnics, no aprovació per activar. **Preparació desactivada; NO-GO d'activació/desplegament**. Lint de 7 PHP i runner aïllat: 44 PASS / 0 FAIL en PHP 8.3.6; blobs comprovats. JavaScript syntax passa; sessió/HTTP/E2E pendents. [Procedència, gate i bloquejos](../00-control/04-auditories/2026-10-12-pr-315-overlay-disabled.md).


## UC-029 — alta de saldo monetari i revisió manual (27/10/2026)

`saldos-crear.php`, enllaçada des de `factura-tractament.php` quan el canal està
habilitat, ofereix previsualització, confirmació, recuperació i revisió de saldos
antics. Reutilitza sessió/permisos de factura i afegeix CSRF de finalitat pròpia;
`ajax/alumnes/sifCrearSaldo.php` firma el contracte SIF fix amb actor/rol servidor.
[Contracte, límits i evidències](../documentacio/04-casos-us/UC-029/README.md).
Manifest de fonts/dependències: `config/credit-creation-deployment.json`.
Configuració inerta: `config/credit-creation.runtime.example.ini`; UI/API OFF.
No s’ha desplegat ni activat. Les proves de navegador no substitueixen la
verificació de la sessió corporativa real, les evidències comptables ni DEV/PRE.
