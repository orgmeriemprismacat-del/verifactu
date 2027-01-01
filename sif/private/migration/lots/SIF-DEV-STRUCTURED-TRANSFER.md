# Quart pla de registres històrics · rectificatives i ponts

Abast focalitzat: 293 resultats TRANSFER_RECTIFICATION_METADATA i 194 TRANSFER_BRIDGE_REVIEW del tercer manifest segellat. La qualificació individual pot produir menys o més unitats candidates (factura i pont separats). La resta de discrepàncies de família/IDPAG, import, número o altres metadades no es flexibilitzen. Les fonts es llegeixen en transaccions de només lectura; no s'emeten documents ni es registren cobraments.

## PAY DEV · després que acabin el tercer compilador i coordinador

Conservar la informació dels tres plans previs intacta. Pujar des del repositori sif/ a htdocs/:
- private/migration/lots/document-plan.php
- private/migration/lots/sif-dev-transfer.php
- private/migration/lots/sif-dev-relations-transfer-cron.php
- private/migration/lots/sif-dev-structured-transfer-cron.php
- private/migration/lots/sif-dev-transfer-compile.php
- private/migration/lots/document-coordinate-cron.php
- private/migration/produccio/jobs.php

A private/migration/lots/analysis.local.php afegir, mantenint els tres identificadors previs:
```php
'sif_structured_run' => 'sif-registres-20261231-01-estructurats-v1',
```
Executar private/migration/lots/sif-dev-structured-transfer-cron.php en CLI privat sense arguments fins FINISHED. No necessita canviar sif_transfer_run durant la lectura.

Informe: htdocs/private/migration-data/sif-dev-structured-transfer/report.json. Verificar target_status, selected_kind, manifest, production_writes=0, approvals=0. Si hi ha bloquejats, no inferir dades. Si no hi ha candidats, no compilar un pla aplicable.

## Compilació i coordinació

Després de FINISHED, conservar els tres documents de coordinació, les seves evidències i els hashes. A analysis.local.php:
- sif_transfer_run = sif-registres-20261231-01-estructurats-v1
- document_coordination_baseline = SHA del pla original
- document_coordination_previous_supplement = SHA del segon pla
- document_coordination_remainder_baseline = camp plan del status.json de coordinació del tercer pla (no el SHA del lector).
- mantenir els identificadors de run sif_relations_*, sif_remainder_run, sif_structured_run, initial_run, document_snapshot i dev_completion_run.

Executar sif-dev-transfer-compile.php i document-coordinate-cron.php com en els anteriors. Els tres índexos anteriors han de ser segellats, coincidir amb la mateixa fotografia de GESTIO i no compartir claus. Informe del compilador: htdocs/private/migration-data/sif-dev-transfer/sif-registres-20261231-01-estructurats-v1/compile-status.json. Coordinació: htdocs/private/migration-data/document-coordination/supplements/sif-registres-20261231-01-estructurats-v1/status.json i ftp-files.json.

## PAY PROD · mai mentre hi hagi una execució de migració activa

Promocionar el runtime de les PR prèvies i private/migration/lots/document-plan.php, private/migration/produccio/jobs.php, private/migration/incremental-dev/panell/base.php i private/migration/incremental-dev/panell/sif.php. No copiar crons lectors de DEV al servidor de producció. Aplicar només després de finalitzar els tres plans anteriors, amb nou run INITIAL_DOCUMENTS, exactes manifestos/evidències, preflight, controls de versió, autorització, journal i conciliació. Cap flag ni operació financera activats pel codi.

No s'ha verificat el hosting ni executat MySQL amb aquest canvi.

Validació local PHP 8.3 WASM: 115 contractes migrador, 30 coordinació, 27 revisió, 18 inspecció i regressions PROD PASS. Parse i diff check PASS.
