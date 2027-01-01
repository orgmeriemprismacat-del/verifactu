# Segon pla de migració per lots: vinculacions històriques

No és un segon escriptor. El lector PAY DEV reprèn el cens segellat anterior, processa només les exclusions TRANSFER_LINK_EXTRA i TRANSFER_BRIDGE_REVIEW i publica un manifest compatible amb el compilador i el panell INITIAL_DOCUMENTS existent. No requereix PDF ni autorització de pagament; no escriu cap BD. Els UUID de PROD i el PK de la línia es resolen en el destí. DS_ORDER es manté literal si concorda amb GESTIO. La forma de pagament del pont absent es completa amb l'original quan és representable.

## 1. Preparació DEV (només quan no hi hagi un lot DEV actiu)

No pujar aquests PHP a PROD mentre hi hagi una execució de lots en curs: la versió de l'executor inclou les carpetes de migració. No modificar config ni manifest d'aquell lot.

Fitxers de GitHub → FTP PAY DEV (substituir prefix sif/ per htdocs/):
- private/migration/lots/document-plan.php
- private/migration/lots/sif-dev-transfer.php
- private/migration/lots/sif-dev-relations-transfer-cron.php
- private/migration/lots/sif-dev-transfer-compile.php
- private/migration/lots/document-coordinate-cron.php
- private/migration/produccio/jobs.php
- src/Service/HistoricalInvoicePayloadBuilder.php

Dependència prèvia: private/migration/lots/sif-dev-pending-review-cron.php (#3073). Mantenir el cens original i el seu compile-status. A private/migration/lots/analysis.local.php, dins l'array privat existent, afegir només:

    'sif_relations_source_run' => 'sif-registres-20261231-01',
    'sif_relations_run' => 'sif-registres-20261231-01-relacions-v1',

Mantenir sif_transfer_run i la fotografia actual mentre es prepara el lector. Executar per cron privat CLI (mateix mecanisme que el lector anterior) private/migration/lots/sif-dev-relations-transfer-cron.php, sense arguments, fins FINISHED. Resultat agregat: htdocs/private/migration-data/sif-dev-relations-transfer/report.json. El nou manifest es desa a migration-data/sif-dev-transfer/sif-registres-20261231-01-relacions-v1/manifest.json. Es recomana no sobrecarregar DEV amb dos lectors concurrents; acabar primer el diagnòstic si està en curs.

## 2. Compilar nou pla disjunt

Només quan el lector estigui FINISHED i s'hagin revisat els totals. A analysis.local.php:
- sif_transfer_run = sif-registres-20261231-01-relacions-v1.
- document_coordination_baseline = el SHA-256 exacte del pla coordinat anterior (camp plan de migration-data/document-coordination/status.json, no pas el manifest del lector). Mantenir initial_run, document_snapshot i dev_completion_run.
- Mantenir els dos camps sif_relations_* de dalt.

Executar sif-dev-transfer-compile.php fins FINISHED i després document-coordinate-cron.php fins FINISHED. Tots dos crons són a private/migration/lots/. La coordinació exigeix el pla anterior i la vinculació amb l'índex compilat anterior, comprova que no hi hagi intersecció de claus i no reemet les entrades GESTIO del pla de referència. Només s'emet la cohort suplementària; no s'elimina cap registre del pla anterior.
Resultats independents:
- migration-data/sif-dev-transfer/sif-registres-20261231-01-relacions-v1/compile-status.json
- migration-data/document-coordination/supplements/sif-registres-20261231-01-relacions-v1/status.json
- migration-data/document-coordination/supplements/sif-registres-20261231-01-relacions-v1/ftp-files.json

Els fitxers amb nom hash es mantenen al directori document-coordination/plans i migration-data/evidencies. El camp delta.not_selected_review reflecteix la cohort anterior que deliberadament no s'inclou, no una eliminació. Els nous ponts depenen de la factura històrica prèviament migrada o inclosa al nou pla.

## 3. PROD, després del tancament de la migració en curs

Promoció selectiva dels fitxers runtime imprescindibles (no els crons lectors DEV):
- private/migration/lots/document-plan.php
- private/migration/produccio/jobs.php
- private/migration/incremental-dev/panell/sif.php
- private/migration/incremental-dev/panell/runner.php
- src/Repository/HistoricalInvoiceMigrationRepository.php
- src/Service/HistoricalInvoicePayloadBuilder.php

Transferir els fitxers del nou ftp-files.json pels mateixos directoris privats que el primer pla, després de tancar l'execució anterior. Crear un run nou INITIAL_DOCUMENTS al panell de lots, document_plan = nou SHA (status.json), manifests en ordre exacte, mateix snapshot i resta de gates, permisos nous per al manifest. El panell divideix, previsualitza, aplica, verifica i reprèn com abans; les factures precedeixen els ponts. No reutilitzar el permís ni el cursor del pla anterior. No executar automàticament.

## Evidència i límits

Proves locals PHP 8.3 WASM (sense MySQL): regressions de lector i executor; referència DS_ORDER amb zeros, línia d'altra factura rebutjada, forma de pagament GESTIO, exclusió de claus prèvies, revalidació i remapeig de PK de línia a destí (PDO de prova). Fitxers PHP parsejats. No hi ha validació ni aplicació al hosting. Els casos sense mètode, referència original coherent, membres o altres camps necessaris continuen en revisió. No hi ha pivots nous de pagament, flags, correus, crides AEAT ni PDFs.
