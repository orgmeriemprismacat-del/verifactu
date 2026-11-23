> **Correcció de seguretat 23/11/2026 (candidata, NO-GO):** una clau d'idempotència de l'avís és estable per matrícula/edició i **no inclou el correu** per impedir intents duplicats després de canviar-lo. Per això el worker ha de transmetre a l'adaptador SMTP, a més de la clau, el `RECIPIENT_SHA256` immutable de l'outbox; `IntranetPendingNoticeQaEnvelope` ho torna a comprovar abans de compondre els headers. El transport falla tancat davant de canvi de destinatari, saldo pendent, revisió o intents previs. El text original de l'avís i de la còpia és el mateix; els destinataris i Reply-To de l'SMTP real només es descriuen a la QA i els headers QA no poden contenir-los. El compte SMTP de Secretaria exacte queda pendent de verificar a Comvive; **no confondre amb resguard.secretaria@prisma.cat**. **28/28 proves PHP nadiues PASS** sobre blobs SHA exactes (envelope `fb679fda4c4d0748f96125682118ac0c33523843`, policy `b4fc9083aefddacfe092934a3e9a6664c3e5e0b0`, test `161d54871d967d6844f26e2d2271670dbc7f50cc`). No s'ha fet SMTP ni desplegament.

> **Actualització operativa 22/11/2026:** introduït `intranet/scripts/qa-pending-course-notice-check.php`, entrada PHP CLI sense arguments per als panells Cron que només accepten una ruta. Comparteix `IntranetPendingNoticeQaPreflight` amb `--check`, ambdós flags d'enviament OFF i sense cap mètode de reclamar/enviar. **15/15 proves PHP 8.4 natives PASS** del format del resultat, amb arxius exactes de GitHub. Continua NO-GO de Cron/BD/SMTP, pendent verificació real de Comvive.

> **Revisió tècnica 22/11/2026:** `--check` **no necessita activar cap flag d'enviament**: només inspecciona configuració privada, PHP/PHPMailer i esquema/contadors de la cua a `intra_dev`. `--once` continua amb els dos flags obligatoris i accés CLI DEV. El nou `IntranetPendingNoticeOutboxSchemaGuard` fa fallar tancats els camps i els índexs d'idempotència incompatibles abans de preparar o enviar. **18/18 proves PHP nadiues PASS**, SHA de codi/test comprovats; no s'han executat BD/MySQL ni SMTP. Cal validació DBA dels triggers (la consulta amb credencials restringides no és prova absoluta d'absència).

> **Ampliació tècnica 21/11/2026 (sense canviar l'estat NO-GO):** afegit `--check` al worker QA per a un preflight `SELECT` només, amb comptadors, abans de fer `--once` des d'una execució PHP CLI puntual del Cron de Comvive; `--check` no reclama cap registre ni envia SMTP. La cua QA prioritza un resguard de Secretaria pendent abans de reclamar la matrícula següent. `php -l` correcte contra el blob exacte del script. Ni cron ni flags habilitats.

> **Evidència posterior a la proposta, 20/11/2026:** executades **22/22 comprovacions PHP 8.4** de política QA, flags de lliurament i coherència de matrícula/recipient/pagament, amb SHA GitHub comprovats amb `git hash-object`. Això no valida la BD, les connexions SMTP ni Comvive. El DDL i els dos flags segueixen sense activar.

# DEC-INTRA-AVISOS-WORKER-QA-2026-11-20-05

**Data:** 20/11/2026.
**Estat:** PROPOSTA TÈCNICA IMPLEMENTADA NOMÉS A LA BRANCA PR #1957. **NO-GO de fusió, activació, cron i enviament.**
**Relació:** complement operatiu de [DEC-INTRA-AVISOS-CUA-INDIVIDUAL-2026-11-20-04](DEC-INTRA-AVISOS-CUA-INDIVIDUAL-2026-11-20-04.md), sense canviar el criteri WEB-first aprovat.

## Objectiu

Poder provar el recorregut SMTP de l'avís individual i el seu resguard de Secretaria amb un **únic destinatari real QA controlat** en DEV, sense afirmar que s'ha notificat cap alumne ni tocar el flag WEB.

## Proposta de QA

1. Només s'executa des del **CLI** i `SIF_ENV=development`. Requereix dos flags separats `INTRA_PENDING_NOTICE_QUEUE_ENABLED=1` (preparació) i `INTRA_PENDING_NOTICE_SMTP_QA_ENABLED=1` (worker). **Tots OFF** per defecte.
2. Única crida manual `php intranet/scripts/qa-pending-course-notice-worker.php --once`. Processa com a màxim **un destinatari QA per execució**. No hi ha cron configurat.
3. El worker utilitza un compte MySQL **independent** amb `SELECT,UPDATE` sobre `intra_dev.intra_pending_course_notice_outbox`. Ni el compte de preparació `SELECT,INSERT`, ni lectors WEB/INTRA, ni permisos SIF s'han d'utilitzar.
4. Abans de reclamar un registre, valida la configuració SMTP QA i l'existència de la llibreria PHPMailer privada. La reclamació `FOR UPDATE` canvia `QUEUED → CLAIMED` (alumne) o `QA_QUEUED → QA_CLAIMED` (resguard), incrementant el comptador a 1 i fent COMMIT **abans** de l'SMTP.
5. Després de reclamar, rellegeix les dades actuals del WEB de la matrícula. Exigeix curs/edició/ID/recipient (hash) iguals a la intenció, avís acadèmic encara vigent, i estat econòmic `COVERED` que **no** necessita afegir instruccions de pagament. Qualsevol canvi es reté amb `REVIEW`. Els casos `HOLD_PAYMENT_LINK` no es poden enviar.
6. Transport PHPMailer privat: només una crida `addAddress()` amb `INTRA_PENDING_NOTICE_SMTP_QA_TO`, prohibit si coincideix amb el destinatari original de la matrícula o `resguard.secretaria@prisma.cat`. No hi ha CC/BCC. Banner `SIMULACIÓ DEV` i indicació del destinatari que hauria rebut el missatge. La contrasenya i el compte SMTP provenen exclusivament de configuració privada, mai del navegador.
7. Després d'una acceptació SMTP QA real, el registre passa a **`QA_SENT`**, mai `SENT`. Això habilita exclusivament el resguard de QA (`QA_QUEUED`), que segueix un altre `CLAIM` i un altre comprovant `QA_SENT` amb la mateixa bústia de proves. **Cap acceptació QA autoritza l'UPDATE WEB `correu_pendent_inici=1`.**
8. Timeout, error SMTP o caiguda entre `CLAIM` i `ACK` → `REVIEW` o queda `CLAIMED`, sense reintents automàtics. Un Message-ID estable només ajuda a conciliar manualment; SMTP no promet deduplicació.

## Artefactes de la fase

- `IntranetPendingNoticeQaDeliveryPolicy`, `IntranetPendingNoticeQaWorkerConnection`, `IntranetPendingNoticeQaOutboxRepository`, `IntranetPendingNoticeQaMailTransport`, `IntranetPendingNoticeQaWorker`.
- `intranet/scripts/qa-pending-course-notice-worker.php` (**CLI --once**, no cron).
- Migració original de la cua candidata amb estats QA diferenciats `QA_SENT/QA_QUEUED/QA_CLAIMED`. **No executada**: cal que el DBA revisi aquests estats abans de qualsevol aplicació.
- Proves pures i de configuració: `intra-pending-notice-qa-delivery-no-db.php`, `intra-pending-notice-qa-smtp-settings-no-db.php`, `intra-pending-notice-qa-worker-connection-no-db.php`. Sense MySQL/SMTP.

## Fora de l'abast i estats reals

- **No hi ha enviament real a alumnes ni a Secretaria; no hi ha cron, activació o DDL executat.**
- L'enllaç individual UC-106, el bloqueig de pagadors especials, el flag `correu_pendent_inici` postacceptació real i el circuit general de tutors/editions queden pendents.
- Aquesta proposta **no autoritza** habilitar un SMTP real a PROD; això exigeix la seva pròpia revisió funcional, permisos, traçabilitat i QA en PRE.
- DOCUMENTAT i IMPLEMENTAT en branca. PROVES PHP/HTTP/DB/SMTP reals i DESPLEGAMENT: **PENDENTS**.
