# UC-054 — Bootstrap i release gate redactats del CLI worker

**Data de revisió:** 2026-10-21. **Branca candidata:** [#1147](https://github.com/orgmeriemprismacat-del/verifactu/pull/1147), base examinada `b4cadf8fdec7c8a4ff4c8c9abb91697fed8f08cc`. **No integrada a main.**

## Defecte verificat

`sif/scripts/run-aeat-worker.php` (font inicial `eae36bc415181f69ac015cfa9942ceea0058589c`) feia `require config/load-runtime-secrets.php`, `require config/sif.php`, `AeatReleaseGate::assertProductionAllowed()` i `AeatPreflight::check()` fora del `try/catch` que ja redaccionava els errors d'enviament. Amb `SIF_AEAT_MAX_ATTEMPTS=0`, un INI privat malformat o un gate excepcional es podia produir una excepció CLI no controlada abans de SOAP. El valor d'intents ja es rebutja correctament a la configuració canònica; faltava protegir el canal d'error.

## Implementació d'aquesta branca

- S'exigeix PHP CLI abans de carregar cap configuració.
- El bootstrap de configuració i INI queda delimitat per `set_error_handler`, `try/catch (Throwable)` i restauració del handler. En fallada: exit 1 i stderr només amb `AEAT worker configuration invalid; no record was sent.`.
- S'afegeix resposta d'error genèrica a excepcions del gate de release i `AeatPreflight`, sense exposar certificats, rutes ni configuració.
- Es preserven **sense tocar** les comprovacions de mode/entorn, els endpoints AEAT TEST/PROD, els requeriments de release, el transport, `SerialWorker`, les transaccions, el ledger d'intents, l'ordre fiscal i el `REVIEW`. Cap reintent addicional ni enviament automàtic.
- La PR específica #924 i la dependència UC-077/#922 no canvien. La proposta `PROP-UC054-QUEUE-HEAD-2026-10-18-01` continua **PENDENT DE RATIFICACIÓ**.

## Proves i límits

- `sif/tests/run-uc054-worker-bootstrap-no-db.php`: set escenaris amb subprocessos del CLI real, configuració invàlida/INI sintètic sense credencials, exit 1, stderr redactat, stdout buit i cap entrada a BD/SOAP.
- `sif/tests/Integration/AeatWorkerPreflightScriptTest.php`: contracte de font sobre redacció i ordre de bootstrap.
- `.github/workflows/uc054-queue-preflight.yml`: PHP lint i execució del runner. L'existència dels tests no acredita la seva execució.
- **Pendent de prova:** runner real sobre checkout íntegre i PHP local, suites UC054/UC009 del HEAD compost, MySQL/locks, HTTP/HMAC/RBAC/CSRF, AEAT TEST, SMTP, host PRE/PROD. Les proves d'entorn ajornades continuen ajornades.

**Estat:** codi i proves codificats en la branca; cap merge/DDL/FTP/flags/certificat/activació/desplegament. **NO-GO PRE/PROD.**

SUPERADA PER aquesta correcció la possible fuita de missatges d'excepció al bootstrap del worker sota una configuració AEAT local invàlida. No substitueix la regla fiscal ni l'històric de la UC-054.


## Execució local reproduïda sobre els blobs exactes — 21/10/2026

A PHP **8.4.24** s'han verificat amb `git hash-object` el worker `e5777a32ce0ab11dae72f4f64ae92d1622d5e9fb` i el runner `690a03e60d2af82bf26ef68e5f27db74404cd6e4` (**2/2 blobs PASS**). `php -l` **2/2 PASS** i `php sif/tests/run-uc054-worker-bootstrap-no-db.php` **7/7 PASS**, exit 0. Els subprocessos utilitzen el worker i el runner reals, però un **autoload, carregador d'INI i parser de configuració sintètics**, sense MySQL/AEAT. Les set entrades invàlides acaben en exit 1, stderr genèric, stdout buit i sense canary/ruta privada.

La primera versió del test feia servir una variable d'entorn buida en subprocess. `proc_open` en aquest host la normalitzava com a absent, i produïa un FAIL del test per la fixture, no del worker; s'ha substituït per una cadena amb espais i s'ha reexecutat amb 7/7 PASS al commit `ac20536c78198e55e39a4b4d0d10f7093fb47030`. El cas de cadena buida s'ha de mantenir cobert pel runner de config **en el mateix procés**. [Manifest de la prova](../../05-proves-i-evidencies/UC-054/2026-10-21-worker-bootstrap-offline.json).

**NO EXECUTAT:** la mateixa prova amb el config i loader canònics complets; release gate real, MySQL/locks, HMAC/CSRF/RBAC, SMTP, SOAP/AEAT i entorn. CI del nou HEAD: `39533217434` job `119003760929` failure amb `steps=[]`; no és una execució de tests fallida. No es declararà GO pel test acotat.
