# UC-002 · Consolidació selectiva de barreres estàtiques

**Data:** 24/10/2026  
**Àmbit:** exclusivament comprovacions de codi que protegeixen el cutover del cobrament sobre factura existent. No canvia la semàntica de pagament ni el desplegament.  
**Font:** candidata [#1218](https://github.com/orgmeriemprismacat-del/verifactu/pull/1218), que conserva la resta de treball en DRAFT.

## Defecte corregit

En PHP, `strpos()` retorna `false` si no troba el marcador. Comparar directament aquest `false` amb una posició numèrica pot donar per bona una relació d'ordre encara que falti un dels sentinelles obligatoris.

La correcció copia **literalment** de #1218 els blobs següents:

- `sif/tests/run-uc002-composed-release-preflight-no-db.php` — blob `5dcdfb2ee38dab0bb38243f51c6e68f0d39001ff`. Ara exigeix existència de lectura WEB, UPDATE i postcondició abans de comparar-ne l'ordre; també 503 abans del `return` i presència de l'àlies en el control de replay.
- `sif/tests/run-uc002-shared-core-release-fence-no-db.php` — blob `560b620dad6e0e9b2e78977e3c29219ecd77aef1`. Exigeix existència dels sentinelles d'aturada abans del gateway, 503 de cobrament i 503 de notes, abans de comprovar-ne les posicions.

No s'importa cap servei, controlador, funció fiscal, emissor UC-023 o notificació UC-058.

## Estat d'evidència i fase posterior

**Comprovat:** continguts i SHA de blobs de GitHub del fitxer origen i del fitxer promocionat, i correspondència exacta. **No executat en aquesta integració:** `php -l`, regressió completa ni execució sobre checkout íntegre. S'afegiran els casos negatius de marcador absent a l'acceptació conjunta [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239), tal com s'ha acordat ajornar.

La presència d'aquest codi a main només acredita **integració del reforç estàtic**. No acredita 24/24 suites, MySQL8, sessions, HTTP/ACL/CSRF/HMAC ni navegador. El controlador de cobrament continua HTTP 503 predispatch, els GET econòmics antics HTTP 410, `SAVE_SEND` desactivat i el pilot amb flags OFF; cap ordre monetària, DDL, correu, AEAT, FTP o cutover.
