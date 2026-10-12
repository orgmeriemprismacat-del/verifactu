# UC-011 — components reconciliats sobre main

Data: 12/10/2026. Treball pendent de #558 reintroduït selectivament sense copiar els serveis obsolets de la branca antiga.

## Codi preparat
- `HistoricalInvoiceLegacyBatchIndex`: classificació d'inventaris legacy per lot **en memòria**, sense SQL ni efectes.
- `HistoricalInvoiceLegacyPayloadAdapter`: valida factura, correspondències d'inscripcions i evidència aprovada. No infereix pagadors ni cobraments, bloqueja relacions inconsistents i rectificatives R sense procedència fiscal.
- Scripts CLI `preview-legacy-invoice-uc011.php` i `preview-legacy-invoice-batch-uc011.php`, amb sortides reduïdes sense noms, NIF, adreces o imports detallats.
- `uc011-historical-dev-trial.php`: **previsualització per defecte**; permet importació a `sif_dev` només amb `--execute-dev --confirm=IMPORT_HISTORICAL_ONLY_TO_SIF_DEV`, `SIF_ENV=dev/development`, DSN literal `sif_dev`, màxim 10 factures i manifest de revisió privat. El script és CLI-only, no es crida des de WEB/PAY o el navegador.
- Fixtures de prova 100% sintètiques, tests i runners offline sense base de dades.

## Límit de fusió
La integració de codi **NO executa** el script, no llança cap worker, no encola AEAT, no esborra ni modifica dades de `gestio` i no acredita una migració. `sif_dev` ja té estructura, no executar mai el bootstrap de base buida. `web.fact_rels` només es podrà poblar després de conciliar UUID reals del SIF amb inscripcions; mai inventar factures ni pagaments.

La correcció `E_FACT` / `emesa_abans_cobrament` ja s'ha portat específicament a main per #799. Els nous adaptadors utilitzen aquest contracte; no substituir les classes de main per les antigues de #558.

## Fase posterior, amb FTP i phpMyAdmin
- Comprovar versions PHP, esquemes MySQL, permisos de comptes, `gestio_dev.legacy_facts_rels_snapshot` i migracions realment aplicades.
- Executar els runners sense BD i els tests amb fixtures. Després, fer **només preview** sobre un lot verificat; no obrir importació sense validació fiscal explícita.
- Revisar emissor, destinatari, numeració, data, E_FACT/abans de cobrar, document original, línies, grup, estats HISTORICAL / NO_VERIFACTU i absència de nous registres AEAT per importació.
- Repetir per verificar idempotència, ajustar incidències i conservar proves. Cap GO automàtic de PRE/PROD.

Les comprovacions de PHP/MySQL/Apache/FTP de servidor queden pendents per decisió de la responsable. Aquesta fase només integra codi i documentació.
