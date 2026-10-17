# UC-069 — Integració selectiva del límit HTTP V2 i sessió INTRANET (17/10/2026)

## 1. Referències, decisions i límit d'abast

- **Base d'aquesta branca:** `main@489c2bcff4a1dae1b95c369c171e817f199a1142`. Comparada directament amb els blobs de #944 i l'estat dels fronts propietaris.
- **Font de codi:** #944 `audit/uc069-snapshot-fiscal-20261016`. Aquesta PR històrica té 90 paths i centenars de commits divergents: no s'ha copiat ni fusionat sencera. Aquesta candidata és una **promoció selectiva de la mateixa implementació**, no un altre servei funcional competidor.
- **Decisió aplicable:** [DEC-UC069-CONFIRM-2026-10-16-01](../../../../00-control/01-governanca/DEC-UC069-CONFIRM-2026-10-16-01.md), confirmació fiscal visible/editable, acceptació explícita i vinculació immutable al snapshot. **Ja està integrada documentalment a `main` per #1065**, juntament amb les decisions UC-087/UC-088, sense cap canvi al registre per aquesta PR.
- **Protocol:** `AGENTS.md`, `PROTOCOL-DECISIONS-2026-10-11.md` i DEC-FRAC continuen prevalents. **No** s'aproven criteris fiscals nous ni identitats presumptes.

**Abast exclusiu del lot:** recepció tipada del JSON d'operador UC004-V2; transport dels camps normalitzats fins a la signatura d'un client amb capacitat V2; descodificació restringida i comparació d'identitat de sessió. Encara no es publiquen els punts d'entrada HTTP, el worker de facturació ni la pantalla UC004.

## 2. Fitxers i procedència

| Fitxer | Git blob i classificació |
| --- | --- |
| `intranet/SifUc004IssueRequestValidator.php` | **Port exacte** de #944 `db7fb0088ecf301a2ce81a1a79a4b08e2809e76a` sobre main `b728e490676c665c3f678bb856a8f605ed685778`: adaptat/promogut a aquesta candidata |
| `intranet/SifUc004IssueCommand.php` | Font #944 `f1b14f3a37a75daa35d44e4d7b9ac850eeeb0eb4`, **adaptada** a `95f74eb8ab13bc04004db081ead3f616a38b5edc` per impedir que un client V1 amb capacitat 1 descarti país, província, document o consentiment |
| `intranet/SifUc004SessionContext.php` | **Port exacte** de #944 `a11664e2af4f69dcdc96d7d862468b40e1bb25cf` (llista blanca de classes, principal autenticat i INTRANET coincidents) |
| `intranet/tests/test-uc004-issue-request-validator.php` | Adaptació selectiva del test de #944: conserva proves de normalització i forma JSON, **sense afirmar un wiring JS de #944 que encara no és a main** |
| `intranet/tests/test-uc069-v2-input-no-db.php` | Runner nou, blob `108f4d0e68063d5e8e14c654b3c20be5535ed5b2` |
| `intranet/tests/test-uc069-signed-client-v1-no-db.php` | Runner nou, blob `186c84aedb57d81fc473c3835aaf8d7ca92bf233` |
| `intranet/tests/test-uc069-signed-client-v2-no-db.php` | Runner nou, blob `6188ece5434db95853138e5707614c4b5049fb96` |
| `intranet/tests/test-uc069-session-principal-no-db.php` | Port adaptat del test de sessió #944, blob `b461b7fd42ae6cd4f23a1ca3a102c4ed7ff9f214`, sense assertions de rutes HTTP encara no promocionades |
| `.github/workflows/uc069-v2-typed-input.yml` | Nou lint i runners PHP `-n`, sense secrets ni connexions |

**No tocar:** `original/`, `codi-drive/`, fitxers del client `intranet/SifInternalApiClient.php` reservats a #1064/#852, mapatge AEAT de #942/#1063, confirmadors WEB/PAY de #945, worker multireceptor #856 o registre compartit ja fusionat a main. Diferències amb codi legacy són esperades quan el guard fiscal canònic és més estricte, no una raó per restaurar escriptures antigues.

## 3. Regla executable i recorregut

1. **Entrada HTTP futura (encara OFF):** l'endpoint INTRANET autenticarà principal i rol, verificarà CSRF i JSON i només llavors cridarà `assertRawJsonSelectionArray` i `normalize`. La comprovació de forma sobre JSON *original* és necessària: `{"inscription_ids":{"0":11}}` descodificat com a array associatiu PHP pot semblar una llista.
2. **Normalització V2:** IDs positius, no duplicats i ordenats; import/entitat no inventats; observacions UTF-8 fins a 500 caràcters; província declarada amb presència Unicode real; país del domicili, tipus documental i país documental independents; un document fiscal explícit no es deriva de les dades de l'alumne.
3. **Confirmació:** `confirmed_fiscal_snapshot === true`, país fiscal explícit i fingerprint hexadecimal SHA-256 de 64 caràcters. Una preview consultiva no crea consentiment i pot mantenir dades V1 sense país explícit.
4. **HMAC:** `SifUc004IssueCommand` transmet context només a un client amb `UC004_RECIPIENT_CONTEXT_VERSION >= 2` en una confirmació o qualsevol preview amb dades fiscals. Un V1 de capacitat 1 només pot executar preview consultiva sense context. Això evita que PHP ignori silenciosament arguments addicionals en mètodes antics; la implementació real del transport és la #1064.
5. **Sessió:** `SifUc004SessionContext` limita l'object graph de `unserialize` i exigeix la mateixa identitat a `Usuari` i l'usuari dins `Intranet`. No és substitut de l'autenticació, la frescor de rol ni la verificació CSRF del punt HTTP.

### Errors i recuperació

- Dades mal tipades, JSON objecte en lloc de llista, Unicode invàlid o acceptació no literal → **422** sense crida HMAC.
- Client V1 que no pot transportar tot el context fiscal → **503**, sense fingir preview/confirmació autoritzada.
- Sessió incompleta, classe no permesa o principal discrepant → **401**; cap codi d'aquesta PR modifica o reserialitza les sessions reals.
- Divergència de snapshot, caducitat d'intent, interrupció després de commit, correu, PDF i AEAT: **dependències d'altres UC**; aquest increment no autoritza reintentar emissió ni crear un CHARGE nou.

## 4. Proves executades amb fonts exactes

**PHP 8.4.24**, local privat, `php -n` (sense extensió mbstring), sense xarxa, SIF, DB ni credencials. Els blobs dels PHP de producció i dels runners executats s'han contrastat mitjançant `git hash-object` local contra GitHub.

| Runner executat | Resultat |
| --- | --- |
| `test-uc069-v2-input-no-db.php` | **48 PASS / 0 FAIL** |
| `test-uc069-signed-client-v1-no-db.php` | **7 PASS / 0 FAIL** |
| `test-uc069-signed-client-v2-no-db.php` | **9 PASS / 0 FAIL** — *doble de client*, no HMAC real |
| `test-uc069-session-principal-no-db.php` | **14 PASS / 0 FAIL** — *dobles de classes de sessió* |
| Lint PHP `-n` del validador, command i session-context, més els quatre runners | **PASS** |

Total **78 assercions locals** de granularitats diferents; no són 78 E2E. El runner adaptat `test-uc004-issue-request-validator.php` forma part del workflow, però **no s'ha executat íntegrament en aquest checkout**, per tant no se li atribueix PASS nou. GitHub Actions del HEAD i les proves HTTP/HMAC reals també pendents.

## 5. Dependències i prohibicions

- **#944:** manté UI/JS, rutes UC004 amb gate HTTP OFF, consentiment transaccional a SIF, persistència i replay. Aquests paths no s'han promocionat en aquest lot. `main` encara torna **503 incondicional** al proxy d'emissió.
- **#1064:** client HMAC UC004-V2 de #852, **OPEN/DRAFT** al tall. No s'ha fusionat ni substituït; aquesta PR només produeix arguments compatibles.
- **#1063:** nucli pur UC087 NIF/IDOtro i catàleg integrats a main, **no** autoritza automàticament emissió IDOtro: flag OFF, mapper complet/XML/XSD i validació externa pendents.
- **#945 / #942 / #928:** confirmació de dades, CP/província no ES, classificació documental internacional i coherència PDF/XML pendents dels fronts propietaris. **PENDENT VALIDACIÓ FISCAL** abans de canviar requisits de CP exterior, tipus 07 o NIF censal.
- **#856 / #961 / #962:** multireceptor: guarda de consentiment congelat en candidata, acord comercial documentat i guard fail-closed integrat. **No hi ha executor autoritzat de N factures / 1 CHARGE** ni confirmació fiscal per inscripció amb cobertura global; no inferir receptors a partir de participants.

**Per tant: UC-069 GLOBAL PARCIAL / NO-GO.** El sublot de validació i composició tipada V2 està implementat i provat localment **en aquesta branca**, no a main; el flux HTTP segueix inactiu. Sense merge, FTP, migracions, flags, pagaments, factures ni desplegament.
