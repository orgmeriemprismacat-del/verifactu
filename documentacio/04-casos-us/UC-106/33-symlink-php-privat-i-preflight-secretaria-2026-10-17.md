# UC-106/33 · PHP privat per fitxer, symlinks i preflight de Secretaria

**Tall de main revisat:** `e61fb18b00840cf59219fb6d20077e73304e186c`. Normes `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`, registre `3bec19bac4effc3b2b12569475ad79b7a05c624a`, protocol `cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`; dossiers UC106/17, /29, /31, /32 i PR propietàries consultats. **Abast només UC106 i dependències directes.** Cap canvi a `original/` ni `codi-drive/`.

## Defecte tècnic i correcció de runtime

El guard existent rebutjava `PRISMA_COURSE_ACCESS_CODE_ROOT` si l'arrel privada resolia amb `realpath` dins del DocumentRoot del canal. **No feia la mateixa comprovació sobre cadascun dels PHP privats requerits**: un `inc/PrismaPayUrls.php` o altre helper podia ser un symlink individual cap a un PHP públic tot i estar allotjat sota una arrel globalment privada.

El canvi fa `realpath` sobre **cada fitxer privat** abans del primer `require_once` i denega amb 503 opac els symlinks que resolen dins del DocumentRoot executor. No canvia la validació de matrícula `VERIFIED`, IDPAG, imports, token HMAC, permís de Secretaria, circuit de correu ni cap servei de Redsys o fiscal. Els quatre fitxers són:

| Ruta canònica | Blob nou del lot |
| --- | --- |
| `intranet/enllac-pagament-curs.php` | `fc61c0e8789156b9cb7235eae79611f5a1030b6c` |
| `intranet-alumne/pagaments-cursos.php` | `77e7de4208afb2283332f4d2e4163c65b9fb2221` |
| `intranet-alumne/ajax/cursos/obtenirUrlPagament.php` | `64fff87730369ba18878f3643460ef75848f8a20` |
| `intranet-alumne/ajax/cursos/contextPagament.php` | `b63d765ce03d22e1d239ee88374001c7da02571e` |

Les fixtures natives de Secretaria i Moodle estan ampliades amb symlinks individuals apuntant a PHP públic i un fitxer sentinella de **no execució**. El `CourseCheckoutToken` continua sent només un handoff per a matrícula/IDPAG original; ni emet una factura ni acredita un cobrament.

## Preflight de Secretaria executable i sense dades

Nou `intranet/scripts/uc106-secretary-preflight.php` amb **SHA `2f2211eb9741183594966b7dec63437123aa10df`**, únicament invocable directament per CLI, amb comprovació de dependències públiques de sessió, extensions `mysqli/ctype`, entorn, arrel privada separada i quatre PHP compartits WEB físicament fora de l'arrel HTTP. No obre WEB, Moodle, SIF, banc, secrets ni usuari. Només retorna **booleans** de checks i llista d'aspectes no verificats. **És diagnòstic de codi, no un fitxer a desplegar dins del DocumentRoot; no constitueix autorització de GO.**

## Execució i límits reals

**PASS PHP 8.4.24 executat amb els blobs GitHub exactes:**
- `php -n intranet/tests/uc106-secretary-preflight-no-db.php` (blob `ef5d1abac9a6d892aee10836bf98b47dba5ff855`) → **32/32 PASS**, model pur i sortides sense secrets.
- `php -n intranet/tests/uc106-secretary-preflight-filesystem-no-db.php` (blob `5c4000bc9dc5bf914ed9a66bc2aa80c9ce9d1d0f`) → **16/16 PASS**, arbre físic temporal, ruta pública, symlink de fitxer i arrel i dependència absent.
- `php -l` dels tres PHP nous: **PASS**. Font i proves coincideixen amb `git hash-object` locals.

**PASS revisió estàtica executada en V8 dels quatre PHP de GitHub, fixtures i manifest:** **17/17**, ordre `realpath` abans del `require_once` i sintaxi del contracte CJS. **No és** execució native PHP de les quatre rutes ni Node CLI de la suite completa.

**PREPARADES, NO EXECUTADES EN AQUEST TALL:** `python3 intranet/tests/uc106_secretary_entrypoint_boundary_test.py` i `python3 intranet-alumne/tests/uc106_portal_entrypoint_boundary_test.py` sobre els nous blobs, incloses les noves negatives de symlink amb sentinella. Els resultats 116 i 152 PASS del lot anterior **no s'hereten** com a reexecució d'aquests HEADs. El workflow UC106 inclou els nous runners de preflight; si GitHub Actions reporta jobs amb `steps=[]`, no es declara CI verda.

[Evidència exacta de proves i SHA](../../05-proves-i-evidencies/UC-106/2026-10-17-private-php-targets-secretary-preflight.json).

## Dependència propietària de política de descompte

**Defecte documentat, no duplicat:** `web/inc/ExistingCoursePaymentAccess.php@6fbe049fec621fd87de5ddac582b6bf79a75b65c`, propietat compartida de [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), només denega explícitament `TIPUS_DESC=4` amb `VALID_DESC!=1`; no denega igualment tipus documentals `5/6/7/8` pendents tot i la política DEC116-04. Pot permetre emetre un **enllaç de handoff** que altres fronteres encara poden rebutjar; això no prova cobrament. Prova exigible: quatre tipus × estats `0/2/null/buit` → denegació 409 abans d'emetre token, amb `VALID_DESC=1` superant només aquell control. **S'ha notificat a la mateixa PR #976 i a #996**, propietària del guard WEB/SIF, amb dependències #1060/#978. Cap implementació competidora.

## Estat per UC

`DEC-UC106-2026-10-16-01` i `RAT-UC106-TRES-VIES-2026-10-16-01`: **ACORDADES** (matrícula/IDPAG persistents i correu/Secretaria/Moodle). La correspondència històrica Moodle username↔WEB.USUARI ja existia a l'original, però `PROP-UC106-IDENTITAT-2026-10-17-01` continua **PENDENT** per a l'acreditació individual `VERIFIED`, actor, prova privada i revocació. No reintroduir el token CBC ni fer backfill per DNI.

**IMPLEMENTAT:** quatre guards de fitxer i preflight en aquest lot. **PROVAT:** 48 PASS PHP pur/filesystem, 17 PASS V8 estàtics. **NO EXECUTAT:** quatre rutes PHP actualitzades en subprocessos natius, Node CLI complet, host/Moodle/WEB MySQL, DDL/grants/dades `VERIFIED`, SMTP/Redsys/SIF/AEAT/E2E. **DESPLEGAT:** NO. Cap FTP, migració, flag, dades reals o secret. **UC106 global PARCIAL / NO-GO operatiu.**

## UC-106/33b · Revalidació dels quatre PHP i conciliació del main (17/10/2026)

**Talls efectivament revisats:** `main@2257d198e81bf408697a80a2d7fa8530ca269153`, branca candidata anterior `a1455d42909256e93831ae74b171922b570b570e`. Entre `main@e61fb18b00840cf59219fb6d20077e73304e186c` i el main més recent s'han integrat **174 commits i 254 paths**; l'únic path comú d'aquest lot era `intranet/README.md`. **Conciliat conservant exactament la nota UC-116 recent**, sense restaurar ni trepitjar el contingut de l'altre front. Els quatre PHP runtime no tenen col·lisió directa amb els paths nous de main.

**Proves natives addicionals REALMENT EXECUTADES sobre la mateixa candidata:**
`python3 intranet/tests/uc106_private_symlink_runtime_test.py` (blob `d74bf0d596073559302055f0bc60849ed4244cac`) → **36/36 PASS**, PHP 8.4.24 amb els quatre PHP reals, comprovats per SHA i executats en subprocessos; cada ruta rep un PHP privat que resol a un symlink dins del seu DocumentRoot i una sentinella que ha de romandre absent. GET → 503 neutre sense executar el fitxer públic i POST → 405 abans d'incloure cap bridge. `php -l` dels **quatre PHP nous** → PASS. Aquestes **36 proves s'afegeixen a les 48 del preflight = 84 PASS natius de l'abast concret, 0 FAIL**. Les 17 comprovacions estructurals V8 continuen separades, 17/17 PASS i no compten com PHP native. [Registre JSON actualitzat](../../05-proves-i-evidencies/UC-106/2026-10-17-private-php-targets-secretary-preflight.json).

**SUPERADA PARCIALMENT PER UC-106/33b** la fotografia de l'apartat anterior «quatre rutes PHP no executades»: ara **sí s'han executat les quatre rutes en l'escenari concret del symlink públic i mètodes GET/POST**. Això **no** reexecuta les dues suites històriques completes `uc106_secretary_entrypoint_boundary_test.py` (116 checks previs) i `uc106_portal_entrypoint_boundary_test.py` (152 previs), ara ampliades amb sentinelles, ni equival a suite Node completa, Moodle/MySQL/HTTP o proves d'entorn. No s'hereten els PASS antics en la nova versió. El workflow nou incorpora la prova de 36 i els dos preflights; CI continuaria NO ACREDITADA si els jobs d'Actions tenen `steps=[]`.

**Dependències que poden haver avançat a main:** el registre canònic reflecteix integració parcial d'UC-020c/d mitjançant #1097 reutilitzant deltes de #978. Per tant **no** es pot tractar tot #978 com a funcionalitat absent de main ni fusionar-lo en bloc; #996 i #976 continuen obertes i propietàries dels seus controls comercials. La proposta d'acreditació individual `PROP-UC106-IDENTITAT-2026-10-17-01` roman **PROPOSADA/PENDENT** en el registre canònic recent, sense permís per fer backfill `VERIFIED`. Es mantenen decisió de matrícula persistent i ratificació de les tres vies.

**Resultat:** quatre guards PHP i preflight preparats per consolidar amb proves locals concretes **84 PASS / 0 FAIL**, sense assumir CI verda, verificació física ni desplegament. El cas d'ús global continua **PARCIAL / NO-GO operatiu** fins a dades/entorn/decisió i dependències compartides.

## UC-106/33c · Verificació postmerge de la consolidació (17/10/2026)

**Main final comprovat:** `d5ebdc7d5f488fa60d816cbabbca93e0ca8a0946` (PR [#1124](https://github.com/orgmeriemprismacat-del/verifactu/pull/1124), MERGED). La PR s'ha compost com un sol commit de 18 fitxers sobre el main recent (174 commits d'altres fronts), preservant íntegrament la nota actual d'UC116 a `intranet/README.md`. Els quatre PHP i les proves de preflight mantenen els SHA revisats abans del merge.

**SUPERADA PER UC-106/33c** la indicació històrica del dossier que els quatre guards continuaven només en branca o que encara no hi havia execució PHP dels nous blobs: les quatre rutes han passat **36/36 comprovacions natives** dels escenaris concrets GET/POST amb un fitxer privat symlinkat a PHP públic i una sentinella de no execució, amb la mateixa SHA de fitxers que a main. Sumades a les **32+16 proves PHP del preflight = 84/84 PASS natius**, 0 FAIL. La consolidació ha executat addicionalment **19/19 comprovacions V8 estructurals** amb blobs exactes, sense afirmar execució Node CLI completa.

**Límits que no són superats pel merge:** les suites extenses de 116/152 proves del portal i Secretaria no s'han reexecutat sobre la versió nova; tampoc hi ha MySQL real, vinculacions Moodle–WEB `VERIFIED` verificades, aprovació de l'operativa `PROP-UC106-IDENTITAT-2026-10-17-01`, hosting, PAY/SIF/Redsys/SMTP/AEAT, concurrència o E2E. No s'ha desplegat, executat DDL, creat cap vincle ni activat flags. `web/inc/ExistingCoursePaymentAccess.php` continua sota propietat de #976 i el defecte de descomptes documentals 5–8 sota coordinació #996, sense duplicació en aquest lot. **UC-106 PARCIAL / NO-GO operatiu.**
