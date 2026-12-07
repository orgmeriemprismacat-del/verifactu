# UC-107/25 · Transport privat de recuperació V2: totes les opcions cURL obligatòries

**Tall:** 17/10/2026 · `main@e61fb18b00840cf59219fb6d20077e73304e186c`. **Decisió preservada:** `DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03`: reemissió V2 per portal Moodle verificat o Secretaria autenticada, amb WEB únic emissor i HMAC de canal separat. Cap canvi acadèmic, fiscal ni de política d'identitat.

## Incidència de codi i impacte

`web/inc/Uc107RecoveryPrivateClient.php::request()` preparava el POST HMAC backend→WEB amb `curl_setopt_array()`, però **ignorava el valor retornat** i després executava `curl_exec()` igualment.

El contracte de cURL és que `curl_setopt_array()` pot retornar `false` quan no pot aplicar una opció, sense garantir que totes les posteriors hagin estat configurades. Continuar després d'un error, especialment al voltant de `CURLOPT_SSL_VERIFYPEER`, `CURLOPT_SSL_VERIFYHOST`, `CURLOPT_PROTOCOLS` o `CURLOPT_WRITEFUNCTION`, no preserva la prova que s'estiguin aplicant tots els controls de transport acordats. No hi ha evidència que la instal·lació real n'hagi tingut cap fallada; és un buit tècnic **fail-closed**.

La correcció és additiva: ara només s'executa la petició si `curl_setopt_array(...) === true`. En qualsevol altre resultat llança `UC107_RECOVERY_UNAVAILABLE` (503) i entra al `finally` que tanca el handle. **No** substitueix HMAC ni les revalidacions WEB; simplement assegura que el client no comenci cap POST amb opcions parcialment aplicades.

## Fitxers, procedència i contracte

| Fitxer | SHA / acció |
| --- | --- |
| `web/inc/Uc107RecoveryPrivateClient.php` | `main` `d9bed05e7176f02995664471981421358d65b2a2` → candidat `2cdad14c827576fd6de1a742a67f4a1e9f52a421` |
| `web/tests/uc107_recovery_curl_setup_offline_test.php` | Nou, blob `303c528db71fdf0a4a2d27d7e432418009fe5f29` |
| `.github/workflows/uc107-private-curl-offline.yml` | Nou, només PHP lint i prova fake-cURL, sense HTTP ni BD |
| `documentacio/04-casos-us/UC-107/25-broker-curl-setup-failclosed-2026-10-17.md` | Aquest dossier additiu |
| `documentacio/05-proves-i-evidencies/UC-107/2026-10-17-private-curl-setup-native-offline.json` | Evidència exacta de codi, resultat i límits |

`codi-drive/web-actual/inc/Uc107RecoveryPrivateClient.php` i `original/web/inc/Uc107RecoveryPrivateClient.php`: **no existeixen al tall revisat** (404). Aquest connector HMAC modern és canònic només a `web/inc/`; no es promociona cap endpoint històric ni es modifica `original/` o `codi-drive/`.

## Regressió executable i resultat

El test funciona amb **PHP CLI 8.4.24 `php -n`**, sense extensió cURL, mitjançant funcions cURL falses definides en PHP. Les dues dependències reals de `request()` també s'han executat amb els blobs exactes del repositori: `Uc107RecoverySignedProtocol.php` (`3b4c45b6fb45566b6b0b4d95d24dd571c9e94169`) i `PrismaPayUrls.php` (`f430a9e5b4630ab2e2c471cad641d47792e8945e`). Totes les còpies han coincidit amb `git hash-object` de GitHub.

**RED esperat:** source vell `d9bed05...` amb nou test: exit 255 perquè `curl_exec` s'invoca fins i tot si fallava `CURLOPT_POST`.

**GREEN:** source candidat `2cdad14...` i test `303c528...`: **33/33 PASS, exit 0**, amb **2/2 `php -n -l` PASS**.

La prova comprèn canals PORTAL i SECRETARIA, signatura HMAC i origen WEB del mateix entorn, SSL peer/host, només HTTPS, no redireccions, timeout, límit de resposta, cinc fallades parcials d'opció cURL, tancament del handle fins i tot quan es refusa, 403/503 de WEB, resposta massa gran i URL PAY d'entorn incorrecte. **No hi ha peticions de xarxa reals ni cap token real.**

## Coordinació, límits i no activació

Aquest increment **no modifica** `Uc107RecoverySignedProtocol.php` (front #1088), `Uc107EnrollmentMutex.php` (#1095), `Uc107ConfirmationRecovery.php` (#1100), `Uc107ConfirmationTokenV2.php` (#1103), shell Moodle, Secretaria, escriptors CURS/USOC/TALLER/PACK/GRUP, proves FIN, PAY/SIF ni pagaments.

La cobertura anterior de 5/5 escriptors a `main` es conserva; UC006 canvi de curs i UC017/018 REGAL/BESCANVIA (#837 expressament aparcada) mantenen propietaris propis. Tots els camins de **recuperació V2** continuen NO ACTIUS fins a DDL/grants, claus/secrets/configuracions, vinculació Moodle VERIFIED i autorització de l'entorn.

**NO EXECUTAT:** `UC107-FIN-01..17` (17 proves ajornades), MySQL 8/concurrència, HTTP/cURL de hosting, Moodle, SMTP, Redsys, AEAT ni E2E. **Cap** merge, DDL, flag, FTP, secret real, correu ni desplegament. Aquest canvi només s'ha preparat en branca per revisió; **UC-107 continua NO-GO operatiu**.
