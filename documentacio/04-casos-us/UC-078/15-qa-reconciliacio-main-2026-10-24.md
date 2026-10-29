# UC-078 · Consolidació neta de les proves sobre main (24/10/2026)

**Codi funcional:** ja integrat a `main` mitjançant [#1170](https://github.com/orgmeriemprismacat-del/verifactu/pull/1170) (PDF amb QR immutable) i [#1177](https://github.com/orgmeriemprismacat-del/verifactu/pull/1177) (lector privat, metadades, job, HMAC i ID). [#1178](https://github.com/orgmeriemprismacat-del/verifactu/pull/1178) va actualitzar el contracte documental. Format aprovat: PDF amb QR fiscal integrat per al destinatari, XML només per als registres AEAT, sense factura Facturae/XML ni PNG autònom aprovats.

## Motiu del nou tall

La candidata antiga de proves [#1184](https://github.com/orgmeriemprismacat-del/verifactu/pull/1184), creada contra `main@2e896a69ed75921cf65d157b1264f8590341eec5`, havia quedat **321 commits per darrere de main** al tall de 24/10. Els seus nou fitxers canviats eren exclusivament tests, workflow i dossiers. No hi havia cap modificació de codi de producció. S'ha optat per una **nova branca neta** `test/uc078-offline-gates-main-20261024` sobre `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`, en lloc de forçar una rebase, fusionar una branca antiga o restaurar una versió obsoleta del manifest PAY.

S'han recuperat els nou **blobs Git exactes** de la branca antiga en un commit propi `0b96741921a28aadd854dc7e9593dd34d5625e1a`: dos scripts JS (preflight i mutacions), un runner PHP conjunt, un workflow i cinc documents/evidències històrics. La composició inicial consta de **1 commit ahead / 0 behind**, sense cap fitxer de `sif/src`, `sif/config`, `sif/public` o `sif/scripts` modificat. Els documents històrics conserven els SHA i límits originals; **SUPERADA PER aquesta secció** només la fotografia antiga d'integrabilitat de la branca de proves, no les decisions ni resultats que continuen acreditats.

## Contracte i proves de la branca

- `sif/tests/run-uc078-download-composed-no-db.php@17fd51bd816f9130144784a169685635b61fa33a`: validador HTTP `DocumentDownloadId` i lector privat `PrivateDocumentStore` originals, 26 casos sintètics executats al tall de 19/10.
- `sif/tests/uc078-composed-runtime-preflight.test.cjs@b2d3d33baa196d0a8cb01b0b18431d96f25c4d50`: **40 contractes** d'integritat del paquet, perímetre de confiança, 18 runners, triggers i prohibició d'operacions destructives.
- `sif/tests/uc078-composed-preflight-mutations.test.cjs@e7838d3c81ba46258184d6ccc9b7130b601ffaae`: baseline + cinc mutacions negatives, només en memòria, mai sobre els fitxers publicats.
- `.github/workflows/uc078-composed-offline.yml@c2b6104061d23ef0055aa5bc4d047e44fe83f15c`: dos jobs de només lectura (Node contractes/mutacions i 18 runners PHP no operatius). El test HTTP local està limitat a respostes 405/413 prèvies a HMAC/SQL; cap migració, `--apply`, Redsys ni enviament real.

### Evidència real d'aquest tall

[Evidència del 24/10 amb fonts, SHA i cinc controls negatius](../../05-proves-i-evidencies/UC-078/2026-10-24-preflight-40-negative-6.json).

Els dos scripts JS originals s'han executat en un **motor V8 aïllat amb `fs/path/vm` de només lectura simulats** i alimentats amb el text exacte dels blobs de GitHub de `main` i d'aquesta branca, més l'arbre Git dels fitxers existents. Resultat: **40/40 PASS al preflight sense modificar, i 6/6 PASS al test de mutacions** (baseline + cinc regressions detectades). Les mutacions proven que la desaparició del parser del manifest, un control de symlink, la prohibició de `CREATED`, un runner de backfill o la restricció `--apply` fan fallar tancat la verificació.

**No s'afirma** haver executat avui Node sobre un checkout físic complet. Els **91 PASS PHP locals** de cinc runners consten al registre del 19/10, amb les seves fonts SHA exactes, i **no s'han reexecutat en aquest tall**. La bateria de 18 runners sobre un sol checkout continua sense evidència d'execució real; els jobs Actions amb `steps=[]` no són resultats funcionals.

## Separació de proves pendents i estat final del codi

La branca no requereix afegir nous serveis ni modificar el codi de facturació. Les dependències de producció ja estan incorporades; les proves d'entorn MySQL8/locks, HTTP signat amb permisos i revocació, QR llegit **del PDF final**, mida 30–40 mm, permisos físics i SMTP/AEAT resten **NO EXECUTADES/ AJORNADES**. La prova de crash #696 és una excepció expressa i requereix entorn TEST exclusiu, no executar ara.

**DOCUMENTAT:** sí. **IMPLEMENTAT EN CODI:** UC-078 a main i QA a la branca. **PROVAT LOCALMENT:** 40 + 6 controls JS sintètics actuals; 91 PASS PHP anteriors amb SHA. **VERIFICAT EN HOSTING:** no. **DESPLEGAT:** no. **GO OPERATIU:** no.

**Cap merge, rebase forçat, FTP, migració, DDL, secrets, flag, dades operatives ni enviament AEAT/SMTP.**
