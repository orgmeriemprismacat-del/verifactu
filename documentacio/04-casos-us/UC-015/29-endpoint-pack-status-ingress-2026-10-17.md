# UC-015 — Límit d'entrada HTTP de l'estat intern PACK

**Data:** 17/10/2026 · **Owner:** [PR #1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006) DRAFT · **Límit funcional:** consulta PAY→SIF HMAC `POST /api/redsys/pack-status.php`. No modifica el pagament, l'emissor, la política fiscal ni els documents immutables.

## Risc detectat i correcció

L'endpoint feia `file_get_contents('php://input')` sense cota abans de l'autenticació HMAC. Això admetia la lectura en memòria d'un cos arbitràriament gran d'una petició no autenticada. El contracte de consulta només requereix `ds_order`, `idpag` i `uuid_intent`, amb una mida JSON molt menor de 4 KiB.

A `sif/public/api/redsys/pack-status.php`, **dins la mateixa PR propietària**, s'ha afegit:

1. Rebuig `413 Request body too large` abans de llegir si `CONTENT_LENGTH` numèric declara més de 4096 bytes.
2. Lectura de màxim **4097 bytes** de `php://input` independentment de si la petició porta `Content-Length` o és *chunked*; més de 4096 bytes → 413, cap autenticació, DB, pagament ni objecte fiscal instanciat.
3. Validació de mètode `POST` existent preservada (405). Els cossos dins del límit mantenen el flux HMAC sobre els bytes originals, sense normalitzar ni truncar silenciosament la signatura; res de dades/UUID a la resposta d'error.

**No substitueix** limitacions generals del reverse proxy o del servidor Apache, que s'han de verificar durant el desplegament.

## Proves executades i abast

**PHP 8.4.24 / Node 22.16.0, servidor HTTP loopback, sense MySQL/Redsys, sense secrets:**

- `php -l sif/public/api/redsys/pack-status.php`: **PASS**, endpoint local de blob Git **`5df44ac3fee0e994501ec6789f08f04407ea6150`**.
- Harness local reproduïble d'HTTP: GET→405, PUT→405, POST 4097 bytes→413, POST 1 MiB→413, POST exactament 4096 bytes→entra al flux de configuració i falla en stub sense credencials (503; **no és 413**), POST *chunked* 4097 bytes→413: **6/6 PASS**. Els casos abans d'autenticació utilitzen el PHP de ruta real i una classe `JsonResponse` simulada, no l'aplicació SIF completa.
- Nou runner versionat `sif/tests/run-uc015-pack-status-ingress-http.cjs`, blob **`b326ff5b3c60fb930ea7c68da5d98cf1e9895958`**, que arrenca i tanca `php -S` localment, prova només els camins que acaben **abans de l'autenticació**, mai el flux legítim amb DB: `node --check` **PASS** i **21/21 PASS en HTTP local**. Els dos blobs coincideixen exactament amb GitHub. **Reexecució de precisió:** s'han substituït els dobles de `JsonResponse` del fixture local pels fitxers executables reals `sif/src/autoload.php@90a706911186688d3f4e81cdcd3ef137dddadbd8` i `sif/src/Http/JsonResponse.php@f31acca01d9d79c5c6c970a6cd477eb6758a8df8`, amb hashes Git exactes: `node sif/tests/run-uc015-pack-status-ingress-http.cjs` **21/21 PASS** novament. Cap configuració HMAC ni connexió DB.
- `.github/workflows/uc015-pack-verified-return.yml` activa aquest runner Node, però **GitHub Actions remot no executat en runner fiable**. No atribuir 21/21 a CI.

**NO EXECUTAT / diferit:** autenticació HMAC amb credencials reals, consulta completa amb MySQL8, callback Redsys, workers, SMTP, AEAT/PDF/QR, navegador i preproducció. Cap HTTP fora del loopback.

## Release i regressions relacionades

Aquest hardening no afegeix fitxers runtime al manifest: `pack-status.php` ja està entre les quatre dependències SIF PACK pendents de `pay-domain-deployment.json` propietat de #976, juntament amb el lector, el guard de projecció fiscal i el servei de status. El guard de `NUM_VISIBLE` (dossier [28](28-retorn-pack-num-visible-sif-2026-10-17.md)) i la consolidació del test canònic #1079→#1006 no es modifiquen.

**Estat:** IMPLEMENTAT en branca #1006, proves de frontera HTTP reals en local PASS, **UC-015 incompleta / NO-GO release, fiscal i entorns**. Sense merge, FTP, migracions, activació de flags, dades reals o desplegament.
