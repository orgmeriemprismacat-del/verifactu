# UC-023 · Contracte estricte de l'ACK terminal F1+CHARGE

**24/10/2026.** Reconciliació del navegador amb l'ACK canònic de `uc023FirstManualSettlement.php` i els estats de `Uc023PostcommitManualNoticeRuntime`.

El JS ara només pot mostrar F1 i CHARGE confirmats amb UUID de factura i cobrament **textuals** i de format complet, `web_projection_status` `PROJECTED`/`PENDING_OR_REVIEW` i `notification_status` `QUEUED_OR_REUSED`/`PENDING`. Abans es podia acceptar una resposta amb UUID de tipus inesperat o estat de notificació incoherent. L'ACK del servidor continua exigint la postcondició fiscal i els mateixos estats.

S'afegeix el contracte de regressió estàtic `intranet/tests/uc023-terminal-ack-contract-no-db.php`, **versionat però no executat** en aquest tall. El 503 predispatch no canvia. Cap escriptura, reintent, F1, CHARGE, SMTP, SQL/DDL real ni desplegament. La validació nativa i E2E continua ajornada a #1239. Aquesta correcció no equival a l'acceptació del conjunt UC-002/023/047/058.
