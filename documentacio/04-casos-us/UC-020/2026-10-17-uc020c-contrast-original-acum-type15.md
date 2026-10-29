# UC-020c — Contrast amb `original` i `codi-drive`: ACUM, substitució i TIPUS=15

**Tall de codi:** 17/10/2026. **Perímetre:** WEB matrícula ordinària amb descomptes temporals i codis UNIQUE, més els snapshots fiscals WEB/PAY/SIF corresponents. **Fonts originals immutables revisades:** `original/web`, `codi-drive/web-actual`; no s'han modificat. **Candidat d'integració:** PR #1097 (DRAFT, en branca, NO en main). La política de càlcul posterior és [DEC-UC020C-2026-10-17-02](../../../00-control/01-governanca/DEC-UC020C-2026-10-17-02.md).

## Proves de què feia el programa original

| Font versionada | Blob GitHub | Fragments decisius |
| --- | --- | --- |
| `original/web/ajax/obtenirDadesPromo.php` | `be54e211f7f05af64d3de3232140925b7af00d61` | línies 20–43: llegeix `PERCENTATGE, TIPUS_CALC, PREU, PREU_FIX, ACUM` de `promocions` i retorna els onze camps |
| `original/web/js1619773569/mostrarInscripcions.min.js` | `73368bf3e290dc273754bffdccb78462ff913f42` | línies 1208–1255: rep `acum` però **no el fa servir** per triar base; modes 0/1 sobre `preuCurs`, mode 2 aplica preu final fix; mostra un modal amb el preu nou |
| `codi-drive/web-actual/js1619773569/mostrarInscripcions.min.js` | `b425a4bf8b80f14f54c3796cddaea906db20aac2` | línies 1256–1306: el càlcul encara ignora `acum` i usa `preuCurs`; posa tipus a zero només si abans era Alumne PrisMa (1), no per a tots els temporals |
| `original/web/ajax/calcularPreu.php` | `8f532306a16cbaa97684c0286ba89afbfb0f9ab3` | línies 35–63: `ORDER BY TIPUS DESC`; `TIPUS>10` excepte 15 té prioritat automàtica; 15 només entra quan **no** es marca cap de cinc opcions documentals |
| `codi-drive/web-actual/ajax/calcularPreu.php` | `fd75ef966e3e46aeb01c3976e94d4d0c8fbb4653` | línies 38–64: **mateixa excepció de TIPUS=15** i la mateixa ordenació |
| `original/web/ajax/enviarInscripcio.php` | `2c730d9193ff36b698d341e329a8f77273e3f089` | línies 575–603 i 672–679: grava `A_PAGAR`/`TIPUS_DESC` provinents del formulari i marca `USED=1` **després** de l'INSERT, sense CAS ni snapshot fiscal de dues components |

**Conseqüència:** el llegat oferia un cupó sobre el preu base encara que `ACUM=1`, però **això no és una autorització per repetir el problema en el nou SIF**. La decisió funcional aprovada diferencia `ACUM=1` (sobre el net existent) i `ACUM=0` (substitució sobre base). La nova implementació ha de respectar aquesta decisió i preservar la prova fiscal; l'original aporta la selecció i els casos d'ús, no una prova de seguretat.

## La regla TIPUS=15 no estava per inventar

En les dues versions originals, l'expressió és inequívoca:

- `TIPUS>10` i `TIPUS!=15`: candidat temporal automàtic de prioritat més alta segons `ORDER BY TIPUS DESC`.
- `TIPUS==15`: es pot seleccionar només quan **cap** dels flags `checkFamNum`, `checkDiscapacitat`, `checkFamMono`, `checkUSOC` o `checkVictViolencia` val 1.
- `checkCarnet` **no** figura entre aquestes cinc excepcions. Si les opcions documentals estan marcades, el selector passa a considerar els altres descomptes elegibles segons la seva ordre.

A `web/inc/CourseRegistrationPriceGuard.php` de #1097, `assertEntitlement` ja reproduïa els cinc flags i no incloïa `checkCarnet`. **La prohibició total `COURSE_STACKED_TYPE15_PRECEDENCE_PENDING`, introduïda posteriorment per una auditoria, no estava fonamentada en l'original i s'ha retirat.** El codi `validateStackedUnique` admet ara un `TIPUS_DESC=15` **prèviament seleccionat i validat**, com qualsevol altre temporal 11..99, i exigeix després `ACUM=1` del codi UNIQUE per sumar-lo. Si hi ha opcions documentals incompatibles, el `PriceGuard` el rebutja abans del claim. El contracte matemàtic/fiscal posterior exigeix una reducció temporal positiva, un percentatge verificable i un net exacte. **La revisió de valors concrets en BD segueix pendent de verificació final**.

## ACUM=0 amb oferta temporal prèvia: és substitució, no acumulació

La #1097 ja disposava del recorregut complet següent, que abans vaig classificar erròniament com a implementació absent:

1. La UI manté `preuCurs` (tarifa original) separat de `preuInscripcio` (el net previ). Quan `ACUM=0`, calcula el nou preu del codi **sobre la tarifa original** i estableix `tipusPreuAplicat=0`; no hi ha dues reduccions.
2. Per exemple: descompte temporal mostrat **80,00 €** sobre base 100; UNIQUE 10 % amb `ACUM=0` retorna **90,00 €**, `TIPUS_DESC=0`. La UI mostra el nou import al modal. S'ha reforçat el text del modal quan el nou import **puja**, amb comparació explícita 80→90 abans d'enviar el formulari.
3. El POST `web/ajax/enviarInscripcio.php` rep `tipusDescompte=0` i `preuDescompte=90.00`, i `CourseRegistrationPriceGuard::validate` recalcula la tarifa original i el codi des de BD; si no coincideix amb l'import del navegador, llança `COURSE_PRICE_CHANGED_RECONFIRM`.
4. `CourseRegistrationPromotionGuard::validate` valida el codi únic sense combinació (l'oferta temporal ha estat **substituïda**, no s'ha de registrar com a utilitzada). A UC107 es fa l'únic claim amb CAS sota lock i s'escriu el snapshot fiscal **d'un únic codi** (`insertPriceSnapshot`). No hi ha un parell de snapshots temporal+coupon perquè el primer descompte ja no és el contracte cobrat.
5. Si un POST manipulat conserva `TIPUS_DESC` temporal i pretén forçar simultàniament un `ACUM=0`, `validateStackedUnique` ho denega: **aquesta denegació és correcta**, i no significa que l'itinerari legítim ACUM0 estigui sense implementar.

En canvi, `ACUM=1` amb temporal 80 i 10 % queda en **72,00 €**, conserva `TIPUS_DESC` temporal i escriu dues proves immutables en la transacció UC107. El consumidor PAY/SIF reconcilia dues reduccions fiscals de 20+8, amb guards de pagaments i fraccionaments. La via ACUM0 no ha de contaminar aquesta traça.

## Evidència diferencial executada en aquest tall

- S'ha executat la funció **real** `aplicarPreuCodiPromocions` de `original`, `codi-drive` i #1097 en un entorn V8 amb DOM simulat. Sobre 100 original i 80 previ, el llegat dona **90 €** amb ACUM0 **i** ACUM1, mantenint el tipus temporal 20; #1097 dona ACUM0 **90 € / tipus 0** i ACUM1 **72 € / tipus 20**. En AMOUNT i FIXED el nou motor també tria la base correcta.
- `web/tests/uc020cd_legacy_price_precedence_contract_test.cjs` (blob consignat a GitHub): **32/32 PASS V8**, compara els fitxers originals i el front actual, comprova les cinc opcions documentals de TIPUS15, les dues vies fiscals i el contracte de preu del POST. Execució amb dependències `fs/path/assert` simulades amb contingut **exacte** de GitHub; **no Node real sobre checkout ni E2E**.
- `web/tests/uc020cd_browser_quote_synthetic_test.cjs` sobre el nou `mostrarInscripcions.min.js`: **14/14 PASS V8**, inclou modal d'avís 80→90, TYPE15 elegible 80→72 i modes fix/percentual.
- `web/tests/uc020cd_stacked_claim_mysqli_offline_test.php` s'ha corregit per admetre el `TIPUS=15` elegible amb ACUM1, sense gastar el codi a la previsualització. **Prova PHP versionada però no executada nativament en aquest tall**.

Aquestes comprovacions ajuden a corregir l'estat d'implementació; **NO substitueixen** MySQL 8 dues sessions, pagament real, factura, AEAT o proves UI completes, que la responsable vol fer conjuntament amb la resta de UC.

## Estat actual sense confondre codi i verificació

| Dimensió | Estat |
| --- | --- |
| Regla i càlcul descomptes temporals, ACUM0 substitutiu, ACUM1 acumulat i TYPE15 segons `original` | **IMPLEMENTAT EN BRANCA #1097** per als recorreguts documentats |
| Claim únic, snapshot de codi o parella de snapshots i consumidor fiscal estricte | **IMPLEMENTAT EN BRANCA #1097**, no integrat a main |
| Conciliació final de PR #978/#1052/#1097 amb les millores actuals de main | **PENDENT D'INTEGRACIÓ** |
| Verificacions amb BD, E2E, SMTP, Redsys, PAY/SIF, PDF/QR/AEAT, permisos i dades | **PENDENT DE VERIFICACIÓ FINAL CONJUNTA** |
| DDL, desplegament i flags d'entorn | **NO REALITZATS / OFF** |

**RECTIFICACIÓ EXPRESSA:** les afirmacions prèvies que deien «ACUM0+temporal = manca d'implementació acadèmica/fiscal» i «TIPUS15 = no hi ha cap decisió de precedència» eren inexactes. El primer cas ja és **substitució per cupó únic** i el segon té una **regla de selecció al codi original**. Es mantenen els riscos d'integració i la verificació pendent, però no es faran servir com a motiu per reobrir falsament feina de desenvolupament ja present.

**No s'ha aprovat cap canvi fiscal nou, ni s'ha fusionat, migrat, desplegat o activat res en aquesta auditoria.**
