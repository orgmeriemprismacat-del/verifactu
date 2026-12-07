# UC-058 — UUID canònic i transport disponible abans d'entrar a l'outbox (27/10/2026)

**Estat:** implementat a [PR #1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331) en esborrany. `main@ef40b90933ece8a00956084f0f280b95bdf13b5c` ha estat incorporat a la candidata de forma selectiva a `ef9ed3dcbf33f28043eae76a4265febb06d31a10`, preservant els canvis d'UC-036 i d'altres fronts. Branca de retorn: `archive/uc058-1331-before-mainef40-20261027`. **No fusió a main ni desplegament.**

## 1. Entrada d'identificador de notificació

**Defecte reproduïble per inspecció del codi:** el worker `PrivatePaymentNotificationWorker::processOne()` i el CLI `run-payment-notifications.php` admetien qualsevol cadena que coincidís amb `[0-9a-f-]{36}`, incloses cadenes sense la distribució d'UUID (per exemple, 36 guions) o de versió/variant invàlida. L'UUID de l'outbox és generat pel generador fiscal v4; el consumidor manual ja usa una validació estructurada.

**Correcció sense canviar l'API fiscal:** el worker incorpora el predicat pur `validNotificationUuid()` amb format canònic de 8-4-4-4-12, versió 1..5 i variant RFC 8..b, sense espais ni caràcters extra. `processOne()` el comprova **abans** de cap SQL. El CLI privat l'utilitza a les tres superfícies d'entrada: `--uuid`, `--requeue-pre-send` i `--reconcile-accepted`, sense afegir un segon validador divergent.

Commits: `fd9b151d43ddabc358f19e0deda4e6c7f46541f7` (worker), `8acc372b1ace4847e83ba6ca6ead2749569ed6d3` (CLI). Conserva UUID en majúscules vàlids i els missatges històrics amb format correcte.

## 2. Transport absent: no crear intents ni consultar cap fila

**Defecte concret:** amb `sendReal=true` i `transport=null`, el worker únicament comprovava l'absència d'SMTP **després** de la preparació. Si el compositor fallava abans, el `catch` podia fer `claim()` i `complete(false, 'PRE_SEND_CONFLICT')` malgrat no existir transport, deixant una fila `FAILED` sense cap intent d'enviament possible. El mode batch també podia consultar les files abans de detectar el problema.

**Correcció:** `processOne()` i `runBatch()` rebutgen aquesta configuració al començament, abans de `SELECT`, `composer` o `claim`. El mode normal `sendReal=false` continua disponible per a inspecció de només lectura; no es modifiquen SMTP, el ledger d'intents, els estats terminals ni l'elegibilitat dels missatges. Commits: `9f68f9d4b286b59de49786fc21957b010a40acb3` i `f647da5b2bd01da0ef996ede5fcd12c1c677e93f`.

## 3. Regressió, proves i límits

**Test incorporat:** `php sif/tests/run-uc058-notification-uuid-scope-no-db.php`. Inclou 4 UUID vàlids, 13 variants invàlides, verificacions d'ordre font/CLI i PDO sintètic que prohibeix SQL en inputs o configuracions rebutjats. S'han corregit les dues cerques independents de `runBatch` i `processOne` per evitar un fals negatiu. La prova està inclosa a `php sif/tests/run-uc058-implementation-offline.php`, que **ara té 15 suites**.

**PHP real 8.4.24 en un entorn local aïllat:** 17/17 variants del *mètode exacte* `validNotificationUuid()` (FNV1a32 `e585ad63`, 235 caràcters contrastats amb el blob GitHub) i 3/3 barreres de transport/UUID en una classe de prova que reprodueix els punts d'entrada amb PDO fals; `php -l` correcte. **No es presenta com a prova del runner oficial ni del worker complet**. Inspecció de 11 controls estructurals de la branca i verificació que els 15 scripts de la suite estan presents al Git tree de 24.259 entrades.

**Gate oficial de 15 suites:** preparat i amb tots els fitxers versionats, però **NO EXECUTAT sobre checkout complet**. Les proves MySQL8, concurrència, Redsys, HTTP, SMTP/QA, DEV i builder PAY continuen ajornades en la unitat UC-002/023/047/058 ([#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239)). Cap escrit a BD real, FTP, flags, SMTP real, factura, CHARGE/F1 ni AEAT.

[Evidència tècnica i hashes](../../05-proves-i-evidencies/UC-058/2026-10-27-uuid-transport-entry-fences.json).

**Resultat:** IMPLEMENTACIÓ d'aquestes dues defenses de seguretat **acabada en candidata**. VALIDACIÓ INTEGRADA NO ACREDITADA. PR **OPEN/DRAFT/NO-GO** fins a l'acceptació conjunta; els canvis de codi no autoritzen activar enviaments.


## 4. Reconciliació addicional de main i tancament físic del manifest PAY

Després d'aquest increment, altres fronts han integrat codi al tronc. S'han revisat els 17 commits de `main@85f5205795b3e4051810d6a3d2fc499ae1733cfb` respecte del tall `ef40b909`: **15 paths recents i cap solapament** amb els 68 paths de la candidata. La PR #1331 els incorpora selectivament en `8d335cb68bf9b02bc74530d118aec9740dbb4b6d` sense modificar `main`; arxiu recuperable `archive/uc058-1331-before-main85f520-20261027`.

La inspecció del Git tree recursiu d'aquest commit (24.273 entrades, no truncat) ha verificat cadascuna de les rutes del manifest PAY: **1.232/1.232 SIF**, **135/135 WEB** i **702/702 WEB-runtime** existents, cap fitxer absent ni ruta duplicada dins de les llistes: **2.069 declaracions comprovades**. [Evidència estructural versionada](../../05-proves-i-evidencies/UC-058/2026-10-27-pay-manifest-physical-closure.json). Acredita presència física de dependències de release, no execució del builder, PHP complet, SQL, SMTP o HTTP. Es mantenen intactes els límits de la PR en esborrany i la validació ajornada #1239.
