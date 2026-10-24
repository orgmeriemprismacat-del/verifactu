> **POSTMERGE VIGENT (18/10/2026):** aquesta integració de manifest **JA ÉS A `main` per [#1166](https://github.com/orgmeriemprismacat-del/verifactu/pull/1166)**, merge `59ca8400f481ed4ab81b63da7b35fc209583ff14`. Quatre fonts WEB provinents de #1160 estan declarades a `webRuntimeFiles` i inventari de preflight, amb la redundància `inc/PrismaPayUrls.php` eliminada sense perdre destinacions. L'estat «implementat en candidata / no a main» i les limitacions de promoció d'aquest dossier són **FOTOGRAFIA HISTÒRICA SUPERADA PER #1166** exclusivament quant al merge; continuen vigents **IDOtro OFF, set HTTP 503, PACK #1006, PDF #928, rectificatives #880, GRUP #976** i **NO-GO d'operació/desplegament**. Els runners complets sobre checkout, builder de release, MySQL/HTTP/Redsys/PDF/AEAT/SMTP/DEV-PRE-PROD segueixen **NO EXECUTATS / AJORNATS**, no interpretats com FAIL funcional.

# UC-087/128 · Promoció selectiva del manifest WEB/PAY de #976 després de #1160

> **Estat d'aquest lot: IMPLEMENTAT EN CANDIDATA; NO ÉS DESPLEGAMENT NI AUTORITZACIÓ FISCAL.** Aquesta integració fa la promoció dels manifests i tests de release de #976 sobre el `main` que ja conté el codi de confirmació WEB/PAY de #1160. Les suites PHP, la construcció de paquet complet i els entorns segueixen NO EXECUTATS / AJORNATS. **IDOtro OFF, 7 HTTP 503 UC069 preservats.**

## 1. SHAs, origen i límits

- **Base canònica de la candidata:** `main@f35fe72b16ed4fea7f6a94cd91a01baf1e0a17bc`, merge de [#1160](https://github.com/orgmeriemprismacat-del/verifactu/pull/1160). Aquest commit incorpora WEB CURS/GRUP/REGAL i `CourseBillingConfirmationPolicy` SIF, però no PACK.
- **Propietari de manifests:** [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), HEAD tallat `dccf72a22f47656f342384758ddada3a14ac3b3a`. No fer merge de #976 en bloc: té 139 fitxers i altres dependències GRUP/UC-112 fora del perímetre de UC087.
- **Fonts exactes promogudes des de #976:**
  - `sif/config/pay-domain-deployment.json@cb9ebd762c54d9fe8ab5ed67f104870d9acdeff7`, comparat amb main anterior `2baaa37e0c4ff285035df63fb8f01d74091ce966`.
  - `sif/config/pay-web-dependencies.json@5608278ddc9cc0b39d67be86f887cbb6cb1227d6`, comparat amb main anterior `7ef852d19c981e2e16c3818de5559513c7fc1fb7`.
  - `sif/tests/run-uc087-webpay-manifest-contract-no-db.cjs@eb8590352ca7224da880b01dbbb84968880a758a`.
  - `sif/tests/run-pay-main-manifest-parity-no-db.cjs@946108d236552a13fc6d798a761ee218e1963ca6`.
- Workflow focalitzat `.github/workflows/uc087-pay-manifest-composition-offline.yml` creat en aquesta candidata; executa lint Node, proves sintètiques, tancament real de les quatre fonts WEB i comparació no destructiva amb `origin/main`. No executa SQL, PHP d'aplicació, banca ni desplegament.
- Decisions `DEC-UC087-DADES-FACTURACIO-2026-10-16-01` i `DEC-UC128-MINIM-2026-10-16-01` **no es modifiquen**: classificació estrangera/IDOtro, NIF censal, tipus 07, CP no-ES i fiscalitat multireceptor continuen pendents.

## 2. Quatre dependències del formulari fiscal, amb destí únic

```text
web/inc/FiscalRecipientIdentification.php
web/inc/uc087/AeatRecipientCountryCatalog.php
web/inc/uc087/FiscalRecipientIdentificationBoundary.php
web/inc/uc087/SifException.php
```

Aquests quatre fitxers són ara **al main per #1160**. La còpia revisada del manifest els declara sense duplicitats a `webRuntimeFiles` i l'inventari `pay-web-dependencies.json`. El builder `sif/scripts/build-pay-dev-overlay.cjs` copia cada `webRuntimeFiles` tant a `pay-dev/htdocs/private/checkout-release/` com a `web-dev/htdocs/`. **No** han d'entrar simultàniament a `webFiles`: això provocaria `Duplicate release destination`.

Ja existia una col·lisió `inc/PrismaPayUrls.php` a les dues llistes; la font es conserva a `webFiles`, que genera els mateixos dos destins, i se'n retira només la declaració redundant de `webRuntimeFiles`. La paritat de la branca #976 permet aquesta eliminació **únicament si el mateix path era a les dues llistes de main i continua present a `webFiles`**. No s'afluixen els controls de SIF i fonts WEB realment absents.

| Grup | Abans | Ara |
| --- | ---: | ---: |
| `sifFiles` | 963 | 963 |
| `webFiles` | 124 | 124 |
| `webRuntimeFiles` | 673 | 676 |
| Inventari PAY `pay-web-dependencies.json` | 72 | 76 |
| Destins WEB repetits entre grups | 1 | 0 |

## 3. Validació i recuperació

- Proves històriques del propietari #976: runner de contracte amb **8/8 PASS sintètics Node v22.16.0** sobre blob Git exactament `eb8590352...`; són proves de fixtures, no de paquet complet ni d'aplicació PHP. La revisió estàtica de #976 va acreditar 17/17 invariants de les fonts i declaracions.
- En aquesta candidata, **s'ha comprovat per blobs Git** que els quatre manifests/tests importats són idèntics als de #976, que main prové de #1160 i que l'únic delta dels dos JSON és la llista de 4 incorporacions i la retirada de la duplicació preservant el fitxer.
- **NO EXECUTAT en aquest lot:** builder real `--require-complete`, test de checkout complet, suites PHP/Node del sistema, MySQL, Redsys, HTTP/TLS/HMAC, PDF/QR/custòdia, XML AEAT/SMTP, DEV/PRE/PROD. El workflow del PR pot informar `failure` sense passos (`steps=[]`); això és manca d'evidència, no un defecte funcional reproduït.
- Recuperació: la verificació `--require-sources` ha de fallar si s'elimina una de les quatre fonts, el comparador de main ha de fallar si es perd un PHP/SQL SIF o una dependència WEB, i el builder ha de rebutjar destinacions duplicades. Un error de manifest **no autoritza** editar snapshots, intents, pagaments, factures o cua AEAT; cal corregir el paquet i repetir inspecció sobre el commit final.

## 4. Fora d'abast i estat global

**#976 continua propietària dels altres deltes GRUP/UC112/manifest**; aquesta candidata només promociona les dependències fiscals ja existents a main i els guards de release. #1006 controla PACK, #928 documents PDF/QR i #880 rectificatives; #856 manté multireceptor fail-closed. [Issue #1150](https://github.com/orgmeriemprismacat-del/verifactu/issues/1150) és el seguiment de verificacions d'UC087 expressament ajornades.

**No s'ha fet FTP, desplegament, migració, SQL, secrets ni activació de flags.** Promoure codi a `main` no equival a una autorització fiscal, una validació del servidor, o el GO de la UC completa.
