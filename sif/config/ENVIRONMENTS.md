# Entorns SIF · DEV / TEST / PRE / PROD

Aquest document fixa la topologia operativa del SIF i la seva relació amb web i intranet. No conté secrets reals.

## Matriu d'entorns

| Entorn | SIF_ENV | Domini SIF | Base de dades | Ús |
| --- | --- | --- | --- | --- |
| DEV | `development` | `pay-dev.prisma.cat` | `sif_dev` | desenvolupament i integració funcional |
| TEST | `test` | `pay-test.prisma.cat` | `sif_test` | proves automatitzades/destructives i E2E tècnics |
| PRE | `preproduction` | `pay-pre.prisma.cat` | `sif_pre` | candidat a producció i evidència |
| PROD | `production` | `pay.prisma.cat` | BD SIF de producció | ús real |

`local` es conserva només per compatibilitat amb eines locals existents.

## Canals

### Web

- `web-dev.prisma.cat` → `pay-dev.prisma.cat` → `sif_dev`.
- `web-pre.prisma.cat` → `pay-pre.prisma.cat` → `sif_pre`.
- `prisma.cat` → `pay.prisma.cat` → SIF de producció.

### Intranet

La intranet no productiva continua a `intranet-pre.prisma.cat` i diferencia l'entorn per rol:

- rol DEV → `pay-dev.prisma.cat` → `sif_dev`;
- rol PRE → `pay-pre.prisma.cat` → `sif_pre`;
- intranet productiva → `pay.prisma.cat` → SIF de producció.

La resolució de l'endpoint SIF s'ha de fer al servidor, mai a partir d'un valor lliure aportat pel navegador.

## Estructura de desplegament PAY

La documentació inicial fixava un desplegament amb `sif/` com a subcarpeta. **PAY-DEV de Comvive utilitza una arrel plana**, confirmada el 10/10/2026: `/furanet/sites/pay-dev.prisma.cat/web/htdocs/public` és el DocumentRoot, i `config/`, `src/`, `private/`, `database/`, `scripts/` són germanes de `public/` dins `htdocs/`. No s'ha d'afegir `htdocs/sif/` ni moure el DocumentRoot.

Correspondència de publicació des del repositori:

- `sif/config/` → `htdocs/config/`;
- `sif/src/` → `htdocs/src/`;
- `sif/database/` → `htdocs/database/`;
- `sif/resources/` → `htdocs/resources/`;
- `sif/scripts/` → `htdocs/scripts/`;
- **contingut** de `sif/public/` → **contingut** de `htdocs/public/`, sense crear `public/public/`;
- `sif/public/sif/` → `htdocs/public/sif/` (panell HTTP, no arrel PHP).

El diagnòstic temporal es versiona explícitament a [`sif/tools/aeat-check.php`](../tools/aeat-check.php), però **NO forma part del desplegament automàtic de `sif/public/`**. Per executar-lo cal copiar-lo de manera controlada a `htdocs/public/aeat-check.php`, crear un token nou a `htdocs/private/config/aeat-check.token`, i eliminar-los tots dos després de la prova. L'antic `sif/tools/aeat-web-preflight.example.php` queda com a plantilla històrica, no com a font del desplegament. El fitxer local `htdocs/public/aeat-check.php` és un diagnòstic temporal de PAY-DEV, no el directori de l'aplicació. Cal comparar abans de sobreescriure fitxers ja desplegats. El certificat, l'INI privat i les evidències no es versionen ni es copien a `public/`.

També es conserva la topologia alternativa amb carpeta `sif/` que poden utilitzar altres entorns. Per cada entorn **amb desplegament imbricat**:

```text
<arrel-entorn>/
├── sif/                     # arbre complet sif/ del repositori
│   ├── public/              # DocumentRoot HTTP
│   ├── src/
│   ├── config/
│   ├── database/
│   ├── scripts/
│   └── ...
└── private/
    ├── config/
    │   └── runtime-secrets.ini
    ├── certificates/
    ├── documents/
    ├── logs/
    └── aeat-evidence/
```

En la topologia imbricada, el DocumentRoot és `<arrel-entorn>/sif/public/`. En **PAY-DEV pla**, és `<htdocs>/public/`. Els endpoints utilitzen imports relatius `dirname(__DIR__, N)` i exigeixen que `src/` i `config/` siguin germans de `public/` en tots dos casos.

`sif/config/load-runtime-secrets.php` detecta els dos esquemes privats (`<htdocs>/private/config/runtime-secrets.ini` en pla; `<arrel-entorn>/private/config/runtime-secrets.ini` en imbricat) i rebutja fitxers ambigus. `sif/config/sif.php` el carrega abans de construir la configuració perquè funcioni tant en CLI com en endpoints HTTP.

## Secrets/configuració

No guardar valors reals a Git, Trello o documentació. Per cada entorn crear un `private/config/runtime-secrets.ini` propi.

Plantilles de referència:

- `environments/development.runtime-secrets.example.ini`
- `environments/test.runtime-secrets.example.ini`
- `environments/preproduction.runtime-secrets.example.ini`
- `environments/production.runtime-secrets.example.ini`

Cada entorn ha de tenir claus HMAC, sessions, paths, logs i credencials pròpies.

## Usuaris MySQL

Separar, quan el hosting ho permeti:

- **runtime**: ús normal de l'aplicació; sense DDL;
- **migrator**: només per executar migracions controlades.

A DEV:

- runtime → només `sif_dev`;
- migrator → només `sif_dev`.

Cap credencial DEV/TEST/PRE ha de tenir permisos sobre la BD SIF productiva.

Vegeu `sif/database/permissions/development.sql.example`.

## Migracions

`sif/scripts/run-migrations.php` admet només CLI i:

- `development`;
- `local`;
- `test`;
- `preproduction`.

`production` queda bloquejat expressament. El desplegament productiu necessita un procediment específic amb còpia/restauració verificada, evidència PRE i GO/NO-GO.

No modificar ni renombrar migracions ja registrades a `sif_schema_migration`. El ledger valida nom i SHA-256.

## Primera inicialització PAY-DEV

1. Crear usuari runtime i, si és possible, usuari migrador per `sif_dev`.
2. Crear `private/config/runtime-secrets.ini` a PAY-DEV.
3. Confirmar la topologia de cada host sense alterar el DocumentRoot existent (PAY-DEV: `htdocs/public/`).
4. Verificar que `private/`, `sif/`, logs i certificats no són accessibles per HTTP.
5. Desplegar el commit candidat.
6. Executar amb la identitat de migració:
   `php sif/scripts/run-migrations.php`.
7. Verificar `sif_schema_migration` i la reexecució idempotent.
8. Executar `php sif/scripts/preflight-sif.php`.
9. Canviar a credencial runtime si el migrador era separat.
10. Fer smoke `web-dev → pay-dev → sif_dev`.
11. Fer smoke `intranet rol DEV → pay-dev → sif_dev`.
12. Confirmar absència d'escriptures a TEST/PRE/PROD.

## Promoció

```text
branca/commit
    ↓
DEV
    ↓
TEST
    ↓
PRE
    ↓
GO/NO-GO + evidència
    ↓
PROD
```

PRE no és un lloc de desenvolupament continu: ha de representar el candidat que es vol promoure a producció.
