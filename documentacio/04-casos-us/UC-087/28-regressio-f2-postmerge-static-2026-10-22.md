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


## Addenda de reconciliació i autoproves (24/10/2026)

**SUPERADA PARCIALMENT quant al comptador de regressions:** els **18 invariants / 21 mutants** del tall 22/10 continuen sent evidència històrica de #1225, però la revisió del guard F2 sobre `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74` ha incorporat **un invariant i un mutant nous** sense cap canvi al PHP executable.

El test ja verificava la presència i l'ordre de `FiscalTextXmlGuard::hasMeaningfulXmlCharacters($billing['name'])` i `assertAeatRecipientNameLength($billing['name'])`. Faltava detectar un bypass que desactivés la condició `if (array_key_exists('name', $billing)) {` deixant els dos guards textualment intactes. Ara `run-uc087-postmerge-contract-static.cjs@63a8d45b31216cf5e4abd66c8bbc760c707b2ff1` exigeix aquesta condició dins de la branca F2 delimitada; `run-uc087-postmerge-contract-selftest.cjs@091a6741f17e03e56c97667d392726af454c00d8` comprova amb el mutant `if (false && array_key_exists('name', $billing)) {` que la regressió és detectada.

**PASS nou V8 aïllat:** **19/19 invariants** i **23/23 comprovacions de l'autoprova** (1 baseline + **22 mutants negatius**); dos JS exactes sobre 18 fitxers PHP reals del commit fixat de GitHub amb `fs/path/assert/vm` simulats en memòria. Cap runner PHP ni Node CLI natiu executat. [Evidència i SHAs](../../05-proves-i-evidencies/UC-087/2026-10-24-f2-name-conditional-postmerge-v8.json).

**NO EXECUTAT / AJORNAT EXPRESSAMENT:** proves natives en checkout complet, MySQL 8, concurrència, HTTP/CSRF/HMAC, Redsys, XML/XSD/AEAT, PDF/QR físic, SMTP i DEV/PRE (#1150). El canvi és només dels tests i de la seva documentació; el runtime F2 `FiscalSnapshotFactory.php@28fd61aab304e9d01e9e3276759ccc0abaf6da0d` és immutable en aquest front. `SIF_UC087_IDOTRO_ISSUANCE_ENABLED` segueix OFF, no es toquen secrets, flags, DDL, FTP o desplegaments i no s'autoritza el merge a `main`.


## Integració de la regressió i ordre de validació ajornada (24/10/2026)

**Revisió sobre #1225@a371a1f541f1bcdcc89531048be9ac43cd21af6a i main@62755589d449ea8ba2ce49a43f37bf2987e4bd74.** Les dues comprovacions postmerge (`sif/tests/run-uc087-postmerge-contract-static.cjs` i `run-uc087-postmerge-contract-selftest.cjs`) són scripts manuals documentats als seus propis encapçalaments. El workflow existent `.github/workflows/uc087-uc128-webpay-capture-no-db.yml@fe7259bfe6ed23b293d4e00761372ebef5476749` comprova el WEB/PAY de CURS, GRUP i REGAL però **no inclou aquests dos fitxers ni els invoca**; per tant, la mera existència o un resultat verd d'aquell workflow no acredita els 19 invariants ni les 22 mutacions d'aquest lot. No s'ha afegit cap disparador automàtic ni executat CI per respectar l'ajornament expressament establert a [#1150](https://github.com/orgmeriemprismacat-del/verifactu/issues/1150).

**Quan s'autoritzi explícitament la fase de proves natives, en un checkout complet del SHA candidat**, registrar versió de Node/PHP, commit, hash dels fitxers, sortida i codi d'exit. Ordre proposat, sense secrets ni bases de dades:

```bash
node --check sif/tests/run-uc087-postmerge-contract-static.cjs
node --check sif/tests/run-uc087-postmerge-contract-selftest.cjs
node sif/tests/run-uc087-postmerge-contract-static.cjs
node sif/tests/run-uc087-postmerge-contract-selftest.cjs
php -l sif/src/Aeat/FiscalSnapshotFactory.php
php -l sif/tests/run-uc087-f2-prebuilt-xml-no-db.php
php sif/tests/run-uc087-f2-prebuilt-xml-no-db.php
php sif/tests/run-uc087-issuance-boundaries-no-db.php
```

El runner `sif/tests/run-uc087-f2-prebuilt-xml-no-db.php@af418d8900ec81a4167a3142ccca8fc6c4f9139b` conté negatives XML/Unicode i un PDO tripwire, i les positives F2 sense destinatari o amb 120 caràcters; això és una **inspecció de cobertura del fitxer**, no un PASS PHP executat. La suite `run-uc087-issuance-boundaries-no-db.php` aporta les fronteres d'emissió, també **NO EXECUTADA**. L'execució nativa futura no substitueix les verificacions de MySQL 8, HTTP/HMAC, Redsys, PDF, AEAT o entorn, que continuen separades.

**Criteri per donar aquesta PR de tests com a candidata de merge (sense concedir-lo):** dif exclusiu de tests/dossier/evidències, `behind=0`, cap regressió al guard fiscal real, fonts WEB/SIF pures conservades, resultats V8 amb limitació documentada i revisió humana abans del merge. No equiparar `mergeable=true` amb test natiu executat, GO fiscal o autorització de desplegament. L'issue #1150 continua sent l'única traça de les comprovacions postpujada pendents.


## Reforç del guard del tipus `billing` F2 · 24/10/2026

**Defecte de cobertura reproduït, no de PHP productiu:** una mutació sintètica de `FiscalSnapshotFactory.php@28fd61aab304e9d01e9e3276759ccc0abaf6da0d` substituïa `!is_array($payload['billing'])` per `is_array($payload['billing'])` dins del bloc F2 i l'anterior contracte **19/19 PASS** no la detectava. Això podria ometre el rebuig d'un `billing` informat amb tipus invàlid, o rebutjar arrays correctes. El guard real de `main` continua correcte i no es modifica.

**Correcció només de tests:** el nou invariant exigeix la condició `array_key_exists('billing', $payload)`, `&& !is_array($payload['billing'])` i la seva excepció fiscal abans d'accedir al nom, dins de `simplifiedF2`. El mutant negatiu inverteix el predicat, i ha de fer fallar el contracte amb diagnòstic del guard de tipus. Els controls anteriors de nom, XML, límit Unicode i condició de nom informat romanen.

**Evidència V8 nova sobre fonts de GitHub:** **20/20 PASS** al contracte estàtic; **24/24 PASS** a l'autoprova (baseline + **23 mutants**). Els scripts exactes del nou blob `e2b17bbd450f630f6964d54abe4a30adf47386ed` / `98307a77c54df70fc5da8d48ac7b990669d48032` s'han executat sota V8 aïllat amb dobles només en memòria de `fs/path/assert/vm` i 18 fonts PHP exactes de `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`. El mateix mutant s'ha comprovat directament: abans no detectat, després interceptat. [Evidència](../../05-proves-i-evidencies/UC-087/2026-10-24-f2-billing-type-postmerge-v8.json).

**SUPERADA PARCIALMENT:** els comptadors històrics del 22/10 (18/18, 22/22) i del primer tall del 24/10 (19/19, 23/23) no s'esborren; el nou tall conserva tota la cobertura anterior i n'afegeix una. Les proves Node CLI i PHP natives, MySQL, HTTP, Redsys, AEAT/XSD, PDF i DEV/PRE continuen **NO EXECUTADES / AJORNADES EXPRESSAMENT** segons #1150. Cap merge, desplegament, FTP, DDL, flags, secrets o canvi fiscal.
