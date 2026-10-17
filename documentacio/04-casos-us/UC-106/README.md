> **UC-106/24 · Entrada «Els meus cursos» autònoma en DEV/PRE/TEST (PR #1054, sense merge):** el shell carrega ara la identitat Moodle actual mitjançant `inc/Uc106StudentShellAuth.php` i `CampusPaymentSession::principal()`, sense les classes ni la sessió serialitzada antigues. A PROD manté el shell llegat, amb paths `__DIR__` segurs; entorns desconeguts fallen tancats. El preflight només exigeix `inc/comprovarSessio.php` i JS antic a PROD. **230/230 comprovacions PHP nadiues** en fixtures, 8 lints PASS. **Sense MySQL/Moodle reals, E2E ni CI remot acreditat.** [Dossier](18-reauditoria-postmerge-2026-10-17.md) · [evidència](../../05-proves-i-evidencies/UC-106/2026-10-17-student-standalone-shell.json).

> **UC-106/23 — estils visuals canònics consolidats selectivament (PR #1054, NO FUSIONADA):** ja estan versionats els set CSS de `meus-cursos.php`, la dependència `variables.css` i la foto `img/sidebar.jpg`. Es preserven els blobs originals; només `general.css` adapta una URL fixa de PROD al mateix origen. El preflight verifica la presència dels nou recursos. Proves PHP sintètiques executades **173/173 PASS**, CJS estructural amb V8 **91/91 PASS** i sintaxi Node del test CSS PASS; la suite completa Node i el navegador real NO EXECUTATS. [Dossier 18/23](18-reauditoria-postmerge-2026-10-17.md) · [evidència](../../05-proves-i-evidencies/UC-106/2026-10-17-canonical-css-assets.json).

> **UC-106/22 · guard runtime i preflight acabats en codi candidat (PR #1054, 17/10/2026):** `CampusPaymentSession` rebutja SIF_ENV amb espais, combinacions PROD↔DEV/PRE/TEST i origens Moodle malformats abans de carregar el bootstrap; el preflight denega HMAC de recuperació formada només per espais. **168/168 comprovacions PHP natives**, 7 lints i 83/83 comprovacions CJS estructurals executades sobre blobs exactes. **No és CI verd ni validació Moodle/MySQL/HTTP; PR encara sense merge i UC106 NO-GO d'entorn.** [Dossier](18-reauditoria-postmerge-2026-10-17.md) · [evidència](../../05-proves-i-evidencies/UC-106/2026-10-17-runtime-campus-origin-boundary.json).

> **UC-106/21 · Frontera Moodle/PAY defensada en runtime (PR #1054 DRAFT, no integrada):** `CampusPaymentSession::open()` ara denega `SIF_ENV` no canònic (fins i tot `production `), campus productiu en DEV/TEST/PRE i campus no productiu en PROD **abans** del bootstrap Moodle. També exigeix origin HTTPS canònic i rebutja canvis d'entorn en carregar el config. El test natiu `uc106_campus_session_boundary_test.php` ha passat **65/65**; amb els tres altres runners de l'increment, **167/167 comprovacions PHP locals**, més **81/81** UC106 i **64/64** UC107 de contracte estructural V8. No hi ha cap prova de Moodle, DB o desplegament. [Dossier](18-reauditoria-postmerge-2026-10-17.md) · [Evidència](../../05-proves-i-evidencies/UC-106/2026-10-17-runtime-campus-origin-boundary.json).

> **UC-106/20 — seguretat del shell + client V2 condicional (PR #1054 DRAFT):** el PHP de `pagaments-cursos.php` només emet `course-confirmation.js` si la recuperació UC107 ja està habilitada amb sesskey Moodle no buit. El preflight CLI privat ara exigeix `../config.php` i `inc/comprovarSessio.php` de la pantalla antiga, ruta Moodle real compartida amb els endpoints i assets legacy PROD si correspon; no exigeix aquests JS de producció a DEV/PRE. **58/58 política + 22/22 comprovació real de carpetes + 22/22 render PHP**, cinc lints PASS, i 75/75 comprovacions estàtiques CJS amb V8 simulat; sense cap prova d'entorn. [Dossier UC106/20](18-reauditoria-postmerge-2026-10-17.md) · [evidència](../../05-proves-i-evidencies/UC-106/2026-10-17-render-gate-legacy-filesystem.json).

> **UC-106/19 · Diagnosi privada de configuració, 17/10/2026 (PR #1054, NO MERGED):** nou `intranet-alumne/scripts/uc106-runtime-preflight.php` CLI sense connexions, escriptures ni exposició de secrets; comprova aïllament DEV/PRE/PROD, dependències UC106 i (només si el flag ja és ON) UC107, però **no valida MySQL ni vinculacions reals**. Test pur **52/52 PASS** amb PHP 8.4.24 sense mysqli ni xarxa; `ok=true` vol dir només `OFFLINE_CONFIG_ONLY`, mai GO. [Dossier 18, apartat UC-106/19](18-reauditoria-postmerge-2026-10-17.md) · [evidència JSON](../../05-proves-i-evidencies/UC-106/2026-10-17-runtime-preflight-no-db.json).

> **Revalidació UC-106 amb main del 17/10/2026:** la PR #1054 afegeix una navegació HTML autenticada independent de l'Ajax antic i evita carregar els JS legacy amb URLs fixes PROD fora del campus productiu verificat i de `SIF_ENV` compatible. **PASS natiu 63/63** de render PHP 8.4.24 (blob `ba1ca0a5`), **67/67** CJS estructural UC106 i **64/64** CJS transversal UC107 en V8 simulat; sense MySQL/Moodle/HTTP reals. [Evidència](../../05-proves-i-evidencies/UC-106/2026-10-17-navegacio-legacy-entorns-no-db.json) · [Dossier 18](18-reauditoria-postmerge-2026-10-17.md).

> **Dependència actualitzada:** #1004 **JA FUSIONADA A MAIN** (merge `252cb7514c709f800c64b14638e5df1cfabff8e3`), conserva el consumidor HMAC CURS, ara `web/ajax/mostrar_pagina_pagament_automatic.php` blob `3a3ffaa2`, i afegeix circuits USOC independents. **SUPERADA PER aquest estat** qualsevol nota històrica “#1004 només en branca” relativa al codi ja fusionat. #996 (bloqueig documental), #1019 (retorn Redsys) i #1055 (preflight UC107) mantenen deltes en PR sense integrar. L'UC106 global continua PARCIAL / NO-GO de desplegament.

> **UC-106/18c — protecció de canals DEV/PRE en la pàgina antiga (branca PR #1054):** `meus-cursos.php` no carrega `general.js`/ `meus-cursos.js` antics amb rutes rígides a PROD si Moodle i l'host no coincideixen exactament amb el campus productiu conegut o si `SIF_ENV` indica un entorn no productiu. La ruta HTML UC106 continua disponible en una sessió autoritzada. El llistat legacy complet en DEV/PRE requereix promoció dels seus recursos i AJAX abans d'activació; no equival a E2E ni desplegament. [Dossier 18](18-reauditoria-postmerge-2026-10-17.md).

> **UC-106/18b — accés estàtic als pagaments des d'Els meus cursos (candidat en PR #1054):** la pàgina canònica `meus-cursos.php` incorpora un enllaç HTML al mòdul `pagaments-cursos.php` dins la vista autenticada, independent de les peticions AJAX de `meus-cursos.js`. El client existent el reinserirà quan la pàgina legacy substitueixi el contingut; no es restauren els generadors insegurs de tokens ni es copia el monòlit legacy. Prova de paritat de plantilla actualitzada; la navegació real del hosting encara és NO VERIFICADA. [Dossier 18](18-reauditoria-postmerge-2026-10-17.md).

> **Canvi d'UI després de #1053:** la pantalla UC106 ja no exigeix que `Moodle.username` sigui igual al `WEB.USUARI` numèric per oferir el botó V2, perquè WEB autentica la vinculació verificada per ID Moodle sota lock. Es mantenen el flag OFF, la verificació d'IDPAG i els guards del servidor; prova de la pàgina/AJAX preparada amb mocks, **NO activada ni verificada en host**. [Dossier 18](18-reauditoria-postmerge-2026-10-17.md).

> **Revisió independent UC-106 (17/10/2026, main `40a7c5cfae8b`):** [dossier 18](18-reauditoria-postmerge-2026-10-17.md). #1048 i la reconciliació documental #1050 ja són a `main`; no es dupliquen. El test real de pàgina/AJAX del campus ara utilitza `USUARI` WEB **INT**, diferent del `username` Moodle, amb vinculació individual acreditada, i comprova denegació quan canvien l'instantània o el titular WEB. És una **correcció de fixture i contracte de proves en PR**, no una alta/DDL, no una vinculació efectiva ni un desplegament. El JS llegat de la pantalla i les seves URLs de producció, el protocol UC107 **ja reconciliat per #1053 en codi a main** (no verificat en host), la revocació immediata de tokens emesos i l'onboarding autoritzat continuen pendents de tractament separat. Proves natives i d'entorn no acreditades en aquesta revisió.

> **Postmerge UC-106/identitat (17/10/2026):** [PR #1048](https://github.com/orgmeriemprismacat-del/verifactu/pull/1048) **FUSIONADA A MAIN**, commit `1d8538ad50af6da47e3db4f64a36acf041528d50`. **Nou codi** `Uc106VerifiedCampusAccess`: la matrícula només s'ofereix al Moodle autenticat si hi ha una vinculació explícitament VERIFIED entre matrícula original, origen i ID estable del compte, amb prova, verificador i instantànies WEB. No inferir pel DNI, username ni cast numèric. **Taula nova, grants i vinculacions reals: NO APLICATS/NO VERIFICATS; autoservei sense vinculació denega l'accés.** Proves locals 39 checks JS V8 de contracte + 16 tests model SQLite sintètic; PHP natiu/CI/host pendents. Secretaria manté la seva via. [Contracte detallat](17-contracte-vinculacio-moodle-web-2026-10-17.md).

> **Contracte d'identificació revalidat en codi (17/10/2026):** [UC-106/17 · vinculació Moodle–WEB explícita i revocable](17-contracte-vinculacio-moodle-web-2026-10-17.md). **SUPERADA PARCIALMENT** la presumpció antiga que `USUARI` numèric/username literal és prova universal de propietat: ara l'autoservei de pagament exigeix vinculació VERIFICADA per matrícula amb **ID Moodle + origen** i instantànies acadèmiques, sense inferència per DNI, mail o números. Taula i verificació humana PREPARADES, **NO aplicades/realitzades**, proves amb usuaris reals pendents. Secretaria no canvia; comprovant UC107 té preflight compartit però també un protocol emissor propi encara pendent de reconciliació per usernames no numèrics.

> **Integració dels dos HTML de canal (16/10/2026):** [UC-106/16](16-dues-pantalles-canoniques-2026-10-16.md). `meus-cursos.php` i `alumnes-mostrar-alumne.php` promocionats selectivament amb hooks UC106, recursos same-origin i controls CSRF/flags preservats. El manifest de mòdul diferencia **CODI INTEGRAT** de **NO DESPLEGAT / assets històrics NO VERIFICATS**. La prova d'estructura i render aïllat és a `intranet-alumne/tests/course_payment_canonical_layout_test.py`; això no substitueix sessions/MySQL/navegador reals.

> **Integració autoritzada i revalidada, main `ee8a0c1db9c8` (16/10/2026):** [estat canònic UC-106/15](15-integracions-main-2026-10-16.md). **#1012 i #1031 MERGED**, i el bloc consumidor PAY `CourseCheckoutToken` de #1004 **promogut a main per #1037**; selector i tests PHP revalidats amb blobs exactes (**13/13 PASS en BD simulada**). #1004 manté exclusivament els altres circuits USOC, #996 i #1034 continuen dependències. **SUPERADA PER aquesta nota** la qualificació «en branca» dels apartats històrics per als components integrats. Sense proves finals d'entorn, cap migració, flag ni deploy; UC global encara PARCIAL/NO-GO.

> **Proves del consumidor PAY selectiu:** els blobs exactes GitHub del selector/token/test han passat `php -l` i **13/13 casos PHP reals amb BD simulada**; [dossier 14](14-promocio-selectiva-consumidor-pay-2026-10-16.md) i [evidència JSON](../../05-proves-i-evidencies/UC-106/2026-10-16-selective-pay-selector-no-db.json). **Sense MySQL/HTTP/Redsys/E2E**, sense execució de migracions/flags ni desplegament. Revalidar estat de la PR d'integració abans d'atribuir-ho a main.

> **Promoció selectiva del consumidor PAY (16/10/2026):** [UC-106/14](14-promocio-selectiva-consumidor-pay-2026-10-16.md). Bloc de token signat CURS de #1004 adaptat sobre main `5de30febb4c2`, sense importar els fronts USOC/outbox ni DDL. El camí del token queda codificat en aquesta candidata, independent de la validació física del canal. #1012 i #1031 **JA FUSIONADES**. Conservem les fotografies antigues i els seus PASS per SHA; integració no és desplegament ni GO funcional.

> **Comprovació de titular WEB–Moodle (16/10/2026):** [UC-106/12](12-contracte-usuari-moodle-web-2026-10-16.md). Els DDL versionats declaren `inscripcions.usuari INT`, però l'accés del portal treballa amb `username` autenticat de Moodle i valida igualtat textual exacta, fins i tot quan mysqli retorna un INT PHP. Sense normalitzar zeros inicials ni identitats. Preparats quatre SELECT de metadades i un test estàtic. Cal verificar correspondència real dels comptes i schema a DEV/PRE; **no** es permet substituir per DNI/client, CAST implícit o id Moodle. Aquest lot és en branca, no desplegat i no certifica el pagament E2E.

> **Continuació executiva en branca #1012 (16/10/2026):** [annex UC-106/11](11-reauditoria-main-aillament-campus-2026-10-16.md). A més de la separació literal de titular, el lector retorna un indicador SELECT-only d'`IDPAG` únic per al llistat; no ofereix pagament si la identitat està corrupta o compartida, però conserva la matrícula visible i pendent de revisió. Les proves PHP/SQLite específiques s'han ampliat; cap DDL, fusió ni execució d'entorn. **UC-106 encara PARCIAL**.

> **Revalidació SHA d86dbe48e24d (16/10/2026, després de #1008 i #1011):** [annex 11 · main #1008 i aïllament estricte de titular](11-reauditoria-main-aillament-campus-2026-10-16.md). **#990 ja té els writers, journal i replay integrats selectivament a main mitjançant #1008**, encara que la PR d'origen aparegui oberta; **#998 també integrada**. Nou filtratge de `USUARI` exactament igual després del SQL per evitar llistats creuats amb intercalacions `*_ci`, preparat només en aquesta branca. #1004 consumidor PAY, #996 guard AP i layouts històrics continuen dependències; les confirmacions segures V2 de #1007 ja s'han integrat via #1011, sense prova d'entorn. Dos DDL WEB preparats, no aplicats. **SUPERADA PARCIALMENT PER aquesta revalidació** la descripció anterior de #990/#998 «només en branca»; no s'hereten proves de suite final ni s'autoritza merge, hosting o desplegament.

> **Continuació de codi del 16/10/2026:** [adaptadors de navegació, context autenticat, edició/saldo i deltes mínims dels layouts](08-navegacio-i-edicio-cursos-2026-10-16.md). Adaptadors implementats i provats; deltes HTML només aplicats a còpies temporals, encara pendents d'integrar al canal. El guard AP de #996 continua pendent. Cap canvi d'entorn ni tancament global de la UC.

> **Increment de codi posterior, 16/10/2026:** [productors portal/secretaria, autenticació, dependències i proves](07-acces-portal-secretaria-2026-10-16.md). CURS individual implementat en aquesta candidata; selector adaptat dins del front propietari #1004, commit `bdcac772516511504e5c25a7f61389cf8b4d2011`. Ratificació indexada al front #983, commit `912c3d17e8e7e8981b3f9cb3c19201d5ed322b1f`, encara **EN BRANQUES**. **SUPERADA PER aquest increment** la manca dels productors segurs d'aquest abast i el pendent d'indexació del tall anterior. Es conserven els antecedents; integració del menú/portal instal·lat, altres models i proves finals continuen pendents. Cap merge ni desplegament.

> **Ratificació de les tres vies, 16/10/2026:** [correu, secretaria/intranet i cursos del portal](05-tres-vies-acces-pagament-2026-10-16.md). Es conserven totes tres; no cal escollir-ne una. Revisió original/codi-drive amb SHA i defecte d'autorització del generador del portal. #1004 substitueix #987 i ja implementa handoff USOC **en branca**; #990 ha avançat a `948475e2c53193938b207dc54d0fa2a4dfeb2087`. **SUPERADA PER aquest tall** qualsevol lectura de «handoff absent» com a absència global o decisió funcional pendent. El portal canònic complet encara no està promocionat. Proves d'entorn ajornades; UC-106 parcial.

> **Coordinació posterior del 16/10/2026:** #990 ja conté el journal connectat als tres writers i la revisió privada assistida, commit `e71f09b574ba5ba11803bb2d1c9baf7eed9e3707`, encara **EN BRANCA**. [Implementació, migració preparada i límits](https://github.com/orgmeriemprismacat-del/verifactu/blob/e71f09b574ba5ba11803bb2d1c9baf7eed9e3707/documentacio/04-casos-us/UC-106/04-journal-i-revisio-operativa-2026-10-16.md). **SUPERADA PER aquest increment** la manca de journal implementat indicada a continuació; es conserva el tall original. Continuen pendents el manifest, integració, esquema/configuració autoritzats i el handoff segur/UI al comprador. La CLI no reemet enllaços ni cobra.

> **Continuació de desenvolupament, 16/10/2026:** [correcció de l'estat CURS caducat, 81 comprovacions PHP i dependències #990](03-estat-caducat-i-dependencies-2026-10-16.md). #988 ja integrada. Aquest nou lot és EN BRANCA; #990 també és en branca al tall. PHP 8.3 ara disponible: lector 9/9 i política diferida 8/8 PASS; proves d'entorn continuen diferides. No declarar la UC acabada per aquesta correcció.

# UC-106 · Inscripció persistent abans del pagament

**Reauditoria vigent (16/10/2026):** main `b33d94f703ebfa86b2d2e3a61f114433cc859b9c`.
**PARCIAL; pendent desenvolupament compartit i proves finals.**

- [Recorregut, contrast de procedència, PR/SHA, errors i pendents actuals](02-reauditoria-main-2026-10-16.md).
- [Evidència de fonts i proves executades](../../05-proves-i-evidencies/UC-106/2026-10-16-reauditoria-main.json).
- **Integrades:** #933, #900, #937 i #938. El mutex UC-107 existeix però encara no s'invoca als POST revisats. La lectura d'estat CURS encara no comprova EXPIRES_AT en la branca PENDING sense notificació.
- **Regla integrada:** DEC-UC106-2026-10-16-01: matrícula impagada sense caducitat automàtica, pagament posterior amb la mateixa identitat; no garantia de plaça. UC-115 PAUSADA.
- **Aquest lot en branca:** correcció del correu novell que prometia reserva, regressió executable dels quatre SQL i revalidació documental. No altera el writer fiscal ni duplica els fronts actius.
- **PASS local:** 52 escenaris SQLite sintètics i quatre contractes Node. **NO EXECUTAT:** PHP/MySQL; proves d'entorn/SMTP/Redsys/E2E ajornades fins al final del desenvolupament.
- [Proves finals diferides UC-107](../../05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md). Sense merge ni desplegament.

**SUPERADA PER aquesta reauditoria** qualsevol afirmació antiga de no-integració dels quatre lots o de la decisió; antecedents preservats amb els seus SHA. No s'hereten PASS antics ni s'acredita el hosting.

<details>
<summary>Antecedents preservats: talls anteriors, amb estats històrics</summary>

# UC-106 · integració coordinada de dependències (16/10/2026)

#933, #900 i #937 ja fusionades; aquest lot #938 consolida el lector PAY/SIF i les seves proves. [Traça, commits, proves i límits](../UC-019/2026-10-16-integracio-coordinada-938.md). Registre de decisions preservat i indexat.

**UC-106 PARCIAL / NO-GO operatiu.** Integració de PRs no acredita alta atòmica global, recuperació ni E2E. Les proves pures PHP i Node detallades a l'evidència passen; proves d'entorn/MySQL/Redsys/concurrència real diferides al final del desenvolupament. Cap desplegament o migració executats.

**SUPERADA PER aquest tall** la informació d'integració/draft dels antecedents, que es conserva a continuació.

# UC-106 — Inscripció persistent abans del pagament

**Estat vigent 16/10/2026:** branca #933 reconciliada amb `main@c3480e175eb1b1015c6df021c577022576521187`; codi verificat `7a90a1981af68eca5792842091bb9a9a6a864966`. Preparació de branca completada; **gate d'integració pendent**, PR draft i UC PARCIAL / NO-GO. Sense merge ni desplegament.

- [Tall vigent, propietaris, proves i bloquejos (apartat 19)](00-auditoria-i-consolidacio-2026-10-15.md#19-tall-vigent--preparació-tècnica-coordinada-16102026).
- [Evidència reproduïble de preparació](../../05-proves-i-evidencies/UC-106/2026-10-16-preparacio-tecnica.json).
- #933 conserva les correccions WEB. **#938 és l'única propietària del lector PAY/SIF i de les tres proves SIF traslladades**; el guard SIF no forma part del delta de #933.
- Proves d'aquest tall: dues Node UC106 i wiring UC014 **PASS**; 18/18 hashes de fonts coincidents. PHP/MySQL absents, E2E no executat; CI verd no acreditat.
- #900 conserva writers i classificació USOC; #937 precheck/mutex; UC-014 intenció/callback/recuperació. Dependències encara obertes.
- DEC-UC106-2026-10-16-01: matrícula sense caducitat automàtica; UC-115 PAUSADA; no implica plaça reservada.

**SUPERADA PER aquest tall la informació d'estat i propietat del lector que segueix.** Es conserva com a històric, amb resultats limitats als seus SHA.

<details>
<summary>Històric d'auditoria i evidències</summary>

# UC-106 — Crear reserva o inscripció abans del pagament

**Estat:** PARCIAL per a matrícula persistent pendent de cobrament; control de places UC-115 PAUSAT i fora de l'abast de tancament actual. **Tall de codi:** `main@6f72def5b5b638e0582733a174190da7717bd9c6` (15/10/2026).

- [Auditoria, recorregut executable, comparació d'orígens, proves i dependències](00-auditoria-i-consolidacio-2026-10-15.md).
- [Evidència de proves offline, tall històric PHP i guard nou WEB/PAY](../../05-proves-i-evidencies/UC-106/2026-10-16-regressio-offline-matricula-persistent.md).
- [Regressió executable del pagament diferit WEB (8/8 PASS PHP, sense BD)](../../../web/tests/uc106_deferred_course_payment_policy_test.php), amb [evidència dels SHA i sortida](../../05-proves-i-evidencies/UC-106/2026-10-16-regressio-offline-matricula-persistent.md).
- [Diagnòstic agregat només lectura dels IDPAG compartits](../../../web/database/diagnostics/UC106_SHARED_IDPAG_READ_ONLY.sql) (no executat en dades del projecte).
- [Fitxa històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-106.md) i [UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-106-crear-reserva-abans-pagament.md), preservats sense promoció automàtica.
- [Decisions canòniques](../../../00-control/01-governanca/registre-decisions.md) i [protocol de decisions](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md).

**Coherència d'estats al pagament:** el selector AJAX ara admet `INSC CURS=M` només per a CURS (i tipologia legacy no T), igual que el lector de curs i PAY/SIF. **No** obre TALLER M, explícitament ajornat. Registre del canvi i de les 9 proves SQL sintètiques a [l'apartat 15 del dossier](00-auditoria-i-consolidacio-2026-10-15.md) i a [l'evidència de proves](../../05-proves-i-evidencies/UC-106/2026-10-16-regressio-offline-matricula-persistent.md). MySQL/HTTP/TPV no verificats.

**Canvi executable en branca:** quatre lectors del pagament de CURS individual rebutgen qualsevol altre registre amb el mateix IDPAG, inclosa una matrícula inactiva: selector AJAX, pantalla WEB, POST directe JasomNovicePaymentGate i lector PAY/SIF. El text WEB no promet reserva de plaça. No s'ha alterat l'alta POST ni els processadors de cobrament/factura. El merge virtual preserva les millores de main.

**Evidència vigent:** dos lots PHP sense BD amb proves realment executades: **8/8 PASS** del lector SIF i **8/8 PASS** del pagament diferit WEB (total **16/16 PASS**, sobre els seus blobs Git exactes); sintaxi PHP PASS; Node --check del test exacte PASS; **33/33 verificacions estructurals** sobre fonts reals GitHub en branca i fusió virtual, i predicat SQLite sintètic 6/6 PASS. **No executat:** 6 integracions MySQL, proves d'escriptors concurrents, Redsys/SMTP, cron, E2E i diagnòstic sobre dades reals. El test Node complet en un checkout WEB íntegre encara no s'ha executat. Aquesta evidència no acredita producció.

**Clau:** `reserveIdPag()` no reserva plaça; una `commercial_operation` o `redsys_payment_intent` tampoc no prova aforament. Els writers comercials de `main` superen les afirmacions tècniques d'absència del dossier antic, però la UC continua sense orquestració de capacitat acreditada. Decisió aprovada 16/10/2026 (DEC-UC106-2026-10-16-01): la inscripció no caduca automàticament per no haver pagat; el venciment de la intenció Redsys és independent. Verificar encara el reintent i la correlació sense doble alta. No implementar caducitat o alliberament de plaça mentre UC-115 estigui pausada.

## Tall executiu complementari — 16/10/2026

**Regla de decisió vigent en aquesta PR, encara no integrada a main:** DEC-UC106-2026-10-16-01. Matricula acadèmica persistent sense cobrament i sense caducitat automàtica. UC-115 **PAUSADA** (cap garantia de plaça). La caducitat tècnica de Redsys no anul·la la matrícula.

**Correcció del consumidor CURS (en branca #933):** [`PagamentCursAutomatic.php`](../../../web/PagamentCursAutomatic.php) usa `mysqli_stmt->num_rows` com a propietat, no com a mètode (quatre punts), conserva el binding IDPAG com a cadena i no imprimeix l'IDPAG cru en errors. Tant aquesta vista com [`JasomNovicePaymentGate.php`](../../../web/inc/JasomNovicePaymentGate.php) rebutgen `TIPUS_INSC='T'` a CURS; el selector WEB conserva la via TALLER 0/1 i no obre TALLER M. Les lectures no creen cap matrícula ni cap cobrament. **SUPERADA PARCIALMENT** l'afirmació de l'apartat 10 del dossier que la vista WEB ja estava completament coberta: l'ús de `num_rows()` era incompatible amb `mysqli_stmt`.

**Prova d'aquest nou tall:** [test estructural UC106](../../../web/tests/uc106_course_idpag_uniqueness_test.cjs) executat en V8 amb `require('node:fs')` emulat contra els blobs exactes de la branca GitHub, **39/39 assercions PASS**. No és una execució Node CLI amb checkout íntegre. Els 16/16 PHP offline del tall anterior es conserven com a evidència històrica, però no s'han repetit sobre aquest HEAD; MySQL/HTTP/TPV/SMTP/DEV/PRE continuen **NO EXECUTATS**.

**Dependència sense codi competidor:** [#938](https://github.com/orgmeriemprismacat-del/verifactu/pull/938) modifica també `sif/src/Repository/LegacyCourseSnapshotRepository.php` (USOC i precisió). El lector SIF de CURS encara necessita excloure explícitament TALLER, **preservant tant l'unicitat IDPAG de #933 com el codi USOC de #938**; [incidència amb prova i fitxer a #938](https://github.com/orgmeriemprismacat-del/verifactu/pull/938#issuecomment-6206982111). No s'ha creat cap canvi competidor a SIF.

[Detall executiu, classificació i recuperació](00-auditoria-i-consolidacio-2026-10-15.md#18-revalidació-executiva-de-la-lectura-mysqli-i-la-frontera-curstaller-16102026) i [evidència de 39 assercions](../../05-proves-i-evidencies/UC-106/2026-10-16-regressio-offline-matricula-persistent.md). **UC-106 PARCIAL / NO-GO** fins a coordinació de dependències i proves d'entorn. Sense merge, desplegament, FTP, migracions ni flags.

## Annex complementari · inventari operatiu de no-caducitat (16/10/2026)

- [Inventari, límits de credencials i crons, recuperació d'errors i distinció entre TTL Redsys i matrícula](01-no-caducitat-inventari-operatiu-2026-10-16.md).
- [SQL SELECT-only de metadades WEB](../../../web/database/diagnostics/UC106_ACADEMIC_EXPIRY_INVENTORY_READ_ONLY.sql) i [prova del contracte de només lectura](../../../web/tests/uc106_academic_expiry_inventory_readonly_test.cjs): **18/18 PASS de comprovacions estructurals en V8 amb adaptadors sobre blobs GitHub; MySQL no executat**. Aquest diagnòstic no tracta dades d'alumnes i no detecta crons de hosting.
- **Tall complementari executat:** la prova estructural prèvia de la PR #933 (`uc106_course_idpag_uniqueness_test.cjs`) s'ha repetit sobre els seus fitxers exactes de HEAD `6c0fd2cb20e66af52e514f2e10b7da163e6cecc5`: **39/39 PASS en V8 amb adaptadors**. No equiparar aquest resultat a Node CLI íntegre, MySQL, PHP real, HTTP ni Redsys.
- **Precisió revalidada contra main:** `RedsysPaymentIntentService::assertUnexpiredExistingIntent()` ja rebutja el reús d'una intenció PENDING caducada a main; `RedsysCoursePaymentStatusService` encara pot exposar PENDING sense comprovar `EXPIRES_AT`. Aquesta segona lectura és un pendent a coordinar amb UC-112/#935, no una caducitat de matrícula.
- La decisió `DEC-UC106-2026-10-16-01` continua **en aquesta PR, no en main**. Les proves MySQL/SMTP, dos POST concurrents, crons reals, recuperació `DS_ORDER` i E2E WEB-DEV/PAY-DEV i PRE continuen **NO EXECUTATS**. **UC-106 PARCIAL / NO-GO**; UC-115 PAUSADA.

Cap merge, desplegament, FTP, execució SQL d'entorn, migració o activació de flags.

</details>

</details>

