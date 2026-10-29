# UC-063 · Reauditoria independent i gate de custòdia SIF · 17/10/2026

**Tall revisat:** `main@50a6bb36ba83bcb502d83543143d02de9527d5bb`; abans de modificar, `sif/scripts/preflight-redsys-course.php@8560ffd4d609563046467b2e61e69c0cd6515066`. Revisió nova de la UC-063, no certificació retroactiva. **Estat: PARCIAL / NO-GO d'entorn.** Aquest lot només modifica el preflight SIF, incorpora una prova no destructiva i aquest dossier. No fusiona cap PR ni executa DDL, flags, FTP o desplegaments. Cap canvi a `original/`, `codi-drive/` ni factures/cobraments.

## Regla vigent i recorregut real

L'ecommerce CURS/USOC genera una **intenció bancària**, no un cobrament ni una factura. La identitat bancària, el preu i la confirmació fiscal no procedeixen del navegador com a autoritat final.

1. **Entrada PAY:** `web/pagina_efectuar_pagament_automatic.php` prepara el tall/gateway, valida checkout, IDPAG original i confirmació; `web/SifRedsysCourseIntentClient.php` crida per HTTPS/HMAC `POST /api/redsys/course-intent.php`, amb actor/rol `PAYMENT_CHANNEL`. L'absència de credencials o de verificació impedeix mostrar una nova autorització Redsys.
2. **SIF autoritatiu:** `sif/public/api/redsys/course-intent.php` autentica i delega a `RedsysCoursePaymentIntentService`: consulta el snapshot llegat, verifica el contracte comercial, l'admissibilitat documental i l'import, bloqueja per inscripció i reutilitza estrictament una sola intenció CURS/USOC vàlida. `RedsysPaymentIntentService` i `RedsysPaymentIntentRepository` persisteixen `redsys_payment_intent` i recuperen només la col·lisió única 23000/1062 amb relectura bloquejant i concordança del snapshot/ordre; si caducada, contradictòria o sota evidència bancària, es requereix conciliació (409/REVIEW). La creació no registra cobrament.
3. **Confirmació de banc, no del navegador:** `sif/public/api/redsys/callback.php` / `RedsysCallbackService` revaliden signatura i identitat; custodien a `redsys_signed_callback_evidence`, correlacionen `redsys_notifications` i `redsys_callback_queue`; el worker (UC-003/UC-051 i handlers econòmics) és la via separada per arribar a pagament/factura/assignacions/outbox, mai el retorn OK/KO.
4. **Consulta i recuperació:** `PayCourseReturnContext` conserva una capacitat de consulta dins sessió PAY; `web/ajax/consultar_estat_pagament_curs.php` → `PayCourseStatusClient` → `POST /api/redsys/course-status.php`. El lector SIF de `main`, `RedsysCoursePaymentStatusService.php@eb6c9b1e026c8592686b0b07f5cf101bdb2359b6`, ja consulta el journal signat, reconeix CURS i USOC_ALUMNE, i no equipara KO/retorn a factura. El resultat d'un intent USOC alumne no acredita el finançament total de l'entitat. El PDF i SMTP queden fora del contracte d'estat; `document_status=NOT_CHECKED`.
5. **Renovació condicionada:** DEC-UC112-RENEWAL-2026-10-16-01 només admet un altre intent després d'evidència bancària expressa de tancament definitiu sense cobrament, enregistrada amb custòdia/auditoria. La relació de retirades `redsys_verified_intent_retirement` és consultada al reús; no es genera una ordre per silenci del callback, caducitat o KO del navegador. La matrícula persisteix segons UC-106; UC-115 continua pausada.

Els errors SQL/bootstrap de les APIs i el resultat de l'operació real, la cua fiscal, les notificacions i la recuperació econòmica pertanyen també als fronts esmentats; no s'han exercit aquí contra banc o BD. Les pantalles originals amb escriptures fiscals directes **no** es restauren.

## Defecte reproduït en el preflight i canvi executiu propi

Abans: `preflight-redsys-course.php@8560ffd4d609563046467b2e61e69c0cd6515066` verificava `redsys_payment_intent`, `redsys_notifications` i `redsys_callback_queue`, però **no** `redsys_signed_callback_evidence` ni `redsys_verified_intent_retirement`. Eren falsos possibles de preparació d'entorn: el lector signat fa SELECT sobre la primera taula, i la detecció/reutilització d'intents requereix la segona. Sense esquema, les operacions poden fallar després del preflight; l'existència de la classe PHP no satisfà la dependència.

Ara dues noves condicions `false` per defecte i `tableExists($sifDb, ...)` dins la connexió existent fan fallar l'acceptació quan falta qualsevol taula. No crea taules, no fa escriptures, no modifica `env`, import o flags. S'usen migracions **ja versionades**, encara no acreditades com a aplicades: `2026_10_14_000001_add_redsys_signed_callback_evidence.sql` i `2026_10_16_000001_add_verified_course_intent_retirement.sql`. La detecció de taula no acredita índexs, permisos, consistència de dades ni paritat de versions.

Prova reproduïble sense BD: `node sif/tests/uc063-preflight-schema-no-db.test.cjs` comprova l'inventari de prerequisits, assignació booleana dins el preflight, consumidors, DDL disponible i propagació de `failed/ok/exit`. **És comprovació estructural, no execució de PAY/SIF sobre MySQL.** No s'afegeix un workflow rival al de `#1019`; Actions no ofereix evidència executable actual.

## Integració, propietat i classificació per fitxer

| Fitxer o família | Classificació en aquest tall | Evidència / prohibició de duplicació |
| --- | --- | --- |
| `sif/scripts/preflight-redsys-course.php` | **ADAPTAT en aquesta branca** | Nou gate de dues taules consumides; sense refactorització de runtime ni DDL |
| `sif/tests/uc063-preflight-schema-no-db.test.cjs` | **NOU, prova de contracte** | Comprovació dirigida, no prova d'entorn |
| `sif/public/api/redsys/course-intent.php`, `RedsysCoursePaymentIntentService.php` | **JA A MAIN; segon fitxer amb delta propietari en #996** | HMAC/rol, snapshot, controls UC-019/116. No sobrescriure #996 |
| `sif/src/Service/RedsysPaymentIntentService.php` i `RedsysPaymentIntentRepository.php` | **JA A MAIN, amb deltes en #852/#856/#976** | Idempotència i guards bancaris, evolució F-03 i PACK/GRUP en altres fronts |
| `sif/src/Service/RedsysCoursePaymentStatusService.php` i `sif/public/api/redsys/course-status.php` | **LECTOR SIGNAT INTEGRAT A MAIN; ENDURIMENT EN #1019** | Main lector blob `eb6c9b1e026c8592686b0b07f5cf101bdb2359b6`; els 2 fitxers de #1019 són DRAFT, no integrats |
| `sif/public/api/redsys/callback.php`, worker i journal | **INTEGRACIÓ parcial existent; correccions de #968 i altres fronts** | No restaurar callback WEB ni duplicar fiscalitat; comprovació TPV real pendent |
| `web/SifRedsysCourseIntentClient.php`, `web/pagina_efectuar_pagament_automatic.php` | **ADAPTATS / JA A MAIN** | Sha `5d448ab6b97cc2a29b5bbb4fba683176072099b6` i `361cfe89ca969c24c8742a84da45db31609c5d6e`; deltes propietaris #874/#885 i WEB |
| `web/inc/PayCourseReturnContext.php`, `PayCourseStatusClient.php`, AJAX, retorns, JS, manifest | **CONSOLIDATS/ADAPTATS A MAIN** | Sessió i HMAC, retorn read-only; verificar composició real abans GO |
| `documentacio/04-casos-us/UC-063/README.md` | **PENDENT DE PROMOCIÓ en #955** | README de main conté talls superats; no crear edició competidora |
| Dossiers `01–20` de la UC | **HISTÒRIC CONSERVAT; vigència individual** | `17/18/19` superats parcialment pel lector integrat; `20` documenta la consolidació signada |
| Dossiers `21–25`, fixtures i runners d'estat | **EN BRANCA #1019** | No atribuir-los a main ni editar els mateixos paths |
| `codi-drive/pay-prisma-cat-canvis-verifactu/SifRedsysCourseIntentClient.php`, pàgina de pagament i client d'estat | **SUBSTITUÏTS/ADAPTATS** | Blobs drive `81b6a19ce97c2f03a161fc4fe894abb2c1cc044b`, `a3a5620864a31368edae63c0cd378f57c8ea87aa`, `52f4f207051ca36ac604758c0b446c87933a0f38`; main preserva controls nous i retorn privat |
| `original/web/pagina_efectuar_pagament_automatic.php` | **SUBSTITUÏT COM A VIA CANÒNICA** | Històric `8f3487a2ecd45ba5852d6b84c693a486262fbbd0`; sense frontera SIF actual, no es promou |
| Integració física PRE/PROD i assets antics puntuals | **PENDENT DE DETERMINAR per evidència d'entorn** | Cap accés al hosting ni checksum desplegat; diferència de blobs no prova d'error |

## Defectes no duplicats; proves exigibles als propietaris

- **#1019 (oberta/DRAFT):** a main el status API fa `trim((string) ds_order)` i cast de `idpag`, i el lector base pot confiar en notificació/job col·lacionats, sense comprovar en tots els camins firma, import EUR/terminal i `RESULT_JSON`. La #1019 inclou endureciment i tests de frontera, identitat, journal i 15 MySQL dirigides. Cal promoure-la selectivament i reexecutar proves; els seus PASS històrics (10/10 frontera amb dobles) no es traslladen a main.
- **#852 (oberta/DRAFT):** `RedsysPaymentIntentService.php@9fe759bab50da2eb146896023b79256a31628f10` fa `(string)` i `trim` d'identitat `DS_ORDER/IDPAG`; boolean `true`, float `12.0`, `"0012"`, entrada amb espais o enter fora de rang poden normalitzar-se o perdre identitat. També detectat a la branca propietària. Prova obligatòria d'entrada **abans d'INSERT** i amb reús/col·lisió; no alterat aquí.
- **#996 (oberta/DRAFT):** `RedsysCoursePaymentIntentService::positiveInt` també fa `trim((string))` / `(int)` sobre IDPAG signat (així com ID d'inscripció). Registrar a propietària la validació tipada, canònica i límit `PHP_INT_MAX`; provar `true`, `12.0`, `"0012"`, espais, overflow i els ID canònics reals de legacy. No crear una segona modificació del servei.
- **#955 (oberta/DRAFT):** README canònic amb estat històric. Actualitzar només a #955 i referenciar aquest dossier i els deltes #1019 quan es conciliïn. **SUPERADA PER** els merges #875/#984/#993/#998/#1001/#994/#1014/#1077 la menció històrica d'aquests fronts com si fossin sempre pendents, però no esborra l'històric.

## Proves i verificació, sense inventar PASS d'entorn

- **FAIL estàtic de baseline:** dues taules dependents sense gate al preflight original (dues condicions absents, comprovades sobre blob 8560ffd4d609563046467b2e61e69c0cd6515066).
- **PASS de contracte estructural sobre els blobs exactes de la branca: 9/9** assercions en intèrpret JavaScript amb fonts recuperades de GitHub, documentades a [l'evidència](../../05-proves-i-evidencies/UC-063/2026-10-17-preflight-custody-static.json). El runner Node versionat implementa aquestes 9 comprovacions, però **no s'ha executat nativament** perquè no hi ha checkout local de la branca privada. Validació PHP CLI/lint, MySQL i tests complets tampoc acreditats per una prova estructural.
- **NO EXECUTAT deliberadament:** `php sif/scripts/preflight-redsys-course.php` contra BD real; `php sif/tests/run-uc063-offline.php`, status de #1019, MySQL 8 dues sessions amb `SIF_ENV=test`, `SIF_UC063_ALLOW_RESET=1` en instància desechable, concurrència i col·lació, HMAC TLS, Redsys sandbox/callback tardà/KO/replay, worker complet i postcommit, SMTP/PDF/QR/AEAT i E2E WEB→PAY→SIF. Els logs GitHub Actions sense passos són **CI_BLOCKED**, no FAIL funcional.

**Config i dades posteriors:** contrastar TEST/PRE de `redsys_payment_intent`, `redsys_notifications`, `redsys_callback_queue`, les dues taules ara exigides i índexs; permisos SELECT/INSERT només segons rol; HMAC/actor/path concordants; gateway, callback/return HTTPS i MerchantData signat; entorns `sif_test`/`sif_pre` separats de dades reals i tall Redsys segons flags i drets vigents. Renovació només amb banc tancat i evidència. No activar ni migrar res en aquesta PR.

**Estat final del tall:** prerequisit de preflight implementat en candidata; UC-063 global **NO ACABADA** perquè falta integrar fronts de propietat, validar esquema i recorregut real amb proves ajornades. Aquesta PR no demana una nova decisió comercial/fiscal ni autoritza GO.


## Continuació executable del mateix lot · 17/10/2026

**SUPERADA PARCIALMENT PER aquesta continuació** la referència precedent a #1019 com a PR encara pendent: #1019 està **MERGED**. Els blobs de main revalidats són course-status.php@899a4792bc6b3bb5abe986a217b1a0d568fcba68 i RedsysCoursePaymentStatusService.php@9382c59182d32a516ba325e37f96e893ac961d36, sobre main@8b7efc6d33391703e711e8cefd4119d20bb31c16. La validació de l'estat passa a integrada, **no** la prova MySQL, Redsys ni E2E. #852, #996 i #955 continuen obertes.

### Segon defecte propi, codi publicat en aquesta PR

A main, sif/public/api/redsys/course-intent.php@2628916530eb4f653702f71daacb7bb95e9dd9d0 carregava autoload fora del try, no tenia límit de cos i cridava JsonResponse::fromThrowable per qualsevol excepció. El JsonResponse canònic exposa el missatge original: una avaria de bootstrap, configuració o PDO podia revelar DSN, ruta o missatge privat. A més, obria legacy abans de verificar HMAC/rol/JSON. No s'afirma cap exposició real en hosting.

**Correcció en candidata:** sif/public/api/redsys/course-intent.php@d86cc825ab843bec86c5978d818698680cc38be7. Bootstrap/config protegits dins try, requeriments privats prevalidats, cos signat màxim 65536 bytes, error 5xx constant REDSYS_COURSE_INTENT_UNAVAILABLE i estatus 500/503; 4xx deliberats preservats. ConnectionFactory::makeLegacy es crida només després d'autenticar HMAC, comprovar rol PAYMENT_CHANNEL i validar JSON. Contracte de payload, actor, TTL, servei, persistència d'intenció i la resta del recorregut bancari mantenen el comportament existent. No es modifiquen factures o callbacks.

**Prova PHP real:** sif/tests/run-uc063-course-intent-boundary-no-db.php@29b25bc874c57b12458bccba80b71124ed189334. S'executa una còpia completa del mateix endpoint en sandbox 0700 i dependències sintètiques. PHP 8.4.24: **12/12 PASS, 0 FAIL** (autoload/config absents/fallits, excepcions PDO/config i autorització, rol, mètode, JSON, fallades inesperades, límit del cos i ordre de la connexió legacy). **php -l 2/2 PASS** sobre blobs exactes comprovats amb git hash-object. SHA-256 del stdout: 6642cc82157876bc9e66a5d2562b80a658e33c5cb15490942b583de9facb1033. [Evidència](../../05-proves-i-evidencies/UC-063/2026-10-17-course-intent-api-boundary.json).

### Estat i propietat corregits

| Peça | Estat després de la continuació |
| --- | --- |
| Endpoint i servei de consulta d'estat CURS/USOC | **Ja integrats a main** per #1019 (sense proves d'entorn) |
| Endpoint de creació d'intenció CURS | **Adaptat en aquesta PR**, 12 PASS locals |
| Preflight de custòdia/retirada | **Adaptat en aquesta PR**, nou gate de dues taules, 9 PASS estàtics |
| Creador genèric, identificadors DS_ORDER/IDPAG | **Propietat #852**, defecte de tipus/coerció encara pendent a la seva branca |
| Wrapper CURS i parser positiveInt | **Propietat #996**, defecte d'identitat encara pendent |
| README UC-063 | **Propietat #955**, no editar en paral·lel |
| codi-drive/, original/, SIF fiscal i BD | Sense modificació en aquest lot |

**NO EXECUTAT/ajornat:** POST positiu amb HMAC TLS real, MySQL 8/concurrència, callback bancari, worker complet, PDF/QR/SMTP/AEAT, DEV/PRE, DDL, migració, flags i desplegament. El runner comprova frontera real amb dobles, no un cobrament positiu. Aquest canvi continua sense merge i **UC global NO ACABADA**, malgrat la implementació de dues correccions pròpies i l'estat de #1019 integrat.


## Continuació · comprovació literal de taules, no patrons LIKE

**Defecte reproduït estàticament:** la versió inicial del preflight en aquesta mateixa PR usava SHOW TABLES LIKE amb noms com redsys_signed_callback_evidence, on cada guió baix és comodí SQL d'un caràcter. Un nom de taula diferent podria satisfer el patró; un preflight aparentment verd no garantiria que el SELECT canònic sobre el journal/retirement funcionés. **SUPERADA PARCIALMENT PER aquest commit** la mera comprovació de presència basada en LIKE; el gate de les dues taules continua vigent.

**Codi millorat, sense canviar DDL ni tocar dades:** sif/scripts/preflight-redsys-course.php@20aaf783a4aac28b6f5f53645ee0583095211f2d. La funció tableExists executa una SELECT parametrizada de information_schema.TABLES, limitada a TABLE_SCHEMA = DATABASE(), amb comparació BINARY TABLE_NAME = BINARY ? i TABLE_TYPE = 'BASE TABLE'. Respon false si no existeix, propaga una excepció si no es pot inspeccionar i el preflight original reporta SIF_DATABASE_CONNECTIVITY_FAILED i estat NO-GO. No utilitza LIKE ni crea registres. Les taules documentades anteriorment segueixen sent requisits.

**Prova local PHP nativa sense BD:** sif/tests/run-uc063-preflight-exact-tables-no-db.php@2efdabd1fd898f72981b54d4a1d44d609f4ae128. El runner extreu el cos real de tableExists des del preflight i l'executa amb PDO/PDOStatement simulats, verificant 9 assercions: taula exacta existent i absent, nom literal, esquema actual, comparador binari, només taula BASE, absència de LIKE i injecció no concatenada. Executat en PHP 8.4.24 **9/9 PASS, 0 FAIL** amb cos de funció idèntic a la candidata; lint de la funció i del runner PASS. **NO EXECUTAT:** consulta real a information_schema/MySQL i la suite global de la branca, tal com s'ha ajornat. [Evidència](../../05-proves-i-evidencies/UC-063/2026-10-17-preflight-exact-tables-php.json).

**Abast final de la PR:** únicament dues correccions UC-063 (frontera d'intenció CURS i preflight) amb proves locals separades; #1019 ja integrat, #852/#996/#955 encara amb propietaris. No hi ha merge, migració, FTP, activació o deploy. La UC global continua pendent de codi dels altres fronts i de verificació d'entorn.


## Consolidació sense merge sobre main contemporani — 17/10/2026

**SUPERADA PER aquest tall només la divergència històrica de #1093**: main fixat `8b7efc6d33391703e711e8cefd4119d20bb31c16`; l'anterior HEAD de #1093 `3ea5bf7b60f5ce53db71d8f902428c2a4233a996` es preserva complet en `archive/uc063-1093-before-main-sync-3ea5bf7-20261017`. El main va avançar 88 commits mentre la PR era oberta; els 9 paths propis es van confrontar amb la diferència i **0 solapaments**. S'ha creat un commit selectiu sobre el `main` actual amb els blobs de la candidata, i s'ha reorientat la **mateixa PR #1093** sota lease, sense merge, sense obrir una PR duplicada ni tocar `original/` o `codi-drive/`. El paquet de la PR és ara `main + modificacions pròpies`, sense reintroduir les variants antigues del lector integrat #1019.

**Millora addicional del cos signat:** el lector d'entrada del nou `course-intent.php` usa `file_get_contents('php://input', false, null, 0, 65537)`, per llegir com a màxim el límit de 65536 bytes més un byte de detecció. Les peticions per sobre del límit continuen rebutjades abans d'HMAC i d'obrir SIF/legacy; les peticions dins del límit preserven els bytes exactes per la MAC. `course-intent.php@b1bf371fbe8da4e3cfaf619a6be8cbe3308478e3` i `run-uc063-course-intent-boundary-no-db.php@428ab9da35c2ba7612c00d896a585ee8dc687259` revalidats; no modifica el contracte comercial, les dades o les credencials.

**Reexecució local PHP 8.4.24:** endpoint complet, 12/12 PASS; `php -l` dels fitxers de creació i runner PASS; blobs exactes verificats amb `git hash-object`. Helper exacte del preflight amb PDO sintètic, 9/9 PASS; lint del runner PASS. Contracte inicial de 9 comprovacions estructurals del gate contrastat amb blobs de GitHub. Les proves usen dobles i un test PHP local aïllat; **NO** afirmen MySQL, HMAC real, bank, worker complet, END-TO-END o deploy. [Evidència de forward-port i reexecució](../../05-proves-i-evidencies/UC-063/2026-10-17-main-forwardport-bounded-intent.json).

**Pendents compartits no duplicats:** #852 i #996 continuen obertes i tenen els parsers d'identitat de DS_ORDER/IDPAG; #955 és propietària del README. #976 continua modificant la classe compartida de lectura d'estat amb una versió anterior a #1019: la promoció de #976 ha de preservar els nous guards d'identitat, notificació, import, journal i worker ja fusionats. Cap canvi competidor a aquestes classes.

**Estats separats:** DOCUMENTAT i IMPLEMENTAT en candidata #1093; PROVAT parcialment offline a PHP / estàtic; INTEGRAT A MAIN: no per aquest lot; VERIFICAT EN ENTORN: no; DESPLEGAT: no. No queda un delta executable propi conegut sense implementar en els dos fitxers modificats després d'aquest tall. Això **no certifica la UC global com acabada**, ni elimina els pendents de codi propietaris i les proves d'entorn expressament ajornades.


## Continuació de prova executable sobre el camí positiu · 17/10/2026

**SUPERADA PARCIALMENT PER aquest tall** la limitació del runner HTTP de creació d'intencions a 12 casos negatius/estructurals. La prova `sif/tests/run-uc063-course-intent-boundary-no-db.php@b54402e0a028cdec88ccb8b267ef00d30206bf91` ara executa el **fitxer complet real** `course-intent.php@b1bf371fbe8da4e3cfaf619a6be8cbe3308478e3` en un sandbox PHP privat, amb un wrapper `php://input` simulat i dependències de servei/PDO/autenticador sintètiques. No desactiva la lògica real de l'endpoint: és el mateix PHP de la branca. Amplia les dues proves positives i els límits de cos signat sense restaurar codi de `codi-drive` ni crear accés bancari.

**Resultat executat localment PHP 8.4.24: 15/15 PASS, 0 FAIL.** A més dels casos previs, comprova un HTTP positiu amb resposta `200/ok=true`, que `created_by` prové de l'actor autenticat i que l'import decimal `37.50`, IDPAG, terminal, confirmació i TTL arriben al servei, amb obertura de legacy només després dels controls. Un JSON vàlid de **65.536 bytes** és admès; un cos de **65.538 bytes** retorna 400 abans de cridar l'autenticador o la BD legacy. El runner conserva els casos de secrets/DSN/rutes ocults en 500/503 i els errors deliberats 401/403/405/422. `php -l` del runner exacte PASS, `git hash-object` local idèntic al blob publicat. SHA-256 stdout `7f5ebc2634fd8bb9a3838a6963c8761a156d3e1f6a004cccf992d223728c7924`. [Evidència JSON](../../05-proves-i-evidencies/UC-063/2026-10-17-course-intent-positive-http-no-db.json).

**Límits necessaris:** ni el HMAC real ni la validació comercial real s'han executat; el fake autoritza els casos etiquetats, i el servei que retorna la intenció és un *spy*, no `RedsysCoursePaymentIntentService` executat contra MySQL. Les dues fonts SIF real/legacy són PDO simulats, sense base de dades. Això **no és E2E de compra ni demostració de cobrament**. Les proves d'entorn ajornades, #852 i #996 (identitat), #955 (índex) i #976 (conservació del lector de #1019) es mantenen pendents.

La PR #1093 continua independent, sense merge, sense activació de flags ni DDL. Documentat + implementat a candidata + provat parcialment amb PHP real i dependències simulades; verificat al hosting/desplegat: NO.


### Cobertura automàtica preparada, sense atribuir execució a GitHub Actions

El workflow canònic `.github/workflows/uc063-offline-idempotency.yml` (mateix fitxer vigent de main, no segon workflow) incorpora triggers sobre l'endpoint de creació, preflight i tres fitxers de proves; `php -l` dels dos PHP de producció i dels runners; execució del runner de 15 casos de creació, de la prova de 9 casos de detecció exacta de taules i del contracte Node de 9 assercions. El workflow manté les regressions ja existents d'idempotència, status signat, UTC/USOC i la suite MySQL 8.4 existent sense relaxar el guard d'esquema de test i opt-in de reset.

**Estat de prova estricte:** les execucions locals 15/15 PHP, 9/9 PHP i 9/9 comprovacions estructurals pertanyen als SHA de les evidències versionades. **Els nous jobs de GitHub Actions no s'han executat ni acrediten cap PASS addicional**; el problema conegut de jobs sense passos segueix separat de la qualitat funcional. No s'han aplicat migracions, DDL, flags ni desplegaments.

Aquest canvi continua sent estrictament additiu a la PR #1093. El README UC-063 segueix sota #955, i les classes compartides d'identitat sota #852/#996. Les proves del flux positiu són contra dobles, no un E2E bancari. La UC global continua marcada **NO ACABADA / NO-GO**.


## Segona consolidació del 17/10, 15:26 h — main nou, HMAC real i IDPAG canònic

**Nou tall verificat:** `main@c0f89f37e07c8784fd18b080a992276b56eab98a`. Els 23 commits nous des del tall anterior no tocaven cap dels 12 paths de la candidata; trasllat selectiu byte a byte a la mateixa #1093. HEAD antic `b63b235ca340b5d99a4298fb06bbaa8f2144a390` preservat a `archive/uc063-1093-before-main-sync-b63b235-20261017`. Sense merge de PR, desplegament o activació.

### Nou enduriment executiu propi (no competidor de #996)

La frontera signada `sif/public/api/redsys/course-intent.php@8e69e167f7a1c452c6b13c8667bc4d9889d587ce` ara reutilitza `RedsysCoursePaymentStatusService::requireCanonicalIdpag` del **main integrat per #1019** just després d'HMAC, rol i JSON, i **abans** de `ConnectionFactory::makeLegacy`. L'IDPAG autoritatiu es passa com a enter validat a `createForPayCheckout`, en lloc de transmetre un `mixed` que el parser `positiveInt` de #996 pot normalitzar erròniament. No es defineix una regla nova ni s'edita el servei de #996; és una segona frontera fail-closed pròpia de l'endpoint CURS. Admet integer positiu o string decimal canònica fins a `PHP_INT_MAX`; no admet bool, float, espais, zeros inicials, signes ni overflow. **No** modifica la generació DS_ORDER, snapshots, efectes fiscals ni l'àmbit del callback.

El runner `sif/tests/run-uc063-course-intent-idpag-no-db.php@76b3158c324fcf81c6693d5b236d4665bbbbbcae` executa la funció real del lector de status quan es fa servir sobre un checkout complet. Aquí s'han executat **24/24 comprovacions** sobre l'endpoint exacte i la reproducció local de la funció canònica; aquesta prova local **no inclou la classe status sencera**, i no substitueix l'execució nativa del runner publicat sobre el checkout real. `php -l` del runner i de l'endpoint exactes PASS.

El runner HTTP anterior ha estat ampliat amb **cinc casos addicionals** de IDPAG no canònic, que han de retornar 422 abans de connectar a legacy; també requereix ara la classe real del lector d'estat, per no provar una regla inventada. **Nou runner HTTP ampliat NO REEXECUTAT nativament després d'aquest canvi**; els 15/15 PASS del runner anterior són històrics del blob previ, no s'atribueixen al nou. Els altres fronts #852/#996 continuen responsables dels errors que es puguin produir per crides internes a serveis diferents d'aquesta API.

### HMAC-SHA256 real, amb persistència simulada

Nou `sif/tests/run-uc063-real-hmac-no-db.php@50206ca5c4abbda226c9806a1d87d5374a199098` carrega el fitxer **canònic no modificat** `InternalApiAuthenticator.php@332dc71b65aef6d21ea359c9ba1324c1819fbb5b` i signa/valida HMAC-SHA256 real contra les rutes de creació i estat, sense xarxa. `InternalApiRequestRepository::claim` s'emula en memòria amb una clau de replay; el PDO és sintètic, i la sessió PHP local només usa dades fictícies. Proves de cos, mètode, path, actor, rols, caducitat, UUID, clau, MAC, replay i estat d'autenticació distingit del rol.

**Executat localment amb PHP 8.4.24, 16 PASS / 0 FAIL en cadascuna de les tres zones UTC, Europe/Madrid i Asia/Tokyo: 48 execucions, 16 casos lògics.** Mateixa sortida SHA-256 `bc3d0a65f2a74a0c8c2f043c0e801678dbaf92f2f46200c1b340e57f236710b6`; `php -l` del runner PASS; els blobs de GitHub són idèntics als fitxers locals amb `git hash-object`.

El workflow UC-063 existent incorpora els dos nous runners a matriu de fusos i el lint. **GitHub Actions no prova el codi perquè no consten passos executats**; no es crearà un workflow alternatiu competidor. [Evidència d'aquest tall](../../05-proves-i-evidencies/UC-063/2026-10-17-real-hmac-and-idpag.json).

**No provat / pendent d'entorn:** repositori de replay persistent MySQL, autorització HMAC sobre HTTPS real, servei comercial amb les dues BD reals, curses InnoDB, callback Redsys signat i settlement, documentació fiscal, outbox, PRE/PROD. Cap operació d'entorn s'ha fet. La UC global **no es declara acabada**: els serveis compartits #852 i #996 i els fronts #955/#976 continuen separats.


## Continuació del 17/10 — dependències reals d'autenticació i signatura

**Preflight executable ampliat, sense DDL:** `sif/scripts/preflight-redsys-course.php@5ead4d80eef86203d4a34e58591d70a5310a3d3a` ara comprova **`internal_api_mbstring_available`** via `function_exists('mb_strlen')`, utilitzada a `InternalApiAuthenticator.php@332dc71b65aef6d21ea359c9ba1324c1819fbb5b`, i **`redsys_openssl_available`** via `function_exists('openssl_encrypt')`, utilitzada a `RedsysSignatureValidator.php@9bdcb779cfc40b205ee7330674596a3560605bb8`. Aquestes dependències no les comprovava el preflight anterior. Si falten, el resultat de preproducció passa a NO-GO amb el nom del check fallit; no s'instal·la ni activa res. Conserven els dos gates de taules i les lectures exactes de `information_schema`.

**Prova estructural:** `sif/tests/uc063-preflight-schema-no-db.test.cjs@4c62467bfd45d6907f29c85d1c1e0d29ff1bf04e` ara té **13 comprovacions** (9 anteriors + 4 de prerequisits/consumidors). Contrastada directament sobre els blobs reals de GitHub: **13 PASS / 0 FAIL** en intèrpret JavaScript; runner Node natiu i preflight físic **NO EXECUTATS**. [Evidència JSON](../../05-proves-i-evidencies/UC-063/2026-10-17-preflight-runtime-extensions.json).

**Estat distingit:** autenticació HMAC canònica provada localment amb dades fictícies: 16/16 en UTC, Madrid i Tòquio; detecció de replay persistent MySQL no provada. El control IDPAG canònic de l'endpoint de creació està publicat, amb suite local del mètode aïllat; el runner HTTP ampliat amb cinc IDPAG malformats i el runner amb classe status íntegra **no reexecutats encara**. No es declara PASS d'Actions, MySQL, Redsys, AEAT, PDF, SMTP, hosting o E2E.

**Propietat respectada:** #852 conserva el genèric `RedsysPaymentIntentService` i #996 el wrapper CURS `positiveInt`; aquest lot no els substitueix. Els defectes restants i regressions exigides s'han comunicat a les dues PR. #955 conserva el README UC-063 i #976 la conciliació del lector històric. **SUPERADA PARCIALMENT PER aquesta continuació** la caracterització anterior de només 9 checks de preflight; les 9 proves antigues romanen com a històric. UC-063 global **NO ACABADA / NO-GO**, encara sense merge ni desplegament.


## Reconciliació de propietaris de codi · 17/10/2026, vespre

**SUPERADA PARCIALMENT PER AQUEST TALL** la frase històrica d'aquest dossier segons la qual els defectes de `dsOrder`, `optionalPositiveInt` i `positiveInt` només estaven notificats. **El codi ja s'ha corregit, però exclusivament a les PR propietàries, sense merge**:

| Peça | Codi efectiu en PR | Proves / límits |
| --- | --- | --- |
| Genèric, #852 | `RedsysPaymentIntentService.php@1d252956b00a59e2f81a67a6ca8bd25ae4737722` | DS_ORDER textual literal i IDPAG positiu canònic, conservant NULL històric. Runner propi `run-uc063-generic-identities-no-db.php`, 41 casos versionats; mirall local PHP 8.4.24 41/41 PASS; **runner de classe completa NO EXECUTAT**. [Dossier del propietari](../../UC-112/43-uc063-generic-signed-identities-2026-10-17.md) quan #852 sigui integrat |
| CURS, #996 | `RedsysCoursePaymentIntentService.php@f648618e9255a8a7a27aba44d4fe32b8328ff205` | Rebutja bool, float, zeros inicials i overflow abans de lectura legacy. Runner `run-uc063-course-owner-idpag-no-db.php`, 24 casos versionats; mirall PHP 8.4.24 24/24 PASS; **runner de classe completa NO EXECUTAT**. [Dossier del propietari](../../UC-116/16-uc063-course-canonical-idpag-2026-10-17.md) quan #996 sigui integrat |
| Documentació, #955 | `UC-063/README.md@58be5ee0689378b5ded34c5ad2d1a964d2977199` | Estat actual al començament i històric literal conservat, rebasat selectivament sobre main; **en PR**, no main |
| Lector status, #976 | `RedsysCoursePaymentStatusService.php@9382c59182d32a516ba325e37f96e893ac961d36` | La còpia obsoleta s'ha substituït dins #976 pel mateix blob del lector de main (#1019). No s'han provat la suite GRUP/worker ni els manifests sencers |

**Integració pendent, no desenvolupament duplicat:** el nucli UC-063 i lector signat estan a main; la frontera HTTP i preflight #1093, el parser genèric #852 i el parser CURS #996 són implementats en PRs diferenciades. En revalidar les candidates sobre main nou, preservar els guards fiscals/bancaris de main i no copiar la branca #852/#996 sencera sense conciliació dels fitxers additius. L'ordre de revisió recomanat és #1093, la correcció selectiva pròpia de #852 i #996 sota els seus propietaris i l'índex #955; #976 ha de mantenir la paritat del lector com a dependència de GRUP.

**Proves ajornades per acord:** MySQL dues sessions, fonts bancàries i callbacks signats reals, settlement, HMAC HTTPS, hosting, AEAT, PDF/SMTP i desplegament. Les proves preparades són codi, no certificació d'entorn. No s'ha executat cap merge, DDL, flags, FTP ni migració.
