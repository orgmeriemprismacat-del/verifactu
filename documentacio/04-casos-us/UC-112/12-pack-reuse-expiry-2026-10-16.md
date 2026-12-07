# UC-112 · Reús especialitzat de PACK abans de Redsys — 16/10/2026

> **HISTÒRIC DE DEFECTE (16/10/2026):** Estat RED del tall anterior, **SUPERAT PER** la promoció selectiva del control UTC a la PR de consolidació d'UC-112. Preservem proves, orígens i SHA històrics. Vegeu [l'estat vigent](20-integracio-selectiva-grup-pack-2026-10-16.md); els resultats de main antics no descriuen el runtime corregit.


**Base verificada:** `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`; servei complet `sif/src/Service/RedsysPackPaymentIntentService.php`, blob `188bfcb1ee149020ea357bf22d44d1a75ca15f13`. **PARCIAL / NO-GO per al guard temporal especialitzat.** Sense merge, desplegament, migració o activació.

## Recorregut comprovat i frontera del defecte

L'entrada genèrica autenticada `sif/public/api/redsys/intents/create.php` deriva les intencions de tipus PACK a `RedsysPackPaymentIntentService::create()`. El servei prepara l'operació/snapshot i pot trobar una intenció vinculada o pendent. En aquest cas consulta `existingIntentResult()` i **retorna l'ordre existent sense passar una altra vegada per `RedsysPaymentIntentService::create()`**. Abans del retorn, compara `IDPAG`, tipus/origen, import, divisa, terminal i snapshot, consulta `redsys_notifications` i exigeix `STATUS=PENDING`.

La guarda específica de `EXPIRES_AT` utilitza `DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $expiresAt)` sense timezone UTC explícita ni comprovació exacta del calendari reserialitzat. Això és inconsistent amb l'invariant temporal genèric ja corregit a main per #875. La data impossible `2099-02-31 10:00:00` es normalitza i pot reutilitzar-se com a futura; una data UTC encara futura es pot interpretar com caducada si el servidor utilitza `Asia/Tokyo`. **No és prova d'un cobrament real incorrecte.**

## Proves PHP executades

Les proves `sif/tests/Unit/Uc112PackIntentReuseExpiryTest.php` i el runner manual `sif/tests/run-uc112-pack-intent-reuse-probe.php` s'han preparat a **#935**, sense incloure'ls al workflow verd mentre les regressions siguin RED.

| Execució local PHP 8.4.24 | Resultat |
| --- | --- |
| Classe completa de main (SHA validat), mètode privat real via Reflection | **6 PASS / 2 FAIL**, exit 1 |
| Mateixa classe amb UTC explícit i roundtrip exacte només en còpia temporal | **8 PASS / 0 FAIL**, exit 0 |
| Patch específic de #856 + patch UTC en còpia de main | **8 PASS / 0 FAIL**, lint PASS |
| `git apply --check` d'ambdós patches successivament | **PASS** |

Els sis casos que passen són reús futur, venciment passat, `NULL` històric, rebuig de `REVIEW`, divergència de snapshot i existència de notificació. Les dues regressions RED són data impossible i timezone. Es fa servir un PDO simulat i un auxiliar de lectura de notificacions aïllat; no s'executa `create()` complet, ni la confirmació fiscal, ni MySQL/HTTP/Redsys.

Evidència: [`2026-10-16-pack-reuse-expiry-offline.json`](../../05-proves-i-evidencies/UC-112/2026-10-16-pack-reuse-expiry-offline.json).

## Propietat i dependències

La PR **#856 DRAFT** ja modifica `RedsysPackPaymentIntentService.php` per al límit fiscal multireceptor i conserva la guarda temporal anterior (blob en branca `18ca0b1b8886a9b889aa0fbc837f5750c8092bb3`). Les seves addicions són al començament de `create()`, separades del reús temporal. La simulació local acredita que les dues modificacions textuals es poden preservar juntes; no certifica la funcionalitat multireceptor ni autoritza implantar-la.

**No crear cap implementació competidora des d'UC-112:** el front #856 ha d'aplicar la comprovació UTC estricta a `existingIntentResult()`, sense perdre el filtre fiscal, i executar el runner amb dependències reals. Conservar compatibilitat `NULL` històrica, estats `REVIEW` i reintents sense duplicar càrrec o factura. La proposta no aprova cap TTL obligatori nou.

**Resten pendents** proves MySQL/conciliació, callbacks signats, efectes d'outbox i factures, flux WEB/PAY de PACK i evidència DEV/PRE. UC-115 ajornada no bloqueja cursos ordinaris sense aforament; no extrapolar això a confirmació fiscal ni a reserves limitades. UC-017/018 REGAL es manté aparcat en #837, sense cutover.

Aquest annex **SUPERADA PER l'evidència datada** les afirmacions del dossier UC-112 que classificaven totes les comprovacions especialitzades com «només revisió estàtica», però **no** declara UC-112 acabada.
