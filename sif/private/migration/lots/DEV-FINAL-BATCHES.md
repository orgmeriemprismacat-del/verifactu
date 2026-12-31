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

## Primer preview al hosting: PASS (31/12/2026, 13:26 CET)

`first-preview-report(1).json`: PREVIEW_OK, primer job 200/200, 200 camps buits/coherents i 0 ja classificats, EXPLAIN OK, executor CHECKED, 168,561 ms executor, 0,384 s total. Pla e7bd2b43349e12f94c2bb2933cbb7fc48c0f3ca5c5ec6e5e6ba108771f5bd7af, 594 jobs / 116.925 files. El temps és només de preview, no d'escriptura. Fonte no congelada, NO_GO.

## Preview complet reanudable del mateix pla DOC_FIELDS

Pujar **només** el nou `sif/private/migration/lots/dev-final-full-preview-cron.php` a `htdocs/private/migration/lots/dev-final-full-preview-cron.php` (PAY-DEV). Canviar el cron de primer preview pel nou script CLI sense arguments i deixar-lo repetir fins PREVIEW_OK. No repetir cens, materialització o primer preview; conservar `first-preview-report.json`, dependències actuals i configuració. Es reutilitza el mateix lock, els manifests i els quatre connectors; el primer job es valida de nou com a part del rang complet (no es reobre el cens). 20 jobs màxim per rang (30 rangs en aquest pla), 12 s de pressupost tou per invocació abans d'iniciar un altre rang. Cada rang verifica els fitxers/proves segellats, les files font i DEV i els pins; EXPLAIN exacte amb la connexió aïllada de #3056; després crida `devBatch(engine,false)` amb cada rang complet, mai apply. L'executor conserva comprovació de ledger, locks i rollback. No es creen permisos, no es modifica el pla actiu, ni config, ni flags. Els checkpoints privats es confirmen exclusivament després de completar el rang, amb la seva empremta de rebut; alteració o drift bloqueja. En una interrupció, el següent cron reprèn el rang pendent complet, sense repetir els rangs ja validats. No eliminar els rebuts `check-*.json` del panell durant el preview.

Informe sanejat `private/migration-data/dev-completion/full-preview-report.json`: IN_PROGRESS, PREVIEW_OK o ERROR, jobs/rows checked, next_job, temps real de processament i executor, previsió restant de preview. Si ERROR, conserva el progrés i envia informe; no activar apply. PREVIEW_OK no acredita congelació, vigència de les observacions de tots els rangs ni permet aplicar, copiar DEV a PROD o certificar la resta de projeccions/factures. Revalidació al tall, còpies/retorn, autorització explícita i gates d'aplicació previs mantenen NO_GO. Proves locals: 24 PHP parse, contracte de rang complet/parcial, represa i rebut alterat, pla/càlcul real 594/116.925/30 rangs, regressió del primer preview i executor obsolet. Full preview de MySQL hosting PENDENT; cap DML ni flag.

## Començar l'aplicació efectiva de DEV (no PROD)

[Decisió DEV operativa](../../../../00-control/01-governanca/DEC-MIG-DEV-APLICACIO-2026-12-31-01.md). El primer preview real ja és PASS. El nou cron fa *preview de cada rang i aplicació immediata del mateix rang*; no esperar un segon preview global ni regenerar el pla ni censar catàlegs.

1. Conservar/exportar còpies DEV restaurables de `web_dev`, `gestio_dev`, `sif_dev` (escrits només els dos primers i els seus ledgers), i les proves/manifests/rebuts privats. Confirmar finestra exclusiva DEV i aturar només els escriptors/workers DEV que hi competeixin o puguin enviar correus/cobraments/AEAT; no aturar serveis de producció amb aquest cron. Verificar que `web_dev.prisma_migration_v3` i `gestio_dev.prisma_migration_v3` existeixen; si falta el segon, el SQL **separat** i explícit és [registre_gestio_dev.sql](../incremental-dev/registre_gestio_dev.sql). No recrear una taula existent. No tocar flags ni secrets.
2. FTP a PAY-DEV: `private/migration/lots/dev-final-apply-cron.php` i, si encara no s'ha pujat #3058, `private/migration/lots/dev-final-full-preview-cron.php` com a dependència. Conservar el primer preview ja instal·lat. No pujar altres canvis d'altres xats. No tocar el cron de producció, SIF documental ni `local.php`. El context `analysis.local.php` i els comptes existents es reutilitzen.
3. Crear per FTP **només després de verificar els prerequisits** `htdocs/private/migration-data/dev-completion/dev-final-apply-permit.json` amb permisos 0600. Exemple exacte del run actual; els valors true són declaracions de l'operadora i no es poden donar per certes si no s'han complert. Sense permís, WAITING_PERMIT, cap connexió d'escriptura. Expiració explícita màx. 24h.

```json
{
  "format": "DEV_FINAL_APPLY_PERMIT_V1",
  "environment": "development",
  "run": "inventari-20261230-01",
  "batch_manifest": "2c8232bf4821436fe54cbfb52957bf3ead914010c276f6ac9097e51bb58be6fb",
  "document_plan": "e7bd2b43349e12f94c2bb2933cbb7fc48c0f3ca5c5ec6e5e6ba108771f5bd7af",
  "scope": ["DOC_FIELDS", "ABSENT_ORIGINALS"],
  "approved_apply": true,
  "web_dev_backup_verified": true,
  "gestio_dev_backup_verified": true,
  "sif_dev_backup_verified": true,
  "dev_write_window_confirmed": true,
  "dev_effect_workers_paused": true,
  "incremental_live_source_acknowledged": true,
  "valid_until": "2026-12-31T23:59:59+01:00"
}
```

4. Substituir el cron de preview DEV per `htdocs/private/migration/lots/dev-final-apply-cron.php`, CLI sense arguments, repetir a l'interval mínim disponible. Els altres crons de **preparació/aplicació DEV del mateix run** no s'han d'executar simultàniament. Es manté el lock. La connexió GESTIO és només lectora; actualització dels camps DOC_FIELDS preservant moderns i antibug. Rang de 5 jobs màxim, pressupost tou 12 s abans d'un altre rang, preview/permís/rebut/rollback-canònic/aplicació transaccional, readback i ledger. Després escaneja els fitxers segellats ja creats sense cens BD, 20 pàgines per checkpoint; agrupa absents originals WEB/GESTIO i usa el compilador ROWS existent, aïlla bloquejos anteriors a escriptura, no sobreescriu discrepàncies. Absències 209/202 candidates, no garanties d'alta: número, intent, edició, família i pagament poden bloquejar. Còpia només a WEB DEV i GESTIO DEV, SIF DEV només lectura, cap factura fiscal ni PDF nou.
5. Informe sanejat `private/migration-data/dev-completion/apply-dev-report.json`. Primer enviament després d'una invocació: resultats reals per rang amb `apply_ms` i `preview_ms`, confirmats/revisió, per estimar temps d'escriptura. `WAITING_PERMIT` no és error; `IN_PROGRESS` continua; `ERROR` conserva progrés i exigeix revisar causa abans de prosseguir; `FINISHED_WITH_REVIEW` significa que s'han recorregut els candidats, inclosos bloquejats. No equival a reconciliació de totes les files. Índex privat dels 1.178 originals inscripcions i 42 factures divergents `<run>/dev-apply-v1/divergent-review-index.json` (no compartir dades). Recompte de diferències només antibug, rutes i proves; no modifica aquestes files. No exportar DEV ni donar GO PROD.
6. Aturar cron i retirar permís per pausa/retorn; el rang que ja ha obtingut permís pot acabar, comprovar ledger i rebuts. No eliminar checkpoints, evidències ni registres. Si cal, restaurar conjunt coherent DEV i guardar l'evidència; no fer un rollback massiu improvisat. Al final reactivar escriptors DEV de la finestra, no modificar cap flag. La font viva pot canviar entre els trams: continuar incrementalment i conciliar el tall final posterior.

Provat localment PHP 8.3 WASM, 26 parse i contractes de permís, prova preview→apply amb doble de l'executor, rebuig de falta de còpies/finestra/expiració/pla/entorn, rebut alterat, represa i agrupació transitiva. Entrada directa amb metadata real i sense permís WAITING_PERMIT abans de qualsevol connexió. Primer preview hosting verificat; codi d'aplicació, SQL MySQL real i durada PENDENTS de la primera execució autoritzada. No executat remotament.

## Incidència d'aplicació DEV — SQL_WARNING (31/12/2026)

El primer report real va arribar a EXECUTOR_APPLY (594 jobs, 116.925 DOC_FIELDS) però va aturar el primer rang abans del checkpoint amb SQL_WARNING genèric. Zero jobs confirmats al report no acredita zero commits: cada job té una transacció i un ledger propis. `current_job` és el darrer job comprovat de la proposta, no identifica necessàriament el job fallit. No se suprimeix cap avís, no es canvia SQL mode i no es modifica el pla/manifest/permís. DOC_FIELDS conserva `antibug` per autoassignació SQL (sense tornar a convertir una data històrica) i verifica de nou el digest original. El catàleg i EXPLAIN exacte comparteixen aquesta forma. Es separa el diagnòstic d'EXPLAIN del DML; els errors/notes/avisos del DML segueixen aturant la transacció. L'error mostra operació tancada, nivell i errno, mai el missatge complet o arguments. No es pot determinar el codi original del servidor amb el report antic.

Aturar el cron d'aplicació DEV; pujar simultàniament `incremental-dev/panell/base.php`, `incremental-dev/panell/web-scope.php` i `lots/dev-final-preview-cron.php` a PAY-DEV. No eliminar cap rebut, ledger, checkpoint ni lock. Reprendre el mateix `dev-final-apply-cron.php` amb el permís vigent, mateixes còpies i finestra; el ledger reconcilia els jobs ja confirmats. Si reapareix un avís, aturar i revisar el codi exacte al mateix `apply-dev-report.json`. No repetir inventari ni preparar nou pla. Tests PHP 8.3 WASM: SQL tancat, avisos i notes del DML rebutjats i sanejats, separació d'EXPLAIN, guardes de recompte i contractes preview/apply. Pendent de reexecució real a DEV. Cap connexió ni migració executada per l'agent; cap canvi de flags ni a PROD.

### Segon report real: SQL_WARNING_DOC_FIELDS_UPDATE_ERROR_1295

El report actualitzat 31/12/2026 14:04:03 UTC identifica ER_UNSUPPORTED_PS (1295), amb el mateix run, manifest i pla i primer checkpoint encara no confirmat. Coincideix amb el comportament del PDO MySQL descrit a https://bugs.php.net/bug.php?id=80827: `PDO::query('SHOW WARNINGS')` amb preparació nativa pot enviar un COM_STMT_PREPARE no admès, i el fallback text llegeix l'error del seu propi prepare en comptes dels diagnòstics del DML. Solució: únicament aquesta consulta constant usa protocol text, amb restauració del valor previ PDO::ATTR_EMULATE_PREPARES en finally (fins i tot en error). No canviar el mode SQL, no desactivar notes, no ignorar 1295 ni cap avís retornat; els DML i EXPLAIN conserven la preparació nativa i el guard de transacció. Les proves amb doble PDO reprodueixen la contaminació i comproven restauració, diagnòstics vàlids, rebuig de 1295 real i de diagnòstic indisponible. No es pot confirmar el comportament del servidor real fins a la represa.

FTP PAY-DEV: si ja s'han desplegat els tres fitxers de la correcció anterior, aturar el mateix cron i substituir **només** `private/migration/incremental-dev/panell/base.php`; conservar el pla, rebuts, ledger, permís vigent, còpies i finestra. Reprendre `private/migration/lots/dev-final-apply-cron.php` i revisar el mateix report. Cap execució remota ni modificació de bases/flags. Proves locals PHP 8.3 WASM: 26 parse i contractes preview/apply PASS.
