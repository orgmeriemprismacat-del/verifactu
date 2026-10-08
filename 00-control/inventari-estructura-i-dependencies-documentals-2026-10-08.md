# Inventari del repositori i dependències documentals — 2026-10-08

**Tall GitHub:** arbre recursiu de `main`, SHA de l'arbre `ee7e357d8686e0c5bb99c17eddca67ca180c0eab`; resposta `truncated=false`. Aquesta dada és un SHA d'arbre, **no** un identificador acreditat de desplegament.

## Inventari
| Arrel | Fitxers | Directoris |
|---|---:|---:|
| `original/` | 6646 | 265 |
| `codi-drive/` | 5908 | 204 |
| `sif/` | 1001 | 52 |
| `documentacio-pendent-validacio/` | 588 | 13 |
| `00-control/` | 73 | 6 |
| `.github/` | 13 | 2 |
| `intranet/` | 1 | 2 |
| `web/` | 1 | 1 |
| Arrel (fitxers) | 5 | 0 |
| **TOTAL** | **14236** | **545** |

La documentació actualment té el nom `documentacio-pendent-validacio/`, no `documentacio-sense-actualitzar/`. No hi ha encara nova `documentacio/` al tall. `original/` ja conté fitxers, però s'ha de preservar sense intervenir-hi. `sif/` tampoc no es toca.

## Dependències confirmades a l'antiga ruta `documentacio/`
Comprovació de lectura directa dels principals README i dels 11 workflows YAML de `.github/workflows/`. **Això no és encara un escaneig exhaustiu dels 14.236 continguts de fitxers**; especialment la documentació històrica pot contenir més enllaços relatius.

| Origen | Línies | Dependència | Solució proposada |
|---|---|---|---|
| `README.md` | 38–41, 48, 94 | Taula fonts de veritat, descripció i enllaç `documentacio/README.md` | Diferenciar documentació històrica pendent i documentació vigent futura |
| `codi-drive/README.md` | 49 | `documentacio/04-estat-final/37-auditoria-comparativa-codi-drive.md` | Redirigir al fitxer històric real, després de verificar-ne existència |
| `.github/workflows/sif-checks.yml` | 83–85 | Filters sobre 05-governança, 06-fitxes, 07-UML | Decidir si validar històric i/o documentació vigent |
| `.github/workflows/uc-009-audit.yml` | 31–32 | Paths d'UC-009 | Ajustar watchers segons font real |
| `.github/workflows/uc006-sif-checks.yml` | 9–12, 19–22 | Paths UC-006 i UC-029 | Revisar trigger i referents |
| `.github/workflows/uc010-sif-checks.yml` | 40–41, 79–80 | Paths UC-010 | Revisar trigger i referents |
| `.github/workflows/uc014-sif-checks.yml` | 17–18, 33–34 | Paths UC-014 | Revisar trigger i referents |
| `.github/workflows/uc015-sif-checks.yml` | 30–31, 59–60 | Paths UC-015 | Revisar trigger i referents |

Els workflows `intranet-ao-checks.yml`, `sif-tests.yml`, `uc004-sif-checks.yml`, `uc005-rectification.yml` i `uc111-integration.yml` no presentaven el literal indicat a la lectura feta. Cal revisar també ordres indirectes, includes i scripts cridats per cadascun.

**IMPORTANT:** corregir només els filtres `paths` no garanteix que les proves funcionin: s'han d'identificar també rutes passades com a arguments a scripts i fitxers generats. Els paths s'hauran d'adaptar en un PR diferent i validar amb una execució reproduïble.

## Integritat històrica
Inventari inicial anterior: 585 fitxers a `documentacio/`. Inventari present: 588 a `documentacio-pendent-validacio/`. Un recompte superior no demostra equivalència. Falta comparació per camí relatiu i SHA de blob dels dos talls i llistar afegits, canvis i absències.

## Accions segures següents
1. Comparar SHA per ruta relativa en documentació històrica abans de donar el rename per validat.
2. Revisar i corregir en PR separat enllaços/documentació d'arrel; crear índex per a la documentació vigent sense copiar automàticament documents no validats.
3. Per cada workflow afectat: comprovar triggers, scripts i referències reals; provar la CI abans/després.
4. Mantindre invariables `sif/`, `original/`, codi executable i `main` fins a PR revisat.
