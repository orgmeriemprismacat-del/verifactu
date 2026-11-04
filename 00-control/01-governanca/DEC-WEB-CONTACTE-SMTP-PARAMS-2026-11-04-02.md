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
| Avís intern a Secretaria | `secretaria@prisma.cat` | visitant | `secretaria@prisma.cat` |

Els dos missatges es transmeten amb l'únic compte SMTP confirmat, sense assumir que el servidor Comvive hagi concedit l'autorització **send-as** de `secretaria@prisma.cat`. Aquesta autorització s'ha de verificar amb la bústia de QA abans de l'activació efectiva; si no és permesa, cal una decisió explícita sobre el compte SMTP de Secretaria o l'emissor de l'avís intern. No canviar les identitats silenciosament.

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
- Pendents: proves nadiues completes de checkout, consulta real `params` a WEB-DEV, lliurament només a QA, send-as del segon remitent, HTML real, configuració DNS SPF/DKIM/DMARC, FTP i comprovació funcional.

**SUPERADA PARCIALMENT:** `DEC-WEB-CONTACTE-MAIL-NATIU-2026-11-03-02` en el transport, el mode sink i la lectura de credencials. **VIGENT:** separat per missatge, `DEC-WEB-CONTACTE-FROM-FORMACIO-2026-11-04-01`, AJAX POST/CSRF i prohibició d'enviaments a destinataris reals des de DEV.

**Lliurament:** DOCUMENTAT i IMPLEMENTAT en branca; PROVAT només en les comprovacions que s'executin efectivament; VERIFICAT EN HOSTING NO; DESPLEGAT NO. No activar SMTP real a PRE/PROD.
