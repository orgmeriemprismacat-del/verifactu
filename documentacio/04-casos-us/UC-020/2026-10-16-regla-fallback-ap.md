# UC-020 — Descompte alternatiu Alumne PrisMa després de denegació

**DEC-UC020-FALLBACK-2026-10-16-01** — Acordada expressament per la responsable el 16/10/2026. Aquest document és candidat de PR; no és regla integrada a `main` fins al merge autoritzat.

## Regla aprovada
Quan la persona demana un descompte però se'n confirma la **denegació definitiva**, el sistema ha d'avaluar automàticament si té dret a **Alumne PrisMa**. Si és elegible, ofereix la tarifa AP configurada; si tampoc té dret AP, tarifa ordinària. No és necessària una segona sol·licitud de descompte per part de la persona.

**Denegació** no és sinònim de verificació indisponible, fallada de xarxa, error SQL, manca de configuració o justificació documental pendent. Aquests estats fallen tancats i no permeten pagament fins a resoldre'ls. Una nova oferta/import o un canvi de tipus s'ha de mostrar i confirmar abans de registrar la inscripció. Cap reajustament modifica factures ja emeses, pagaments previs ni registres fiscals.

No implica acumular AP amb un descompte que s'hagi concedit. Les promocions i justificacions tenen els seus propis gates fiscals/comercials.

## Recorregut inspeccionat
- Previsualització WEB: `web/js1619773569/mostrarInscripcions.min.js` -> `web/ajax/calcularPreu.php` -> `web/inc/buscarAlumneCarnetJove.php` (quan es valida Carnet Jove) -> `web/inc/buscarAlumnePrisMa.php` (si hi ha denegació) -> retorn de tipus/preu.
- Confirmació: `web/ajax/enviarInscripcio.php` -> `web/inc/CourseRegistrationPriceGuard.php` quan el validador autoritatiu està habilitat; el servidor no es fia dels imports del navegador. Si el dret ha canviat des del preview, respon conflicte i exigeix reconfirmació abans d'IDPAG/SMTP/INSERT.
- L'alta i el cobrament/facturació posterior són processos diferenciats. Aquest canvi no habilita cap cutover Redsys, worker, outbox ni fiscal.

## Estat de cobertura d'aquesta branca
- Carnet Jove denegat: preview continua cercant AP; només quan hi ha denegació real. Prova no disponible -> HTTP 503, mai fallback.
- Denegació de tarifa de jornada (TIPUS 3): el validador considera AP com a segona opció.
- Descomptes documentals 4–8: **no canviats**; fins a resolució manual són pendents. La ruta P05 canònica `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` continua protegida amb 503. Requereix reconciliació separada amb UC-019/UC-116 i altres fronts.
- Promocions temporals/codis 020c/d: **no canviats** en aquesta branca; cal contrastar la seva denegació final amb AP i els fluxos propis.
- No s'ha restaurat codi de `codi-drive/` ni `original/`.

## Proves
- `php web/tests/uc020_ap_fallback_policy_test.php`: 15 casos de denegació/pendent/error.
- `node web/tests/uc020_ap_fallback_wiring_test.cjs`: comprovacions estructurals de WEB, preu, errors, reconfirmació i wiring.
- `php web/tests/course_registration_price_guard_test.php` i `node web/tests/course_registration_price_guard_wiring_test.cjs`: regressions preexistents.
- Pendent: PHP natiu sobre checkout complet, MySQL amb dades sintètiques, SOAP del proveïdor, preproducció, navegador i E2E fins SIF.

**NO-GO** per declarar completades UC-020/020a–020d sense els gates; no implica merge, FTP, flags o canvis de BD.

## Evidència de comprovació — 16/10/2026

- Tall de partida de branca: `main@ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1`. Revisió posterior: `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`; un commit d'UC-014 posterior no modifica els fitxers del fallback. Branca de PR: `fix/uc020-ap-fallback-preview-20261016` → [#963](https://github.com/orgmeriemprismacat-del/verifactu/pull/963).
- **PASS — revisió estructural executada:** 18 comprovacions sobre continguts de GitHub, incloent ordre preview CJ→AP, denegació versus error, `COURSE_DISCOUNT_CHANGED_RECONFIRM`, validador abans d'IDPAG, resposta AJAX fallida i documentació.
- **PASS aïllat — PHP CLI 8.4.24:** 15 casos del mètode pur `allowsPrismaStudentFallback` reproduït en un harness local, `php -l` sense errors. No equival a executar `web/tests/uc020_ap_fallback_policy_test.php` des del checkout íntegre.
- **CI de PR:** els workflows `Developed channels checks`, `UC-014 SIF course checks` i `Staged web and intranet route checks` acaben `failure` però els jobs consultats tenen `steps=[]`: **cap test acreditat com a executat**. No interpretar com a fallada de codi d'aquest PR.
- **NO EXECUTAT:** node real del test versionat, suite PHP completa, MySQL, SOAP del proveïdor, HTTP real, navegació, Redsys i E2E. Sense flags ni dades.

## Procedència i classificació (sense copiar fitxers d'origen)

| Fitxer necessari | Contrast amb `codi-drive` / `original` | Classificació |
|---|---|---|
| `web/ajax/calcularPreu.php` | A `main@16e9b30` era idèntic al blob `codi-drive/web-actual/ajax/calcularPreu.php` (`fd75ef966e3e46aeb01c3976e94d4d0c8fbb4653`); aquesta PR hi adapta el fallback CJ→AP. L'`original` divergeix. | **ADAPTAT** |
| `web/inc/buscarAlumnePrisMa.php` | Coincideix exactament amb `codi-drive` (`6ee42e205412a3cc925f22a262ab527cf2558749`); `original` conserva una antiga condició de factura no cobrada, superada. | **JA CONSOLIDAT** |
| `web/inc/buscarAlumneCarnetJove.php` | `main` utilitza HTTPS/configuració privada i guard; `codi-drive`/`original` mantenen integració nuSOAP amb HTTP i credencials embegudes: **NO PROMOCIONAR** cap d'aquests dos fitxers. | **SUBSTITUÏT AMB HARDENING** |
| `web/js1619773569/mostrarInscripcions.min.js` | `main` difereix de `codi-drive` i `original` per controls nous de preu i requests. Aquesta PR corregeix el fail-open del callback AJAX, sense restaurar versions antigues. | **ADAPTAT** |
| `web/inc/CourseRegistrationPriceGuard.php` | No té un homòleg directe als arbres d'origen revisats; és el validador autoritatiu desenvolupat i ja present a `main`. | **JA CONSOLIDAT, ARA ADAPTAT** |
| `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` | El canònic manté bloqueig HTTP 503; el candidat `codi-drive` conté una implementació llegada incompatible amb donar-la per executable sense migració i proves. | **PENDENT DE PROMOCIÓ CONTROLADA EN UN ALTRE FRONT** |

Aquesta comparació és de blobs i fronteres revisades, no certifica el desplegament. Una diferència respecte d'`original` no és per si mateixa un defecte. Cap credencial històrica es copia o es publica en aquesta PR.

## Enduriment posterior: contracte de resposta Carnet Jove

Les dues lectures SOAP (`web/inc/buscarAlumneCarnetJove.php` al preview i `CourseRegistrationPriceGuard::assertEntitlement()` al POST) només interpreten com a resposta de dret els valors explícits `true`/`false` o `'true'`/`'false'`. Respostes nul·les, buides, estructures inesperades i problemes tècnics **no** són denegacions. El preview hi retorna 503; el POST falla tancat i no activa fallback AP. El test de wiring comprova les dues fronteres; cal validar encara la forma exacta de resposta del proveïdor en entorn autoritzat.

## Revalidació de variants 020c/020d i dependències — 16/10/2026
La inspecció de `web/js1619773569/mostrarInscripcions.min.js` del `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` confirma que les branques de **codi de trobades no trobat o d'edició incorrecta**, i la branca de **codi promocional personal no vàlid**, criden `calcularPreuSenseCodiPromo(...)`. Aquest camí consulta `ajax/calcularPreu.php` i pot acabar seleccionant `TIPUS=1` si hi ha historial Alumne PrisMa. Això és **wiring de preview existent**, no acreditació de promoció/cobrament real ni resolució exhaustiva de tots els codis denegats.

Les PR **#957 (preview personal), #953 (preview trobades) i #956 (auditoria de consum)** gestionen parts d'aquests circuits: no se'n crea una implementació competidora. La #957 també modifica `web/js1619773569/mostrarInscripcions.min.js`; cal reconciliar els dos deltes abans de fusionar cap branca. La #956 modifica `documentacio/04-casos-us/UC-020/README.md`: igualment requereix reconciliació documental. La #900/#906 i UC-116 continuen sent dependències de la denegació documental P05, i la ruta canònica `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` conserva l'HTTP 503 al començament. **No s'ha eliminat aquesta barrera**.

### Prova simulada del validador real
`web/tests/uc020_ap_fallback_validate_simulated_test.php` invoca la implementació completa de `CourseRegistrationPriceGuard::validate()` amb `mysqli` i `SoapClient` sintètics (`php -n`). Casos: benefici Carnet Jove concedit; denegat amb o sense AP; reconfirmació del tipus; error SOAP o servei desactivat sense fallback; jornada elegible/no elegible; consulta d'historial fallida; AP amb preu incoherent; import antic; descompte documental conservat com a documental. El test està **versionat, però no hi ha execució contra el checkout ni MySQL real acreditada** en aquest tall.

## Matriu de procedència i promoció selectiva (main@16e9b300, PR #963)
Aquesta comparació prové dels **Git blobs**, no assumeix que una diferència respecte de l'origen sigui un error. Només s'ha alterat codi canònic WEB, sense escriure a `codi-drive/` ni a `original/`.

| Fitxer / font | Main | Origen i classificació | Decisió del lot |
|---|---|---|---|
| `web/ajax/calcularPreu.php` | `fd75ef966e3e46aeb01c3976e94d4d0c8fbb4653` | Igual que `codi-drive/web-actual/ajax/calcularPreu.php`; `original/web/ajax/calcularPreu.php` diferent | **ADAPTAT** per continuar a AP si Carnet Jove es denega; no copiar origen en bloc |
| `web/inc/buscarAlumneCarnetJove.php` | `7287d90f3a7c9d6d585e7b77ad7958ea091021a3` | `codi-drive` i `original` són un mateix blob anterior `e83205b7a79e0162dcc2b8f37cfd50e23ee622eb` | **ADAPTAT**: exigir resposta booleana explícita i respectar el gate HTTPS/credencials del codi canònic |
| `web/inc/buscarAlumnePrisMa.php` | `6ee42e205412a3cc925f22a262ab527cf2558749` | Igual a `codi-drive`, `original` diferent | **JA CONSOLIDAT**, sense reemplaçament |
| `web/inc/CourseRegistrationPriceGuard.php` | `20e5d4f3b33f444e6aeefd56aee836d1944d6025` | Només existeix al canal canònic, no a fonts legacy | **ADAPTAT**: fallback de denegació real amb reconfirmació obligatòria |
| `web/js1619773569/mostrarInscripcions.min.js` | `62beec20edb7009eecb86b5b1288e2287a032c94` | Diferent de codi-drive `b425a4bf8b80f14f54c3796cddaea906db20aac2` i original `73368bf3e290dc273754bffdccb78462ff913f42` | **ADAPTAT** per tancar errors de preview; **pendent de reconciliar amb PR #957**, que també modifica aquest fitxer |
| `web/ajax/enviarInscripcio.php` | `e07c92e348e414e16296e76194e1a8450722facd` | Divergeix de codi-drive i original; preserva validacions noves | **JA CONSOLIDAT en main** en el tall de confirmació, sense reemplaçament |
| `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` | `453bae55207bd2e7ab85b289fb27131342102afc` | Ruta canònica explícitament barrada amb HTTP 503 | **PENDENT D'INTEGRACIÓ D'UN ALTRE FRONT**: no habilitar sense dependències UC-019/UC-116 |
| `sif/src/Domain/PrismaStudentDiscountPolicy.php` | `23919c1fef8d3241b7a12611864f878bbc67005c` (tall 15/10) | Política canònica AP v2 | **JA CONSOLIDAT**; no duplicar la regla SIF |

**Solapaments:** PR #957 toca `web/js1619773569/mostrarInscripcions.min.js`; PR #956 toca el `README.md` del dossier UC-020; totes dues continuen obertes en branca. Qualsevol merge requereix reconciliació explícita del fitxer compartit, encara que els hunks aparentment no se solapin.

**Proves:** reproducció local sintètica de la política i del validador (16 comprovacions PASS) sobre codi reconstruït aïlladament, amb PHP 8.4; no és certificació de blob exacte ni d'execució MySQL. El test versionat `web/tests/uc020_ap_fallback_validate_simulated_test.php` queda disponible per executar-lo amb `php -n` sobre el HEAD real. GitHub Actions retornava `steps=[]` en els runs consultats, i no es classifica com a prova executada. Pendents proves native sobre blobs exactes, MySQL 8, navegació, SOAP, PAY/SIF, Redsys i outbox.

## Límits de la interfície i defectes fora del lot executable
- **Interfície quan no hi ha AP:** el JS canònic de `calcularPreuSenseCodiPromo` reinicia `checkCarnet=0` en el camí de tarifa ordinària, però no sempre desmarca físicament el checkbox `#carnetjove`; pot quedar una selecció visual obsoleta després de la denegació. Fitxer `web/js1619773569/mostrarInscripcions.min.js`, bloc `preuCurs == preuInscripcio`; prova de navegador pendent. **No s'ha fet un altre patch al JS**, perquè #957 ja el modifica i cal reconciliació; el servidor utilitza el tipus de descompte confirmat i no ha d'atorgar CJ per un checkbox sol.
- **PII al preview:** `ajax/calcularPreu.php` rep `doc` per GET; revisar la migració a POST/same-origin i tractament de logs en el mateix front del JS/privacitat. #957 només tracta específicament `obtenirDadesPromo.php`, no implica que aquesta ruta ja estigui corregida.
- **Intranet P05:** mantenir el 503 fins a un port canònic revisat; el test d'històric `sif/tests/Integration/LegacyPrismaStudentDiscountDenialBoundaryTest.php` llegeix `codi-drive/intranet-actual/Intranet.php`, així que un PASS seu seria només evidència del llegat, no de la ruta canònica desplegable.
- **Promocions UC-020c/020d:** un codi denegat al preview UI ja deriva a `calcularPreuSenseCodiPromo`, però les operacions de consum atòmic/facturació i l'estat de la matrícula sense pagament depenen dels fronts #956/#957/#953/#933 i de les decisions vigents. No convertir `USED=1` en prova d'un cobrament real.

**Aquests punts són explícitament NO VERIFICATS / PENDENTS D'ALTRE FRONT; no són funcionalitats declarades absents ni integrades per aquesta PR.**


## Addenda — integració selectiva UC-020a (16/10/2026)
Sobre `main@d86dbe48e24dc3156296b071f99cc0354ad4f418`, el registre de decisions vigent s'ha preservat incorporant únicament el bloc aprovat `DEC-UC020-FALLBACK`. El JS de main amb les millores UC107/117 s'ha mantingut, aplicant-hi exclusivament tres hunks CJ/AP de #963. El POST conserva UC107 i selecciona el gate+parser #1000. Això és **implementació candidata en branca**, no merge ni prova E2E; conservar historial i decisions SUPERADA PER només en el punt concret de denegació CJ.
