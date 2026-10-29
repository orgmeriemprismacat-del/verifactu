# UC-020a — Tancar bypass del POST Carnet Jove · 16/10/2026

**Estat: implementat en branca dependent; NO integrat, NO verificat en entorn, NO desplegat.** Aquest document complementa el dossier específic de #974 (UC-020a/README.md) i no substitueix les fitxes històriques de documentacio-pendent-validacio/.

## Baseline i decisió

- Repositori: orgmeriemprismacat-del/verifactu. Main consultat: ac7ca979e6e9019bf425f60054038c9f60a8b6d4.
- AGENTS.md: c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3. Registre de decisions de main: 3a8a07d8228fe3ef8d6bce9ecf1ac179a369a904. Protocol: DEC-GOV-2026-10-11-01.
- Base exclusiva d'aquesta PR dependent: #990 UC-107 mutex ordinària/USOC/TALLER, HEAD 08c400e4e46245624f2dd14488b4af8942273926. No s'edita la branca de #990.
- #963 (HEAD ca179c0d8b96e835677a244196a9e8fadee17728): fallback CJ → AP → ordinària, amb DEC-UC020-FALLBACK-2026-10-16-01 **només en branca, encara no integrada a main**.
- #974 (HEAD 423019b22f148b08739bfb3d555513f582410111): test SOAP i dossier específic, apilada sobre #963. #957 edita el JS del formulari; #956 la documentació UC-020.
- No hi ha aprovació implícita de desplegament, cutover, validació fiscal o funcionalitat documental P05.

## Defecte i regla implementada

El POST WEB a web/ajax/enviarInscripcio.php executava CourseRegistrationPriceGuard::validate() només quan CourseRegistrationDevActivation::pricingFromEnvironment() era ON. Quan era OFF revalidava Alumne PrisMa (TIPUS_DESC=1) però no Carnet Jove (TIPUS_DESC=2), i podia arribar a reserveIdPag() amb tarifa CJ declarada pel client. #900 ja s'ha integrat sense corregir aquest punt; #990 inicia el mutex d'UC-107 després del bloc de preu.

**Regla de seguretat existent, ara cablejada:** un POST que reclama TIPUS_DESC=2 sempre entra al guard autoritatiu, encara que el cutover general sigui OFF. El guard comprova la selecció CJ, SOAP HTTPS amb credencials privades, tarifa de la BD WEB, tipus i imports exactes, abans d'IDPAG, correus i INSERT. Altres tipus conserven la política ON/OFF anterior i, amb OFF, la verificació AP preexistent. No s'activa cap flag.

Una denegació CJ **definitiva** només deriva a AP/ordinària després de la integració de #963 i obliga a reconfirmar el tipus i l'import canviats. Manca de configuració, SOAP fallit, resposta inconcloent o avaria no són denegació. El POST captura Throwable també per a SoapFault, allibera el mutex ja adquirit, retorna 503 si falla el servei/verificació o 409 en conflictes comercials, i no reserva IDPAG ni envia SMTP en aquests casos. No es restaura el writer fiscal antic.

## Recorregut, consumidors i efectes

Entrada: web/pagina_inscripcions.php + web/InscripcioCurs.php + web/js1619773569/mostrarInscripcions.min.js, que envia tipusDescompte, checkCarnet, DNI, curs, edició i imports candidats. Preview: web/ajax/calcularPreu.php → web/inc/buscarAlumneCarnetJove.php → AP quan és denegat (#963). POST: web/ajax/enviarInscripcio.php → CourseRegistrationDevActivation → CourseRegistrationPriceGuard → BD WEB preu/descomptes/inscripcions i SOAP usuariExistent. Si supera la validació, #990 protegeix la clau acadèmica abans de reserveIdPag(), SMTP i INSERT; més tard el pagament i la factura segueixen els circuits WEB/PAY/SIF separats. No es certifica un E2E fiscal.

## Fitxers / contrast amb les fonts

| Fitxer | Base SHA | Classificació |
|---|---|---|
| web/inc/CourseRegistrationDevActivation.php | 18ebe5c985643045cec64459ca199edb69efc1c7 | ADAPTAT: funció pura mustValidateSubmittedDiscount sense activar configuracions |
| web/ajax/enviarInscripcio.php | #990 a1f2ba3fa070d92921fcfd1160f481a2c19d708f | ADAPTAT SOBRE #990: gate CJ i Throwable, preservant el mutex |
| web/tests/uc020a_pricing_off_gate_test.php | nou | PROVA NOVA |
| web/tests/course_registration_price_guard_wiring_test.cjs | e8b6246c472f6e0f501fb3b5a5a191d3426b5d13 | ADAPTAT: wiring de gate CJ i signatura de USOC ja integrada |
| documentacio/04-casos-us/UC-020a/2026-10-16-post-pricing-off.md | nou | COMPLEMENT DOCUMENTAL |

La matriu completa main/codi-drive/original de CJ/AP/preview/JS i els blobs antics són al dossier #974. La divergència del codi canònic respecte de l'origen és legítima pels controls WEB/SIF i #990: no copiar nuSOAP HTTP, secrets ni escriptures antigues. La frase històrica «CJ evita el guard amb pricing OFF» queda **SUPERADA PER aquesta correcció NOMÉS després d'integrar-la**; l'històric es conserva.

## Proves i límits

- PASS local: PHP 8.4.24, php -n web/tests/uc020a_pricing_off_gate_test.php: **21/21 casos purs**, pricing ON/OFF, CJ com cadena/int/float, tipus alternatius i defaults WEB-DEV/PROD; php -n -l de l'activation i el test: PASS. Sense SOAP, xarxa, MySQL ni dades personals reals.
- PASS local independent de l'adaptador CJ de #974 apilat sobre #963: php -n web/tests/uc020a_carnet_jove_adapter_test.php, **22/22 proves**, PHP 8.4.24; php -n -l dels dos fitxers PASS. SHA de l'adaptador f74ba2472511d310da9dde061210f9b687c7d2b1 i del test ab35a0c4e0619b20837fd0f3cbf70f59fa4fd4a0 comprovats exactament. Sense xarxa/BD; no equival a proveïdor real.
- Revisió estàtica exigida sobre els blobs de la branca: gate que obliga a CourseRegistrationPriceGuard::validate() davant reserveIdPag(), captura Throwable, respostes 409/503, bloc UC-107 preservat.
- Prova negativa PENDENT HTTP/MySQL: pricing OFF + TIPUS_DESC=2 + carnet desactivat/SoapFault o import manipulat rebutja abans d'IDPAG, SMTP i INSERT. Prova positiva: SOAP true amb tarifa vigent i import exacte. Regresions #963 de false→AP/ordinària, errors inconclusos i reconfirmació; i de #990 de concurrència.
- NO EXECUTAT: node sobre checkout complet, lint de POST íntegre en runner, SOAP proveïdor real, BD, navegador, SMTP, Redsys, AEAT, E2E i hosting. No inferir PASS per CI de workflows amb steps no acreditats.
- En entorn: WSDL HTTPS i credencials privades pròpies, tarifes de test, privadesa del DNI enviat per GET al preview, resposta del proveïdor, concurrència i custòdia documental.

## Dependències abans de la integració

1. Validar i integrar #990 amb autorització; aquesta PR està **apilada** a #990, sense fer-ne un duplicat o modificar-ne la branca.
2. Reconciliar #963 amb #957 (JS compartit) i #974; revalidar HEAD combinat, sense donar per completada la UC només perquè cada PR existeixi.
3. Executar totes les suites rellevants, incloses la prova negativa HTTP/MySQL, i verificar la resposta real SOAP abans d'obrir DEV/PRE.
4. P05 d'intranet segueix barrat amb 503 i depèn d'UC-019/UC-116: fora d'aquesta correcció, no reactivar-lo.


## Revalidació del nou mutex i replay UC-107 (16/10/2026)

La PR #990 ha avançat fins a fa5d8405af804b47b7f77efa827666231a6a28ce i mou l'adquisició del mutex acadèmic, el control d'autorització i el replay privat **abans** del guard de preu. El POST de base és el blob 1ed5040aa695d1c281ead8975a10d17ba2aa89f5.

Aquesta branca conserva exactament el nou replay Uc107EnrollmentReceipt, els controls d'origen PublicWebMutationAuthorization, el journal UC-106 i el mutex UC-107; modifica només el selector de guard CJ i la captura d'errors de preu. Com que el mutex ara està adquirit, el catch UC-020a executa **$uc107Scope->release($priceError)** abans de la resposta HTTP 409/503 i del tancament de connexió. Una excepció de cleanup passa al catch extern d'UC-107 per a revisió, no a la ruta d'èxit. No inventar PASS de concurrència.

Comprovacions estàtiques post-rebase: verificar ordre autorització/replay → mutex → validació CJ → IDPAG → SMTP/INSERT, protecció del Throwable i el release, signatures actuals WEB, i cap pèrdua de UC-106/107. Les proves MySQL, HTTP i SOAP real continuen ajornades.


## Evidència post-rebase sobre blobs GitHub (16/10, revisió final)

- `web/ajax/enviarInscripcio.php` nou blob 9fe51cd2c8854c682f8a2cdd55c9c5588e2b9ec5: **9/9 comprovacions estàtiques PASS** del recorregut autorització → mutex → guard CJ → alliberament en error → IDPAG → INSERT, incloent replay UC-107 i journal UC-106.
- Reproducció independent de **37/37 asserts estructurals del runner de wiring** sobre sis blobs GitHub exactes (POST, guard, promocions, JS, formulari i lector SIF): PASS, executada en JavaScript aïllat. **No** és l'execució de `node web/tests/course_registration_price_guard_wiring_test.cjs` ni una prova E2E.
- Reexecució PHP CLI dels blobs Git exactes: `uc020a_pricing_off_gate_test.php` **21/21 PASS** i `uc020a_carnet_jove_adapter_test.php` de #974 **22/22 PASS**, lint PHP dels quatre fitxers d'aquests tests/adaptadors PASS. No s'ha executat el POST PHP complet.
- El propietari #990 ha avançat encara a `948475e2c53193938b207dc54d0fa2a4dfeb2087`; el compare fa5→948 només toca altres fitxers (no cap dels cinc fitxers específics de #1000). No s'ha modificat ni rebasat novament el HEAD propietari per no interferir amb treball concurrent. Cal revalidació final del HEAD després de la integració autoritzada de #990.
- Workflows Actions de #1000 finalitzen `failure` sense execució de passos acreditada; **NO EXECUTAT** per a suite de CI. Sense dades reals, canvis d'entorn, deploy ni merge.

**Sense merge, desplegament, FTP, DDL, migració, secrets ni activació de flags.**


## Correcció P0 tipus POST malformat (mateixa PR #1000, 16/10/2026)

**SUPERADA EN BRANCA, NO INTEGRADA:** el cas `tipusDescompte=2spoof` permetia esquivar el guard CJ quan pricing era OFF i podia arribar al bind numèric `d`. Ara `CourseRegistrationDevActivation::parseSubmittedDiscountType()` només accepta enter/decimal canònic 0–999, sense decimals, exponent, prefix, espais, array, bool o float; retorna `null` per a qualsevol entrada no vàlida. El POST valida el valor cru immediatament després del gate d'origen i **abans de la connexió WEB, mutex UC-107, IDPAG, SMTP o INSERT**; en error respon HTTP 409 i acaba sense efectes. `Numero` rep exclusivament el valor normalitzat. El CJ canònic continua requerint el guard servidor fins i tot amb pricing OFF.

**PASS PHP 8.4.24:** `php -n web/tests/uc020a_pricing_off_gate_test.php` **48/48**, lint helper/test **2/2**. Les 21 comprovacions anteriors queden SUPERADES PER les 48 noves, no s'han de sumar. Wiring JS ampliat per comprovar l'ordre dels controls abans d'IDPAG. **NO EXECUTAT:** POST amb mysqli real/HTTP, MySQL, SOAP extern, SMTP, navegador, Redsys, SIF/AEAT, E2E i regressions UC-107 expressament ajornades. No activació, DDL ni desplegament.


## Selecció coordinada sobre main (16/10/2026)
**SUPERADA PARCIALMENT** la dependència de la PR #990 tancada sense fusió directa: UC107 mutex/replay/journal s'ha integrat via #1008/#1011 a main amb autorització de la responsable. El writer de main `1ed5040aa695d1c281ead8975a10d17ba2aa89f5` era byte-idèntic a la base que #1000 corregia. La candidata incorpora només els deltes CJ de #1000 i els tests al main nou, sense desfer la confirmació V2/UC107. Resta pendent validació HTTP/MySQL, migracions ja aprovades per altres fronts i proves d'entorn, sense fer-ne cap en aquest lot.
