# Revisió FTP (NO-GO) · Inspector V1 de pagaments històrics

Data 12/10/2026 · PR #697 · Cap servidor modificat.

L'inspector és una pantalla de **consulta de personal** i no apareix en cap menú actiu. No aixeca les rutes `*_antic`, no és un pagament Redsys, no confirma dades de facturació i no acredita el comprador històric.

**Paquet candidat d'intranet DEV (camins relatius a l'arrel de la intranet):**

- `alumnes-recuperacio-pagaments-v1.php`
- `LegacyPaymentRecoveryIntranetGate.php`
- `LegacyPaymentRecoveryPublicView.php`
- `SifInternalApiClient.php`
- `ajax/alumnes/sifRecuperacioPagamentV1.php`
- `js/alumnes-recuperacio-pagaments-v1.js`
- `css/alumnes-recuperacio-pagaments-v1.css`

Dependències existents a verificar per FTP: `LegacyInvoiceReadContext.php`, `LegacyInvoiceMutationAuthorization.php`, `IntranetMutationCsrf.php`, `SifAuthenticatedActor.php`. **No pujar tests, claus HMAC ni fitxers privats al DocumentRoot.**

**Paquet intern SIF que també caldrà verificar:** `sif/public/api/payments/legacy-recovery-preview.php`, `sif/src/Service/LegacyPaymentRecoveryPreviewService.php`, configuració SIF actual, autenticador HMAC i taules SIF. La ruta API encara no està acreditada amb MySQL real.

**Flags OFF:** `INTRANET_LEGACY_RECOVERY_PREVIEW_ENABLED=0` i `SIF_LEGACY_RECOVERY_PREVIEW_ENABLED=0`. També són necessaris el host de desenvolupament exacte de la intranet, `SIF_LEGACY_RECOVERY_EXPECTED_HOST=pay-dev.prisma.cat` al SIF i `SIF_LEGACY_RECOVERY_READ_ROLES` explícits. Els rols de cobrament no substitueixen aquests permisos.

**Proves necessàries abans de GO:** publicació completa DEV via FTP, sessió i rols reals, Origin/CSRF, HMAC/antireplay, MySQL de consulta, resposta només amb comptadors i motius, fallada segura amb IDs inexistents, cap creació de factura/CHARGE/DS_ORDER, revisió de l'actor comprador abans d'eventual recuperació fiscal i navegador/HTTP/Apache. PRE i PROD continuen NO-GO.

Hi ha PASS pur de PHP 8.4 sobre quatre fitxers amb hashes Git verificats a `documentacio/05-proves-i-evidencies/WEB-V1-RECOVERY-LOCAL-PHP-2026-10-12.json`; no representa E2E ni desplegament.
