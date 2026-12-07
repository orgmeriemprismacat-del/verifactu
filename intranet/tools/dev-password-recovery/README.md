# INTRANET-DEV · Preparar contrasenyes per a dos comptes existents (17/11/2026)

**Abast:** només `intra_dev`, usuaris exactes `45171998` i `40360802`. Aquest procediment NO recupera un host caigut ni corregeix un 503 de configuració. No es creen comptes ni es concedeixen rols, permisos o SUPERADMIN.

## 1. Preflight de només lectura a phpMyAdmin

Obre `intra_dev` i executa aquest SQL. No copiïs ni comparteixis la columna `PASSWORD`:

```sql
SELECT ID, USUARI,
       CASE WHEN PASSWORD IS NULL OR PASSWORD = ''
            THEN 'BUIDA' ELSE 'JA_CONFIGURADA' END AS ESTAT_CONTRASENYA,
       ROLS
FROM intra_dev.usuaris
WHERE BINARY USUARI = BINARY '45171998'
   OR BINARY USUARI = BINARY '40360802'
ORDER BY USUARI;
```

Cal obtenir **exactament dues files, una per usuari**, amb `ID` positius i diferents entre si i dels ID reservats 1 i 17. Si falta una fila, hi ha duplicats o els ID no quadren: **atura't**, no inventis ID, no creïs comptes i no executis cap `UPDATE`.

Comprova que la font `web_dev` té **una sola clau vigent** (la mateixa que llegeix el login per `keyEncriptar`):

```sql
SELECT COUNT(*) AS claus_vigents
FROM web_dev.params
WHERE TIPUS = 'keyEncriptar'
  AND DATAI <= CURRENT_TIMESTAMP
  AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP);
```

Si el recompte és 1, recupera el valor només per introduir-lo al generador local:

```sql
SELECT VALOR
FROM web_dev.params
WHERE TIPUS = 'keyEncriptar'
  AND DATAI <= CURRENT_TIMESTAMP
  AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP);
```

**La clau és un secret compartit de la WEB; no la publiquis, l'enviïs per correu o la enganxis a ChatGPT.**

## 2. Generació local, sense CLI ni accés a la intranet

Descarrega el fitxer `intranet/tools/dev-password-recovery/generador-local.html` del repositori i obre'l **localment** al navegador (NO el pugis per FTP ni a cap DocumentRoot). És un HTML independent, sense llibreries externes, sense peticions de xarxa i amb CSP `connect-src 'none'`. Usa Web Crypto per generar IV aleatori i la capsa legacy: `base64(IV16 || HMAC_SHA256(ciphertext,keyEncriptar) || AES-128-CBC(password,keyEncriptar,IV))`.

- Introdueix la clau vigent, els dos `ID` llegits de `intra_dev.usuaris` i dues contrasenyes diferents de 12–64 bytes (o genera-les amb el botó aleatori).
- Tria **Crear només si és buida** per defecte. Si ja tenen contrasenya i se n'ha de substituir una, escull **Restablir** explícitament només per a aquell compte.
- Copia el SQL generat al phpMyAdmin de `intra_dev`. Conté dues transaccions independents; cada `UPDATE` està restringit a **ID + USUARI binari exactes** i només escriu `PASSWORD`.
- Després de cada execució, `files_modificades_...` ha de ser `1`. Si és `0`, **atura't** i comprova la selecció, el mode i l'estat anterior. No facis reintents a cegues.
- Desa les contrasenyes noves en un gestor segur. Tanca l'HTML sense desar-ne cap còpia amb dades, i no guardis el SQL generat al GitHub (conté credencials xifrades, no secrets en clar, però és informació sensible).

El contenidor és compatible amb el login actual, però és xifrat reversible legacy (HMAC només cobreix el ciphertext, no l'IV); una migració de seguretat futura és independent d'aquesta recuperació.

## 3. Habilitar que aquests comptes puguin fer login a DEV

Un canvi només a `PASSWORD` **no és suficient**: `IntranetDevAllowedAccount` rebutja tots els comptes que no són a la llista explícita. Després d'obtenir els ID reals i de revisar/fusionar la PR:

1. Fes còpia de seguretat de `htdocs/private/config/intra-dev-access.json` al hosting. Mantén `format=PRISMA_INTRA_DEV_ACCESS_V2`, els camps originals i, si existeix, `additional_admin_account` sense tocar.
2. Afegeix aquesta propietat al JSON privat (substitueix els dos **0** pels ID reals; els valors han de ser nombres JSON, sense cometes):

```json
"additional_login_accounts": [
  {"username": "45171998", "account_id": 0},
  {"username": "40360802", "account_id": 0}
]
```

3. Pujar per FTP **només** `intranet/app/IntranetDevAllowedAccount.php` revisat a `htdocs/app/IntranetDevAllowedAccount.php`. No tocar el fitxer privat des del repositori ni posar el JSON al DocumentRoot.
4. Comprovar `SIF_ENV=development`, `intra_dev` i `server_uuid` del JSON, `DocumentRoot=htdocs/public`, PHP 8.4, HTTPS, cookies i l'accés HTTP al login. Si hi ha OPcache persistent, actualitzar el codi mitjançant el procediment normal del hosting.
5. Provar login independent amb cadascun dels dos usuaris, home, logout i sessió aïllada. Els seus rols i menús provenen de `intra_dev`; **cap rol s'atorga ni es modifica aquí**.

Si la intranet mostra `DEV_ACCESS_PRIVATE_CONFIGURATION_MISSING`, `DEV_ACCESS_DATABASE_IDENTITY_MISMATCH`, `DEV_ACCESS_ENVIRONMENT_NOT_PREPARED` o un altre error 503, cal resoldre l'error d'entorn: una contrasenya nova no el corregeix. El `preparar-acces-dev.php` públic segueix sent exclusiu de `meriem_developer`; **no s'afegeix cap endpoint públic de recuperació**.

## 4. Límits i proves

- `php intranet/tests/test-superadmin-dev-allowed-accounts.php` (contracte històric).
- `php intranet/tests/test-dev-recovery-accounts.php` (nous comptes restringits).
- `php -l intranet/app/IntranetDevAllowedAccount.php`.
- Generador: comprovació de sintaxi JavaScript i vector sintètic AES/HMAC; no usar credencials reals en proves.
- **No s'ha executat cap SQL al hosting**, ni editat JSON privat, ni fet FTP, ni validat login HTTP per aquesta PR. Tractar `PROVAT` (estàtic/local) i `DESPLEGAT` com a estats diferents.

Decisió: [DEC-INTRA-DEV-RECUPERACIO-CLAUS-2026-11-17-01](../../../00-control/01-governanca/DEC-INTRA-DEV-RECUPERACIO-CLAUS-2026-11-17-01.md).
