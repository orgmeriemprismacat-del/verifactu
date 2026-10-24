# UC-002 / UC-058 — avís separat de rebut manual ja confirmat

**24/10/2026; main de partida `2b9a78ab39d6ea47ae825d08a3347dd6e6987e13`**. Integració selectiva de 11 blobs exactes de la candidata #1218, amb el client HMAC additiu `SifInternalApiClient::queueManualReceiptNotice`. Contrast de blobs: main tenia exactament la mateixa base per al client; cap substitució de canvis posteriors.

Aquest circuit **no registra diners**, no emet F1 ni modifica assignacions. `enviarRebutManual.php` (Intranet) i `manual-notice.php` (PAY) tenen `503` incondicional abans del dispatch; no hi ha flag que el pugui retirar. El planificador `ManualCourseReceiptNoticeService` només admet CHARGE confirmat i font fiscal/receptor vinculats a una matrícula; el worker i la CLI processen un UUID de notificació amb opt-in separat, inspecció sense SMTP per defecte i possible enviament DEV a QA explícitament autoritzat. UC-023 té flag separada per avís de fracció.

`MANUAL_COURSE_RECEIPT` i `MANUAL_INSTALLMENT_RECEIPT` **no equivalen** al `SAVE_SEND` de notes o acord de fraccionament d'UC-002: alumne i Secretaria són els destinataris d'aquesta darrera comunicació, encara a HOLD_POLICY/#1237. No transferir dades o plantilles entre els dos circuits.

**No executat**: tests PHP/Node/SMTP/MySQL8/HTTP, DDL, flags, reintents, FTP o enviament real. Els 503/410 i el NO-GO de la unitat conjunta UC-002/023/047/058 continuen. Validació #1239 ajornada. Les fonts incorporades no substitueixen el cutover i les credencials de PAY i Intranet.
