# UC-049 · Enviar factura, document o avís per correu

**Estat del 27/10/2026: DESENVOLUPAMENT COMPLET del perímetre UC049 de la [PR #1188](https://github.com/orgmeriemprismacat-del/verifactu/pull/1188)**: circuit manual de factura al contacte fiscal confirmat, interfície Intranet, previsualització, enviament, consulta, cancel·lació i variant QA de DEV, sobre la cua i el worker UC058 existents. **Integració a main autoritzada expressament** per [DEC-UC049-INTEGRACIO-MAIN-2026-10-27-01](../../../00-control/01-governanca/DEC-UC049-INTEGRACIO-MAIN-2026-10-27-01.md); el resultat i SHA de fusió es registren a la PR. Les proves natives del tall són correctes; el hosting i l’SMTP real continuen pendents de [validació postpujada #1378](https://github.com/orgmeriemprismacat-del/verifactu/issues/1378).

[Dossier vigent: implementació, política, contractes i proves](28-enviament-fiscal-confirmat-i-ui-2026-10-27.md).

Branca reconciliada amb `main@5e5a7f90c21bed9f7ed574969fbda4fc57389e81` després de UC080/#1377, conservant-ne els canvis i les mateixes fonts UC049 verificades. La indicació anterior «sense merge» queda superada per l’autorització de fusió actual; no es confon aquesta integració amb desplegament.

## Comportament implementat

- **Enviar factura per correu:** l’operador revisa la plantilla i ordena enviar el PDF immutable amb QR al contacte fiscal confirmat de la factura. El navegador no tria ni modifica l’adreça.
- **Permisos:** sessió, edició de factures, origen i CSRF a Intranet; HMAC, lectura FULL i permisos existents d’escriptura de factures per enviar/cancel·lar al SIF. Un auditor de només lectura no pot ordenar el correu.
- **Comprovació abans de l’enviament:** factura emesa, ALTA immutable, confirmació UC069 vinculada a la factura, dades fiscals coherents i PDF custodiat amb hash correcte. El worker revalida el contacte i el document abans i després del claim.
- **Recuperació:** mateixa comanda UUIDv4 davant doble clic, recàrrega o timeout; consulta vinculada a actor i scope; `SENT` només amb acceptació SMTP persistent coherent. La cancel·lació només afecta ordres encara no intentades. La idempotència és per comanda; les ordres independents de pestanyes diferents no queden globalment excloses.
- **DEV:** els dos recorreguts redirigeixen exclusivament a la bústia QA privada. TEST no fa SMTP. PRE/PROD conserven els controls d’activació UC058.
- **Paquet:** manifest PAY actualitzat i inventari additiu Intranet. Pin UC001 alineat amb el JS canònic ja integrat, mantenint les aprovacions de release independents.

## Política ja existent i correcció de l’històric

La interpretació que bloquejava tots els enviaments fins a decidir una política universal nova, recollida a [#1374](https://github.com/orgmeriemprismacat-del/verifactu/issues/1374), queda **SUPERADA PER la reconciliació del dossier 28**. El [dossier 08, §§2 i 5.4](08-reconciliacio-main-receptors-correus-2026-10-24.md), la confirmació UC069 i el format PDF+QR ja defineixen aquest recorregut. No cal tornar a aprovar genèricament cada comunicació. El lliurament a destinataris arbitraris o representants no acreditats continua fora d’abast.

Es conserven íntegrament [l’antic README](29-historic-estat-abans-circuit-fiscal-2026-10-27.md) i els dossiers 01–27 com a fotografies històriques. Els seus recomptes i estats no substitueixen el tall actual.

## Evidència executada

| Bloc | Resultat del tall |
| --- | --- |
| Lint PHP | 68/68 |
| Runners PHP | 25/25; 1.109 assertions correctes |
| Sintaxi Node | 9/9 |
| Runners Node | 7/7; 158 controls estructurals + 28 tests UI correctes |
| Total invocacions de suite | **109 PASS / 0 FAIL** |
| Inventaris, comptats separadament | PAY 30/30; Intranet 16/16 |
| Inspector desactivat | Verificació addicional correcta |

[JSON íntegre: versions, ordres, sortides, SHA i límits](../../05-proves-i-evidencies/UC-049/2026-10-27-scoped-mail-native.json). PHP 8.3.6 i Node 24.22.1, sense servidor SQL, HTTP o SMTP. Invocacions natives equivalents al runner `--strict` llançades amb Python per una limitació `spawnSync EPERM` del sandbox. El DOM és simulat; no s’ha executat Chromium ni HMAC criptogràfic d’extrem a extrem. No es declara CI verda per aquestes proves locals.

## Dependències i desplegament

El circuit manual de factura queda implementat i provat en l’abast anterior. Els altres avisos comercials mantenen els productors canònics CURS/PACK/REGAL/GRUP i reclamacions; UC058 és propietària del transport. La conciliació econòmica GRUP continua a UC016/[#1017](https://github.com/orgmeriemprismacat-del/verifactu/pull/1017), encara oberta. Aquest increment del ledger no és una dependència executable del recorregut manual UC049 i no en bloqueja la fusió; no es presenta #1017 com a integrada.

La [issue #1378](https://github.com/orgmeriemprismacat-del/verifactu/issues/1378) recull MySQL, permisos/sessió/HMAC reals, concurrència, navegador, QA SMTP i hosting. La fusió de codi no modifica flags, executa migracions ni desplega. **DESENVOLUPAMENT COMPLET i PROVAT LOCALMENT** són diferents de **VERIFICAT AL HOSTING i DESPLEGAT**.
