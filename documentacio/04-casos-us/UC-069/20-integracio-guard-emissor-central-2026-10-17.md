# UC-069 · Integració selectiva del guard central InvoiceService

**17/10/2026 · BASE main@489c2bcff4a1dae1b95c369c171e817f199a1142 · PR DRAFT / NO-GO.** Aquest canvi és la **promoció de l'increment propietari #852**, no una reimplementació competidora. La classe `InvoiceService.php` es reconstrueix a partir del seu blob complet de main `c3fa418373b14752b1ad90b1e86c2776dfcd6127`, afegint exclusivament el bloc `issueInvoice` UC004 i el predicat CLI de #852. **No es copia l'InvoiceService sencer de #852**, ni la seva funcionalitat escolar F-03, ni altres deltes Redsys/worker.

## Control efectiu

Quan `uc004_invoice_before_payment=1`, abans de validar el payload i d'obrir transaccions, el guard:
- si existeix `InvoiceBeforePaymentFiscalConsentGate::wrapForIssuer` (#944 / integració atòmica), aplica aquest wrapper i exigeix escriptor de confirmació amb postcondició de perfil fiscal + auditoria.
- si encara no existeix, denega **403** qualsevol caller real DEV/PRE/PROD i també HTTP en `SIF_ENV=test`; només és possible la compatibilitat sintètica `test/testing + PHP_SAPI=cli`.

Altres famílies de factures conserven el contracte de main. Aquesta barrera no concedeix permisos ni fa cap emissió fiscal sense evidència. No s'obre o s'activa cap endpoint HTTP.

## Proveniència i proves

Els dos fragments provenen del fitxer propietari #852 blob `f7c940c5875113ff086f6b328ee080c10d21668e` i s'apliquen *només* al fitxer de main. Els runners versionats del mateix propietari són:
- `sif/tests/run-uc069-central-entry-no-db.php` (blob `b424a749058cffd0614530f6f44a5227238dbe89`);
- `sif/tests/run-uc069-central-http-no-db.php` (blob `c7d98684f135ba5079ec28be859117c26fd13d2a`);
- `sif/tests/fixtures/uc069-test-http-central-guard.php` (blob `6ea4d7e3a953fd15d3eb4948966d22965d4eeb00`).

Workflow `.github/workflows/uc069-v2-central-guard.yml`: PHP lint, runner de barrera directa sense DB i prova `php -S` de TEST HTTP local. **Aquestes suites de checkout GitHub encara NO EXECUTADES ni certificades PASS en crear la PR.** L'evidència anterior de #852 era una prova focal amb stub, no el runner combinat real.

## Dependències i NO-GO

#1064 transport HMAC de #852, `integration/uc069-v2-atomic-sif-20261017` receptor V2/confirmació immutable, `integration/uc069-v2-typed-input-20261017` proxy i sessió, #1069 UI, #1063 nucli pur d'identificadors ja a main, #871 imports exactes ja a main i #1065 decisions ja a main. #856 multireceptor no té executor fiscal complet; fiscalitat internacional pendent, IDOtro OFF.

No fer merge ni activació fins integrar i executar el conjunt coherent, i reservar MySQL/HTTP/HMAC/AEAT/PDF/SMTP d'entorn a la fase autoritzada. **Cap deploy, FTP, DDL, dades reals, canvi de secrets ni flags.**
