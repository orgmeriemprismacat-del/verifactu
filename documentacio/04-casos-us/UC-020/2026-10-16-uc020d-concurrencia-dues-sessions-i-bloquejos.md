# UC-020d — Regressió real de dues sessions i bloquejos de tancament (16/10/2026)

> **Implementació del test a la branca de #967, no integrada a main.**
> **UC-020d continua PARCIAL / NO-GO**. Cap merge, deploy, FTP, migració, activació de flags o dades reals.

## Fonts revalidades

- main observat: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4` (16/10/2026).
- `web/ajax/enviarInscripcio.php` a main: blob `bdf5e99a683c0d89a1effe1ff4e4435807e0b052` (#900 integrat).
- `web/inc/CourseRegistrationPromotionGuard.php` a main: blob `1fde33b90f89461e355f54431c254404bd96ab40` (sense CAS de #967).
- PR #967: un sol front del lock/fingerprint; #957: propietària del preview privat; #956: diagnòstic read-only; #990: propietària del writer d'alta ordinària.
- Decisions: `AGENTS.md`, registre canònic, DEC-UC014-PREU-WEB-SALDO-2026-10-14-01 i DEC-UC106-2026-10-16-01. **Cap decisió nova** de consum/alliberament del codi.

## Prova nova publicada

`web/tests/uc020d_claim_two_connections_mysql_test.php` (commit `1c86a7e5a3cb234f6b7f132868ce7caf83070753`; blob `d3a95eae1e314fc13f472081933cbd4b34edb9cf`):

1. Refusa qualsevol execució sense CLI, `SIF_ENV=test`, doble opt-in (`COURSE_PRICEGUARD_DESTRUCTIVE_TEST=1`, `UC020D_TWO_CONNECTION_TEST=1`) i nom de BD `sif_legacy_test_priceguard*`.
2. Verifica que ambdues connexions usen **la mateixa BD descartable i buida** abans de crear les tres taules de test InnoDB.
3. La connexió A marca `USED=1` i insereix la matrícula i el snapshot **en una sola transacció**. B prova el mateix claim sota bloqueig i ha de rebre MySQL error 1205 per espera curta; després del COMMIT d'A, el replay de B es rebutja amb `COURSE_PROMOTION_ALREADY_CLAIMED`.
4. En una segona fixture sintètica, A reclama però fa ROLLBACK; B només pot completar el claim després del rollback d'A. Verifica un únic snapshot.
5. El `finally` desfà transaccions obertes i retira **només les taules creades pel runner**. No hi ha cap UPDATE `USED=0` en dades de negoci: l'únic reset és a la fixture descartable.

### Evidència executada sobre el blob publicat

- **PASS** `php -l` i `php -n -l` amb PHP 8.4.24; hash Git local = blob publicat.
- **PASS del gate de denegació:** execució sense opt-in, exit 2 `REFUSED`.
- Amb els opt-ins però sense `mysqli`: exit 2 `NO EXECUTAT`, sense connexió de BD.
- **NO EXECUTAT:** prova positiva MySQL 8/dues connexions, lock, insert i rollback reals. No s'ha tocat cap esquema o entorn.
- Per executar després d'autorització: crear **una BD de test buida** amb nom `sif_legacy_test_priceguard_uc020d`; configurar privadament `WEB_DB_HOST/PORT/USER/PASSWORD/NAME`, `SIF_ENV=test` i ambdós opt-ins; executar el runner, registrar resultat i comparar sha. Mai reutilitzar WEB-DEV, PRE ni PROD.

## Dos bloquejos estàtics confirmats a main (sense implementació competidora)

### A. Camí legacy amb promoció i preu del navegador quan el guard no està activat

A `web/ajax/enviarInscripcio.php`, aproximadament línies 218–305, `$promotion` només s'obté si `CourseRegistrationDevActivation::pricingFromEnvironment()` és true. En el camí `else`, els imports es llegeixen del POST mentre `promocioAplicada`/ `promocioATrobadaplicada` provinents del POST no es rebutgen; més endavant `$hasPromotion = is_array($promotion)` dona false i no hi ha claim ni snapshot. **Possible persistència legacy d'un codi i import no autoritatius.** Revisió estàtica: no és evidència d'explotació ni desplegament.

**Dependència:** no editar aquí el writer perquè és un fitxer de #990. Exigir prova negativa que, amb `WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED=0`, qualsevol codi promocional personal/trobada es rebutja **abans d'IDPAG, SMTP i INSERT**, sense alliberar cap nova ruta de preu no autoritatiu. Conservar el fallback Alumne PrisMa validat ja existent. Un test ha de comprovar POST forjat i imports alterats, i retorn 409/503 sense efectes.

### B. Correu intern abans de bloquejar i reclamar el codi

Al mateix handler, aproximadament línies 660–700, hi ha constructors `MailSMTPComvive` interns abans de `beginTransaction()/claimUnique()` de les línies 785–795. Una denegació tardana del claim pot deixar correus de recuperació ja enviats **sense matrícula**; no es reverteixen amb el ROLLBACK. Cal respectar la decisió d'IDPAG i SMTP previs a INSERT, però documentar el missatge com a *petició pendent* o fer-lo recuperable/compensable segons un contracte aprovat, i provar una competència de dues altes amb SMTP de prova. **No** allargar una transacció InnoDB al voltant d'una operació de xarxa ni canviar la política aquí per conjectura.

### C. Schema i paquet de release

- Inspeccionar InnoDB real, unicitat de `CODI_DESCOMPTE`, BTREE i `TIMESTAMP` via SQL read-only de #967. L'esquema històric MyISAM no acredita l'estat actual.
- #967 modifica el manifest WEB/PAY; la reconciliació ha de preservar també #990 (UC-107 mutex) i #976 (GRUP), i els helpers de #957/#953 abans de publicar paquets. No promoure només un subconjunt dels `require_once`.

## Criteri de tancament

**IMPLEMENTAT EN BRANCA:** control atòmic #967, preview privat #957, diagnòstic #956, prova de dues connexions en #967. **NO IMPLEMENTAT COMPLET EN MAIN:** els fronts no fusionats i les dues deficiències del writer que requereixen coordinació. **PENDENT DECISIÓ FUNCIONAL:** reserva, consum, Redsys KO, matrícula impagada persistent, cancel·lació i reutilització; no fer `UPDATE USED=0` automàtic. **PROVES D'ENTORN I E2E:** pendents. Una UC no es declara completada únicament per aquests documents o asserts.
## Addenda de verificació reproduïda sobre blobs exactes (16/10/2026)

S'han recuperat els fitxers de #967 i rellegit els SHA Git locals abans d'executar-los amb PHP 8.4.24, sense extensions i sense BD:

| Fitxer | Blob Git | Prova executada |
| --- | --- | --- |
| `web/inc/CoursePromotionClaimFingerprint.php` | `133cccc06099b726816b802cb5e5f01d4801b94d` | `php -l`: PASS |
| `web/tests/uc020d_atomic_coupon_fingerprint_test.php` | `f0fc8e3d2bd260f8ecb354ebcf02123058ff561f` | **24/24 PASS**, també amb `php -n` |
| `web/tests/uc020d_timestamp_zone_model_test.php` | `8c1cd31efeb3b55ffcafb13b973cf8035f8ab587` | **4/4 PASS**, també amb `php -n` |
| `web/tests/uc020d_claim_two_connections_mysql_test.php` | `d3a95eae1e314fc13f472081933cbd4b34edb9cf` | `php -l` i `php -n -l`: PASS; NO EXECUTAT MySQL |

**Contrast estructural directe de 4 blobs GitHub**: 7/7 invariants PASS del helper, `require_once`, manifest explícit i generador d'overlay; manifest `0cb80ee990b9f5621ea12fa7926f84c39b392a50`, builder `fbfd397803501acb3982136f81e038da160ca3cf`, guard `dadd031ae7099d7498631867edda8aafb328f422`. Són comprovacions estàtiques; no s'ha executat el build físic, MySQL ni cap transport.

### Estat CI del SHA `26b98f81b680063744ad88fd1362da4d0bc6f721`

GitHub Actions mostra diverses conclusions `failure`, però els tres jobs inspeccionats de `channel-scope` (116952019220), `pay-domain` (116952019248) i `uc111-tests` (116952019030) retornen `steps=[]`. Per tant, **no es pot atribuir aquest failure al codi UC-020d ni certificar tests CI executats**. Els 28 PASS purs descrits a l'addenda provenen d'execució PHP 8.4.24 local sobre blobs exactes. Repetir validació CI només quan hi hagi runners amb passos reals.

## Verificació adicional del paquet multi-front (16/10/2026)

**Test nou (no destructiu):** `web/tests/uc020d_release_staged_dependencies_gate.cjs`, blob `9112f17b065ac5b3608f8db9653ea3961fe071b1`, commit `ae173a27d48cfe1950259f101a020a89033cb85a`. No genera paquet ni executa cap escriptura. Modes:

- `node web/tests/uc020d_release_staged_dependencies_gate.cjs` → **5/5 PASS** de fixtures pures (llistat complet, font absent, entrada no declarada, duplicació, manifest malformat). `node --check`: **PASS**.
- `node web/tests/uc020d_release_staged_dependencies_gate.cjs --require-complete` → comprova físicament que els deu helpers/JS transversals estiguin presents i declarats exactament una vegada al manifest; si no, `NO-GO` amb codi de sortida **2**, no pas un PASS de release.
- **Reproducció local en mini-checkout sintètic:** amb el manifest previst i només el helper fingerprint, la comprovació reporta 9 dependències absents i retorna exit **2**. Això és un test del gate, **no** una generació d'overlay sobre el repositori complet.
- **Contrast directe de GitHub:** en la branca #967 s'han comprovat per lectura les nou absències: `MeetingPromotionPreview.php` (#953), `PersonalPromotionPreview.php` (#957), i set dependències UC107/UC106 (2 ja integrades a main per #937, 5 encara a #990) (`Uc107EnrollmentMutex.php`, `Uc107MysqliEnrollmentMutexStore.php`, `Uc107EnrollmentWriteScope.php`, `Uc107EnrollmentBatchScope.php`, `Uc107EnrollmentReceipt.php`, `Uc106EnrollmentAttemptJournal.php` i `js1619773569/uc107-request.js`). El fingerprint propi és present. **Cap publicació autoritzada** fins a integrar fonts i reevaluar el gate.

**No és permissible 'arreglar' el gate eliminant les entrades del manifest ni copiant qualsevol còpia de codi-drive/original.** Les dependències s'han de promocionar des dels fronts propietaris, reconciliar amb #976 i tornar a provar el bundle i el host.

### Correcció de procedència de les dependències (revalidació de main, 16/10/2026)

**SUPERADA PER aquesta revalidació** l'atribució genèrica de les set dependències UC107/UC106 a #990: `web/inc/Uc107EnrollmentMutex.php` (blob main `0a13c092ab5836cfaddd0ce74ee8d8ec830b00bf`) i `web/inc/Uc107MysqliEnrollmentMutexStore.php` (blob main `c260a3b7acc7bc878400f6258bec2a031a833a0b`) **ja existeixen a main**, mentre que estan absents a la branca antiga #967. Les altres cinc (`WriteScope`, `BatchScope`, `Receipt`, `AttemptJournal`, `uc107-request.js`) segueixen pendents de promoció des de #990. Les dues peces de preview privat continuen a #953/#957. No interpretar «absent a la branca» com «absent a main». El gate Node ha corregit les etiquetes d'origen al blob `766eb2862921b21bcd08e1ec16fe39edbf0c1719` (commit `5871f265bc0a58c425f82464f6ee22a7e8ea9182`).


## Revalidació del dump real WEB-DEV (16/10/2026) — incompatibilitat de codis històrics

> **ANÀLISI LOCAL NOMÉS DE LECTURA, no és una prova de l'estat actual del hosting.** Font privada aportada per la responsable: `web_dev (4).sql`, **127.730.804 bytes**, SHA-256 `f6aa7f7fc21ae3c84e801c6f2d3e835bd279e5f375670d918b56bf7604724d65`. El dump NO es publica al repositori; mai registrar codis, DNI ni identificadors de persones en aquest dossier. S'han processat les 507 sentències INSERT amb **146.985 files** de `promocions` (0 files malformades segons parser offline).

**SUPERADA PER aquesta font del 16/10 quant a la fotografia de WEB-DEV:** l'esquema històric del bootstrap 10/10 deia MyISAM sense índex de codi, però **aquest dump** declara `promocions ENGINE=InnoDB` amb `KEY idx_promo_code(CODI_DESCOMPTE)` **no únic**. La prova del hosting actual, unicitat efectiva, timezone i compatibilitat amb el release encara resten pendents. No aplicar DDL automàtic.

Resultats **agregats, sense dades personals ni codis individuals**:

| Indicador en el dump | Nombre |
| --- | ---: |
| Files de `promocions` | 146.985 |
| `USED=0` / `USED=1` | 146.519 / 466 |
| Files amb `#` al codi (rebutjades pel regex canònic nou) | 141.672 |
| Codis diferents normalitzats amb `casefold` | 26.762 |
| Grups de codi repetit `casefold` | 21.283 |
| Files repetides addicionals per grup | 120.223 |
| Grups repetits amb dos o més titulars diferents | 512 |
| Grups repetits d'un sol titular, sense files públiques | 19.972 |
| Grups repetits que contenen alguna fila sense DNI | 845 |
| Files amb `DATAI <= 16/10/2026 <= DATAF` per **dia** | 6 |
| De les sis anteriors, amb `USED=0` | 4 |
| De les sis anteriors, admeses pel regex nou | **0** |

Les xifres de duplicats `casefold` es calculen amb Python i **no garanteixen equivalència exacta** a la col·lació MySQL `utf8mb4_unicode_ci`. La classificació de sis files per dia no és el rellotge exacte `CURRENT_TIMESTAMP` amb zona horària del servidor: cal ejecutar preflight SQL. A la data del dump totes sis tenen `#`, i cap d'aquestes sis comparteix codi amb una fila del mateix dump.

**Conclusió de compatibilitat:** el guard de #967 i el preview de #957 rebutgen el format històric `#`. No és correcte afirmar que els codis actuals del dump poden usar-se en una nova alta. Afegir `#` indiscriminadament, imposar `UNIQUE(CODI_DESCOMPTE)` sobre 21.283 grups repetits o resoldre les files només afegint un filtre per DNI seria una modificació funcional/d'esquema sense decisió i sense proves. El tancament requereix **PENDENT DE DECISIÓ COMERCIAL**: tractament del codi històric, identitat/elegibilitat, col·lisions per múltiples edicions o titulars, i consum/reutilització de la matrícula persistent UC-106.

**Nou preflight SQL versionat (només lectura):** `web/database/preflight/2026_10_16_uc020d_historical_code_inventory_readonly.sql`, commit `11869644bd6ac1f44edaa78ae6162db443c32450`, blob `cf868b621dd90b53f0492c5c4cb795d471542413`. Quatre `SELECT` agregats: timezone, usos/formats/vigència, duplicats generals i duplicats simultàniament vigents. **PASS estàtic 4/4 SELECT, cap DML; NO EXECUTAT MySQL/hosting**. Repetir amb autorització en WEB-DEV per verificar que l'exportació descriu l'entorn real; no executar DDL ni alterar flags.

### Forma lèxica observada i alternativa pendent d'aprovació

En la mateixa anàlisi offline, **totes les 141.672 cadenes amb `#` tenen exactament un separador `#`**, sense separador inicial/final, i encaixen a la forma sintàctica `[A-Za-z0-9_-]+#[A-Za-z0-9_-]+` (sense publicar cap valor). Això és **inventari de dades**, no consentiment per acceptar-les al checkout.

**PROPOSTA / PENDENT DE DECISIÓ**, no implementada: revalidar una promoció `#` històrica només si el servidor obté exactament una fila aplicable per codi complet, document/titular, curs/edició, dates, `USED=0` i `ACUM=0`; cap fallback que infereixi titular només del codi, cap emparellament ambigu i cap pagament/factura abans del snapshot autoritatiu. També cal resoldre els codis repetits de diversos registres històrics i el cicle de reserva/consum/alliberament amb UC-106. L'alternativa conservadora és continuar rebutjant el format `#` i gestionar reemissió o substitució de manera explícita i traçable. La selecció d'alternativa i qualsevol canvi de regex en #957/#967 requereixen confirmació expressa i registre de decisió; **NO habilitat** en aquesta PR.


## Addenda final d'implementació — tarifa base protegida i dependències (16/10/2026)

**IMPLEMENTAT A LA BRANCA #967; NO INTEGRAT A MAIN**. La línia històrica d'aquesta fitxa que descrivia únicament bloqueig de `promocions` queda **SUPERADA PARCIALMENT** pel [dossier del canvi de tarifa](2026-10-16-uc020d-claim-atomic-cas.md#increment-uc-020d--protecció-de-tarifa-base-sota-bloqueig-16102026). La política de consum/reutilització després de TPV KO **no** canvia.

| Etapa | Comportament executable en #967 | Condició / recuperació |
| --- | --- | --- |
| PRE-INSERT | `CourseRegistrationPriceGuard::validate` rellegeix `preu.IMPORT/DATAI/DATAF` i aporta prova temporal a la promoció | Error preu/valor POST contradit → 409, abans de reservar IDPAG |
| Reclamar UNIQUE | `lockBaseTariff` fa `SELECT preu ... FOR SHARE` abans de `promocions ... FOR UPDATE`, revalida fingerprint/temps, marca USED condicional | Preu/temps/condició promocional canviats → exception, transacció WEB rollback, no `USED` ni INSERT nous |
| Snapshot UNIQUE/MEETING | Torna a contrastar `preu` dins de la mateixa transacció abans de congelar base/descompte/net | Incoherència → rollback; la recuperació d'eventual SMTP intern previ és del consumidor #990, **no garantida** per aquesta funció |
| COMMIT | La transacció externa de matrícula conserva tots els locks fins a COMMIT/ROLLBACK | Reintent ha d'usar la mateixa matrícula/IDPAG quan procedeixi, segons UC-106 i #990; cap alliberament automàtic del codi |
| PAY/SIF | Lector promocional de main consumeix snapshot quan el flag autoritzat estigui ON | No assumir que l'E2E, emissió, notificació o flag ja estiguin verificats |

**Nous fitxers i proves publicats en aquest increment**:
- `web/inc/CourseRegistrationPriceGuard.php` blob `b06097cb46c291be59942c7c7d88c5703d8f2764` i `web/inc/CourseRegistrationPromotionGuard.php` blob `eac296a6c0839a1b2a1dc3d49271bf39b1b7d906` (precisió estricta, bloqueig de base).
- `web/tests/uc020d_base_tariff_proof_test.php` blob `27746b476271a80cff94d502fb5b6c6be0922134` (**19/19 PASS amb una còpia aïllada dels mètodes purs**, hash del fitxer de test coincident; no execució del PHP complet).
- `web/tests/uc020d_base_tariff_wiring_contract_test.cjs` blob `847d7d12fdd8560e5a915572da8821ac60765253`; inspecció de **15/15 invariants estàtiques** en els PHP/tests remots. Execució nativa completa del CJS en un checkout íntegre pendent.
- `web/tests/course_registration_promotion_mysql_test.php` blob `7e976a7a6673cb4519983b23d5d1706bc0aa0394`: nous errors de preu/caducitat, prova de missing proof i MEETING; **MySQL no executat**.
- `web/tests/uc020d_claim_two_connections_mysql_test.php` blob `b13d61dce45132b900e4a2f6a5306d2730c90ad7`: doble connexió, bloqueig de `preu` mentre una altra sessió reclama, error MySQL 1205, rollback i replay; **MySQL no executat**.
- `web/database/preflight/2026_10_16_uc020d_claim_index_time_readonly.sql` blob `21bb563125b24b8faaa7975a85043f81b5a5eb94`: **5 SELECT-only PASS estàtic**, afegeix `preu` a engine, columnes i índex. Juntament amb `2026_10_16_uc020d_historical_code_inventory_readonly.sql` (**4 SELECT-only PASS estàtic**), total 9 consultes només lectura **no executades** al hosting.

**PASS offline verificats en aquesta represa:** 24/24 fingerprint UNIQUE i 4/4 regressió fus horari sobre blobs Git exactes, **19/19** prova pura de tarifa contra mètodes aïllats (no el guard complet); total **47/47** proves pures acotades. El guard complet, MySQL 8, SET SESSION, concurrència, connexions múltiples, HTTP/SMTP, Redsys, SIF E2E, privadesa real, migracions i flags **NO EXECUTATS**. Cap CI de jobs buits es transforma en PASS.

**Bloquejos encara reals:** #957 (preview/DNI, codi històric amb `#`), #990 (pricing OFF que permet promoció POST sense snapshot, SMTP abans de claim i associació `curs.ID_PREU` no rellegida sota lock), #953 (trobades), #956 (diagnòstic), compatibilitat del manifest amb els fronts UC107/GRUP i decisions comercials d'alliberament/reutilització. **NO GO de publicació**, sense tocar `original/`, `codi-drive/`, FTP, DDL, flags ni merge.


## Revalidació del main en moviment — privadesa i escriptors UC107 (16/10/2026)

> **SUPERADA PARCIALMENT per aquest tall** la fotografia anterior que atribuïa a «només PR» el preview privat i els helpers UC107. Tall revisat `main@1253b53091fbee6b62f107f80cffe83199d0d39b`; **no** pressuposa que les PR #957/#990 hagin estat fusionades administrativament.

- `web/ajax/obtenirDadesPromo.php` blob `38688a5f45cf5749a903896f2632a24bad4c7697`, `web/inc/PersonalPromotionPreview.php` blob `4920c1e78f6022916cca0e6afdea6553ae3a1a31` i `web/js1619773569/mostrarInscripcions.min.js` blob `6672c3947cbca1ac57269febe437ac46f0aabe23` **ja consten en main**, idèntics al front #957, amb POST, resposta sense DNI i rellotge SQL `VALID_NOW`. No implica E2E ni auth completa.
- `web/ajax/enviarInscripcio.php` blob `1ed5040aa695d1c281ead8975a10d17ba2aa89f5`, idèntic a l'escriptor de #990 revisat, **ja consta en main**. Els helpers UC107 `WriteScope`, `BatchScope`, `Receipt`, el journal UC106 i `uc107-request.js` també ja són al path canònic. Això no tanca el bypass promocional amb `pricingFromEnvironment()=false`, ni la sincronització fiscal/SMTP, i #990 continua oberta.
- Al conjunt dels 10 runtime obligatoris del gate UC020d, **8/10 fitxers existeixen a main** i hi són declarats al manifest `a0317b3b3f541e8156ffa9c06f938b5543d73bbb`. Només falten `inc/CoursePromotionClaimFingerprint.php` (implementat a #967) i `inc/MeetingPromotionPreview.php` (pendent del front #953). **La branca #967 antiga continua sense nou dels deu fitxers**, de manera que no pot ser desplegada directament sense reconciliar el main recent.
- La comprovació exacta de procedència del gate s'ha actualitzat a `web/tests/uc020d_release_staged_dependencies_gate.cjs`, blob `1fdccab10a32273337f6202355d33ca54074a895` (commit `77f69cb0bf949761ed650314e420a332e69a8bc5`). La seva regla continua FAIL-CLOSED: exigir tots els fitxers en el **checkout efectiu** que s'empaqueta, no inferir existència a partir d'una PR o un sol manifest.
- El camp `curs.ID_PREU` és propietat de l'escriptor UC107 i la seva stabilitat o revalidació sota lock és un defecte/documentat al front #990. `preu.IMPORT/DATAI/DATAF` ja està protegit en el guard #967. El format històric `#` i la política de consum/reutilització romanen **PENDENT DECISIÓ**.

**Estats independents:** DOCUMENTAT i IMPLEMENTAT en branques/revisions de main diferents; **NO ACREDITAT** un checkout combinat executable, `php -l` del conjunt, SQL/HTTP/SMTP/Redsys/SIF E2E, entorn ni desplegament. No s'ha fet merge, cap import/migració, FTP o activació.


### Qualificació addicional dels codis sense # (dump 16/10/2026)

Nova passada local de només lectura sobre el mateix dump amb SHA-256 `f6aa7f7fc21ae3c84e801c6f2d3e835bd279e5f375670d918b56bf7604724d65`: de **146.985** files, **5.313** compleixen el regex canònic `^[A-Za-z0-9_-]{1,25}$` i **141.672** en queden excloses. En aquestes 5.313 files hi ha **5.313 codis diferents** sota `casefold` Python, **cap grup repetit** i cap fila no interpretable pel parser offline. Això suggereix que els duplicats històrics es concentren en el format `#`, **però no demostra unicitat a la col·lació MySQL efectiva, ni que un writer pugui crear nous duplicats**. És imprescindible preservar la lectura d'exactament una fila sota lock i la prova read-only sobre el server real. No imposar índex UNIQUE sense la decisió i migració homologada; no assumir vigència actual dels codis compatibles.
