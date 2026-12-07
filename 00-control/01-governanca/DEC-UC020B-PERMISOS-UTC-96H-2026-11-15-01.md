# DEC-UC020B-PERMISOS-UTC-96H-2026-11-15-01 — Concessions en UTC i revisió de quatre dies

- **ID:** DEC-UC020B-PERMISOS-UTC-96H-2026-11-15-01
- **Data:** 15/11/2026 (Europe/Madrid)
- **Estat de decisió:** ACORDADA per la responsable del projecte, petició expressa «arregla ... la configuració horària ... i dona un termini de 4 dies per si de cas».
- **Àmbit:** UC-020b / UC-116, SIF-DEV i accés de Secretaria des d'INTRA-DEV.
- **Traçabilitat:** PR #1804, ampliada des de la proposta anterior de 72 h; circuits i scripts `discount-evidence`.
- **Estat de lliurament:** DOCUMENTAT i IMPLEMENTAT a `main` per la PR #1804 (merge `d97ce4004a86cbe7df35a8ac3cd4c072b8ca48bb`). Comprovació estàtica i prova sintètica de zones horàries amb PHP CLI: PASS; proves dels fitxers complets, MySQL8/HTTP autenticat i desplegament FTP no acreditats. No implica GO operatiu.

## Problema comprovat

`discount_evidence_access_grant.CREATED_AT` té `DEFAULT CURRENT_TIMESTAMP` a MySQL. Els tres emissors canònics del registre generaven `EXPIRES_AT` amb `gmdate()` (UTC) i deixaven `CREATED_AT` al default de la sessió MySQL, que pot estar en Europe/Madrid. A la prova del 15/11 apareixien timestamps amb `EXPIRES_AT` aparentment 30 minuts **abans** de `CREATED_AT`; són rellotges de referència diferents, no necessàriament expiració prematura. També el stager legacy UC116 interpretava el valor UTC amb `strtotime()`, dependent de la zona PHP.

Els cinc casos documentals nous amb origen WEB reportats per la responsable tenen un justificant `READY` cadascun; el `SUBMIT_EVIDENCE` temporal no és la concessió de revisió ni prova per si sol un error de custòdia. No inventar incidències de document absent en aquests cinc casos.

## Contracte acordat

1. **96 hores (4 dies) de revisió:** `grant-current-case` és una operació explícita d'administració per a **l'actor i expedient actual**, i concedeix `READ_EVIDENCE` (només si hi ha un document `READY`), `DECIDE_DISCOUNT` i les fases de projecció necessàries per **96 h**, revalidant identitat, apartat, HMAC, rol, estat i grants. No és una validesa global de la sol·licitud ni obliga a decidir en aquest termini.
2. **Permís WEB de pujada separat:** `SUBMIT_EVIDENCE` conserva el TTL curt autoritzat per l'origen (`SIF_UC116_SUBMIT_GRANT_TTL`, dins 300–604800 segons gate), sense augmentar-lo automàticament a quatre dies. La seva caducitat no elimina documents `READY`, no denega per si sola revisió d'INTRA i no converteix un upload fallit en `READY`.
3. **UTC únic en noves concessions:** els tres `INSERT` de `discount_evidence_access_grant` escriuen explícitament `CREATED_AT=UTC_TIMESTAMP()`, mantenen `EXPIRES_AT` com a DATETIME UTC (generat via `gmdate`) i comproven caducitat amb UTC. L'stager legacy elimina `strtotime` sense zona i usa `DateTimeImmutable` en UTC.
4. **Històric immutable:** no es reinterpreten, esborren ni reescriuen concessions prèvies. El desfasament de format de les dades velles s'inspecciona separadament amb `NOW()`, `UTC_TIMESTAMP()` i `@@session.time_zone`. La base de dades sencera, l'horari de PHP i la fiscalitat no canvien.
5. **Reintents i revocació:** concessions caducades o revocades no es renoven silenciosament. L'operació administrativa manté el seu control explícit. Les respostes HTTP, CSRF, decisions i correus no es canvien.

## Alternatives descartades

- Ampliar `SUBMIT_EVIDENCE` de WEB a 96 hores per poder validar: barreja dos permisos de seguretat i no arregla la manca de document o un 503 de polítiques.
- Canviar `time_zone` global de MySQL o PHP: impacte transversal en timestamps fiscals, seqüències i altres mòduls, innecessari per al problema puntual.
- Fer `UPDATE` indiscriminats de registres antics de grants: impossible inferir-ne amb garanties la zona de cada sessió i altera l'auditoria.

## Acceptació i riscos pendents

- Confirmar **amb la sessió de PAY-DEV** que els inserts nous mostren `TIMESTAMPDIFF(SECOND, CREATED_AT, EXPIRES_AT)` coherent amb el TTL curt per WEB i **345600** per una concessió propietària de 96 h, amb tolerància d'uns segons pel doble rellotge.
- Confirmar que `EXPIRES_AT > UTC_TIMESTAMP()` coincideix amb l'autorització, i que la revocació i l'expiració tanquen l'accés.
- No és una solució al 503 `UC116_CUSTODY_FAILURE`; la PR de diagnòstic #1797 i el preflight de projecció són independents.
- Proves PHP/Node, MySQL8 real, permisos i desplegament FTP: només els resultats efectivament obtinguts poden acreditar-se.
