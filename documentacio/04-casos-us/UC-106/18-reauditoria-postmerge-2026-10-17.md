# UC-106/18 · Reauditoria independent i regressió d'identitat de portal (17/10/2026)

## Abast, fonts de veritat i tall SHA
- Repositori: `orgmeriemprismacat-del/verifactu`; primer tall `main@1d8538ad50af6da47e3db4f64a36acf041528d50` (merge #1048). Revalidació abans d'aquesta correcció: `main@40a7c5cfae8b277d2aa4dbe923025b81388d72bb`, després del merge documental #1050. Branca de correcció basada **exclusivament** en aquest segon SHA. L'UC no es pressuposa completa.
- `AGENTS.md` blob `8ece6077a291e927a528219a3fc70a4564fadaef`; consultats el registre canònic, el protocol DEC-GOV-2026-10-11-01, les DEC/RAT-UC106, els dossiers 00–17, README, PR #933/#988/#998/#1012/#1031/#1037/#1038/#1039/#1048/#1050 i dependències #1004/#996/#1019/#1034/#1024.
- **Regles:** DEC-UC106-2026-10-16-01 (persistència ID/IDPAG sense caducitat acadèmica automàtica, no reserva de plaça; UC115 pausada), RAT-UC106-TRES-VIES-2026-10-16-01 (correu, Secretaria i portal), regla de duplicat UC107 (DNI+CURS+ANY+MES, estat 0/1; impagat inclòs). El TTL bancari UC112 és independent. No s'aprova cap nova decisió.
- **Canvi documentat ja integrat per un altre front:** #1050 va corregir l'etiqueta històrica “EN BRANCA” de #1048 al registre/dossier/README. No es reobre ni se sobreescriu aquest canvi.

## Circuit comprovat a fonts canòniques (revisió estàtica, no entorn)
1. WEB: `web/ajax/enviarInscripcio.php` (blob `981782d947158257a7cc5eabaa5846b4dd2311a0`) valida el POST i la inscripció, utilitza mutex/rebut UC107 i journal UC106, reserva IDPAG, remet correu amb enllaç i desa una sola inscripció. `USUARI` es deriva del document i no és un Moodle user ID. SMTP ambigu o postcommit incert requereixen journal/revisió, **mai una segona alta automàtica**. Les migracions de journal/rebut i la concurrència real segueixen sense verificació física.
2. Correu de còpia: l'enllaç PAY manté el mateix IDPAG. No implica cobrament confirmat ni plaça garantida. Selector `web/ajax/mostrar_pagina_pagament_automatic.php` (blob `e5f181a4ee9bdccdcb45b7213d1609af895dadd1`) revalida un token HMAC `v1` CURS, IDPAG/ID originals, tipus/estat i unicitat global. Preserva només el fallback legacy de main; no reactiva escriptures fiscals antigues.
3. Secretaria: `intranet/alumnes-mostrar-alumne.php` i `intranet/js/uc106-course-payment-navigation.js` enllacen `intranet/enllac-pagament-curs.php`, que reautentica `LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/')`, consulta per ID original i emet un token de curs només si hi ha permís, IDPAG únic, deute i producte admissible; denegació sense revelació d'identitats alienes.
4. Portal Moodle: `intranet-alumne/meus-cursos.php` enllaça `pagaments-cursos.php` i `js/course-payment.js`; `CampusPaymentSession::principal()` (blob `47cb3c1c1242886e76c48c8410e6a427e1eb1084`) exigeix sessió Moodle vigent, origen HTTPS i ID estable. `web/inc/Uc106VerifiedCampusAccess.php` (blob `e08f5e5f4c444cc146a4e7ff1b541199698f99db`) fa SELECT a WEB amb binding verificat per **matrícula**, prova+verificador, origen/ID exactes i instantània del WEB.`USUARI` i IDPAG. `obtenirUrlPagament.php` valida la mateixa relació abans d'emetre HMAC de 30 minuts; mai dedueix identitat de username, DNI, mail o conversions.
5. Errors: sense taula `uc106_campus_enrollment_binding`, sense registre VERIFICAT, prova absent, vincle revocat, instantània divergida, IDPAG compartit, producte indegut o deute nul: 409/503 o missatge neutre segons frontera, **sense fallback d'identitat**. Secretaria manté un circuit independent per recuperació autoritzada. L'estat Redsys/worker, la quarantena i la caducitat d'intenció es projecten al SIF; una petició de consulta no és autoritat bancària ni fiscal.
6. Comprovant UC107: `obtenirUrlConfirmacio.php` exigeix POST+sesskey i el mateix binding UC106. **SUPERADA PER #1053 (merge a main `04f2d65dadc08b91f0449bb32157fe5e251b5dd2`)** la limitació anterior del broker basat en username: el portal signa origen + ID estable Moodle i WEB autoritza contra el binding VERIFICAT sota lock. En detectar el merge, aquesta reauditoria elimina el filtre **de visualització** obsolet `Moodle.username == WEB.USUARI` de `pagaments-cursos.php`; el servidor segueix fallant tancat, no s'activa la funcionalitat a l'entorn. Secretaria conserva via independent.

## Matriu de procedència i classificació
| Destí / peça | Procedència contrastada (blob) | Estat i acció |
| --- | --- | --- |
| `web/ajax/enviarInscripcio.php` | `original/web/ajax/enviarInscripcio.php` `2c730d9193ff36b698d341e329a8f77273e3f089`; `codi-drive/web-actual/ajax/enviarInscripcio.php` `8bbb14c764ca4e576ef5da61812e7a3775a5c970` | **Adaptat a main** amb journal, mutex i controls nous; no retornar al legacy |
| `intranet-alumne/meus-cursos.php` | original i `codi-drive/intranet-alumne-actual` blob `f409d45f582c9b51a36d82caff2bc9448054084a` | **Adaptat i consolidat** per #1039, blob main `730f328acd6105de0515f9e091bc5f07339aae43` |
| `intranet/alumnes-mostrar-alumne.php` | versió millorada `codi-drive/intranet-actual` `83d6165b3e0fb243e475cbf5663b0dd6cc316e69`; original `dd97d9047081f26ce9765fc7250a6a9ff6b92b4b` | **Adaptat i consolidat** a main `e5963a2d16321f82285a67583d6cb6d192c30d76` |
| `intranet-alumne/ajax/cursos/obtenirUrlPagament.php` | endpoint original no revalidava en el generador el titular d'IDPAG rebut de GET | **Substituït** per nova frontera segura, blob main `500a5b5992fd0ef4dbe8c04de85e1f295843311d` |
| `web/inc/Uc106VerifiedCampusAccess.php` i DDL `web/database/migrations/2026_10_17_uc106_verified_campus_binding.sql` | #1048 blob inicial `e08f5e5f4c444cc146a4e7ff1b541199698f99db` i DDL `43ae136989621424309e1da140bbb31c23ee605d`; #1053 adapta lector a `8bfa6716f21d95dc25ba9ccb67693c07aa7792c9` | **Integrat a main**: opció `FOR UPDATE` només per l'emissor UC107, lectures UC106 preservades; DDL **no executat** |
| `intranet-alumne/js/meus-cursos.js`, `general.js`, sessions i CSS de la pàgina | JS original i `codi-drive/intranet-alumne-actual/js/meus-cursos.js` blob igual `3e836b1d944dac34d5dc949d11177c941973c704` | **Pendent de promoció/adaptació i prova de hosting**: JS antic conté `https://campus.prisma.cat` i `https://www.prisma.cat` fixos; no copiar-lo intacte a DEV/PRE ni reconduir G/P/T en aquest lot |
| `intranet-alumne/IntranetAlumne.php` legacy | original `cd54ba1ef2b36a1b320e71c11ca82ba1ad9c2ac4`, `codi-drive` `34627ef82f2502aeb47eaad95314cb43f5fe1e77` | **Substituït funcionalment per UC106 modular per al token CURS**; resta del monòlit pendent de determinar per altres circuits; diferència d'origens no prova error |
| `sif/src/Service/RedsysCoursePaymentStatusService.php` | reutilitzat pels fronts UC063/112, blob main `eb6c9b1e026c8592686b0b07f5cf101bdb2359b6` | **Ja consolidat**; correcció de cua/notificació exclusiva de #1019 **EN BRANCA**; no duplicar |

## Increment independent publicat per aquesta PR
`intranet-alumne/tests/course_payment_runtime_test.php` tenia un **test de runtime irreal**: `WEB.USUARI='student.one'` i snapshot igual al username Moodle, quan l'esquema i l'escriptor WEB desats fan servir un propietari **INT** numèric derivat del document. La prova passava sense travessar el cas que motivà #1048.

Ara el runner d'endpoint/pàgina real usa `USUARI=12345678` (enter de fixture) i `WEB_OWNER_SNAPSHOT='12345678'`, mentre l'autenticació Moodle roman `user_id=19` i `username='student.one'`. Conserva l'autorització quan només canvia el username del **mateix** ID estable i la denega quan canvia l'ID Moodle. Dos escenaris nous rebutgen una instantània del propietari alterada o un `WEB.USUARI` modificat sense actualitzar l'acreditació. El test Node estàtic vigent afegeix set invariants sobre aquests casos; no simula consulta a alumnes reals.

Cap fitxer runtime de cobrament o fiscalitat ha estat reescrit, ni s'ha modificat `original/`, `codi-drive/`, el registre de decisions en què treballa #1004, la migració preparada ni cap activació.

## Proves i gates (no sumar evidència històrica a execució actual)
- **Revisió estàtica:** verificats els blobs citats i la relació lector → HTTP → pàgina → token → selector; els tests nous modelen el tipus WEB real. Test CJS estàtic ampliat, preparat per `node web/tests/uc106_verified_binding_contract_test.cjs`; runner PHP preparat per `php intranet-alumne/tests/course_payment_runtime_test.php`.
- **Proves executades en aquest tall:** consignar únicament les comprovacions que constin executades sobre el commit de la PR; cap PASS PHP/MySQL/HTTP deduït de codi o de PR antiga.
- **Evidència històrica, no reexecutada aquí:** #1048 39 asserts V8 simulat + 16 de model SQLite; #1037 13/13 PHP selector amb BD simulada; #1039 32/32 prova HTML amb subprocessos; no equival a CI verd ni a E2E.
- **Proves ajornades, NO EXECUTADES:** PHP natiu sobre checkout íntegre si no es disposa del checkout en l'agent, Node/Python del checkout, SQL MySQL 8, concurrència, autenticació Moodle i sessions reals, SMTP, Redsys/worker, custòdia i PDF fiscal/AEAT, HTTP/hosting i E2E. Consultar UC107-FIN abans d'executar proves expressament diferides.

## Decisions/dependències i operació posterior (NO-GO)
- **Pendent de decisió operativa:** qui verifica documentalment una matrícula i un compte Moodle, referència d'evidència privada, registre de revocacions/reassignacions. #1050 ho conserva com a proposta **no aprovada**; no permetre backfill automàtic per DNI ni username.
- **Pendent de codi inter-UC:** #1053 **ha resolt a main** l'emissor UC107 per username diferent del propietari WEB, sense acreditar execució/activació física. La revocació instantània dels tokens `CourseCheckoutToken` ja emesos (TTL 30 min) requereix un contracte PAY diferent, encara pendent. No presentar la capacitat creada com a revocada per canviar només el binding.
- **Altres PR propietàries:** #1004 resta del handoff USOC/oferta secretaria; #996 bloqueig documental AP/USOC; #1019 verificació signada de notificació Redsys; no integrar implícitament res d'aquests fronts.
- **Per a validació/activació separada amb autorització:** preflight SELECT-only `UC106_VERIFIED_BINDING_PREFLIGHT_READ_ONLY.sql`; comprovar tipus, col·lacions i índexs reals WEB, preparar i autoritzar DDL de la taula, grants read-only, procediment i comptes Moodle realment acreditats, `PRISMA_CAMPUS_CONFIG_FILE`, `PRISMA_CAMPUS_EXPECTED_ORIGIN`, `PRISMA_COURSE_ACCESS_CODE_ROOT`, URL PAY del mateix entorn, secret HMAC compartit sense pujar-lo a Git i recursos JS/CSS heretats. Cap DDL, inserció, FTP, activació de flag o merge s'ha executat aquí.
- **Estats diferenciats:** DOCUMENTAT sí; IMPLEMENTAT tronc principal a main; aquest increment de fixture només **EN BRANCA**; PROVAT limitat a evidència explícita; VERIFICAT E2E no; DESPLEGAT no; UC106 global **PARCIAL / NO-GO operatiu**.


## Actualització de la reauditoria després de #1053 · mateix lot #1054
Durant la creació d'aquesta PR, main ha avançat a `04f2d65dadc08b91f0449bb32157fe5e251b5dd2` per #1053. El nou emissor WEB V2 **ja** comprova la vinculació Moodle verificable sota lock, sense exigir que `username` coincideixi amb `WEB.USUARI`. La pantalla canònica `intranet-alumne/pagaments-cursos.php`, però, encara amagava el botó de confirmació quan aquests dos valors diferien. **Defecte de visibilitat real reproduïble estàticament**: un usuari verificat podia recuperar un V2 al servidor, però no veia la possibilitat al seu portal.

Aquesta PR adapta únicament la condició de presentació: flag UC107 explícit, matrícula 0/1, IDPAG únic, tipus permesos i llistat UC106 procedent d'una vinculació verificada. Elimina l'equivalència de username **només a la UI**, sense rebaixar els controls HTTP/HMAC/WEB ni tocar l'emissor de #1053. Test sintètic d'endpoint i pàgina preparat amb `USUARI=12345678`, Moodle user ID 19 i username `student.one`: el botó V2 apareix si la flag es simula en ON, també amb curs pagat; no es mostra a un Moodle ID 20 diferent ni amb flag OFF. El test no activa cap flag real. Les proves natives no han estat executades en aquest lot i cal executar-les en checkout complet; manté tots els gates d'host.

## Evidència de regressió d'aquest tall (diferenciada de les proves ajornades)

[JSON de comprovacions i SHA](../../05-proves-i-evidencies/UC-106/2026-10-17-reauditoria-postmerge-static.json): **52/52 PASS, 0 FAIL** executades amb el motor V8 sobre el **CJS literal del commit `51256073f4d0d6605cbbe2f7222f601db1609e75`** i els blobs canònics de main després de #1053. Es van simular només `fs/path/assert`; **no** s'ha fet córrer Node CLI, cap PHP, MySQL o HTTP. Això comprova el contracte estàtic, no l'E2E del botó V2.

GitHub Actions de la mateixa PR: `38980061490` (UC106 offline) i `38980061483` (canals), amb conclusió `failure` i **0 passos per job**. No es dedueix ni un test PHP fallit ni CI verd. Els runners PHP, verificació de campus i esquemes reals segueixen preparats/ajornats, tal com exigeix el gate d'UC107-FIN. Cap migració, desplegament, secret o activació ha estat executat.

**Comprovació transversal UC107 revalidada després de #1053:** el CJS estructural literal `intranet-alumne/tests/uc107_confirmation_navigation_contract_test.cjs` (blob `5fa682ada36986de69db1a1e1a7f01c346563a3b`) s'ha executat amb V8 i adaptadors `fs/path/assert` simulats contra els fitxers de main #1053 i la pantalla de la PR: **64/64 comprovacions PASS**. No substitueix Node natiu ni els tests de recuperació ajornats UC107-FIN. Evidència JSON annexa.


## Increment UC106/18b · navegació HTML resistent a errors AJAX (sense tocar pagaments legacy)

El portal `intranet-alumne/meus-cursos.php` de main conté una carcassa HTML amb `.mainpanel`, però el nou enllaç d'autoservei abans només apareixia quan `js/course-payment.js` arribava a executar-se i injectar la navegació. Els recursos `general.js` i `meus-cursos.js` històrics no estan tots consolidats i el segon consulta `https://campus.prisma.cat/intranet-alumnes/ajax/mostrarMain.php` directament, de manera que l'accés no és robust en DEV/PRE.

**Canvi en aquesta PR:** dins el bloc autenticat original (després de `$configOk`), la pàgina ja ofereix un `<nav data-uc106-navigation>` HTML amb ruta same-origin `/intranet-alumnes/pagaments-cursos.php`. Si l'Ajax històric substitueix `.mainpanel`, l'adaptador `course-payment.js` manté la seva reinjecció anterior en el nou contingut; si falla l'Ajax, el link HTML continua navegable. No es depèn del carregament del JS històric per conèixer la ruta d'UC106. L'endpoint destí reautentica Moodle i consulta el binding acadèmic VERIFIED; l'HTML no concedeix permisos ni emet tokens.

No es copia `meus-cursos.js` ni `general.js` de manera precipitada: tenen dependències de funcions, AJAX i orígens absoluts i els consumidors G/P/T mantenen fronts propis. Aquesta modificació és **una via d'accés efectiva**, no una declaració de consolidació del portal complet. Es preserva exactament la pàgina promocionada de #1039 més aquest delta mínim, i s'actualitza el verificador `course_payment_canonical_layout_test.py` perquè exigeixi el nav explícit, HTML renderitzat només amb sessió autoritzada i manteniment de les inclusions originals.


## Correcció addicional del test de paritat de plantilla després de #1034

El verificador original `intranet-alumne/tests/course_payment_canonical_layout_test.py` només reconstruïa la plantilla d'#1039 amb `course-payment.js`. En canvi, main també havia incorporat legítimament per UC107 #1034 el bloc condicional `UC107_CONFIRMATION_RECOVERY_ENABLED` + `course-confirmation.js`. La comparació de bytes amb els blobs originals **detecta aquesta diferència just després de l'adaptador UC106**; era un fals FAIL del contracte de procedència, no una prova d'error de la pàgina.

El test ara reconstrueix tres deltes explícits sobre l'original: capçaleres, script UC106 i script condicional UC107; en aquesta PR també el nav HTML autoritzat. Continua exigint paritat exacta amb la pàgina font resultant, sense promocionar un HTML genèric ni ignorar les diferències. Afegeix comprovacions de render de la flag UC107 OFF/ON amb sessió autoritzada i denegada; la flag només es defineix al subprocess de prova, **mai al hosting**.


## UC106/18c · tall explícit de Javascript legacy cap a PRODUCCIÓ

`original/intranet-alumne/js/general.js` i `meus-cursos.js` incorporen literalment `https://campus.prisma.cat` en rutes AJAX i navegació (i `meus-cursos.js` té també un enllaç de pagament legacy `https://www.prisma.cat` per a altres productes). No són dependències canòniques revisades per a DEV/PRE. Sense un control, simplement entrar a `meus-cursos.php` des d'un entorn campus diferent podria fer consultar dades/recursos de PROD.

El PHP revisat ara **carrega aquests dos scripts només si** `$CFG->wwwroot` de Moodle és exactament `https://campus.prisma.cat` **i** la petició porta `HTTP_HOST=campus.prisma.cat`. Si qualsevol valor és absent o diferent, no s'emet cap script legacy que apunti a PROD. L'accés HTML segur a `pagaments-cursos.php` i el seu adaptador UC106 continuen disponibles després de la comprovació de sessió. És un control de *fail-closed* basat en la norma d'aïllament d'entorns d'AGENTS.md, no una activació de flag.

**Limitació intencionada:** fora del campus productiu confirmat no es mostra el llistat legacy complet; per fer-lo funcionar en DEV/PRE cal promocionar els scripts i els seus endpoints/dependències després de revalidar-los. No s'ha copiat ni editat `original/` ni `codi-drive/`, ni s'ha alterat cap handler G/P/T, cobrament o fiscalitat. El nou test de plantilla reconstrueix també aquest guard i prepara renders sintètics per DEV, PROD coherent i host falsificat, amb o sense sessió. No és una validació del vhost real.

**Enduriment final del tall:** el loader també inspecciona `SIF_ENV`: un valor explícit `development`, `test`, `preproduction` o qualsevol entorn no reconegut **bloqueja** els scripts de producció, fins i tot si host i `$CFG->wwwroot` semblen productius per error. `production` (o absència del paràmetre al campus legacy històric) conserva el comportament productiu únicament quan Moodle i Host coincideixen exactament. El test de render inclou `SIF_ENV=development` amb aparent host/origen de producció; cap entorn ha estat modificat.


## Evidència executable final i revalidació de main després d'UC-019 (17/10/2026)

**Tall de codi provat:** PR #1054 `462722ff5b096bfef41544c9d932476ad7ace3b9`, base documental/funcional contrastada amb `main@7c26dde0f0887350b9d6a53cdb06354c2c826316`. [Evidència estructurada](../../05-proves-i-evidencies/UC-106/2026-10-17-navegacio-legacy-entorns-no-db.json).

- **PHP 8.4.24 natiu, blob exacte:** `intranet-alumne/meus-cursos.php` SHA Git `ba1ca0a502d4d2c6263744cc8182d4516c9a4de0`; `php -l` PASS. Render de la pàgina amb `config.php` i `comprovarSessio.php` sintètics sense Moodle/BD: **63/63 PASS**, vuit matrius autorització, flag V2, DEV, host+origen PROD coherent, PROD sense SIF_ENV històric, origen/host divergents, SIF_ENV development amb host aparentment productiu i denegat. No es connecta a cap servidor.
- **UC106 CJS estructural literal, V8 amb adaptadors fs/path/assert:** **67/67 PASS**, combinant blobs de la PR amb main actual. No és Node CLI.
- **UC107 CJS estructural literal sobre emissor #1053 a main i pàgines de la PR:** **64/64 PASS** amb V8 i adaptadors; no és l'execució final UC107.
- **Paritat de procedència:** reconstrucció exacta de `original/intranet-alumne/meus-cursos.php` blob `f409d45f582c9b51a36d82caff2bc9448054084a`, afegint capçaleres, nav HTML autenticat, guard de scripts host/SIF_ENV, hook UC106 i script condicional UC107; coincideix byte per byte amb el destí blob `ba1ca0a502d4d2c6263744cc8182d4516c9a4de0`. La pàgina Secretaria continua sobre la promoció validada #1039, no s'ha refet.
- **Matisació necessària:** el runner Python complet de paritat i el runner PHP de pagament amb mysqli simulada estan preparats al repositori, però **NO EXECUTATS íntegrament** en aquest tall. Els PASS anteriors són els tests executats que s'hi especifiquen, sense extrapolació a MySQL, sessió Moodle real o navegador.

**Revalidació de dependències:** main ha integrat #1004 (UC019/Secretaria, merge `252cb7514c709f800c64b14638e5df1cfabff8e3`), i el selector `web/ajax/mostrar_pagina_pagament_automatic.php` és ara blob `3a3ffaa2982ef66b0c838809a2e1eea947a07e47`. Conserven els tres checks de ruta UC106: verificació `CourseCheckoutToken::verify`, comparació de l'ID acadèmic original i `NOT EXISTS` per unicitat global IDPAG. **SUPERADA PER aquest tall** la frase històrica de #1004 “pendent d'integració” per a aquesta peça; no es reescriu el seu selector ni es dedueix una prova HTTP/PAY. #1057 ha integrat un guard genèric de fonts USOC independent; #996 i #1019 continuen en PR. #1055 UC107 també roman en branca (preflight InnoDB del binding).

**Resten NO EXECUTATS / sense autorització:** DDL `uc106_campus_enrollment_binding`, provisionament de comptes Moodle→matrícula per verificació humana, secrets i grants, desplegament, FTP, flags, proves HTTP/MySQL/Moodle, navegador, SMTP/Redsys, SIF/AEAT i proves UC107-FIN ajornades. No GO fins que s'acreditin els gates físics. No s'ha fet merge.


## UC-106/19 · Preflight privat de configuració sense dependències de l'entorn (17/10/2026)

**Implementació nova, pròpia d'UC106, publicada a PR #1054 sense merge:** `intranet-alumne/scripts/uc106-runtime-preflight.php`. Només funciona en CLI i fa exclusivament `getenv`, `realpath`, comprovacions `is_file/is_readable`, extensions PHP i validacions pures; **no** carrega `config.php` de Moodle, no obre mysqli, HTTP/cURL, SMTP ni modifica fitxers/BD. La sortida JSON informa només identificadors de comprovació i booleans; no imprimeix dominis reals, rutes, credencials, tokens ni dades personals.

**Què comprova de forma conservadora:** `SIF_ENV` exacte i absència d'encreuaments amb el campus productiu, `PRISMA_CAMPUS_EXPECTED_ORIGIN` HTTPS sense ruta/port/usuari, esquema WEB coherent amb DEV/PRE/PROD o fixture TEST local, host/usuari/password presents i port vàlid, HMAC de checkout de 32 caràcters com a mínim, config Moodle llegible però **sense executar**, arrel privada de dependències fora del directori públic del portal, fitxers UC106 canònics exigits i extensions mysqli/ctype. Amb `UC107_CONFIRMATION_RECOVERY_ENABLED=1`, valida a més el HMAC de portal separat del de checkout i del de Secretaria, absència de la clau mestra WEB al campus, cURL i fitxers del broker UC107, i impedeix donar per existent un WEB TEST no aprovat. **No activa UC107 ni cap altre flag**: simplement observa el valor existent si es demana el diagnòstic.

**Contracte de resultat:** `ok=true` només significa `OFFLINE_CONFIG_ONLY`. Sempre inclou `not_verified` amb sessió Moodle real, esquema/grants MySQL, vinculació humana de matrícules i comptes, PAY/SIF/Redsys i activació. El CLI acaba amb codi **0** per consistència offline i **2** si falta alguna peça; no existeix cap codi GO d'entorn. El diagnòstic és explícitament privat i no forma part dels fitxers HTTP a publicar.

**Proves executades en aquest tall amb PHP 8.4.24:** `php -n -l` dels dos fitxers **PASS** i `php -n intranet-alumne/tests/uc106_runtime_preflight_test.php`: **52/52 PASS** amb dades completament sintètiques (sense mysqli/cURL reals), incloses denegacions d'orígens amb usuari, HTTP, ports, entorn mixt, WEB PROD en DEV, HMAC insuficient, permisos/fitxers absents, UC107 amb clau mestra aliena, HMAC d'altre canal, cURL absent o WEB TEST inexistent. CLI real sense configuració: sortida JSON de comprovacions fallides i **exit 2** esperat. Els dos SHA de blobs de codi provat són `4bf0548b24fbadfb67f40259d53c593998b0f249` i `541b7fa6413639d4396218b6dea7582e237ae8e7` (comparats amb `git hash-object` local); no equival a una prova del hosting.

**Evidència:** [resultats i límits](../../05-proves-i-evidencies/UC-106/2026-10-17-runtime-preflight-no-db.json). `.github/workflows/uc106-verified-campus-binding-no-db.yml` queda preparada per executar el test pur en CI; GitHub Actions anterior ha fallat amb `steps=[]`, per tant **CI remot no acreditat**. Les migracions, dades, credencials reals i les proves finals ajornades no s'han executat.

**Enduriment del preflight abans de publicar la versió final:** el test sintètic arriba a **52/52 PASS** afegint camps WEB només amb espais, HMAC aparentment llarg però buit, i `config.php` localitzat indegudament dins del DocumentRoot del portal. Els dos SHA versionats s'han contrastat de nou amb `git hash-object` i els lints PHP 8.4.24 són PASS. El resultat continua sent només `OFFLINE_CONFIG_ONLY`.


## UC-106/20 · Recuperació V2 condicionada i preflight del Moodle legacy (17/10/2026)

**Defecte real corregit en aquesta mateixa PR #1054:** el `pagaments-cursos.php` carregava sempre `js/course-confirmation.js`, fins i tot si `UC107_CONFIRMATION_RECOVERY_ENABLED` era OFF o si faltava `sesskey()` de la sessió Moodle. A més d'un client innecessari, aquest JavaScript podia injectar navegació de recuperació al DOM sense tenir una acció habilitada. Ara el PHP només inclou aquest client quan `$recoveryEnabled` és cert, exactament el mateix criteri del botó. La pàgina continua carregant `course-payment.js` i conserva l'ID/IDPAG originals, el comprovant d'una inscripció ja pagada i l'autorització independent del POST WEB UC107. **No s'han modificat ni la HMAC ni el codi propietari de #1055.**

**Defecte de preparació tancat a `intranet-alumne/scripts/uc106-runtime-preflight.php`:** `meus-cursos.php` requereix literalment `../config.php` i `inc/comprovarSessio.php`, mentre que els endpoints canònics consulten `PRISMA_CAMPUS_CONFIG_FILE`. El preflight anterior podia tornar `ok=true` (encara que només significava configuració offline) si mancaven els fitxers legacy o si els dos portals apuntaven a fitxers Moodle diferents. Ara exigeix que ambdues rutes de configuració es resolguin al mateix fitxer real, comprova l'include d'autenticació, rebutja arrels privades que resolen al DocumentRoot del portal, i en **PROD** exigeix els dos scripts originals `js/general.js` i `js/meus-cursos.js`. En DEV/PRE aquests scripts no són requerits ni carregats: només estan adaptades i segures les pantalles/accions UC106, no el llistat legacy complet. Si una instal·lació legítima utilitza dos wrappers Moodle diferents, l'equivalència s'ha d'acreditar i decidir abans de relaxar aquest gate; no s'assumeix automàticament.

**Lliurables versionats i execucions locals** (PHP CLI 8.4.24 i fitxers `git hash-object` confrontats amb blobs de GitHub):
- `intranet-alumne/pagaments-cursos.php` blob `427230ad14d835e5cc4a46c6997faa1926e61b25`; script UC107 condicionat.
- `intranet-alumne/scripts/uc106-runtime-preflight.php` blob `cc5b2bab800b2200a9e1d14b9c7f3047aee5060a`.
- `intranet-alumne/tests/uc106_runtime_preflight_test.php` blob `e807a92ca0ebaf64cc9920470fb72e9a61b8e30e`: **58/58 PASS** de política offline.
- `intranet-alumne/tests/uc106_runtime_layout_test.php` blob `dde9c4223e632a0d1620d8bad4a3a6e5c7a2b7f8`: **22/22 PASS** del `inspectHost()` real amb carpetes temporals; inclou symlinks públics, include/config i JS PROD. L'exit 2 de `php -n` per manca simulada d'extensions és **ESPERAT, NO un GO**.
- `intranet-alumne/tests/uc106_confirmation_script_gate_test.php` blob `c6ca164078e39d151db472cdd4cc9c683b8509bf`: **22/22 PASS** de renderització de la pàgina PHP real amb Moodle/BD sintètics, flag ON/OFF, CSRF absent/buit, matrícula pagada, cap matrícula, sessió denegada i POST.
- Sintaxi `php -n -l` dels cinc fitxers: **5/5 PASS**. `web/tests/uc106_verified_binding_contract_test.cjs` executat amb motor V8 i dobles `fs/path/assert` sobre fonts literals de la PR i `main@e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`: **75/75 PASS**, **NO és Node CLI natiu**.
- El workflow `.github/workflows/uc106-verified-campus-binding-no-db.yml` prepara les dues suites noves i manté la suite real amb mysqli sintètic; **CI GitHub amb jobs `steps=[]` NO ACREDITAT**.
- [Evidència del lot 20](../../05-proves-i-evidencies/UC-106/2026-10-17-render-gate-legacy-filesystem.json).

**Estats:** codi addicional IMPLEMENTAT en PR #1054 (DRAFT), PROVAT amb aquests tests offline; **NO** s'ha verificat la sessió Moodle o la BD física, ni s'han inscrit vincles reals `VERIFIED`, fet DDL, canviat secrets/flags, desplegat o provat PAY/SIF/Redsys/SMTP. Els fronts #996, #1019 i #1055 romanen independents. **UC106 encara PARCIAL / NO-GO operatiu**.


## UC-106/21 · Guard **en temps d'execució** de l'entorn Moodle/PAY (17/10/2026)

**Buit constatat en main abans de l'increment:** `CampusPaymentSession::open()` revalidava que `$CFG->wwwroot`, el host HTTP i `PRISMA_CAMPUS_EXPECTED_ORIGIN` coincidissin, però no contrastava l'entorn SIF/PAY amb el tipus de campus Moodle. El preflight CLI UC106 ja rebutjava `SIF_ENV=development` apuntant a `https://campus.prisma.cat`, però el servidor PHP podia carregar aquell Moodle en directe i acabar generant un enllaç PAY-DEV des del campus productiu. També hi havia una discrepància de tractament: `PrismaPayUrls::base()` fa `trim(SIF_ENV)`, per la qual cosa el valor `production ` hauria seleccionat PAY-PROD encara que una comparació sense normalitzar l'interpretés com a no productiu.

**Correcció efectiva, a la mateixa PR #1054, sense duplicar UC107 ni l'emissor fiscal:** `intranet-alumne/inc/CampusPaymentSession.php` ara:
1. Conserva `PrismaPayUrls::base()`, però a continuació exigeix `SIF_ENV` **literal** d'entre `development`, `test`, `preproduction`, `production`. Rebutja espais, majúscules no canòniques i entorns desconeguts.
2. **Abans del `require_once` de Moodle**, exigeix que `production` utilitzi exactament `https://campus.prisma.cat`, i que cap altre entorn no utilitzi aquest origen productiu. No s'inventa cap host Moodle DEV/PRE/TEST: aquests orígens continuen sent configuracions verificables del seu entorn.
3. Valida **abans de carregar el bootstrap** que l'origen sigui un `https://` canònic amb nom de host en minúscules, sense userinfo, port, camí, paràmetres, fragment, dobles punts de domini ni alias.
4. Després del bootstrap, verifica que Moodle no hagi canviat `SIF_ENV` ni `PRISMA_CAMPUS_EXPECTED_ORIGIN`, que `$CFG->wwwroot` i `HTTP_HOST` coincideixin exactament, i manté `CampusPaymentSession::identity()` per negar sessió absent, convidat, usuari suspès o ID no canònic.
5. Retorna error genèric `CAMPUS_ORIGIN_UNAVAILABLE` amb 503 sense carregar Moodle quan la frontera falla; no mostra dades ni secrets, ni obre la BD en aquests casos. Tots els endpoints existents UC106 que criden `open()/principal()` hereten aquest guard; el circuit UC107 el consumeix sense modificar les PR #1053/#1055.

**Traçabilitat de codi exacta:** `CampusPaymentSession.php` blob `f20e520e500d38479514e1b0f4445722d3deb05c`. Nou test `intranet-alumne/tests/uc106_campus_session_boundary_test.php` blob `67457fd845eed6d0ebdc28cda17f8be58f90d3ee`. L'últim fa **65/65 comprovacions PHP CLI 8.4.24 PASS** de la classe `CampusPaymentSession::principal()` real, amb un fitxer Moodle `config.php` sintètic separat per subprocess: DEV/TEST/PRE/PROD admissibles amb host coherent; denegacions productiu↔no productiu **abans** de carregar Moodle, espais a `SIF_ENV`, origins HTTP/ports/usuari/path/query/fragment/noms malformats, discrepància de host/CFG, mutació de variables al `require_once`, convidat, suspès, ID Moodle invàlid i config absent.

**Reexecució local independent (sense serveis):** `php -n` sobre els quatre runners d'aquest lot = **65 + 58 + 22 + 22 = 167/167 comprovacions PHP PASS**; set lints PHP revisats PASS. Contracte CJS UC106: **81/81 PASS amb V8 i adaptadors `fs/path/assert` sintètics** sobre blobs GitHub exactes i `main@489c2bcff4a1dae1b95c369c171e817f199a1142`; UC107 transversal: **64/64 PASS** amb el mateix mètode. **No es presenta això com Node CLI natiu ni com E2E.** El workflow offline de la PR prepara `php -n intranet-alumne/tests/uc106_campus_session_boundary_test.php` i el lint corresponent; els jobs de GitHub Actions continuen sense execució de passos (`steps=[]`), no es declara CI verd.

[Evidència de comprovacions d'entorn en runtime](../../05-proves-i-evidencies/UC-106/2026-10-17-runtime-campus-origin-boundary.json).

**Estat independent:** afegit i **PROVAT LOCALMENT EN PR DRAFT**, **NO INTEGRAT A MAIN**, ni verificat amb Moodle real, credencials o BDs reals. Es mantenen els gates no superats: aprovació/verificació humana individual dels vincles acadèmics, migració i grants, fitxers legacy complets DEV/PRE, revocació immediata de bearers `v1` pendents de contracte PAY, #996/#1019/#1055, SMTP/TPV/SIF i E2E. Ni merge, ni FTP, ni DDL, ni canvis de flags, secrets o dades.


## UC-106/22 · Revalidació final del tall de codi, sense E2E (17/10/2026)

**Barrera runtime consolidada en PR #1054:** `CampusPaymentSession::open()` no sols impedeix combinar Moodle productiu amb PAY-DEV/PRE/TEST o Moodle no productiu amb PAY-PROD; ara exigeix `SIF_ENV` amb valor literal exacte per evitar que el `trim()` de `PrismaPayUrls::base()` permeti la configuració `production ` com a PROD fiscal mentre el validador la tracti de no productiva. Valida l'origen HTTPS canònic, components URL i hostname **abans** del bootstrap Moodle, i comprova després que cap configuració no hagi alterat SIF_ENV o l'origen. **Sense nova variable, decisió o bypass d'identitat**: usa les decisions d'aïllament d'entorns ja vigents.

**Darrer enduriment de configuració (propi d'UC106):** el preflight privat exigeix que l'HMAC específic de recuperació UC107, si el flag ja està ON, tingui 32–4096 bytes **i no sigui només espais**; continua prohibint compartir-la amb la clau de checkout, tenir la clau de Secretaria o la mestra WEB al portal. Això **no canvia** la HMAC ni l'emissor UC107; només evita donar un fals `OFFLINE_CONFIG_ONLY` per una clau clarament invàlida.

**Blobs revisats exactes:**
- `intranet-alumne/inc/CampusPaymentSession.php` — `f20e520e500d38479514e1b0f4445722d3deb05c`.
- `intranet-alumne/tests/uc106_campus_session_boundary_test.php` — `67457fd845eed6d0ebdc28cda17f8be58f90d3ee`.
- `intranet-alumne/scripts/uc106-runtime-preflight.php` — `52bcfd475bf420b2068ccf8a9771aa47265c3c0f`.
- `intranet-alumne/tests/uc106_runtime_preflight_test.php` — `11d7d7fcc39f717887cb95df68172d327e0dcd54`.
- `web/tests/uc106_verified_binding_contract_test.cjs` — `b68552af6d267939462dc640600181481a5d4e4b`.

**Proves efectuades sobre fitxers coincidents amb aquests SHA (PHP 8.4.24, `-n`, exclusivament fixtures):** principal Moodle runtime **65/65 PASS**, preflight configuració **59/59 PASS**, `inspectHost()` de carpetes temporals **22/22 PASS**, renderitzat condicional UC107 **22/22 PASS**, total **168/168 comprovacions natives PHP**, més **7/7 lints PHP PASS**. Contracte estàtic UC106 literal executat en V8 amb `fs/path/assert` simulats sobre blobs GitHub **83/83 PASS**, contracte UC107 **64/64 PASS** de l'anterior tall revalidat, **no Node CLI natiu**. [Evidència actualitzada](../../05-proves-i-evidencies/UC-106/2026-10-17-runtime-campus-origin-boundary.json).

**NO PROVAT / NO GO:** les Actions del repositori segueixen mostrant `failure` amb `steps=[]` (cap pas de prova). No hi ha confirmació de domini Moodle físic de DEV/PRE, comptes reals, DDL/grants de vinculació, dades `VERIFIED` individuals, navegació HTTP, pagaments Redsys ni AEAT. Tampoc s'ha resolt el contracte pendent per invalidar immediatament un bearer de pagament `v1` ja emès. Ni PR integrada, ni FTP, ni migracions, flags, secrets o dades modificades; `main` manté el seu propi SHA.


## UC-106/23 · Consolidació selectiva dels recursos visuals del canal alumne (17/10/2026)

**Defecte de paquet acreditat al codi de main:** `intranet-alumne/meus-cursos.php` ja referenciava `/intranet-alumnes/css/general.css`, `forms.css`, `table.css`, `table-responsive.css`, `alerts.css`, `modals.css` i `meus-cursos.css`, però el directori canònic `intranet-alumne/css/` no existia. L'original inclou a més `@import url(variables.css)` al fitxer general. En absència d'aquests fitxers al hosting, la pàgina podia tenir enllaç UC106 autenticat però no els estils del portal històric. Per tant, la mera integració del PHP no acreditava un canal visual complet.

**Implementació efectiva a la mateixa PR #1054, amb propietat exacta:** promoguts només els set CSS usats per aquesta pàgina, `css/variables.css` i `img/sidebar.jpg` de `original/intranet-alumne/`, sense copiar la resta de recursos ni cap `js/general.js`/`meus-cursos.js` no auditat. Els set CSS que no calia modificar conserven **el mateix Git blob SHA que l'original**. La imatge també és el blob immutable `6c8e6aebbe89a85bbbf701085e70d1267c19d733` d'origen. Una única adaptació revisada a `css/general.css` (original `114bd5ac4a8cf97e75037f90691a70ac96626a4b`; destí `e66868424c06f208567c12bb63a4cd66e8ef0653`) substitueix `url(https://campus.prisma.cat/intranet/img/sidebar.jpg)` per `url('/intranet-alumnes/img/sidebar.jpg')`. Això evita carregar recursos del campus de producció quan el mateix HTML s'utilitza a DEV/PRE. La font tipogràfica pública de Google del llegat no és un endpoint PrisMa; es preserva sense suposar que estigui disponible al navegador.

**Inventari i proves:** `intranet-alumne/config/uc106-channel-module.json` **v7**, amb mapes dels nou fitxers i el seu estat `PROMOTED_SELECTIVELY_IN_PR1054_NOT_IN_MAIN_NOT_DEPLOYED`; `intranet-alumne/tests/uc106_css_assets_contract_test.cjs` usa `node:crypto` per comprovar SHA de blobs Git, comparació byte a byte entre original/destí (incloent JPEG), la substitució exacta a `general.css`, els set `<link>` de la pàgina i les URLs dels subrecursos. El runner està afegit al workflow UC106 però, mentre GitHub Actions no executi passos, **no es declara PASS funcional de Node ni asset carregat al navegador**. Sí s'ha executat `node --check` natiu sobre el fitxer amb SHA `d6e81bc343c4ae42db56d23a35fd154d9b079c5c`: **PASS de sintaxi**, no de la suite completa.

El preflight privat UC106 exigeix ara que els nou recursos siguin llegibles, tant a PROD com a DEV/PRE. Dos dels casos negatius nous simulen manca de `variables.css` i manca del JPEG. **Proves reexecutades nativament sobre els blobs GitHub exactes:** `php -n uc106_runtime_preflight_test.php` **62/62 PASS** i `php -n uc106_runtime_layout_test.php` **24/24 PASS**, amb 2 lints PASS; s'han tornat a executar també `uc106_campus_session_boundary_test.php` **65/65 PASS** i `uc106_confirmation_script_gate_test.php` **22/22 PASS** (sense canvis de les seves fonts). **Total reexecutat en aquest tall: 173/173 comprovacions PHP locals PASS.** El contracte UC106 CJS literal, executat amb V8 i adaptadors de fitxers, incorpora 8 asserts de recursos i passa **91/91**; aquesta execució no és Node CLI natiu.

**Evidència amb blobs fixats i limitacions:** [CSS, foto i proves de paquet](../../05-proves-i-evidencies/UC-106/2026-10-17-canonical-css-assets.json). Es mantenen pendents el Moodle `config.php` i `comprovarSessio.php` externs al repositori, el JavaScript històric de PROD i les seves dependències, la verificació manual Moodle–matrícula i les migracions/ACL WEB, l'execució de Node sobre el paquet i les proves físiques HTTP/SQL/PAY/SIF/Redsys/SMTP. **No s'ha fet merge, FTP, desplegament, activació ni canvi de dades/secret/flag; UC106 global NO-GO operatiu.**


## UC-106/24 · Shell de Moodle autònom en DEV/PRE/TEST, conservant PROD (17/10/2026)

**Defecte de desplegabilitat prèvia:** el fitxer canònic `intranet-alumne/meus-cursos.php` s'havia promocionat, però executava incondicionalment `require('../config.php')`, `session_start()` i `inc/comprovarSessio.php` del portal antic. Aquest include llegat importa i deserialitza objectes de `Usuari`, `IntranetAlumne`, classes de connexió a BDs històriques i altres serveis; en DEV/PRE/TEST, on per seguretat ja no es carrega el JS antic amb URLs rígides de PROD, aquestes dependències no són necessàries per mostrar el nou enllaç verificat als pagaments. El preflight el marcava com a requisit de tots els entorns: era un bloqueig real de paquet, no un test d'operació.

**Implementació sense duplicar cap servei propietari:** `meus-cursos.php` ara discrimina `SIF_ENV` amb literals exactes:
- **development / preproduction / test:** exigeix `inc/Uc106StudentShellAuth.php` canònic nou; resol `PRISMA_COURSE_ACCESS_CODE_ROOT` fora del directori públic, carrega exclusivament `inc/PrismaPayUrls.php` privat i `inc/CampusPaymentSession.php`, i exigeix una identitat Moodle viva mitjançant `CampusPaymentSession::principal()`. No requereix `inc/comprovarSessio.php`, no deserialitza cap objecte legacy ni obre MySQL. Mostra l'enllaç HTML `/intranet-alumnes/pagaments-cursos.php`, que al seu torn revalida les vinculacions individuals `VERIFIED` abans d'emetre cap HMAC de pagament. Aquest shell **no** mostra tot el llistat/funcions del monòlit antic a DEV/PRE.
- **production**, així com entorn històric sense `SIF_ENV`: conserva el bootstrap i la sessió original, ara amb rutes ancorades a `__DIR__` (`../config.php` i `inc/comprovarSessio.php`) perquè no depenguin del directori de treball del PHP que inclou la pàgina. El JS de cursos antic només es carrega quan coincideixen exactament Moodle, host i entorn productiu/legacy previst. Aquest canvi **no** elimina els prerequisits PROD ni afirma que estiguin provisionats.
- **Entorn buit no és un GO:** es conserva el mode històric a nivell de shell PROD, però `CampusPaymentSession` dels endpoints i el preflight CLI exigeixen un `SIF_ENV` explícit i legítim abans d'habilitar pagaments. Qualsevol valor desconegut, amb espais o majúscules incorrectes falla abans del bootstrap i **sense caure a la sessió legacy**. Cap implementació automàtica Moodle→WEB.USUARI.

**Preflight i paritat adaptats:** `Uc106RuntimePreflight` inclou el nou helper a l'inventari públic, exigeix `../config.php`, l'include legacy, correspondència real amb `PRISMA_CAMPUS_CONFIG_FILE` i `js/general.js`/`js/meus-cursos.js` **només per a PROD**. A DEV/PRE/TEST només cal el helper modern i la configuració Moodle corresponent, no els objectes de sessió serialitzats. `course_payment_canonical_layout_test.py` conserva el SHA de l'HTML original i reconstrueix additivament l'autenticació específica, els scripts UC106/107, la navegació i el guard d'origen; el fixture té ara un doble modern autoritzat/denegat i el doble legacy de PROD. No s'han modificat `original/` ni `codi-drive/`.

**Blobs exactes del codi i tests publicats a la PR #1054 (no fusionada):**
- `intranet-alumne/meus-cursos.php` `62c9d1a0f2b8459109aa64e265b8a2f88387bead`.
- `intranet-alumne/inc/Uc106StudentShellAuth.php` `f93d773ab4ea91d7f1ad71e20532ecd99d749704`.
- `intranet-alumne/tests/uc106_student_shell_mode_test.php` `288eaf74001a5a0cd108cb01e6770264356a273e`.
- `intranet-alumne/scripts/uc106-runtime-preflight.php` `57263b5ef29f7d665c1005bcf65745195931dbca`.
- `intranet-alumne/tests/uc106_runtime_preflight_test.php` `870db607448440213c9a6c98aa155cb85500b67c`.
- `intranet-alumne/tests/uc106_runtime_layout_test.php` `54976188edc00578a69a77edf6295f7735f77bb1`.
- `intranet-alumne/tests/course_payment_canonical_layout_test.py` `d9a5702a41be91471feba6fd4d83d72abb93975e`; prova preparada, no executada íntegrament en aquest lot.

**Proves realment executades:** PHP 8.4.24 amb arxius locals SHA idèntic als blobs GitHub: `uc106_student_shell_mode_test.php` **55/55 PASS** (real HTML, helper i sessió Moodle reals amb config per subprocess sintètica); `uc106_runtime_preflight_test.php` **64/64 PASS** (política sense IO); `uc106_runtime_layout_test.php` **24/24 PASS** (`inspectHost()` amb carpetes temporals); `uc106_campus_session_boundary_test.php` **65/65 PASS** (Moodle/entorns sintètics); `uc106_confirmation_script_gate_test.php` **22/22 PASS**. Total **230/230 comprovacions PHP natives PASS**; **8/8 lints PHP PASS**. El test de paritat Python i la suite completa Node/crypto dels CSS continuen preparats però **NO EXECUTATS**; els asserts estàtics CJS nous són codi publicat, no impliquen que GitHub Actions sigui verd. [Evidència específica](../../05-proves-i-evidencies/UC-106/2026-10-17-student-standalone-shell.json).

**Estat final independent:** l'entrada d'UC106 és ara autònoma en codi en DEV/PRE/TEST només per navegar al pagament d'una matrícula existent; l'endpoint real exigeix binding verificat i també la taula/grants físics que **no** s'han creat ni validat. El portal PROD antic manté dependències externes. Resta pendents l'alta/verificació individual humana del binding, DDL, permisos, el JS/AJAX històric, PAY/SIF/Redsys/SMTP, E2E i les decisions de revocació dels tokens ja emesos. Cap merge, FTP, hosting, flag, secret o dada real alterat.


## UC-106/25 · Reauditoria del tall main i correccions de guard i de pantalla (17/10/2026)

**Fonts i SHA revalidats:** main 489c2bcff4a1dae1b95c369c171e817f199a1142; AGENTS.md 8ece6077a291e927a528219a3fc70a4564fadaef; registre de decisions 1d524fe2f35e9ee732654266e356f7df650265e0; protocol cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da; PR #1054 anterior 3d4524a0cba67e6150da98678009b33afee7b142. La comparació del punt de divergència de main amb #1054 indicava 126 fitxers canviats a main i 35 fitxers a #1054, **cap path compartit**, sense atribuir integració a la PR. Aquesta comprovació no substitueix una prova funcional conjunta.

**Defecte verificat per lectura de codi:** el preflight de UC106 denegava una configuració Moodle dins del portal públic, però el runtime CampusPaymentSession::open() només comprovava que el fitxer de bootstrap fos absolut, existent i llegible. Era possible executar un PHP dins de la carpeta pública abans de validar la configuració Moodle. **Corregit dins la PR existent:** el runtime resol amb realpath() el path efectiu del config i l'arrel del portal, i rebutja que el config sigui dins del portal, fins i tot quan és el destí d'un symlink exterior, abans de require_once. No canvia identificadors, cap binding acadèmic, ni permisos fiscals. Les regressions noves cobreixen el fitxer PHP directe i el symlink.

**Segon defecte verificat:** pagaments-cursos.php anunciava recuperació de comprovant per autoservei quan el flag de UC107 era OFF o quan no hi havia sesskey(). Encara que ocultava el botó, el text prometia una acció no disponible. El missatge ara depèn de recoveryEnabled: ON ofereix recuperació V2; OFF indica recuperar-la per Secretaria. No es canvia l'API ni el protocol signat propietari de UC107. El test de render comprova OFF, ON i sesskey absent.

**Publicació efectiva (solament branca DRAFT de #1054):**

| Fitxer | Blob anterior | Blob publicat ara |
| --- | --- | --- |
| **intranet-alumne/inc/CampusPaymentSession.php** | f20e520e500d38479514e1b0f4445722d3deb05c | a4dff590fe987a8f97e670ffbdd616923962ebc9 |
| **intranet-alumne/tests/uc106_campus_session_boundary_test.php** | 67457fd845eed6d0ebdc28cda17f8be58f90d3ee | 92a6008d9e9208068893e01bb53c10f236caf8d7 |
| **intranet-alumne/pagaments-cursos.php** | 427230ad14d835e5cc4a46c6997faa1926e61b25 | 231ea88ac23b701eea309baee798ba92eb19c318 |
| **intranet-alumne/tests/uc106_confirmation_script_gate_test.php** | c6ca164078e39d151db472cdd4cc9c683b8509bf | 6862a1a8416bd8b674c6834cce1747d3c78a2e21 |

Commits publicats en aquesta mateixa PR: 54ac605f157a3fd438947415b0392afab9a0b76e, 8d9f36cf3a0d844eb8656b3752dbfecb6f062cce, 718f851882988ab9ab65509536aa3ae8ce4579f6 i dd035dbcca5681fd7ba825562b14421763733cd9. Evidència estructural addicional: [16 comprovacions i SHA exactes](../../05-proves-i-evidencies/UC-106/2026-10-17-guard-bootstrap-i-missatge-recuperacio-static.json).

### Classificació actual dels fitxers del recorregut

| Fitxers i procedència | Classificació i límit del tall |
| --- | --- |
| **web/ajax/enviarInscripcio.php**, **web/ajax/inscripcioDuplicada.php**, journal UC106, rebut UC107 | **Ja consolidats/adaptats a main**. Escriuen matrícula/IDPAG persistents, no la cancel·len pel sol fet de no pagar; la recuperació incerta exigeix revisió de journal/rebut i no una segona alta. Sense prova del MySQL/SMTP físic. |
| **web/inc/Uc106VerifiedCampusAccess.php** (blob 8bfa6716f21d95dc25ba9ccb67693c07aa7792c9), **web/inc/ExistingCoursePaymentAccess.php** (6fbe049fec621fd87de5ddac582b6bf79a75b65c) | **Ja consolidats a main**. Binding individual VERIFIED per origen+ID estable Moodle; validador econòmic i de Secretaria. El mapping antic per username és **SUBSTITUÏT** per al portal, no traslladat a cegues. |
| **web/database/migrations/2026_10_17_uc106_verified_campus_binding.sql** | DDL **ja versionat a main, no executat**. Grants, verificació humana individual i dades reals pendents. |
| **intranet/enllac-pagament-curs.php**, **intranet/alumnes-mostrar-alumne.php**, **intranet/js/uc106-course-payment-navigation.js** | **Ja consolidats/adaptats a main**. Respecten sessió/permís Secretaria i ID original. La font codi-drive de la consulta inclou millores respecte de original; ser diferent no significa ser defectuosa. |
| **intranet-alumne/ajax/cursos/contextPagament.php**, **obtenirUrlPagament.php**, **js/course-payment.js** | **Ja consolidats a main**. Selector server-side, token al fragment, guard d'IDPAG únic, estat CURS I/R i protecció de titular. |
| **intranet-alumne/meus-cursos.php** | **Adaptat a main**, font original i codi-drive mateixa SHA f409d45f582c9b51a36d82caff2bc9448054084a. Shell independent DEV/PRE/TEST i tall de JS antic només **en branca #1054**. |
| **intranet-alumne/css/** (set estils de pàgina i variables.css), **img/sidebar.jpg** | **Pendent de promoció: només #1054**. Set CSS i JPEG són blobs històrics idèntics; general.css està **adaptat** a asset same-origin, no copiat a cegues. |
| **original/intranet-alumne/js/general.js**, **meus-cursos.js** | Idèntics als equivalents codi-drive (blobs a71b2d03de391547d92e889b5b83d07230835ec9, 3e836b1d944dac34d5dc949d11177c941973c704). **No promocionats**: PROD els necessita al hosting, DEV/PRE els ometen expressament per URLs rígides de PROD. Revisió del monòlit complet **PENDENT DE DETERMINAR**, no necessari per al nou enllaç UC106. |
| **original/codi-drive IntranetAlumne.php** | Monòlits diferents, **SUBSTITUÏDA** la via de generació de token insegura en el circuit UC106; no s'afirma que totes les altres funcions antigues siguin incorrectes. |
| **web/ajax/mostrar_pagina_pagament_automatic.php** | **Ja consolidat a main** via #1037, blob actual 3a3ffaa2982ef66b0c838809a2e1eea947a07e47. Aquest SHA i estat **SUPEREN** la fotografia anterior del dossier que citava e5f181a4...; se'n conserva l'històric. |
| **sif/src/Service/RedsysCoursePaymentIntentService.php**, **web/inc/JasomNovicePaymentGate.php** | Front propietari **#996**, en branca. Documentar defectes a la seva PR; cap implementació competidora UC106. |
| **sif/public/api/redsys/course-status.php**, **sif/src/Service/RedsysCoursePaymentStatusService.php** | Front propietari **#1019**, en branca. Sense promoció alternativa. |
| **web/inc/Uc107ConfirmationRecovery.php** | #1053 integrada a main per identitat Moodle estable; desenvolupament suplementari **#1055 en branca** per preflight InnoDB. No atribuir-ne completitud a UC106. |

### Recorregut, recuperació i límits

El POST WEB produeix matrícula persistent, ID/IDPAG, rebut/journal i correu; les tres vies ratificades són **còpia per correu**, **Secretaria amb sessió i permís**, i **portal Moodle amb binding VERIFIED individual**. Aquestes vies recuperen un enllaç de pagament sobre la inscripció original, mai creen una matrícula alternativa. El consumidor PAY rellegeix IDPAG, ID, saldo, tipus i estat; un token emès és un accés al checkout i no prova de cobrament, assentament bancari ni factura. Si falla SMTP, un POST és ambigu, el token caduca, IDPAG és compartit, el binding s'ha revocat o hi ha un import inconsistent, el servidor denega i deriva a recuperació/conciliació de la matrícula original o a Secretaria. UC107 V2 és un circuit diferenciat i condicionat; la revocació d'un binding no invalida instantàniament un bearer HMAC v1 ja expedit (TTL curt separat).

**PASS en aquesta reauditoria:** 16/16 inspeccions estructurals executades sobre blobs GitHub exactes: ordre guard abans d'include, dos casos negatius versionats, inclusió condicional de JS/text UC107, política preflight i contracte de binding SELECT-only. **NO EXECUTAT en aquest tall:** els tests PHP natius amb aquests quatre blobs actualitzats; el 230/230 del dossier UC106/24 era del HEAD anterior i no es trasllada. **CI NO ACREDITADA:** cinc workflows amb failure al head anterior, jobs inspeccionats amb steps=[]; no equival a 5 fallades de proves funcionals. **AJORNATS / NO EXECUTATS:** MySQL 8 real, DDL/grants, alta o revocació real de bindings, Moodle/HTTP, JS/CSS de navegador, SMTP, PAY/SIF/AEAT, Redsys, concurrència i E2E; respectar les proves finals expressament ajornades de UC107.

**Decisions:** es mantenen DEC-UC106-2026-10-16-01 i RAT-UC106-TRES-VIES-2026-10-16-01. La proposta PROP-UC106-IDENTITAT-2026-10-17-01 continua **pendent d'aprovar el procediment de verificació real**; no s'inventa personal acreditador ni backfill. UC115 PAUSADA. **UC-106 continua PARCIAL / NO-GO**. Cap merge, desplegament, FTP, DDL, flag, dada real, secret, ni canvi a original o codi-drive.


## UC-106/26 · Postmerge #1054: HTTP Moodle, errors recuperables i consolidació selectiva #1082 (17/10/2026)

**Tall real, sense suposar merge de la darrera branca:** `main@66495067d3dc8b65868de3b5e1a017ceb46eca06` ja contenia #1054, fusionada externament amb **HEAD només `28fe95fb93d046206df76573545a9a17b5224999`** (merge `144ca013190ee80222461b051d64a0a5ffa791b0`). La branca font de treball havia continuat fins a `3f113e372e1f449d4c315d8b59233103d5a6d5c7`; **no** confondre aquest HEAD de branca amb el que realment es va fusionar. Comparats els blobs de main i de la font: 6 paths posteriors faltaven a main. La nova **[#1082](https://github.com/orgmeriemprismacat-del/verifactu/pull/1082) DRAFT** parteix de main i només reutilitza aquests 6 blobs revisats; no restaura els 30 fitxers ja integrats de #1054, cap monòlit `original/`/`codi-drive/` ni els fronts de #996/#1019/#1055. Revisió posterior de main: `a5004b1c2b1759741b6eb418a14260ee34799d68`, dos commits/fitxers nous sense col·lisió amb els sis paths del lot.

### Implementació executable, dins del propietari UC106

1. **`intranet-alumne/meus-cursos.php`**, blob candidat `6a4f1d75ba1f8bb90d51cf2627984c7fdd392050` (main tenia `ed2e3b1eda346029f770d408ea578a2676123570`): en `development/test/preproduction` qualsevol mètode diferent de GET retorna **405** amb `Allow: GET` i text genèric abans del bootstrap Moodle, sense redirecció falsa al login ni llegat. Una sessió principal denegada dóna **401** i manté el camí de login del campus; manca de configuració/codi privat, origen o `SIF_ENV` no canònic dóna **503** genèric i deriva a Secretaria, no crea un bucle de login. PROD i mode històric sense `SIF_ENV` continuen usant la sessió legacy antiga; la política HTTP nova és **només** del shell modern.
2. **`intranet-alumne/inc/Uc106StudentShellAuth.php`**, candidat `2011221a34cd53643c4a2478e5c535342dcf2477` (main `f93d773ab4ea91d7f1ad71e20532ecd99d749704`): el retorn booleà original es preserva. S'hi afegeix un paràmetre **opcional per referència** `?int &$status` per comunicar `200/401/503` sense retornar missatges de l'excepció, paths, dades d'alumnes, identitats ni claus. No hi ha nou token, matrícula, cobrament ni escriptura.
3. **`intranet-alumne/tests/uc106_student_shell_mode_test.php`**, candidat `42c8f55bd9aa2ad80b33b164619b8e63930398a2`: escenaris amb processos PHP + Moodle sintètic per GET, POST/PUT/DELETE/HEAD, absència de bootstrap en 405, status 401 d'usuaris rebutjats, 503 de host/config/secret root desconeguts, missatge segur i cap salt a l'antic PHP en DEV/PRE/TEST.
4. **`intranet-alumne/tests/course_payment_canonical_layout_test.py`**, candidat `adbeebd1dff707e3f86002bd49d2255fd38c6ee1`: reconstrucció exacta del fragment d'autenticació i denegació nous a partir de l'HTML original amb SHA fixat, mantenint els guards i la pantalla de Secretaria. No transforma ni actualitza el fitxer de referència.
5. **`intranet-alumne/config/uc106-channel-module.json`**, candidat `38ce3819d8ad24ae6393ee1a921ed587ead6f41f`, **v9**: indica expressament GET_ONLY, 401/405/503 i recuperació de Secretaria, sense declarar cap host activat. **`web/tests/uc106_verified_binding_contract_test.cjs`**, candidat `e4f8fb3f9b3fc3044680e9765aa96cdc3d0cfb88`, revalida aquests literals i la compatibilitat del manifest.

**SUPERADA PARCIALMENT PER UC-106/26** la descripció anterior que agrupava totes les denegacions del shell en un `$configOk=false` amb redirecció al login. No se supera el contracte d'identitat VERIFIED, la compatibilitat de PROD, la decisió de les tres vies, l'immutabilitat d'IDPAG ni els pendents UC107.

### Recorregut/error i cobertura real

La via de portal és Moodle viu + origen/ID estable + binding individual VERIFIED en WEB → pagament CURS del mateix ID/IDPAG original a PAY; la pantalla anterior `pagaments-cursos.php` i `CampusPaymentSession.php` ja consten integrades a main per #1054 i no s'han duplicat aquí. Aquest canvi controla **només el punt d'entrada HTML modern**, no la comptabilitat. Si el problema és d'identitat, es torna al login; si és de host/config/entorn, s'indica Secretaria. La recuperació de POST/journal/SMTP/Redsys continua amb la matrícula original i la política de reintents i revisió preexistent, **sense segona alta automàtica**. Els headers 405 eviten que una petició no-GET arribi al bootstrap Moodle.

**PASS realment executat en aquesta consolidació:** `24/24` inspeccions V8 estructurals/paritat parcial i parseig CJS amb blobs GitHub **exactes** del commit #1082 `232df874c1d45ca7e1437391b1b765c9bcd7b2f7`, `0 FAIL`, veure [JSON de la prova](../../05-proves-i-evidencies/UC-106/2026-10-17-shell-http-postmerge-source-contract.json). **No** és `php -l`, execució PHP, Node CLI, Python CLI ni E2E. Els **230/230 PHP PASS** dels apartats anteriors es refereixen a un HEAD antic; **no** se sumen com a execució d'aquests fitxers. Workflow UC106 del nou commit: [run 39012630313](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39012630313) `failure`, job `117338204177` amb `steps=[]`; no hi ha execució acreditada de les proves PHP, no declarar FAIL de negoci ni CI verd.

**Proves natives preparades, sense dades ni serveis**, després de disposar de checkout complet: `php -n intranet-alumne/tests/uc106_student_shell_mode_test.php`; `python3 intranet-alumne/tests/course_payment_canonical_layout_test.py`; `node web/tests/uc106_verified_binding_contract_test.cjs`; lints PHP corresponents i la suite UC106 ja versionada. **NO EXECUTAT/RESERVAT per la fase final autoritzada:** MySQL8/DDL/grants, procediment de verificació humana i vinculacions reals VERIFIED, HTTP/sessió Moodle física, modal Secretaria i SMTP, PAY/SIF/Redsys/AEAT, navegador i E2E. La proposta `PROP-UC106-IDENTITAT-2026-10-17-01` continua pendent d'aprovar el procediment; #996, #1019 i #1055 mantenen la propietat dels seus defectes. UC-115 continua PAUSADA.

**Estats separats:** DEC-UC106 i RAT-TRES-VIES **ACORDADES**; codi d'identitat/sessió PAY i #1054 **INTEGRATS A MAIN**; HTTP 401/405/503 **IMPLEMENTAT EN BRANCA #1082**, proves estructurals **PASS**, proves natives noves **NO EXECUTADES**, entorns **NO VERIFICATS**, desplegament **NO AUTORITZAT**. UC106 global **PARCIAL / NO-GO**. No s'ha fet merge, FTP, DDL, dades, secrets, flags ni desplegament en aquest front.

## UC-106/27 · Proves natives postmerge i dependències actualitzades (17/10/2026)

**Tall canònic comprovat:** main eedccad53b4b5a67bbdd7dc786590c71ec746fcd. #1054 és MERGED (merge 144ca013190ee80222461b051d64a0a5ffa791b0); **#1055 és també MERGED** (merge ddb0ec986ef6454883b0a17df6dc211b146ba8b5). SUPERADA PER aquesta revisió l'afirmació històrica de l'annex 26 que #1055 encara era en branca. El preflight InnoDB UC107 pertany al seu front, ja integrat: no es duplica. #996 (guard documental UC116) i #1019 (estat CURS/Redsys UC063) continuen OPEN/DRAFT amb propietat separada.

**Codi #1082 DRAFT:** 401 per principal Moodle rebutjat, 405 per mètode no GET abans del bootstrap i 503 per error de configuració/entorn, amb derivació a Secretaria i sense bucle de login; compatibilitat històrica PROD conservada. La candidata actual és un increment sobre main, sense restaurar original ni codi-drive, sense tocar cobraments, fiscalitat, alta acadèmica o migracions.

### Proves executades en aquest tall, amb fitxers PHP reals

S'han copiat byte a byte els dos fitxers canònics de la candidata i s'han verificat els hashes Git locals amb els blobs de GitHub:

| Fitxer funcional | Blob Git exacte |
| --- | --- |
| intranet-alumne/meus-cursos.php | 6a4f1d75ba1f8bb90d51cf2627984c7fdd392050 |
| intranet-alumne/inc/Uc106StudentShellAuth.php | 2011221a34cd53643c4a2478e5c535342dcf2477 |

Amb PHP 8.4.24 CLI i dependències sintètiques a directoris temporals, sense connexions ni registres reals:

| Test reproduïble, incorporat a #1082 | Execució local | Resultat |
| --- | --- | --- |
| intranet-alumne/tests/uc106_shell_auth_status_no_db.php (blob 7ece7fb4d8a61f55fe307ac25cb7a76bae18f746) | PHP -n executa el helper real contra un Moodle fictici: 200/401/503, mapatge 403/404/500 a 503, compatibilitat booleana, private root, symlink públic i dependència absent | **25/25 PASS** |
| intranet-alumne/tests/uc106_shell_http_native_test.py (blob 9b050eb7fd19afd4635499e0a636e141cfccedbd) | Python executa subprocessos **PHP reals** sobre la pàgina exacta: DEV/TEST/PRE, PROD i mode llegat, GET, POST/PUT/DELETE/HEAD/PATCH, 401/405/503, bloqueig del bootstrap, origen del JS i flag UC107 | **134/134 PASS** |

**TOTAL OFFLINE 159/159 PASS; 0 FAIL.** Es distingeixen 25 assertions executades directament en PHP i 134 assertions Python sobre sortides de subprocessos PHP. Lint PHP dels dos fitxers funcionals i del nou test PHP: PASS; compilació Python del nou runner: PASS. Els dos tests nous, amb hashes idèntics als executats, queden versionats; el workflow UC106 inclou les seves invocacions i conserva les proves anteriors.

**SUPERADA PARCIALMENT** la frase dels annexos 25–26 «proves PHP nadiues no executades»: ara hi ha proves natives sobre aquest perímetre concret. No es traslladen els 230 PASS d'un HEAD anterior com si fossin d'aquest. L'execució nativa del runner integral històric de paritat, la suite completa Node i les proves de serveis reals continuen NO EXECUTADES. Els workflows GitHub que fallen amb steps=[] no acrediten cap pas, de manera que no es declara CI verda.

[Evidència JSON amb SHA i sortides](../../05-proves-i-evidencies/UC-106/2026-10-17-shell-http-native-159-pass.json).

### Límits per donar la UC per acabada

El contracte funcional manté matrícula acadèmica i IDPAG persistents després d'abandonar el checkout, sense reserva automàtica de plaça (UC115 pausada). Accés al pagament de la matrícula original per correu, Secretaria autoritzada o portal Moodle amb vinculació individual VERIFIED, sense mapatge per DNI/username/email. Falta validar/aprovar el procediment humà de la proposta PROP-UC106-IDENTITAT-2026-10-17-01; el DDL de vinculació està preparat però no aplicat, ni es coneixen els grants i les dades reals verificades. Resten validació Moodle i WEB MySQL, sessions/HTTP, navegació, SMTP, PAY/SIF, Redsys/AEAT, concurrència i E2E, respectant proves finals UC107 ajornades.

**Estat separat:** implementació i regressions d'aquest increment #1082 PUBLICADES EN BRANCA, no integrades; #1054 i #1055 INTEGRADES A MAIN; proves offline específiques PASS, entorns i desplegament NO EXECUTATS. UC-106 global PARCIAL / NO-GO operatiu. No s'ha fet merge, FTP, DDL, secrets, flags, dades ni desplegament.


## UC-106/28 · Tancament del guard d'helpers incomplets i regressió 171 PASS (17/10/2026)

**Revisió main:** eedccad53b4b5a67bbdd7dc786590c71ec746fcd; #1054 i #1055 ja integrades. **Propietat:** el canvi continua exclusivament en [#1082 DRAFT](https://github.com/orgmeriemprismacat-del/verifactu/pull/1082); no és un merge, cap canvi de BD ni desplegament.

**Defecte concret reparat:** en el shell modern DEV/TEST/PRE, si falta el fitxer inc/Uc106StudentShellAuth.php durant un desplegament parcial, el require_once directe podia generar un error PHP abans de la resposta de servei. Ara el runtime exigeix un helper existent i llegible; si no hi és, retorna **503** genèric i orienta a Secretaria. La càrrega i invocació del helper es troben també dins d'un catch Throwable: un fitxer PHP malmès/amb error de parseig no provoca resposta amb diagnòstics PHP ni un bucle de login. No es fa cap fallback a sessions legacy i no s'executa Moodle ni s'emet token. Aquest guard afecta únicament el shell de pagaments UC106 de no producció; el shell PROD original continua igual.

**Fonts exactes i procedència:** pàgina canònica candidata intranet-alumne/meus-cursos.php, blob a73fd9cd5b984e1cda7180056051615a300c7f65; helper inc/Uc106StudentShellAuth.php, blob 2011221a34cd53643c4a2478e5c535342dcf2477. La prova de reconstrucció històrica course_payment_canonical_layout_test.py conserva la font original amb SHA fixat i la nova forma de la plantilla, sense escriure ni restaurar original/codi-drive. El contracte CJS afegeix les negacions del fitxer absent/malmès.

**Proves locals executades amb PHP CLI 8.4.24 i fitxers byte a byte verificats amb git hash-object:**

| Fitxer de prova nou (versionat en #1082) | Sortida executada |
| --- | --- |
| intranet-alumne/tests/uc106_shell_auth_status_no_db.php (blob 7ece7fb4d8a61f55fe307ac25cb7a76bae18f746) | **25/25 PASS PHP** |
| intranet-alumne/tests/uc106_shell_http_native_test.py (blob 70c81ee1264064bce72d8d71eacd08eb8e158739) | **146/146 PASS** (asserts Python sobre subprocessos PHP reals amb Moodle sintètic) |

**TOTAL 171/171 PASS, 0 FAIL** en el perímetre offline. Lint PHP dels dos fitxers funcionals i del test PHP: PASS; compilació Python del runner: PASS. Els casos nous comproven absència de fitxer i sintaxi de helper malmesa, tots dos amb 503 segur, sense exposar cap ruta, exception, contingut acadèmic ni enllaç de pagament. El workflow UC106 manté les suites anteriors i inclou ambdós tests, però el run [39014308795](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39014308795) registrava failure amb job sense passos executats (steps=[]), no una fallada PHP demostrada.

**SUPERADA PER AQUEST TALL** la fotografia dels annexos 26–27 i dels JSON de 159/165 checks respecte dels blobs actuals; aquests registres continuen com a històric i no es sumen. [Evidència final 171 PASS i SHA](../../05-proves-i-evidencies/UC-106/2026-10-17-shell-http-native-171-pass.json).

**Què no es pot marcar implementat/validat des d'aquesta PR:** l'aplicació física del DDL de vinculació Moodle-WEB, grants, expedients VERIFIED verificats humanament, aprovació del procediment PROP-UC106-IDENTITAT, sessions i HTTP real Moodle, SMTP, PAY/SIF, Redsys, AEAT, E2E/concurrència i els fronts #996 (bloqueig documental) i #1019 (estat bancari). Cap acció d'entorn ni fiscal executada. La matrícula/IDPAG persisteix sense caducitat acadèmica automàtica, amb tres vies aprovades de recuperació i UC115 pausada.

**Estat:** desenvolupament del lot HTTP/recuperació de #1082 **IMPLEMENTAT EN BRANCA I PROVAT OFFLINE**; #1054/#1055 a MAIN. **UC106 global PARCIAL / NO-GO operatiu** fins a decisions, dades i validacions separades. Cap merge, deploy, FTP, DDL, flags ni secrets.
