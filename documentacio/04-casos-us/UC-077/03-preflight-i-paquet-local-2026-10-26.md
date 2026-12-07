# UC-077 — coherència del preflight i paquet local verificat

26/10/2026. Nova resposta «continua», dins del mateix encàrrec de desenvolupament local. No s'ha activat cap entorn ni fusionat cap PR.

## Defecte i canvi

El worker serial ja bloquejava la cadena amb un capçal REVIEW/DEAD_LETTER i un HOLD persistent, però el preflight CLI/API no considerava tots aquests estats. Això podia donar un diagnòstic de disponibilitat contradictori. A més, les mètriques de locks usaven el rellotge PHP mentre el worker desa LOCKED_AT amb MySQL NOW().

S'ha reconciliat selectivament la dependència existent [PR #924 UC-054](https://github.com/orgmeriemprismacat-del/verifactu/pull/924), **OPEN/DRAFT i no fusionada**, al commit font `c034f93a19641e6efd4a215a75f6943739363d84`. No es duplica la seva política amb una implementació competidora:

- `AeatQueueOperationalAlerts` valida els sis estats, comptadors, llindars positius, capçal i HOLD; un capçal DEAD_LETTER bloqueja encara que el llindar agregat sigui superior a 1. REVIEW no depèn del comptador de feina vençuda. Cap d'aquests diagnòstics reobre la cua.
- `FiscalQueueMetricsRepository` consulta el primer STATUS <> SENT, el HOLD persistent i l'antiguitat amb el rellotge MySQL. Només SELECT, sense payload fiscal al capçal.
- CLI i API consumeixen la mateixa política. L'API incorpora `queue_operationally_ready` als checks obligatoris i exposa només capçal i codis d'alerta.
- Llindars explícits buits, zero, decimals, negatius o amb overflow fallen tancat; no es converteixen silenciosament en valors per defecte.

Portats també els tests de la font. Els blobs i SHA queden a l'evidència. Adaptació revisada: el test de zona horària de #924 contenia seqüències literals `\n` dins un comentari que anul·laven l'assignació de `$previousTimezone`; s'han convertit en salts de línia reals perquè la prova restableixi correctament la zona horària. El delta API s'ha aplicat sobre l'endpoint local actual, sense substituir-ne l'autenticació ni la reconciliació. La ratificació operativa pendent de la política UC-054 fora del capçal no es presenta com una aprovació nova.

## HTTP i CLI locals

La suite executa l'endpoint real `/api/aeat/operations.php` amb un servidor PHP efímer en loopback i MySQL sintètic:

| Petició | Resultat verificat |
| --- | --- |
| GET | 405 |
| Sense signatura o cos alterat amb HMAC antic | 401 |
| Rol sense lectura AEAT | 403 |
| Preflight signat amb lectura | 200, REVIEW detectat i readiness false |
| Repetició del mateix request signat | 409 |
| Lector que demana reconciliació | 403 |
| DEAD_LETTER al capçal amb llindar agregat 5 | Bloqueig explícit del capçal |
| HOLD persistent | AEAT_FLOW_CONTROL_HOLD |

Les peticions no incrementen ATTEMPTS ni creen intents/submissions o nous registres fiscals. L'autenticació conserva la seva traça normal de protecció antireplay. La prova CLI confirma els mateixos codis REVIEW i el rebuig d'un llindar zero. Aquests resultats no acrediten HTTPS, sessions, CSRF, navegador o configuració del hosting.

## Paquet i proves

- Suite específica MySQL: **71 PASS, 0 FAIL**. Inclou els 59 casos anteriors, mètriques, contractes CLI/API i els dos casos nous HTTP/CLI reals de loopback.
- Política pura importada: **45/45**; projecció PDO sense BD: **6/6**.
- Lint de **34 PHP** modificats/nous, sense errors.
- `build-pay-dev-overlay.cjs <directori-local-nou> --require-complete`: **PASS**, 2.690 fitxers; inspectors de dependències i sintaxi de **918 PHP SIF** i **600 PHP de dependències WEB** sense mancances ni errors. Verificats tots els hashes del paquet contra les fonts actuals.
- La classe nova és al manifest PAY reconciliat. El workflow UC-077 inclou tests SQLite, política/head, MySQL i construcció passiva del paquet. GitHub Actions encara no s'ha executat en aquesta tasca.

El paquet és un intermedi local a `work/`, no una release publicada. `readyToActivate=false`, fonts locals encara sense integrar, cap secret copiat. No s'ha transferit cap fitxer a hosting. El MySQL temporal i el servidor HTTP local s'aturen en acabar.

[Evidència de fonts, procedència i paquet](../../05-proves-i-evidencies/UC-077/2026-10-26-preflight-release.json) · [Log de 71 casos](../../05-proves-i-evidencies/UC-077/2026-10-26-preflight-mysql.log).

## Estat resultant

Preparació local del nucli UC-077, alertes de panell, diagnòstic i paquet verificada dins aquest perímetre. Continuen separats l'enviament SOAP/certificat AEAT real, la validació del hosting i PRE/PROD, la integració a main, la publicació i les extensions fiscals/versionades ja documentades. No s'han relaxat els 503, flags OFF, immutabilitat ni permisos. Les proves locals no són una autorització operativa.
