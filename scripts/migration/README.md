# Eines de migració: via vigent i antecedents

**Actualització posterior al build C51 (06/11):** [acord explícit de la responsable](../../00-control/01-governanca/DEC-MIGRACIO-SIF-DEV-SUBSTITUCIONS-ACOTADES-2026-11-06-01.md) per substituir únicament els cinc triggers i dos CHECK de la via DEV delimitada. L’excepció general està aprovada; cada destí encara exigeix revisió actual del servidor/pla i permís extern vinculat. Cap SQL real executat, activació, desplegament o merge.

La font executable qualificada continua essent el commit `1ab5b6493a00a7bcecf24f4ee03998f1e399c534`, ZIP SHA-256 `76ecf74acb8bfee812ec9eea6135d30aeeac8c91bd34850776f0c465d21b3cde` i perfil `current91-c51` SHA-256 `e6d5d88bfcd755f2b673a4020c4f80a1db27bee4f09a5f7bf5ab5eaeee5d6302`. Un HEAD documental posterior no substitueix aquests bytes.

**Text històric qualificat al build:** es conserva íntegrament a continuació. La seva pendència d’aprovació queda SUPERADA només per l’excepció finita d’aquests set objectes; el permís del pla físic concret i la resta de límits continuen vigents.

**C51 — via d’aplicació preparada (06/11):** [guia d’aplicació controlada de les quatre BD](../../documentacio/07-operacio-i-desplegaments/GUIA-MIGRACIO-4BD-C51-APLICACIO-2026-11-06.md). Mateix MigrationRunner i ledger, sense seeds; substitucions limitades a cinc triggers i dos CHECKs amb permís explícit vinculat al destí. Preparació i assaig separats de l’aprovació pendent de l’excepció a DEV; cap SQL real ni activació. C50 es conserva com a reproducció anterior.

**Continuació C50 (05/11; preparació qualificada en branca):** [guia ordenada de migració de les quatre BD](../../documentacio/07-operacio-i-desplegaments/GUIA-MIGRACIO-4BD-C50-2026-11-05.md). La preparació C50 està qualificada amb la font i el perfil finals R7: 171 proves de font/comparador, prepare, verify i comparació offline completats amb sortida 0. Els vuit productors natius, en els contextos reals C46/R3/R4/R5, acrediten 374 documents SIF (335+39), 368 vincles WEB, nou anotacions de duplicats i tres de llinatge; el lector global acredita 64.351 identitats exactes. El postflight final de les quatre BD ha acabat en REVIEW vàlid (sortida 2), amb els complements de preservació i rols coneguts acotats a la guia; el report genèric i els seus recomptes desconeguts es conserven. Les 121 SL continuen només a GESTIO, sis vincles WEB resten ajornats i els 31 casos administratius coneguts continuen protegits. Els segells de transport i extracció són externs al ZIP. DEV, CI remota, hosting i el guard no lliscant del prefix superior a 14 requereixen els controls posteriors revisats. Aquesta qualificació no recertifica tot el material fiscal antic ni implica que totes les taules estiguin poblades.

**Antecedent conservat:** la descripció següent correspon al procediment anterior; l’ordre i l’estat actuals es consulten a la guia C50. Es mantenen MigrationRunner, el registre natural de migracions i els importadors propietaris existents.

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
