# DEC-WEB-CONTACTE-FROM-FORMACIO-2026-11-04-01 — nou From de confirmació de Contacte

**Data:** 2026-11-04  
**Estat:** ACORDADA EXPRESSAMENT per la responsable («canvia el correu de no-reply@prisma.cat per no-reply@formacio.prisma.cat»).  
**Àmbit:** únicament el missatge de confirmació generat per `web/app/inc/PublicContactSubmission.php` a la pàgina `/contacte` de WEB-DEV, i la documentació/proves corresponents.

## Regla aprovada

La confirmació enviada pel formulari de Contacte utilitza **From: Secretaria PrisMa <no-reply@formacio.prisma.cat>**. El destinatari lògic (usuari) i `Reply-To: secretaria@prisma.cat` no canvien. La notificació interna continua amb `From: secretaria@prisma.cat` i `Reply-To` lògic del visitant. La identitat d'altres pantalles (inscripcions, butlletí, SIF, etc.) no es modifica.

La resta del contracte **Mail.php / mb_send_mail()** i la protecció DEV segueixen iguals: en mode `mock` cap enviament; en mode `redirect`, els dos correus mantenen els seus `From` però `To` i `Reply-To` s'envien únicament a `WEB_DEV_SMTP_TEST_RECIPIENT` (bústia QA). El servidor de correu local ha d'acceptar el nou From perquè hi hagi lliurament efectiu; canviar la capçalera no configura una bústia ni autoritza automàticament SPF/DKIM/DMARC.

## Decisions modificades i procedència

- **SUPERADA PARCIALMENT**, només en el From de confirmació de Contacte, la identitat original descrita en `DEC-WEB-CONTACTE-MAIL-NATIU-2026-11-03-02` i `DEC-WEB-CONTACTE-IDENTITATS-SMTP-2026-11-03-01`. Els fitxers històrics conserven la referència al codi original, que efectivament feia servir `no-reply@prisma.cat`; aquest document registra la nova regla operativa.
- Es manté la decisió `DEC-WEB-CONTACTE-AJAX-POST-2026-11-02-01` (POST del mateix origen, CSRF, controls d'origen, modals).
- Implementació: `web/app/inc/PublicContactSubmission.php`.
- Regressió: `web/tests/public_contact_mail_identity_no_db.php` i `web/tests/public_contact_recovery_static_no_db.cjs` amb comprovacions d'adreça exacta.
- **DOCUMENTAT i IMPLEMENTAT en branca**; proves PHP locals, SMTP/MTA real, DNS d'autenticació, navegador i FTP **PENDENTS**. Cap enviament real ni canvi de configuració del hosting s'ha realitzat.
