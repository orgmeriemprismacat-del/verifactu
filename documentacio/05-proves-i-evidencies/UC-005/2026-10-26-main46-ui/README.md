# Consumidors UC005/074 — evidència local

Composició selectiva de main46 amb #1333@3eb803f preservat i deltes d'aquest increment; dependències de backend separades. 9 suites de canal PASS, llistades a ui-results.json. Chromium real/HTTP interceptat i PHP/HMAC real en loopback amb identitat/SIF de fixture. Baseline: proposta comuna desactivada amb el pare anterior. Final:15 grups comuns, incloent un únic formulari i guard de navegació UC076 mitjançant fixture d'interfície. No certifica el backend UC076.

Ordres: node intranet/tests/invoice-fiscal-case.test.cjs i PHP_BINARY=php python3 intranet/tests/test-invoice-fiscal-case-http.py; la resta figura al JSON i al dossier. Fonts d'aquest increment a changed-sources.json. No MySQL/hosting/emissió fiscal/AEAT/PDF/SMTP/banc/crash. Cap flag, merge, FTP, deploy o migració. CI separada dels PASS locals.
