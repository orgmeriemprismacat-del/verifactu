# UC090 · Evidència de la continuació dels executors, 28/10/2026

**NO EXECUTAT:** nova suite PHP sobre els serveis monetaris/familiars, `php -l` dels fitxers finals, proves MySQL/HTTP/SMTP, banc o CI PASS.

**Verificat a GitHub:** els 14 fitxers de codi, API i tests seleccionats existeixen en el SHA verificat. Una inspecció de delimitadors PHP fora de literals/comentaris va trobar 14/14 peces balancejades. Això no és un parser PHP ni prova la correcció semàntica.

**Tests versionats per executar:**
- `sif/tests/Unit/LateDiscountFamilyExternalRefundAttestationPureTest.php` — signatures Ed25519, import i titular immutable, tampering, camps i timestamps.
- `sif/tests/Unit/LateDiscountFamilyNotificationRecoveryInputPureTest.php` — separació inspect/preview/confirm, exigència de prova privada, absència de SEND.
- `sif/tests/Unit/LateDiscountFamilySettlementPartsPolicyPureTest.php` — reducció per F1/lot; dossier anterior abans dels nous executors.
- `sif/tests/Unit/LateDiscountFamilyReservedLotFenceFakePdoTest.php` — flags i reserves; dossier anterior, no s'ha reexecutat aquí.
- Tests de serveis complets transaccionals de credit/refund/terminal/SMTP: **encara per crear/executar** amb mocks de repositoris i després DB real en la issue d'entorn.

**Git:** reconciliació de main fins al SHA `ab65afea8a6fbf55f2415f5cb43deccd30980f7a`, merge base 0 darrere. La PR UC090 queda DRAFT; no merge ni cap efecte econòmic o desplegament.
