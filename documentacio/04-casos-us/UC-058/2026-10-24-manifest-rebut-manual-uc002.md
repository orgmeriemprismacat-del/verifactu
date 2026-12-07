# UC-002/UC-058 — manifest PAY del circuit de rebut manual

**24/10/2026.** Extensió estrictament additiva del manifest `sif/config/pay-domain-deployment.json` per declarar els vuit fitxers PAY versionats a `main` amb [#1262](https://github.com/orgmeriemprismacat-del/verifactu/pull/1262).

## Canvi real
- `sifFiles`: 1025 → 1033 rutes (vuit noves, úniques, existents a GitHub).
- `webFiles`, `webRuntimeFiles` i totes les altres propietats: preservades íntegrament.
- L'endpoint `public/api/payments/manual-notice.php` conserva `http_response_code(503)` i un `return` previ a l'autoload. No hi ha cap ruta HTTP nova funcional.
- El consumidor SMTP privat exigeix `--send` i flags independents en `development`; no es crea cap cron ni s'activa cap flag.
- La lectura i el càlcul de notificació de rebut només operen sobre un CHARGE ja confirmat; `SAVE_SEND` de notes/acord és un altre circuit i no s'inclou.

**Regressió afegida:** `php sif/tests/run-uc002-manual-notice-manifest-no-db.php` verifica declaracions, absència de symlinks, 503 predispatch i doble opt-in. És un test estàtic, sense connexió ni enviament. **NO EXECUTAT** en aquest tall; amb `--offline` de les 24 suites UC-002 i MySQL8/HTTP a [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).

## Estat
Aquesta és la integració de **dependències necessàries per a un empaquetament futur**, no el desplegament ni el cutover. No modifica SQL, diners, factures, PDF, AEAT, DNS, FTP, SMTP o 503/410. L'acceptació conjunta UC-002/023/047/058 continua pendent; mai interpretar el manifest com a permís d'enviament.
