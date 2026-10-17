# UC-020c — Proves offline autònomes

Aquests scripts tenen codi executable de primer nivell i, en algun cas,
substituts de classes PHP productives. **No es poden carregar** en el procés
global de `sif/tests/run-tests.php`: aquest executor fa
`require_once` de `Unit/*Test.php` conjuntament i podria provocar
classes duplicades, execucions amb efectes laterals o fallades de la suite.

S'executen **cadascun en un procés PHP nou** mitjançant
`.github/workflows/uc020c-temporal-offline.yml`. L'executor mysqli
simulat de WEB s'ha d'invocar amb `php -n` i manté el seu fitxer WEB.
Els runners aquí no realitzen càrrecs, no escriuen factures, no contacten
AEAT ni utilitzen MySQL.

Les classes de producció continuen en `sif/src`; no s'han substituït
per les classes simulades d'aquest directori a cap desplegament.
