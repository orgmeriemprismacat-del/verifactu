# UC-001 · Candidata d'integració conjunta d'emissió, lectura, documents i WEB

**16/10/2026 · ESTAT: CODI COMPOST EN BRANCA / UC OBERTA / NO-GO DE DESPLEGAMENT.**
Tall canònic: `main@e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`.
Branca: `integration/uc001-issue-document-web-20261016`.

## Què s'ha fet realment

- Construït un arbre d'integració sobre el **main exacte**, incorporant **els 24 blobs exactes** de #879 (6), #936 (5) i #838 (13), sense duplicats de fitxers i preservant tots els altres continguts de main. Commit inicial: `063c4ec9ecf055e15d115e43e7551961d1dd0a1f`.
- Afegit runner focalitzat `sif/tests/run-uc001-integrated-no-db.sh` i workflow separat `.github/workflows/uc001-integrated-no-db.yml` que no executen transaccions fiscals ni SQL.
- Incorporat el delta **ja desenvolupat en #876** (set blobs), per evitar una candidata d'UC-001 que ignori els errors de consulta, resultats parcials i documents buits d'UC-007. No s'ha modificat #876 ni s'ha afirmat que estigui a main.
- S'han mantingut **apagats per defecte** `SIF_WEB_FACT_RELS_OUTBOX_ENABLED` i `SIF_WEB_FACT_RELS_WORKER_ENABLED`. No hi ha migracions ni flags activats, ni FTP ni desplegament.

## Flux i punts crítics contrastats

1. `POST /api/factures/issue.php` → HMAC/anti-replay i rol → `InternalInvoiceIssuePayloadPolicy` (#879): rebutja sèrie R/tipus R1..R5, AEAT aportat pel caller, Redsys i UC-004 per la ruta genèrica. `InvoiceService` conserva els productors legítims de rectificatives a les rutes especialitzades.
2. `InvoiceService` → transacció → idempotència/seqüència/hash → `InvoiceRepository::createInvoiceGraph` → factura, línies, control i cua AEAT. En la candidata, #838 aporta l'outbox atòmic només quan la seva flag és exactament `1`.
3. Després del commit, `sync-web-invoice-relations.php` consulta SIF i WEB en connexions diferents, reclama la feina amb lease/token i revisa orígens INSCRIPCIO/grups WEB, tipus documental, duplicats i estats. Ni el worker ni el projector han de tornar a emetre factura ni fer un CHARGE.
4. `sifFactures.php` i `PrivateDocumentStore.php` (#876) fallen tancat en resposta de cerca incompleta o document buit; els punts d'entrada existents continuen sotmesos a sessió i permisos.
5. `intranet/SifInternalDocumentClient.php` (#936) reforça TEST IPv6 i limita el cos cURL a 20 MiB durant el transport, sense redireccions. No és generador PDF ni envia correus.

## Verificacions realitzades i NO realitzades

- **PASS local, amb blob exactament coincident amb #879:** `InternalInvoiceIssuePayloadPolicy.php` blob `0d3e98ecfb653e4ed8fbd3c3eef3d9e2e995947e`; 33 comprovacions dirigides amb PHP 8.4.24 sobre tipus R, ruta genèrica, AEAT, Redsys, UC-004, actor i negoci ordinari. És una **bateria de smoke independent**; la suite original d'11 mètodes del repositori no s'ha pogut executar en un checkout complet.
- **PASS local, blobs exactes de #936:** `SifInternalDocumentClient.php` `319f0d4235afb3638ecffacb35dd73e966627150`, `test-uc001-document-targets.php` `e04259961a7b9c820643ed2065c38e0dec57d0dd`, `test-uc001-document-curl-budget.php` `fc5b7a09ef0e0ad9221eeda37a47c5954f853f6a`. **12/12 targets + 4/4 cURL fake PASS**; anteriors 39/39 del paquet offline UC-001 també reproduïts. Cap xarxa real.
- **PASS de revisió estàtica del codi:** enllaços d'API, guard fiscal, enqueue condicionat, lease/token, parella física de BDs, escriptura WEB sense reemissió i proxy HMAC/documents. La revisió d'arbre no és un PASS de MySQL.
- **NO EXECUTAT:** runner combinat complet contra un checkout Git íntegre, `sif/tests/run-web-invoice-relation-writer-no-db.php`, `sif/tests/run-uc007-read-boundary-no-db.php`, `php sif/tests/run-uc001-issue-boundary.php`, suites MySQL/HMAC HTTP, dos workers, canvi d'any, PDF/QR real, AEAT, navegador i recuperació cross-host.
- **GitHub Actions:** el backend de jobs comprovat anteriorment mostrava `failure` amb 0 steps i cap runner; això **no prova FAIL del codi** ni permet certificar CI PASS. El nou workflow és una via de reproducció, no evidència fins executar-se.

## Complement d'execució local de 16/10/2026 — TEST REAL ADDICIONAL

Evidència versionada: [resultats de PHP sobre blobs exactes](../../05-proves-i-evidencies/uc001-integracio-2026-10-16/results.json).

- Executat amb PHP CLI 8.4.24 un conjunt de **33 assertions de política** sobre el blob exacte `0d3e98ec...`, amb 0 FAIL.
- Executat **el fitxer de test canònic** `sif/tests/Unit/WebInvoiceRelationProjectionPlanTest.php` (blob `67ce1a4f8d35...`) sobre el servei exacte `fd6ddadf585d...`: **PASS, exit 0**. Valida grup/doc, tipus RECTIFICATIVA, històric separat, REGAL sense grup inventat, conflictes i tipus exclosos.
- Executats **els tests canònics** `intranet/tests/test-uc001-document-targets.php` i `test-uc001-document-curl-budget.php` sobre els blocs exactes publicats: **12/12 i 4/4 PASS**, respectivament.
- 7 lints PHP PASS i script agregador local amb exit 0. La reproducció es va fer en un **subconjunt de fitxers reconstruït amb hash Git coincident**, no en el checkout complet ni en un servidor.
- **Aclariment de vigència:** l'apartat anterior que marcava `WebInvoiceRelationProjectionPlanTest.php` com a NO EXECUTAT ja està SUPERAT PER aquest complement només per aquest test unitari. `run-web-invoice-relation-writer-no-db.php`, suite original de política d'11 mètodes i `run-uc007-read-boundary-no-db.php` segueixen **NO EXECUTATS** en aquesta passada; MySQL/HTTP/E2E també.

## Dependències pendents, per tipus

**Codi/UI:** `Uc001InvoicePageCutoverGate` requereix 42 fitxers; `Intranet.php` ja està a main via #886 però falten `js/general.js`, els AJAX `mostraModalConsultaInformacio_Factures.php`, `mostraModalPrevFactura_Factures.php` i `descarregaFactura.php`. Les còpies de `original/` i `codi-drive/` tenen URLs de PROD fixes, dependències Moodle/Date i generació Dompdf o guards de mutació; **no copiar-les ni afegir endpoints 200 ficticis** per superar el gate. Preservar el 503 de la pantalla fins a una adaptació real provada.

**Dades/BD:** la migració històrica WEB.fact_rels comunicada com a feta no es reobre. L'outbox nou de SIF i el writer WEB són una qüestió posterior: verificar schema real, parella SIF/WEB, credentials específiques, seguretat en TEST separat, `sif_test*` destrüible i grups d'INSCRIPCIO amb dades sintètiques. No executar la migració amb aquesta candidata.

**Decisions:** no autoritza F2, R2/R5, fiscalitat PACK/GRUP multireceptor, ni recobrament. Rutes de UC-003/004/005/007/008/019 continuen amb els seus propis guards/PR. La sincronització no ha de provocar una segona factura després d'una fallada WEB.

**CI/operació:** abans de GO d'integració a main cal executar el runner de només lectura, recuperar logs/runner, validar MySQL8 dues connexions i HTTP real en aïllament. Activació i desplegament són decisions separades.

## Com executar el primer gate

```sh
bash -n sif/tests/run-uc001-integrated-no-db.sh
bash sif/tests/run-uc001-integrated-no-db.sh
```

El segon ordre fa comprovacions PHP i unitàries **sense BD ni credencials**, sobre un checkout complet. Si no existeixen les extensions i dependències requerides s'ha de registrar com a NO EXECUTAT/ERROR D'ENTORN, mai convertir-ho en PASS.

**No s'ha fet merge de cap PR a main, ni desplegament, FTP, migració, canvi de dades o activació de flags.** La presència simultània de codi és una **candidata d'integració de desenvolupament**, no una certificació d'ús real.

## Addenda 16/10/2026 02:53 Madrid — Canvi canònic de main i #838 fusionada

**Main verificat**: `ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1`. La **#838 ja està MERGED**, no és una PR pendent: la seva migració, runner, outbox i writer són ara codi versionat a main. **Això NO demostra que les taules siguin creades al hosting ni que el writer estigui actiu.** L'estat de migració històrica és separat i no es reobre.

La PR conjunta **#939** ha estat reconciliada selectivament mitjançant `fa2c04bd5eb8e40eda37996de79a214d55a87933`, amb pares del cap anterior i del main nou. L'arbre resultant conserva el **main actual complet** per als fitxers de #838 i els canvis **no integrats** procedents de #879 (política), #936 (client documental) i #876 (lectura), més els tests/docs específics de la candidata. Aquesta addenda **SUPERa només l'estat de la #838 descrita a la fotografia inicial del 16/10**; no altera les decisions ni atribueix dades o proves a un altre SHA.

**Verificació de frontera pendent:** el `Uc001InvoicePageCutoverGate` encara exigeix `js/general.js`, dos AJAX de modal històric i `descarregaFactura.php`, absents a main. A `codi-drive` els modals depenen d'API llegades i el PDF usa Dompdf; no s'han promocionat perquè això podria exposar lectura incompleta o generar un PDF no immutable.

**NO-GO intacte:** no s'ha executat la suite MySQL/HTTP completa ni s'han activat flags; PR #939 sense merge. Les proves locals publicades continuen limitades als blobs que identifiquen els seus propis SHA.
