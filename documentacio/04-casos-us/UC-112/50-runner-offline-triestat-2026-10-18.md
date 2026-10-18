# UC-112/50 · Estat triestat del runner offline — 18/10/2026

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
