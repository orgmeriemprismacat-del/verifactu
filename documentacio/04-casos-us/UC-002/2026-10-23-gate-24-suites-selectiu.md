# UC-002 · Consolidació selectiva de la porta offline de 24 suites

**Tall:** 23/10/2026. **Base** `main@90ca8eb0ad05e7a24dd1a3823270ed64cbde0102`. **Font del codi:** [#1218](https://github.com/orgmeriemprismacat-del/verifactu/pull/1218), runner blob `63201568afc657a837e09c2d8a4642ad15cac00a`; self-test blob `18b9cd14b07a5758fc1ec672dda83b0b3b45c193`. Només proves i documentació: sense modificacions d'endpoints, serveis monetaris, DDL o flags.

## Lliurament selectiu

S'han traslladat de #1218 **12 fitxers absents a main**, dos dels quals són el runner i l'autoprova. Els 13 PHP i 11 Node del catàleg existent tenen ara fitxers presents al mateix checkout. La suite opcional `run-uc002-reconciled-receipts-mysql.php` ja era al repositori, però **no s'ha invocat**, perquè pot executar `TestDatabase::fresh()` i requereix autorització explícita per un fixture local `sif_test*`.

- `php sif/tests/run-uc002-acceptance-gate.php --list` enumera el catàleg sense executar res.
- `--offline` és una porta de regressions pures/PDO simulats i estat final `OFFLINE_PASS_MYSQL_PENDING` només si les 24 suites passen realment; no autoritza deploy. 
- `--mysql-test` és una via destructiva **separada, local, limitada per DSN i flags**, prohibida a DEV/PRE/PROD i no executada en aquesta integració.
- `run-uc002-acceptance-gate-selftest.php` exigeix 13/11, inclusió nominal dels sis tests de Consulta alumne/modal, sense duplicats i amb fail-closed davant fitxers absents, errors o falta de Node.

## Separació real de propietaris (sense bloquejar UC-002)

La suite `intranet/tests/uc002-composed-release-fences.test.cjs` només audita els endpoints **UC-002** (503/410) i no pressuposa `manual-notice.php` ni `enviarRebutManual.php` de l'avís de rebut propietat UC-058. El preflight `run-uc002-composed-release-preflight-no-db.php` conserva intacte l'inventari històric de 21 paths, però delimita les **13 dependències d'UC-002 ordinària** i aparta explícitament els **8 fitxers del servei d'avís UC-058**: cap d'aquests paths es declara implementat, publicat o provat per aquesta UC.

Aquest preflight és **estàtic**: un resultat correcte només classifica `STATIC_CANDIDATE_REQUIRES_RUNTIME`, mai `GO`, `deploy_allowed` o `production_authorized`.

## Evidència i estats

**Revisat estructuralment** al tree candidat: tots els 24 noms de suite i el script MySQL opcional existeixen; 13 PHP/11 Node, catàleg sense duplicats i runner amb `deploy_allowed=false`. Aquests són comprovacions d'estructura, **NO 24/24 PASS executats**.

**PENDENT PER DECISIÓ PRÈVIA de la responsable:** execució PHP/Node real sobre checkout complet, `php -l` dels components compartits, MySQL8/InnoDB, concurrència, HTTP/ACL/CSRF/HMAC, navegador, ACK perdut, projecció després de COMMIT i verificació d'entorn. Seguiment [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).

**Estat:** implementació/test runner documentats i preparats. **PROVAT 24 SUITES:** NO. **VERIFICAT FUNCIONAL:** NO. **DESPLEGAT:** NO. **GO:** NO. `SIF_UC002_ORDINARY_CORE_ENABLED` i `SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED` continuen OFF; intranet 503, GET monetaris 410 i `SAVE_SEND` 403/HOLD_POLICY. No SMTP, DDL, FTP ni CHARGE real.


## Reforç posterior dels sentinelles d'ordre (23/10, #1218)

**Implementat només en la candidata #1218, NO integrat a `main`.** Dos controls estàtics podien donar un fals positiu en comparar una posició numèrica amb `strpos() === false` quan faltava un marcador. Es corregeix sense modificar el runtime dels cobraments:

- `sif/tests/run-uc002-composed-release-preflight-no-db.php`: es requereix presència explícita dels tres marcadors de lectura → UPDATE WEB → postcondició i de la parella 503 → retorn; també es comprova presència d'alias de rebut a la seqüència d'idempotència.
- `sif/tests/run-uc002-shared-core-release-fence-no-db.php`: els marcadors de bloqueig abans del gateway, controlador 503 i notes 503 han d'existir explícitament abans de comparar-ne l'ordre.

**Evidència:** postlectura GitHub de les fonts actualitzades amb marcadors `!== false`; commits `80d463eeb8323d7f05a54880c872ff7d2a3636ca` i `3a81c2d5132bc039f437b600f26d2a89927e81f4`. És comprovació textual del codi versionat, **no equival a `php -l` ni a cap suite executada**. Aquestes comprovacions de lint/regressió es mantenen ajornades amb [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239), per decisió de la responsable.

**Fronteres intactes:** sense PHP/Node/MySQL8/HTTP executat sobre la candidata, DDL, activació, CHARGE, AEAT, SMTP, FTP ni merge; 503 i 410 es mantenen. No atribuir aquest reforç al codi integrat fins que tingui merge selectiu.
