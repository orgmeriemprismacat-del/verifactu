# UC-076 — evidència del consumidor Intranet

**Codi provat:** `90981ed7c4efa9aaaf81d587e8f1e84255a9a95c`.
Base #1316 `a146a0fd41ff3ed045c5c42c1a7737bf9c669401`;
main `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`.
Checkout propietari real, sense superposicions de branques. Les revisions
documentals/evidències posteriors no canvien el codi provat.

- [Resultats de les 29 suites i ordres/runners](results.json).
- [Procedència individual, blobs, SHA256, fronts i arbres protegits](source-manifest.json).
- [Sintaxi dels onze PHP canviats i dos JS/Node](lint.json).
- [Sintaxi de les quinze dependències compartides](dependency-lint.json).
- [Càrrega de les definicions de classes canòniques](dependency-load.json).
- [Inspector SIF: 933 PHP, zero absències/errors de sintaxi](inspector.json).
- [Recorregut, regles, contractes i límits](../../../04-casos-us/UC-076/05-consumidor-intranet-2026-10-26.md).
- [Comprovació dels enllaços Markdown nous](document-links.json).
- [Reconsulta estàtica del front comú #1333 després del seu avanç concurrent](external-front-review.json).
- [Comprovacions del diff i invariància del codi provat](static-checks.json).

## Proves executades

| Resultat | Perímetre |
| --- | --- |
| **PASS 38** | `intranet/tests/test-uc076-subsanation-workflow.php`: consumidor real → serveis UC-074/076 i únic executor SIF → SQLite en memòria. Preview, confirmació, traspàs a executor distint amb factura/motiu/justificació/actor aprovats, pèrdua de resposta després de commit, replay amb claus idèntiques, recuperació només lectura, injeccions/denegacions, remissió/rebuig/revisió, sessió concurrent i identitat. |
| **PASS 19** | `test-uc076-subsanation-access.php`: user/menu doubles amb helpers reals d'autorització, mateix origen i CSRF. Rols de l'usuari autenticat preservats davant d'un perfil legacy diferent; scopes separats, causes/configuració, lectura/edició i token per propòsit. |
| **PASS 7** | `test-uc076-session-durability.php`: sessions PHP reals de fitxer i transport real, callback remot sintètic. Estat UNKNOWN físicament desat abans d'HTTP, lock alliberat, rebind, ACK perdut, càrrega posterior i canvi de login. |
| **PASS 4** | `test-uc076-entrypoint-gates.php`: entrypoints reals en subprocessos PHP amb flag OFF, 503/405 abans de sessió/client/token. |
| **PASS 11** | `test-uc076-subsanation-browser.cjs`: mòdul JS real amb DOM/fetch doubles; confirmació, doble clic, recuperació sense reintent automàtic, contingut com a text, evidència aprovada d'un altre actor i SENT separat de REJECTED. |
| **PASS 24 suites de regressió** | 22 casos SQL de backend UC-076, 32 comprovacions UC-076 prèvies, 7 runners UC-074, 5 UC-075, 5 de dependències compartides, 4 PHP d'Intranet UC-075 i el seu runner Node. Tots reexecutats al codi indicat; els casos i recomptes particulars són als logs. |

Les cinc suites noves sumen **79 comprovacions PASS / 0 FAIL**;
**29/29 runners PASS** incloent les 24 regressions. No es compten els lints
o l'inspector com a casos funcionals, ni s'atribueixen els PASS a main.

PHP **8.4.27**, imatge Docker
`sha256:8edcd39082e743ffa52e0c44b33d878e7ece2f522f3e839e00e0cd411ac070a6`;
Node **v24.19.0**. Contenidors amb `--network none` i repositori muntat read-only.
Sessions temporals exclusivament dins del contenidor, eliminades pels tests.
La fixture SQL no carrega migracions ni `TestDatabase::fresh`; SQLite omet
`FOR UPDATE` i simula els locks nominals, de manera que no prova locks MySQL.

## Reproducció

Des de l'arrel, amb PHP8, DOM/XML i PDO SQLite, executar els paths de `results.json`.
Per a les cinc suites noves:

```sh
php intranet/tests/test-uc076-subsanation-workflow.php
php intranet/tests/test-uc076-subsanation-access.php
php intranet/tests/test-uc076-session-durability.php
php intranet/tests/test-uc076-entrypoint-gates.php
node intranet/tests/test-uc076-subsanation-browser.cjs
```

La invocació PHP emprada és `docker run --rm --network none --mount
type=bind,src=<checkout>,dst=/repo,readonly -w /repo verifactu-php:8.4 php <runner>`.
Per a sintaxi, `php -l <fitxer>` / `node --check <fitxer>`.
Inspector: `php sif/scripts/inspect-sif-code-release.php <checkout>/sif`.
Els logs homònims de cada runner són versionats al mateix directori.
Es conserven literals, inclosos els espais finals dels noms de proves d'ID
no canònics (`NIF `). La comprovació de whitespace del diff s'aplica al codi i
documentació, excloent aquests logs crus; no s'han normalitzat les proves.

## Revisió estàtica i límits

El manifest fixa els tretze fitxers nous de runtime/tests, la projecció de lectura
adaptada de `FiscalSubsanationWorkflow.php`, quinze dependències reutilitzades i
els arbres protegits. Són idèntics a la base `original/`, `codi-drive/`, tot
`sif/database/`, tot `sif/config/`, el workspace UC-075 i el client compartit.
L'únic delta de `sif/src/` és el `approved_review` de lectura al workflow UC-076.
Cap font runtime absent a l'inspector; aquest només cobreix el seu perímetre
de fonts declarades i sintaxi, no l'entorn ni tots els mètodes de monòlits.
La càrrega de dependències verifica les classes reals sense constructors,
bootstrap de sessió, configuració o connexions. No acredita un login real.

**NO EXECUTAT / AJORNAT:** hosting, sessió/RBAC real, HTTP/HMAC/TLS entre
servidors, MySQL8/concurrència, navegador real, AEAT TEST, PDF/QR/SMTP i gate
global #1309, d'acord amb l'encàrrec. Mermaid només revisat textualment, sense
renderització. GitHub Actions no és la font d'aquests PASS; no s'atribueix
validació CI, desplegament o entorn a aquests resultats.

**Pendents de codi** separats: entrada des de pantalla comuna del seu front,
actualització de la candidata #1332 i consolidació del bootstrap compartit per
PRE/PROD (ara DEV/TEST). Causes, rols reals, configuració i validació fiscal
continuen pendents; tots els flags efectius romanen intactes. La UC no es
declara acabada per l'existència d'aquesta evidència.
