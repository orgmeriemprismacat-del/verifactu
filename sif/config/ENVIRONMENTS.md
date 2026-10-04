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

Per cada entorn:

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

El **DocumentRoot ha d'apuntar a `<arrel-entorn>/sif/public/`**. No s'ha de copiar `sif/public/` a un directori públic germà separat, perquè els endpoints utilitzen imports relatius cap a `sif/src` i `sif/config`.

`sif/config/load-runtime-secrets.php` resol per defecte `<arrel-entorn>/private/config/runtime-secrets.ini`. `sif/config/sif.php` el carrega abans de construir la configuració perquè funcioni tant en CLI com en endpoints HTTP.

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
3. Verificar que el DocumentRoot és `<arrel-entorn>/sif/public/`.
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
