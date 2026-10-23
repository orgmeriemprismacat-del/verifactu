# UC-002 — Nucli SIF selectiu sota pilot OFF (23/10/2026)

**Origen:** #1243 @ `62e1e4b98cde703d33c7dc8b126fe4c6ca929c84` i #1218; **main base:** `5f9f96f301233536cf652f5f2985ef18dff09e15`. **Àmbit:** únicament `register.php`, repartidor de fons, projecció llegat, guard de replay UC-023 i proves/manifest associats. No s'ha fet cherry-pick de la pantalla intranet `SifPaymentWorkspace`, `SifInternalApiClient` ni primera F1 manual.

## Comportament i límits

- El registre signat continua sent `sif/public/api/payments/register.php`: ni segon money writer ni nou endpoint. El nou flux ordinari UC-002 només existeix quan `Uc002OrdinaryPilotPolicy::enabled($config, $payload)` és `true`, amb **flag OFF per defecte**, entorn no productiu, origen INTRANET, CHARGE manual/transferència i clau `INTRANET|PAGAMENT|COMMAND:<UUIDv4>`.
- Fora del pilot, no es crida `Uc002ManualInvoiceScopeGuard`, ni `OrderedEnrollmentPaymentPlan`, ni postcommit WEB UC-002. Un camp `derive_enrollment_order` enviat fora de pilot es rebutja **abans del registre**. El servei d'assignació compartit conserva el paràmetre opcional `$uc002Ordinary=false`: els callers existents mantenen línia fiscal i contrast anterior.
- Dins del pilot: origen F1/A i família CURS revalidats sota lock, ordre/lot original per inscripció i cèntims exactes, idempotència, projecció WEB **només després del COMMIT SIF** amb segon flag `SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED` OFF; incidència WEB no torna a generar CHARGE.
- `Uc023GenericInstallmentReplayGate`: **només** recupera un CHARGE de fracció ja confirmat amb assignació i fons originals; **no** crea nova primera F1 ni permet settlement UC-023 per la via genèrica. La primera F1 continua al front UC-023.
- `CourseLegacyPaymentSyncService` conserva el càlcul anterior amb el pilot OFF; l'alternativa de projecció ordinària queda opt-in i només en entorns no productius.
- La ruta `intranet/ajax/alumnes/efectuarPagament.php` segueix retornant HTTP 503 incondicional; els dos GET monetaris continuen 410; `SAVE_SEND` continua 403 i l'outbox de notes `HOLD_POLICY`.

## Escriptura selectiva i proves

- 8 fitxers de codi/test seleccionats literalment de #1243, sense `PaymentRepository` (els seus deltes a #1218 pertanyen a UC-023).
- Una única entrada nova `src/Service/Uc023GenericInstallmentReplayGate.php` al manifest PAY: `sifFiles` **981 → 982**, `webFiles=127` i `webRuntimeFiles=676` intactes.
- `run-uc002-shared-core-release-fence-no-db.php` deixa inspeccionables 15 barreres estàtiques; el fence és fitxer versionat però **no executat nativament sobre el checkout**. La classe de política pura, a main per #1244, té **17/17 PHP 8.4 PASS** i dos lints PHP PASS amb hash de fitxers byte-idèntic al de GitHub.
- Queden **ajornades** (issue #1239) les 24 suites conjuntes, PHP lints de les classes compartides d'aquest HEAD, MySQL8, concurrència, permisos, ACK perdut, HTTP/CSRF/HMAC i navegació. Cap test d'aquestes categories es presenta com a PASS.

## Governança i disponibilitat

La decisió DEC-FRAC-2026-10-11-01 manté un pagament confirmat sense doble cobertura; DEC-GOV separa integració de codi de prova, verificació i desplegament. **Codi integrable sota guard**, però operació **NO-GO**, sense desplegament, canvi de flags, FTP, DDL, enviaments, factures ni diners reals. Queda pendent el consumidor complet de la intranet, la primera F1 UC-023 i les seves validacions en fronts separats.
