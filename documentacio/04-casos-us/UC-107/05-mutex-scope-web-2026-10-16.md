# UC-107 · Mutex amb aïllament per base de dades WEB (16/10/2026)

> **RECTIFICACIÓ FUNCIONAL 16/10 — SUPERADA PER** [DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01](../../../00-control/01-governanca/DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01.md): el criteri de duplicat **ja existia al codi original** i és **DNI + CURS + ANY + MES amb `INSC CURS` 0/1** (pagament pendent inclòs). Les mencions antigues «decisió de clau/estats pendent» descriuen un tall obsolet, **no** la situació funcional vigent. Queden pendents el control transaccional dins dels escriptors, la recuperació i la privacitat. **Proves d'entorn, concurrència i E2E: [PENDENTS AL FINAL DE TOT EL DESENVOLUPAMENT](../../05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md), sense executar ara**. Els PASS locals citats són històrics i NO acrediten el nou HEAD.


**ESTAT: PARCIAL · Codi/contracte revisats i provats offline EN BRANCA · NO-GO.** Aquest tall **SUPERA PARCIALMENT** el [dossier 04](04-error-doble-mutex-2026-10-16.md) només pel que fa a la identitat del mutex i les proves actuals; en conserva íntegrament les conclusions de recuperació. No és una nova decisió funcional, no autoritza activar altes i no equival a una prova MySQL real.

## SHA, fonts i abast

- `main` observat: `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`. Baseline original de la PR #937: `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`. Les modificacions de `main` posteriors a aquest baseline no han tocat els fitxers nous de UC-107.
- Fonts revalidades: `AGENTS.md`, protocol/registre de decisions, `web/README.md`, `sif/config/ENVIRONMENTS.md`, decisions d'IDPAG i UC-106, fitxa/UML històrics UC-107.
- El lock MySQL és **global al servidor**, fins i tot si diferents bases de dades de l'aplicació comparteixen instància. Referència: https://dev.mysql.com/doc/refman/8.4/en/locking-functions.html . El nom anterior només incorporava `DNI,CURS,ANY,MES`, cosa que podia produir contenció creuada `web_dev` / `web_pre` si comparteixen servidor.
- No pressuposem que els entorns comparteixin servidor: la nova protecció és per evitar interferències **quan sí que el comparteixen**. El model de BD exigeix cada entorn per separat i no s'ha modificat cap DDL/credencial o connexió del hosting.

## Canvi de codi (només PR #937)

| Fitxer | Blob anterior | Blob nou | Classificació |
|---|---|---|---|
| `web/inc/Uc107EnrollmentMutex.php` | `767ad505ca9d98a1fabceb30d054a6f6875b3c96` | `9e948b42221b9bb0452d02bcb221d38575984db6` | **Adaptat** |
| `web/inc/Uc107MysqliEnrollmentMutexStore.php` | `41ab73dd16655f5fbef72853b9abc98ea2e4aa78` | `c260a3b7acc7bc878400f6258bec2a031a833a0b` | **Adaptat** |
| `web/tests/uc107_enrollment_mutex_offline_test.php` | `9f32f7fedd1ec947bd2aa03cf013123f8e06fc76` | `91a53dcedaffcc387f1214c5839e33e169d92186` | **Adaptat i provat** |
| `web/tests/uc107_mutex_interleaving_offline_test.php` | `dff2b97d7a887919e49345c73c708cd1d6599107` | `f44382118412c75556876bcbe32fcd6c84bef2e3` | **Adaptat i provat** |
| `web/tests/uc107_mysqli_adapter_offline_test.php` | `e5404fe72dcec3a4a82eee2421ab734eef32e818` | `dd50d0d7a956fcf2431f45d111b4bc20679aa7ab` | **Adaptat i provat** |

- L'adaptador `Uc107MysqliEnrollmentMutexStore::databaseScope()` obté la base real amb `SELECT DATABASE()` **a la mateixa connexió mysqli que utilitzarà la matrícula**. Si no hi ha schema seleccionat o la consulta falla, retorna error tipificat i no s'adquireix cap mutex. Cap identificador d'entorn aportat per l'usuari.
- `Uc107EnrollmentMutex::lockName($normalized, $databaseScope)` calcula un SHA-256 sobre el schema real i la clau acadèmica; el nom manté límit de 64 caràcters i no revela DNI ni el nom de la BD.
- Durant el callback, `assertOwnedAndScope()` verifica tant `IS_USED_LOCK(?)=CONNECTION_ID()` com que `DATABASE()` encara coincideix amb l'inicial; si no, `UC107_DATABASE_SCOPE_CHANGED`. El canvi durant/abans d'INSERT no es pot donar per èxit. Si la BD es canvia i es restaura **dins** del callback, l'adaptador no pot detectar-ho sense controlar el writer: aquest haurà de prohibir `USE`/connexions alternatives dins del tram crític.
- Les comprovacions segueixen essent **consultes de només lectura**, excepte la reserva/adquisició/alliberament del named lock. No s'escriu a matrícula, pagament o factura amb aquestes classes.

## Proves executades i estats independents

**PHP 8.4.24 CLI local** sobre còpies exactes dels blobs de GitHub (SHA de `git hash-object` verificats): **9/9 lints PASS; 115/115 assercions PASS**, distribució:
- Classificador read-only: **9**.
- Endpoint duplicat HTTP simulat/validació: **16**.
- Mutex i recuperació, invalidació de schema, canvi de BD: **55**.
- Intercalació de peticions amb Fibers, incloent mateixa matrícula en dos schemas: **15**.
- Adapter mysqli simulat amb `SELECT DATABASE()`, absència de DB i canvi de schema: **20**.

**PASS V8 anterior** del BES CANVIA: 65 comprovacions sobre el blob JS intacte en aquest increment (no reexecutat aquí). **NO EXECUTAT**: extensió `mysqli` real local (no disponible), MySQL 8 amb dues sessions, base de dades real/host, comprovació de collations/índexs físics, HTTP/Apache, SMTP, Redsys, AEAT, PRE/DEV/E2E. Les proves d'entorn expressament ajornades continuen ajornades. Un `FAIL` de GitHub Actions sense passos executats no és evidència de fallada de la suite PHP.

## No competició i dependències

- **PR #900** és propietària dels writers `web/ajax/enviarInscripcio.php` i `enviarInscripcioAfiliat.php`: sense canvis des de #937. Quan integri la protecció ha d'implementar `databaseScope()` amb l'actual `Uc107MysqliEnrollmentMutexStore`, no passar un schema del navegador, conservar la **mateixa connexió mysqli i el mateix schema** des del lock fins al commit i tractar `UC107_DATABASE_SCOPE_CHANGED`/error doble com a resultat incert.
- **PR #933** protegeix seleccionadors de pagament per `IDPAG` ambigu, no dobles matrícules per diferents `IDPAG`. Només branca.
- **PR #957/#950** comparteixen JS principal; no tocat. **UC-017/018/#837 APARCADA**: no es reprèn cap escriptor de regal. **UC-115 PAUSADA**, sense política de caducitat de plaça inventada.
- Política de clau personal, baixa/reingrés, estats històrics, relació entre dos schemas/aliases sobre la mateixa taula física i cobertura dels altres writers: **PENDENT DE DECISIÓ/QUALIFICACIÓ**. Un hash separat per schema només és correcte quan cada schema és un domini d'inscripcions independent.

**VEREDICTE:** implementació selectiva millorada i proves offline PASS; mutex encara sense wiring, no es pot declarar unicitat transaccional ni GO. No s'ha fusionat, desplegat, fet FTP, migrat dades ni activat flags.
