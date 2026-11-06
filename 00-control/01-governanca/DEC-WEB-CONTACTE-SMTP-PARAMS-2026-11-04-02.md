# DEC-WEB-CONTACTE-SMTP-PARAMS-2026-11-04-02 — SMTP autenticat des de params

**Data d'aprovació:** 2026-11-04  
**Estat:** ACORDADA expressament per la responsable («authNoReplyFormacio», després «fes»).  
**Àmbit:** exclusivament els dos correus del formulari públic `/contacte` a WEB-DEV.

## Decisió i origen

La responsable demana migrar l'enviament de Contacte, que fins ara utilitzava `Mail.php` / `mb_send_mail()`, a l'SMTP compartit `MailSMTPComvive` (PHPMailer), i confirma el nom del paràmetre d'autenticació **`authNoReplyFormacio`**. No s'han facilitat credencials ni s'han de versionar.

La lectura es fa únicament a la taula `params` de la BD WEB, per `TIPUS = 'authNoReplyFormacio'`, dins de la vigència `DATAI/DATAF`. El valor segueix el format legacy WEB `username|password|display-name`; es comprova que hi hagi una única fila activa i un valor vàlid abans del primer enviament. Una dada absent, duplicada o incorrecta bloqueja l'operació. No utilitzar `WEB_SMTP_USERNAME` o `WEB_SMTP_PASSWORD` ni un emissor genèric.

## Correus preservats

| Missatge | From | Reply-To lògic | To lògic |
|---|---|---|---|
| Confirmació al visitant | `no-reply@formacio.prisma.cat` | `secretaria@prisma.cat` | visitant |
| Avís intern a Secretaria | `no-reply@formacio.prisma.cat` | visitant | `secretaria@prisma.cat` |

**Aclariment exprés de la responsable (04/11/2026):** `authNoReplyFormacio` autentica el compte SMTP `no-reply@formacio.prisma.cat` i aquest és **el From de TOTS DOS missatges**. `secretaria@prisma.cat` és el destinatari de l'avís intern i el Reply-To de la confirmació; **no** es fa servir com a From, ni cal autorització `send-as` per a Secretaria. Es preserven els destinataris, les respostes i els continguts separats. El requisit anterior de send-as queda **SUPERAT** per aquest aclariment.

El nom del paràmetre ha estat confirmat, però encara no s'ha verificat que la fila activa existeixi realment a WEB-DEV ni s'han llegit les seves credencials; el lector està preparat per fer-ho en executar el formulari amb el mode apropiat.

El cos manté el tiquet de `Mail::addMissatgeTiquet()` (introducció, requadre, missatge i epíleg), el text de resposta 24–48 hores, l'escapat HTML de dades, i la signatura PrisMa que ja adjunta `MailSMTPComvive`. No alterar POST AJAX, CSRF, honeypot, rate limit, rutes o CSS.

## Modes i seguretat

- `mock`: sense consulta a params ni cap intent SMTP; no comunica èxit d'enviament.
- `redirect`: exigeix un `WEB_DEV_SMTP_TEST_RECIPIENT` correcte **abans** de llegir credencials. El transport canònic substitueix tots dos `To` i tots dos `Reply-To` per QA, etiqueta l'assumpte i identifica el destinatari previst al cos. No enviar a destinataris originals.
- `sink`: transport SMTP canònic a `127.0.0.1:1025`, sense autenticació ni host extern. Activar-lo només si existeix un capturador SMTP local verificat.
- `SIF_ENV=development`, host exacte `web-dev.prisma.cat` i `WEB_CONTACT_FORM_ENABLED=1` segueixen sent obligatoris. PRE/PROD deshabilitats.
- Els dos enviaments no són atòmics: si el segon falla, no reintentar automàticament el primer. Error genèric al navegador, sense credencials a logs ni a resposta.

## Canvis i proves

- `web/app/inc/PublicContactSubmission.php`: composició de dos tiquets amb SMTP i gate DEV.
- `web/app/inc/PublicContactSmtpCredentials.php`: lectura preparada, acotada i sense secrets hardcoded.
- `sif/config/pay-domain-deployment.json`: inclou el nou lector privat al manifest WEB.
- Proves sense BD ni SMTP real: `public_contact_mail_identity_no_db.php`, `public_contact_smtp_transport_no_db.php`, `public_contact_submission_no_db.php`, i gate `public_contact_recovery_static_no_db.cjs`.
- Pendents: proves nadiues completes de checkout, consulta real `params` a WEB-DEV, lliurament només a QA, autenticació SMTP, HTML real, configuració DNS SPF/DKIM/DMARC, FTP i comprovació funcional.

**SUPERADA PARCIALMENT:** `DEC-WEB-CONTACTE-MAIL-NATIU-2026-11-03-02` en el transport, el mode sink i la lectura de credencials. **VIGENT:** identitats To/Reply-To per missatge i From SMTP compartit, `DEC-WEB-CONTACTE-FROM-FORMACIO-2026-11-04-01`, AJAX POST/CSRF i prohibició d'enviaments a destinataris reals des de DEV.

**Lliurament:** DOCUMENTAT i IMPLEMENTAT en branca; PROVAT només en les comprovacions que s'executin efectivament; VERIFICAT EN HOSTING NO; DESPLEGAT NO. No activar SMTP real a PRE/PROD.
