# PAY-DEV — Conciliar el bloqueig AEAT SCHEMA_AUDIT

**12/11/2026 · diagnòstic de lectura · PR #1688 · cap enviament autoritzat.**

## Què hem pogut explicar

El patró anterior de 145 SQL, 60 registrats, 85 sense registre i un seed pendent coincideix amb una diferència concreta entre el bootstrap inicial i el catàleg actual. El fitxer `sif_dev_full_2026-10-11.sql` conté 60 INSERT al ledger de migracions amb hashes que encara coincideixen. Inclou el seed, però no el seu assentament al ledger de seeds. Aquesta correspondència s'ha comprovat en codi; el JSON V3 compara també els noms i hashes de la BD real.

Un registre coincident no prova que s'executessin correctament totes les instruccions del bootstrap. Aquest ja inclou tres triggers UC010. Si la mateixa BD conserva aquells 60 registres però no mostra aquests triggers amb visibilitat suficient, també falta un efecte d'una migració registrada. El diagnòstic no dedueix si es va ometre durant un import, va fallar o es va eliminar després.

Els 16 triggers estàtics finals protegeixen versions, declaracions, activacions i els seus esdeveniments UC010. No són triggers de `factura`, `factura_registres` o `fiscal_queue`. El recompte de 86 del worker és de `MigrationRunner::inspect()`, que no inspecciona aquests triggers ni l'estat físic del seed.

## Què cal tenir al servidor per obtenir l'informe

La continuació de #1688 actualitza l'inspector existent i incorpora tres dependències de lectura. El manifest PAY les inclou expressament, junt amb les fonts bootstrap/seed que necessita comparar.

| Origen del repositori | Destí PAY-DEV |
| --- | --- |
| `sif/scripts/comvive-sif-migration-drift-inspect.php` | `htdocs/scripts/comvive-sif-migration-drift-inspect.php` |
| `sif/src/Database/MigrationReconciliationPlan.php` | `htdocs/src/Database/MigrationReconciliationPlan.php` |
| `sif/src/Database/MigrationTriggerInventory.php` | `htdocs/src/Database/MigrationTriggerInventory.php` |
| `sif/src/Database/FiscalSeedStateInspector.php` | `htdocs/src/Database/FiscalSeedStateInspector.php` |
| `sif/database/bootstrap/sif_dev_full_2026-10-11.sql` | `htdocs/database/bootstrap/sif_dev_full_2026-10-11.sql` |
| `sif/database/seeds/2026_06_02_000001_seed_sif_core.sql` | `htdocs/database/seeds/2026_06_02_000001_seed_sif_core.sql` |

Les dues fonts SQL es **llegeixen com a text**; no s'importen a phpMyAdmin ni s'executen. Cal conservar el directori complet de migracions corresponent a la versió desplegada, `MigrationRunner.php`, `config/sif.php` i l'autoload existents. No barrejar versions, no copiar secrets i no crear `htdocs/sif/`.

Amb el codi revisat desplegat a DEV, executar una vegada el mateix fitxer privat des de Comvive «Ejecutar un archivo PHP», sense arguments. Recuperar per FTP:

`htdocs/private/logs/sif-migration-drift-last.json`

Ha de declarar `diagnostic_version=SIF_DEV_MIGRATION_DRIFT_V3` i una data UTC nova. No hi ha cap canvi de flag ni compte `root` necessari per a aquestes lectures; si falta visibilitat o lectura, l'informe ho manté pendent.

## Com llegir el resultat

| Camp | Què acredita | Què no acredita |
| --- | --- | --- |
| `migration_ledger` i `total_failed_checks` | Diferències originals de registre, hash i comprovacions codificades | Que totes les migracions estiguin físicament aplicades |
| `worker_schema_gate` | Resultat i abast exacte del gate que continua utilitzant el worker | Autorització operativa ni enviament AEAT |
| `reconciliation_plan.bootstrap_provenance.actual_ledger_exact_match` | Igualtat de noms i hashes reals amb els 60 del bootstrap i les fonts actuals | Que aquell fitxer s'importés o s'executés íntegrament |
| `reconciliation_plan.pending_migrations` | Operacions detectades, elements ja presents i conflictes coneguts de replay per SQL pendent | Equivalència completa, backfill comprovat o permís d'aplicar |
| `trigger_inventory.triggers` | Comparació de taula, moment, operació i tokens del cos dels triggers visibles | Proves de mutació, permisos, visibilitat total ni equivalència del SQL dinàmic |
| `seed_registration` | Registre absent, hash discrepant o registre coincident del seed | Existència o coherència de l'estat de la cadena |
| `seed_state` | Fila única, ordre observat i correspondència amb el final de la cadena | Recomputació de tots els hashes o comprovació de tots els predecessors |
| `diagnostic_complete` / `ok` | Lectures bàsiques del diagnòstic completades | SIF preparat per enviar |

`ready_to_send`, `auto_apply_allowed`, `repair_authorized` i `operational_contract_verified` continuen a `false`. `schema_ready` és un indicador diagnòstic més estricte; no substitueix ni modifica el gate dels scripts AEAT. `PARTIAL_INSPECTION` identifica una secció il·legible o un prerequisit absent, sense ocultar les seccions ja obtingudes.

### Definicions de triggers

`PRESENT_VERIFIED` vol dir només que la metadada i els tokens comparats coincideixen. Es preserven els literals; canviar el text dins de cometes no queda amagat normalitzant espais o majúscules. Una diferència de format no suportada queda `DEFINITION_REVIEW`, encara que un especialista pugui demostrar posteriorment que és equivalent.

Els fitxers que contenen SQL dinàmic generen `DYNAMIC_SQL_REQUIRES_REVIEW`. Es conserva l'inventari de les 16 definicions estàtiques conegudes, però `source_complete=false` i `complete=false`: no s'interpreta el SQL generat com si s'hagués executat. Això és una limitació declarada d'aquest diagnòstic; no és una nova comprovació del worker.

### Estat del seed

`INITIAL_STATE_PRESENT` exigeix cadena buida i estat inicial 0/NULL. `EXISTING_STATE_MATCHES_TAIL` exigeix una única fila ID=1, ordres observats sense buits des d'1 i coincidència d'ordre/hash amb el final. Els dos casos són evidència parcial, no una reparació autoritzada.

Una fila absent quan ja hi ha registres fiscals **no** s'arregla recreant 0/NULL. El seed canònic preserva una fila existent amb `ON DUPLICATE KEY UPDATE LAST_FISCAL_ORDER = LAST_FISCAL_ORDER`; un futur pas de reparació ha d'executar-lo realment amb la cadena acreditada i registrar aquella execució, no inventar una data històrica. Aquesta PR no incorpora cap mode APPLY.

## Per què no executar les 85 migracions de cop

En el complement del bootstrap hi ha 23 fitxers amb ALTER, 10 amb CREATE TRIGGER, dos amb UPDATE i un amb INSERT de backfill; les categories se superposen. Una presència de columna no n'acredita el tipus ni la restricció.

- `2026_10_08_000001_add_aeat_attempt_release_id.sql` afegeix `RELEASE_ID` sense una comprovació genèrica d'existència: si ja hi és, el replay falla per duplicat.
- `2026_10_04_000033_serialize_usoc_validation_by_inscription.sql` afegeix `ACTIVE_ID_INSC` i una clau única: requereix conciliació dels dos efectes.
- `2026_10_08_000003_normalize_uc010_declaration_status.sql` elimina triggers, transforma dades, modifica una restricció i recrea triggers. Una fallada intermèdia pot deixar una migració parcial.

El procés posterior és classificar cada fitxer com a efecte absent, parcial, verificat, substituït per una migració posterior o encara no demostrable; preparar un canvi selectiu amb evidència. El ledger existent només expressa execució i no s'ha d'omplir per equivalència suposada.

## Garanties del worker que s'han revisat

El circuit canònic ja serialitza l'enviament, valida el claim i la còpia del payload contra `factura_registres`, calcula el hash del registre, valida XML/XSD, registra l'intent abans de SOAP i tracta resultats incerts amb REVIEW/HOLD. La comprovació del hash utilitza el `HASH_FACT_ANT` de la mateixa fila: no acredita per si sola el predecessor global ni substitueix una auditoria completa de cadena.

Una futura separació entre auditoria global i contracte operatiu DEV ha de cobrir també els camins d'error: índexs/constraints, intents, evidència, incidents, journal, rectificatives i continuacions. El tall actual no aporta aquesta demostració completa, de manera que els scripts `preflight-aeat-worker.php` i `run-aeat-worker.php` es mantenen intactes.

## Proves i estat de lliurament

Proves nadiues locals amb PHP 8.4.27, sense base de dades ni transport:

```bash
php sif/tests/run-aeat-migration-reconciliation-offline.php
php sif/tests/run-aeat-seed-state-inspector-offline.php
php sif/tests/run-aeat-migration-drift-cli-offline.php
```

Resultats executats: **31/31** casos de conciliació/definicions, **21/21** casos d'estat del seed amb PDO simulat i **7/7** casos de la CLI real en directoris temporals amb BD simulada: **59 PASS, 0 FAIL**. Sintaxi PHP dels set fitxers nous/modificats: **7/7**. Les 150 fonts immutables comprovades contra els blobs GitHub (145 migracions, seed, bootstrap, runner i dos scripts AEAT) són idèntiques. El manifest inclou les sis dependències diagnòstiques una vegada cadascuna.

No hi ha execució MySQL8, DDL, Comvive, SOAP AEAT, SMTP ni desplegament acreditats en aquest torn. El diagnòstic utilitza una consulta agregada de dades InnoDB i rebutja READ-UNCOMMITTED; no pren locks ni transaccions pròpies. No s'han alterat SQL històrics, preflight, worker, factures o registres fiscals.

Decisió/encàrrec: [EXEC-AEAT-MIGRATION-RECONCILIATION-2026-11-12-01](../../00-control/01-governanca/EXEC-AEAT-MIGRATION-RECONCILIATION-2026-11-12-01.md). La continuació de #1688 substitueix la proposta anterior de comparar només noms, preservant l'abast de lectura. Integració a main i desplegament són passos separats.
