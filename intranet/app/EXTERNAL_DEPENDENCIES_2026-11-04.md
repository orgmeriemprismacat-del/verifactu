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

## Actualització 25/12/2026 · dependències canòniques

`LegacyConnexioWeb.php` cerca exclusivament `private/config/parametres-connexio-web.php`.
És la configuració privada del compte legacy d'escriptura; no emprar el DSN ni
les credencials de consulta de `ConnexioWeb` com a substitució. Si manca,
retorna `INTRANET_LEGACY_WEB_CONFIG_UNAVAILABLE` (503). Mantenir els guards i els
comptes dedicats vigents. `Mail.php` i `MailSMTP.php` comparteixen ara l'autoload
privat de PHPMailer amb els altres adaptadors. `MailMigration.php` encara té
una dependència externa no localitzada (`ConnexioBBDD_PreparedStatment.php`);
no s'ha detectat cap consumidor PHP actiu a `app/` i no es pot reconstruir sense
la font original. No desplegar secrets ni llibreries des de Git.
