# UC-047 · Adaptadors CLI manuals/Redsys al journal postcommit

**Data:** 24/10/2026. **Main de partida:** `5901b22ba1b62408b6849d4679da3c7b30b2d095`. PR font #946 (`ad1cd95e12013554069e59195584e9f6846e1314`). Els vuit fitxers de processadors modificats no havien canviat des de la base `cb6cbb2093334fb4a6f2b1d3e7b357710a78efc8`; es reutilitzen els seus Git blob SHA exactes sense reemplaçar deltes concurrents.

## Compatibilitat i nova funció

`LegacySyncService::syncAfterSifSuccess` conserva la signatura històrica de cinc arguments, la mutació legacy original i retorn `null` per a crides antigues. Com a opció, accepta `?PDO $sifDb` i `?string $uuidPayment`; quan hi ha context SIF confirmat utilitza el mateix `LegacySummaryRecoveryService` que el worker #1259 i obté el journal `VERIFIED/REVIEW`, sense segona emissió ni cobrament. En producció no hi ha activació de la via nova per aquest canvi.

Els vuit scripts `process-(manual|redsys)-(course|gift|group|pack).php` de #946 porten `Uc047LegacyWebWriterConnection::open` només per l'opció explícita `--sync-legacy` i les validacions de factura/rebut ja COMMITED; sense aquesta opció continuen amb el seu circuit anterior. La factory exigeix `SIF_UC047_WEB_WRITE_ENABLED=1` i secret WEB independent en development/test/preproduction; producció és bloquejada. Si el WEB falla, la recuperació va al journal i no a un nou CHARGE.

**REGAL segueix aparcat com a canal comercial**: afegir-ne un contracte d'observació/recovery a la CLI no habilita la seva venda web ni la pantalla Regal. `web/PagamentRegalAutomatic.php` queda expressament fora del lot per evitar promoure una UI de REGAL pausada sense revisió.

## Estat separat

**Integrat en codi quan es fusioni:** consumidor opt-in dels vuit processadors, compatibilitat SIF/WEB i prova estàtica versionada `run-uc047-cli-journal-wiring-no-db.php`. **No executat:** cap CLI fiscal, PHP lints/test native, MySQL8/GET_LOCK, Redsys, cron, DDL, SMTP, FTP ni navegador. Les proves d'entorn romanen ajornades #1239 i flags OFF. El cutover total continua NO-GO; la compleció de codi s'ha d'avaluar conjunta amb UC-002, UC-023 i UC-058.

No modificar l'emissor monetari, el receptor fiscal, ni les decisions de SAVE_SEND d'Intranet. No extrapolar signatures de resposta de correus a cobrament confirmat.
