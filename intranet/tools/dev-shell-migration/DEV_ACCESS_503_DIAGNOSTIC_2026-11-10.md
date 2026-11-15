# INTRANET DEV · Diagnòstic segur del 503 genèric (10/11/2026)

## Problema

A `https://intranet-dev.prisma.cat/` s'ha observat:

```json
{"status":"DEV_ACCESS_CONFIGURATION_OR_CONNECTION_FAILED"}
```

A `app/IntranetDevAccess.php`, aquesta resposta apareix quan una excepció
no segueix el codi controlat `DEV_ACCESS_*`. No permet deduir si falla
l'INI privat, el JSON V2, la sessió o una consulta MySQL. No és evidència
per si mateixa que el servidor MySQL estigui indisponible.

En un GET anònim (sense sessió prèvia), `serve()` fa `scope()`,
carrega l'entorn privat i obre la sessió PHP abans de mostrar el formulari:
**no consulta MySQL fins al POST o fins a revalidar una sessió anterior**.
Per tant, primer cal comprovar la configuració del desplegament.

## Canvi de diagnòstic proposat

Sense canviar credencials, permisos, RBAC, vhosts, sessions, CSRF ni
connexions, la resposta genèrica manté HTTP 503 i `status` i afegeix
un identificador opac únicament en errors no classificats:

```json
{"status":"DEV_ACCESS_CONFIGURATION_OR_CONNECTION_FAILED","diagnostic_id":"<identificador-opac>"}
```

El log privat PHP/Apache del mateix hosting inclou una línia similar:

```text
INTRA_DEV_ACCESS_FAILURE diagnostic_id=<mateix-identificador> category=INTRA_RUNTIME_KEYS_INVALID_OR_DUPLICATED type=RuntimeException source=IntranetRuntimeEnvironment.php:105
```

La línia és il·lustrativa, no un resultat observat al servidor. El codi
només registra categories de missatge de forma fixa, la classe i el
**nom base del fitxer** amb la línia; mai el text brut de l'excepció SQL,
secrets, usuaris, contrasenyes, contingut del JSON/INI o rutes absolutes.
No s'exposa la categoria ni el nom del fitxer al navegador.

## Comprovació a Comvive, sense SSH

1. Fer còpia de seguretat de `htdocs/app/IntranetDevAccess.php`.
   Verificar que la instal·lació correspon al vhost
   `intranet-dev.prisma.cat` amb `DocumentRoot=htdocs/public/`.
2. Després de la revisió/autorització de la PR, pujar **només** el PHP
   modificat a `htdocs/app/IntranetDevAccess.php`. Verificar la
   versió efectiva/OPcache al panell sense scripts públics de reset.
3. Obrir la URL arrel un sol cop, copiar únicament el `status` i el
   `diagnostic_id`. No enviar contrasenyes o fitxers privats.
4. Obrir el registre PHP de Comvive i localitzar
   `INTRA_DEV_ACCESS_FAILURE diagnostic_id=...`. Compartir només
   aquesta línia sanejada per correlació.
5. Revisar segons la categoria:
   - `INTRA_RUNTIME_KEYS_INVALID_OR_DUPLICATED`: comprovar els noms
     exactes admesos a `IntranetRuntimeEnvironment::allowedKeys()`,
     i duplicats a `private/config/runtime-secrets.ini`. No
     substituir secrets ni relaxar l'allowlist com a solució ràpida.
   - `INTRA_RUNTIME_INI_INVALID` o `INTRA_RUNTIME_VALUE_INVALID`:
     validar sintaxi i cometes del fitxer privat (no copiar-lo al xat).
   - `INTRA_RUNTIME_PRIVATE_FILE_MISSING` / `...UNREADABLE`:
     verificar ruta/permisos del fitxer privat del vhost.
   - `DEV_PRIVATE_JSON_PARSE_FAILED`: validar JSON V2 privat
     `private/config/intra-dev-access.json` sense exposar-lo.
   - `DEV_DATABASE_EXCEPTION`: si hi havia sessió activa o POST,
     verificar connexions DEV `SIF_LEGACY_INTRANET_DB_*` i
     `SIF_LEGACY_DB_*`, bases exactes i permisos sense dades sensibles.
   - `DEV_UNEXPECTED_EXCEPTION`: investigar la classe i el fitxer/línia
     del log privat; no suprimir el guard.
6. Validar després login incorrecte/correcte, home, logout, cookies,
   CSS/JS i aïllament DEV/PRE. Fer rollback del PHP si falla.

## Invariants i estat

- Vigents `DEC-INTRA-PUBLIC-2026-11-04-01`,
  `DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02` i
  l'ajust del login `#1580` (SHA de 48 fitxers només informatius en CLI).
- La configuració `intra-dev-access.json` continua sent obligatòria;
  el canvi no habilita un bypass d'autenticació, ni modifica sessió,
  contrasenyes o consultes MySQL.
- Prova prevista: `php intranet/tests/test-dev-access-safe-diagnostics.php`
  i lint PHP 8.4. No executats al hosting; validació HTTP/FTP pendent.
- Codi en PR de diagnòstic. **No desplegat, no GO acreditat**. Referència
  al seguiment P0 `#1576`.
