# UC-008 · Represa de l'auditoria i dependències d'integració (10/10/2026)

> **Tall immutable analitzat:** `main@d2f361a75d02f614915fb9db4f1d2b7a24b5816f` (commit 10/10/2026 02:05:58 UTC). **Estat: auditoria estàtica contrastada / integració funcional NO FETA / CI i PRE NO VERIFICADES al tall.** Aquesta nota complementa `README.md`, `01-tracabilitat.md`, `02-uml-actual-final.md` i `03-proves-evidencies.md`; no els substitueix. No afirma cap deploy.

## 1. Continuïtat sense duplicar

- L'auditoria documental anterior ja es va integrar mitjançant [PR #304](https://github.com/orgmeriemprismacat-del/verifactu/pull/304), merge `9501a9479dcb99773cc85ae50c06fdb117b7d846`. La branca històrica `audit/uc-008-reconciliacio-2026-10-09` **no s'ha de re-fusionar**.
- `main` ha avançat **163 commits** des del tall `eda2f15fb6dc3bef8a3d78313e5f86b4d905e660` que figura a les fitxes anteriors. Els SHA de blobs SIF d'aquest document s'han rellegit a `main` en aquest tall; altres parts del repositori poden haver canviat.
- La fitxa v1.6 és a `documentacio-pendent-validacio/06-fitxes-funcionals/uc-008.md` (blob `8f7b41496ee1c7e8a900d76f671d0bace846af34`). **Històrica**: l'etiqueta CODE_COMPLETE de la fitxa no verifica ni el HEAD actual ni producció.
- Els UML vigents de treball són a `documentacio/04-casos-us/UC-008/02-uml-actual-final.md` (blob `c265708d43591cff1b2b28357f308c740b25357e`). No crear un segon conjunt a `UC-001`: aquesta ruta correspon a un altre cas d'ús.

## 2. Quatre estats — informació realment disponible

| Estat | Evidència i límit |
| --- | --- |
| ORIGINAL | Existeix `original/intranet/` (95 entrades a l'arrel consultades), sense `sif-verifactu.php` a l'arrel. No és una captura completa de la UC-008 SIF ni prova de producció. **No tocar.** |
| ACTUAL PRODUCCIÓ | **NO VERIFICAT**: no hi ha en aquest tall fingerprint de runtime, host, BD, migració aplicada, rols, secrets, `apartats` ni versió d'assets desplegats. |
| DESENVOLUPAT | `sif/` implementa API/panell/lifecycle; la intranet candidata segueix a `codi-drive/intranet-actual/` i la integració endurida en PR separades. `intranet/sif-verifactu.php` **no existeix a main** al tall comprovat. |
| FINAL | Panell oficial amb gestió autoritzada; intranet read-only, same-origin i PRE/PROD separades; capçalera + `OPEN` atòmics en tots els productors, idempotència clau+payload, cap informació de claus/hash a list/view, proves reals i acceptació en PRE. **Objectiu encara no verificat.** |

## 3. Traçabilitat de codi al HEAD de referència

| Acció/contracte | Fitxer, funció i línies a main | Blob verificat | Prova necessària |
| --- | --- | --- | --- |
| Llegir llista | `sif/src/Service/IncidentLifecycleService.php::list` l.27–37 → `IncidentRepository::list` l.202–240, `SELECT * FROM errors_verifactu` l.231 | service `1def8ffda4662433af23926052ef1bdc07a8b629`; repo `f10abc38d1048dfb19e360e2499a6b98331b956f` | Contracte de camps retornats, lectura i rol |
| Veure detall i journal | `IncidentLifecycleService::view` l.49–62 → `IncidentActionRepository::listForIncident` l.137–151, `SELECT * FROM sif_incident_action` l.144 | action repo `afab9cae71f585526c7c27835f4a0385c9b9d786` | No exposar `IDEMPOTENCY_KEY`, `IDEMPOTENCY_PAYLOAD_HASH`, `PAYLOAD_HASH` |
| Obrir via API | `sif/public/api/incidents/manage.php` POST-only (l.16+) → `IncidentLifecycleService::open` l.64–125 | API `0cdb49140f8eaa9ae5c45febd11a4bc3bde55773` | HMAC/anti-replay/rol; UNIQUE concurrent; rollback i journal inicial |
| Obrir via legacy | `IncidentRepository::open` l.16–39 → `openDetailed` l.41–183; no escriu journal inicial en el camí legacy del tall | repo `f10abc38d1048dfb19e360e2499a6b98331b956f` | Un `OPEN` per incidència i idempotència exacta |
| Consulta i mutació al panell | `sif/public/sif/incidencies/index.php`, `app.js`, `actions.php` (POST, sessió i CSRF a l.14–27) | UI `c85255ee5df1937e11043533c868e9b387939c6b`; JS `fbc5a23ef80e5dfee913f16beeb5091ce6820e9f`; actions `a3b3d80685a3ce9562b38441fe6f266640d201f7` | Resum/llista/detall/assign/evidència/resolve/dismiss/reopen + URL d'entorn |
| Migració de lifecycle | `sif/database/migrations/2026_09_29_000010_add_incident_lifecycle.sql` l.1–27 | `f46960e3f1e831b1bda3584bd7b0ccf26fda1703` | Verificar existència d'índexs UNIQUE i estructura en MySQL PRE, sense reexecutar cegament |

**Diferència confirmada:** `IncidentLifecycleService::open()` ja agrupa l'alta i l'acció `OPEN` en `TransactionRunner`; això **no** cobreix la crida legacy `IncidentRepository::open()` ni tots els workers que criden `openDetailed()`. La mutació transversal proposada a #358 requereix regressió amb UC-003/UC-004/AEAT. **No s'ha executat cap prova nova en aquesta represa.**

## 4. PR obertes: dependències i ordre segur

| PR | Branca / base | Contrast contra el main d'aquest tall | Decisió |
| --- | --- | --- | --- |
| [#236](https://github.com/orgmeriemprismacat-del/verifactu/pull/236) | `fix/uc-008-preproduction-boundary-final-2026-10-08` → main | 66 fitxers, 221 commits ahead a la instantània de la PR; candidat històric global | **NO MERGE MASSIU**; extreure només deltes no presents en altres PR |
| [#315](https://github.com/orgmeriemprismacat-del/verifactu/pull/315) | `fix/uc-008-intranet-boundary-isolated-2026-10-09` → main | 15 ahead / 90 behind; modifica 7 fitxers de funcionalitat `intranet/`, tests/CI/doc | Rebase i revisió same-origin/HMAC/CSRF/roles/entorns; fer smoke browser a PRE |
| [#347](https://github.com/orgmeriemprismacat-del/verifactu/pull/347) | `fix/uc-008-sif-panel-links-env-2026-10-09` → main | 10 ahead / 90 behind; `sif/config/sif.php`, `app.js`, `index.php`, URL builder i proves | Comprovar relació PRE→intranet-pre, PROD→intranet i host fail-closed |
| [#358](https://github.com/orgmeriemprismacat-del/verifactu/pull/358) | `fix/uc-008-atomic-open-journal-2026-10-09` → main | 9 ahead / 86 behind; `IncidentRepository`, `IncidentActionRepository`, `IncidentLifecycleService`, tests | Rebase, analitzar transaccions niades/camins de concurrència; prerequisit de #401/#402/#416 |
| [#373](https://github.com/orgmeriemprismacat-del/verifactu/pull/373) | `fix/uc-008-read-projection-2026-10-09` → main | 7 ahead / 55 behind; toca **el mateix** `IncidentLifecycleService.php` que #358 | Reconciliar #358 + #373; validar contracte dels consumidors abans de fer merge |
| [#401](https://github.com/orgmeriemprismacat-del/verifactu/pull/401) | `fix/uc-008-redsys-worker-open-journal-2026-10-10` → **#358** | Substitueix `openDetailed()` al worker Redsys; en conflicte potencial amb fencing UC-003 | No a main fins resoldre #340 i #416; evitar doble cherry-pick |
| [#402](https://github.com/orgmeriemprismacat-del/verifactu/pull/402) | `fix/uc-008-document-worker-open-journal-2026-10-10` → **#358** | `FiscalDocumentJobProcessor` + prova | Integrar només rere #358, revisió creuada UC-004 i BD |
| [#416](https://github.com/orgmeriemprismacat-del/verifactu/pull/416) | `fix/uc-008-redsys-journal-on-uc003-fenced-2026-10-10` → **#340** | Preserva fencing de UC-003 i invoca API de #358 (dependència addicional) | Preferir reconciliació amb #340 i #358; **NO** fusionar directament sobre main ni apilar també #401 |

Comparacions per GitHub REST `main...branca` el 10/10/2026. Els estats ahead/behind són **fotografies temporals**, no garanties posteriors. **Totes les PR d'aquesta taula es van trobar obertes i en Draft** en la inspecció. Cap d'aquestes 8 PR s'ha fusionat en aquesta represa.

### Superfícies compartides que obliguen a regressió

- UC-081: `IncidentLifecycleService`, `IncidentRepository`, `IncidentActionRepository` i transicions de `sif_incident_action`.
- UC-003/UC-063: `RedsysCallbackWorker`, fencing/claim de cues i obertura terminal (#340/#401/#416).
- UC-004: `FiscalDocumentJobProcessor` (#402); no alterar factures des de la UI d'incidències.
- UC-009/UC-010: cues i reconciliació AEAT; revisar consumidors de `openDetailed()`.
- UC-001: intranet, menú `apartats`, autenticació i selectors; #315 no ha de copiar ni sobrescriure material `original/`.
- #358 i #373 toquen `IncidentLifecycleService.php` i **s'han d'integrar sobre una mateixa base revisada**, no com a fusions paral·leles cegues.

## 5. Diagrames de seqüència DELTA, no substitutius dels UML de 02

### DESENVOLUPAT a main: crida legacy sense journal inicial

```mermaid
sequenceDiagram
    participant Worker as Productor / legacy
    participant IR as IncidentRepository
    participant DB as errors_verifactu
    participant J as sif_incident_action
    Worker->>IR: open() / openDetailed(payload)
    IR->>DB: SELECT idempotència + INSERT si nou
    DB-->>IR: incident_id, reused
    IR-->>Worker: resultat
    Note over J: Cap INSERT OPEN des del camí legacy
```

### FINAL candidat #358 + workers #402/#416, pendent de proves

```mermaid
sequenceDiagram
    participant W as Productor autoritzat
    participant IR as IncidentRepository
    participant DB as MySQL
    W->>IR: openDetailedWithJournal(payload, actor)
    IR->>DB: BEGIN si no hi ha transacció
    IR->>DB: openDetailed i verificar clau+payload
    alt Incidència nova
        IR->>DB: INSERT errors_verifactu
        IR->>DB: INSERT sif_incident_action OPEN
    else Reutilització idempotent
        IR->>DB: No duplicar OPEN
    end
    IR->>DB: COMMIT si transacció pròpia
    IR-->>W: incident_id, reused
    Note over IR,DB: Rollback si error; MySQL/concurrència NO PROVATS aquí
```

### Consulta de list/view FINAL #373 (pendent)

```mermaid
flowchart LR
    A[Operador autenticat] --> B[IncidentLifecycleService list/view]
    B --> C{Rol READ permès?}
    C -- no --> D[Denegació]
    C -- sí --> E[Repository SELECT]
    E --> F[Eliminar claus i hashes interns]
    F --> G[Resposta i UI]
```

### Consumidors AEAT i dades històriques detectats en el segon contrast

- `sif/src/Service/FiscalQueueProcessor.php` (blob a main `5cd09251533c67eee9ba0c6ab87fa4e79abbe214`) invoca `IncidentRepository::openDetailed()` a les línies **353, 379, 432 i 492**. Per tant, la correcció de #358 **no converteix per si sola tots els productors AEAT a journal atòmic**; aquestes crides necessiten una PR específica reconciliada amb les UC-005/009 i el worker AEAT candidat [#381](https://github.com/orgmeriemprismacat-del/verifactu/pull/381). **No s'ha modificat el worker** per evitar col·lisions transversals.
- `sif/src/Service/FiscalDocumentJobProcessor.php` (blob `0660a0f10789e2465d7e2fcefc2d18bd2607801b`) usa `openDetailed()` a la línia **203**, que ja disposa de candidata #402.
- `sif/src/Service/RedsysCallbackWorker.php` (blob `122f305eec4303619ad53d0a647b07c201e9b409`) usa `openDetailed()` a la línia **76**, amb les candidates alternatives #401/#416.
- L'API candidata `openDetailedWithJournal()` de #358 afegeix `OPEN` només quan `reused=false`. **No genera un journal retrospectiu** per a una capçalera preexistent que hagués estat creada sense `OPEN`. Cal un inventari SQL de capçaleres sense acció inicial i una decisió d'auditoria/migració diferenciada: no inventar registres històrics ni reobrir incidències automàticament.

## 6. CI observada i proves pendents

Consulta de check-runs al SHA corresponent: `main@d2f361a` 2 checks fallits (`uc111-tests`, `check-original`); #358 8 fallits; #373 8 fallits; #315 2 fallits; #416 4 fallits. La consulta de passos retornà `steps=[]` en exemples de #358, #373, #416 i main. **No s'ha pogut acreditar en aquests resultats que les suites PHP hagin arribat a executar-se**; no assignar un FAIL funcional específic ni un PASS. Cal diagnosticar el runner i inspeccionar logs abans d'atribuir-ne la causa.

Proves a executar **quan existeixi un checkout autoritzat i BD test**:

1. `php -l` dels fitxers PHP canviats; anotar PHP/runtime/commit.
2. Suites específiques de cada PR: `sif/tests/run-uc008-atomic-contracts.php`, `run-uc008-read-projection-unit.php`, `run-uc008-links-unit.php`; `intranet/tests/test-uc008-intranet-boundary.php` al checkout de #315.
3. Integració MySQL real amb `SIF_DB_*` **només contra test**: conflicte de clau+payload, 2 escriptors simultanis, transacció compartida, un únic `OPEN`, exactitud de transicions/reobertura.
4. Regressió UC-003/UC-004/UC-009/UC-010 amb els workers i la mateixa API de journal; no desplegar una signatura `openDetailedWithJournal` absent al runtime.
5. E2E sintètic a `pay-pre` + `intranet-pre`: operador lectura (no assigna), gestor (`ASSIGN → ADD_EVIDENCE → RESOLVE`), launch, navegació sense salts a PROD, logout, CSRF/HMAC invalidats i anti-replay.
6. Execució de preflight/menú `apartats` amb permisos i secrets reals de PRE, comprovant estructura abans de cap alta. Evidències reals `uc-008-preproduction-evidence.json`, `uc-008-menu-evidence.json`, `uc-008-manager-e2e-evidence.json`, `uc-008-closure-validation.json` amb `ok=true`, SHA/host/entorn i data verificats.

**Cap prova PHP, BD, E2E ni preflight s'ha executat en aquesta represa. Cap fitxer d'evidència s'ha fabricat.**

## 7. Decisions de reorganització i criteri de merge

| Origen | Destinació/decisió | Estat |
| --- | --- | --- |
| `original/` | Conservar immutable | Sense canvis |
| `sif/` | Conservar nucli. Incorporar només deltes revisats de #347/#358/#373/#402/#416 quan passin CI/rebase | Pendent |
| `codi-drive/intranet-actual/` | Conservar com a procedència, sense copia massiva | Sense canvis |
| `intranet/` | #315 proposa fitxers nous i modificats amb proves; contrastar includes, assets, menús i permisos | Pendent, no existeix `intranet/sif-verifactu.php` a main del tall |
| `web/`, `intranet-alumne/`, `intranet-tutor/` | No hi ha trasllat específic justificat en aquest tall | Sense canvis |
| `documentacio-pendent-validacio/` | Històric preservat | Sense canvis |
| `documentacio/04-casos-us/UC-008/` | Afegir aquesta revalidació de PR, riscos, traçabilitat i diagrames DELTA | Documentat; integració pendent |
| `00-control/` | Mantenir actes existents; no sobrescriure fitxers d'altres UC | Sense canvis |

**No-GO de lliurament/desplegament** fins a (i) PR petites rebased sobre el main actual, (ii) compatibilitat de dependències, (iii) PHP/MySQL/regressió + CI executables i verds, (iv) PRE/E2E/menú/fingerprint/evidències i (v) revisar els UML vigents amb el SHA realment integrat. No moure components compartits ni tocar factures/pagaments en la reorganització.

## 8. Historial d'aquesta represa

- Consulta efectiva: branch `main`, PR #236/#315/#347/#358/#373/#401/#402/#416, comparacions `main...head`, `original/`, `codi-drive/`, fitxa històrica, UML i fitxers PHP/JS/SQL citats.
- Canvi executat en aquesta branca: **només aquest document additiu**; sense modificació del runtime, migracions, `original/` o `codi-drive/`.
- Proves executades: **cap**. Checks remots inspeccionats però no equivalen a una prova local de la PR nova.
- Estat final d'aquesta represa: **DOCUMENTAT (tall estàtic) / IMPLEMENTAT PARCIAL en main + PR candidates / PROVAT en aquest torn: NO / PROD VERIFICADA: NO / ENTREGA: NO-GO**.

## 9. Revalidació incremental 10/10/2026 — main més recent

**Nou tall consultat:** `main@b0e78ccddde6be4e216fa4e75a60441e480bd65e`. Entre `d2f361a75d02f614915fb9db4f1d2b7a24b5816f` i aquest HEAD hi ha **15 commits nous**: els fitxers canviats corresponen a UC-001, UC-002, UC-108 i documentació general d'intranet; el diff no modifica els tres components centrals UC-008 examinats a continuació. Aquesta observació no acredita compatibilitat dinàmica amb tots els consumidors.

- `sif/src/Repository/IncidentRepository.php`, blob `f10abc38d1048dfb19e360e2499a6b98331b956f`: `open()` l.16–39 delega en `openDetailed()` l.41–183; el segon no escriu directament `sif_incident_action`. `list()` l.202–240 retorna `SELECT * FROM errors_verifactu`.
- `sif/src/Service/IncidentLifecycleService.php`, blob `1def8ffda4662433af23926052ef1bdc07a8b629`: `list()` l.27–37 retorna les files completes; `view()` l.49–62 també retorna capçalera i journal complets. `open()` l.64–125 registra `OPEN` dins `TransactionRunner` quan és nou. Cal conciliar els deltes #358 + #373 abans d'integrar-los.
- `sif/src/Repository/IncidentActionRepository.php`, blob `afab9cae71f585526c7c27835f4a0385c9b9d786`: `listForIncident()` l.137–151 fa `SELECT * FROM sif_incident_action`. **Risc corroborat:** difusió de `IDEMPOTENCY_KEY`, `IDEMPOTENCY_PAYLOAD_HASH` i `PAYLOAD_HASH` via projeccions list/view, pendent #373.
- `main...audit/uc-008-represa-2026-10-10`: **2 commits ahead, 15 behind, 1 únic fitxer afegit a `documentacio/04-casos-us/UC-008/`** abans d'aquest addendum. El diff des de la base fins a aquest punt no altera runtime, migracions ni originals.
- **CI de la PR #420:** check `uc111-tests` = `failure` al SHA `2d39892202e7f77244db7fb9323070a8339caf19`, run `38016907738`, job `114109093088`. Consulta de job retorna `steps=[]`; logs no disponibles (404 BlobNotFound). Es deixa com a **CI no acreditada**; no hi ha evidència que s'hagi executat i fallat cap prova PHP d'UC-008.

**Decisió d'integració:** aquesta ampliació és documental i preserva el tall anterior; cap PR funcional s'aprova per la seva mera existència. Les quatre evidències reals de PRE, proves concorrents en MySQL test i regressió amb UC-003/004/009 continuen pendents. No s'ha desplegat res.
