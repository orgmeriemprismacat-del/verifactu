# Connexions privades INTRANET · 25/12/2026

DEC-INTRA-CONNEXIONS-RUNTIME-2026-12-25-01. Meriem ha demanat implementar-ho i integrar-ho a main, mode transitori sense activar cap flag. Canvi de configuració, no autorització d'operacions.

## Inventari de connexions

- `ConnexioWeb` / `ConnexioIntranet` / `ConnexioGestio`: lectors existents `SIF_LEGACY_DB_*`, `SIF_LEGACY_INTRANET_DB_*`, `SIF_LEGACY_HISTORY_DB_*` (DSN, USER, PASSWORD). No substituir amb credencials d'escriptura ni retirar els gates/pins PRE/PROD.
- `LegacyConnexioWeb`, `ConnexioMoodle`, `ConnexioMoodleAntic`: resolució comuna nova, inclòs el recompte d'alumnes que abans exigia físicament el PHP de Moodle. Mateix SQL, guards, perfils dedicats, transaccions i grants.
- WEB canònic: `WebDatabaseConfig` ja llegeix WEB_DB_HOST/NAME/PORT/USER/PASSWORD via bootstrap privat. PAY: `config/load-runtime-secrets.php`, `config/sif.php` i ConnectionFactory ja llegeixen SIF_DB_DSN/USER/PASSWORD i els receptors dedicats; conservar les credencials per canal. No copiar cap password de WEB a INTRA.
- Els connectors especialitzats (entitats, UC002, etc.) ja usen variables i els seus gates específics: no mapar-los a un compte compartit. No provisionar permisos.

## Fitxer INTRANET-DEV htdocs/private/config/runtime-secrets.ini

Fragment (valors a completar, no copiar marcadors; afegir només claus no existents; no sobreescriure fitxer):

```ini
SIF_ENV="development"
INTRA_LEGACY_WEB_DB_HOST="<host-web-dev>"
INTRA_LEGACY_WEB_DB_NAME="web_dev"
INTRA_LEGACY_WEB_DB_USER="<compte-intra-legacy-web>"
INTRA_LEGACY_WEB_DB_PASSWORD="<secret-propi>"
INTRA_LEGACY_WEB_DB_PORT="3306"

INTRA_LEGACY_MOODLE_DB_HOST="<host-campus-dev>"
INTRA_LEGACY_MOODLE_DB_NAME="<bd-campus-dev>"
INTRA_LEGACY_MOODLE_DB_USER="<compte-campus>"
INTRA_LEGACY_MOODLE_DB_PASSWORD="<secret-campus>"
INTRA_LEGACY_MOODLE_DB_PORT="3306"
INTRA_MOODLE_CURRENT_DEV_DATABASE="<mateixa-bd-campus-dev>"

INTRA_LEGACY_MOODLE_OLD_DB_HOST="<host-campus-antic-dev>"
INTRA_LEGACY_MOODLE_OLD_DB_NAME="<bd-campus-antic-dev>"
INTRA_LEGACY_MOODLE_OLD_DB_USER="<compte-campus-antic>"
INTRA_LEGACY_MOODLE_OLD_DB_PASSWORD="<secret-campus-antic>"
INTRA_LEGACY_MOODLE_OLD_DB_PORT="3306"
INTRA_MOODLE_OLD_DEV_DATABASE="<mateixa-bd-campus-antic-dev>"
```

Per cada grup: HOST/NAME/USER/PASSWORD obligatoris, PORT opcional (3306). Connexió completa de procés preval com a grup, després grup complet INI; si no n'hi ha cap, PHP anterior privat fix. Cap barreja ni fallback si un grup està incomplet, buit o invàlid. Mateix binding Moodle també amb fallback; a DEV el nom conté dev com a segment. PRE i PROD exigeixen INTRA_MOODLE_CURRENT_PRE_DATABASE/OLD_PRE_DATABASE o CURRENT_PROD_DATABASE/OLD_PROD_DATABASE; TEST exigeix *_TEST_DATABASE i loopback. WEB prefix NAME=web_dev/web_pre/gestio segons SIF_ENV; TEST només fixture local. No usar la mateixa identitat o secret dels comptes lectors, PAY o WEB. Els pins PRE/PROD incorporen el digest del loader: requalificar amb la política existent, no recalcular/activar automàticament.

## Devolucions FAC044: diagnòstic i migracions (PAY-DEV; mai intra_dev)

La consulta comunicada retorna information_schema al phpMyAdmin INTRANET; no prova absència a sif_dev. Obrir phpMyAdmin del servidor PAY, seleccionar sif_dev i executar el diagnòstic `sif/database/diagnostics/2026_12_25_fac044_read_preflight.sql`. Si la BD no és visible, aturar i revisar servidor/usuari. Si cap de les cinc taules FAC044 existeix, executar una sola vegada `sif/database/migrations/2026_12_12_pending_refund_2178.sql` (CREATE TABLE sense IF NOT EXISTS; si parcial, aturar i confrontar SHOW CREATE TABLE). Si falta internal_api_request, executar `sif/database/migrations/2026_09_29_000009_add_internal_api_replay_guard.sql`. El journal necessita INSERT per l'autenticació HMAC fins i tot per llistat. SELECT de dades i grants limitats; no moure registres ni concedir rols amb aquest canvi. Contrast del model físic econòmic amb `2026_12_11_pending_refund_2178_schema_readonly.sql`; no executar migracions de projectors sense inventari.

Les dues claus de consulta existents són INTRA_PENDING_REFUNDS_DEV (INTRA) i SIF_PENDING_REFUNDS_DEV (PAY). No se'n modifiquen valors. La cua buida acreditada mostra zero expedients; no fabricar permisos de pending_refund_access ni imports. INTRA manté SIF_INTERNAL_REFUND_REGISTRATION_API_URL i SIGNED_PATH, HMAC id/secret coincidents amb PAY; no enviar secrets.

## Estat

Implementació de configuració sense canvis a cap flag, cap ACL/DDL/negoci ni motor transitori. Prova PHP no-DB preparada, validació estàtica local; PHP 8.4/MySQL/HTTP/FTP NV. Els comptes han d'existir i ser del mateix entorn. No GO operatiu fins a verificació. El desplegament inclou app/IntranetLegacyDatabaseConfig.php, app/IntranetRuntimeEnvironment.php, app/LegacyConnexioWeb.php, app/ConnexioMoodle.php, app/ConnexioMoodleAntic.php i app/Intranet.php. Configuració efectiva privada fora del repositori.
