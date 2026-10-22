# UC-053 — UML contrastat ACTUAL / candidat / objectiu (20/10/2026)

**Fonts:** `main@2e896a69ed75921cf65d157b1264f8590341eec5` (reconsultat a `d195e5a2b8d5057ab6bccd0eb3c6e5841db9341a`, sense canvis UC-053 en el tram), #918 (recorregut per item), #992 (UC-082 lots), #946 (UC-047 resum versionat), #1027 (gate econòmic), #1021 (proves), decisions DEC-GOV-2026-10-11-01 i DEC-UC082-REPARTIMENT-PER-ID-2026-10-18-01. Els diagrames descriuen codi i contractes revisats, no proves E2E. **PARCIAL / NO-GO.** No publicar com a UML d'ACTUAL PRODUCCIÓ sense contrastar hashes de desplegament.

## 1. Casos i responsabilitats — main vs candidat

```mermaid
flowchart LR
  Op["Operador privat autoritzat"]
  Legacy["WEB: inscripcions i projecció acadèmica"]
  SIF["SIF: factures, fact_rels i cobraments"]
  subgraph Main["main — funcionalitat ja integrada"]
    TPV["UC-025: conciliació TPV específica"]
    Sync["UC-047 preexistent: resum legacy"]
    Ledger["Esquema de runs/items de conciliació"]
  end
  subgraph Branca["Candidats NO integrats"]
    Batch["UC-082 #992: capturar run i items"]
    Item["UC-053 #918: inspeccionar i resoldre per item"]
    Recovery["UC-047 #946: resum versionat recuperable"]
    Gate["UC-082 #1027: cobertura econòmica"]
  end
  SIF --> TPV
  SIF --> Sync
  Sync --> Legacy
  SIF --> Batch
  Legacy --> Batch
  Batch --> Ledger
  Ledger --> Item
  Op --> Item
  SIF --> Item
  Legacy --> Item
  Item -.->|"Només resum elegible"| Recovery
  Recovery --> Legacy
  Item -.->|"Preview sense mutar"| Gate
```

El ledger TPV que existeix a main **no** és, per si sol, un lot UC-082 ni implementa UC-053. El productor de run/ítems és #992; la resolució per item #918 consumeix `LEGACY_IDENTITY` congelat, mai el crea. La reparació de resum #946 és una dependència invocada de manera acotada, no un segon escriptor fiscal. Cap component candidat es representa com desplegat.

## 2. Diagrama de classes — estat DESENVOLUPAT en #918 (no main)

```mermaid
classDiagram
  class SifLegacyReconciliationService {
    +preview(scope, actor) array
    +inspect(uuid, actor) array
    +resolve(uuid, expectedVersion, action, reason, actor) array
  }
  class LegacyDivergenceSnapshotInspector {
    +inspect(snapshot) array
  }
  class PdoLegacyDivergenceSource {
    +read(scope) array
    -versionedSummaryAvailable() bool
  }
  class LegacyDivergenceSource {
    <<interface>>
    +read(scope) array
  }
  class PdoLegacyDivergenceStore {
    +locked(identity, callback) mixed
    +atomic(callback) mixed
    +item(uuid) array
    +receipt(uuid) array
    +requested(event) void
    +finish(item, event) void
  }
  class LegacyDivergenceStore {
    <<interface>>
  }
  class LegacyDivergenceSummaryRecovery {
    +__invoke(diagnostic, actor) array
  }
  class LegacyVersionedSummaryEvidence {
    +classify(snapshot, invoice, uuid, enrollmentId) array
  }
  class LegacySharedEnrollmentEconomicVerifier {
    +inspect(capture) array
  }
  class PdoLegacySharedEnrollmentEconomicSource {
    +read(scope, environment) array
  }
  SifLegacyReconciliationService --> LegacyDivergenceSource : Read-only SIF/WEB
  SifLegacyReconciliationService --> LegacyDivergenceStore : Lock/intent/terminal
  SifLegacyReconciliationService --> LegacyDivergenceSnapshotInspector : Comparació
  SifLegacyReconciliationService ..> LegacyDivergenceSummaryRecovery : Delegació opcional
  PdoLegacyDivergenceSource ..|> LegacyDivergenceSource
  PdoLegacyDivergenceStore ..|> LegacyDivergenceStore
  LegacyDivergenceSnapshotInspector --> LegacyVersionedSummaryEvidence
  PdoLegacySharedEnrollmentEconomicSource --> LegacySharedEnrollmentEconomicVerifier : Captura autoritativa
```

**Absències del diagrama (intencionades):** no hi ha classes UC-053 de creació de factures, CHARGE, REFUND, notificacions, AEAT, PDF ni tancament global; no són operacions d'aquest servei. El controlador HTTP per a resoldre UC-053 i la pantalla Intranet final tampoc existeixen en #918. El panell `/sif/reconciliacio/` de #992 és per a consulta/revalidació de lot UC-082, no prova d'una UI d'operacions UC-053.

## 3. Activitat per canal real — CLI privada #918

```mermaid
flowchart TD
  A["Entrada JSON CLI: preview / inspect / resolve / preview_shared_economic"]
  B{"Acció, identitats i camps vàlids?"}
  C{"DEV/PRE físics, actor i rols autoritzats?"}
  D{"resolve --apply?"}
  E["Inspect item UC-082 complet i congelat"]
  F{"Versió, run i empremtes concorden?"}
  G["Lock UUID_ITEM + buscar rebut terminal"]
  H{"Existeix rebut idempotent?"}
  I["Commit REQUESTED a sif_audit_event"]
  J["Llegir SIF + WEB en RR / READ ONLY amb InnoDB"]
  K{"Només resum absent i recuperable?"}
  L["Delegar a UC-047 #946; no tocar fiscalitat"]
  M["Dues relectures + classificació + hash"]
  N{"Dimensions completes i estables?"}
  O["Commit atòmic de resolució d'item + event terminal"]
  P["RESOLVED només dimensions verificades"]
  Q["PENDING / REVIEW_REQUIRED; conservar evidència"]
  R["Denegar, no crear cap efecte"]
  S["Retornar rebut sense reexecutar"]
  A --> B
  B -- No --> R
  B -- Sí --> C
  C -- No --> R
  C -- Sí, resolve --> D
  D -- No --> R
  D -- Sí --> E
  E --> F
  F -- No --> R
  F -- Sí --> G
  G --> H
  H -- Sí --> S
  H -- No --> I
  I --> J
  J --> K
  K -- Sí, RECOVER_SUMMARY --> L
  K -- No --> M
  L --> M
  M --> N
  N -- Sí --> O
  N -- No --> O
  O --> P
  O --> Q
```

**Llegenda:** `preview` és read-only; `inspect` llegeix l'item sense necessitat de WEB; `preview_shared_economic` consulta les dues fonts read-only. Per tant les tres accions **no** segueixen el camí `resolve --apply` ni escriuen events. El camí del gràfic després de la bifurcació `resolve` és exclusiu de resolució. Si falla el commit `REQUESTED`, no s'executa UC-047. Si WEB confirma però SIF no arriba a guardar terminal, el reintent rellegeix primer i evita tornar a projectar si ja concorda.

## 4. Màquina d'estats d'item i d'auditoria

```mermaid
stateDiagram-v2
  [*] --> PENDING: Item UC-082 creat
  PENDING --> PENDING: RECHECK amb conflicte, relectura no estable o falta de font
  PENDING --> RESOLVED: Dues lectures compatibles + terminal atòmic
  RESOLVED --> RESOLVED: Replay idempotent (no nova lectura)
  RESOLVED --> PENDING: Nova petició detecta divergència
```

`REQUESTED` és un **event immutable anterior** a la possible recuperació WEB; **no** és un valor transitori de `reconciliation_item.RESOLUTION_STATUS`. La resolució final es reflecteix en camps d'item i event terminal a la mateixa transacció SIF. El rebuda/reutilització d'un intent no tanca un sentinella agregat ni el cas UC-081.

## 5. Persistència i proves per frontera

| Frontera | Regla verificable al codi | Proves disponibles / deute |
| --- | --- | --- |
| CLI i configuració | Privada; `--apply` per resolve; parelles DEV/PRE; rols per servidor | `sif/tests/Contract/uc053_cli_contract_test.py`; nominal amb config **NO EXECUTAT** |
| Run i item | Consumeix `LEGACY_IDENTITY` / `COMPLETED` de #992; conserva JSON congelat i hash | `run-uc053-pdo-boundaries-no-db.php`; compatibilitat real MySQL **NO EXECUTADA** |
| Lectors SIF/WEB | Sessions diferents, RR + READ ONLY, InnoDB, scope limitat i hashes | `run-uc053-versioned-source-no-db.php` i `run-uc053-shared-source-no-db.php`; regressió esquema 6 taules afegida 20/10 **PENDENT D'EXECUTAR** |
| Resum UC-047 | Revisió, estat WEB/historial i checkpoint SIF; notes són històric | `run-uc053-versioned-evidence-pure.php`; MySQL i #946 combinada **NO EXECUTAT** |
| Resolució i recuperació | Lock, intent durable, dues relectures, terminal atòmic, idempotència | `run-uc053-workflow-no-db.php`; caigudes entre hosts **NO EXECUTAT** |
| Economia GRUP/PACK | ID ASC i cents sobre ingressos confirmats, sense proporcions inferides | `run-uc053-shared-economic-no-db.php`; origen autenticat/casos lifecycle **PENDENTS** |
| Cobertura d'inventaris | FULL vs RELATIONS_ONLY i recompte 1 per ítem | `run-uc053-inspector-compatibility-no-db.php` i #1021 `uc053_detail_summary_contract.php`; cap PASS nou acreditat en aquest tall |
| Comunicacions / AEAT / PDF | UC-053 no envia notificacions ni crea documents fiscals | Proves de domini fora d'abast; no convertir-les en PASS d'UC-053 |

## 6. Objectiu no implementat íntegrament

La pantalla d'investigació/gestió a Intranet principal, l'autorització HTTP i la traça distribuïda transversal figuren als [UML històrics](../../../documentacio-pendent-validacio/07-uml-integrat/uc-053-detectar-resoldre-divergencies.md) com a **disseny**; no s'han promocionat a codi ni declarats actuals. Aquest document només revalida els components i activitats comprovats de la CLI candidata i identifica aquests buits. **SUPERADA PER aquest dossier** l'afirmació històrica que no hi ha cap `SifLegacyReconciliationService` desenvolupat; la seva existència en #918 no fa existir la resta del flux final, ni autoritza reparacions fiscals automàtiques.

**No s'han executat proves PHP, SQL ni d'entorn en aquesta redacció documental.** Aquest UML no suposa cap merge, migració, flag o desplegament.