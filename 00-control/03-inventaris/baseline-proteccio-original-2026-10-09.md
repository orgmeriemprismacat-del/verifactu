# Baseline de preservació i pendents de reorganització — 2026-10-09

**Tall identificat:** `main@681b350ad9e2c165c4b3839e09ed63b0b2df3a52`. Aquest SHA identifica Git, **no** el desplegament a producció.

## Inventari llegit directament de GitHub

| Ruta | Estat al tall | SHA de l'arbre o blob al tall |
| --- | --- | --- |
| `original/` | Present; 4 aplicacions històriques | `607884306bc41426efbbc4b66cbb0be2b803fda7` |
| `sif/` | Present; no intervenir | `e74a61d128a0eb875876f6da55f4c72c1d771aee` |
| `codi-drive/` | Present; referència de contrast, no desplegar | `488ea43239c171d5cb913bee2edca7416c8475b0` |
| `web/` | Només `.htaccess` a l'arrel | `3d32b2e1a6570fcff11b6125def5a9b0eb0f2503` |
| `intranet/` | Conté `css/` | `f805672633418a40a3fec4344b2012ac2ffb464d` |
| `intranet-alumne/` | No existeix a l'arrel | — |
| `intranet-tutor/` | No existeix a l'arrel | — |
| `documentacio-pendent-validacio/` | Històric preservat | `60237e703a73dc112915a758cc5d8fa2b37a216f` |
| `documentacio/` | Conté únicament un fitxer `.txt` buit | `7c81d3931108050541b86b2ada2b99cd3167fd0d` |
| `00-control/` | Vuit categories ja creades; trasllats progressius fets | `2b7524e714ad0f1f32a3b757b36da29b291cc2a1` |

## Decisions recuperades del pla del 8 d'octubre

- L'estructura de les quatre aplicacions i `sif/` és vinculant.
- La proposta inicial parlava de `documentacio-sense-actualitzar/`; **a main el moviment històric ja es va executar cap a `documentacio-pendent-validacio/`**. El registre de validació del 8/10 acredita **583 rutes relatives preservades i 0 diferències de SHA** entre els commits `f5d9755` i `3990da9`. Aquest resultat no certifica tots els documents afegits posteriorment.
- No fer un segon rename; preservar el destí existent. Cal seguir revisant enllaços, workflows, scripts i assets.
- La divisió de `00-control/` ja està en curs i diversos fitxers històrics mantenen ponts compatibles.
- `main` no és prova de producció; els estats ORIGINAL, ACTUAL PRODUCCIÓ, DESENVOLUPAT i FINAL requereixen fonts separades.

## Concurrència i bloquejos

- `main` no apareix protegit (`protected=false`).
- PR #268 (esborrany) afegeix `documentacio/README.md` i inventaris de baseline. **No modificar aquest mateix document en aquest lot** per evitar conflictes.
- Una altra branca `ci/actualitzar-filtres-documentals-2026-10-08` divergeix de `main` (1 commit endavant, 14 enrere en el moment de la consulta); abans de reutilitzar-la, comprovar què ja està integrat.
- `.github/workflows/intranet-ao-checks.yml` executa `sh codi-drive/intranet-actual/tests/run_ao_checks.sh`. No moure aquesta ruta sense una substitució funcional i el control corresponent.
- `.gitignore` conté exclusions de secrets i configuració, però això no revisa els fitxers ja versionats. Falta auditar contingut i historial sense publicar dades sensibles.
- No hi ha execució verificable de GitHub Actions per a aquest lot.

## Controls creats en aquest lot

1. Script de comparació d'històric `.github/scripts/check-original-immutability.sh`.
2. Workflow preventiu `.github/workflows/original-immutability.yml`, no acreditat en execució real.
3. Política `00-control/01-governanca/politica-preservacio-original-2026-10-09.md`.

**Proves locals sintètiques:** alta nova d'original acceptada; modificació de fitxer original rebutjada; canvi extern acceptat. Validació de parse YAML: OK. Queden pendents les proves reals del workflow, la comprovació completa de secrets, el recompte actual exhaustiu, la validació d'enllaços i la protecció de `main`.

## Següent paquet segur

- Conciliar el PR #268 abans d'editar `documentacio/README.md`.
- Auditar les referències documentals restants i triar un workflow a la vegada per corregir-lo en PR propi; no confondre filtres amb execució de CI.
- Preparar la matriu SHA / diff semàntic entre les quatre carpetes de `original/` i `codi-drive/` sense trasllats d'executables fins validar includes, credencials, permisos, endpoints i proves.
- Quan es completi `original/`, fixar manifest de blobs definitiu i restringir també les altes.
