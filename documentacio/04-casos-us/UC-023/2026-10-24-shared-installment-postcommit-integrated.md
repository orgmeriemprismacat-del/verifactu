# UC-023 · Connector de fraccions sobre F1 existent i projecció postcommit

**Tall:** 24/10/2026. Base main `c80805be8e3dda1c3545e418f131791275b8eada`. **Propietat:** fonts de la candidata #1235 (modificacions de serveis i endpoint) i #1218 (projecció de família WEB). Les nou modificacions de #1235 parteixen dels mateixos blobs exactes de main i la base cb6cbb2, sense canvis concurrents en aquests fitxers. Tots els fitxers nous de família són blobs exactes de #1218.

## Contracte connectat en codi

`sif/public/api/payments/installment.php` conserva el POST signat actual, però, després que `InternalInstallmentPaymentGateway::register` hagi finalitzat i el COMMIT de SIF estigui acreditat, intenta `Uc023WebPaymentProjectionRuntime::afterCommit`. El projector aplica la flag opt-in `SIF_UC023_WEB_PAYMENT_PROJECTION_ENABLED` (per defecte OFF), usa writer WEB diferenciat i comprova el conjunt de F1 del mateix contracte comercial i receptor. Un error de WEB torna `PENDING` i `retry_payment=false`, **mai una segona F1 o CHARGE**.

S'ha incorporat el guard `InstallmentInvoiceEligibilityPolicy` dins `PaymentRepository` per impedir noves assignacions de fraccions sobre una F1 rectificada. `ManualInstallmentPaymentService`/PayloadBuilder, l'auditoria i el gateway són els originals de #1235, amb els seus tests actualitzats. `CourseInstallmentFamilyProjectionPlan`, `CourseInstallmentFrozenContractGuard` i `CourseInstallmentFamilyWebProjection` només projecten un contracte reconciliat, amb referència a ledger SIF, cèntims exactes i un únic receptor fiscal.

Manifest PAY ampliat **additivament** des de 984 a 1025 fitxers SIF, inclosos els nous components UC-023 i UC-047 i sense alterar entrades existents. WEB `webFiles` passa de 127 a 128 amb `inc/SifLegacySummaryReader.php`; `webRuntimeFiles` continua 676, sense declarar migracions SQL WEB com a contingut de publicació del webroot. DDL només versionat, no aplicat.

## Limitacions verificables

Les fonts estan **integrades en codi, no validades en entorn**. No s'han executat ara les suites natives PHP/Node, MySQL8/InnoDB, proves d'ACL/CSRF/HMAC/HTTP, concurrència, emissió ni reversions. Continua 503 predispatch al controlador UC-002 i human-bank-review, GET antics 410, flags de projecció/SMTP/primera F1 OFF. La pantalla Passar pagaments no està muntada encara; no s'ha verificat el receptor fiscal alternatiu. Els deltes UC-047 al worker Redsys i als adaptadors legacy són un altre front de reconciliació necessari per al paquet conjunt.

Decisió `DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01`. Validació conjunta ajornada a #1239; **NO-GO de cobrament i desplegament**, cap FTP, DDL, SMTP o pagament executat.
