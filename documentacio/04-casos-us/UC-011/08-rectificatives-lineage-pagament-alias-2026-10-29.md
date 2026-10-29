# UC-011 — Rectificatives històriques, data de pagament i identitat del llegat (29/10/2026)

**Responsabilitat:** PR #870. **Entorn:** cap execució sobre bases reals, cap importació/merge/FTP/AEAT. Contrastar amb PR #1410 sense duplicar DDL ni ETL comercial.

## Què s'ha implementat de debò

1. `HistoricalRectificationEvidence::prepare` normalitza únicament dades **revisades individualment** per a una R. Exigeix `fiscal_type` R1–R5 en el builder existent i, a `evidence.rectification`, `original_legacy_id`, `original_uuid_factura`, `original_num_visible`, `mode` (`DIFERENCIES` o `SUBSTITUCIO`), `reason`, `review_reference` i els tres flags explícits de verificació.
2. `HistoricalInvoiceRectificationLinkRepository::reconcile` s'executa **dins de la transacció** de `HistoricalInvoiceMigrationService`: bloqueja l'original pel seu UUID, comprova emissor, número visible original i procedència `HISTORIC_WEB_FACTURES/SOURCE_ID`, i afegeix el vincle `factura_rectificacio` una sola vegada. Un reintent divergent o una rectificativa reutilitzada sense vincle existent falla amb conflicte. No muta la factura original, ni genera registre/QR/AEAT o moviments de diners.
3. Una original **D d'arxiu** només s'admet amb `archive_alias_audit_verified=true`, decisió `DEC-DATA-HISTORICAL-D-ARCHIVE-2026-10-14-01` i esdeveniment SIF `IMPORT_HISTORICAL_ALIAS/APPROVED_LEGACY_ALIAS` únic amb UUID i numeració exactes. Aquests 17 àlies importats **no s'importen de nou**.
4. L'adaptador històric ara propaga `gestio.factures.data_pagament` a `payment_date` / `sif.factura.DATA_PAGAMENT`. Una data NULL conserva NULL; una data zero o impossible bloqueja la fila per revisió. **No crea CHARGE ni passa `UNKNOWN` a `PAID`**.
5. El dump `gestio.facts_rels` del 28/10 té zero files. Per aquesta casuística, sense suplantar evidència, s'admet preparar el payload només amb `legacy_relation_absence_verified=true`, `independent_document_source_reviewed=true`, SHA-256 exactament fixat al dump i la revisió individual fiscal existent. No es dedueixen inscripcions del grup.
6. El conciliador compara **primer `gestio.factures.id` → `sif.fact_rels.SOURCE_ID` → `UUID_FACTURA`**; només després compara numeració original. Diferències de zeros no constitueixen renumeració; una numeració D/irregular és revisió d'àlies i mai una factura absent per si sola. La prova `sif/scripts/uc011-historical-dev-trial.php` comprova origen abans de processar i no reemet les ja vinculades.

## Fotografia exacta dels dumps (no LIVE)

- 64.472 factures origen; 63.977 factures SIF; **17 àlies D aprovats** ja importats.
- **495 files d'origen sense UUID SIF** (121 d'emissor SL fora de l'abast de l'associació, tres exclusions duplicades, 306 pendents de revisió del tall antic, 65 files posteriors).
- 145 files de `factura_rectificacio` existents vinculades a **143 UUID de R**; dues R tenen dues originals cadascuna. Totes registren `MODE_RECTIFICACIO=DIFERENCIES`. Les quatre originals es preserven.
- De les **293 R sense vincle d'origen SIF**, 275 tenen una sola A candidata pel grup, 17 en tenen diverses i una no en té cap. **Aquest índex no prova l'original ni el mode fiscal**. Les 293 continuen sense autorització fins revisió individual.
- 64.434 `data_pagament` no nul·les i no zero a GESTIO; cinc discrepàncies de data entre documents ja vinculats GESTIO/SIF. **No fer UPDATE de DATA_PAGAMENT a factures històriques importades sense resolució material i política d'immutabilitat**.

## Flux d'ús executiu, per lots (DEV)

1. Comprovar `historical_invoice_legacy_coverage` amb `sif/scripts/preflight-uc011-legacy-coverage.php` i el ledger/hash. L'estructura canònica existeix a main; al dump analitzat no consta aplicada. La seva DDL/backfill es gestionen **exclusivament amb MigrationRunner i preflight net**, mai amb una taula rival.
2. Per cada R, recuperar de l'origen el document i **identificar de manera inequívoca** l'A original. Si només existeix una candidata per `factura_relacionada`, és una pista per revisar, NO prova suficient. Si la factura original no és al SIF, primer revisar/importar l'original amb procedència i permisos.
3. Completar privatament un manifest d'1 a 10 elements amb evidència independent; s'ha de fixar `source_dump_sha256`, `original_invoice_verified`, `fiscal_details_verified`, `non_verifactu_verified`, emissor i receptor, detall exacte de línies i impost, `emesa_abans_cobrament` diferenciada de `E_FACT`, i `evidence.rectification` revisada. La marca `legacy_relation_absence_verified` **no és prova d'un cobrament**.
4. Executar primer la simulació: `php sif/scripts/uc011-historical-dev-trial.php --manifest=/private/reviewed.json`. Aquest CLI comprova l'ID i UUID **abans** de la numeració. Només en `sif_dev`, amb manifest aprovat i backup/checks, és possible la via protegida `--execute-dev --confirm=IMPORT_HISTORICAL_ONLY_TO_SIF_DEV`. No s'ha executat en aquest treball.
5. Fer postflight de `factura`, `factura_rectificacio`, `fact_rels`, `historical_invoice_legacy_coverage`, totals/data/UUID, comprovació de zero `factura_registres/fiscal_queue` retroactius, reintent idempotent i verificació de les relacions WEB. Mai actualitzar fiscal_sequence o hash chain.
6. Separar els cinc casos `DATA_PAGAMENT` preexistents amb discrepància: **REVIEW_REQUIRED** en lloc d'escriure o inventar moviments.

## Validació i límits

- Proves locals inicials de la política i el vincle: **17 PASS** amb PHP 8.4, PDO simulat i cap base real. `php -l` PASS dels dos fitxers purs originals. Runners de prova addicionals versionats a `sif/tests/run-uc011-rectification-evidence-no-db.php`, `run-uc011-identity-first-aliases-no-db.php` i la regressió actualitzada `run-uc011-target-reconciliation-no-db.php`; reexecució sobre HEAD final amb full autoload, mbstring, MySQL 8 i tests d'integració encara **PENDENT**.
- Cap prova de factura R real ni del model de substitució, no s'ha seleccionat per una persona autoritzada cap mode R pendent, cap importació real, cap rehash fiscal, cap custòdia massiva o PDF original fabricat.
- A falta de PDFs originals arxivats, el renderitzat a partir de la informació històrica té caràcter de **còpia reconstruïda**, no d'original recuperat. Cal conservar procedència, versió de renderer i dades font; no es presenta com PDF original immutable.
- Frontera: PR #1410 migracions generals; PR #870 conciliació fiscal i econòmica, amb els 495 documents sense origen, rectificatives i dates. No s'han alterat fitxers de la #1410.

**Estat:** desenvolupament de les tres peces demanades en candidata; **NO-GO d'importació massiva**, pendent aprovació documental per document, schema/ledger, test MySQL real, autorització fiscal i QA de l'entorn.

## Continuació executable: índex de candidates R (29/10)

L'índex implementat `sif/src/Service/HistoricalRectificationCandidateIndex.php` classifica les rectificatives per grup i emissor sense inferir mai la factura original com a comprovada. Els codis `SINGLE_ORIGINAL_CANDIDATE_REVIEW`, `MULTIPLE_ORIGINAL_CANDIDATES`, `NO_ORIGINAL_CANDIDATE`, `ORIGINAL_NOT_LINKED_IN_SIF`, `ALREADY_LINKED_BY_SOURCE_ID` i `ISSUER_OUT_OF_SCOPE_REVIEW` són **només estats de revisió**. Per a una sola original vinculada, retorna l'ID i UUID tècnics i número SIF com a suggeriment, amb `mode=null`, `reason=null`, `import_authorized=false`.

**Execució local CLI en lectura, amb JSON fora de GitHub i DocumentRoot**, contenint arrays `invoices` (GETIO factures, amb `id,tipus,entitat,factura_relacionada`) i `sif_origins` (SIF fact_rels amb `SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,UUID_FACTURA,NUM_VISIBLE`):

```sh
php sif/scripts/preview-uc011-rectification-candidates.php /private/uc011-r-snapshot.json --after-id=0 --limit=100
php sif/tests/run-uc011-rectification-candidates-no-db.php
```

Això permet passar les **293 R pendents** per lots, prioritzant les 275 amb una sola A candidata (segons el dump del 28/10) per fer-ne la verificació documental, sense autoritzar en bloc cap R. Les altres 17 amb múltiples candidates i la R d'emissor buit requereixen més recerca d'origen. Les **143 R ja vinculades** (amb 145 relacions de rectificació) no es tornen a processar. Dues tenen dues originals acreditades al SIF: `R2022/36` i `R2026/21`.

**Proves del classificador:** 7/7 casos sintètics PASS al tall local i runner expandit de 8 casos versionat; **reexecució exacta del runner publicat, executant amb l'autoload de la branca completa, encara pendent**. Aquest inventari no genera `evidence.rectification` automàticament ni pressuposa el motiu o mode fiscal.

## Revisió contrastada: 293 R, cinc dates i àlies d'arxiu

**Fonts reprocessades en lectura:** `gestio (2).sql` SHA-256 `291a0e8c7fb1611296e58cb126c40fc9c9660ca5fd72f1ddc8f6ae9e93a06e9f` i `sif_dev (5).zip` SHA-256 `09ad0d97dfbe7ee9396a08a0eb82b5a1adf2743ec8973942dcbaddfca4ec43e9`. Recompte de 64.472 factures GESTIO i 63.977 factures SIF, 63.977 orígens únics.

L'inventari per **ID origen** identifica **293 rectificatives R sense UUID d'origen al SIF**: 275 amb una única A candidata pel grup i emissor, 17 amb diverses A candidates i **una** (`R2023/8`, ID `52431`) amb **emissor buit**, encara que té candidata de grup. El recompte anterior «una sense candidata» queda **superat per aquesta verificació**: cal corregir el buit d'emissor abans de tractar-la com a associació; no és una imputació fiscal autoritzada.

S'han localitzat **cinc dates divergents en documents ja importats**: ID `58989` (`A2025/271`) conté la data invàlida `0000-00-00` a GESTIO i NULL al SIF; IDs `62348`, `64919`, `64943`, `64944` tenen `2026-10-25 00:00:00` a GESTIO i NULL al SIF. **No executar UPDATE sobre aquests documents sense comprovació d'origen i normativa d'immutabilitat**. El codi de propagació només afecta les noves migracions revisades.

La relació D aprovada ha estat contrastada **físicament** als dos registres `operational_event` (`HISTORICAL_ALIAS_IMPORT`) i `sif_audit_event` (`IMPORT_HISTORICAL_ALIAS`), amb `APPROVED_LEGACY_ALIAS` i JSON `decision`, `num_visible`, `uuid_factura`. El gate implementat comprova precisament la segona prova per UUID i número, amb comptatge únic.

**Paquet de revisió privat** generat localment, **no pujat a GitHub**: CSV de 293 candidates tècniques, CSV de cinc discrepàncies temporals, SHA de fonts i resum no executable. Les sortides mantenen `mode` i `reason` buits i `import_authorized=FALSE`. Dues bateries de codi local sense MySQL: **20/20** política i enllaç R/FakePDO, **9/9** índex R candidates, lint dels tres components; reexecució de la branca GitHub íntegra i MySQL real pendents.

Les 275 candidates poden **prioritzar** la revisió; no és permís per inferir automàticament `DIFERENCIES` o `SUBSTITUCIO`, la causa exacta ni el fet de cobrament. No es modifica `sif_dev`, `factura_registres`, `fiscal_queue`, `fiscal_sequence` ni la cadena fiscal.
