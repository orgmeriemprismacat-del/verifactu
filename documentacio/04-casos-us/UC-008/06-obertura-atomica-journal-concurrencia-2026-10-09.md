# UC-008 · Obertura atòmica, historial OPEN i idempotència

Data: **09/10/2026**. Lot aïllat del candidat [#236](https://github.com/orgmeriemprismacat-del/verifactu/pull/236) que **no** incorpora la reconciliació AEAT ni altres serveis compartits.

## Troballa real

En `main`, `IncidentLifecycleService::open()` **ja** creava la incidència i una acció `OPEN` dins de `TransactionRunner::run()`, per tant aquesta via **ja tenia atomicitat transaccional**. Però `IncidentRepository::open()` (via llegat) només cridava `openDetailed()` i no escrivia `sif_incident_action`; podia quedar una incidència sense historial inicial. El repositori d'accions tampoc feia `SELECT ... FOR UPDATE` en la recuperació d'un `1062` després d'un snapshot MySQL REPEATABLE READ, a diferència del repositori d'incidències, que ja ho fa.

## Correcció implementada a la branca

- `sif/src/Repository/IncidentRepository.php`: només substitució de la crida de `open()` a `openDetailedWithJournal()` i inserció del mètode candidat de #236. El mètode obre/commita/rollback si és propietari de transacció; si el `PDO` ja té una transacció, la deixa al propietari exterior. Al crear un incident nou, afegeix una sola acció immutable `OPEN` amb clau d'acció derivada de la d'alta (o UUID si no n'hi ha).
- `sif/src/Service/IncidentLifecycleService.php`: només substitució de `open()` per la delegació al mètode atòmic. Manté `TransactionRunner`, identificació d'actor, rols, validacions i segon intent després de `1062`, ara sense duplicar el codi de l'append. La resta de mètodes de la classe no s'han tocat.
- `sif/src/Repository/IncidentActionRepository.php`: la recuperació de col·lisió de clau única incorpora current read `FOR UPDATE`, per veure una acció inserida per una transacció concurrent ja confirmada. No canvia la normalització ni el càlcul del hash d'idempotència.
- `sif/tests/Integration/IncidentOpenJournalAtomicTest.php`: cinc proves DB (obertura llegat, rollback si falla el journal, transacció externa, reutilització idempotent, actor gestor).
- `sif/tests/Integration/IncidentConcurrencyTest.php` i `sif/tests/Support/ConcurrentIncidentWorker.php`: afegeixen un cas de dues assignacions concurrents amb la mateixa clau, que han de produir una sola acció i una reutilització.
- `sif/tests/run-uc008-atomic-contracts.php` + workflow `.github/workflows/uc008-atomic-journal.yml`: comprovació no-DB de contractes i lint PHP.

## Invariants que cal verificar en MySQL 8

| Invariant | Evidència prevista |
|---|---|
| Alta llegat i journal OPEN | 1 incidència, 1 acció `OPEN`, actor `sif-system`, rol `SYSTEM` |
| Error d'append | Rollback de l'alta i de l'acció; 0 registres a totes dues taules |
| Transacció externa | El repositori no commita: rollback del caller desfà els 2 registres |
| Repetició idempotent | Mateix `incident_id`/UUID; 1 sola acció i `reused=true` |
| Concurrència | 2 workers mateix key: 1 alta, 1 reutilització, 1 fila journal |
| Sense efectes fiscals nous | `resolveAeatQueueReview()` intacte; cap canvi de worker o payload AEAT/Redsys |

El test `TestDatabase::fresh()` és destructiu **només** sobre una BD MySQL aïllada configurada explícitament amb `SIF_ENV=test`. **Mai executar els tests d'integració contra PRE/PROD**. L'actual infraestructura Actions produeix jobs amb `steps=null`, per la qual cosa no se'n pot derivar que MySQL s'hagi provat.

## Límits i decisions per a la integració

- `openDetailed()` segueix com a primitiva de repositori usada per altres casos; les crides directes a aquesta primitiva **no adquireixen automàticament un journal**. Cal inventariar els callers i decidir si han d'usar `openDetailedWithJournal()`. Evitar reescriure altres UCs sense auditoria.
- `openDetailedWithJournal()` si s'executa dins una transacció aliena **no en pot fer rollback global**, així que el caller l'ha de gestionar correctament.
- Si ja existeix una incidència anterior sense OPEN i la crida reusa la clau, **no fa backfill** de l'historial antic. La reconciliació històrica és una operació distinta que requereix control.
- El mètode d'AEAT `resolveAeatQueueReview()` i la resta del `IncidentRepository` han de conservar exactament el contingut de `main`, a diferència de #236, on es canvien. No portar la nova gestió AEAT sense el seu cas d'ús.
- Altres PR #315 (intranet) i #347 (URL panell) continuen DRAFT. No suposar codi desplegat.
- Abans de merge, exigir `php -l`, test no-DB i suite MySQL de la UC-008, revisió de concurrència, diff contra el `main` més recent i absència de regressions. **NO-GO de producció** mentre manquin proves i acceptació PRE.

## Com executar

```bash
php sif/tests/run-uc008-atomic-contracts.php
# En BD MySQL test aïllada, amb SIF_ENV=test i DSN explícit de proves:
php sif/tests/run-tests.php
```

La suite completa inclou totes les UCs, però el procés de BD neteja dades de test. Els resultats no s'han de marcar com a PASS fins disposar dels logs reals.


## Reconciliació efectiva cap a main — 11/10/2026

A diferència de l'esborrany #358, **no s'ha canviat `IncidentLifecycleService::open()`**: el `main` actual ja conserva l'alta i l'acció `OPEN` dins `TransactionRunner`, i ja conté les projeccions `publicIncident` / `publicAction` integrades via #583. Portar el refactor sencer podia sobreescriure els permisos d'actor i la configuració d'idempotència d'aquest servei. S'ha promogut només `IncidentRepository::openDetailedWithJournal()` per al caller llegat, la lectura bloquejant de `IncidentActionRepository` i els tests de concurrència. El runner de contractes reflecteix aquesta distinció. S'han afegit també les garanties de resultat terminal de Redsys de #314; les proves MySQL i E2E continuen sense evidència executada.
