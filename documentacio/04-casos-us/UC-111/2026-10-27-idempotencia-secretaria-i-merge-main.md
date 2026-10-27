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
