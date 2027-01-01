# D17 · Pla complementari de numeració històrica
**NO GO per a escriptures automàtiques.** Decisió: [DEC-MIG-D17-2027-01-01-01](../../../../00-control/01-governanca/DEC-MIG-D17-2027-01-01-01.md).

## Perímetre
17 casos del dossier privat d'àlies aprovat a DEV. 16 són candidats a la sèrie D d'arxiu; l'altre conserva el tractament PENDING_ISSUE del pla previ, sense convertir-se en factura fiscal. El catàleg versionat té només empremtes vinculades a ID i número; els IDs i la correspondència original/destí es custodien fora del repositori. No és una nova sèrie fiscal emesa, no s'avança fiscal_sequence, no es crea registre AEAT, cobrament o PDF.

## 1. Abans del SQL (PAY-DEV, lectura)
Acabar els sis plans anteriors i conservar-ne els fitxers, estats i empremtes. No substituir codi de migració mentre hi hagi un lot actiu. Pujar a PAY-DEV amb la mateixa estructura d'htdocs:
- `src/Service/HistoricalLegacyAliasPolicy.php` (nou)
- `src/Service/HistoricalInvoicePayloadBuilder.php`
- `private/migration/produccio/jobs.php`
- `private/migration/lots/sif-dev-transfer.php`
- `private/migration/lots/final-sif-audit.php`
- `private/migration/lots/d17-complement-cron.php` (nou)

A `private/migration/lots/analysis.local.php` existent, afegir només camps:
```php
'd17_run' => 'D17-20270101-preview-01',
'd17_prior_plans' => [/* sis SHA-256 dels plans en ordre, del primer al sisè */],
'd17_ids' => [/* els 17 IDs enters del dossier privat, inclòs el pendent */],
```
No canviar els altres camps ni secrets. Els sis plans han d'estar a `private/migration-data/document-coordination/plans/` (fitxers amb nom SHA-256); també els seus índexs d'empremtes i manifests. Executar només `htdocs/private/migration/lots/d17-complement-cron.php` CLI, sense arguments. Consultar `htdocs/private/migration-data/d17-complement/report.json` i el report dins del run. Cada run complet és immutable. El cron valida els sis plans, els manifests i els seus fingerprint indexes, descarta solapaments i referències econòmiques/rectificatives ja segellades; contrasta GESTIO, DEV i WEB DEV en lectura, la relació original, el número D exacte i l'esdeveniment d'aprovació. Si hi ha discrepància, REVIEW_REQUIRED i cap pla; no resoldre a cegues. No acredita que els sis plans s'hagin aplicat a PROD.

## 2. Renumeració manual a GESTIO PROD
Només quan `sql_eligible:true`, els 16 casos estan READY_FOR_SQL o READY_RENAMED i el pendent està PENDING_ISSUE_PRIOR_PLAN, i s'ha acreditat finalització dels sis plans. SQL privat independent, no es publica a GitHub. Revisar còpia de seguretat, motor InnoDB i absència d'escriptures concurrents sobre les numeracions; executar previsualització amb aplicació 0; el resultat ha de donar 16 vàlides i zero col·lisions. Canviar a aplicació 1 únicament per autorització operativa explícita. Modifica num, tipus i ordre exclusivament; conserva any i tota la resta. El registre pendent queda intacte. Verificar COMMIT i totes les destinacions. Si hi ha ERROR, solapament, motor no transaccional o falta d'evidència, aturar. Cap canvi del migrador a GESTIO ni permisos/flags.

## 3. Compilar el setè pla
Canviar únicament d17_run a un identificador nou (p. ex. D17-20270101-compilat-01). Mateix cron DEV. Només quan totes les destinacions són exactes RENAMED i totes les proves passen genera COMPILED_REQUIRES_PROD_PREFLIGHT amb SHA del pla.
A `private/migration-data/d17-complement/<run>/` trobarà report.json, ftp-files.json, plans/ i evidencies/. La llista FTP identifica pla, manifests, empremtes, índex d'observació i prova. Conservar les fonts privades; no compartir el contingut dels manifests ni de les proves. Pujar aquests fitxers només quan s'autoritzi la preparació PROD, al directori privat configurat per l'executor (el mateix dels sis anteriors, permisos 0600/0700), sense sobreescriure altres artefactes. El pla manté el snapshot comú i les sis empremtes anteriors; no modifica els seus manifests. És un pla independent de la mateixa família INITIAL_DOCUMENTS (mateix preflight, prova, journaling i autorització separada), nou run, no resume d'un run anterior.

## 4. Conciliació final
Quan no hi hagi run actiu, actualitzar a PAY PROD els fitxers de codi compartits esmentats (no cal d17-complement-cron.php), més:
- `private/migration/incremental-dev/panell/sif.php`
- `private/migration/incremental-dev/panell/IncrementalHistoricalImport.php`

Conservar local.php, runtime-secrets i les sis configuracions anteriors. Aplicació del setè pla només amb autorització separada i controls existents. L'auditoria independent existent `private/migration/lots/final-sif-audit-cron.php` continua en lectura. Nou run a final-sif-audit.local.php i llista plans de set SHA (primer a setè); no reutilitzar state anterior. Un prefix de sis ja és incomplet. Verifica número D, origen únic, prova d'arxiu, components, import/E_FACT, pla original i registre pendent. Les D qualificades no s'interpreten com a seqüència fiscal nativa. D desconeguda, font no renumerada, manca de prova o discrepància queda com a finding, NO GO.
 
## Evidència
PHP WASM: proves de política amb fixture privat i dades fiscals sintètiques (291 comprovacions); sintaxi dels fitxers PHP. Sense connexions reals MySQL/FTP, sense execució de crons, SQL o plans, sense flags ni dades modificats. La compilació material exigeix els sis plans privats i la consulta de la font real. No canvis funcionals WEB/INTRANET.
