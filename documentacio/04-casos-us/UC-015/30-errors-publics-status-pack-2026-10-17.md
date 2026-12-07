# UC-015 — Frontera pública d'errors del lector intern PACK

**Data:** 17/10/2026 · **PR propietària:** [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006) (DRAFT) · **Abast:** `POST /api/redsys/pack-status.php`. No és una correcció de CURS/GRUP, cap canvi fiscal ni un segon status reader.

## Regla i defecte constatat

El retorn PACK de la PR #1006 exigeix POST HMAC `PAYMENT_CHANNEL` i exposa a PAY només l'estat de cobrament. No obstant això, el `catch (Throwable)` de l'endpoint feia `JsonResponse::fromThrowable($error)`, que publica literalment el missatge de l'excepció a JSON. La connexió SIF es crea **abans de validar HMAC**, perquè `InternalApiAuthenticator` necessita el repositori de replay. Per tant, una fallada de configuració/connexió podia publicar a una petició no autenticada un error de PHP, ruta interna, cadena SQL o informació operativa. El defecte és de **comportament del codi**, no hi ha evidència d'exposició efectiva de dades en producció.

## Correcció executada en la PR propietària

Només s'edita `sif/public/api/redsys/pack-status.php` (blob **`bd6fe80138354a5bf1cf67a104b12d47fb325236`**). Preserva el POST HMAC sobre els bytes exactes, rebuig de mètodes 405, límit pre-autenticació 4096 bytes/413, actor PAYMENT_CHANNEL i l'accés només lectura SIF. A la captura d'excepcions:

- Només es publiquen codis HTTP 401/403/404/409/422 de `SifException` o 503 per fallades inesperades, sense cap text intern.
- Codis JSON estables: `ACCESS_DENIED`, `STATUS_NOT_FOUND`, `INVALID_STATUS_REQUEST`, `STATUS_UNAVAILABLE`. Els errors de configuració i infraestructura són 503 sense detall; PAY ja tracta qualsevol resposta no 200 com a indisponibilitat de consulta i **mai** reintenta el pagament.
- `error_log` registra només la categoria `POLICY/SERVICE` i el codi HTTP, **sense** el missatge d'excepció, identificadors, documents ni payload bancari. El runtime no escriu a les taules financeres.

No s'ha tocat `JsonResponse` compartit ni altres rutes: qualsevol extensió a CURS/GRUP correspon als seus fronts.

## Regressió real HTTP sense BD ni secrets

Test nou `sif/tests/run-uc015-pack-status-public-errors-no-db.cjs`, blob actual **`9883b89b469ee1362ff4eaf1f8904719cc471c09`** (el blob anterior `7c3c5749...` queda com a evidència històrica de 29 casos). El test crea un arbre **temporal** amb les fonts byte-idèntiques a GitHub de l'endpoint, `sif/src/autoload.php@90a706911186688d3f4e81cdcd3ef137dddadbd8`, `sif/src/Http/JsonResponse.php@f31acca01d9d79c5c6c970a6cd477eb6758a8df8` i `SifException.php@666b776e462322f5112b52908a178e9a026cc979`. Només substitueix dependències DB/autenticador per doubles que llancen excepcions amb un marcador CANARY intencionat; no s'utilitzen credencials reals, MySQL, Redsys ni sortida de xarxa excepte `127.0.0.1`. S'atura el servidor i es retiren només els temporals propis.

**Execució local exacta:** PHP 8.4.24, Node 22.16.0; `php -l` endpoint **PASS**; `node --check sif/tests/run-uc015-pack-status-public-errors-no-db.cjs` **PASS**; `node sif/tests/run-uc015-pack-status-public-errors-no-db.cjs`: **33/33 PASS** (ampliació: error del servei després d'una autenticació simulada). Verifica 401,403,404,409,422,503, excepció inesperada → 503 i **excepció del servei després d'un actor autenticat simulat** → 503; cos JSON estricte i absència de marcador secret, ruta SQL o diagnòstics PHP. Els dobles no són HMAC ni connexió bancària real. **Contraprova HTTP real del comportament precedent, sense secrets:** executat el mateix runner en un fixture local amb l'única diferència de restaurar el `catch` anterior `JsonResponse::fromThrowable($error)`. **FAIL esperat, exit=1:** el JSON 401 incloïa literalment `CANARY_PASSWORD=NEVER-REFLECT-ME` en lloc de `ACCESS_DENIED`. S'ha restaurat immediatament el blob nou `bd6fe801...` i reexecutat el mateix test: **33/33 PASS, exit=0** sobre el test actual de 8 escenaris, inclosa la fallada post-autenticació simulada. Cap dada privada real, base de dades, Redsys ni desplegament; només una contraprova local del missatge exposat. L'endpoint de 405/413 `run-uc015-pack-status-ingress-http.cjs` manté **21/21 PASS** en local.

La mateixa prova està inclosa a `.github/workflows/uc015-pack-verified-return.yml`, però els workflows remots segueixen sense runner amb passos executats: la seva configuració **no** és un PASS de CI.

## Estat i dependències

**DOCUMENTAT i IMPLEMENTAT** dins #1006; **PROVAT** només l'HTTP local amb autoload/JsonResponse reals i autenticador/DB simulat; **NO EXECUTAT** HMAC real, permisos SELECT, MySQL8, banc Redsys, worker, SMTP, PDF/QR/AEAT, PRE/PROD, E2E i runner Actions. **DESPLEGAT: NO**.

Es mantenen la conciliació del manifest propietari #976 (quatre fitxers SIF PACK), la integració del checkout compartit #1051 i la fiscalitat multireceptor #856. Cap merge, FTP, DDL, migració, flag, cobrament, secrets ni posada en producció. La regla de factura única general antiga continua **SUPERADA PER DEC-FRAC-2026-10-11-01..06 i DEC-INT-PACK-GRUP-2026-10-12-01**; aquest patch no introdueix decisions fiscals.
