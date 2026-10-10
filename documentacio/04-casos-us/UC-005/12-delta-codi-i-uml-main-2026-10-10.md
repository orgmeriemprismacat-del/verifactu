# UC-005 · Delta de codi, fluxos, traçabilitat i UML (10/10/2026)

> **Reconciliació posterior — `main@236a44d7db2b09bd5f3e3ec05086a2fcee4fcf44`:** aquest delta queda complementat i, en cas de discrepància, supersedit per [13 · Reconciliació canònica de rectificatives i AEAT](13-reconciliacio-canonic-rectificatives-aeat-2026-10-10.md). El nucli UC-005 no ha canviat entre `b0e78cc...` i aquest tall; sí han canviat la documentació i la pàgina d'intranet compartida. La font de camps AEAT efectiva és el pipeline central de snapshot/mapper, no la dependència opcional `AeatRectificationMapper`.

> **Fotografia verificable del repositori, NO del desplegament**: `main@d2f361a75d02f614915fb9db4f1d2b7a24b5816f`. Aquest document complementa, **no substitueix ni reescriu**, `01`–`11` i el material històric. La majoria de seccions del `02-uml-actual-final.md` descriuen un tall de main anterior (`21aca531...`); les etiquetes «candidat NO integrat» allí aplicades a guards purs i a `RectificationSourceAeatSendGuard` han quedat OBSOLETES. La classificació efectiva és la de la matriu següent.

## 1. Resultat de la confrontació GitHub, sense inferir producció

| Peça | MAIN verificat (codi, no runtime) | Branca/PR pendent | Gate |
| --- | --- | --- | --- |
| Preview i confirm R | `sif/src/Service/RectificationCommandService.php`: `preview()` L33, `confirm()` L69, `prepare()` L216; blob `7ea9493596d20006e22f3f110c0d813e6cf72094` | #218 és origen divergent, no reimportar | MySQL/transaccions + E2E |
| Decisió UC-074 consumida | `FiscalCorrectionDecisionResolver.php` L18–86; blob `8aefb545e08f97e9ee0b82700abe2d17cd2c563d`: verifica event, factura i `correction_fingerprint`, **no** font fiscal/policy/entorn | #366 DRAFT: productor + resolver i check `FOR UPDATE` | HTTP HMAC/rol, MySQL, CI |
| Guards fiscals purs | `FiscalCorrectionSourceGuard::assertUsable` L9, blob `24df774570dd05f78227ee933fb13df90d284450`; `FiscalCorrectionSourceFingerprint::calculate` L14, blob `7abf37ab3b6c38e56efd99a9b579d970388dbd44`; `FiscalRectificationTypeCompatibility::assertCompatible` L9, blob `a980fe18f22be3c7fac63c3057b505372946b795` | Ja integrats #329. **No** connectats al productor absent a main | 19/19 prova local registrada al dossier #329, no nova execució aquí |
| Scope UC-074 | `InternalFiscalCorrectionScopeResolver::resolve` L29; blob `ac0f7dbd1a5281ed16e09612e6833655e9946c76` | #334 fusionada; productor encara absent | Actor i rol HTTP reals pendents |
| Guard origen pre-AEAT | `RectificationSourceAeatSendGuard::assertSendable` L19–124; blob `eb5d4cf808965e01f2acec6a223623290750c26e`; R1–R5 sense relació no poden passar el bypass (#389) | #381 ha de cablejar guard a worker | No és equivalent a una crida executada |
| Worker AEAT | `FiscalQueueProcessor::processNext` L29–; blob `5cd09251533c67eee9ba0c6ab87fa4e79abbe214`: després de `claimNext`, obre intent L56 i transporta L77 **sense cridar el guard UC-005** | #381 DRAFT; 8 ahead/36 behind en el contrast d'aquest tall | REVIEW, zero ledger/HTTP, concurrència, regressió UC-009 |
| Pàgina intranet staged | `intranet/alumnes-factura.php` blob `90e82d3609f753ad437b7e8384710051f9433faa`, comprova `Uc001InvoicePageCutoverGate` i retorna 503 si falten dependències | Part del treball compartit UC-001/007. No activar | NO és evidència de desplegament |
| JS de rectificació | `intranet/js/alumnes-factura.js` blob `38787edc91fa63657fc6f551d97f86b452448188`, L8–50: preview/confirm i POST JSON amb `X-CSRF-Token` | **Ja existeix a intranet/**: no copiar-lo sencer de `codi-drive/` | Manca endpoint en `intranet/ajax/alumnes/` |
| Proxy i permisos browser | No existeixen a `main` `intranet/ajax/alumnes/sifRectificarFactura.php` ni `intranet/SifRectificationAccess.php`; `LegacyInvoiceReadContext.php` tampoc | Candidats a `codi-drive/intranet-actual/`; adaptar selectivament al gate UC-001 | **NO CUTOVER** fins a sessions, CSRF, rols, HMAC i ruta E2E |
| LEGACY immutable | `original/intranet/ajax/alumnes/anularFactura_Factures.php` L17–22 llegeix `$_GET` i crida anul·lació; blob `3b619093356a8de0f20f68bd71b4d93fb5ae20f9` | Conservar immutable. No equival a rectificació UC-005 | Producció real NO VERIFICADA |

### Quatre estats per a aquesta reauditoria

- **ORIGINAL**: anul·lació legacy observada en còpia immutable; no consta productor SIF UC-005. No s'ha modificat `original/`.
- **ACTUAL PRODUCCIÓ**: **NO VERIFICAT**; no hi ha certificat SHA desplegat, verificació de configuració efectiva ni evidència HTTP/BD real en aquesta reauditoria.
- **DESENVOLUPAT**: core SIF, guards i JS staged sí a `main`; productor i wiring AEAT són DRAFT; adaptadors browser complets no són a `intranet/`.
- **FINAL**: només quan classificació humana, fonts fiscals, transport segur, documents, permisos browser, proves MySQL/CI/PRE i criteris fiscals estiguin validats; no inferir GO per presència de classes.

## 2. UML ACTUAL (codi main), fluxos per acció

**A005-P01 — Pàgina /alumnes/factura/**; la UI és staged/fail-closed, no desplegament acreditat.

```mermaid
flowchart TD
 A["Obrir /alumnes/factura/ (UC-001/007)"] --> G{"Uc001InvoicePageCutoverGate: flags, fitxers i SHA?"}
 G -- "no" --> E["503; cap mutació"]
 G -- "sí, només en repositori candidat" --> S["LegacyInvoiceReadContext + SifRectificationAccess"]
 S --> F{"Dependències presents i autorització verificada?"}
 F -- "no/absent a main" --> E
 F -- "sí (pendent d'integrar)" --> UI["Pàgina amb token CSRF i JS"]
 UI --> B["JS: uc005SifRectificationPreview/Confirm"]
 B --> P{"Proxy POST sifRectificarFactura.php present?"}
 P -- "no a intranet/main" --> E
 P -- "sí en arquitectura final" --> H["POST amb CSRF i HMAC cap a SIF"]
```

**A005-P02 — API SIF preview/confirm en main**; el resolver verifica la classificació persistent i el correction fingerprint, però no la vinculació completa de source fingerprint/policy que aporta #366.

```mermaid
sequenceDiagram
 actor U as Operador autoritzat (hipotètic)
 participant API as rectify.php
 participant R as FiscalCorrectionDecisionResolver
 participant DB as MySQL SIF
 participant C as RectificationCommandService
 participant I as ManualRectificationService/InvoiceService
 U->>API: POST preview/confirm signat (frontera API)
 API->>R: resolve(eventUuid, invoiceUuid, correction)
 R->>DB: findApprovedByUuid
 R-->>API: classification + correction_fingerprint o error
 alt Preview
 API->>C: preview()
 C->>DB: llegir original/snapshot fiscal
 C-->>API: fingerprint i dades (no emissió)
 else Confirm
 API->>C: confirm(expectedFingerprint)
 C->>DB: rellegir original / recalcular fingerprint
 C->>I: issueByUuid amb beforeCommit
 I->>DB: BEGIN, FOR UPDATE, R + factura_rectificacio + original RECTIFIED + registre/cua/audit
 I-->>C: UUID R o conflicte/reutilització
 C-->>API: resultat
 end
 Note over API,DB: Model de codi main; cap prova d'entorn o desplegament implícita
```

**A005-P03 — AEAT main vs candidat #381:** el guard és una classe real però **inerta** fins a connectar-la; no representar `assertSendable` com una crida del worker de main.

```mermaid
sequenceDiagram
 participant W as FiscalQueueProcessor (main)
 participant Q as FiscalQueueRepository
 participant A as AeatSubmissionAttemptRepository
 participant T as AeatTransport
 participant G as RectificationSourceAeatSendGuard (main, no injectat)
 W->>Q: claimNext()
 W->>W: validar payload immutable
 Note over W,G: main NO crida G.assertSendable()
 W->>A: begin() si repositori configurat
 W->>T: send()
 Note over W,T: Sense validació UC-005 just abans de transport; NO-GO per R
```

## 3. UML FINAL (només proposta condicionada a #366/#381 i proves)

```mermaid
classDiagram
 class FiscalCorrectionClassifier {
  +approveRectification()
 }
 class FiscalCorrectionSourceGuard {
  +assertUsable()
 }
 class FiscalCorrectionSourceFingerprint {
  +calculate()
 }
 class FiscalRectificationTypeCompatibility {
  +assertCompatible()
 }
 class FiscalCorrectionDecisionResolver {
  +resolve()
 }
 class RectificationCommandService {
  +preview()
  +confirm()
 }
 class RectificationSourceAeatSendGuard {
  +assertSendable()
 }
 class FiscalQueueProcessor {
  +processNext()
 }
 FiscalCorrectionClassifier ..> FiscalCorrectionSourceGuard : "només #366"
 FiscalCorrectionClassifier ..> FiscalCorrectionSourceFingerprint : "només #366"
 FiscalCorrectionDecisionResolver ..> FiscalCorrectionSourceFingerprint : "només #366"
 RectificationCommandService ..> FiscalCorrectionSourceFingerprint : "només #366"
 FiscalQueueProcessor ..> RectificationSourceAeatSendGuard : "només #381"
```

```mermaid
flowchart TD
  S["UC-074: classificació humana amb rol propi"] --> A{"Source fingerprint, policy, entorn, tipus i mode coherents?"}
  A -- no --> N["DENY / sense emissió"]
  A -- sí --> P["UC-005 preview"]
  P --> C{"confirm, expected fingerprint, original FOR UPDATE?"}
  C -- no --> N
  C -- sí --> R["Commit R, relació fiscal, registre i auditoria"]
  R --> Q["UC-009: claim queue (ATTEMPTS pot incrementar)"]
  Q --> G{"Guard pre-transport source ACCEPTED i immutable?"}
  G -- no --> V["REVIEW + incidència; zero begin, zero HTTP"]
  G -- sí --> L["aeat_submission_attempt.begin()"]
  L --> H["HTTP AEAT TEST/PROD amb gate d'entorn"]
  R --> D["UC-055: jobs documentals PDF/QR/XML + SHA"]
```

L'últim diagrama és **arquitectura objectiu, no implementació completa**. El test d'R òrfena millorat de #381 injecta repositori real d'intents, però segueix sense prova MySQL executada. `fiscal_queue.ATTEMPTS` (claims) ≠ files `aeat_submission_attempt` (intents) ≠ enviaments HTTP reals: veure `11-gate-ledger-aeat-i-worker-uc009-2026-10-10.md`.

## 4. Traçabilitat per acció i evidència encara exigida

| ID | Acció | Font codi | Dades / control | Estat i prova exigida |
| --- | --- | --- | --- | --- |
| A005-01 | Consultar, habilitar botons | `intranet/alumnes-factura.php`; `intranet/js/alumnes-factura.js` | flags+CSRF, rols, UC-007 | **Implementat parcialment/staged**; E2E pendent |
| A005-02 | Previsualitzar | `sif/public/api/factures/rectify.php`, `RectificationCommandService::preview` | factura + registre + correction fingerprint | **Codi present**; MySQL/CI pendents |
| A005-03 | Aprovar classificació | `FiscalCorrectionDecisionResolver::resolve`; productor `FiscalCorrectionClassifier` només #366 | `sif_audit_event`, source/policy/env objectiu | **Consumidor present; productor DRAFT** |
| A005-04 | Confirmar, evitar drift | `RectificationCommandService::confirm` | lock i auditoria, R idempotent | **Codi present**; rollback/concurrència real pendents |
| A005-05 | Emetre R i vincular-la | `ManualRectificationService`, `InvoiceService`, `RectificationRepository` | `factura`, `factura_rectificacio`, `factura_registres`, seqüència/cola | **Codi present**; migracions i MySQL pendents |
| A005-06 | Transport fiscal | `RectificationSourceAeatSendGuard`; `FiscalQueueProcessor` | `fiscal_queue`, `aeat_submission_attempt`, incidència | **Guard present però no invocat**; #381 DRAFT |
| A005-07 | Documents/consulta | workers i consulta compartits UC-007/055 | `factura_documents`, `fact_rels` | **Validació E2E/visibilitat pendent** |
| A005-08 | Proxy i UI segura | JS main; proxy i access encara només a codi-drive | HTTP POST, sessió, CSRF, HMAC, rol/actor | **Bloquejat; no copiar fitxers sencers** |

## 5. Decisió de fitxers i dependències

1. **Conservar sense canvis**: `original/`, `documentacio-pendent-validacio/`, `codi-drive/`. La mutació GET històrica no es promociona.
2. **Reutilitzar a `sif/` sense duplicar**: guards #329/#357/#389, `RectificationCommandService`, emissor, repositoris, `FiscalQueueProcessor`; canviar el worker només amb regressió UC-009 i QA.
3. **No sobreescriure `intranet/js/alumnes-factura.js`**: el main conté l'API JS UC-005; és un consumidor compartit amb UC-001/007 i SHA pinada a `Uc001InvoicePageCutoverGate`.
4. **No promocionar encara** `codi-drive/intranet-actual/SifRectificationAccess.php` ni `ajax/alumnes/sifRectificarFactura.php` per còpia cega. Adaptar en una PR **petita i exclusiva** quan estiguin validades dependències de pàgina, sessions i permisos de UC-001/007.
5. **No fusionar** #218 (84 fitxers, molt divergent), #366 i #381 fins a rebase/reconstrucció selectiva, proves i CI; cap desplegament.
6. **No traslladar** res a `web/`, `intranet-alumne/` o `intranet-tutor/` per aquesta UC sense consumidors concrets auditats.

## 6. Controls i limitacions d'aquest tall

- **Lectura contrastada real**: blobs i funcions del repo i estats de PR; comprovació de presència/absència de fitxers en directoris `intranet/`, `sif/`, `original/` i `codi-drive/`. SHA base identificat.
- **Divergència comprovada contra main**: #218 323 ahead/356 behind; #366 11 ahead/35 behind; #381 8 ahead/36 behind. Xifres volàtils, NO fer merge per força.
- **Proves d'aquest lot documental**: cap execució de PHP, MySQL o navegador; les suites històriques PASS consten en dossiers anteriors amb data i limitacions. Un test definit no és un PASS.
- **Validació abans de merge executable**: PHP 8.4 `-l` sobre SHAs exactes, MySQL 8 en BD aïllada, HC de HMAC/rol/CSRF, concurrència R, original ACCEPTED/REJECTED/ACCEPTED_WITH_ERRORS/òrfenes, zero intent/HTTP quan HOLD, UC-009 completa, CI amb logs, navegador E2E, preproducció autoritzada.
- **Estat**: DOCUMENTAT contrastat en aquest delta; IMPLEMENTAT parcial a main; PROVAT només evidències històriques indicades; VERIFICAT només inventari/codi i refs d'aquest tall; DESPLEGAT **NO VERIFICAT**; entrega funcional **NO-GO**.

**Coordinació**: codis i UML d'UC-001, UC-007, UC-009, UC-055 i UC-074 comparteixen punts d'integració. Aquest PR documental és independent i no altera components executables en ús per altres UC/Codex.


## 7. Reconciliació posterior de main — 10/10/2026

**Tall nou:** `main@b0e78ccddde6be4e216fa4e75a60441e480bd65e` (02:29 UTC). La fotografia anterior del document (`d2f361a7...`) es manté com a evidència històrica; el compare entre aquests dos talls revela **15 commits nous** d'UC-001/002/108 però cap canvi als fitxers del nucli SIF UC-005 o worker UC-009. Els DRAFT #366 i #381 continuen sense validar. No confondre aquest tall amb PRODUCCIÓ.

### A005-P01: consulta només lectora i permís de rectificació

A `main` s'ha incorporat una decisió compartida amb UC-001/007: un lector autoritzat pot consultar sense disposar de permís UC-005 ni rebre un token CSRF de rectificació.

- `intranet/alumnes-factura.php` blob `d7af318a797680b39297c0d540463d885069195b`: gate estàtic inicial (503 si falten dependències); pàgina **GET-only** (405 per altres verbs després del gate), autenticació/lectura, decisió separada de rol editor i revalidació de lectura amb rols actualitzats.
- `intranet/Uc001InvoicePageActorMode.php` blob `588a5a4df7c3758ba3aaf293330009992963f04e`: **només** el 403 de la comprovació secundària d'edició produeix `enabled=false, csrf=''`; altres excepcions fallen tancades. Només un editor autoritzat rep CSRF de 64 hex vàlid.
- `intranet/Uc001InvoicePageCutoverGate.php` blob `1028d748570546c18d96a06186d7dbfae0301973`: comprova els components de la pàgina i conserva `safe_to_deploy=false`.
- Segueixen absents de l'overlay `intranet/`: `LegacyInvoiceReadContext.php`, `SifRectificationAccess.php` i `ajax/alumnes/sifRectificarFactura.php`. **Cap cutover ni E2E acreditat.** El JS UC-005 sí que és a `intranet/js/alumnes-factura.js` i està pinat, no duplicar-lo.

```mermaid
flowchart TD
  A["UC-001/007: obrir factures"] --> G{"Gate estàtic complet?"}
  G -- No --> E["503, sense HTML ni token"]
  G -- Sí --> M{"Mètode GET?"}
  M -- No --> H["405 Allow GET"]
  M -- Sí --> L["Sessió + validar permís lectura UC-007"]
  L --> V{"Consulta autoritzada?"}
  V -- No --> F["403 sense dades"]
  V -- Sí --> R["Validar permís edició UC-005"]
  R --> D{"Resultat?"}
  D -- "403 editor" --> R0["Mode lector, enabled=false, csrf buit"]
  D -- "Altres errors" --> E2["Fail-closed"]
  D -- "Editor" --> T["Generar CSRF 64 hex"]
  R0 --> RV["Revalidar consulta després de refresh rols"]
  T --> RV
  RV --> Q{"Consulta encara autoritzada?"}
  Q -- No --> F
  Q -- Sí --> UI["Renderitzar consulta autoritzada en el mode decidit"]
```

**Evidència i límits:** la UC-001 informa de 21/21 unitàries locals del helper; no són proves del runtime UC-005. Els tests d'integració de la pàgina amb fixtures, MySQL, navegació, accés HTTP real i desplegament segueixen **NO VERIFICATS** aquí. Referència: `documentacio/04-casos-us/UC-001/15-rol-lector-vs-editor-i-get-only-2026-10-10.md`. Aquest és un delta DOCUMENTAL, no un canvi a PHP/JS/SQL.
