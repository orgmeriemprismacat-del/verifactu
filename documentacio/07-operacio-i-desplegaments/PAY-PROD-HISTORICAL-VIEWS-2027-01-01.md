# PAY PROD: reparar vistes fiscals d'un esquema importat parcialment

## Diagnòstic

El lector HistoricalFundFiscalLinkRepository::source no consulta cap flag. Si no hi ha ni taula ni vista, usa el moviment físic (DEV comunicat); ambdues presents, la vista; taula sense vista, 503. El mateix principi regeix slices i lots lògics. No fer fallback sobre una família parcial: amagaria atribucions reals. L'última evidència del rebut de prova 184712 / ordre 106859199920 era RETRY, sense UUID_PAYMENT ni UUID_FACTURA, error Incomplete historical fiscal link schema.

## Acció operativa acotada

1. Desplegar per FTP aquests quatre fitxers runtime (relatius a htdocs de PAY, no a public):
   - src/Database/HistoricalFiscalSchemaPreflight.php (primer)
   - src/Service/RedsysQueueCronRunRecorder.php
   - scripts/preflight-redsys-callback-queue.php
   - scripts/process-redsys-callback-queue.php
   No canviar el cron ni cap flag. El nou RUN comprova les famílies històriques abans de reclamar i registra WORKER_SETUP_HISTORICAL_SCHEMA / setup_historical_failed_checks a redsys-worker-last.json. No executa DDL. Les checks core_* del PREFLIGHT inventarien el nucli comú: factura/linies/registres/control/cadena/seqüència/cues/PDF, relacions, operació comercial, cobrament, assignació, outbox i moviments/procedència. És inventari de presència, no certificació integral de dades o permisos d'escriptura. UC047 OFF manté la via prèvia aprovada.
2. En phpMyAdmin seleccionar exactament **factures**. Fer l'operació quan no hi hagi un APPLY de migració en execució i conservar una còpia del DDL de les vistes existents. Importar o executar en una mateixa sessió l'SQL:
   [2027_01_01_pay_prod_historical_fiscal_views.sql](../../sif/database/repairs/2027_01_01_pay_prod_historical_fiscal_views.sql).
   No executar sobre sif_dev, WEB ni INTRANET. No executar les migracions 999001–999005 íntegres ni el migrador general. El fitxer és una reparació manual fora de database/migrations: ni ledger ni manifest segellat de dades es modifica. L'advisory lock coincideix amb MigrationRunner; els altres aplicadors poden tenir locks diferents, per això la coordinació d'APPLY és imprescindible. Les DDL són indivisibles per vista, no atòmiques com un conjunt; en cas d'interrupció tornar a executar el mateix fitxer després de resoldre l'error. No fer-ho si READY=0; el fitxer omet el DDL automàticament en aquest cas. Si una sessió ha abortat amb lock retingut, tancar-la abans de reintentar.
3. Llegir READY i els cinc *_BASE*_OK. Els grups completament absents són opcionals i no s'instal·len. Les vistes del grup físic ja instal·lat són recreades amb CREATE OR REPLACE i SQL SECURITY INVOKER, en ordre de dependència, conservant els vincles de compensació i consum quan les taules existeixen. No crea o altera taules, ni escriptures econòmiques, ni modifica triggers. Si hi ha col·lisions de noms amb taules, falten columnes o claus úniques, READY=0 i no s'executa DDL. El llistat final d'objectes i triggers permet diagnosticar altres omissions: els guards originals de 999003, 999004 i 999005 requereixen comprovació independent si les famílies corresponents estan instal·lades; no són restaurats per aquest SQL. No activar propietaris manuals històrics només per fer funcionar el TPV.
4. Deixar el cron de cua existent processar el **mateix** job RETRY quan AVAILABLE_AT venci. No tornar al TPV ni crear cap comanda. Si ja és INCIDENT, no modificar ATTEMPTS, STATUS, DS_ORDER o evidència a mà; inspeccionar i utilitzar únicament la recuperació autoritzada de rebut verificat no materialitzat (retryVerifiedUnmaterializedIncident i els seus gates existents), o revisar la incidència si no està habilitada. La PR no activa aquesta capacitat. Si està PROCESSING o PROCESSED, no reenviar. Verificar que la mateixa ordre produeix un únic CHARGE i la seva assignació/factura; el worker i els propietaris fiscals mantenen la idempotència.
5. Contrastar després el registre de cobrament, factura (seqüència 2027, no forçar número), document PDF i outbox/correus amb les cues i informes existents. La notificació SMTP només pot seguir la liquidació i els seus gates. No generar una factura manual alternativa per esmenar un job pendent. Cap consulta bancària.

## Referències i verificació

Fonts canòniques: 2026_12_24_999001, 999002, 999003; 2026_12_27_999004/999005 i reparació de col·lacions 2026_12_28_999004 dins database/migrations. La del 28/12 per si sola no conserva les extensions de compensació i consum: la reparació combina les definicions, només si les fonts físiques respectives són presents. No canvia cap migration SHA ni dades històriques. El conjunt comparteix les mateixes relacions amb els circuits CURS/PACK/GRUP/REGAL/USOC; no altera settlements, reintents, ni controls de duplicats.

PHP 8.3 WASM: sintaxi dels fitxers i prova de contracte run-historical-fiscal-schema-preflight-no-db.php (24 casos) PASS. SQL contrastat estàticament amb fonts canòniques; sense servidor MySQL local o accés al hosting, execució real del DDL, permisos/definicions, conservació de dades reals, processament, PDF i SMTP pendents. No és un GO de tota la migració.
