# UC-087/28 — Adaptació del test postmerge a la validació F2 real (22/10/2026)

**Base congelada:** `main@0f26c771c20e01863a66637d59e715ebeece1566` · **branca independent:** `fix/uc087-f2-postmerge-regression-20261022`. La PR #1192 està **MERGED** per `2ee5b41524ca1b3ef1ca6678fc6b6531e8ef9ddd`; no s'ha reobert ni reescrit.

## Error reproduït i causa

El runner postmerge `sif/tests/run-uc087-postmerge-contract-static.cjs@12d8df6c7d4d490f394a5fa554a6f07ce3d6cbbf` fallava a main per la cadena `assertAeatRecipientNameLength($simplifiedName)`. La promoció correcta del guard F2 de #1197 havia canviat el codi fiscal canònic a `$billing['name']`, comprovant primer `FiscalTextXmlGuard::hasMeaningfulXmlCharacters` i després el màxim AEAT de **120 caràcters Unicode**, abans de `RegistrationSnapshot::previous(PDO)`. Això és **un test estàtic desactualitzat**, no un error d'emissió fiscal acreditat. El guard F2 de main es conserva íntegre.

## Correcció selectiva publicada en aquesta branca

- `sif/tests/run-uc087-postmerge-contract-static.cjs@0bbb8b79ca00e915f89bb07e00750e1c9a899233`: inspecciona la branca F2/R5 específica de `FiscalSnapshotFactory`; exigeix el guard `$billing['name']` actual i verifica l'ordre **XML significatiu abans de longitud**. **18 invariants estàtics**; no infereix requisits postals F2.
- `sif/tests/run-uc087-postmerge-contract-selftest.cjs@8f5e629a215417a76fcb524b2a0e35a19963f573`: reorienta els mutants F2 antics al guard actiu, conserva la prova de comentaris PHP i incorpora una mutació negativa que simula la retirada del control XML. **21 mutants**, un d'ells nou. No es modifiquen classes fiscals de producció, policies bancàries, rutes, manifests ni configuracions.
- Les parelles pures WEB/SIF, `IDOtro` OFF i la política vigent `DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01` romanen intactes.

## Proves executades i límits

La fallada estàtica original es va reproduir contra el SHA fixat. Després de la correcció, s'han executat els **dos JS exactes** en un V8 aïllat amb dobles de `fs/path/assert/vm` de només lectura sobre **20 fonts exactes GitHub**: **22/22 PASS** (1 execució base de 18 invariants + 21 mutants detectats), **0 FAIL**. [Evidència JSON](../../05-proves-i-evidencies/UC-087/2026-10-22-f2-postmerge-static-regression.json).

**NO EXECUTAT / AJORNAT EXPRESSAMENT:** Node CLI natiu, PHP 8.2/8.4 en checkout complet, MySQL/locks/rollback, HTTP/HMAC/CSRF, Redsys, PDF/QR físic, XSD/AEAT, SMTP i DEV/PRE (issue #1150). Una prova textual V8 no és prova de funcionalitat fiscal. Les verificacions postpujada no s'han reactivat.

## Estat i dependències

**Aquesta branca només repara un runner de regressió d'UC-087.** F2 executable ja està a main per #1197; l'executor de fraccions PACK per receptor continua en els fronts #856 i #1006, amb peces defensives promocionades selectivament però sense GO d'activació. Un sol `CHARGE` mai no pot barrejar receptors fiscals diferents. La resta de fiscalitat internacional segueix pendent d'aprovació. **NO-GO global UC-087/088**; cap merge, FTP, DDL, secret, canvi de flags, dades reals ni desplegament.
