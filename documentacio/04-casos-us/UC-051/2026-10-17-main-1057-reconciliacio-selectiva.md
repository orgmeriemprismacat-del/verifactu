# UC-051 · Reconciliació selectiva amb main després de #1057

**Data:** 17/10/2026. **Abast:** receptor de callbacks signats, quarantena/replay, entrada genèrica d'intents, proves pròpies i dependències immediates. **Main contrastat:** `489c2bcff4a1dae1b95c369c171e817f199a1142`. **PR propietària:** [#968](https://github.com/orgmeriemprismacat-del/verifactu/pull/968). **No és una autorització de merge, release ni deploy.**

## Canvi efectivament integrat per un altre front

La [PR #1057](https://github.com/orgmeriemprismacat-del/verifactu/pull/1057) està **MERGED** i ha promocionat a main tres fitxers provinents de #968, comprovats **byte a byte per blob Git**:
- `sif/public/api/redsys/intents/create.php` — main = PR #968 `1b64fdab5f1cc029dc0626d135e8c196148c97c2`.
- `sif/src/Service/RedsysGenericIntentSourceGuard.php` — main = PR #968 `5094e460c066267700684370f57664d29baa756e`.
- `sif/tests/run-uc051-generic-intent-source-no-db.php` — main = PR #968 `50d794a2c8d746849ffdba312e51391f107713e3`.

Aquests fitxers han canviat d'estat **PENDENT DE PROMOCIÓ → JA CONSOLIDAT A MAIN**. No s'han de copiar, reobrir com a absents ni atribuir exclusivament a una PR no fusionada. El contracte genèric revalidat és: bloqueig per CURS/USOC_ALUMNE/GRUP/REGAL; només PACK amb preflight especialitzat i WITHDRAWN_COURSE_DEBT sota el seu gate. Aquest contracte no canvia cap criteri fiscal.

## Frontera pròpia encara no a main

`sif/public/api/redsys/callback.php`, `sif/src/Service/RedsysSignedCallbackReviewService.php`, els tests de recuperació/HTTP i el dossier present continuen **EN BRANCA #968**, no a main. La base ja integrada conserva MAC, journal signat, intenció/notifications, lock `DS_ORDER`, cua i worker; la candidata reforça la resposta de 5xx, bloqueja formes POST no textuals i separa el commit de REVIEW de la incidència, amb reintents segurs.

La primera autorització tardana crea `REDSYS_CALLBACK_LATE_AUTHORIZED`. Un replay idèntic només pot reutilitzar-la quan `DS_ORDER`, payload hash, notificació signada VALIDATED/REVIEW i la identitat de la incidència són coherents; l'error no pot liquidar automàticament. Un incident signat ja existent conserva estat, motiu i accions. Si es detecta contradicció d'identitat, s'atura per conciliació.

## Bloqueig de release reduït, però encara present

El manifest real `sif/config/pay-domain-deployment.json` de main té blob `2b5ebe6a6fb9496efa2a26e19d610f451a74eb59`, **900 `sifFiles` sense duplicats**. Ja declara `public/api/redsys/callback.php`, `public/api/redsys/intents/create.php` i `src/Service/RedsysGenericIntentSourceGuard.php`; **continua sense** `src/Service/RedsysSignedCallbackReviewService.php`.

**SUPERADA PARCIALMENT** la fotografia anterior de dues dependències absents (manifest de 891 entries, blob `ed6511e...`). La dependència pendent es comunica al front propietari [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), que modifica aquest manifest. No editar-lo en competència ni substituir les 900 rutes de main per la llista antiga de la seva branca. `sif/tests/run-uc051-release-manifest-contract.php` exigeix la presència de les quatre rutes, per tant ha de continuar **FAIL/NO-GO** fins que la release inclogui el servei de revisió. No s'ha executat un build complet.

## Proves, categories i estat

**Revisió estàtica nova:** exactitud dels tres blobs coincidents amb main (PASS), estats MERGED/OPEN de les PR consultades, inspecció del manifest (una omissió confirmada). Les proves offline **95 assercions PASS** (sis runners, PHP 8.4.24, blobs exactes) corresponen al tall previ documentat a [evidència d'errors i recuperació](evidencia-errors-intent-2026-10-17.json); **no** es converteixen en una nova execució del checkout després del merge parcial. El runner agregat complet de 8 subprocessos, CI executable, MySQL i les proves d'HTTP/Redsys/banc/múltiples ordres/consumer/PDF/AEAT/SMTP **NO EXECUTATS en aquesta revisió**. Les proves destructives ajornades romanen ajornades.

**Classificació actual:**
- **JA CONSOLIDAT:** endpoint d'intents genèrics, guard de fonts i test de guard (#1057), validador signatura, journal i serveis compartits de main.
- **PENDENT DE PROMOCIÓ:** endpoint callback de #968, nou servei de revisió, runners i documentació específica no integrada.
- **ADAPTAT / NO PROMOCIONAR:** consumidor WEB de curs i callback `web/realitzaPagamentAutomatic.php`, adaptats però amb cutover legacy dependent de configuració, no copiar de `codi-drive/` o `original/`.
- **PENDENT D'UN ALTRE FRONT:** una entrada de manifest PAY de `RedsysSignedCallbackReviewService.php`, #976.
- **PENDENT D'ENTORN:** MySQL 8 amb test aïllat, signatura real, HTTP, Redsys sandbox, dos `DS_ORDER`, doble worker, conciliació, fraccions, factura prèvia, projeccions, documents/outbox i AEAT.

**DOCUMENTAT / IMPLEMENTAT:** tres fitxers integrats i resta de receptor en #968. **PROVAT:** només el perímetre offline exactament atribuït a l'execució anterior. **VERIFICAT D'ENTORN / DESPLEGAT:** NO. **NO-GO** fins a manifest, integració autoritzada i proves segregades. Sense merges a main, FTP, SQL, flags, dades reals o activacions.
