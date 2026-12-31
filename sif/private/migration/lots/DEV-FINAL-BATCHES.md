# Lots finals de GESTIO — només PAY-DEV, 31/12/2026

Decisió: [DEC-MIG-DEV-LOTS-DEFINITIUS-2026-12-31-14](../../../../00-control/01-governanca/DEC-MIG-DEV-LOTS-DEFINITIUS-2026-12-31-14.md).

## Desplegament FTP (no executar migració)

Fitxers de runtime afectats sota `sif/` → `htdocs/` de PAY-DEV:

- `private/migration/lots/dev-final-batches-cron.php` (nou)
- `private/migration/lots/dev-completion.php`
- `private/migration/lots/adapters.php`
- `private/migration/incremental-dev/panell/base.php`
- `private/migration/incremental-dev/panell/runner.php`
- `private/migration/incremental-dev/panell/web-scope.php`

Conservar `analysis.local.php` existent, permisos privats, tots els manifests segellats i l'executor bloquejat. No tocar `local.php` del panell, ni credencials de PROD, ni flags. Programar **només** el cron de preparació de la migració `htdocs/private/migration/lots/dev-final-batches-cron.php`, CLI sense arguments, repetint fins a FINISHED. Pausar els altres crons *de migració/preparació* d'aquest run perquè comparteixen el lock; no aturar els crons funcionals de WEB o PAY.

## Resultat
- `htdocs/private/migration-data/dev-completion/final-report.json`: estat, files, exclusions, rutes DEV, classificació, preus candidats i SIF, checkpoints, temps de preparació (no de migració).
- `htdocs/private/migration-data/dev-completion/<run>/final-batches-v1/`: lots privats de 200 files màxim, `manifest.json` amb hash de cada fitxer. Dades personals i fiscals: no compartir els fitxers de lots.
- `document-plan-<sha>.jsonl`: pla **separat** per al futur executor DEV per omplir només tipus/emissor buits de files MATCH, sense alterar el timestamp. Els seus fitxers de prova queden a `private/migration-data/evidencies/<sha>`. El report dona nombre de jobs/files i hash. No s'activa ni s'instal·la al panell; requereix la configuració explícita posterior, preview i permís de l'executor existent. No usar cap artefacte parcial si el report no és FINISHED.
- La resta de diferències/absents són propostes exactes de revisió: cada registre conté la clau, hash, dades originals i diferències abans/després. La ruta ROWS revisada existent segueix exigint evidència i famílies completes; no s'aproven automàticament conflictes d'identitat, imports, matrícules vinculades, factures divergents o proves solapades.
- PROD WEB: `source_values + prod_web_fields` només de GESTIO, mai una còpia dels camps DEV. No és un SQL d'importació ni un pla PROD autoritzat. PROD SIF: candidats/cobertura a contrastar amb el migrador canònic `sif-dev-transfer-*.php`; no copiar UUID ni crear documents o pagaments a partir d'un import històric.
- Només es consulta `curs`/`preu` per referències de preu associades a les matrícules, no es migren aquestes taules. La identificació de formats vàlids no certifiquen dades fiscals. Els històrics que no tenen prova de condicions comercials o document no generen snapshots o documents nous.

Si ERROR: conservar el report, comprovar `stage` i `error.code`. FINAL_LIVE_DRIFT / FINAL_SOURCE_COUNT_DRIFT indiquen canvis respecte al manifest original; no es relaxen les comprovacions. Cal un cens nou per la font modificada, no continuar amb lots obsolets. FINISHED indica preparació amb manifests segellats i font no congelada, no autorització d'escriptura.

## Incidència real del 31/12/2026, 08:33 CET: MATERIALIZE, pàgina 0

El report del hosting va arribar amb `DEV_COMPLETION_ERROR` a la línia 14 de `dev-final-batches-cron.php`, la crida a la funció de classificació afegida a l'executor. Compatible amb una versió vella del `base.php` carregat; la causa concreta del desplegament no està acreditada. El lector passa a utilitzar el checksum del resum V2 i recalcula el pla de documents sense dependre de les tres funcions noves de l'executor. El report informa `document_executor_helpers` (informatiu; mai autorització). Continua exigint les mateixes empremtes, regles i gates. Substituir **només** `private/migration/lots/dev-final-batches-cron.php` i repetir el cron existent; conserva el run, `final-report.json`, manifests i checkpoint. Cap necessitat de recensar o esborrar fitxers. Prova local de materialització i segell amb els helpers presents i absents PASS; no s'ha executat al hosting ni fet cap DML.

## Primer preview real del pla DOC_FIELDS (31/12/2026)

Resultat de l'informe real `final-report(3).json`: FINISHED 920/920, 594 jobs de classificació, 116.925 files; primer job de 200. No repetir cens ni materialització. Consta `UPDATE_EXECUTOR_BEFORE_PREVIEW`: actualitzar des de main `private/migration/incremental-dev/panell/base.php`, `runner.php` i `web-scope.php` si encara no estan instal·lats. Pujar el nou `private/migration/lots/dev-final-preview-cron.php` a PAY-DEV. Executar-lo una vegada per cron CLI sense arguments. No canviar `local.php`, `analysis.local.php`, flags, permisos ni credencials. Llegeix exclusivament el pla i la prova segellats, comprova el manifest/binding íntegres i l'identitat de les connexions respecte al cens, revalida els 200 registres GESTIO/WEB DEV, comprova l'EXPLAIN natiu exacte amb credencial WEB en sessió aïllada i crida l'executor existent únicament amb `devBatch(config,false)`, primer job, transacció revertida i hash. Els UUID de servidor són observats únicament després de validar els pins segellats, només per a la configuració en memòria d'aquest preview; no es desa cap autorització ni es modifica el pla actiu. Si el servidor no suporta els pins exigits, hi ha drift o una dependència falta, es tanca amb ERROR i etapa sanejada. Informe `private/migration-data/dev-completion/first-preview-report.json`; `PREVIEW_OK` acredita només el primer lot i temps de previsualització, no permís ni temps d'aplicació. NO GO. Prova contractual local amb el resum real (recompte/hash), fixture PHP 8.3 WASM, rebuig de drift i artefactes alterats i sortida d'executor antic amb informe PASS. No s'ha executat al hosting ni fet cap DML.

## Incidència real del 31/12/2026, 13:12 CET: WEB_EXPLAIN

`first-preview-report.json`: pla i prova segellats correctes (594 jobs / 116.925 files), 200/200 del primer job coincidents a GESTIO i WEB DEV, cap camp ja classificat; error MySQL 1792 / SQLSTATE 25006 al prepare natiu d'EXPLAIN UPDATE. L'error és la sessió READ ONLY, no una denegació de GRANT acreditada. El lector conserva READ ONLY; una connexió no persistent WEB DEV, separada amb pin abans de l'EXPLAIN exacte, canvia temporalment només la característica de transacció de la pròpia sessió (cap canvi global, de credencials o flags). L'única sentència de negoci és EXPLAIN natiu de la forma tancada DOC_FIELDS, mai UPDATE ni EXPLAIN ANALYZE. Retorna READ ONLY en finally i es descarta; qualsevol error manté NO_GO. El preview canònic posterior i els pins no es relaxen. Substituir **només** `private/migration/lots/dev-final-preview-cron.php` i repetir el cron existent una vegada; no repetir cens ni materialització. Nou camp d'informe `probe_revision: NATIVE_EXPLAIN_1792_FIX`. Proves PHP 8.3 WASM: regressió contractual de 1792, èxit, denegació amb restauració, pin incorrecte, transacció oberta, forma no permesa, manifest real i executor obsolet. Sense BD real, ni DML, ni flag ni autorització.
