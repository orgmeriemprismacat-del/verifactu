# Revisions de pagaments històrics V1 — codi integrat, no activat

Data: 12/10/2026. Reconciliació selectiva de l'última part de codi #697 amb el main actual.

**Funció:** inspector intern del personal autoritzat, no recuperador de pagaments. Consulta evidència de matrícula, relacions de factures, callbacks i fons; retorna exclusivament `REVIEW_REQUIRED`. Ni emet factures ni crea `CHARGE`, `DS_ORDER`, enllaços PAY, ni reenfila automàticament intencions V1.

## Contingut per entorn
- SIF/PAY: `sif/public/api/payments/legacy-recovery-preview.php` i `sif/src/Service/LegacyPaymentRecoveryPreviewService.php` formen part del manifest PAY.
- Intranet: `intranet/alumnes-recuperacio-pagaments-v1.php`, AJAX `ajax/alumnes/sifRecuperacioPagamentV1.php`, client HMAC existent ampliat, `LegacyPaymentRecoveryIntranetGate.php`, `LegacyPaymentRecoveryPublicView.php`, JS i CSS. La pàgina **no figura a cap menú activat**.
- API només POST, HMAC amb antireplay, actor autoritzat i rol de lectura separat, host **pay-dev.prisma.cat** exacte, `SIF_ENV=development`, flag `SIF_LEGACY_RECOVERY_PREVIEW_ENABLED=1` i `SIF_LEGACY_RECOVERY_READ_ROLES` no buit. Tot per defecte denegat.
- Intranet: host DEV configurat i verificat, rol de lectura/edició, sessió, Origin, CSRF i flag `INTRANET_LEGACY_RECOVERY_PREVIEW_ENABLED`, per defecte OFF.
- `LegacyPaymentRecoveryPublicView` només deixa passar comptadors aprovats, motius controlats i valors d'autorització sempre `false`, sense PII ni `IDPAG` al navegador.
- Els cinc PHP transaccionals i els camins `*_antic` continuen 404 al `.htaccess` WEB fins a adaptar-los al checkout fiscal segur.

## Pas posterior a la pujada FTP
1. Comprovar que el codi PAY privat queda fora del DocumentRoot i que la ruta API interna està accessible només via HMAC.
2. Configurar variables de procés, HMAC i entorns sense secrets dins GitHub ni `web/`.
3. Amb flags OFF, comprovar retorns 503 i absència de dades; després comprovar rols i CSRF en DEV amb compte de prova, sense activar cobraments.
4. Executar tests PHP/Node del contracte, MySQL de consulta amb dades adequades i negatives per repetició, ID inexistent, host erroni i camps extra.
5. Conservar l'informe d'evidències i tornar a OFF si hi ha incidències. PRE/PROD i cobrament V1 continuen **NO-GO**.

La **integració de codi no és un GO** del pagament històric ni una autorització per migrar dades. La recuperació autenticada del comprador i la confirmació fiscal abans de Redsys s'han de tractar en una tasca funcional separada, no aixecant les URL antigues.
