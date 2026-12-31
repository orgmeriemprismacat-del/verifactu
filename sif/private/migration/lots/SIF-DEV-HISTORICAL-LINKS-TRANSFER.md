# Cinquè pla · vinculacions històriques originals

[Decisió de Meriem](../../../../00-control/01-governanca/DEC-MIG-SIF-VINCLES-HISTORICS-2026-12-31-01.md).
Es revisen exclusivament els 724 resultats TRANSFER_LINK_EXTRA del tercer manifest. El quart manifest segellat i els tres anteriors s'exclouen íntegrament. No es modifica el run del quart pla, ni es torna a censar SIF complet. Lectura limitada, sense escriptura de BD, emissió de factura, PDF, flags o cobraments.

## PAY DEV · després que acabin el quart lector, compilador i coordinador

No penjar els PHP comuns durant l'execució del quart. Copiar de GitHub (prefix sif/) a htdocs/:
- private/migration/lots/document-plan.php
- private/migration/lots/sif-dev-transfer.php
- private/migration/lots/sif-dev-relations-transfer-cron.php
- private/migration/lots/sif-dev-historical-links-transfer-cron.php (nou)
- private/migration/lots/sif-dev-transfer-compile.php
- private/migration/lots/document-coordinate-cron.php
- private/migration/produccio/jobs.php

A private/migration/lots/analysis.local.php afegir dins l'array privat:
```php
'sif_historical_links_run' => 'sif-registres-20261231-01-vincles-v1',
```
Conservar els quatre noms de run i tots els hashes, pins, snapshot i valors locals previs. Executar únicament private/migration/lots/sif-dev-historical-links-transfer-cron.php per cron CLI privat sense arguments fins FINISHED. Informe: htdocs/private/migration-data/sif-dev-historical-links-transfer/report.json. Verificar target_status=724 si el manifest no ha canviat, selected_kind, selected_member_idpag, review_link_idpag, bloquejos i hash manifest. Null/zero/nonempty es distingeixen i no es dedueix un cobrament; la causa de revisió es conserva a les pàgines privades. Els tipus no suportats no es descarten ni reescriuen parcialment. Si el quart o cinquè no té candidats, enviar l'informe i no construir a cegues un pla buit.

## Compilació i coordinació

Un cop cinquè lector FINISHED, aturar-lo, canviar sif_transfer_run = sif-registres-20261231-01-vincles-v1. Mantenir document_coordination_baseline (primer pla), document_coordination_previous_supplement (segon), document_coordination_remainder_baseline (tercer). Afegir document_coordination_structured_baseline amb SHA del **camp plan** del status.json de coordinació del quart; no és SHA del lector. Executar sif-dev-transfer-compile.php fins FINISHED, aturar-lo, després document-coordinate-cron.php fins FINISHED, aturar-lo. Conserva tots els índexos previs i revalida que la unió sigui disjunta.

Resultats:
- htdocs/private/migration-data/sif-dev-transfer/sif-registres-20261231-01-vincles-v1/compile-status.json
- htdocs/private/migration-data/document-coordination/supplements/sif-registres-20261231-01-vincles-v1/status.json
- htdocs/private/migration-data/document-coordination/supplements/sif-registres-20261231-01-vincles-v1/ftp-files.json

## PROD

No publicar PHP nous durant un run actiu. Promocionar dependències de plans anteriors, i private/migration/lots/document-plan.php, private/migration/produccio/jobs.php, private/migration/incremental-dev/panell/sif.php. No copiar crons lectors de DEV. Després de conciliació de plans 1–4, copiar pla i manifests des de DEV document-coordination/plans i proves des d'evidencies al directori privat del motor PAY PROD, noms SHA sense extensió, permisos 0600. Mantenir snapshot verificat i crear run INITIAL_DOCUMENTS diferent, amb manifests exactes en ordre, preflight, autorització temporal pròpia i conciliació. Sense saltar conflictes ni editar registres previs.

Validació local PHP 8.3 WASM: 137 contractes migrador, 30 coordinació, 27 revisió, 18 inspecció i regressions PROD PASS. Parse i diff check PASS. Proves de prodJob amb fixtures PDO sense connexió i postlectura exacta. No s’ha executat MySQL ni el hosting.
