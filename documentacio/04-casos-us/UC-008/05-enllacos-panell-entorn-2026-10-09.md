# UC-008 — Enllaços del panell SIF vinculats a l'entorn

Data: **09/10/2026**. Origen de la troballa: comparació de `main` amb [PR #236](https://github.com/orgmeriemprismacat-del/verifactu/pull/236) i bloc intranet [PR #315](https://github.com/orgmeriemprismacat-del/verifactu/pull/315).

## Troballa real sobre main

El panell `sif/public/sif/incidencies/index.php` contenia un retorn incondicional a `https://intranet.prisma.cat/sif-verifactu.php`; `app.js` tenia tres enllaços hardcoded al mateix host, per a factura, registre AEAT i logout. Quan `pay-pre.prisma.cat` executa el panell, aquests enllaços podien creuar el límit PRE → PROD.

## Correcció acotada

1. `sif/config/sif.php`: afegeix només `panel.intranet_base_url` governat per `SIF_INTRANET_BASE_URL` i un default per entorn conegut, sense canviar `incidents.max_results`, sessions, AEAT o altres UC.
2. `sif/src/Http/IncidentIntranetUrl.php`: valida l'origen permès segons l'entorn, HTTPS, host exacte, port 443, sense path addicional, credencials, query ni fragment. Canonitza l'origen i falla tancat amb entorn desconegut o host creuat.
3. `sif/public/sif/incidencies/index.php`: construeix retorn i `data-intranet-base` des del resolutor; escapa HTML.
4. `sif/public/sif/incidencies/app.js`: factura/AEAT/logout via `intranetUrl()`, eliminant URLs literals PROD. Sense retocar la lògica de mutacions de la #236.
5. `sif/tests/Unit/IncidentIntranetUrlTest.php` + `sif/tests/run-uc008-links-unit.php`: prova d'entorns, inputs malformats, origen creuat i contracte PHP/JS sense MySQL. També serà descoberta per `sif/tests/run-tests.php` quan es restableixi la infraestructura.

## Matriu d'entorns: únic origen permès

| SIF_ENV | Origen intranet esperat |
|---|---|
| production | `https://intranet.prisma.cat` |
| preproduction | `https://intranet-pre.prisma.cat` |
| test | `https://intranet-test.prisma.cat` |
| development / dev | `https://intranet-dev.prisma.cat` |
| local, absent o no reconegut | **Sense enllaços: error fail-closed** |

`SIF_INTRANET_BASE_URL` no pot anul·lar aquesta associació. La política protegeix contra una configuració errònia que intenti enviar PRE a PROD; **no acredita per si sola** que els dominis PRE/TEST/DEV tinguin DNS, certificat o desplegament operatiu.

## Evidència de verificació local

El fitxer `sif/src/Http/IncidentIntranetUrl.php` amb Git blob SHA `e1ad160aedb86c4c1137916c9d28f69238d3b704` s'ha reconstruït en entorn CLI i el seu hash Git s'ha contrastat amb el del repo. `php -l`: syntax OK. Bateria aïllada sobre aquest **mateix blob**: **29 PASS / 0 FAIL** (origens coneguts, slash, host cross-env, URL injection, query, fragment, HTTP, ports, entorns absents, port 443). Això és una prova reproduïda del resolutor, no una prova E2E del panell.

Per reproduir al repositori amb tots els fitxers:
```bash
php sif/tests/run-uc008-links-unit.php
node --check sif/public/sif/incidencies/app.js
php -l sif/public/sif/incidencies/index.php
php -l sif/config/sif.php
```

## Bloquejos de lliurament

- `PR #315` és encara candidat de la intranet: les pàgines i els endpoints han de desplegar-se conjuntament amb la sessió i secrets de PRE.
- Cal confirmació real dels dominis, TLS, els launch signed paths, el rol de l'actor, CSRF i els deep-links sense efectes secundaris a PRE.
- **No** executar canvis fiscals, regularitzacions ni proves amb diners/factures de producció.
- Actions té una incidència d'executor (jobs completen amb `steps=null`); un estat FAIL sense passos no és prova de fallada funcional ni de PASS.
- **NO-GO de desplegament**, i PR en DRAFT fins tenir proves PHP/Node sobre tot el snapshot, CI fiable i revisió creuada de les PR d'altres UC.

Comparar novament amb `main` abans del merge: hi ha PR simultànies de diferents casos d'ús. Evitar merge massiu de #236.
