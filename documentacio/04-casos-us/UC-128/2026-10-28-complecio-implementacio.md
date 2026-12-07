# UC-128 — Compleció de la implementació i consolidació selectiva (28/10/2026)

## Addenda d'integració autoritzada · 28/10/2026

**Estat canònic: DESENVOLUPAMENT COMPLET del perímetre mínim fiscal descrit a
l'apartat 1.** GitHub confirma [#1387](https://github.com/orgmeriemprismacat-del/verifactu/pull/1387)
fusionada. La responsable ha autoritzat expressament «SI EL CAS ESTÀ IMPLEMENTAT
AUTORITZO EL MERGE»; [DEC-UC128-INTEGRACIO-2026-10-28-01](../../../00-control/01-governanca/DEC-UC128-INTEGRACIO-2026-10-28-01.md)
i l'entrada al registre es van versionar abans de la fusió.

| Referència verificada | SHA / resultat |
| --- | --- |
| Main abans del merge | `ebc252d5fbe687741405b14262c1feddb821b272` |
| HEAD autoritzat de #1387, amb el registre d'autorització | `5b2cf1979d1b1b57a737e74da695b36e67934846` |
| Commit de merge a main | `e81663f6bbb10e00414387eda3bda74c0c562bf8` |
| Tree del merge i del HEAD autoritzat | `d3df038d4d4e7fd81e27fbd048d8154f8aacb7cd` — idèntics |
| Comparació HEAD autoritzat → merge | **0 fitxers diferents**, 1 commit ahead / 0 behind |

Els pares del commit de merge són el main anterior i el HEAD autoritzat indicats.
La identitat del tree acredita que les correccions, dependències i documents de
la candidata revisada són a main sense alteracions introduïdes per la fusió.
El commit de codi previ `cc972ed14c55e95c6f331f006eb7349dbd087899` es va preservar
quan s'hi van afegir els dos documents d'autorització.

La revisió estàtica no identifica cap pendent de codi o integració essencial en
la fase mínima fiscal d'aquest dossier. Queda complert el criteri canònic de
DEC-GOV-UC-DEV; aquesta certificació no s'estén a totes les variants de les UC
comercials relacionades ni a la normalització postal avançada ajornada.

**Proves i operació:** no s'han executat proves noves durant el merge. Els PASS
estàtics de l'apartat 7 mantenen el seu abast i els seus blobs; PHP natiu, render,
HTTP/navegador, MySQL, Redsys, AEAT, PDF/QR, SMTP i hosting continuen
**NO EXECUTAT / AJORNAT** segons #1150. No hi ha desplegament, FTP, migració,
activació de flags ni operacions reals.

**SUPERADES PARCIALMENT PER aquesta addenda** les frases inferiors «pendent
d'autorització», «pendent d'integració» i «encara no integrada» corresponents a
#1387. La manca d'integració descrita a #1386 queda resolta quant al codi del main
indicat; les proves ajornades continuen pendents. La fotografia candidata
següent es conserva íntegra, incloses la procedència i les limitacions.

## Històric preservat de la candidata abans del merge

**Implementació del perímetre mínim revisat:** completada en candidata, amb els defectes identificats corregits i sense una altra manca de codi essencial identificada en la revisió estàtica.  
**Desenvolupament canònic:** **PENDENT D'INTEGRACIÓ A MAIN**. La candidata és la [PR #1387](https://github.com/orgmeriemprismacat-del/verifactu/pull/1387); aquest document no converteix una branca en codi integrat.  
**Proves natives completes i entorn:** **NO EXECUTAT / AJORNAT** a #1150. **Desplegament:** no.

## 1. Encàrrec, abast i criteri de tancament

Continuació expressa de la responsable: «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET». Es registra a [DEC-UC128-COMPLECIO-2026-10-28-01](../../../00-control/01-governanca/DEC-UC128-COMPLECIO-2026-10-28-01.md). Es manté l'encàrrec inicial d'auditoria nova, respecte dels fronts propietaris i prohibició de merge, deploy, FTP, migracions de BD i flags sense autorització expressa.

El perímetre és la **fase mínima de captura, confirmació, correcció, congelament i consum del receptor fiscal** del recorregut CURS, GRUP, PACK, REGAL i PACK/GRUP per receptor. Inclou els guards d'UC019 quan condicionen aquesta confirmació, la política signada SIF i la preservació de documents/notificacions sobre snapshots immutables. No certifica tots els recorreguts comercials d'UC014/015/016/017/019, ni amplia la UC amb normalització postal avançada, noves polítiques fiscals o activació de productes pausats.

[DEC-GOV-UC-DEV-2026-10-16-01](../../../00-control/01-governanca/DEC-GOV-UC-DEV-2026-10-16-01.md), blob `19f5d06c68f4a5d40f055a6a1767f2c16023f4bc`, exigeix contrastar codi i dependències **integrats a un SHA de main**. Rebutja expressament declarar ACABAT només per tenir codi en branca. Per tant, completar aquesta candidata resol la implementació, però la certificació canònica requereix autorització d'integració i relectura del SHA resultant. Les proves d'entorn ajornades continuen separades d'aquest criteri.

## 2. SHA i fonts revalidades

- `main`: **`ebc252d5fbe687741405b14262c1feddb821b272`**; arbre `60d4e64bfb154c302c0308201e93bf0f9b494949`.
- Primera correcció compartida de #1387: **`11aa8c8d4873af73c5ee588b01356a23fe7a0ff9`**, encara no integrada.
- `AGENTS.md`: `8ece6077a291e927a528219a3fc70a4564fadaef`; llegits registre, protocol, README d'aplicacions, plantilla de PR, decisions UC128/UC087/UC088 i ajornament #1150.

| Front propietari | HEAD inicial revisat | Commit corrector publicat | Peça seleccionada per a #1387 |
| --- | --- | --- | --- |
| GRUP #1370 | `99f5d0fbd5ccedc6a0a23b599f5eaea64c1a0528` | `0ee99d0ffc890e85330954f2578209e527166249` | Pàgina, confirmador, runner de sessió i dossier de la correcció |
| PACK #1006 | `216f17599a2671ea12de5660270723475bafe95d` | `3c1ccfc1314af6c4c61829f38129271864e92ede` | Mateixa correcció; pàgina portada conservant dispatch UC088 i text vigent de main |
| CURS/proves #945 | `ce882f3f826b84686841c83fdaaac63c1d7ad331` | `28d16608e508342d23bc4d0dc3f2c8a7923bc52f` | Guard UC019 de la pàgina, proves revalidades, addenda de decisió i dossier; no la classe antiga |
| Portada/governança #1182 | `a257e2723440552191de29efacba5ab47d498191` | `576e06c5ff4d778e33b8518ca13fcd469f4a8bae` | README actualitzat i eines existents revalidades; sense copiar dossiers històrics en bloc |

La propietat s'ha contrastat amb **fitxers efectivament canviats a les PR**, no amb la mera presència en els seus arbres. #1372/#1298 contenen els confirmadors, però no porten aquest delta. Les cerques de continuació no han identificat un altre corrector de #1386. No s'ha substituït cap front amb una segona implementació: primer s'ha publicat el canvi al propietari i després se n'ha fet la promoció selectiva.

Els SHA de blobs, diferències de promoció, dependències i resultats es fixen a [l'evidència conjunta](../../05-proves-i-evidencies/UC-128/2026-10-28-complecio-implementacio.json). El SHA final de la candidata s'identifica a la PR després de publicar; no s'inventa un commit autoreferencial dins dels seus fitxers.

## 3. Implementació integrada abans d'aquest lot

La [primera auditoria](2026-10-28-auditoria-consolidacio-receptor.md) conserva la traça completa de productors, consumidors, persistència, documents i notificacions. Es revalida sobre el mateix main:

| Tram | Integració comprovada |
| --- | --- |
| CURS/GRUP/REGAL i contracte fiscal SIF | #1160, merge `f35fe72b16ed4fea7f6a94cd91a01baf1e0a17bc`; millores posteriors preservades |
| Manifest WEB/PAY inicial | #1166, merge `59ca8400f481ed4ab81b63da7b35fc209583ff14` |
| PACK pantalla i sessió | #1194, merge `bcfd8979c3c7f8a9a10d81f66076e7b21f823d04` |
| PACK retorn | #1202, merge `63f92dfe6c2729b8c673183febbf61f670a03aad` |
| Circuit compartit separat per receptor | #1349, merge `0250a89b0a23af2a9180bfdfd51030052afe4d4a`; #1346 tancada sense merge i superada |

**SUPERADES PARCIALMENT PER aquesta revalidació** les fotografies del 18–20/10 que descrivien tota la pantalla PACK o el circuit per receptor com a absents de main. Les PR #1006/#945 continuen obertes amb altres deltes; no es declaren fusionades en bloc. Es manté l'històric i les seves proves vinculades als SHA originals.

## 4. Defectes resolts i comportament resultant

### 4.1. Compartit PACK/GRUP: correcció autenticada abans de la represa

La primera correcció #1387 substitueix, només per a correccions, la represa prematura per `resumeForConfirmation()`. Token, sessió, CSRF i expiració es validen abans de mutar consentiment. Un consentiment no intentat es revoca abans de rellegir el scope SIF: un 503 o canvi de saldo no el deixa resumible.

Una petició ja intentada conserva receptor, selecció, import i `request_key`. Una represa vàlida renova només el nonce de transport; CSRF fals o estructura malformada no poden mutar l'intent. La recuperació fresca existent i els estats terminals continuen reutilitzant la identitat de la petició.

### 4.2. GRUP/PACK tradicionals: #1386 implementada als propietaris

Abans, els guards de camps fiscals/pagador i del marcador d'acció podien sortir abans de `confirm()`, on viu la revocació. La manca d'un nonce a l'HTML de l'error no eliminava el nonce confirmat anterior.

Ara les pàgines detecten una correcció per la presència del marcador **o** del challenge `billing_csrf`. Els arrays, camps absents i accions malformades arriben sense casts a la frontera autenticada. Els confirmadors afegeixen un paràmetre final opcional `actionValid`, compatible amb els consumidors existents. L'ordre és:

1. Validar token, identitat comercial, sessió, scope i CSRF.
2. Revocar només el nonce anterior d'aquell IDPAG.
3. Validar l'acció i les dades fiscals/pagador.
4. Crear un nonce nou només si tot és vàlid.

La política d'origen de GRUP aplica el segon pas PAY també quan el marcador és malformat però hi ha intent de correcció. PACK manté els guards d'identitat, `dni`, import i lectura autoritativa. Un `nom-titular` addicional no afecta la correcció, que utilitza el pagador explícit del formulari.

Els mètodes d'inici, consum, sessió, token i normalització dels dos confirmadors es preserven. Es conserven sessions independents, límit de vuit IDPAG i lectura de sessions antigues vigents. [Detall GRUP](2026-10-28-correccio-consentiment-grup.md) · [Detall PACK](2026-10-28-correccio-consentiment-pack.md).

### 4.3. CURS: acceptació UC019 dins de la frontera de revocació

La revisió de continuació ha trobat una sortida anterior equivalent: `assertConfirmed()` rebutjava l'acceptació comercial abans del confirmador fiscal. Una correcció B amb CSRF legítim, sobre la mateixa oferta que A, podia fallar conservant el nonce A.

La identitat immutable de l'oferta continua validada i vinculada al scope. La mateixa exigència d'acceptació exacta `'1'` s'incorpora a `actionValid`, que el confirmador vigent comprova després d'autenticar i revocar. No s'accepta una oferta omesa ni es canvia la política d'UC019. Els cursos ordinaris no requereixen aquest checkbox. [Detall CURS i proves de formularis](2026-10-28-correccio-consentiment-curs.md).

### 4.4. REGAL i garanties compartides

REGAL consumeix el challenge després de confirmar; no s'ha identificat el mateix camí de correcció autenticada reutilitzable. Se'n preserven les classes i els gates. El test de recuperació revalidat continua cobrint la seva plantilla sense activar el producte.

| Entrada/error | Resultat de la candidata |
| --- | --- |
| CSRF fals, sessió aliena o scope no corresponent | Rebuig; no revoca consentiment legítim |
| Correcció autenticada amb marcador absent/array/no canònic | Revoca el nonce anterior; 409; cap nonce nou |
| Camps fiscals/pagador arrays o absents | Revocació posterior a autenticació; 409; no es reflecteixen arrays |
| Error fiscal corregible, amb camps textuals i acció vàlida | 422 editable, sense nonce anterior utilitzable |
| CURS amb oferta UC019 i acceptació absent/array/0 | Rebuig després de revocar, quan el mateix scope i CSRF són legítims |
| Un altre IDPAG o família de checkout | Consentiment independent preservat |
| Intent compartit iniciat i resposta perduda | Mateixa petició immutable i clau; no segona ordre de cobrament |

## 5. Rutes, serveis, dades i dependències preservades

Les rutes POST continuen a `sif/config/pay-web-routes.php`: `/confirmarFacturacioAuto/`, `/confirmarFacturacioGrup/`, `/confirmarFacturacioPack/`, `/confirmarFacturacioRegal/` i `/pagamentReceptor/`. Els consumidors de pagament continuen exigint `requireConfirmed()` abans del client SIF signat. No s'han afegit rutes, serveis fiscals, gateways o flags.

La captura conserva el consentiment a la sessió privada PAY. La política comuna SIF revalida el receptor abans de congelar l'intent. El circuit per receptor manté `commercial_operation_line_recipient`, `shared_recipient_payment_request`, `redsys_payment_intent` i el settlement atòmic existent. Callback, factura quan pertoqui, CHARGE, assignacions, fons, outbox i recuperació continuen sobre les mateixes identitats. La correcció de captura no actualitza una factura emesa ni un snapshot d'ordre preexistent.

Documents PDF/QR i notificacions consumeixen el snapshot immutable i la liquidació reconciliada; no l'últim POST del formulari. Els seus workers existents no s'han duplicat. INTRANET UC069 conserva els 503 operatius i la via d'edició fiscal retirada conserva el 410.

**Manifest contrastat:** `sif/config/pay-domain-deployment.json@191a72fcebd2cc1257ab5bd2c2bc9bf11fd00738`. Els **7/7 fitxers productius canviats** ja hi consten. Els **22/22 paths únics d'includes literals directes** d'aquests fitxers existeixen al tree canònic i són al manifest. No cal un delta de manifest per a aquests canvis. Complementa l'inventari anterior de 32 WEB + 5 SIF; no és una construcció del paquet ni una prova de clausura transitiva total.

## 6. Procedència i promoció

L'[inventari anterior de 42 paths](../../05-proves-i-evidencies/UC-128/2026-10-28-procedencia.json) continua fixant la comparació `main`/`codi-drive`/`original`. Aquesta continuació no introdueix cap font llegada nova:

- **Ja consolidats i preservats:** tokens, autorització, connexions, identitat fiscal, política SIF, rutes i dependències dels consumidors.
- **Adaptats:** pàgines i confirmadors del lot, a partir de main i dels mateixos fronts propietaris. La pàgina PACK conserva el dispatch UC088 de main. La pàgina CURS conserva el document acadèmic explícit de main i la seva classe actual; no s'hi copia la versió antiga de #945.
- **Promoguts i revalidats:** les dues eines Python de #1182 i el seu workflow de governança; proves CSP/recuperació de #945 adaptades; portada revalidada amb referències històriques immutables.
- **Substituïts i no restaurats:** escriptures fiscals antigues i camí multireceptor retirat. `original/` i `codi-drive/` intactes.
- **Fora del perímetre:** suggeriments postals acadèmics i el seu possible retorn HTML; cap formulari fiscal revisat els consumeix. El normalitzador postal avançat continua ajornat.

## 7. Proves: executades, preparades i ajornades

| Comprovació | Resultat en aquesta continuació | Límit |
| --- | --- | --- |
| `node web/tests/uc087_uc128_three_checkout_static.cjs` | **30/30 PASS** | Contractes estàtics CURS/GRUP/REGAL |
| `node web/tests/uc128_billing_forms_csp_test.cjs` | **5/5 contractes de pàgina PASS** | Fonts de cinc plantilles; no navegador/CSP executat |
| `python sif/tests/test-uc128-decision-register.py` | **20/20 PASS** | Regressions documentals sintètiques del checker existent |
| Checker `--main` amb registre fixat i `--candidate` amb registre ampliat | **PASS** | Conservació íntegra del registre de main i priorització postal vigent |
| Parser AST Python del runner de formularis | **PASS** | Sintaxi Python; no ha cridat PHP |
| Inspeccions de codi GRUP/PACK i CURS | **16 + 7 comparacions estàtiques satisfactòries**, més revisió independent | No equivalen a 23 proves PHP |
| Runners PHP de GRUP, PACK i compartit; render Python/PHP | **ESCRITS / NO EXECUTATS** | Ajornament #1150 respectat |
| PHP lint, suites natives completes, HTTP, navegador, MySQL/concurrència | **NO EXECUTAT / AJORNAT** | No s'ha instal·lat un runtime per esquivar l'ajornament |
| Redsys, AEAT, PDF/QR, SMTP, hosting i release real | **NO EXECUTAT** | Cap connexió o operació real |

Els runners de sessió existents s'amplien amb camps absents/arrays, identificació, pagador invisible i marcador no canònic, amb CSRF fals/scope canviat i aïllament entre IDPAG. El runner de formularis usa sessions, plantilles, tokens i confirmadors reals, amb BD/lectors, wrapper d'autorització CURS i URLs doblats; primer comprova que el nonce A és vàlid i després comprova la seva revocació mitjançant el consumidor real. Una excepció arbitrària no satisfà el rebuig esperat.

Les regressions revaliden els límits actuals 120/121 del receptor i recuperen els casos PACK que s'ometien quan encara no era a main. Es corregeixen tres defectes de la fixture detectats per revisió: expectativa de total versus import del rebut, acceptació massa àmplia d'excepcions a la sonda i dependència del flag IDOtro de la màquina. No es declaren aquests casos PHP com a PASS sense executar-los.

## 8. Estat final del treball i passos posteriors

**Codi:** els tres defectes de continuació (GRUP, PACK i acceptació UC019 de CURS) estan corregits als propietaris i reunits selectivament amb la correcció compartida de #1387. No s'identifica cap altre pendent de codi essencial dins d'aquesta fase mínima en la revisió estàtica. La portada, regla vigent, recorregut, proves i procedència queden actualitzats en el mateix lot.

**Integració:** resta l'autorització expressa per integrar la candidata #1387. Després cal fixar el SHA real de main, comprovar que conté els blobs correctors i les dependències, i actualitzar l'estat canònic segons DEC-GOV-UC-DEV. No cal fusionar en bloc les PR antigues per portar aquests canvis. #1386 continua traçant el pendent d'integració, sense fingir que main ja està corregit.

**Configuració/dades:** no hi ha DDL ni noves variables productives en aquest lot. A la fase autoritzada posterior cal contrastar PHP/extensions, cookies i emmagatzematge de sessions PAY, origen WEB/PAY del mateix entorn, claus privades, esquema i migracions UC088 existents. No s'han inspeccionat ni modificat secrets del hosting.

**Proves postpujada:** reprendre #1150 amb els runners de confirmació i render, HTTP dels marcadors i arrays malformats, dos IDPAG, scope canviat, caiguda SIF i represa d'intent. Després verificar concurs/replay MySQL, mateix DS_ORDER/request_key, cap doble factura/CHARGE i recuperació de documents/notificacions. Els gates i la qualificació fiscal especial continuen subjectes a les seves decisions.

**Històric:** la fotografia de la primera auditoria que deixava #1386 i portada/tooling sense implementar queda **SUPERADA PARCIALMENT PER aquesta continuació** quant a la candidata. Continua sent correcta respecte del main fixat mentre no s'integri. Aquesta distinció evita declarar UC-128 acabada només perquè el dossier o una branca estiguin acabats.
