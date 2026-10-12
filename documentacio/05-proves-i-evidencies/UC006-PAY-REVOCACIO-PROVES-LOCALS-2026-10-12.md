# Evidència de prova local aïllada — bloqueig d'enllaç PAY

**Data:** 12/10/2026  
**Entorn de prova:** PHP CLI 8.4.24 local a ChatGPT; no s'ha executat res al servidor, per FTP, ni a DEV/TEST.  
**Font contrastada:** guard `sif/src/Service/PaymentLinkSourceBlockGuard.php` (blob GitHub `0c99aec4412f3cce8b142cf5bd53af9c12cc2c0b`) i test `sif/tests/Unit/PaymentLinkSourceBlockGuardTest.php` (blob GitHub `d696f53b3cb727f75f50044f489fc25de99e68c9`). El codi d'aquests dos fitxers s'ha reproduït manualment en un mirall local i s'ha executat amb els stubs mínims de `SifException`, `Assert` i autoload. **No s'ha verificat equivalència criptogràfica de bytes mirall↔GitHub.**

## Proves que han passat al mirall local

- [x] `php -l` del guard reproduït.
- [x] `php -l` del test reproduït.
- [x] `php -l` del runner local.
- [x] `testRevokedOriginalEnrollmentPreventsNewDsOrder`.
- [x] `testNonrevokedEnrollmentIsNotBlocked`.
- [x] `testOffFeatureDoesNotQueryUnmigratedDatabase`.
- [x] `testInvalidOriginalCourseScopeIsAlwaysRejected`.

`4 PASS / 0 FAIL` en PDO simulat. Aquests tests **no obren MySQL** ni validen bloquejos InnoDB, redsys_notifications, SIF comercial, factura o idempotència del ledger.

## Encara sense proves

- [ ] `php -l` sobre tots els fitxers remots versionats, especialment `PaymentLinkSourceBlockService`, API i client Intranet.
- [ ] Runner original del repositori complet sobre la versió exacta del checkout.
- [ ] Migracions en sif_dev/sif_test; SQL read-only diagnòstic.
- [ ] Carrera checkout/revocació i callback tardà signat, dues connexions MySQL 8.
- [ ] Doble cobrament, replay, rollback atòmic i canvi real de pagador escolar.
- [ ] Navegador, FTP, credencials i rols reals, i E2E d'una baixa amb saldo exigible.

**Conclusió de qualitat:** els quatre casos pures es comporten com s'esperava **només al mirall aïllat**. Cap GO de PRE/PROD, cap prova transaccional/HTTP acreditada, ni desplegament.

## Proves negatives noves preparades després del mirall

`PaymentLinkSourceBlockServiceGateTest` afegeix 5 escenaris: feature OFF, DB de producció, DB PRE disfressada de test, bloqueig del canvi de pagador individual a escola fins a operació atòmica, ID d'inscripció no canònic. Aquestes proves estan **ESCRITES A GITHUB però NO EXECUTADES**; s'inclouen al runner per al futur gate local/FTP. Suma de proves pures de la PR: **9** (4 PASS local mirall reproduït, 5 pendents d'execució). Cap E2E ni prova amb MySQL.
