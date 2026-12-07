# UC-005 — Auditoria nova i consolidació del traspàs documental

26/10/2026. **UC PARCIAL / NO-GO operatiu.** Aquest lot corregeix codi, prova i documentació; no declara tancada la UC. Cap merge, desplegament, FTP, migració, flag o servei extern executat. Les verificacions d'entorn ajornades es conserven ajornades.

## Tall, fonts i procedència

- `main` remot consultat amb GitHub: **`c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`**. Checkout local de main: **`0c7449ca7bbe28617bc52069cd2c8d7279f95809`**. El `git fetch` falla per connexió al proxy; no s'oculta aquesta diferència. Comparació GitHub dels dos commits: 2 commits, 60 paths UC130 i dependències. Els PHP UC005, InvoiceService, renderer i tests aquí provats **no canvien entre aquests dos main**; el manifest PAY i registre de decisions sí. No s'ha executat el builder del main remot.
- Worktree aïllat sobre main local; no s'ha modificat la branca de treball trobada `feat/intranet-invoice-treatment-review-20261024@7b29731d544cb33d945731b5d9a22ca4e6efe74a`. La decisió comuna UC074 del 26/10 és en aquella branca, **no en el registre del main remot**. Es coneix com a dependència del front propietari; aquest lot no la promociona ni desenvolupa un segon classificador.
- Llegits AGENTS, README arrel/documentació/SIF/Intranet, protocol DEC-GOV-2026-10-11-01, registre canònic amb les decisions pertinents, dossier UC005 i decisions de precisió, R/subsanació/anul·lació, formats documentals i entorns. La lectura del registre és focal, no una auditoria de totes les seves UC.
- Regles preservades: [R i transport](../../06-compliment-aeat/decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md), [DEC-SIF-2026-10-12, diners exactes](../../06-compliment-aeat/decisio-precisio-monetaria-fiscal-2026-10-12.md), [DEC-UC078-FORMATS-2026-10-16-01](../../../00-control/01-governanca/DEC-UC078-FORMATS-2026-10-16.md), [PDF atòmic](../../../00-control/01-governanca/DECISIO-PDF-EMISSIO-TRANSVERSAL-2026-10-12.md), [recuperació immutable](../../../00-control/01-governanca/DECISIO-RECUPERACIO-PDF-IMMUTABLE-2026-10-12.md). No hi ha una política fiscal nova.
- [Snapshot PR amb SHA i paths](../../05-proves-i-evidencies/UC-005/2026-10-26-pr-snapshot.json). #880 continua OPEN/DRAFT `ce3f64160f71cb7ff30f89475e36744d76fcb600`, però els seus quatre executables i runners **ja són a main per promoció selectiva**, observada entre altres al commit `c797a943c389136aef01791940382e80400e4765`. Estat de PR oberta no equival a funcionalitat absent. #824 integrada `d619fc2798acc1c7f5d3587a9f06c7b6df1bb61f`; #838 integrada `9539fa74eddb3e400434df3e6d68ed56f3698fe5`; #1170 i #1177 integrades `de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b` i `1a584036647f73aec9477973264df85e5ef63125`.

## Regla i canvi executable

**UC005-DOC-01:** `InvoiceService::withPdfJob()` ja assegura el job PDF abans del callback transaccional, tant en emissió com en replay. `RectificationCommandService::confirm()` encara hi afegia PDF/XML/QR amb la seva pròpia versió (`invoice-documents-v1` per defecte). Les claus inclouen versió; per tant podia crear un altre PDF, a més de dos jobs sense consumidor de destinatari. `run-document-worker.php` filtra **PDF** i el renderer rebutja XML/QR.

El callback ara **reutilitza `issued.document_job`**, inclosa la versió i estat del nucli, i registra `document_status` a l'evidència operativa. Si el replay troba PDF històric READY sense job, preserva aquesta absència i no fabrica una regeneració. Els dos arguments documentals del constructor es mantenen per compatibilitat posicional i amb noms, però ja no governen una segona cua. El descriptor dins `after.document_jobs` és ara el descriptor canònic (`id`, `uuid_job`, `type`, `generator_version`, `status`, `reused`), no el retorn antic d'`enqueue`; no s'ha trobat un consumidor intern que depengui de l'esquema antic. L'evidència auditada conserva el hash del snapshot; `operational_event` conserva el JSON complet.

No esborra ni migra jobs XML/QR/PDF històrics. L'XML AEAT continua al pipeline fiscal, i el QR s'integra al PDF. No s'ha canviat InvoiceService, el worker, el renderer, el repositori documental ni el seu esquema.

**UC005-TEST-01:** la fixture `FiscalIssuerAddressSnapshotTest` era rebutjada per manca de `billing.province`. S'hi afegeix la província sintètica, preservant la validació productiva. La suite PDF passa de 27 PASS / 1 FAIL a 28 PASS / 0 FAIL. No s'ha relaxat cap guard.

## Recorregut comprovat al codi

| Pas | Entrades, consumidor i persistència | Errors i recuperació |
|---|---|---|
| Pàgina Intranet | `alumnes-factura.php`, `Uc001InvoicePageCutoverGate`, context de lectura, permisos UC007 i rol UC005; `js/alumnes-factura.js` renderitza la decisió llegida | Flags/pins/config absents bloquegen; no s'activen en aquest lot. El panell només permet preview si hi ha snapshot i fingerprint validables. La pantalla completa i sessió real no s'han executat. |
| Decisió UC074 | `/api/factures/classify-correction.php` → `FiscalCorrectionClassifier`; via alternativa `rectify.php?action=approve_classification` → `FiscalCorrectionApprovalService`; HMAC, scopes i evidència original | `sif_audit_event(FISCAL_CORRECTION_CLASSIFIED)`, fingerprint de correcció/original, política i entorn. La via alternativa no conserva `changeset.correction`: el lector no pot habilitar-ne la UI. Dependència propietària, no corregida aquí. |
| Proxy UC005 | `ajax/alumnes/sifRectificarFactura.php`: POST, flag, sessió, same-origin, rol, CSRF, JSON/UUID/imports → `SifInternalApiClient` signat | GET 405, OFF 403, JSON 400/415, validació 422, servei remot 401/0/5xx → 502 genèric; la captura fa persist de context. HTTP real no executat. |
| Resolució i preview | `rectify.php` → autenticació HMAC/replay de request → `FiscalCorrectionDecisionResolver` → `RectificationCommandService::preview` | Es revalida decisió aprovada, font, política i entorn. Audit PREVIEW; retorna totals, línies i efecte fiscal I/S. L'efecte fiscal no és un refund. Sense emissió al preview. |
| Confirmació | Fingerprint esperat → builder → `ManualRectificationService` → `InvoiceService`/`TransactionRunner` | Sèrie/número R, factura/línies, snapshot i registre/cadena, `fiscal_queue`, relacions i job PDF; original rellegit amb lock, enllaç `factura_rectificacio`, estat RECTIFIED i evidència per-original abans de commit. Errors dins transacció fan rollback; l'intent REQUESTED/FAILED queda separat. Concurrència real no executada. |
| Replay | Clau idempotent/payload del nucli, mateix UUID R i callback; comprovació del fingerprint sota lock | No es reemet per recuperar un document. El lot conserva el job/version/status del nucli, inclòs ERROR o PDF històric READY. La sonda parcial no acredita el replay complet de confirmació. |
| Projecció WEB | `InvoiceRepository`/`WebInvoiceRelationOutbox` dins SIF; `sync-web-invoice-relations.php` i `WebInvoiceRelationWriter` postcommit → WEB.fact_rels | #838 ja integrada. Reintent de projecció amb el mateix UUID, no nova R. Cal comprovar la parella BD/grants/flags real; no s'ha executat el worker. |
| Document | `document_job(PDF)` → `run-document-worker.php` → snapshot immutable, renderer, custòdia privada i `factura_documents`; descàrrega `/api/documents/download.php` mitjançant proxy signat | Job PENDING/ERROR no és document lliurat. Recuperació dels bytes originals publicats, sense rerender immutable; hash, ACL, MIME i document de la factura. Proves òptiques/HTTP/host ajornades. |
| AEAT UC009 | `FiscalQueueProcessor` → guard sobre totes les originals → ledger d'intent → transport AEAT | R òrfena, fonts no acceptades o error tècnic → REVIEW/incidència abans d'intent/HTTP. Codis fiscals i tècnics diferents. Timeout incert exigeix conciliació, no reintent cec ni SIN_REGISTRO_PREVIO inventat. |
| Economia/notificació | No hi ha crida de refund/càrrec bancari ni SMTP propi en aquest tram de rectificació | UC006/013/027/026 governen l'economia i el procés d'origen. Un audit SUCCEEDED, outbox o PDF READY no prova notificació enviada. La notificació de rebut d'altres UCs no acredita correu de rectificativa. |

```mermaid
sequenceDiagram
 participant UI as Intranet UC001/007
 participant API as API UC005
 participant UC74 as Decisió UC074
 participant R as ManualRectification / InvoiceService
 participant DB as SIF
 participant W as Workers
 UI->>API: preview (UUID original, correcció, event aprovat)
 API->>UC74: revalidar font, política, correcció i entorn
 API-->>UI: fingerprint i efecte fiscal, sense moviment bancari
 UI->>API: confirm amb fingerprint
 API->>R: construir R, idempotència i transacció
 R->>DB: factura, registre, cua AEAT i PDF canònic
 R->>DB: lock original, vincle R, evidència i audit
 Note over API,DB: Aquest lot reutilitza el PDF del nucli, sense segona cua
 R-->>API: commit / mateix UUID en replay
 W->>DB: projecció WEB, document i AEAT independents
 Note over DB,W: errors postcommit es recuperen sense reemetre R
```

## Comparació i consolidació selectiva

[Inventari de 100 paths](2026-10-26-inventari.json): origen/destí, blobs Git de main i del lot, codi-drive i original quan existeixen, classificació i acció. Inclou els requisits explícits del gate de pàgina; és inventari de primer nivell, **no certificat de tancament transitiu/release**. La classificació expressa la consolidació física/procedència; l'adequació funcional només es dona pels controls descrits aquí.

- 72 **ja consolidats**, 26 **adaptats**, 2 **substituïts** en aquest tall de contingut. No hi ha un path d'aquest inventari pendent de promoció ni absent físicament. Les dependències no inventariades/release continuen **pendents de determinar** i no s'infereixen de la presència de les classes.
- PHP/JS del canal canònic es contrasta directament amb `codi-drive/intranet-actual/`; es preserven els guards i canvis de main. El proxy UC005 i el builder ja tenen diners exactes/identitat immutable de #880: no es torna a promocionar una còpia antiga.
- `original/intranet/` serveix per contrastar pàgina/JS/monòlit i els mutadors antics; `guardarDadesFactura_Factures.php` i `anularFactura_Factures.php` són substitucions 410, **no dependències perdudes** a recuperar.
- `intranet/Intranet.php`, el bootstrap, assets i endpoints que dossiers antics deien absents ja existeixen a main. No es copia el monòlit antic. Cal validar el runtime i la configuració actuals abans d'activar el canal.
- El codi SIF nou no té necessàriament homòleg a codi-drive/original; una diferència d'origen no és un defecte. No s'ha escrit a cap d'aquells directoris ni promocionat documentació històrica sense revisió.
- El lot adapta només el traspàs documental i proves associades. Cap runtime nou: el manifest PAY remot ja declara la classe; la prova nova és només de test.

## Defectes/dependències sense implementació competidora

| Troballa | Fitxer/prova | Propietat i estat |
|---|---|---|
| UC005-DOC-01, segona cua i formats sense consumidor | Bloc real de callback: baseline 0 PASS/8 FAIL; lot 8 PASS/0 FAIL. Sonda amb PDO simulat i resultat d'issuer sintètic, no confirm complet. | **Corregit en aquest lot**, no a main fins a integració autoritzada. |
| UC005-LINES-01, `fiscal_lines` es perd al proxy | `sifRectificarFactura.php::normalizeCorrection`; la funció exacta rep el camp però el resultat no el conserva. El builder exigeix línies normalitzades per a originals amb múltiples desglossaments. | Path del propietari **#880**. Es documenta [reproducció](../../05-proves-i-evidencies/UC-005/2026-10-26/proxy-probe.log), sense ampliar whitelist ni inventar tractament fiscal. També revisar normalització UC074 i fingerprint abans del traspàs. |
| UC074-READER-01, aprovació alternativa no llegible a la UI | `FiscalCorrectionApprovalService` desa fingerprint però no `changeset.correction`; `InvoiceQueryService` exigeix el snapshot. Sonda del front UC074 reexecutada: control productor dedicat PASS, forma alternativa FAIL. | **Front UC074**, #1296 per frontera política, branca de revisió Intranet per contracte comú. No s'ha duplicat el productor ni el lector. El segon FAIL NO_FISCAL_EFFECT de la mateixa sonda és fora del tram R d'aquest lot. |
| Política de la via alternativa no lligada al valor del servidor | `rectify.php` main no invoca `FiscalCorrectionPolicyVersionGuard`. #1296 conté el guard i el cablejat, encara no integrats. | #1296 `77adaea33b8486e056159073189d4f3dee6d2c5c`; prova del seu HEAD **NO EXECUTADA aquí**. Cap correcció competidora a `rectify.php`. |
| Figures i executors alternatius | #1316 `404dfe239e5ec9ad9e8279b8d7bf524839007cde`, #1313 `7039d528ede10dc7e7fee99a364fef8d7d8ed7d2`, obertes | Només frontera/dependència UC074; no formen part de l'emissió R ni s'han donat per integrades. |
| QA documental | #1288 `cf83a7342489aebb0f5b21fe64afca345a5ce0a9` | No s'han tocat els seus paths. La correcció de fixture d'aquest lot no coincideix amb la seva llista de fitxers. |

Les llistes de paths #880/#1296/#1313/#1316/#1288 es contrasten abans del canvi: cap ocupa els dos fitxers de codi/prova de confirmació ni la fixture d'emissor modificats aquí. #852 és tancada sense merge segons API: no es tracta com a implementació pendent íntegra ni es copia la seva branca.

## Proves executades i límits

PHP **8.4.27** local dins imatge existent `verifactu-php:8.4`; no s'ha construït ni descarregat cap runtime nou. [Logs](../../05-proves-i-evidencies/UC-005/2026-10-26/). Els recomptes següents són per runner i poden compartir tests; no sumar-los com a casos únics.

| Ordre (`php sif/tests/…`) | Resultat |
|---|---|
| `run-uc005-aeat-guard-fakepdo-unit.php` | 29 PASS / 0 FAIL |
| `run-uc005-aeat-source-unit.php` | 10 PASS / 0 FAIL |
| `run-uc005-cli-safety-pure.php` | 17 PASS / 0 FAIL |
| `run-uc005-fiscal-guards-unit.php` | 27 PASS / 0 FAIL |
| `run-uc005-money-boundaries-no-db.php` | 111 PASS / 0 FAIL, mbstring real |
| `run-uc005-resolver-fakepdo-unit.php` | 14 PASS / 0 FAIL |
| `run-uc005-source-guard-pure.php` | 32 PASS / 0 FAIL |
| `run-uc087-rectification-identity-no-db.php` | 30 PASS |
| `run-uc055-document-queue-no-db.php` | 29 PASS |
| `run-uc007-document-read-pure.php` | 8 PASS |
| `run-pdf-fiscal-unit.php` | Baseline 27 PASS / 1 FAIL; fixture corregida 28 PASS / 0 FAIL |
| `run-uc005-document-handoff-no-db.php` | Bloc baseline 0 PASS / 8 FAIL; bloc del lot 8 PASS / 0 FAIL |

La nova sonda executa amb `eval` **només el bloc documental extret literalment del callback**, amb fixtures d'issuer first/replay/ERROR/historical READY i PDO simulat. No executa aprovació, construcció de factura, callback complet, locks ni commit. La contraprova utilitza el mateix runner i el bloc immutable de HEAD local. La prova d'integració existent s'actualitza per exigir un PDF per factura (original + R = dos), identitat/version del job al replay i correspondència amb `operational_event`. **Aquesta prova completa NO S'HA EXECUTAT**: `TestDatabase::fresh()` aplica migracions i trunca dades, accions excloses de l'encàrrec actual.

Revisió estàtica: ordre issuer→PDF→callback, mateix camí de replay, worker només PDF, pipeline fiscal i descàrrega, paths i procedència. No s'etiqueta com a E2E. El nou workflow és preparació de CI, no un PASS remot.

## Configuració, dades i proves posteriors

1. Resoldre el contracte UC074→UI i fiscal_lines als propietaris, reconciliar política de #1296 i les decisions comunes sense fusionar branques en bloc. Validació fiscal E1/caller, R1/R3/R4 i IDOtro continuen segons les decisions vigents; no s'habiliten F3/R2/R5, R→R o S=0 per aquesta correcció.
2. Quan s'autoritzi la validació corresponent: suite UC005 completa amb MySQL aïllat, múltiples originals, locks, doble confirmació, replay, canvi de font i rollback. Incloure PDF canònic únic, ERROR sense regeneració i cas històric READY. Cap PASS actual de transacció real.
3. Després de publicar el codi i en el moment acordat: parelles INTRA/WEB/PAY, secrets/HMAC/replay, sessió/CSRF/rol/per objecte, URLs signades, flags/pins, issuer i versió documental, grants/outbox i dades de font AEAT. Aquest inventari no proporciona ni modifica secrets o valors efectius.
4. PDF/QR final amb lectura òptica, HTTP de descàrrega i custòdia/hashes/permisos; AEAT TEST request/response i conciliació de REVIEW; projecció WEB fallida postcommit sense reemissió. SMTP/banc només amb autorització i necessitat del procés d'origen. Prova crash #696 i altres verificacions expressament ajornades **NO EXECUTADES / AJORNADES**.

**DOCUMENTAT:** aquest dossier, inventari, índex, procedència i logs. **IMPLEMENTAT:** correcció acotada en branca. **PROVAT:** els runners i la sonda indicats, amb límits. **VERIFICAT:** comparació de fonts/paths i resultats locals, no hosting. **DESPLEGAT:** no. La publicació de commit/PR es registra al lliurament del xat; no implica integració ni tancament UC.
