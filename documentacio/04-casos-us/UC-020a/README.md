# UC-020a — Validar Carnet Jove · auditoria executiva (16/10/2026)

**26/10/2026 · [Integració revisada i autoritzada explícitament](../UC-020b/66-integracio-main-autoritzada-2026-10-26.md)**, PR #1317. Main entrant `46da43261…`, codi combinat provat `e4bc667a6…`; 46 documentals, 16 integració, 12 UC116, 7 addicionals, 27 Node, 5 UC013/074, auditoria43/entrypoints66 i 187 lints PASS. La nova instrucció explícita «revisa si es pot integrar la pr amb el main i si es pot integra-la» supera el bloqueig anterior per manca de confirmació. L’execució efectiva i el SHA de fusió es verifiquen a la PR; les notes datades de branca inferiors són històriques. Proves d’entorn, DDL, flags i desplegament continuen separats.

**26/10/2026 · estat vigent de consolidació, [dossier 65](../UC-020b/65-provider-canonical-lliurament-i-barrera-cobrament-2026-10-26.md):** provider canònic de sis hooks i lliurament UC020b pel worker existent completats al codi `9c128ec3cab8a7b4bb7e5b8487b8b73f0b58c4f2`, sobre `main@33f16191…`, PR #1317. Barrera central a banc/factura/pagament/fons; línia pública neutra del descompte. **46/46 runners documentals (provider 117), 16/16 integració (preview66), 12/12 UC116 (359), 7/7 regressions addicionals, 27/27 Node i 110/110 lints PASS.** Manifest PAY 1121 paths presents; totes les entrades de main preservades. Dels 49 paths protegits, 36 idèntics i 13 adaptats amb traça. **Desenvolupament complet en branca dins l’abast aprovat; integració a main, dades antigues i verificació d’entorn separades i pendents.** Cap DDL, flag operativa, grant real, SMTP, purga real, FTP o desplegament. Les afirmacions datades inferiors que deixaven provider/lliurament sense codi queden SUPERADES PARCIALMENT PER aquest dossier; les altres notes conserven exclusivament el seu SHA.

La regla de no reacceptació es refereix a la revisió documental UC020b/UC116; es conserva el contracte específic de CJ i els seus errors tècnics/fallback aprovats.

## Estat vigent postmerge — 16/10/2026

**IMPLEMENTADA I DOCUMENTADA A `main`** des de la [PR #1013](https://github.com/orgmeriemprismacat-del/verifactu/pull/1013), merge `b3673d625adf2ded061e26f5eda278ae0b26a674`. La validació del Carnet Jove (CJ), el fallback a Alumne PrisMa (AP) només davant denegació definitiva, la reconfirmació de tipus/import, el POST fail-closed amb pricing OFF i la correcció `mysqli_stmt->num_rows` estan integrats. **PASS CLI sintètic 31/31 preview, 48/48 POST; lints PHP 7/7; wiring JS 38/38 + 20/20.** **NO VERIFICADA** encara en MySQL/HTTP/SOAP real, ni desplegada. Sense migracions o flags. Els estats de «DRAFT/NO MAIN» de les seccions inferiors són **talls històrics SUPERATS PARCIALMENT PER** aquest merge; es conserven per traçabilitat. Llegir [l'auditoria postmerge](../../05-proves-i-evidencies/UC-020a/2026-10-16-postmerge-1013.md) abans de donar cap GO operatiu.


**ESTAT: PARCIAL / NO-GO**. Aquest dossier és un nou document específic revalidat, no una promoció automàtica de la fitxa històrica. No certifica hosting, cobrament o factura; no autoritza merge, FTP, migracions o flags.

## 1. Baseline i governança

- Repositori: orgmeriemprismacat-del/verifactu.
- main revisat: **16e9b300680c1b1f8705ab7a26aabe5f6165d6f8**; no confondre main amb producció desplegada.
- AGENTS.md: blob c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3.
- Protocol de decisions: blob cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da; registre a main: blob 088fe59cccbf3d1bdc1db92927956c9ff2f41dad.
- [Fitxa històrica UC-020a](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-020a.md), blob 69d7f39966eaae09c6ac584ae48284c3fdd4f6a3; [UML històric UC-020a](../../../documentacio-pendent-validacio/07-uml-integrat/uc-020a-validar-carnet-jove.md), blob 5cb2676829f88a394b60af27c452004be04024ba. Es mantenen en històric: classificaven l'API i el text com a pendents i no acrediten runtime o E2E.
- Dossier [UC-020 base](../UC-020/README.md), blob 55b99a9cabdbfbedda6cb44044e224c9c1b25f1c, i fitxa uc-020.md; #940 és una auditoria parcial en branca.
- Front implementador de la regla de fallback: **[PR #963](https://github.com/orgmeriemprismacat-del/verifactu/pull/963)**, HEAD pin ca179c0d8b96e835677a244196a9e8fadee17728, DRAFT no fusionada. Aquest lot és **apilat sobre #963**: només prova executada + documentació; no crea implementació competidora.

## 2. Objectiu i regla de negoci

Validar realment el dret a **Carnet Jove** per a una alta de curs, seleccionar una tarifa vigent aplicable i assegurar que la decisió i l'import siguin revalidats al POST, abans de reservar IDPAG i modificar inscripcions. Una verificació no genera per si sola factura, cobrament ni registre AEAT.

- Concessió explícita del proveïdor: es pot considerar la tarifa Carnet Jove configurada si compleix la resta de condicions i s'ha reconfirmat.
- Denegació definitiva: consultar automàticament dret **Alumne PrisMa**; si és elegible, seleccionar tarifa AP; si no, tarifa ordinària. No acumular opcions incompatibles.
- Error tècnic, SOAP no disponible, retorn desconegut, manca de configuració o comprovació documental pendent: **no equival a denegació**; bloquejar la confirmació fins a recuperació/reintent.
- Aquesta correcció prové de **DEC-UC020-FALLBACK-2026-10-16-01**, acordada i documentada a #963, però **no incorporada a main**. La regla llegida «denegació CJ → ordinària immediata» queda **SUPERADA PER** aquesta decisió quan la PR corresponent s'integri. No alterar retroactivament cap històric fiscal.
- La menció històrica «API/verificació pendent» està parcialment superada per l'adaptador PHP que ja existeix a main; l'API concreta del proveïdor, l'evidència d'entorn i els textos visibles segueixen pendents de verificació.

## 3. Recorregut real i recuperació

1. **Entrada WEB**: pagina_inscripcions.php, InscripcioCurs.php i js1619773569/mostrarInscripcions.min.js recullen curs, edició, document i check Carnet Jove. El navegador mostra import candidat, mai autoritat fiscal.
2. **Preview**: ajax/calcularPreu.php consulta WEB.preu i WEB.descomptes amb preu/edició/vigència i inclou inc/buscarAlumneCarnetJove.php per al dret CJ; l'adaptador fa SOAP amb mètode usuariExistent i dades de configuració privades. El resultat és una cadena amb camps separats per barra vertical, no una concessió fiscal. Actualment el preview porta doc per GET: revisar logs/privadesa amb el front JS.
3. **Denegació**: la branca corregida de #963 distingeix false explícit de null, format inesperat o error. Només el false real permet continuar el bucle fins a inc/buscarAlumnePrisMa.php, i després ordinària si tampoc hi ha elegibilitat. La tarifa AP no és percentatge fix: és descomptes.PREU per a TIPUS=1 i criteri de curs/edició.
4. **POST**: ajax/enviarInscripcio.php rep tipusDescompte i imports candidats. Quan CourseRegistrationDevActivation::pricingFromEnvironment() està ON, invoca inc/CourseRegistrationPriceGuard.php, que rellegeix base, tarifa i elegibilitat a servidor abans de reservar IDPAG, correu i INSERT. #963 força reconfirmació de TIPUS diferent amb COURSE_DISCOUNT_CHANGED_RECONFIRM i d'import diferent amb COURSE_PRICE_CHANGED_RECONFIRM.
5. **Persistència i notificació**: si supera el guard, la WEB reserva IDPAG i pot inserir inscripcions amb TIPUS_DESC, VALID_DESC, A_PAGAR i camps d'identitat/edició. L'alta té correus WEB amb guard SMTP DEV, però no s'ha executat cap enviament ni confirmat outbox propi d'UC-020a.
6. **Consum econòmic posterior**: confirmació i pagament WEB/PAY, Redsys, callback, worker i documents SIF són altres passos; els dominis PrismaStudentDiscountPolicy i LegacyCourseInvoicePayloadBuilder existeixen però **no acrediten** una factura Carnet Jove E2E ni la redacció final del concepte fiscal.

**Recuperació**: quan SOAP no respon o és inconcloent, el preview de #963 dona 503 i no concedeix CJ ni força AP; reintentar només després de restaurar la dependència. Preu/tipus modificats exigeixen previsualitzar i confirmar novament, sense IDPAG/INSERT. No reobrir P05 per aquesta UC: el handler canònic sendMsgValidatCurosDescomptes.php segueix amb 503 i depèn d'UC-019/UC-116 i #900/#906. No restaurar escriptures de l'antic P05.

## 4. Defecte detectat fora del lot executable: guard OFF

**Ruta**: web/ajax/enviarInscripcio.php, blob main e07c92e348e414e16296e76194e1a8450722facd, aproximadament línies 257–401.

Quan CourseRegistrationDevActivation::pricingFromEnvironment() és **false**, el bloc alternatiu conserva valors de preu i tipus del POST i només fa revalidació d'elegibilitat/tarifa al cas TIPUS_DESC=1 (AP); **TIPUS_DESC=2 (Carnet Jove)** no invoca el validador servidor ni el SOAP. Per tant, sota aquesta configuració existeix una via potencial de tarifa CJ no acreditada per servidor. El fitxer de configuració CourseRegistrationDevActivation.php blob 18ebe5c985643045cec64459ca199edb69efc1c7 permet OFF explícit a DEV i és opt-in fora DEV. La mera integració de #963 en el guard no tanca aquesta via quan està OFF.

**Pendent del propietari #900**, que ja modifica enviarInscripcio.php: introduir un bloqueig/validació CJ fail-closed també quan pricing està OFF, sense anul·lar els controls de la resta d'opcions; prova controlada pricing OFF + TIPUS_DESC=2 + POST amb import manipulat + CJ no verificat/error SOAP ha de rebutjar abans de reserveIdPag, SMTP i INSERT. Aquest defecte és una **troballa estàtica**, NO una reproducció E2E executada. No s'obre implementació competidora en aquest fitxer.

## 5. Contrast main / codi-drive / original — classificació per fitxer

| Fitxer (sota web/) | Blob main | Contrast i classificació |
|---|---|---|
| ajax/calcularPreu.php | fd75ef966e3e46aeb01c3976e94d4d0c8fbb4653 | Igual a codi-drive; original 8f532306a16cbaa97684c0286ba89afbfb0f9ab3. **ADAPTAT per #963** |
| inc/buscarAlumneCarnetJove.php | 7287d90f3a7c9d6d585e7b77ad7958ea091021a3 | codi-drive/original e83205b7a79e0162dcc2b8f37cfd50e23ee622eb (nuSOAP HTTP i credencials llegades). **SUBSTITUÏT**, nova adaptació #963 f74ba2472511d310da9dde061210f9b687c7d2b1 |
| inc/CourseRegistrationPriceGuard.php | 20e5d4f3b33f444e6aeefd56aee836d1944d6025 | Sense equivalent directe als dos arbres d'origen. **JA CONSOLIDAT a main, ADAPTAT a #963** amb blob 3dc27599f0ef36c5830e4c7a364e0f57ad710d3f |
| inc/buscarAlumnePrisMa.php | 6ee42e205412a3cc925f22a262ab527cf2558749 | Igual codi-drive; original 5f2639ba7f60ce243bd48b128cb3875410ee628f. **JA CONSOLIDAT** |
| inc/buscarAlumneJornada.php | 2ee29171f4732864d910081f929bdaffd2bb2efc | Idèntic als tres arbres. **JA CONSOLIDAT** |
| js1619773569/mostrarInscripcions.min.js | 62beec20edb7009eecb86b5b1288e2287a032c94 | Diferent dels blobs codi-drive b425a4bf8b80f14f54c3796cddaea906db20aac2 i original 73368bf3e290dc273754bffdccb78462ff913f42. **ADAPTAT per #963; pendent reconciliar amb #957** |
| ajax/enviarInscripcio.php | e07c92e348e414e16296e76194e1a8450722facd | Diferent de codi-drive 8bbb14c764ca4e576ef5da61812e7a3775a5c970 i original 2c730d9193ff36b698d341e329a8f77273e3f089. **JA CONSOLIDAT PARCIAL; correcció pendent de #900** |
| pagina_inscripcions.php | a06b1b6681b630e8329bf0ced16de50bbb11bf83 | codi-drive/original 73ed63519d737145d24f42560e7a58f580d631d4. **JA CONSOLIDAT, #957 toca el fitxer** |
| pagina_descomptes.php | 696c365cc3576dbfc514e7dab28b7fba5678a9bb | codi-drive/original 5c9380663efbc26f2f74f9717437376bd4f04ca9. **JA CONSOLIDAT**, text/configuració en entorn **PENDENT DE DETERMINAR** |

No confondre diferència amb error; no s'ha editat original/ ni codi-drive/; no recuperar nuSOAP HTTP, secrets ni escriptures fiscals antigues.

## 6. Proves PASS / FAIL / NO EXECUTAT

| Prova | Resultat | Abast |
|---|---|---|
| php -n web/tests/uc020a_carnet_jove_adapter_test.php | **PASS 22/22** (PHP 8.4.24, 16/10) | Executa adaptador real de #963, blob f74ba2472511d310da9dde061210f9b687c7d2b1 verificat per git hash-object, amb SoapClient fals i dades sintètiques. Test publicat blob ab35a0c4e0619b20837fd0f3cbf70f59fa4fd4a0 |
| php -n -l del test i adaptador | **PASS** | Sintaxi de dos fitxers locals byte-a-byte idèntics als blobs Git |
| Tests PHP/JS de #963 i suites genèriques | **NO EXECUTAT en aquest lot** | No atribuir PASS a CI sense passos executats |
| DB MySQL 8, HTTP/JS navegador, SOAP extern real, correus SMTP, IDPAG/INSERT real, PAY/SIF, Redsys sandbox, factures i AEAT | **NO EXECUTAT** | Calen dades, entorns, credencials privades i autorització de proves |

Les 22 asserts cobreixen 1 flag desactivat sense xarxa, 4 configuracions invàlides, 6 booleans de concessió/denegació, 9 formes de retorn invàlid, 1 error de transport i 1 contracte de mètode/arguments/timeout; **0 FAIL en aquesta prova**, sense inferir que l'API externa o el circuit econòmic funcionin.

## 7. Dependències i criteri de desbloqueig

- **#963**: implementació del fallback i adaptador; aquest lot s'apila a #963 i no competeix amb ell.
- **#957**: mateix JS i pàgina de formulari; reconciliar en la seva PR abans d'integrar.
- **#900**: POST enviament inscripció; registrar-hi el defecte del guard OFF i prova; no modificar fitxer en aquest lot.
- **#956**: UC-020 README; aquest dossier independent no toca aquell README.
- **UC-019 / UC-116 / #906**: descomptes documentals i P05; no eliminar 503.
- **Gates pendents**: comparar HEAD final després de qualsevol moviment de main/#963, executar suite real de #963 i regressions del POST en flag ON/OFF, provar semàntica SOAP amb proveïdor, tractar DNI al preview, verificar tarifes WEB i E2E controlada fins al cobrament/document SIF.

**No es declara UC-020a acabada**: el contracte SOAP de l'adaptador està provat de forma aïllada, però manca el bypass OFF, les proves de context i la qualificació del servei real. Aquest canvi no autoritza merge, desplegament, FTP, DDL, migracions ni flags.


## Reconciliació posterior al main@d86dbe48 (16/10/2026)
Aquest dossier conserva els SHA i estats històrics. La dependència de la correcció pricing OFF atribuïda inicialment a #900 queda **SUPERADA PARCIALMENT PER #1000@cecd1389** (parser cru + guard CJ fins i tot amb flag OFF), seleccionada en una candidata d'integració sobre el main posterior a UC107. S'inclou també la prova de preview real-file #1009 28/28 i els deltes #963. No està a main, ni verificada en entorn, ni desplegada. [Dossier d'integració](2026-10-16-integracio-selectiva-main.md).


## Addenda mysqli (candidata d'integració, 16/10)
**SUPERADA** la frase «`buscarAlumnePrisMa.php` ja consolidat» només en el sentit de compatibilitat executable: el codi existent utilitzava `mysqli_stmt->num_rows()`, igual que `calcularPreu.php` i `buscarAlumneJornada.php`. Aquesta candidata ha adaptat els tres a la propietat nativa `num_rows`; prova offline amb doble fidel **31/31 PASS**. No confirma MySQL real ni modifica l'històric anterior.
