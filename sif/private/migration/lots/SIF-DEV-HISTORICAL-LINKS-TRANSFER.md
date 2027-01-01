# Cinquè pla · vinculacions històriques originals

[Decisió de Meriem](../../../../00-control/01-governanca/DEC-MIG-SIF-VINCLES-HISTORICS-2026-12-31-01.md).
Es revisen els 724 resultats TRANSFER_LINK_EXTRA del tercer manifest i, si s'han declarat explícitament en configuració privada, originals no expedits amb col·lisió de número. Els originals pendents no són factures ni cobraments. El quart manifest segellat i els tres anteriors s'exclouen íntegrament. No es modifica el run del quart pla, ni es torna a censar SIF complet. Lectura limitada, sense escriptura de BD, emissió de factura, PDF, flags o cobraments.

## PAY DEV · després que acabin el quart lector, compilador i coordinador

No penjar els PHP comuns durant l'execució del quart. Copiar de GitHub (prefix sif/) a htdocs/:
- private/migration/lots/document-plan.php
- private/migration/lots/pending-issue.php (nou)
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

## Original no expedit amb numeració duplicada (opcional, només cinquè lector)

Abans d'iniciar el lector del cinquè pla, declarar els casos verificats a
`analysis.local.php` (exemple fictici, no copiar les dades d'exemple).
```php
'sif_pending_issue_cases' => [[
    'pending_policy'=>'GESTIO_UNISSUED_COLLISION_V1',
    'not_issued'=>true,
    'source_id'=>101, 'owner_source_id'=>102,
    'number'=>'A2024/15', 'family'=>201, 'owner_family'=>202,
    'amount'=>'15.00', 'owner_amount'=>'25.00',
    'method'=>'TPV', 'order'=>'EXAMPLE',
    'members'=>[['id'=>301,'idpag'=>401]],
]],
```
No és un flag d'emissió ni un permís d'aplicació. Només s'accepten originals
A no expedits (generada NULL, E_FACT=0), amb atestació de l'operador, origen
i propietari diferents, famílies disjuntes, identitat i import comprovats,
i família/membres/IDPAG exactes a GESTIO i WEB. Es comprova que DEV preserva
la factura propietària i que l'original pendent no té factura ni vincles
SIF. L'original i el propietari es tornen a verificar a PROD. El lector
segella la configuració en el binding i compta PENDING_ISSUE separat. Si ja
s'ha iniciat el cinquè lector amb una altra configuració, no editar ni
reiniciar el seu estat: utilitzar un run nou abans d'executar el sisè pla.
No s'ha de publicar cap cas real al repositori.

## Compilació i coordinació

Un cop cinquè lector FINISHED, aturar-lo, canviar sif_transfer_run = sif-registres-20261231-01-vincles-v1. Mantenir document_coordination_baseline (primer pla), document_coordination_previous_supplement (segon), document_coordination_remainder_baseline (tercer). Afegir document_coordination_structured_baseline amb SHA del **camp plan** del status.json de coordinació del quart; no és SHA del lector. Executar sif-dev-transfer-compile.php fins FINISHED, aturar-lo, després document-coordinate-cron.php fins FINISHED, aturar-lo. Conserva tots els índexos previs i revalida que la unió sigui disjunta.

Resultats:
- htdocs/private/migration-data/sif-dev-transfer/sif-registres-20261231-01-vincles-v1/compile-status.json
- htdocs/private/migration-data/document-coordination/supplements/sif-registres-20261231-01-vincles-v1/status.json
- htdocs/private/migration-data/document-coordination/supplements/sif-registres-20261231-01-vincles-v1/ftp-files.json

## PROD

No publicar PHP nous durant un run actiu. Promocionar dependències de plans anteriors, i private/migration/lots/document-plan.php, private/migration/produccio/jobs.php, private/migration/incremental-dev/panell/sif.php. Copiar també private/migration/lots/pending-issue.php, private/migration/lots/adapters.php i private/migration/incremental-dev/panell/runner.php. No copiar crons lectors de DEV. Si hi ha PENDING_ISSUE, executar una sola vegada el DDL private/migration/lots/schema-pending-issue.sql a FACTURES PROD, no a GESTIO, abans de previsualitzar el cinquè. La nova taula InnoDB guarda només metadades i evidència; la transacció i el journal prisma_migration_v3 impedeixen duplicats i comproven el registre també en reintents. No es crea cap factura, PDF, registre fiscal, pagament ni moviment de seqüència. Després de conciliació de plans 1–4, copiar pla i manifests des de DEV document-coordination/plans i proves des d'evidencies al directori privat del motor PAY PROD, noms SHA sense extensió, permisos 0600. Mantenir snapshot verificat i crear run INITIAL_DOCUMENTS diferent, amb manifests exactes en ordre, preflight, autorització temporal pròpia i conciliació. Sense saltar conflictes ni editar registres previs.

Validació local PHP 8.3 WASM: 137 contractes migrador, 30 coordinació, 27 revisió, 18 inspecció i regressions PROD PASS. Parse i diff check PASS. Proves de prodJob amb fixtures PDO sense connexió i postlectura exacta. No s’ha executat MySQL ni el hosting.

## Conciliació de pendents

A FACTURES PROD, verificar que els registres PENDING_ISSUE tenen exactament
una entrada corresponent a prisma_migration_v3 del cinquè run, i que no hi
ha factura, cobertura ni vincle SIF del mateix source_id. El número original
és només una referència històrica, no és un número fiscal assignat. El registre
no habilita un circuit d'emissió: qualsevol emissió posterior requerirà
resolució explícita i el circuit ordinari, no una reimportació.

## Si no es crea report.json

El llançador CLI escriu `htdocs/private/migration-data/sif-dev-historical-links-transfer/boot-report.json` abans de carregar les dependències. `MISSING_DEPENDENCY` indica el nom exacte (inclòs `pending-issue.php` si la versió de `document-plan.php` o del lector l'exigeix); `SHARED_READER_OUTDATED` indica que falta el lector comú compatible; `DEPENDENCY_PARSE_ERROR`/`READER_BOOT_EXCEPTION` indiquen el fitxer i la línia sense divulgar secrets. `READER_REPORT_AVAILABLE` remet al report del lector. `NO_NEW_READER_REPORT` indica sortida sense nou informe, inclòs un possible lector ocupat. Si tampoc apareix el boot-report, verificar que el cron invoca el PHP CLI privat correcte i té permís d'escriptura en el directori privat. No substituir ni esborrar manifests anteriors. Aquest diagnòstic és independent; no executa cap DML ni activa permisos. Validat localment PHP 8.3 WASM amb cinc escenaris aïllats de boot, sense BD ni hosting real.
