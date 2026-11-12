# Auditoria de paritat · Validar descomptes · INTRA-DEV

> **Actualització 12/11/2026 — SUPERADA PARCIALMENT PER** `DEC-INTRA-DESCOMPTES-OPERATIU-DEV-2026-11-12-01`: el contracte independent d’apartats al SIF, la cua novella, la integració visual i el bootstrap SMTP/cron estan implementats i provats localment (411 comprovacions). Es conserva el diagnòstic històric següent. El visor privat de titulacions, la paritat completa dels correus i l’enllaç UC020b continuen pendents; no s’acredita desplegament. Vegeu el procediment `INTRA-DEV-DESCOMPTES-POSADA-EN-SERVEI-2026-11-12.md` i l’estat real de la PR #1673.

**Data:** 10/11/2026. **Estat:** REVISIÓ DE CODI, no E2E. **Decisió de rols:** [DEC-INTRA-DESCOMPTES-APARTATS-2026-11-10-01](../../00-control/01-governanca/DEC-INTRA-DESCOMPTES-APARTATS-2026-11-10-01.md).
**Pantalla:** `https://intranet-dev.prisma.cat/alumnes/validar-descomptes/`; repositori `orgmeriemprismacat-del/verifactu`; PR #1673.

## 1. Contracte real de l'original

S'han comparat `original/intranet/Intranet.php` (mètodes `mostrarPage` cap a ~1401 i `sendMsgValidatCurosDescomptes` ~15548–16117), `original/intranet/js/alumnes-validar-descomptes.js`, les dues passarel·les AJAX de l'original, `codi-drive/intranet-actual/Intranet.php` i les implementacions canòniques `intranet/app` / `sif`.

El monòlit original dibuixava **dues cues** dins de la mateixa pantalla: a) *Validar recent titulat* (JASOM/professor novell); b) *Validar descomptes* (USOC `TIPUS_DESC=4` i justificants `5,6,7,8`) amb nom, cognoms, document, correu, decisió Sí/No i «ENVIA». El descompte es mantenia en espera amb `VALID_DESC=0`. La revisió aprovava o denegava, actualitzava `VALID_DESC`, podia reajustar `TIPUS_DESC` i `A_PAGAR` (denegació amb fallback a Alumne PrisMa, si realment acreditat), preparava un enllaç de pagament a partir de `IDPAG`, i enviava correu a **l'alumne i Secretaria**. La funció antiga escrivia a WEB i enviava SMTP directament dins del mateix mètode, sense garantia de reintent recuperable.

L'enllaç legacy era `https://www.prisma.cat/pagament/<hash IDPAG AES-CBC/HMAC>`. El text d'opcions de pagament venia de `Template::getTemplate_Inscripcions_Pagaments_MissatgeTextManeresPagar()`, amb camp `[URL_PAGAMENT]`; el correu incloïa curs/edició, dates, import/condicions de fraccionament, dades de matrícula, avisos i reconeixement. El mètode original consultat dirigeix la còpia a `resguard.secretaria@formacio.prisma.cat`. **No transferir literalment** aquests enllaços ni enviar les dades sensibles en un mail nou sense revisar la necessitat.

L'original creava enllaços a documents sota `https://www.prisma.cat/ajax/carnets/...-DNI` i `/ajax/resguards/...-DNI`: **patró rebutjat per privacitat**. No restaurar rutes públiques deduïbles ni tractar un document com a acreditat pel nom del fitxer.

## 2. Situació de la implementació nova

| Aspecte | Estat de codi i diferència respecte de l'original |
|---|---|
| Menú i ruta | `IntranetDevHome.php`, `ajax/menu.php`, `public/.htaccess` i `IntranetPublicBoundary` connecten `/alumnes/validar-descomptes/`; icona corregida a `fact_check`; l'entrada és una pàgina pròpia no el `mostrarMain` antic |
| Rols intranet | En PR #1673, `IntranetDiscountSectionAccess` revalida sessió i llegeix `apartats.ROLS_VISUALITZAR` o `ROLS_EDITAR`; els adaptadors separen accions READ/WRITE. Les llistes addicionals de rols INTRA estan descartades |
| Cua USOC UC019 | `app/pages/alumnes-validar-descomptes.php`, `public/js/uc019-secretaria.js` i `app/ajax/alumnes/sendMsgValidatCurosDescomptes.php` ofereixen consulta i decisió idempotent via SIF. Cal cutover DEV i rols SIF alineats |
| URL després de decidir USOC | `sif/src/Service/UsocSecretaryPaymentAccessService.php` pot emetre `https://pay-dev.prisma.cat/pagament/{token privat PAY}` **després d'un commit** i verificant `IDPAG`, matrícula, tarifa i journal; caduca a 24 h. El format exacte del token depèn de `UsocPaymentHandoffToken::issue()` carregat des de `SIF_PAY_WEB_ROOT` privat, que no està verificat en aquest checkout; no pressuposar-ne el prefix. El POST de decisió no lliura l'URL ni crea pagament; `payment-access` és una acció posterior |
| Correu USOC | `UsocSecretaryNotificationService/Plan` encola avís idempotent a **ALUMNE**, `payment_link_status=PENDING_SECURE_HANDOFF`. Existeix `sif/scripts/process-usoc-secretary-notifications.php`: **dry-run per defecte**, envia només amb `--send` + flag SMTP DEV i adreça QA configurada; genera el token a l'últim moment i inclou l'enllaç al correu de proves. **No** implementa encara l'enviament original complet a alumne real i còpia a Secretaria |
| Justificants 5–8 UC020b | `validar-descomptes-sensibles.php` permet expedient, hash, revisió manual, resolució, projecció de preu a WEB i notificació posterior; no fa cap cobrament automàtic. SIF exigeix grant individual per expedient i prova en custòdia |
| URL de pagament UC020b | `SensitiveDiscountNeutralNotificationPlan` consigna `payment_link_status=NOT_PROVIDED`. No és paritat amb l'original: queda pendent un productor segur de PAY, sense saltar les barreres de document `READY`, tarifa/IDPAG i fiscalitat |
| Correu UC020b | `SensitiveDiscountNeutralNotificationPlan` + `DiscountEvidenceNoticeContent` preparen una notificació neutra a **ALUMNE**, sense causa sensible ni enllaç de pagament. No és el correu original a alumne+Secretaria |
| Històric UC116 | `UC116DiscountSummaryReader` consulta metadades WEB, també antigues; no certifica la validesa del document ni habilita cobrar |
| Recent titulat UC111 | Hi ha adaptador `sendMsgValidatProfessorNovell.php` amb preclaim SIF+WEB+outbox i dos destinataris `NOVICE_DECISION_*_ALUMNE/SECRETARIA`, però el tauler nou no ofereix encara la cua ni els botons. Dos flags de cutover deixen el codi desactivat |
| Estètica | Pantalla canònica nova minimalista amb CSS inline: no reprodueix les dues targetes, llegendes, files, modal, colors i botons de l'original. Mantenir coherència amb el nou shell sense recuperar el carregador `mostrarMain.php` |

## 3. Com ha de funcionar l'objectiu de paritat

`apartats.ROLS_VISUALITZAR` → llistes autoritzades → comprovar matrícula WEB i evidència SIF → operador amb `ROLS_EDITAR` tria decisió → enregistrament idempotent amb `request_id` → validació SIF i projecció comercial WEB → identificació segura de `IDPAG` i preu aprovat → enllaç PAY del **mateix entorn**, no una URL inventada ni token antic → cues de correu amb plantilles PrisMa i destinataris alumne/Secretaria verificats → estat independent `PENDING/SENT/FAILED` i recuperació segura.

- Els controls tècnics d'autenticació, CSRF, HMAC, prova de hash, locks, idempotència, separació DEV/PROD, custòdia privada i grants SIF **són obligatoris** encara que els rols de la pantalla vinguin només d'`apartats`.
- No generar ni comunicar un enllaç abans de confirmar document i tarifa; no generar factura en el pas de validació. L'emissió, cobrament Redsys i PDF/AEAT segueixen el circuit SIF independent.
- No reproduir en correus la categoria personal sensible (especialment tipus 5 i 8) si no és estrictament necessària; utilitzar plantilla neutra i dades mínimes, conservar el contingut útil del correu original de curs i pagament.
- Si la decisió SIF s'ha confirmat però falla l'enllaç o el correu, mantenir `COMMITTED + PENDING_NOTIFICATION` i reintentar el **mateix** identificador; no tornar a aprovar/reemetre.

## 4. Bloquejos verificables abans del GO funcional

1. **SIF i rols:** la intranet passa a `apartats`, però `sif/public/api/usoc/manage.php`, `sif/config/discount-evidence.php` i altres serveis encara apliquen `manage_roles`/`roles_by_action` per separat. Sense un contracte de delegació HMAC auditable des d'INTRA, el SIF pot denegar persones autoritzades a `apartats`; no eliminar els grants per expedient.
2. **Cues:** reconstruir les dues cues originals com a components del nou shell (incloent UC111), amb una lectura WEB/SIF que no reveli documents a altres rols.
3. **Tarifes i enllaços:** validar la denegació amb tarifa real Alumne PrisMa/ordinària, fraccionat, ja pagat, descompte acumulat, IDPAG, mateix entorn PAY i inhibició de cobrament prematur. Reutilitzar el productor privat de token, no la criptografia legacy.
4. **Correus:** aplicar plantilles PrisMa i paritat semàntica amb l'original; una notificació a alumne més còpia de Secretaria quan pertoqui; verificar routing DEV redirigit, còpia, deduplicació, retry i estat SMTP vs entrega.
5. **Proves:** regressions PHP del rol de lectura/escriptura, JS navegador, URL/token que obre exactament una matrícula, resolució de preu, HMAC USOC/documental, SIF grants, outbox i confirmació visible. Sense MySQL8/host ni enviament real verificats en aquesta PR.

## 5. Evidència i límit

S'han inspeccionat els fitxers canònics i `original` a GitHub. Els tests que es modifiquen a PR #1673 són **estàtics/offline**, i encara no s'ha executat el conjunt real de PHP, MySQL, HTTP navegador, PAY-DEV, SIF, SMTP ni Comvive. No hi ha hagut FTP, SQL sobre `intra_dev`, correu ni pagament efectiu. **NO-GO funcional** fins als punts anteriors.

