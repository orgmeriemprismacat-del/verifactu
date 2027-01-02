# DEC-WEB-CONTACTE-MAIL-NATIU-2026-11-03-02 — recuperar Mail.php a /contacte

> **02/01/2027 — SUPERADA PARCIALMENT PER [DEC-WEB-PUBLIC-PROD-2027-01-02-01](DEC-WEB-PUBLIC-PROD-2027-01-02-01.md)** la limitació anterior a DEV/PRE, només en el perímetre WEB públic exprés de la nova decisió. Conservar les validacions de negoci/dades, els límits PAY/SIF i els estats de desplegament independents.

> **Àmbit PRE (17/11/2026): SUPERADA PARCIALMENT PER** [DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01](DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01.md) només l’exclusió de PRE i la seva redirecció QA. PRE conserva identitat i BDs pròpies, amb destinataris originals. Es mantenen els permisos, la idempotència, els requisits particulars i els pendents de validació funcional/fiscal o de contingut sensible. No acredita desplegament.

**Data:** 2026-11-03  
**Estat:** ACORDADA expressament per la responsable («si aqui l'original anava nomes amb mail.php doncs fem aixo»).  
**Àmbit:** exclusivament el formulari públic `/contacte` a WEB-DEV i el retorn de `Mail::sendMessage()`; no canvia el transport dels altres formularis, el SIF, els sistemes fiscals ni el campus.

**Actualització 04/11/2026:** el From operatiu de confirmació `no-reply@prisma.cat` que figura com a original en aquest document queda **SUPERAT PARCIALMENT** per [DEC-WEB-CONTACTE-FROM-FORMACIO-2026-11-04-01](DEC-WEB-CONTACTE-FROM-FORMACIO-2026-11-04-01.md). Nou From de confirmació: `no-reply@formacio.prisma.cat`. Resta del contracte inalterada.

## Font original i contracte aprovat

`codi-drive/web-actual/ajax/enviarConsulta.php` crea dues instàncies de `Mail`, aplica `addSubject()`, `addHeaders()`, `addTo()`, `addMissatgeTiquet()` i crida `sendMessage()`. Aquest mètode, a `codi-drive/web-actual/Mail.php`, fa servir `mb_send_mail()`, **no** `MailSMTPComvive`, PHPMailer ni la taula `params`. Les credencials de `params` observades a inscripcions/tastets són pròpies d'aquells altres fluxos i no s'han d'atribuir a Contacte.

### Identitats lògiques

| Missatge | From | Reply-To | Destinatari |
|---|---|---|---|
| Confirmació | `no-reply@prisma.cat` | `secretaria@prisma.cat` | Visitant |
| Avís a Secretaria | `secretaria@prisma.cat` | Visitant | `secretaria@prisma.cat` |

L'antic avís intern feia servir el visitant com a `From`; aquesta part **no** es copia per evitar suplantar dominis externs. Es manté l'adreça al `Reply-To` lògic. Cada missatge continua tenint capçaleres, destinatari i text propis. El cos restaura la plantilla visual de tiquet de `Mail::addMissatgeTiquet()`, l'assumpte de «Consulta enviada», el missatge de les 24–48 hores i la signatura original, escapant les dades personals com a HTML de text.

### Política d'enviament a WEB-DEV

- Es conserven `SIF_ENV=development`, l'host exacte, `WEB_CONTACT_READ_ONLY_ENABLED`, `WEB_CONTACT_FORM_ENABLED`, POST AJAX, CSRF, honeypot, comprovacions d'origen, límit de 30 s i modals.
- Es manté **el nom antic de variable** `WEB_DEV_SMTP_MODE` per compatibilitat de configuració; per a Contacte, malgrat el nom, el transport és PHP `mb_send_mail()` i **no** SMTP autenticat des del codi.
- `mock`: no fa cap crida d'enviament i informa que no s'ha enviat correu.
- `redirect`: abans de construir/enviar, exigeix `WEB_DEV_SMTP_TEST_RECIPIENT` vàlid. Substitueix **tots dos destinataris i Reply-To** per la mateixa adreça QA, identifica el destinatari original dins del missatge i marca l'assumpte `[DEV]`. El `From` de PrisMa de cada missatge es manté. El servei `mb_send_mail` només funciona si el MTA/sendmail del hosting ja és operatiu, cosa que no està verificada.
- `sink`: desactivat per a Contacte; `Mail.php` no pot imposar `127.0.0.1:1025` amb el transport PHP genèric, a diferència de PHPMailer. Queda disponible per als altres fluxos que ja utilitzen `MailSMTPComvive`.
- `WEB_SMTP_USERNAME`, `WEB_SMTP_PASSWORD`, `WEB_SMTP_FROM_EMAIL`, `WEB_SMTP_FROM_NAME` i `WEB_CONTACT_TO_EMAIL` no són necessaris per a Contacte. No es llegeix `params`.
- `Mail.php::sendMessage()` continua invocant `mb_send_mail()` per defecte; ara **retorna el booleà** de la funció, sense alterar les crides existents que no consulten el retorn. El callback opcional només permet executar tests offline de la mateixa composició sense correus.
- Si falla una entrega, es retorna error i no es presenta com a enviament correcte. **Limitació**: els dos correus no són atòmics i una acceptació del primer no es pot desfer. No fer reintents automàtics sense traçabilitat.

## Decisions anteriors i alternatives

**SUPERADA PARCIALMENT** `DEC-WEB-CONTACTE-IDENTITATS-SMTP-2026-11-03-01` (#1512) en el transport de Contacte, credencials, mode sink i ús de PHPMailer. Es conserven la separació d'identitats i la decisió de `Reply-To` segur de l'avís intern. **ACTUALITZADA PARCIALMENT** `DEC-WEB-CONTACTE-AJAX-POST-2026-11-02-01` en el perímetre dels transports; AJAX POST i proteccions continuen vigents.

Descartat buscar credencials `no-reply` en `params` sense evidència que aquest formulari original ho fes. Descartat reintroduir GET amb PII, eliminar el gate DEV, fer servir una bústia real com a destinatari a WEB-DEV o generalitzar el canvi a totes les altres pantalles.

## Fitxers, proves i estats

- Runtime: `web/app/inc/PublicContactSubmission.php` i `web/app/Mail.php` (retorn booleà de `sendMessage`).
- Font original immutable: `codi-drive/web-actual/ajax/enviarConsulta.php`, `codi-drive/web-actual/Mail.php`.
- Test: `web/tests/public_contact_mail_identity_no_db.php`, alias `public_contact_smtp_identity_no_db.php`, contractes estàtics i proves preexistents de Contacte. Fake transport només injectable dins del procés PHP del test, mai des d'una petició web.
- **DOCUMENTAT / IMPLEMENTAT EN BRANCA**; validar les proves sobre checkout PHP i també PHP/HTTP/host real, lliurament a QA, errors de MTA, permisos i FTP abans d'afirmar PROVAT/VERIFICAT/DESPLEGAT.
