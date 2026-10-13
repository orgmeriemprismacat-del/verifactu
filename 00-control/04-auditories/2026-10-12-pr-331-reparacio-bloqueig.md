# Reparació de bloquejos de #331 — 12/10/2026

DEC-PR-HYGIENE-2026-10-12-01; encàrrec «arregla-les per integrar-les o tancar-es», continuat amb «CONTINUA».
Head amb codi reparat 790ee31514d57d992519b52b08ff35d7f3faae9b; branca feat/uc-009-intranet-panel-candidate-2026-10-09.

Client amb host exacte segons SIF_ENV, path exacte respecte signedPath, URL sense userinfo/query/fragment ni port HTTPS alternatiu, secret mínim 32 bytes. HTTP loopback només DEV/TEST amb flag exacta 1; entorn absent desconegut falla tancat. Redirect/TLS existents preservats. 2 lint i 17 proves de constructor PASS en PHP 8.3.6, cap HTTP/AEAT. Resta panell/rols/sessió/overlay/E2E.

## Evidència exacta
- intranet/SifInternalAeatClient.php: f2f4923f4712184a82bd7f3a22aac42d89b4ebc5, rellegit sense discrepància.
- intranet/tests/run-uc009-client-boundary-pure.php: 9b8d65e26744b7f137cb9440a785694fff83c753, rellegit sense discrepància.
- .github/workflows/uc-009-intranet-overlay.yml: eaeb2e1d25caee9578b5b9a40b01b166f4b2e2a6, rellegit sense discrepància.
PHP local 8.3.6 CLI. Fonts PHP executades i Git blobs locals contrastats amb GitHub. Les proves PDO usen únicament fixtures, sense connexió ni efectes reals. CI/hosting/SMTP/Redsys/AEAT/MySQL/PHP8.4/E2E NO acreditats. No flag activada, no deploy, no hashes SQL canviats.
La nota d'auditoria anterior queda superada només pels defectes de codi reparats aquí; cap tancament d'UC ni GO global.
