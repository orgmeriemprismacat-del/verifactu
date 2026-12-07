# UC-002/023/047/058 · Projecció i rebut després del COMMIT SIF

**24/10/2026.** Continuació funcional del despatx atòmic #1274. No es crea un segon servei emissor, ni es converteix un error WEB/SMTP en una ordre monetària nova.

## Enllaç de codi

1. `Uc023FirstManualSettlementDispatcher` delega F1+CHARGE a `ManualFirstFractionApprovedSettlement::executeHumanReviewed`, que només retorna després del COMMIT i de les postcondicions fiscals/monetàries.
2. Només quan hi ha un ACK tipat de F1/CHARGE ja confirmats, es crida `Uc023WebPaymentProjectionRuntime::afterCommit`, existent, amb **UUID_FACTURA, UUID_PAYMENT i ID_INSC originals**. Fa servir `CourseInstallmentFamilyWebProjection` per validar tot l'historial de fraccions/assignacions i publicar WEB amb writer separat, sota flag `SIF_UC023_WEB_PAYMENT_PROJECTION_ENABLED` OFF per defecte. Si WEB falla, resultat `PENDING_OR_REVIEW`; **mai** un segon CHARGE o una F1 nova.
3. `Uc023PostcommitManualNoticeRuntime::afterCommit` és un consumidor separat UC-058. **Només** si WEB ja és `PROJECTED`, `SIF_UC023_AFTERCOMMIT_NOTICE_ENABLED=1` i `SIF_UC023_MANUAL_INSTALLMENT_NOTICE_ENABLED=1` a entorn qualificat, obre lector WEB SELECT-only `Uc002ManualNoticeWebReader` i delega a `ManualCourseReceiptNoticeService::queue`. Aquest servei reconcilia sota transacció SIF el CHARGE confirmat, invoice F1/relacions, matrícula, recipient i idempotència i encola una notificació; **no envia SMTP**.
4. Si la cua o WEB fallen, retorna `PENDING` i conserva el `UUID_PAYMENT` original. Ni l'emissor, ni el cobrament, ni l'AEAT es reintenten. Les CLIs de recuperació `recover-uc023-web-family.php` i `queue-uc002-manual-receipt-notice.php` ja proporcionen recuperació selectiva supervisada a partir de SIF immutable, amb flags OFF.
5. L'ACK identifica `web_projection_status`, `notification_status`, `notification_queued`, `smtp_attempted=false` i `retry_payment=false`. **L'estat de notificació és diferent d'un lliurament final**, i no equival al `SAVE_SEND` d'acord/notes que segueix #1237.

## Barreres, regressions i estat

- `run-uc023-postcommit-manual-notice-pure.php`: prova OFF amb PDO fake, assegurant zero crides a outbox i cap reintent; **no executada**.
- `run-uc023-first-manual-settlement-release-fence-no-db.php`: adaptat per exigir el consumidor WEB existent i el nou runtime d'avís, sense duplicació del money-writer; **no executat**.
- Manifest PAY: 1040→1041 rutes, només una alta SIF; WEB/runtime preservats.

Aquest és **codi integrat però NO GO**: l'endpoint d'emissió, la pàgina d'Intranet, el registre bancari i l'aprovació fiscal conserven 503 hard; flags d'emissió/projecció/outbox/SMTP OFF, cap DDL aplicada, AEAT real, FTP, pagament, F1, SMTP o deploy. Validació conjunta PHP/Node, MySQL8, locks, dues sessions, HMAC/HTTP i E2E ajornada a #1239.

La completesa funcional d'aquest recorregut encara exigeix que el `TAX_SNAPSHOT_JSON` inclogui classificació `fiscal_timing=ON_RECEIPT` / `fiscal_classification=ADVANCE|POST_SERVICE` i descomptes comercials **aprovats explícitament**; els casos que no els inclouen han de quedar en REVIEW, no resolts amb valors improvisats. Respectar l'acord de paquet únic UC-002/023/047/058.
