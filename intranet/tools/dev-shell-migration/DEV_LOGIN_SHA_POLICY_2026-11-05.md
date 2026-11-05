# INTRANET-DEV · Canvi de política dels hashes del login (05/11/2026)

## Decisió de desenvolupament

L'operadora indica que el blocatge repetitiu `DEV_ACCESS_PACKAGE_HASH_MISMATCH`
impedeix provar el login després de modificacions legítimes a PHP/CSS/JS.
La verificació dels **48 SHA-256** deixa de ser un requisit de **cada petició HTTP**
exclusivament al login de `https://intranet-dev.prisma.cat/`.

El canvi no declara que els bytes actuals del hosting siguin correctes.
Trasllada la detecció de deriva a una **auditoria CLI read-only opcional**
(`intranet/cli/preflight-dev-login-only.php`) i als controls del desplegament.

## Què es manté obligatori

- `htdocs/private/config/intra-dev-access.json` ha de continuar existint,
  fora del `DocumentRoot` públic. **No eliminar-lo encara**.
- `PRISMA_INTRA_DEV_ACCESS_V2`, compte DEV autoritzat, `server_uuid`
  de la BD, hash de clau d'operador, caducitat de bootstrap i `files`
  com a mapa de fotos autoritzades continuen sent dades privades.
- Control estricte del domini, HTTPS, `DOCUMENT_ROOT = htdocs/public/`,
  entorn `development`, BD `intra_dev`, identitat del compte,
  contrasenya, cookies, sessió, CSRF i autoritzacions legacy.
- Les fotos privades només es poden llegir per l'endpoint autenticat i
  si apareixen al mapa de fotos de la configuració.

## Què deixa de bloquejar el login

- Hash obsolet de PHP, CSS, JS, imatges o altres fitxers al JSON V2.
- Fitxers de l'inventari anterior encara no desplegats, si no són
  dependències efectives necessàries per a executar el login.
- No s'actualitza automàticament cap hash del servidor i no es canvia
  cap clau ni credencial.

**Risc acceptat per DEV:** una alteració inesperada d'arxius ja no
provoca un bloqueig automàtic del login. Per compensar, cada desplegament
s'ha de fer des d'un commit revisat, amb backup i comprovació funcional;
la comprovació d'integritat queda disponible de manera explícita.

## FTP mínim després de fusionar la PR

1. Fer còpia de seguretat de `htdocs/app/IntranetDevAccess.php` i del
   JSON privat actual. Confirmar que `htdocs/public/` és el DocumentRoot.
2. Pujar **només** `intranet/app/IntranetDevAccess.php` del commit
   fusionat de `main` a `htdocs/app/IntranetDevAccess.php`.
   No pujar el JSON del repo: és privat i no hi està versionat.
3. Si el hosting manté PHP OPcache sense revalidar, usar el mecanisme
   normal del panell del hosting per activar la versió nova, sense
   crear un script públic per netejar OPcache.
4. Obrir `https://intranet-dev.prisma.cat/` i comprovar el formulari
   de login. Després provar login, home i logout, i verificar CSS/JS.
5. Si encara surt `DEV_ACCESS_PACKAGE_HASH_MISMATCH`, el servidor
   continua executant el codi anterior (o un altre virtual host / còpia).
   Verificar el fitxer efectiu i l'OPcache; **no tocar credencials**.
6. Si surt `DEV_ACCESS_PRIVATE_CONFIGURATION_MISSING` o
   `DEV_ACCESS_PRIVATE_CONFIGURATION_INVALID`, verificar el JSON privat
   (ruta, permisos, esquema) sense publicar-lo.
7. Si surt un error nou de BD, sessió, CSS o permisos, tractar-lo com a
   problema diferent, amb evidència i control d'accés intacte.

## Auditoria i proves

- `php intranet/tests/test-dev-login-hash-audit-advisory.php`: contracte
  estàtic, sense BD ni navegació.
- `php intranet/cli/preflight-dev-login-only.php`: estructures del login
  + existència/configuració privada (bloquejants); 48 SHA-256 (avisos,
  **no bloquejants**).
- `php intranet/cli/preflight-physical-cutover.php`: proves i lint
  estructurals, no substitueixen HTTP ni l'acceptació d'Apache.
- Encara falta evidència HTTP real de login/home/logout, cookies,
  sessions i aïllament DEV/PRE al hosting. Mai no declarar GO sense ella.

## Si més endavant es vol eliminar el JSON completament

Cal migrar primer els camps secrets i els identificadors d'identitat a
un emmagatzematge privat (entorn o secret store), definir com es prepara
el compte DEV i conservar la seva vinculació a `intra_dev`. Eliminar
simplement el JSON actual deixaria el login sense configuració i
provocaria `DEV_ACCESS_PRIVATE_CONFIGURATION_MISSING`.

Aquesta política aplica **només al login de la Intranet DEV**;
no modifica mecanismes fiscals, AEAT, PAY, SIF, WEB ni entorns PRE/PROD.
