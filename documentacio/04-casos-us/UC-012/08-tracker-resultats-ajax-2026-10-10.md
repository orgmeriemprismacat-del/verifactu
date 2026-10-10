# UC-012 — Lot JS inert: resultat global només després de totes les files (10/10/2026)

**Tipus:** implementació pura + proves locals; no hi ha cutover. **Base del lot:** `main@3cae9e97580c25700bf74fac7b9973e6b81c4fe0`. **Producció:** NO VERIFICADA. **Estat UC-012 global:** NO-GO.

## 1. Implementació exacta i procedència

| Component | Ruta | Git blob SHA provat |
| --- | --- | --- |
| Agregador JS | `intranet/js/uc012-claim-batch-result.js` | `b10b71171e582fb537e9978b7e777ef06dcf8ada` |
| 24 proves pures | `intranet/tests/test-uc012-claim-batch-result.js` | `df04bfa3ebc6c2cb0129b245ce0ca3f387f44d80` |
| Runner sense BD | `intranet/tests/run-uc012-claim-batch-result.sh` | `0ae441801623d649c030303074521ec9a7bdf99b` |

El component exporta `Uc012ClaimBatchResult.create(ids)` al navegador i `require(...).create(ids)` a Node. `snapshot()` retorna els grups `pending`, `confirmed`, `rejected` i `ambiguous`, els comptadors i `allConfirmed`; `settle(id,status)` només admet una classificació per inscripció. S'hi comproven identificadors positius, sense duplicats i numèricament segurs; la llista queda copiada i no depèn de modificacions posteriors al DOM. Només `allConfirmed===true` després de confirmar explícitament **totes** les files permet informar d'èxit total.

**Advertiment de seguretat:** un HTTP 200, `dataType=html` o una cadena sense «error» **no acrediten** una reclamació enviada. Un adaptador HTTP futur ha de proporcionar classificació de resultat validada pel servidor i reconciliar les respostes ambigües. Aquest lot no el proporciona ni interpreta HTML legacy. No bloqueja per si mateix el doble clic.

## 2. Contrast per superfície

| Codi examinat (consulta del 10/10) | Funció de callback legacy | Resultat |
| --- | --- | --- |
| `codi-drive/intranet-actual/js/facturacio-primera-reclamacio-pagament.js` | `confirmaReclamacio()`, línies 107–157 | Calcula final del lot amb `length-1===i`; incompatible amb callbacks asíncrons |
| `codi-drive/intranet-actual/js/facturacio-recordatori-pagament-final.js` | `confirmaRecordatori()`, línies 93–158 | Mateix patró |
| `codi-drive/intranet-actual/js/facturacio-reclamacio-final.js` | `confirmaReclamacio()`, línies 155–220 | Mateix patró |
| `codi-drive/intranet-actual/js/facturacio-control-morosos.min.js` | Tres accions DEFAULTER | Mateix patró per cada subsecció |
| Branca candidata #224, JS FIRST | `confirmaReclamacio()`, línies 112–166 | Ja incorpora `requestId` i `csrfToken`, però el final del lot encara depèn de `length-1===i` |

La correcció reusable és **inert** a `main`: no s'ha vinculat a cap pantalla ni al bridge legacy; no altera el PHP, les cues, el ledger ni SMTP. Els writers i pantalles continuen a `codi-drive/` i les branques candidates fins que existeixi contracte de resposta HTTP tipat i provat. No copiar aquests fitxers en bloc.

## 3. Classes i seqüència proposades per integrar més endavant

```mermaid
classDiagram
    class Uc012ClaimBatchResult {
      +create(ids) Batch
    }
    class Batch {
      +settle(id,status) Snapshot
      +snapshot() Snapshot
    }
    class ClaimLegacyMutationGuard {
      +assertAllowed(user,intranet,stage)
    }
    Uc012ClaimBatchResult --> Batch
    Batch ..> ClaimLegacyMutationGuard : frontera futura, no consumer main
```

```mermaid
sequenceDiagram
    actor Gestor
    participant UI as Pantalla legacy (encara no connectada)
    participant B as UC012 BatchTracker (implementat pur)
    participant HTTP as Writers amb resposta tipada (pendent)
    Gestor->>UI: Selecciona IDs
    UI->>B: create(ids)
    loop Per cada inscripció
       UI->>HTTP: POST protegit amb requestId
       HTTP-->>UI: confirmed / rejected / ambiguous verificat
       UI->>B: settle(id,status)
       B-->>UI: snapshot
    end
    UI->>B: snapshot
    alt allConfirmed
        UI-->>Gestor: Èxit global després de totes
    else parcial, error o ambigu
        UI-->>Gestor: Mostrar IDs i conciliació necessària
    end
    Note over UI,HTTP: La crida HTTP i el consum del tracker encara NO estan implementats
```

## 4. Proves i evidència

Execució local real sobre els **mateixos tres blobs** pujats a GitHub (comparació `git hash-object` amb SHA del connector), Node.js `v22.16.0`:

```bash
bash intranet/tests/run-uc012-claim-batch-result.sh
# node --check dels 2 JavaScript: 0 errors
# node --test: 24 tests, 24 pass, 0 fail
```

Els 24 escenaris cobreixen selecció nul·la, ID incorrecte/duplicat, ordre invers de les respostes, error arribant després d'un èxit, timeout ambigu, fals èxit a partir d'HTML o HTTP 200, estat invàlid, assentaments repetits, IDs aliens i integritat de snapshots.

**No acreditat:** CI de GitHub, cap prova del navegador, selectors o modals, els sis writers, contracte HTTP tipat, guard real connectat, MySQL 8, SMTP, pròrrogues UC-096, endpoint SIF, ni desplegament. Les suites PHP guard 40/40 i replay 34/34 ja documentades anteriorment són independents d'aquest resultat.

## 5. Traçabilitat i gates d'integració

| Flux / cas | Font | Component creat | Prova executada | Gate pendent |
| --- | --- | --- | --- | --- |
| UC12-UI-01 ordre invers | JS FIRST/COURSE_END/FINAL | `create`, `settle`, `snapshot` | PASS Node: darrera fila primer | Connectar al frontend i E2E |
| UC12-UI-02 error parcial | Sis writers | `rejected` per ID | PASS Node: error inicial tardà | Resposta HTTP tipada i errors backend |
| UC12-UI-03 timeout ambigu | Writers i SMTP | `ambiguous` per ID | PASS Node: no èxit global | Conciliació amb outbox/claim |
| UC12-UI-04 taula reordenada | UI legacy | Còpia immutable dels IDs | PASS Node: alteració array origen | DOM i handlers revisats |
| UC12-UI-05 doble clic | JS + idempotència durable | No implementat al tracker | PENDENT | Guardar `requestId`, impedir segon batch |
| UC12-UI-06 zero files | UI legacy | Rebutja create([]) | PASS Node: entrada buida | Missatge visual correcte |
| UC12-UI-07 tres seccions | control morosos | Aïllament per instància | PASS parcial unitat | E2E destinatari i 3 apartats |
| UC12-UI-08 permisos i CSRF | `intranet/ClaimLegacyMutationGuard.php` | Sense connexió | PENDENT | Protecció HTTP real |
| UC12-UI-09 baixa/certificat | UC-072 i FINAL | No implementat | PENDENT | E2E econòmic/acadèmic |

**Dependències abans d'un cutover:** harmonitzar #140/#224 (migracions de `debt_claim_case` incompatibles); no promocionar #337/#393 sense fake PDO/MySQL/HTTP; aprofitar el guard de main de UC-012 amb fase fixa i CSRF `X-CSRF-Token`; acordar una resposta d'enviament que permeti classificar `confirmed/rejected/ambiguous` sense inferència del text HTML. Reutilitzar l'agregador en quatre pantalles, no crear quatre còpies.

**Decisió de merge:** aquest lot és integrable com a component pur inert, amb proves reproduïbles; **NO** habilita la UC-012 ni justifica desplegament productiu.
