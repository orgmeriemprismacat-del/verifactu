# UC-035 · Proves de compleció i configuració posterior

## Resultat i atribució

**1.593 PASS / 0 FAIL finals en 21 suites del recorregut propi**, executades sobre les fonts del candidat v3. Són 533 comprovacions SIF i 1.060 Intranet. El recompte inclou les assercions amb DTO reals i compta cada suite una vegada, sense sumar les reexecucions.

Les fonts estan fixades per SHA256 i Git blob a [l'inventari de sintaxi](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-syntax-sources.json), [l'inventari Intranet](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-ui-sources.json) i [els resultats agregats](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-resultats.json). El [registre de publicació](09-publicacio-complecio-2026-10-28.md) enllaça aquests blobs amb el commit remot. Les proves anteriors de v1/v2 continuen atribuïdes als seus commits; no se sumen al resultat nou.

Base de les fonts executades i revisades: main `94a80d08f6ea42491c2eeb2452df22e2c1f03a6f`. La compatibilitat UC031 es revisa sobre el seu main d'integració `e1a7f3bd9f0777b942e5a7e2bafba02af0bb6c6b`. La revisió posterior d'UC007/053 no canvia les fonts invocades d'aquest lector. Main reconsultat abans de publicar: `d459ac45a1407994ea21a64aa3b97f054659518d`; els 26 fitxers del darrer delta són exclusivament documentals, sense canvis runtime ni de manifest. [Evidència de preservació](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-main-final-review.json).

## Proves executades

| Suite | PASS | Mitjà i límit |
| --- | ---: | --- |
| Projecció fiscal | 35 | PHP natiu; fixtures, sense BD |
| Servei de lectura i auditoria | 78 | SQLite sintètic en memòria |
| Gramàtica, BIGINT i cursors | 93 | PHP natiu; sense xarxa |
| Cadena i evidències | 35 | SQLite sintètic, cadena completa i corrupció |
| Workspace i exportació | 78 | SQLite sintètic, filtres i selecció exacta |
| Cicle de vida de concessions | 106 | SQLite sintètic, persistència i errors injectats |
| Concessions als consumidors | 51 | Lector real, abast/expiració/revocació/export |
| Handler signat de concessions | 16 | HMAC real, journal sintètic i atestació d'identitat |
| API HTTP de consulta | 19 | Loopback PHP, sentinel de configuració, sense BD |
| API HTTP de concessions | 20 | Loopback PHP, límits d'entrada, sense BD |
| Compatibilitat UC031 | 2 | Blocs congelats addicionals: hash complet, sanejament i alteració |
| Gate del canal Intranet | 61 | PHP; gate/URL/CSRF reals, sessió temporal, sense bootstrap real |
| Gramàtica de consulta Intranet | 56 | PHP; contracte tancat |
| Client Intranet de consulta | 42 | Transport simulat, 26 DTO del servei real incloses |
| JS v1 conservat | 40 | DOM/fetch simulats, 6 DTO reals incloses |
| JS del workspace | 118 | DOM/fetch simulats, WebCrypto real, 26 DTO incloses |
| Accés, sessió, lookup i client de concessions | 97 | Polítiques reals, SQL/identitat/transport simulats; 9 assercions sobre 4 DTO incloses |
| JS de gestió de concessions | 50 | DOM/fetch simulats; 4 DTO reals incloses |
| HTTP del canal Intranet | 212 | Loopback PHP; bootstrap i PAY sintètics |
| HTTP de concessions Intranet | 379 | Loopback PHP; CSRF, sessió, identitat i transport controlats |
| Carrera de vinculació/desvinculació | 5 | Dos processos PHP, sessió compartida i barrera real abans de session_start |
| **Total** | **1.593** | **0 FAIL finals propis** |

Evidència detallada: [SIF](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-backend.json), [fronteres HTTP PAY](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-http-boundaries.json), [Intranet](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-ui.json), [HTTP de concessions](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-grants-http.json) i [compatibilitat UC031](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-main-uc031-compatibility.json). Els JSON identifiquen ordres, logs, recompte i límits. PHP executat: 8.3.6, amb PDO SQLite; Node: 24.22.1.

## Revisió estàtica i paquet

- Sintaxi PASS de 46 PHP, 4 CJS, 3 JS, 4 Python i 2 JSON; 62 fitxers amb empremtes i estabilitat comprovades.
- `python3 sif/tests/check-uc035-package.py`: **PASS estricte**, sense acceptar dependències absents per metadades.
- Es preserven, en ordre, les 1.294 entrades del manifest integrat i s'hi afegeixen 18 fonts/schema pròpies. La clausura revisada conté 33 dependències SIF i es comproven els 15 pins legacy Intranet.
- Les 15 fonts runtime pròpies d'Intranet, els seus actius i les dependències canòniques existeixen. La inserció al panell compartit és additiva i conserva els bytes operatius del front UC009.
- Es mantenen la procedència i la classificació per fitxer a [consolidació v3](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-consolidacio.json). `original/` i `codi-drive/` no es modifiquen.

El [resultat del paquet](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-package.json) i el seu [log](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-package.log) no acrediten desplegament: el manifest és un artefacte versionat, no una còpia feta al hosting.

## Defectes reproduïts i recuperació

**Gate directe del servei de concessions.** Amb una configuració sintètica etiquetada `production` i el flag de prova activat, la versió inicial del servei podia crear una concessió si s'invocava directament. La correcció exigeix l'entorn permès també al servei, a més de l'adaptador HTTP. El resultat passa de 200/token/1 concessió a 503/sense token/0 concessions. [Abans](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-env-before.json) · [Després](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-env-after.json). No s'ha connectat a producció.

**Vinculació antiga posterior a desvincular.** La sonda amb dos processos bloqueja un bind abans d'obrir la sessió, confirma clear i després deixa arribar el bind. Inicialment la credencial es reinstal·lava. La revisió de selecció, comparada i rotada sota lock, fa que el bind antic respongui 409; la sessió acaba sense credencial. [FAIL reproduït](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-bind-clear-before.json) · [5 PASS després](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-bind-clear-after.json). La [revisió independent](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-independent-review.json) identifica fonts i límits.

**Espera del runner Node.** Una execució paral·lela podia esgotar els torns fixos de `setImmediate` abans que WebCrypto acabés. Es modifica només el runner perquè esperi la descàrrega o l'error observable, amb límit de dos segons. Tres reexecucions concurrents donen 118 PASS cadascuna; només una entra al recompte. El [log inicial](../../05-proves-i-evidencies/UC-035/2026-10-28-v3-test-runner-initial-fail.log) es conserva. No s'atribueix aquesta correcció a un canvi de comportament del producte.

Les proves cobreixen també INSERT ignorat, alteració per trigger, auditoria/commit incerts, duplicats, resposta perduda, atestació incorrecta, token/actor/abast invàlids, dades fora de concessió, expiració, versions i cursors obsolets, cap global no exposat i respostes UI tardanes. Una resposta incerta no torna a revelar el secret: es recupera mitjançant llistat i revocació.

## FAIL separats i CI

Es conserva el diagnòstic històric de **2 FAIL** de respostes tardanes a `intranet/js/sif-registres-aeat.js`, front #975, amb [prova](../../05-proves-i-evidencies/UC-035/shared-panel-races.log). La UI nova d'UC035 no carrega aquell JS; no s'ha creat una correcció competidora ni s'han restat aquests FAIL al recompte propi. No es presenten com una reexecució v3.

CI es consulta al commit publicat i s'informa a [publicació](09-publicacio-complecio-2026-10-28.md). Sense jobs/resultats acreditats no es declara PASS ni s'inventa una causa d'infraestructura. Els resultats de CI antics es conserven vinculats als seus SHA.

## Reproducció local

Des de l'arrel del repositori, amb PHP 8.3/PDO SQLite, Python 3 i Node amb WebCrypto, els executables són a `sif/tests/` i `intranet/tests/`. L'agregat conserva cada ordre real. Els executables `run-uc035-*.php` corresponents a la taula són autònoms; els tres HTTP Python accepten `--php` per seleccionar el binari.

Les DTO es regeneren amb fonts versionades, sense rutes scratch obligatòries:

```sh
php sif/tests/export-uc035-projector-ui-fixtures.php > /tmp/uc035-projector-ui.json
php sif/tests/export-uc035-workspace-ui-fixtures.php > /tmp/uc035-workspace-ui.json
php sif/tests/export-uc035-grant-ui-fixtures.php /tmp/uc035-grant-ui.json
node intranet/tests/run-uc035-browser-contract-no-db.cjs /tmp/uc035-projector-ui.json
php intranet/tests/run-uc035-client-contract-no-db.php /tmp/uc035-workspace-ui.json
node intranet/tests/run-uc035-workspace-contract-no-db.cjs /tmp/uc035-workspace-ui.json
php intranet/tests/run-uc035-grants-channel-no-db.php /tmp/uc035-grant-ui.json
node intranet/tests/run-uc035-grants-browser-contract-no-db.cjs /tmp/uc035-grant-ui.json
php sif/tests/run-uc035-main-uc031-compatibility-sqlite.php
python3 sif/tests/check-uc035-package.py
```

Les fixtures versionades són sintètiques. La credencial del generador de gestió es reemplaça per un token sintètic fix abans de desar el fitxer. No es versionen binaris, secrets ni dades reals.

## NO EXECUTAT i configuració posterior

**NO EXECUTAT:** navegador real, renderització/accessibilitat, sessió i comptes reals, MySQL, permisos reals, concurrència de lectura/revocació MySQL, DDL d'aplicació, hosting, HTTPS/HMAC desplegat, rellotges, AEAT, SMTP, FTP, concessions reals i activació de flags. SQLite i els dobles no acrediten aquests entorns.

La plantilla `intranet/config/uc035-fiscal-audit.env.example` manté `SIF_UC035_READ_ENABLED=0`, `SIF_UC035_GRANTS_ENABLED=0` i `SIF_INTERNAL_API_ALLOW_HTTP=0`. Les allowlists `SIF_AEAT_READ_ROLES`, `SIF_UC035_INTERNAL_READ_ROLES`, `SIF_UC035_AUDITOR_READ_ROLES` i `SIF_UC035_GRANT_MANAGE_ROLES` són buides. `SIF_UC035_GRANT_MAX_TTL_SECONDS` exigeix un límit explícit, sense valor operatiu inventat.

La preparació d'entorn haurà de verificar identitats/menú/rols, lectura de comptes Intranet, claus HMAC i URLs fixes de consulta/gestió del mateix entorn, permisos mínims dels journals i de les taules de concessions, DDL autoritzada, precisió DATETIME/BIGINT i locks de MySQL. L'accés fiscal continua sent de lectura; la concessió no autoritza a escriure factures o cues.

Es manté l'ajornament exprés de compra, pujada del codi per la responsable i accés posterior. No es demanen credencials ni s'avança aquest pas. Tampoc s'ha fet merge: la implementació candidata completa, les proves locals i la certificació canònica sobre main són estats diferents.
