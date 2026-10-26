# UC-077 — recuperació d'alertes absents i rellotge del reintent

26/10/2026. Mateix encàrrec local «continua» i [DEC-UC077-WORKER-2026-10-26-01](../../../00-control/01-governanca/DEC-UC077-WORKER-2026-10-26-01.md).

## Dos defectes tancats

**Reintent i zones horàries.** L'elegibilitat es comprova amb MySQL NOW(), però la data NEXT_RETRY_AT es calculava a PHP. Amb un PHP en Pacific/Honolulu i MySQL UTC, un reintent de 60 segons podia aparèixer vençut immediatament. FiscalQueueProcessor ara calcula el termini amb `DATE_ADD(NOW(), INTERVAL ... SECOND)` dins la mateixa transacció que programa RETRY. L'API retorna exactament la data persistida. No canvien el límit de tres claims ni el backoff per defecte de 60/120 segons.

**Incidència reutilitzada sense alerta.** FiscalQueueIncidentRepository només creava l'event quan la incidència era nova. Una incidència anterior al productor atòmic, reutilitzada amb el mateix payload idempotent, podia continuar sense alerta. Ara es bloqueja la incidència i es consulta l'event amb FOR UPDATE, lectura actual de MySQL sota REPEATABLE READ. Si no hi ha event, se'n crea un dins la transacció; si existeix, no es duplica. El journal OPEN original es conserva.

La reposició s'executa en repetir el productor amb la petició original validada per la seva clau/hash idempotent. **No és un escaneig massiu ni un nou canal de reprocessament de DLQ.** No s'infereixen relacions de cua per a incidències llegades sense identitat suficient. Si hi ha evidència conflictiva, la transacció falla; si l'alerta té un hash corrupt, no se substitueix ni es calcula una nova “veritat”: el publicador continua bloquejant-la.

## Proves i paquet

`php sif/tests/run-uc077-mysql.php`: **75 PASS, 0 FAIL**, amb MySQL8 local sintètic i HTTP en loopback. Les quatre regressions addicionals comproven:

- PHP Pacific/Honolulu i MySQL UTC: NEXT_RETRY_AT queda a uns 60 segons futurs de la BD; la feina no es pot reclamar immediatament.
- Petició equivalent amb incidència antiga sense event: una sola alerta, mateix incident i un sol OPEN; l'alerta es publica al panell.
- Alerta amb hash alterat: es conserva la fila/hash, no s'afegeix cap substitut i el publicador la rebutja.
- Fallada d'inserció en reposició: rollback sense segon incident/OPEN; replay posterior complet.

També passen SQLite 15/15, contractes de journal 8/8, lint 34 PHP i `git diff --check`. Paquet reconstruït amb `--require-complete`: inspectors de dependències/sintaxi PASS, 2.690 fitxers amb hashes contrastats contra les fonts actuals, readyToActivate=false.

[Evidència i hashes](../../05-proves-i-evidencies/UC-077/2026-10-26-recovery-clock.json) · [Log de 75 casos](../../05-proves-i-evidencies/UC-077/2026-10-26-recovery-mysql.log). Les evidències de 59/71 casos es conserven com a fotografies anteriors.

## Estat i frontera d'entorn

Canvis implementats i provats localment, sense migracions noves, activació, merge o deploy. El MySQL temporal s'atura en acabar. La següent qualificació requereix accés DEV/PRE i certificat AEAT TEST configurats de forma privada; aquesta tasca no disposa d'aquestes credencials. No s'ha contactat AEAT ni hosting, ni enviat correus. Els pendents de declaració fiscal, hash propi versionat de cua i gates operatius segueixen separats.
