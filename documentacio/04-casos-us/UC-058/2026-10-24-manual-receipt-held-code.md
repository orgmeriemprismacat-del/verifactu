# UC-002/UC-058 — Handoff de rebut manual, sense activació

**24/10/2026**. Promoció selectiva de 10 fitxers exactes de la candidata [#1218](https://github.com/orgmeriemprismacat-del/verifactu/pull/1218), que conté codi d'UC-002/UC-058 encara fora de main. Sense fusionar branques divergents ni canviar workers Redsys.

## Components versionats
- `sif/public/api/payments/manual-notice.php`: té **503 incondicional abans d'autenticació i dispatch**; no es pot activar per una env flag. No crea cap pagament.
- `sif/scripts/queue-uc002-manual-receipt-notice.php` i `sif/scripts/process-uc002-manual-receipt-notice.php`: CLIs privades per a handoff/inspecció/simulació i worker, sense programar cap cron.
- `ManualCourseReceiptNoticeService`, `ManualCourseReceiptNoticePlan`, `Uc002ManualNoticeWebReader`: preparació i verificació de rebut **ja confirmat** i únic destinatari vinculat al moviment.
- `ManualCourseReceiptDeliveryWorker`, `ManualCourseReceiptMailComposer`: transport amb **opt-in DEV separat**, default OFF; no auto-reintentar `SENDING` ambigu.
- `sif/tests/run-uc002-manual-notice-offline.php` i `.sh`: regressions versionades, **no executades**.

El codi és propietat del circuit de notificació de **rebut de cobrament manual** (UC-058 en relació amb UC-002/UC-023); no equival a l'avís d'**acord de fraccionament** `SAVE_SEND`, que continua #1237 amb alumne+Secretaria via Intranet.

## Barreres i estat
No s'ha modificat `pay-domain-deployment.json`, no s'ha activat cap flag, endpoint, SMTP, cron, DDL, FTP ni pagament. El nou endpoint conserva 503, la intranet 503 i els GET econòmics 410. La dependència de certificació funcional/HTTP/MySQL8/SMTP i comprovació de flux **segueix ajornada** a #1239. La presència de classes a main no certifica enviament ni disponibilitat al hosting.

**Lliurament:** implementació de codi preparatori integrada després de merge; composició global UC-002/023/047/058 encara no acreditada com a tancada. Abans d'una eventual activació s'han de validar el manifest PAY i les dependències del worker, identitat de rebut i destinatari, concurrència, i recuperació sense doble notificació.
