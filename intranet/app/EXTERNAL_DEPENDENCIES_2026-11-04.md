# Dependències PHP externes d’INTRANET · 04/11/2026

Fonts de classes **promocionades selectivament** des de
`codi-drive/intranet-actual` a `app/`, amb ponts de compatibilitat només
fora del DocumentRoot:

- `ConnexioMoodle.php`, `ConnexioMoodleAntic.php`: el `include`
  anterior per CWD és ara un `require` absolut de
  `private/config/parametres-connexio-moodle*.php`.
- `MailSMTPComvive.php`, `MailSMTPComviveBBCC.php`: autoload del
  proveïdor només a `private/vendor/PHPMailerAutoload.php`, no a `public/`.
- `Template.php`: en `app/`, amb plantilles de `templates/` i ruta
  absoluta. Vegeu `templates/README.md`.

Cap credencial o arxiu `private/config` ni llibreria PHPMailer obsoleta
es puja a Git. **Aquests adapters estan preparats estructuralment, no
habilitats funcionalment**: la configuració real del servidor, les
versions de PHPMailer, la disponibilitat de Google API vendor i les
tres plantilles no trobades no es poden certificar amb el ZIP parcial.
Els contactes amb Moodle/correu no s'han executat ni activat.

L'accés a `private/vendor/google-api-php-client/vendor/autoload.php` és
també privat i requereix una dependència de proveïdor revisada. No es
copia el directori de 5.700 fitxers de `original/` en bloc.

**NO-GO desplegament fins a revisió de secrets, proveïdors,
PHP 8.4, autenticació i proves de regressió.**
