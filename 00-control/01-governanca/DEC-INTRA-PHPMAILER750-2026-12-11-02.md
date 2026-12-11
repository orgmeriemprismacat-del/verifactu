# DEC-INTRA-PHPMAILER750-2026-12-11-02 — PHPMailer 7.5.0 a INTRANET

**ACORDADA condicionada a validació** per Meriem, 11/12/2026: «si funciona podem canviar el phpmaier a la 7.5 a la intranet i dir-me que tinc que penjar». Només INTRANET; WEB i PAY mantenen 7.1.1. Google API ajornada, Moodle exclòs. No desplegar ni fusionar sense validar.

## Solució i abast
- Còpia local privada de la release oficial v7.5.0: https://github.com/PHPMailer/PHPMailer/releases/tag/v7.5.0. Es conserva LICENSE i src/ íntegre, sense modificacions locals. El loader només carrega Exception, SMTP i PHPMailer per a SMTP amb usuari/contrasenya. No introdueix Composer, OAuth, canvis de secrets, TLS, destinataris, HTML ni crides de negoci.
- `app/IntranetPhpMailerLoader.php`, `app/MailSMTPComvive.php`, `app/MailSMTPComviveBBCC.php`: càrrega namespaced; contractes de constructors i enviament preservats. Els ponts arrel es mantenen. No eliminar encara `PHPMailerAutoload.php` ni fitxers legacy del hosting fins inventari complet. No fer alias globals.
- La còpia a original/intranet/class.phpmailer.php declara 5.2.9; no és prova de la versió efectiva al hosting. `original/intranet/MailSMTP.php` també usa el loader antic i encara no està a intranet/app: revisar en promoció, no copiar automàticament.
- Incidència preexistent: `MailSMTPComviveBBCC::addBCC()` crida addAddress, no addBCC. No canviar el comportament dels destinataris en aquest lot; revisió funcional separada amb validació abans d'enviar.
- Alternativa descartada: mantenir 5.2.9 o reutilitzar físicament el vendor WEB/PAY. Independent per domini, pin de versió. Els originals són immutables.

## FTP (només després de proves)
En el layout canònic on htdocs/public és DocumentRoot, pujar de la branca validada `intranet/private/vendor/phpmailer/` a `htdocs/private/vendor/phpmailer/` (LICENSE i src/) **primer**. Després `intranet/app/IntranetPhpMailerLoader.php`, `intranet/app/MailSMTPComvive.php` i `intranet/app/MailSMTPComviveBBCC.php` a `htdocs/app/`. Confirmar layout efectiu de cada host; no penjar vendor a public, tests ni docs. Backup dels dos wrappers, rollback restaurant wrappers i deixant el vendor antic intacte. No actualitzar fitxers root ni Intranet.php complet per aquest lot. 
Extensions: ctype, filter, hash; openssl per SMTP TLS; mbstring recomanada. Verificar versions en CLI i HTTP, i enviaments a bústia de proves (incloent BBCC, UTF-8, Reply-To, remitents, errors SMTP) amb autorització. No enviar correu real des del test offline.

## Estat
DOCUMENTAT i IMPLEMENTAT en branca, test offline afegit (`php intranet/tests/test-phpmailer750-offline.php`), però no executat contra els blobs reals en aquest entorn. Pendent lint 8.4/8.5, prova SMTP a DEV/PRE i autorització de desplegament. NO-GO fins aleshores. Sense alteració funcional intencionada de l'inventari ni estats QA. Dependència lògica amb #2164 (compatibilitat PHP) però desplegaments separables.

## Destinataris de la proposta de tutorització (11/12/2026)

**SUPERADA PARCIALMENT** la indicació anterior de no modificar destinataris: Meriem aprova BCC per a les adreces del tutor però no per a Secretaria. DEC-INTRA-TUTOR-MAIL-2026-12-11-03: mantenir com a TO el correu institucional del tutor (principal) i Secretaria (visible); correu personal del tutor en BCC. Un sol missatge amb assumpte, cos, remitent i Reply-To originals. No fer BCC de Secretaria. Alternativa descartada: convertir indiscriminadament totes les crides addBCC a còpia oculta sense adaptar els consumidors.

Implementat a #2165 en MailSMTPComviveBBCC (addBCC real i addAddress explícit) i els dos consumidors Intranet.php/IntranetProva.php. CUR-014 i TUT-003 continuen pendents de recuperació de pàgines/AJAX; inventari actualitzat, QA no acreditat. Test offline de destinataris/MIME ampliat; pendent execució sobre PHPMailer real i SMTP. Important: aquest lot ara afecta les dues classes grans; **no penjar-les completes a una intranet anterior** només per actualitzar PHPMailer. Cal reconciliar-les amb #2164 i versió desplegada, o aplicar el canvi selectiu de la crida a Secretaria conjuntament amb el wrapper. No desplegar wrapper nou amb consumidors antics sense adaptar-los.

Cas límit: afegir sempre Secretaria com a TO abans del BCC personal. PHPMailer deduplica adreces: si el personal coincideix amb una adreça visible, preval TO i no hi ha duplicat. El test incorpora el duplicat sintètic i comprova l'ordre als dos consumidors. Pendent execució amb biblioteca real.
