# UC-002 — CSRF absent: no reservar una comanda que mai no s'envia

20/10/2026 · #903, baseline main 0e2d556e8c12c67d9f3e128f37069dbf1ea2de54 · HEAD anterior 89df1ab609fb662f8ae55dea05714f5cc9ecf65b. En branca DRAFT / NO-GO.

## Defecte

registerWorkspacePayment() marcava el command_id com IN_FLIGHT abans de cridar sifAjaxJson(). El client sifAjaxJson() retorna un Deferred rebutjat **sense fer cap POST** quan falta el meta token CSRF. La crida fallida quedava tractada com a resultat de cobrament ambigu i bloquejava una factura amb UNKNOWN, malgrat no haver sortit cap request. És un fals bloqueig del navegador, no prova de cobrament.

## Canvi

Validar sifCsrfToken() a l'inici de registerWorkspacePayment abans de llegir el formulari econòmic i abans de sifUc002TrackInFlight(). Quan falta, mostrar error local i rebutjar sense crear ni reservar cap ordre de cobrament. El guard de sif-recovery-required es conserva **abans** del CSRF: si la comanda anterior ja és UNKNOWN, cal reconciliar el cobrament, sense desbloqueig ni nou POST. sifAjaxJson() continua exigint CSRF independentment; no s'elimina el control servidor.

Canvi únicament a intranet/js/alumnes-pagaments.js, nou test intranet/tests/uc002-missing-csrf-preflight.test.cjs, runner i README, més aquest dossier. Original/codi-drive, SIF fiscal, #929, #1130 i #1167 intactes. Les barreres HTTP 503 i 410 es preserven.

## Evidència

PASS local Node 22.16.0, 9 comprovacions en dues situacions aïllades: sense CSRF no es consulta el formulari, no s'envia cap POST ni es crea UNKNOWN; amb UNKNOWN previ, la conciliació té prioritat sobre CSRF. Node --check dels fitxers aïllats PASS. La fixture de la funció manté el mateix ordre dels guards que la funció canònica; el runner versionat extreu el handler real. No executats checkout complet, HTTP autenticat, sessió real, MySQL, SMTP, AEAT, PRE/PROD o CI fiable.

SUPERADA PARCIALMENT la falsa reserva per absència de CSRF; els ACK realment ambigus continuen bloquejats. No merge, DDL, flags, pagaments, FTP ni deploy.
