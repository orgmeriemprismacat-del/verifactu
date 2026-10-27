# UC-111 #1109 · input idempotent de Secretaria i conciliació de main

**Data:** 27/10/2026, Europe/Madrid · **Branca:** `fix/uc111-jasom-enrollment-atomicity-20261017` · **Estat:** IMPLEMENTAT EN BRANCA / PROVAT OFFLINE ACOTAT / NO-GO HOSTING.

## Defecte i correcció de codi

`sif/public/api/novice-promotion/manage.php::requiredRequestId()` feia `trim((string)$value)` i podia normalitzar `true` a `"1"`, un array a `"Array"` (amb un avís PHP), o `"abc\\n"` amb LF real al final a `"abc"`. Totes tres cadenes superaven el patró `[A-Za-z0-9._:-]`. Els marcadors idempotents de decisions de Secretaria no han d'acceptar aquest canvi silenciós d'identitat de petició.

El nou codi exigeix `is_string` i denega bytes de control `0x00–0x1F`/`0x7F` **abans** de fer `trim`; manté la compatibilitat amb els espais exteriors, la longitud màxima de 120 bytes, el patró existent, HMAC, rols i contracte d'estats. No introdueix cap regla comercial nova ni admet efectes de servidor sense el gate operatiu existent.

- Controlador: `sif/public/api/novice-promotion/manage.php`, blob Git `ab74ae05bc93887fe99bfb0967aa1ec0e723a531`.
- Runner ampliat: `sif/tests/run-uc111-manage-input-pure.php`, blob Git `386f5e69a1b53d6390b284c32eece92a43151e5d`.

## Prova local i límits honestos

Amb PHP 8.4.24, `php -n -l` PASS i **29/29 casos PASS** en una prova local aïllada de la funció amb `SifException::validation` equivalent al tipus real: cinc entrades positives i 24 entrades negatives (booleans, enters, floats, arrays, objecte, bytes de control, longitud, Unicode i caràcters fora del contracte). L'antic comportament coercitiu es va reproduir amb PHP `-n` per a `true`, array i salt de línia real. **No s'ha executat el fitxer canònic sencer `run-uc111-manage-input-pure.php`** contra un checkout complet, ni HTTP/HMAC real, ni MySQL ni dues sessions. No presentar 29 casos de funció aïllada com PASS de la suite completa.

## Conciliació dels dos fronts de governança

**Main incorporat:** `85f5205795b3e4051810d6a3d2fc499ae1733cfb`. **HEAD anterior de #1109:** `0e3facc60c71b5bbd5d98e69f41acfaa9b5fb26b`, preservat a `archive/uc111-pr1109-before-main-merge-0e3facc6-20261027`. El merge de dos pares dins **la branca #1109, no a main**, és `ffc674ccaea27f9179b76d469057fa51b074ad3a`, amb 179 paths de diff, 69 commits davant / 0 darrere.

El registre compartit `00-control/01-governanca/registre-decisions.md` contenia **51 línies afegides només a #1109** al principi i **30 línies afegides només a main** cap al final. Ambdós increments són addicions independents sobre la mateixa base, sense supressions de línies; s'han combinat explícitament i conservat les seccions UC-111 i UC-036, blob resultant `17b7705230f05895a488a1e47eedd5ff1d1457fe`. Els altres 178 paths de la PR s'han superposat des dels seus blobs exactes a l'arbre de main, sense cap altre solapament de rutes. No s'ha eliminat cap fitxer de main.

**Comprovació post-publicació:** compare GitHub `main..#1109` `ahead 69, behind 0, 179 files`; blob del registre correcte; les funcions i els tests conserven els SHA publicats. Branch HEAD anterior arxivada. Cap merge de PR a main.

## CI, gate i pas pendent

Els workflows sobre `ffc674ccaea27f9179b76d469057fa51b074ad3a` segueixen mostrant `failure` amb jobs `steps=null`:
- UC111 consolidated canonical sources: [run 40449441985](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/40449441985)
- UC-111 integration verification: [run 40449441860](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/40449441860)

No és possible atribuir-los a una prova PHP fallida sense passos/logs, ni declarar PASS remot. La suite consolidada local sobre el HEAD merge també continua pendent.

**Quarantena preservada:** `intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` conserva HTTP 503 incondicional; flags operatives OFF. No DDL, migracions, FTP, SMTP, Redsys, concessió promocional, factura, operació fiscal real ni desplegament. Cal qualificació MySQL real, HTTP/TLS/HMAC, permisos, arrels privades i cutover autoritzat abans del GO.


## Continuació · contracte únic en el journal intern (27/10)

**Defecte de coherència de desenvolupament identificat:** l'API `manage.php` rebutjava els IDs no textuals i CR/LF/TAB, però `NoviceSecretaryDecisionJournalRepository::begin()` i `owned()` seguien utilitzant `trim($requestId)`. Un altre consumidor de la mateixa classe podia passar un ID `"req\\n"` que acabava compartint la clau durable `"req"` sense aplicar la mateixa política. El control del punt HTTP no equival a un control de les altres portes d'entrada de la capa de repositori.

**Correcció executada dins de #1109, sense crear un segon model:**
- `NoviceSecretaryDecisionJournalPolicy::canonicalRequestId(mixed)` és l'únic normalitzador: només cadenes textuals, cap byte de control, fins a 120 caràcters ASCII permesos, amb el trim històric d'espais externs. Error de validació 422, cap efecte lateral.
- `sif/public/api/novice-promotion/manage.php::requiredRequestId()` delega a aquesta política; el controlador encara exigeix POST, flag i rol/HMAC abans de les operacions.
- `NoviceSecretaryDecisionJournalRepository` utilitza la mateixa política a `begin()`, `owned()` i **abans de començar la transacció** a `confirmLegacy()`, `confirmProjection()`, `confirmOutbox()` i `requireManualReview()`. Un valor malformat no arriba a BEGIN, SELECT ni UPDATE.
- `sif/tests/run-uc111-manage-input-pure.php` compara les respostes positives/negatives de l'API i la política; el nou `sif/tests/run-uc111-journal-request-id-pure.php` comprova `begin`, les quatre fases i la ruta interna de replay amb PDO sintètic, sense obrir cap BD.
- `sif/tests/run-uc111-secretary-safe-pure.sh` executa el nou runner amb `php` (necessita les classes PDO, però no un servidor); el runner consolidat l'inclou pel seu glob existent `sif/tests/run-uc111*.php`. Manifest PAY verificat: política, repositori i endpoint ja hi eren.

**SHA inicials dels fitxers nous o modificats en aquest lot:** política `0fa5897bb66b0595e30da0eb142ed738db7a57bc`; repositori `394ec97c893f88b62d2bfd5abf9d29cd6519dfd2`; controlador `1b2cc7bb4b092e030ed2789d916888f5ea262b8b`; runner API `d2c9c262c93ed48d8d59d7d55b9cbc9745081f34`; runner nou de journal `0d6c0769d0de5a30f31fc73cda5633f7defc96f4`; runner segur `49385c90001a22ddde8d794a1db406a47055af1e`.

**Prova executada:** blob exacte de `NoviceSecretaryDecisionJournalPolicy`, `php -n -l` PASS i 30 comprovacions PHP 8.4.24 PASS. Proves locals prèvies reexecutades amb els mateixos blobs: 42 guard, 29 selector, 23 lector, 52 writer, sense connectar MySQL. [Evidència](../../05-proves-i-evidencies/UC-111/2026-10-27-journal-request-id-contract-offline.txt). **No s'han executat encara en un checkout complet els dos runners actualitzats ni la suite consolidada**; tampoc proves MySQL de dues sessions, HTTPS/HMAC/SMTP ni HTTP de Secretaria. Aquestes proves són només desenvolupament local, no verificació de l'entorn.

S'aplica la decisió de continuació `DEC-UC111-CONTINUACIO-TRANSACCIONS-2026-10-27-03` i els contractes funcionals aprovats, sense cap regla comercial/fiscal nova. El 503 HTTP de Secretaria és incondicional i continua intacte. No migracions, flags, SMTP, Redsys, concessions reals, merge a main ni desplegament.
