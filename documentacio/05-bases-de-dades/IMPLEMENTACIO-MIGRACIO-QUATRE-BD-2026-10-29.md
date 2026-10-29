# Implementació incremental WEB / GESTIO / INTRA / SIF — 29/10/2026

**Main base verificat:** `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`.
**Candidata:** PR #1405, DRAFT. Cap DDL/DML aplicat a cap servidor.
**Decisió:** [DEC-MIGRACIONS-4BD-DELTA-2026-10-29-01](../../00-control/01-governanca/DEC-MIGRACIONS-4BD-DELTA-2026-10-29-01.md).

## 1. Contrastos físics de dumps aportats

| Entorn | Taules al dump | Dades històriques i operatives |
| --- | ---: | --- |
| WEB_DEV | 68 | Model del codi anterior requereix 21 taules i 9 camps additius |
| GESTIO_DEV | 14 | 1 taula de staging pendent; `estat` encara MyISAM |
| INTRA_DEV | 17 | 11 taules legacy comunes sense registres, sis operatives noves |
| SIF_DEV | 95 | ledger 58; catàleg actual de 145 migracions |
| gestio (font) | 81 | MyISAM, restauració congelada obligatòria |
| intranet_prisma (font) | 14 | MyISAM; 11 taules comunes amb 1.896 files |

Les 58 migracions del SIF que es van contrastar amb el
snapshot antic mantenen **exactament els 58 blobs Git** al
main actual. De les 145 migracions, **87 no apareixen al
ledger del dump**. Aquesta dada NO acredita que les 87 DDL
siguen pendents físicament: inspeccionar efectes parcials.

[Inventari de les 87 candidatures](diagnostics/2026_10_29_sif_87_migrations_missing_from_snapshot_ledger.json)
i [SQL de consulta sense escriptura](../../sif/database/diagnostics/2026_10_29_missing_87_ledger_readonly.sql).

## 2. Font correcta i mapa de dades

- `gestio_snapshot_20261028` (restauració de gestio): 63
  taules cap a WEB_DEV i 14 cap a GESTIO_DEV.
- `intranet_snapshot_20261028`: 11 taules cap a INTRA_DEV;
  1.896 files històriques al dump. `motiu_canvi` ja
  conté els sis camps moderns i no es reinventa l'event SIF.
- `facts_rels` històrica NO es copia a `web.fact_rels`.
  És buida al dump original i el seu staging és
  `gestio_dev.legacy_facts_rels_snapshot`.
- Exclosos expressament del traspàs:
  `calendari_moduls`, `model_calendaris`, `xerrades`.
  Sense DROP sobre la font, sense tocar dades que hi romanguin.
- `intranet_prisma.apartats_` conté 91 files i no és
  la mateixa taula que `apartats` (109 files). Es
  prepara un staging opcional **review_only**, però cap
  permís o menú actiu s'altera sense decisió.

## 3. Codi executable nou a GitHub

- [plan_verified_four_db_20261029.cjs](../../scripts/migration/plan_verified_four_db_20261029.cjs):
  mapatge exacte de les 88 taules històriques i
  bloqueig si l'origen no és privat, el destí no és
  InnoDB, o no coincideixen PK, tipus o procedència.
- [build_verified_four_db_package_20261029.cjs](../../scripts/migration/build_verified_four_db_package_20261029.cjs):
  genera SQL **offline**, amb 25 CSV privats exportats
  d'information_schema i els SHA-256 de les dues fonts.
  Només escriu SQL fora del repositori i quan no hi ha
  blockers; mai fa cap connexió al servidor.
- [snapshot_delta_planner.cjs](../../scripts/migration/snapshot_delta_planner.cjs):
  admet fonts gestio/intranet 28/10 i destinació intra_dev
  a més dels entorns anteriors. Bloqueja bases de producció.
- [Consulta INTRA rols](../../scripts/migration/2026_10_29_intra_role_sources_readonly.sql):
  classifica rols desconeguts i cadenes malformades abans
  d'autoritzar cap grant.
- [Backfill rols candidat](../../scripts/migration/review_only/2026_10_29_intra_user_role_guarded.sql):
  no se'n deriva cap dret si existeixen rols sense definir.
- [Conversió `gestio_dev.estat` candidata](../../scripts/migration/review_only/2026_10_29_gestio_estat_convert_innodb_guarded.sql):
  requereix autorització expressa, backup, lock review.
- [Arxiu separat `apartats_`](../../scripts/migration/review_only/2026_10_29_intra_legacy_apartats_snapshot_guarded.sql):
  preparat, però pendent decisió d'activació.

El conjunt de SQL de dades materialitzats de l'export privat
es lliura fora de GitHub: **88 candidates V2**, amb source
SHA256, nombre de files de la font, guard MySQL strict,
PK/shape, FK/UNIQUE checks, comparació de valors existents
i comprovació posterior. No es versionen dumps amb PII.

## 4. Ordre de dependències — cap aplicació real autoritzada

1. Congelar les fonts i verificar SHA256 i backup/restore de
   les quatre DEV i dels dos snapshots privats.
2. Reconciliar estructures de WEB (21 taules, 9 camps):
   utilitzar els **26 SQL canònics** de
   `web/database/migrations/`, comprovant cada efecte
   abans de tornar a intentar una migració parcial.
3. Crear staging a GESTIO i revisar si s'autoritza
   l'arxiu opcional d'apartats. Convertir el motor MyISAM
   de `gestio_dev.estat` només després de prova.
4. Contrastar en SIF els **87** fitxers amb
   `sif_schema_migration` i `information_schema`.
   Usar MigrationRunner canònic sobre DDL compatibles;
   NO reconstruir factures ni reemissions.
5. Restaurar fonts privades al mateix servidor SQL que
   els destins, amb writers aturats; generar plan amb
   els 25 CSV i revisió de col·lacions.
6. Aplicar per ordre un delta transaccional només
   després de `existing_conflicts=0`; comprovar després
   `still_missing=0` i `still_conflicting=0`,
   i fer una segona passada sense insercions noves.
7. Revisar les assignacions INTRA únicament després de
   tancar codis de rol 10,11,12,72 i els tokens malformats;
   no deduir permisos de formularis legacy.
8. Validar E2E CURS/PACK/GRUP, pagament fraccionat,
   descomptes, PDF/QR, cues i projecció WEB amb proves
   separades després d'aplicar físicament els esquemes.

**Bloquejos explícits del V2:** `gestio_dev.estat`
MyISAM i `gestio_dev.factures.import` FLOAT→DECIMAL.
Cap regla fiscal nova ni cap autorització de conversió
implícita.

## 5. Evidència real i pendents

- **8/8 proves Python nadiues PASS**, sobre un paquet
  de 88 SQL generats des dels dumps carregats; cap MySQL.
- **7/7 proves pures JavaScript PASS** en un harness V8
  amb mock de `node:crypto`; no equival a Node CLI/CI.
- **58/58 blobs migració ja registrats a l'antic ledger
  sense canvi** entre base auditada del 16/10 i main actual.
- **No executades:** proves MySQL8, charset/collation de
  files reals en destí, duplicate unique indexes, concurrència,
  reexecució real, integració HTTP, REDSYS o AEAT.
- **No autoritzat:** merge a main, FTP, DDL, configuració
  o flags, o enviaments fiscalment efectius.

Estat: **IMPLEMENTAT EN BRANCA + PROVAT EN UNITATS PURS**;
encara **NO VERIFICAT SOBRE MySQL8 / NO DESPLEGAT**.

## 6. Continuació del 29/10: dades reals, permisos i cens d'origen

**Contrast de les 88 taules històriques contra els dumps congelats
aportats, sense cap MySQL connectat:**

- **3.140 claus primàries absents al destí:** 294 WEB / 950 GESTIO /
  1.896 INTRA. Afecten 38 taules, sense PK identificades només al destí
  entre aquests 88 mapatges. Això prova absències del dump, no dóna
  permís de traspassar sense preflight físic.
- **1.010 discrepàncies de text preliminars en 20 taules** amb la
  mateixa PK. Provenen d'un parser local de dumps (valors de columnes
  comunes), **NO** d'una comparació de col·lació, FLOAT/DECIMAL i
  semàntica SQL de MySQL 8. Revalidar-les amb SELECT NULL-safe al
  servidor abans d'atribuir conflictes.
- CSV agregat (només recomptes):
  [diferències detectades](diagnostics/2026_10_29_reconciliacio_pk_i_valors_dumps_4bd.csv).
  La resta de taules, sense diferència textual preliminar ni PK absent,
  no són per això una prova de certificació fiscal.
- Dump original gestio: **81 taules i 570.194 tuples** comptades,
  incloent taules excloses.
  Dump intranet_prisma: **14 taules i 4.240 tuples**,
  incloent taules excloses i l'arxiu apartats_.

**Correcció d'un error de codi:** la candidata anterior
review_only/2026_10_29_intra_user_role_guarded.sql contenia
fragments duplicats i un JSON_TABLE incomplet. Substituïda
per SQL coherent amb **4 proves estàtiques PASS** en harness JS.
Bloqueja expressions malformades, IDs inexistents 10/11/12/72,
duplicats i el rol 0 de semàntica ambigua. No autoritza cap dret,
ni altera intra_role_permission ni intra_apartat_permission.
[Matriu de resolucions pendent d'aprovació](../../scripts/migration/review_only/2026_10_29_intra_acl_role_resolution_template.csv).

**Enduriment del generador JS versionat:**
count_phpmyadmin_rows_20261029.cjs compta també taules sense INSERT
i rebutja formats d'origen incompatibles.
build_verified_four_db_package_20261029.cjs verifica el SHA
abans/després del cens. plan_verified_four_db_20261029.cjs
exigeix recompte per taula i snapshot_delta_planner.cjs
incorpora COUNT(*)=recompte_revisat com a guard als INSERT.
El cens dels dos dumps reals s'ha executat localment en Node 22;
les noves proves estan versionades, però no s'ha executat MySQL 8.

**SIF és independent:** 58 entrades registrades al ledger i
145 fitxers SQL canònics, amb 87 candidats pendents de confrontar
amb l'esquema físic. No crear factures, càrrecs, hashes, registres
AEAT ni cues per omplir artificialment el SIF.

**Estat:** IMPLEMENTAT a la candidata i controlat amb proves
d'unitat/estàtiques, **NO PROVAT EN MYSQL 8 / NO DESPLEGAT**.
