# UC-112/50 · Estat triestat del runner offline — 18/10/2026

> **Reconciliació amb main actual, 18/10/2026:** la PR #1096 incorpora selectivament aquests canvis sobre `main@2e896a69ed75921cf65d157b1264f8590341eec5` en lloc de la base anterior `ad46034fa540eb50013149d2db46b833623e7eac`. Hi ha **37 commits / 34 paths de main** (principalment documents i custòdia UC-078), **0 solapaments** amb els 32 paths d'aquesta candidata. El manifest PAY `sif/config/pay-domain-deployment.json@97af56ef41c3b03c002fc9d0aed8d137c8bb585b` afegeix **`src/Service/DocumentDownloadId.php`** (964 SIF en lloc de 963), conserva 124 WEB / 676 WEB-runtime i no elimina cap path declarat anteriorment; es preserva íntegre des de main. Els dos PHP CURS i les proves de #1096 conserven blobs exactes; cap merge a main. **SUPERADA PER aquest tall només la baseline històrica d'aquest document.** No s'han repetit els subprocessos PHP ni les proves de banc/entorn.

**Abast:** exclusivament el runner manual `sif/tests/run-uc112-selective-offline.php` de la PR propietària [#1096](https://github.com/orgmeriemprismacat-del/verifactu/pull/1096); base exacta del canvi `2ea08e22b7a5078143f9756b106f18fd21846c1e`, blob anterior `ffe8f08314f1df65bfeb3d306b77a2bfcb78fe41`. **No altera serveis de pagament, fiscalitat, decisions funcionals, dades o entorns.**

## Defecte observat i correcció

Abans, la lògica final `exit($failed === 0 && $skipped === 0 && $passed === count($checks) ? 0 : 1)` retornava **1** tant per un error reproduït com per un fitxer absent del checkout. Això feia impossible diferenciar una regressió de PHP d'una verificació no executada. No és una fallada funcional provada al servei.

Ara `uc112OfflineExitStatus()` dona `0` només amb tots els subprocessos executats i PASS; `1` si n'hi ha algun amb resultat FAIL real, fins i tot si també n'hi ha d'absents; `2` si hi ha comprovacions no executades o el recompte és incomplet, sense FAIL funcional. També denega el conjunt buit. El mode `--self-test-status` funciona sense fitxers del repositori addicionals ni accessos externs i exercita els sis casos.

## Evidència real i límits

- **PHP CLI 8.4.24 local:** reproducció de la funció exacta aïllada, **6/6 PASS** i lint PASS. Aquesta execució valida **només la classificació de codis**, no tot el runner.
- **Node/V8 font:** proves estàtiques anteriors de #1096, amb evidència dels SHA respectius; no es reutilitzen com a nova execució.
- **NO EXECUTAT en aquest lot:** el runner sencer sobre checkout privat, els 34 subprocessos originals, tests PHP de classes completes, MySQL8/concurrència, Redsys/HMAC/banc, CHARGE, AEAT/PDF/SMTP, DEV/PRE/PROD, paquet físic i E2E. GitHub Actions no és un gate funcional quan els jobs tenen `steps=[]`.
- **UC-115 PAUSADA.** Cap merge, FTP, migració, flag, secret, transacció econòmica o desplegament.

Criteri de verificació posterior: executar `php sif/tests/run-uc112-selective-offline.php --self-test-status` des del checkout íntegre per comprovar exactament els 6 estats, i després `php sif/tests/run-uc112-selective-offline.php` per als subprocessos reals. No interpretar `exit 2` com a PASS ni com a regressió funcional.
