# UC-020b — cURL signat WEB→SIF: regressió nativa sense xarxa

**24/10/2026 · PR propietària #973 · cap merge ni desplegament.**

## Defecte reparat

El client `UC020bWebStageClient::stage()` configurava `curl_setopt_array()` sense comprovar-ne el resultat. Una aplicació parcial de les opcions TLS/HTTPS/redirecció/timeout podia avançar cap a `curl_exec()` sense totes les proteccions explícites.

**Correcció en codi de producció:** `web/inc/UC020bWebStageClient.php@4980c646462724b32854be42a7a27c854ae49713` exigeix `curl_setopt_array(...) === true` abans de `curl_exec()`. Si falla, retorna **503** neutre, tanca el handle a `finally` i no efectua cap crida.

## Test executat exactament sobre el blob publicat

`web/tests/uc020b_web_stage_curl_failclosed_pure.php@1725ae1fa00da166ee33b7add0718bce0fa669d0` s'ha creat per executar amb `php -n`, amb primitives cURL sintètiques i URL de referència fixa. No hi ha extensió cURL carregada ni connexió HTTP o DNS.

```sh
php -l web/inc/UC020bWebStageClient.php
# No syntax errors detected
php -n -l web/tests/uc020b_web_stage_curl_failclosed_pure.php
# No syntax errors detected
git hash-object web/inc/UC020bWebStageClient.php
# 4980c646462724b32854be42a7a27c854ae49713
git hash-object web/tests/uc020b_web_stage_curl_failclosed_pure.php
# 1725ae1fa00da166ee33b7add0718bce0fa669d0
php -n web/tests/uc020b_web_stage_curl_failclosed_pure.php
# UC020b cURL failclosed mock: 15 PASS / 0 FAIL
# exit 0
```

**Resultat:** 15/15 PASS **PHP 8.4.24 natiu**, fonts del codi/test byte-idèntiques al HEAD de GitHub. Els casos comproven que una configuració cURL fallida fa 503 sense `curl_exec`, que sempre es tanca el handle, que les opcions requerides són TLS peer/host, només HTTPS i sense redireccions, que el timeout és limitat, que l'error de transport és 503 i que les respostes SIF simulades en estat `PENDING_VALIDATION` són les úniques acceptades sense efecte fiscal. `REJECTED` i `fiscal_authorized=true` són denegats.

### Evidència acumulada del client HMAC

La suite pròpia `uc020b_web_stage_hmac_pure.php@6665700264029b9e856a6f8853572873da32a3d5` s'ha executat també en aquest tall: **32/32 PASS PHP natiu** sobre la mateixa classe de producció, dos lints PASS i SHA comprovat. [Evidència](2026-10-24-client-hmac-php-natiu-32-pass.md). Per tant **47 assercions PHP natives PASS** en dues suites independents, sense BD ni transport real.

## Límits

- Test amb cURL sintètic i PHP sense extensió: **no** comprova un certificat TLS real, transport físic ni la configuració cURL de l'host.
- No s'ha executat cap crida contra `pay-dev.prisma.cat`, HMAC servidor, MySQL, Redsys, SMTP, PDF ni AEAT.
- El FakePDO SIF del registre signat i el FakePDO de recuperació WEB continuen pendents d'execució nativa.
- `payment_fence` de tots els canals, política documental 5–8, rols/grants, retenció i consentiment privat continuen pendents a [#1304](https://github.com/orgmeriemprismacat-del/verifactu/issues/1304).

**Estat:** CODI EN BRANCA i PROVAT NATIVAMENT EN AÏLLAMENT, NO INTEGRAT A MAIN, NO VERIFICAT EN HOSTING NI DESPLEGAT. Cap merge/DDL/flags/FTP.

**Complement de portabilitat del mateix test:** les funcions cURL simulades ara es declaren condicionalment després de la comprovació d'extensió, per evitar un fatal per redeclaració si algú el llança accidentalment amb PHP cURL real. Test local reconstruït al nou SHA **1725ae1f...**; `php -n -l` PASS i **15/15 PASS** de nou. El mode suportat continua essent exclusivament `php -n` i no obre cap connexió.
