# UC-036 · Revalidació del recorregut documental canònic (20/10/2026)

**Tipus de canvi:** documentació funcional/tècnica revalidada + regressió executable de retirada legacy; cap canvi a serveis productius. **Baseline:** `main@2e896a69ed75921cf65d157b1264f8590341eec5` (arbre `12cc1e74e4843dcc7f6fd946b56f555fb83e7342`). **AGENTS.md:** `8ece6077a291e927a528219a3fc70a4564fadaef`. **Abast:** UC-036 i fronteres documentals immediates amb UC-078, UC-055, UC-007 i UC-080. No és auditoria ni implementació dels seus altres recorreguts.

## 1. Regles, decisions i vigència

- Governança obligatòria: `AGENTS.md`, `00-control/01-governanca/registre-decisions.md` i `PROTOCOL-DECISIONS-2026-10-11.md`. Separar DOCUMENTAT, IMPLEMENTAT, PROVAT, VERIFICAT i DESPLEGAT.
- `DEC-UC078-FORMATS-2026-10-16-01` **ACORDADA:** document per al destinatari = **PDF amb QR incorporat**. L'XML per comunicar registres AEAT no és una factura XML/Facturae per al destinatari. La possibilitat tècnica de `TIPUS=XML|QR` al repositori i el mapa MIME de l'endpoint no autoritzen nou lliurament a usuaris. No generar PNG QR independent ni XML de factura per una inferència de la fitxa antiga.
- `DEC-DOC-PDF-2026-10-12-01`, `DEC-DOC-RETRY-2026-10-12-01` i `DEC-DOC-2026-10-12-01`: generació lligada a la transacció/job, recuperació dels bytes originals i comprovació òptica del PDF final, respectivament, en els termes registrats al repositori.
- `DEC-DOC-QUATRE-AMBITS-2026-10-17-01`: no promocionar tota la documentació històrica ni donar per validats UML sense contrast. La fitxa `documentacio-pendent-validacio/06-fitxes-funcionals/uc-036.md` i l'UML `documentacio-pendent-validacio/07-uml-integrat/uc-036-generar-consultar-documents.md` continuen com a **històric**. Les seves frases «no hi ha worker/endpoint» han quedat **SUPERADES PER #1170 + #1177** només quant al codi ja integrat; no quant a verificacions de hosting.
- #1170 (**merged**) integra PDF amb QR, writer privat, worker, custòdia i recuperació. #1177 (**merged**, commit `1a584036647f73aec9477973264df85e5ef63125`) integra lectura privada, metadades, ID estricte i endpoint signat; #1178 (**merged**) actualitza l'estat documental. Les PR d'origen #876, #921 i #923 estan tancades **sense merge directe**, perquè els seus blobs seleccionats es van incorporar per #1177. No reviure aquestes branques ni considerar «closed unmerged» sinònim d'absent.
- **Correcció no integrada:** [#1183](https://github.com/orgmeriemprismacat-del/verifactu/pull/1183), DRAFT, `head@db40eab58a25a2879999d87b693a55e110002943`, `base=main@2e896a69...`, és propietària del JS del modal, de `intranet/alumnes-factura.php`, dos runners, workflow i `UC-036/README.md`. No modificar ni duplicar aquests fitxers des d'aquest lot. #1184 és propietària de regressions postmerge UC-078, no de la retirada legacy INTRANET.

## 2. Recorregut real verificat estàticament

1. **Entrada productora:** una emissió/rectificativa SIF ja confirmada té `UUID_FACTURA` i snapshot fiscal congelat. La UC-036 **no emet** una segona factura ni altera pagaments/AEAT.
2. **Cua i reclamació:** `document_job` és creat/reutilitzat amb contracte idempotent (`DocumentJobRepository`). `sif/scripts/run-document-worker.php` és només CLI, verifica el root privat abans d'obrir SQL i configura `FiscalDocumentJobProcessor` amb filtre de tipus **PDF**; es necessiten configuració i programació d'execució reals, no acreditades aquí.
3. **Render/persistència:** `InvoiceDocumentSnapshotRepository::loadFrozen` → `VerifactuFiscalPdfRenderer` amb motor PDF + generador QR → `PrivateDocumentWriter::writeVerified`. El processador comprova extensió, contingut no buit i lease abans d'inserir `factura_documents` amb `ESTAT=READY` i completar `document_job` en una transacció; exigeix coincidència dels SHA-256 de custòdia i metadades.
4. **Recuperació:** si el fitxer privat ja fou publicat, recupera i verifica els mateixos bytes; no els re-renderitza amb bytes diferents. El processador té recuperació específica de l'últim intent esgotat abans de marcar l'ERROR terminal, reintents i registre d'incidències. `sif/scripts/recover-missing-pdf-jobs.php` és **DRY_RUN** per defecte i només pot activar `--apply --confirm-env=...` expressament; aquest lot no l'executa. `InvoicePdfJobRecoveryService` cerca ALTA fiscal elegible sense PDF job ni document READY, comprova snapshot i serialitza la decisió amb lock.
5. **Consulta (UC-007):** `intranet/alumnes-factura.php` carrega `intranet/js/alumnes-factura.js`; el canal consulta `intranet/ajax/alumnes/sifFactures.php` amb sessió/rol/origen i flag `SIF_UC007_QUERY_ENABLED`, mitjançant el client intern signat; el SIF proporciona metadades documentals (`InvoiceReadRepository::findDocumentMetadata`). Visualitzar metadades no concedeix dret als bytes.
6. **Descàrrega (UC-080):** modal → `POST intranet/ajax/alumnes/sifDocument.php` amb `SIF_UC080_DOCUMENT_ENABLED=1`, autenticació de sessió/rol, same-origin, JSON i ID decimal canònic → `SifInternalDocumentClient` → `POST /api/documents/download.php` en PAY. El SIF limita el body a **128 KiB abans de config/SQL/HMAC**, autentica i reclama anti-replay abans de parsejar JSON/ID, exigeix ID entre 1 i 2147483647 i resol l'abast `FULL`.
7. **Autorització i bytes:** `InvoiceDocumentAccessService` consulta `factura_documents` i `factura`, comprova la política de visibilitat i `ESTAT=READY|ARCHIVED` **abans** del fitxer, llegeix `PrivateDocumentStore::readVerified` amb límits, ruta privada i hash, escriu auditoria a `fiscal_document_access`, i retorna bytes amb `no-store` / `nosniff`. Cap accés a PDF pel simple coneixement de `document_id`.
8. **Notificacions:** el recorregut revisat no prova un nou email/outbox de lliurament documental de la UC-036. No inventar un correu ni donar per verificades les notificacions d'altres UC.

### Diagrama de seqüència revalidat (límits estàtics, no E2E)

```mermaid
sequenceDiagram
  participant Issue as Emissió SIF
  participant Job as document_job
  participant Worker as Worker PHP CLI
  participant Store as Custòdia privada
  participant Docs as factura_documents
  participant UI as INTRANET UC-007
  participant API as PAY API UC-080
  Issue->>Job: Assegura job idempotent PDF
  Worker->>Job: Claim i lease
  Worker->>Worker: Snapshot congelat + PDF/QR
  alt Bytes ja publicats
    Worker->>Store: readVerifiedIfExists (mateixos bytes)
  else Nova publicació
    Worker->>Store: writeVerified immutable
  end
  Worker->>Docs: Registre READY + hash
  Worker->>Job: COMPLETED en transacció
  UI->>API: POST signat, HMAC + ID
  API->>Docs: Llegir document i factura
  API->>API: ACL FULL + READY/ARCHIVED
  API->>Store: Llegir i verificar SHA-256
  API-->>UI: PDF o error tipificat
```

## 3. Errors, invariants i límits

| Condició | Resultat canònic / continuació |
| --- | --- |
| Mètode diferent de POST | 405 |
| Body de més de 128 KiB | 413, abans de SQL/HMAC a PAY |
| HMAC, replay o rol invàlids | Denegació; no lectura privada |
| ID negatiu, 0, booleà, flotant, `01`, `1abc` o overflow | 422 (després d'autenticar a PAY) |
| Factura fora d'abast `FULL` | 403 i auditoria `DENIED` |
| Document inexistent | 404 |
| Document `CREATED` / no publicat | 503; no oferir botó |
| Hash no coincident | 409 i auditoria de fallada |
| Ruta fora de custòdia / symlink | 403; mai exposar `public/` |
| Worker: render buit, extensió incorrecta, lease canviat, SQL fallit | reintents limitats/incidència; no regenerar factura |
| Caiguda després de publicar fitxer | verificar i reaprofitar bytes immutables; crash E2E ajornat |
| Antiga descàrrega `descarregaFactura.php` | 405 GET / 410 POST, prohibida la regeneració Dompdf |

**Defecte pendent del modal a main:** `intranet/js/alumnes-factura.js@80f805aecb14823ff73788acb8626c626d9ab8ec` encara mostra `CREATED` com a descarregable i aplica `parseInt` permissiu; #1183 proposa `daf5fe96eaaafc4fa964873181ef10512a23c21c` (20 casos V8 reportats PASS i pin actualitzat). Això és incoherència UI-contracte, **no bypass acreditat** del SIF; mantenir propietat #1183. Cal revalidar la PR contra `main` abans del merge autoritzat.

## 4. Matriu de consolidació i procedència

| Font / fitxer | Blob main o origen | Estat i acció |
| --- | --- | --- |
| `sif/scripts/run-document-worker.php` | main `adfe7bc0c9a3c5ee45669ccd6a675ce41ec72b89` | Ja consolidat; no duplicar |
| `sif/src/Service/FiscalDocumentJobProcessor.php` | main `9092da23fe326c2b617ee11e9736799e6a4df0f8` | Ja consolidat; recovery associat a #1170 |
| `sif/src/Repository/DocumentRepository.php` | main `adfc5aeb00cdbf411e92d5a3b4acccd6dad95928` | Ja consolidat, procedència #921/#1177 |
| `sif/src/Repository/DocumentJobRepository.php` | main `315c94c9b6dca04d276b0fba1eebb4ef790d7052` | Ja consolidat, procedència #921/#1177 |
| `sif/src/Service/PrivateDocumentStore.php` | main `b07c8d0b7fc45966d037a384d6ce37fbcb5f462d` | Ja consolidat, procedència #876/#1177 |
| `sif/src/Service/DocumentDownloadId.php` | main `cf176e66eaf32766dbe02c658b9734b73e9cdc2e` | Ja consolidat, procedència #923/#1177 |
| `sif/public/api/documents/download.php` | main `ac730efb4cac8f143ec8941ea09102f7fb6816a6` | Ja consolidat, procedència #923/#1177 |
| `intranet/ajax/alumnes/sifDocument.php` | main `d25ced18f9fc9e6973d2e0d614b222e5c0608f52`; codi-drive `a3983004bf86e00b4f7014cd743f31e18dd56568` | **Adaptat/canònic**: el codi-drive fa cast `(int)` permissiu; no restaurar-lo |
| `intranet/js/alumnes-factura.js` | main `80f805aecb14823ff73788acb8626c626d9ab8ec`; codi-drive `967395873d063b2b6564c331878c4b9e6a7a02bf`; original `4bbe64ccd7434c8aa907d04cb26c8a096be58422` | Main/codi-drive tenen defecte de render; original és via més antiga. **Pendent de promoció per #1183**, sense implementació competidora |
| `intranet/ajax/alumnes/descarregaFactura.php` | main `a5c495f433b250f890861d8ebc919e6dff6da100`; codi-drive `0c3c1d923331409c909684e06d8864a3e57d03c5`; original `188667c390d1367d834efb913671e498e427d581` | **Substituït deliberadament:** endpoint antic retirat 410. No restaurar Dompdf ni escriptures fiscals |
| Fitxa/UML a `documentacio-pendent-validacio` | `46b88eb394e1001053a5bdc8c0676a46ac158e82` / `56b08bb7c209bda0f27e29e95f290d13946937d7` | Històric, **pendent de promoció substantiva**; aquesta fitxa revalida el flux sense sobreescriure els originals |
| `intranet/tests/run-uc036-retired-legacy-download-pure.php` | nou blob `e9784da59a069b5855a9adbee158bb703b855baf` | **Nou**, regressió aïllada sense tocar les PR propietàries |

**Criteri comparatiu:** diferència respecte a `codi-drive` no equival a defecte: el proxy endurit i la ruta 410 són canvis deliberats. Ni `original/` ni `codi-drive/` s'han modificat.

## 5. Evidència d'execució i pendents

- **PASS natiu ara (PHP 8.4.24):** tres fitxers exactes de `main` `SifException.php@666b776e462322f5112b52908a178e9a026cc979`, `DocumentDownloadId.php@cf176e66eaf32766dbe02c658b9734b73e9cdc2e` i `run-uc036-document-id-pure.php@9b593b38a2f146ca382f9f67c8782bafaf218e32`; SHA `git hash-object` coincident; `php -l` 3/3; `php sif/tests/run-uc036-document-id-pure.php` **27 PASS / 0 FAIL** (fitxers isolats idèntics).
- **PASS natiu ara (PHP 8.4.24):** endpoint retirat `descarregaFactura.php@a5c495f433b250f890861d8ebc919e6dff6da100`, blob exacte de `main`; `php -l` del nou runner **PASS**; `php intranet/tests/run-uc036-retired-legacy-download-pure.php` **2 PASS / 0 FAIL** en còpia aïllada. La primera iteració del test fallà **1/2** per una emissió prematura d'output al propi runner (capçaleres CLI), corregida abans de publicar i repetida 2/2 PASS.
- **Resultats històrics no reexecutats en aquesta PR:** #1183 informa 20 PASS / 0 FAIL sobre V8 del JS candidat i 9 PASS / 11 FAIL del main; #1177 atribueix 27+23+6 PASS a proves originals; això **no acredita** una suite de checkout complet o CI. Les execucions d'Actions amb `steps=[]` tampoc permeten afirmar un FAIL funcional.
- **NO EXECUTAT / AJORNAT:** Node natiu #1183, navegador/DOM, HMAC i anti-replay HTTP reals, rols/ACL per empresa/participant en sessió, MySQL8 i transaccions/locks, emmagatzematge real/permissions, lectura QR òptica del PDF final, worker programat, capes DEV/PRE/PROD, proves de caiguda #696, SMTP/AEAT. No usar aquesta auditoria com a GO.
- **Entorns:** `sif_dev` / `sif_test` / `sif_pre` / `factures`, amb el canal INTRANET del mateix entorn. Verificar manualment `SIF_DOCUMENT_ROOT` fora de `public/`, configuració HMAC/endpoint signat, `SIF_UC007_QUERY_ENABLED`, `SIF_UC080_DOCUMENT_ENABLED`, rol `FULL`, cron de worker, dades sintètiques i consistència d'assets; **cap flag activat ni migració aplicada**.
- **Dependència immediata:** revisar i integrar #1183 només amb autorització després de checks; coordinar #1184 per proves postmerge. Documentar defectes de fitxers propietaris en aquestes PR, no obrir branques competidores. Aquesta PR només protegeix la via 410 i registra la traça funcional revalidada.

**Estat de la UC-036:** codi productiu principal **integrat**, regressió legacy **publicada en branca**, UI encara **en branca #1183**, verificació de flux real i entorn **no acreditada**. **No completada / NO-GO d'activació**. Sense merge, FTP, desplegament, dades, secrets, DDL ni activacions.

## 6. Continuació executable de branca (20/10/2026, sense merge)

**Reconciliació abans d'ampliar:** comparació de `main@2e896a69ed75921cf65d157b1264f8590341eec5` amb `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`: +7 commits, fitxers de UC-087/UC-116 i dependències WEB/PAY, **cap col·lisió** als fitxers d'aquesta PR (els dos inicials). No s'ha executat cap merge o rebase. Cal repetir la comparació just abans de qualsevol integració autoritzada.

**Fitxers nous en la mateixa #1190 (sense tocar #1183):**

- `intranet/tests/run-uc036-document-disabled-gates-pure.php` (Git blob `a4888045ceb8dfac4ef55b66c3249af69fca5a45`): tests sense BD ni HTTP dels punts d'entrada reals de consulta UC-007 i descàrrega UC-080, mentre les variables de disponibilitat NO són `'1'`. Comprova que l'OFF precedeixi els `require_once`, que UC-080 retorni 503 i `ok=false`, que UC-007 retorni 200 amb `FEATURE_DISABLED/results=[]`, i que no hi hagi bytes PDF. Quatre valors desactivats (unset/0/false/true), dos punts d'entrada, més guard de mètode GET: 11 comprovacions. Ni l'execució d'aquests tests ni el workflow habiliten flags.
- `.github/workflows/uc036-intranet-entrypoint-gates.yml`: lint PHP dels endpoints i runners, execució dels dos scripts purs. Separat del workflow del SIF i del workflow UI en branca #1183; no crea un altre renderer/client.
- [Evidència amb modes separats](../../05-proves-i-evidencies/UC-036/2026-10-20-intranet-off-legacy-regression.json).

**Reexecució real local sobre PHP 8.4.24:** `run-uc036-document-id-pure.php` **27/27 PASS**, tres fitxers PHP byte-exactes de `main` comprovats per Git blob SHA i lint; `run-uc036-retired-legacy-download-pure.php` **2/2 PASS**, runner i endpoint legacy byte-exactes de GitHub i lint. Nou test de flags OFF: `php -l` **PASS** i Git blob del runner local coincideix amb publicat; `11/11 PASS` només en **mirall local dels prefixos OFF**, deliberadament més curt que els endpoints canònics. Aquesta darrera execució **NO acredita** 11/11 en checkout Git complet. La suite publicada s'ha de tornar a executar com a runner natiu complet/CI. Aquest matís és obligatori abans d'etiquetar tests de la branca com a PASS integral.

**Cap funcionalitat pendent a promocionar dins l'àmbit propi d'aquesta branca de proves/documentació** després d'aquest canvi, però això **NO declara implementada/verificada la UC-036**: UI #1183 continua DRAFT; #1184 porta altres regressions del SIF; queden explícitament sense fer les proves de navegador, sessions, HTTP/HMAC/anti-replay reals, MySQL/concurrència, PDF/QR òptic, permisos de custòdia i validadors DEV/PRE. Crash PDF #696 expressament ajornat. No es fan merge, FTP, deploy, SQL/DDL ni activacions de flags.

## 7. Regressió HTTP real amb el canal desactivat · continuació 20/10/2026

El lot propi incorpora `intranet/tests/run-uc036-entrypoints-http-offline.php` (blob Git `2f75e4f9449897313a4d9ff33c981abed1d01d10`, commit `24adc678f5bb025769fcf0409ca4d21b21fef080`) i amplia el workflow `.github/workflows/uc036-intranet-entrypoint-gates.yml` (blob `16a07db0d713b358e02bfb9ac82c6466dfe4fa7f`, commit `a19fa882aeb0bbb738a9042e06eabc8d6261376a`). El test crea **un únic servidor PHP local a 127.0.0.1**, port efímer, amb un entorn fill que **no hereta secrets** i fixa `SIF_UC080_DOCUMENT_ENABLED=0`, `SIF_UC007_QUERY_ENABLED=0`, `SIF_ENV=local`. Demana només les tres rutes conegudes amb GET i POST, comprova 503/200(consulta `FEATURE_DISABLED`)/405/410 i `no-store`, i destrueix el procés fill. No prova un camí activat ni fa operacions contra el hosting.

**Execució real PHP CLI 8.4.24:** els bytes exactes del runner publicat es van contrastar amb `git hash-object` i el SHA de GitHub, `php -l` **PASS**. El runner va executar sis peticions HTTP al servidor PHP local, **6 PASS / 0 FAIL**, amb els *prefixos OFF reproduïts fidelment* de `sifDocument.php` i `sifFactures.php`; el fitxer `descarregaFactura.php` sí era complet i byte-idèntic al blob `a5c495f433b250f890861d8ebc919e6dff6da100` de `main`. **NO** declarar això un E2E de checkout complet ni verificar els cossos PHP restants. El workflow publicat executa la prova contra els fitxers sencers quan Actions arribi als passos.

**CI observada:** run `39388693272`, job `118514691604`, conclusió `failure`, però els passos recuperats són `[]`. És un estat **NO ACREDITAT** de la suite, no un FAIL de PHP observat. Les proves d'entorn, sessió/rol habilitat, HMAC, MySQL, permisos de custòdia, QR òptic i crash #696 (ajornat) segueixen sense executar. Veure [evidència amb fidelitat separada](../../05-proves-i-evidencies/UC-036/2026-10-20-intranet-off-legacy-regression.json).

Cap canvi als endpoints productius, `original/`, `codi-drive/`, JS/pin de la #1183 o serveis i proves de la #1184. El lot **queda implementat en la seva branca**, encara subjecte a execució CI real/checkout i revisió per integrar; **la UC-036 global no es considera completada ni desplegada**.

## 8. 21/10/2026 · Regressions natives sobre tres endpoints COMPLETS

**Baseline real revalidada:** main SHA c9b69d6da6f746131402725da030fc81cc83a681. Els tres endpoints documentals mantenen els blobs Git exactes del tall anterior, i cap dels sis fitxers propis de #1190 consta a main. Main ha avançat 136 commits des de la base original de la branca, corresponents a altres fronts. Sense merge ni rebase.

### Defecte reproduït i corregit en el runner

Una execució **real** amb les fonts COMPLETES va reproduir una fallada al runner anterior (blob a4888045ceb8dfac4ef55b66c3249af69fca5a45): **PHP Fatal error: Cannot redeclare function enrollmentIdsByIdentity()** perquè requeria diverses vegades sifFactures.php dins el mateix procés CLI. Les funcions PHP globals es compilen encara que un endpoint retorni anticipadament. És un **defecte del test**, no acreditació d'un defecte del canal productiu; podia quedar ocult usant prefixos reduïts.

**Correcció publicada:** commit 41e188e9112b206d5621b306c987f0d366a8533a; runner nou blob a427f0724da84195424546700e10ae52d7ac9f44. Ara cada cas executa un **procés fill PHP independent**, entorn estèril sense secrets heretats, flags UC007 i UC080 desactivats. Retorna un sobre estructurat JSON amb status i body64. No s'ha editat cap endpoint productiu ni activat cap flag.

### Execució exacta PHP 8.4.24

Els sis fitxers següents s'han descarregat a un arbre aïllat i contrastat individualment amb git hash-object, amb coincidència exacta del blob GitHub:

| Font | SHA Git |
| --- | --- |
| sifDocument.php | d25ced18f9fc9e6973d2e0d614b222e5c0608f52 |
| sifFactures.php | fa0a317449b1de00a159991e89f029825be6790e |
| descarregaFactura.php | a5c495f433b250f890861d8ebc919e6dff6da100 |
| run-uc036-entrypoints-http-offline.php | 2f75e4f9449897313a4d9ff33c981abed1d01d10 |
| run-uc036-document-disabled-gates-pure.php | a427f0724da84195424546700e10ae52d7ac9f44 |
| run-uc036-retired-legacy-download-pure.php | e9784da59a069b5855a9adbee158bb703b855baf |

**Resultats natius nous:** els 6 lints PHP PASS; **6/6 PASS** runner de loopback HTTP sobre endpoints complets, **11/11 PASS** runner de gates OFF corregit sobre endpoints complets i **2/2 PASS** de retirada legacy. Total **19 PASS / 0 FAIL** i **6 lints PASS**. El resultat anterior amb prefixos reduïts queda **SUPERAT PER la reexecució exacta del 21/10** per aquestes tres suites, sense esborrar la traça ni el FAIL inicial reproduït.

[Evidència d'execució exacta, amb SHAs, fallada original, correcció i límits](../../05-proves-i-evidencies/UC-036/2026-10-21-checkout-exact-native-php.json).

**Estat propi #1190:** implementació de tests i documentació completada i comprovada localment contra el codi íntegre del perímetre INTRANET desactivat; falta CI remot amb passos i verificació d'entorn. **UC-036 global encara NO-GO**, ja que la UI és propietat de #1183 DRAFT, les altres proves SIF de #1184 DRAFT i falten HTTP/HMAC ON, permisos reals, MySQL, custòdia PDF, QR òptic, DEV/PRE. Crash PDF #696 ajornat expressament. Cap merge, FTP, DDL, desplegament ni activació.
