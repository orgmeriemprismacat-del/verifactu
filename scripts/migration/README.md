# Eines de migració: via vigent i antecedents

El [procediment consolidat de #1410](../../documentacio/05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md)
és l'índex operatiu actual. Distingeix preparació offline, estructura revisada,
lots no fiscals, postflight complet de projeccions copiables, IDPAG, permisos i
handoff UC011. No autoritza SQL a DEV/producció ni declara la migració completa.

- `4bd-2026-10-29/`: generadors i executor incremental, diagnòstics i composició
  amb els propietaris existents. No escriu SIF o permisos RBAC des dels lots.
- `prepare_intra_rbac_backfill.py`: únic generador RBAC revisable sobre el destí
  actual; no és un autoritzador runtime ni un executor automàtic.
- `4bd-2026-10-29/snapshot_conflict_resolution.py`: reconstrueix conflictes
  inicials i en comprova la coincidència actual; no accepta divergències ni
  modifica manifests. [Contracte i abast](../../documentacio/05-bases-de-dades/MIGRACIO-REVISIO-CONFLICTES-SNAPSHOT-2026-10-29.md).
- `4bd-2026-10-29/prepare_private_divergence_dossier.py`: PK i camps divergents
  per a revisió privada, amb credencials redactades; cap SQL corrector o aprovació.
- `4bd-2026-10-29/reconcile_current_references.py` i `02_declared_fk_orphan_queries_readonly.sql`:
  comparació de referències originals/destí i generació SELECT-only de FK físiques;
  cobertura parcial explícita, sense inferir FK o acceptació global.
- `copy_web_production_to_development.php` i el manifest11/10: copiador antic de
  destinacions buides, amb àmbit antic. No és la via del circuit incremental actual.
- `structure-2026-10-29/`: exports i SQL anteriors conservats com a antecedent.
  Els SQL autònoms SIF no són una via d'aplicació compatible amb el ledger.
- Nucli SIF: `sif/src/Database/MigrationRunner.php`. El nou
  `sif/scripts/plan-structure-migrations.php` només compon plans i inspectors de
  lectura; no executa migracions/seeds, no substitueix el runner ni adopta ledger.

Els dumps, CSV, deltes, reports i journals amb dades reals han d'estar fora del
repositori i del DocumentRoot. No barrejar bootstrap legacy, schema-next i
migració incremental sobre dades existents.
