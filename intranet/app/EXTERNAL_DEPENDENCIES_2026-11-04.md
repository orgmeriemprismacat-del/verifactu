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

## 28/12/2026 · PHPMailer: instal·lació FTP privada, sense Composer

Seguiment de [DEC-INTRA-CORREU-WORKSPACE-AUDITORIA-2026-12-28-01](../../00-control/01-governanca/DEC-INTRA-CORREU-WORKSPACE-AUDITORIA-2026-12-28-01.md), error FAC001 `SMTP_LIBRARY`. El mateix PHPMailer 7.1.1 ja versionat a PAY/SIF es pot instal·lar **independentment** al domini INTRANET. No usar la ruta física d'un altre domini ni instal·lar PHP sota `public/`.

1. Actualitzar `app/IntranetPrivateDependencies.php` al main que contingui aquesta correcció.
2. Copiar per FTP `sif/vendor/phpmailer/` (LICENSE i els quatre fitxers font de `src/`) a `private/vendor/phpmailer/` de l'arrel INTRANET; si DocumentRoot és `htdocs/public`, el destí és `htdocs/private/vendor/phpmailer/`. No sobreescriure altres paquets, autoload.php, config o secrets. No cal executar Composer.
3. Verificar que `src/Exception.php`, `src/SMTP.php`, `src/PHPMailer.php` són fitxers llegibles i reals (no symlinks); conservar OAuthTokenProvider.php i LICENSE. També s'admet l'estructura Composer `private/vendor/phpmailer/phpmailer/src/`. El carregador prioritza el paquet privat complet; si només existeixen autoloaders privats antics, els conserva.
4. Repetir la comunicació FAC001 amb el gate QA existent. No activar flags. Si manca origen: log `INTRA_PRIVATE_VENDOR_UNAVAILABLE` o `INTRA_PHPMAILER_UNAVAILABLE`; instal·lació parcial: `INTRA_PHPMAILER_SOURCE_INCOMPLETE`; ruta no permesa: `INTRA_PHPMAILER_SOURCE_UNSAFE`; incompatibilitat: `INTRA_PHPMAILER_SOURCE_CONFLICT` / `INTRA_PHPMAILER_SOURCE_LOAD_FAILED`. Verificar referència i log, mai publicar traces ni secrets. Cap fallback a mail() o a destinataris reals.

Proves locals PHP WASM: lint, càrrega de la mateixa font PAY (SHA dels tres fitxers coincideix amb main), rebuig de fitxer absent/symlink, configuració Workspace sense connexió, prova existent de dependències (14 checks PASS). Hosting, permisos FTP i lliurament SMTP NV. Cap SQL, ACL, configuració privada ni flag modificats.
