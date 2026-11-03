# DEC-WEB-CONTACTE-IDENTITATS-SMTP-2026-11-03-01 — identitats de correu per missatge

**Data:** 2026-11-03  
**Estat:** ACORDADA per instrucció explícita de la responsable («no pot anar per variables el correu emissor ... revisa el codi original» i posterior «fes»).  
**Estat actual del transport:** **SUPERADA PARCIALMENT PER [DEC-WEB-CONTACTE-MAIL-NATIU-2026-11-03-02](DEC-WEB-CONTACTE-MAIL-NATIU-2026-11-03-02.md)**. A Contacte no s'utilitza PHPMailer/SMTP autenticat ni les seves credencials. Queden vigents la separació d'identitats i l'ús segur de Reply-To. El mode sink tampoc no és aplicable amb Mail.php; no interpretar les indicacions històriques següents com a configuració vigent.  
**Àmbit de codi d'aquesta implementació:** només formulari públic `/contacte` a WEB-DEV; servei SMTP compartit i altres pantalles WEB/SIF/PAY no es refactoritzen en bloc.

## Evidència i decisió

A `codi-drive/web-actual/ajax/enviarConsulta.php`, cada consulta envia dos correus independents amb `Mail::addHeaders()` i `Mail::addTo()`:

| Missatge | From original | Reply-To original | To original |
|---|---|---|---|
| Confirmació a visitant | `no-reply@prisma.cat`, «Secretaria PrisMa» | `secretaria@prisma.cat` | Correu facilitat al formulari |
| Avís intern | Nom i correu del visitant | Correu del visitant | `secretaria@prisma.cat` |

A `codi-drive/web-actual/ajax/mailingNou.php`, l'emissor és `atencio.usuari@prisma.cat`; a `codi-drive/web-actual/ajax/enviarInscripcioTastet.php` existeixen múltiples missatges SMTP amb identitats i comptes específics. Per tant, **els correus d'emissor, resposta, destinataris, possibles còpies i plantilles són propietat de cada missatge/funcionalitat**, no d'una variable global única d'identitat SMTP.

El transport pot llegir credencials, host, TLS i política de proves de configuració protegida. No s'infereix que un únic compte SMTP tingui permís per enviar com a totes les identitats de PrisMa: validar autoritzacions/alies al servidor abans del GO.

## Contracte de Contacte WEB-DEV

- La confirmació conserva el From `no-reply@prisma.cat`, Reply-To `secretaria@prisma.cat` i To visitant.
- La notificació interna usa el From **autenticable de PrisMa** `secretaria@prisma.cat`, Reply-To visitant i To `secretaria@prisma.cat`. **Excepció de seguretat expressa:** l'antic From del visitant es transforma en Reply-To per no falsificar un domini aliè amb SMTP autenticat (SPF/DKIM/DMARC).
- Es preparen dues descripcions immutables de missatge en codi amb `PublicContactSubmission::mailMessages()`, i `MailSMTPComvive` rep cada cop els seus propis deu arguments. Ordre: confirmació i avís intern, com el codi històric.
- `WEB_SMTP_FROM_EMAIL`, `WEB_SMTP_FROM_NAME` i `WEB_CONTACT_TO_EMAIL` **deixen de definir identitats de Contacte**. Les credencials del transport `WEB_SMTP_USERNAME` / `WEB_SMTP_PASSWORD` continuen separades; no són identitats de missatge.
- Per proves, `WEB_DEV_SMTP_MODE=mock` no obre SMTP; `sink` usa només `127.0.0.1:1025`; `redirect` exigeix credencials i `WEB_DEV_SMTP_TEST_RECIPIENT`, i redirigeix tots dos missatges i llurs Reply-To a la bústia QA, sense entregar res a visitants o Secretaria real.
- El formulari reté POST del mateix origen, CSRF, honeypot, comprovació d'Origen, limitador de 30 segons, modals i el transport PHP actual. Cap GET amb PII i cap flag activat. No canviar la política del butlletí o els tastets fins a auditoria i implementació específica.
- **Limitació existent:** dos enviaments no són una transacció atòmica; si el segon falla després que el primer s'accepti, el resultat és incert i cal conciliació manual, no reintent automàtic cec.

## Alternatives descartades

- `WEB_SMTP_FROM_EMAIL` global per a totes les pantalles i missatges: contradiu l'original.
- Tornar a posar el visitant a From en SMTP autenticat: risc de suplantació/DMARC.
- Convertir el transport compartit en una política de destinataris: barreja infrastructura i negoci.
- Copiar `mb_send_mail()` per GET o activar SMTP real en DEV: fora de l'abast de la migració segura.

## Traçabilitat i estat

- Implementació: `web/app/inc/PublicContactSubmission.php`.
- Referència immutable: `codi-drive/web-actual/ajax/enviarConsulta.php`, `codi-drive/web-actual/Mail.php`.
- Test de transport sense xarxa: `web/tests/public_contact_smtp_identity_no_db.php`; proves preexistents de POST, guard, formulari i `mock`.
- Decisió prèvia compatible: `DEC-WEB-CONTACTE-AJAX-POST-2026-11-02-01` (no superada).
- **DOCUMENTAT / IMPLEMENTAT A MAIN** amb PR [#1512](https://github.com/orgmeriemprismacat-del/verifactu/pull/1512), merge `68746b0361a7ac7a959ed17b089bf305afd75ef1`; les comprovacions de font són estàtiques, i les proves PHP nadiues, d'entorn/SMTP autenticat real, SPF/DKIM/DMARC, lliurament extern i FTP **PENDENTS**. No significa desplegament ni producció.
