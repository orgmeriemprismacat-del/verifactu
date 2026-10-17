# UC-020d — Revalidació atòmica del codi abans del claim (16/10/2026)

> **IMPLEMENTAT EN BRANCA, NO INTEGRAT · UC-020d PARCIAL / NO-GO.** Canvi únicament de protecció comercial pre-INSERT. No decideix el cicle d'alliberament, no canvia pagaments, no activa flags, no modifica DDL, no fa merge ni desplegament.

## Fonts i punt de tall

- Repositori: `orgmeriemprismacat-del/verifactu`; **main de la branca** `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` (16/10/2026).
- `AGENTS.md` blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`; `00-control/01-governanca/registre-decisions.md` blob `088fe59cccbf3d1bdc1db92927956c9ff2f41dad`; `00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md` blob `cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`.
- Dossier `documentacio/04-casos-us/UC-020/README.md`, fitxa històrica `documentacio-pendent-validacio/06-fitxes-funcionals/uc-020d.md` i UML `documentacio-pendent-validacio/07-uml-integrat/uc-020d-aplicar-codi-promocional.md`. Aquest lot conserva les fonts; no les promociona com a runtime.
- **DEC-UC014-PREU-WEB-SALDO-2026-10-14-01:** el preu és autoritatiu al servidor WEB. **DEC-UC106-2026-10-16-01**, documentada a #933: una matrícula sense pagar no caduca automàticament. No modificar la política del codi sense decisió.
- **#956**, auditoria read-only de claims: cap canvi aquí. **#957**, preview privat: cap canvi aquí. **#900** modifica `web/ajax/enviarInscripcio.php`, consumidor que aquest lot deliberadament no toca. **#953** trobades reutilitzables: cap canvi.

## Defecte observat a main

`CourseRegistrationPromotionGuard::fromUnique()` validava `DNI`, `MES`, `CURS`, `PERCENTATGE`, `TIPUS_CALC`, `PREU/PREU_FIX`, dates, `USED` i `ACUM` **abans** de SMTP/reserva d'IDPAG/alta. Més tard, l'UPDATE de `claimUnique()` només comprovava ID, cadena del codi, USED, ACUM i dates. Un administrador o altre writer podia canviar titular, curs o import en aquesta finestra, i l'UPDATE acceptaria un preu congelat amb condicions comercials obsoletes.

El defecte és verificable estructuralment per les dues consultes de main, però **no s'ha executat una concurrència real** en MySQL en aquest xat.

## Canvi executable sense nova regla de negoci

1. `fromUnique()` obté també `CODI_DESCOMPTE` real i crea `row_fingerprint` transitori SHA-256 de totes les columnes comercials rellevants. Inclou titular i codi **només dins del hash transitori**, sense publicar-los; el fingerprint no s'escriu al snapshot fiscal.
2. El consumidor existent `web/ajax/enviarInscripcio.php` ja fa `beginTransaction()` abans d'invocar `claimUnique()`. Dins aquesta transacció, `claimUnique()` ara fa **SELECT ... FOR UPDATE** de la cadena i exigeix exactament una fila.
3. La fila bloquejada es compara íntegrament amb el fingerprint emès per la validació del servidor. Canvi de titular/àmbit/import/modalitat/codi/dates/USED/ACUM: **RECONFIRM** o **ALREADY_CLAIMED**, abans de cap UPDATE.
4. **Revalidació de vigència amb el rellotge MySQL**: tant `fromUnique()` com el `SELECT ... FOR UPDATE` calculen `VALID_NOW` amb `DATAI <= CURRENT_TIMESTAMP AND DATAF >= CURRENT_TIMESTAMP`; l'UPDATE final manté el mateix predicat. El `TIMESTAMP` es converteix segons la sessió MySQL; reinterpretar-ne el text com a data `Europe/Madrid` des de PHP podia acceptar una previsualització massa aviat o rebutjar un codi vàlid. Eliminar aquesta suposició no canvia la regla comercial de vigència.
5. El consumidor conserva la mateixa transacció per `USED=1`, INSERT d'inscripció i `course_enrollment_pricing_snapshot`; si algun pas falla, el seu handler fa rollback. El lock es conserva fins al commit/rollback de la transacció, **no** fins a Redsys.
6. No hi ha implementació de release post-TPV KO, ni de consum fiscal definitiu o de reemissió. La matrícula persisteix segons UC-106. Aquesta PR evita **acceptar una oferta modificada**, no resol l'economia posterior.

## Classificació i procedència

| Fitxer | Blob main inicial | Estat |
| --- | --- | --- |
| `web/inc/CourseRegistrationPromotionGuard.php` | `1fde33b90f89461e355f54431c254404bd96ab40` | **Adaptat selectivament**: valoració inicial, lock/relectura, nou invariant de dades |
| `web/inc/CoursePromotionClaimFingerprint.php` | Absent | **Nou**: comprovador pur de row-fingerprint, sense dependència BD |
| `web/tests/uc020d_atomic_coupon_fingerprint_test.php` | Absent | **Nou**: proves pures |
| `web/tests/course_registration_promotion_mysql_test.php` | `362fd05490e4b36a622c36e14b98c4fd440e3b3e` | **Adaptat** en el test existent, executiu només en schema descartable |
| `web/ajax/enviarInscripcio.php` | `e07c92e348e414e16296e76194e1a8450722facd` | **No modificat, propietat compartida #900** |
| `web/ajax/obtenirDadesPromo.php` i `web/js1619773569/mostrarInscripcions.min.js` | `be54e211...` / `62beec20...` | **No modificats, #957** |
| `sif/src/Repository/LegacyCourseSnapshotRepository.php` | `759ef726bd145659ccffc880d2f02915ea56491b` | **Ja consolidat**, no adaptat aquí |

No restaurar versions `original/` ni `codi-drive/`. Els fitxers canònics ja incorporen garanties absents de l'origen i la seva diferència no és un defecte per si sola.

## Proves

- **PASS / EXECUTADES en PHP 8.4.24 local:** `php -l` de la classe de fingerprint, test pur i model temporal; `php web/tests/uc020d_atomic_coupon_fingerprint_test.php`: **24/24 PASS**; `php web/tests/uc020d_timestamp_zone_model_test.php`: **4/4 PASS**. El model UTC/Madrid és reproducció del defecte horari, **no** prova MySQL.
- **PASS estructural** sobre blobs reals de GitHub: dues expressions `VALID_NOW` al guard (validació i lectura sota lock), `UPDATE` amb `CURRENT_TIMESTAMP`, absència de `self::date` per a promocions `UNIQUE`. Helper i model temporal comparats per SHA.
- **PASS estructural 7/7**: el manifest WEB/PAY inclou exactament una còpia de `inc/CoursePromotionClaimFingerprint.php`, el guard el requereix i l'overlay preveu WEB i PAY privat. El test Node versionat `web/tests/uc020d_release_dependency_contract_test.cjs` passa `node --check` sobre el mateix blob; l'execució integral del generador i de la release **NO EXECUTADA**.
- **REVISIÓ ESTÀTICA:** el guard implementa `SELECT ... FOR UPDATE`, fingerprint en la validació, relectura sota el mateix lock i data de negoci abans del CAS. **No atribuir a la revisió estàtica una prova PHP/MySQL executada del guard complet**.
- **NO EXECUTAT**: l'extensió `mysqli` i MySQL no estan disponibles localment. El test `web/tests/course_registration_promotion_mysql_test.php` incorpora els casos de canvis comercials/duplicats i ara reprodueix un esquema `TIMESTAMP`, amb connexió UTC, caducitat a `UTC_TIMESTAMP()+30 MINUTE` (ha de continuar vàlid) i a `UTC_TIMESTAMP()-1 SECOND` (ha de ser rebutjat). Només executar sobre `sif_legacy_test_priceguard*` descartable buit.
- **NO EXECUTAT**: concurrència real entre dues connexions, WEB/PAY/Redsys, callback/worker, SIF, facturació, notificacions, entorns DEV/PRE. Són gates separats i ajornats.

## Límits i dependències pendents

- La regla funcional de reserva/consum/reutilització després de TPV KO o abandonament continua pendent. No fer UPDATE `USED=0` ni caducar automàticament la matrícula UC-106.
- Aquesta revalidació cobreix **les columnes de `promocions`**, no un canvi concurrent a la taula base `preu` o `descomptes` entre els dos passos. Necessita revisió coordinada al front del writer #900 si es vol congelar també l'autoritat del preu base.
- Un `SELECT FOR UPDATE` requereix la **transacció d'alta existent**; no és garantia suficient si algun altre consumidor invoca `claimUnique()` fora d'una transacció. El test estructural i el runbook ho exigeixen.
- **Esquema històric contrastat:** `web/database/bootstrap/web_dev_2026-10-10.sql` conté `promocions` amb `DATAI`/`DATAF` `TIMESTAMP`, motor `MyISAM`, `PRIMARY KEY(ID)` i **cap índex ni UNIQUE sobre `CODI_DESCOMPTE`**. És una font de procedència, no la configuració efectiva de `web_dev`. El canvi exigeix InnoDB (ja ho comprova el guard) i pot fer un scan bloquejant en `SELECT ... FOR UPDATE` si no existeix índex per codi. Cal qualificar-ne rendiment/concurrència i valorar índex/UNIQUE amb preflight, dades i autorització específica. No s'executa ni es proposa aplicar DDL automàticament.
- Revisar visibilitat del codi privat al PDF i codis històrics amb `#` abans de qualsevol GO.

**Resultat del lot:** defecte TOCTOU de la fila promocional corregit **en branca**; UC-020d **PARCIAL / NO-GO**, sense cap merge, migració, desplegament ni flag.


## Consolidació addicional de paquet i preflight (16/10/2026)

- `sif/config/pay-domain-deployment.json` és **llista explícita**: a main contenia `inc/CourseRegistrationPromotionGuard.php` però no el helper requerit `inc/CoursePromotionClaimFingerprint.php`. S'hi ha incorporat només aquest nou fitxer, perquè el paquet WEB-DEV i la còpia PAY privada no puguin ometre la classe. **No** s'ha generat ni desplegat cap overlay/FTP.
- `web/tests/uc020d_release_dependency_contract_test.cjs` comprova exactament set invariants del guard, manifest i generador; validació estàtica 7/7 sobre fitxers de GitHub i sintaxi Node PASS. Prova d'overlay real pendent.
- `web/database/preflight/2026_10_16_uc020d_claim_index_time_readonly.sql`: SELECTs d'esquema, engines, tipus `TIMESTAMP`, zona de sessió, índexs `CODI_DESCOMPTE`, unicitat i índex BTREE. **NO EXECUTAT** al servidor; no aplica DDL.
- El manifest de main tampoc no inclou encara `inc/PersonalPromotionPreview.php` (PR #957) ni `inc/MeetingPromotionPreview.php` (PR #953). S'ha comunicat als fronts corresponents, **no** s'han editat les seves fonts o política de release en aquesta PR.
- **Bloqueig d'índex:** la font històrica MyISAM no disposa d'índex per codi. La consulta bloquejant sobre InnoDB podria escanejar moltes files i no garanteix una restricció de codi únic si hi ha escriptors externs. Cal provar estructura efectiva i concurrència abans d'autoritzar cap cutover; aquest lot no fa migracions ni activa promocions.

## Dependències UC-117 del manifest únic (16/10/2026)

Aquesta continuació resol l'omissió dels previews al manifest de release. S'afegeixen a `webRuntimeFiles` els helpers `inc/MeetingPromotionPreview.php` (#953) i `inc/PersonalPromotionPreview.php` (#957), preservant l'entrada del fingerprint, tots els arrays de main i el test de dues sessions afegit simultàniament en aquesta branca.

**Dependència explícita:** les fonts dels previews continuen exclusivament als seus fronts; #967 requereix #953 i #957 al candidat final. No generar el paquet amb entrades que apuntin a fonts absents. El candidat combinat ha passat **6/6** comprovacions existència/include/declaració única, i el contracte del fingerprint **7/7 PASS** (Node 24.19.0). Guard #967 real amb mysqli simulat: **20/20 PASS**, sense locks MySQL reals.

#957 `17be72ff9d72e7105923cfa6703e4875b8740275` corregeix el veredicte temporal MySQL. Aquest lot no altera els seus helpers, ni JS/writers, ni el nou test de concurrència MySQL de #967. Aquell test no s'ha executat aquí: es conserva sense crear BD, migracions ni connexions.

**Altres manifests actius:** #976 també porta dependències GRUP i #990 ha comunicat helpers UC107; preservar-los en la reconciliació final. No s'absorbeixen fonts d'aquests fronts en aquest lot de UC-117.

Sense merge, FTP, desplegament, migracions ni flags. Generació íntegra del paquet, MySQL i E2E pendents. **SUPERADA PER aquest increment** només la nota històrica que deia que els helpers dels previews no estaven declarats en aquesta branca.


## Increment UC-020d — protecció de tarifa base sota bloqueig (16/10/2026)

> **IMPLEMENTAT EN BRANCA #967, NO INTEGRAT A MAIN.** Aquesta secció **SUPERA PARCIALMENT** la nota històrica de «no cobreix canvis en `preu`» més amunt, però **no** acredita el checkout complet, la política de reutilització ni el desplegament. Regla preexistent aplicable: DEC-UC014-PREU-WEB-SALDO-2026-10-14-01, preu autoritatiu servidor; DEC-UC106 manté la matrícula impagada sense caducitat automàtica.

### Canvi funcional i recorregut exacte

1. `CourseRegistrationPriceGuard::validate()` llegeix `preu.IMPORT, DATAI, DATAF` d'una fila única vigent, no només `IMPORT`, i genera `base_price_id`, `base_price_cents`, `base_price_proof` **al servidor** només si realment hi ha promoció. La prova SHA-256 és transitòria, combina identificador/quantia en cèntims/finestres temporals amb format de sessió MySQL, i no es rep ni es confia des del POST.
2. Dins la transacció InnoDB que ja crea la matrícula, el `CourseRegistrationPromotionGuard` exigeix `preu` en InnoDB i fa un `SELECT ... FOR SHARE` per ID **abans** del `SELECT ... FOR UPDATE` del codi únic. Una variació d'import, de `DATAI/DATAF` o pèrdua de vigència força `COURSE_BASE_PRICE_CHANGED_RECONFIRM` / `COURSE_BASE_PRICE_EXPIRED_RECONFIRM` abans de `USED=1`. El bloqueig sobre `preu` es manté fins al COMMIT/ROLLBACK del consumidor.
3. El mateix control es torna a executar abans del snapshot per a **UNIQUE i MEETING**; MEETING no té `claimUnique()` i necessita aquesta comprovació específica. Es conserven el `row_fingerprint` de `promocions`, la condició `USED=0`, el càlcul monetari exacte i el snapshot `base−discount=net`.
4. El nou `FOR SHARE` **no** garanteix res si un caller executa les sentències en autocommit; la precondició de transacció externa continua obligatòria. A `main@cbcb547c31967f43592a79a1cb36bfa18f8e5565` l'escriptor ordinari ja inicia transacció per promocions; #990 és propietària del nou scope de matrícula. No s'ha intentat `@@session.in_transaction`: és variable de MariaDB, **no** contracte portable confirmat a MySQL 8.
5. No canvia l'elegibilitat, la forma del codi, el percentatge, el tipus de descompte ni el moment del consum del dret. No activa flags, no toca dades/DDL i no desplaça SMTP dins d'una transacció.

### Procedència i fitxers del nou increment

| Fitxer de #967 | Blob revisat | Estat |
| --- | --- | --- |
| `web/inc/CourseRegistrationPriceGuard.php` | `a49bb4d0c9a1c4e2738236323bc76fe4eaa0a2f0` | Adaptat sobre main `20e5d4f3...`: prova de la tarifa |
| `web/inc/CourseRegistrationPromotionGuard.php` | `bc6d548b77543c4c97056da20277d7565a2043a7` | Adaptat: InnoDB preu, FOR SHARE, revalidació UNIQUE/MEETING |
| `web/tests/course_registration_promotion_mysql_test.php` | `7e976a7a6673cb4519983b23d5d1706bc0aa0394` | Casos nous de tarifa/import/date i snapshot trobades, execució d'entorn pendent |
| `web/tests/uc020d_claim_two_connections_mysql_test.php` | `b13d61dce45132b900e4a2f6a5306d2730c90ad7` | Fixture `preu` + bloqueig simultani del preu i reclamació, pendent MySQL real |
| `web/tests/uc020d_base_tariff_proof_test.php` | `19be54d8eaac3f7382c89fe658fd8ff42ddf7888` | Prova pura, 16/16 PASS |
| `web/tests/uc020d_base_tariff_wiring_contract_test.cjs` | `fbca24d31bb1b173634eb7756a7b3fc29e3fdcea` | Contracte estructural, revisió dels blobs GitHub |
| `web/database/preflight/2026_10_16_uc020d_claim_index_time_readonly.sql` | `21bb563125b24b8faaa7975a85043f81b5a5eb94` | Ara inclou engine/columnes/índexs de `preu`; 5 SELECT, no executat |

El dump `web_dev (4).sql` de 16/10/2026 declarava `preu` en **InnoDB** amb `IMPORT INT`, `DATAI/DATAF TIMESTAMP`. Això explica la normalització d'`IMPORT` (representació `100` i `100.00` equivalent). És una fotografia de dump, **no** una consulta de l'estat físic del hosting.

### Evidències i límits

- **PASS, executat amb PHP 8.4.24 i `php -n`:** 24/24 fingerprint de promoció i 4/4 regressions UTC/Madrid sobre fonts amb blob Git idèntic; 16/16 nous casos de prova de tarifa sobre el test exacte de GitHub i una **còpia aïllada dels dos mètodes purs** `cents` i `baseTariffProof`. No presentar aquests 16 com a execució de tot `CourseRegistrationPriceGuard.php`.
- **PASS estàtic sobre els quatre fitxers reals de GitHub:** 15/15 invariants de wiring, ordre de locks, prova de tarifa i cobertura declarada. **NO EXECUTAT:** lint/execució del guard complet sobre checkout PHP, MySQL 8 amb bloqueig real, HTTP/SMTP, Redsys, factura, AEAT, E2E i hosting. CI amb `steps=[]` no acreditada.
- **No resol:** dades històriques `#`, duplicats, política d'alliberament `USED` davant Redsys KO, renovacions UC112 i flags fiscals, privacy #957, consumidor pricing OFF i correus previs al claim en #990, serialització de qualsevol writer legacy fora d'aquest servei.
- El dossier original, les fonts `original/` i `codi-drive/` continuen intactes. Cap merge/desplegament/FTP/DDL/flag.



### Revalidació posterior — cèntims estrictes i 19 proves pures (16/10/2026)

**SUPERADA PARCIALMENT per aquest increment** l'evidència «16/16» de la taula de l'increment anterior i els SHA de les dues classes que s'hi mostren, sense esborrar la seva cronologia. `baseTariffProof` i la relectura de `preu` ja **no** fan un cast previ `(string)` de qualsevol valor: deleguen directament en `CourseRegistrationPriceGuard::cents(mixed)`, que rebutja `float`, `bool`, arrays i subcèntims. Aquesta precisió ja era una regla vigent del validador, no és una nova decisió de negoci.

- `web/inc/CourseRegistrationPriceGuard.php`: blob `b06097cb46c291be59942c7c7d88c5703d8f2764` (commit `4c0f44a05bbed469b04aefcfdaca98c81db879bc`).
- `web/inc/CourseRegistrationPromotionGuard.php`: blob `eac296a6c0839a1b2a1dc3d49271bf39b1b7d906` (commit `aa087e5f67ebb47f8abbf88892f61073f4ce67be`).
- `web/tests/uc020d_base_tariff_proof_test.php`: blob `27746b476271a80cff94d502fb5b6c6be0922134` (commit `6dd61e69945ccd31247c9148c478fa71cb2b434a`).
- `web/tests/uc020d_base_tariff_wiring_contract_test.cjs`: blob `847d7d12fdd8560e5a915572da8821ac60765253` (commit `3d978aa286832fd4d425cd3817113ffacf9eef0c`).

**PASS executat, PHP 8.4.24 i `php -n`:** **19/19** casos purs sobre el test exacte amb hash Git idèntic i una reconstrucció aïllada dels dos mètodes purs. Les 24 proves fingerprint i 4 de dates també s'han tornat a executar sobre blobs Git idèntics (**28/28**); total local **47/47 proves pures**, però amb la limitació descrita per les 19 noves. **PASS revisió estàtica** de 15 invariants sobre els blobs exactes de les classes i tests actualitzats a GitHub. La prova de concurrència MySQL, els lints del fitxer complet de guard/preu i l'E2E continuen **NO EXECUTATS**.

**Dependència compartida addicional:** la revalidació bloqueja `preu.ID` i `IMPORT/DATAI/DATAF`, però no pot certificar aquí un canvi concurrent de l'associació acadèmica `curs.ID_PREU` a una edició/any, perquè el guard no disposa del context complet de `curs`. El front propietari del writer #990 ha de confirmar-lo o incloure'l sota bloqueig/reconfirmació abans de l'alta. No crear un writer paral·lel.


### Addenda de seguretat — camps de promoció del POST estrictes (16/10/2026)

**SUPERADA PER aquesta addenda** la xifra acumulada «47/47» i els SHA anteriors del PriceGuard/tests que s'hi esmenten. `CourseRegistrationPriceGuard::promotionClaims()` rebutja els camps `promocioAplicada` i `promocioATrobadaplicada` si arriben com a arrays, enters, booleans o objectes en lloc de text, sense coerció PHP a `"Array"`; conserva la normalització `trim` i la decisió d'exclusió/validació del `CourseRegistrationPromotionGuard`. És enduriment de l'entrada ja prevista, no una ampliació de formats de codi ni un nou criteri comercial.

- `web/inc/CourseRegistrationPriceGuard.php` blob vigent d'aquest increment `2aa9b679f0943d885093f945e2b8bc88d433a597` (commit `1fd93b9255f9243bf20ca2046043b126282de53e`).
- `web/tests/uc020d_promotion_input_pure_test.php` blob `875901bdc4e7b130b383cfe8289ffac2c08a37f8` (commit `6941cc7c2532f938e00064e1d5dd32128ebe0594`), **11/11 PASS** PHP 8.4.24 amb `php -n` sobre el test exacte i el mètode pur copiat aïlladament; encara no prova tot el formulari ni el hosting.
- `web/tests/course_registration_promotion_mysql_test.php` blob `8c45af2e5c502a881e254943a58cc586cb18f846`: dos casos MySQL preparats de POST array; **NO EXECUTAT**.
- `web/tests/uc020d_base_tariff_wiring_contract_test.cjs` blob `fe41cb1cba9bf6c38f281aab90d8977228e8e247`; revisió estàtica de **19/19 invariants PASS** dels fonts actuals GitHub, incloent el cablejat de l'entrada. El runner Node íntegre no s'ha executat com a procés del checkout complet.

**Recompte local actual:** 24/24 prova exacta de fingerprint, 4/4 prova exacta UTC/Madrid, 19/19 tarifa amb mètodes reproduïts aïlladament, 11/11 entrada amb mètode reproduït aïlladament = **58/58 PASS purs**; no són 58 E2E, proves MySQL, ni lints PHP dels dos fitxers complets. **NO EXECUTAT per limitació d'entorn:** MySQL/mysqli, PHP de checkout complet, integració front #990, Redis/Redsys/SMTP/AEAT i hosting. Cap merge/deploy/DDL/flags.


## Revisió addicional 16/10/2026 15 h — codi canònic, snapshot i aïllament MySQL

> **IMPLEMENTAT EN BRANCA, NO INTEGRAT A MAIN; UC-020d PARCIAL / NO-GO.** Aquest bloc **SUPERADA PARCIALMENT** les descripcions antigues del guard que només protegien el codi i el NET, sense garantir el codi canònic de la BD, l'import brut del snapshot o l'aïllament de rang. Preserva els antecedents, no aprova cap política de consum/reutilització i no executa migracions, FTP ni flags.

### Defectes que ara tenen correcció de codi

1. **Origen textual del codi:** les col·lacions CI/PAD SPACE poden trobar una fila `promocions.CODI_DESCOMPTE` encara que el navegador hagi escrit una variant. `fromUnique()` comprova un únic registre, valida que l'identificador real llegit segueix el format ja aprovat i fa servir **el codi de la BD** en `promotion.code`, `canonical` i, conseqüentment, al snapshot WEB/SIF. `canonicalUniqueCode()` conserva només les variacions ASCII de majúscules/minúscules; accents, espais, `#` i coincidències no canòniques fallen tancades. Sota `FOR UPDATE`, el claim exigeix `hash_equals(storedCode, code)`, sense acceptar variants del client ni canvis postvalidació. **No** s'han habilitat els codis històrics `#`.
2. **Snapshot d'import brut:** `validatedSnapshotAmounts()` exigeix `base_price_cents` i `net_cents` **enters** i concordants amb `BASE_AMOUNT` i `NET_AMOUNT` que es volen congelar, i comprova `base > net`, `ID_INSC`, `IDPAG` i tipus UNIQUE/MEETING. El mètode pur corre **abans de consultar MySQL**; rebutja un brut inflat amb el mateix net perquè no generi una línia de descompte fictícia. Després, `insertPriceSnapshot()` continua exigint `preu` bloquejat i la transacció externa.
3. **Aïllament de l'índex no únic:** el dump aportat `web_dev (4).sql` identifica InnoDB i `idx_promo_code` no únic. En MySQL 8, `READ COMMITTED` no conserva els bloquejos de rang/gap suficients per evitar un inseriment fantasma de duplicat. `assertTransactionalTables(unique=true)` verifica per `SELECT @@session.transaction_isolation` que el nivell sigui `REPEATABLE-READ` o `SERIALIZABLE`; qualsevol altre estat falla tancat **abans d'IDPAG/SMTP** en la validació inicial. No modifica l'aïllament de la sessió o del servidor. Això **no substitueix** verificar `SELECT FOR UPDATE` en una transacció real, el pla d'índex ni altres escriptors externs.
4. **Estat incomplet del registre:** la lectura exacta de `promocions` comprova que `fetch() === true`. `USED` i `ACUM` només s'accepten com a `0`, i `TIPUS_CALC` només com a `0`, `1` o `2` en representació MySQL, sense convertir silenciosament NULL/text invàlid a zero.

### SHA i files d'aquesta passada

| Fitxer | Blob Git revisat | Estat |
| --- | --- | --- |
| `web/inc/CourseRegistrationPriceGuard.php` | `2aa9b679f0943d885093f945e2b8bc88d433a597` | Adaptat en #967, tarifa estricta i entrada promocional |
| `web/inc/CourseRegistrationPromotionGuard.php` | `78205f4a58a4ecbcaeca0a625de125a701747816` | Adaptat en #967, codi BD, import brut/net, rang i estat segur |
| `web/tests/course_registration_promotion_mysql_test.php` | `c96ad58892f128c05a0ca946d77b444565ecc3f2` | Regressions MySQL preparades però no executades |
| `web/tests/uc020d_canonical_coupon_code_test.php` | `3aa83564f9355c0643908d0594397b65c2995b71` | 19 casos purs |
| `web/tests/uc020d_snapshot_provenance_pure_test.php` | `582cbcf0934957996cb86b5900de0fa4662b454a` | 18 casos purs |
| `web/tests/uc020d_mysql_isolation_policy_test.php` | `c601ee52ae70498104e8da5f103b792b4dea77e7` | 14 casos purs |
| `web/tests/uc020d_base_tariff_wiring_contract_test.cjs` | `9d669b556079fe83ae3e4bb7a1de0cada357450a` | 22 comprovacions estructurals exactes |
| `web/database/preflight/2026_10_16_uc020d_claim_index_time_readonly.sql` | `fc82b444b6f4a7648a259d9b95f403b054f52846` | 5 SELECT, ara amb `@@session.transaction_isolation`, sense execució SQL |

**Proves realment executades en aquesta continuació:** PHP 8.4.24 `php -n` sobre els **tres fitxers PHP de test exactes** (hash `git hash-object` = blobs GitHub) i **mètodes de classe reproduïts en una còpia aïllada**: 19/19 codi canònic + 18/18 snapshot + 14/14 aïllament = **51/51 PASS**; `php -l` PASS dels scripts. **No** es pot afirmar que els 51 testegin el guard de producció complet ni les consultes mysqli. En V8 aïllat s'ha executat **el fitxer CJS exacte** sobre blobs GitHub vinculats (FS de lectura simulat): 22/22 del wiring; amb el mateix mecanisme 7/7 del release dependency contract i 5/5 del staged release gate. No és un build Node complet del checkout ni una release executable. Els 9 SQL SELECT preflight superen revisió estàtica de només lectura; **NO EXECUTATS** a MySQL real.

### Dependències, errors i recuperació que encara condicionen UC-020d

- `main@d86dbe48e24dc3156296b071f99cc0354ad4f418` encara tenia el guard antic `CourseRegistrationPromotionGuard.php@1fde33b90...` i `CourseRegistrationPriceGuard.php@20e5d4f3...`; el nou codi #967 és en branca. El preview privat de #957 i el writer UC107 de #990 **sí** consten al main, malgrat que les PR font consten tancades/no fusionades administrativament. Comprovar HEAD actual abans de qualsevol integració.
- L'escriptor compartit de #1000, sobre #990, encara pot admetre codis promocionals amb `TIPUS_DESC=0` quan el pricing general està OFF; en aquest camí no s'invoca el nostre guard ni es crea el snapshot. **Defecte i criteri de prova notificats a #1000**, sense implementar un competidor sobre `web/ajax/enviarInscripcio.php`.
- No es pot donar per resolt `curs.ID_PREU` canviat entre lectura d'edició i transacció; el nou fingerprint només bloqueja l'antiga fila `preu`. Tampoc correus interns enviats abans del claim, titularitat auto-declarada, codis històrics `#` i les seves col·lisions, ni reserva/consum/alliberament davant Redsys KO/impagament. **PENDENT DECISIÓ COMERCIAL / VALIDACIÓ FISCAL** on correspongui, no auto-caducar matrícula (DEC-UC106-2026-10-16-01).
- Segueix necessari integrar selectivament amb les fonts actives de #953/#957/#990/#1000, qualificar índex/col·lació/timezone/aïllament a WEB-DEV, i executar MySQL de doble connexió i E2E WEB→PAY→SIF amb flags sota autorització separada. **NO-GO PRE/PROD i sense deploy**.


## UC-020d · Revalidació de trobades reutilitzables al commit (16/10/2026)

> **IMPLEMENTAT EN BRANCA #967 · NO INTEGRAT / NO DESPLEGAT.** Aquesta secció **SUPERADA PARCIALMENT** la nota anterior que donava per cobert el snapshot de `MEETING` únicament perquè `preu` es rellegia sota `FOR SHARE`. El descompte també depèn de la fila mutable de `trobades`. La correcció NO canvia codis personals, fiscalitat o cicle postpagament i no activa el checkout.

### Recorregut auditat i nou invariant

- El primer `fromMeeting()` consulta `ID, CODI_DESCOMPTE, CURS_DESCOMPTE, DATA_INICI, ESTAT` d'una fila activa única. Només aplica la regla comercial i temporal ja existent: `CODI|dies`, `CURS|percentatge|edició`, inici `DATETIME Europe/Madrid` i venciment inclusiu a les 23:59:59 del darrer dia. Ara emet el `meeting_row_fingerprint` SHA-256 de les cinc columnes **del servidor**, sense dades personals ni valor del POST.
- `assertTransactionalTables(..., false)` requereix explícitament **InnoDB per `trobades`**, a més de `inscripcions`, `preu` i `course_enrollment_pricing_snapshot`. La sessió ha de ser `REPEATABLE-READ` o `SERIALIZABLE` per conservar els locks de rang en una consulta de codi **no indexada**.
- Dins de la mateixa transacció de l'alta, `insertPriceSnapshot()` fa `preu FOR SHARE` i després `trobades ... FOR UPDATE`, reconsulta totes les files actives del prefix de codi i exigeix **exactament una fila**. Compara l'empremta, comprova que encara és activa i recalcula la finestra de temps al commit. Canvi de percentatge/curs/edició/inici/codi, desactivació o duplicació activa → `COURSE_MEETING_PROMOTION_CHANGED_RECONFIRM` o `COURSE_MEETING_PROMOTION_EXPIRED` i rollback complet. No existeix claim `USED` per `MEETING`, que continua sent reutilitzable.
- **Rendiment i concurrència pendents d'homologació:** al dump `web_dev (4).sql` del 16/10 la taula `trobades` és InnoDB i el codi no té índex propi; la condició `SUBSTRING_INDEX` pot obligar a bloquejar un rang ampli, fins i tot la taula petita sencera, mentre dura el commit. Cal executar el preflight, dues sessions MySQL 8 i qualificar l'impacte abans d'un GO, sense crear índex o columna generada per inferència.
- El consumidor actual **ha de mantenir una transacció explícita**; autocommit invalida la protecció. No ampliar cap flag ni suposar que totes les vies legacy són segures.

### Fitxers i proves nous

| Fitxer | Blob al tall | Estat |
| --- | --- | --- |
| `web/inc/CourseRegistrationPromotionGuard.php` | `5fed49d326909af8d357035b4b1496b5b0434342` | Adaptat, inclou `meetingRowFingerprint`, `assertMeetingWindow` i `lockMeetingRow` |
| `web/tests/uc020d_meeting_claim_guard_pure_test.php` | `52232a7dc4534f9342d0bf76a62eb771cac1f26f` | **19/19 PASS** PHP 8.4.24 amb `php -n`; mateix SHA Git que el test publicat, executat amb còpia local aïllada dels dos mètodes purs |
| `web/tests/uc020d_meeting_snapshot_contract_test.cjs` | `7dbafabbcdb57a1402dd7f4844901e1728b6b273` | **12/12 PASS estructural** contrastant els blobs de GitHub; no és execució del checkout complet |
| `web/tests/course_registration_promotion_mysql_test.php` | `3c370e31638a1082cb611b7418e15445aa090643` | 6 escenaris de mutació/duplicació, manca d'empremta i MyISAM; **NO EXECUTATS** |
| `web/tests/uc020d_claim_two_connections_mysql_test.php` | `635ae5104a0d46f7465cdcc2b763707e8ffa5eed` | Comprovació de writer i inserció de duplicat mentre `MEETING` està bloquejat; **NO EXECUTADA** |
| `web/database/preflight/2026_10_16_uc020d_claim_index_time_readonly.sql` | `ab1518763a8536d8bcbe687d64d01014c9c9c07e` | **7 SELECT-only PASS estàtic**, motors/índexs i duplicats de trobades; **NO EXECUTAT** |
| `web/tests/run-uc020d-pure.php` | `db31e374ad74f70192dcb5443872b21bd1cee6d2` | Runner actualitzat a **128 proves esperades**; execució conjunta en checkout actual **NO EXECUTADA** |

**FAIL → CORREGIT en aquest increment:** la primera execució `php -n` va reproduir `Call to undefined function ctype_digit()`; s'ha substituït per un patró numèric estàndard sense extensió. Commit `b8f837ef3a2f11daa290ebceb67a219e481cb2bd`; nova execució dels **19/19 PASS**. `php -n -l` del test i dels mètodes aïllats PASS.

**No heretar resultats indeguts:** les 109 proves pures anteriors són un resultat històric del HEAD corresponent, no 128 PASS acabats de reexecutar; l'únic PASS nou d'aquesta passada és 19 proves pures i 12 comprovacions estructurals, més el gate de SQL només lectura. El guard PHP complet amb mysqli, MySQL 8, bloqueig de rang, HTTP/SMTP, factura, SIF, Redsys i hosting **NO EXECUTATS**.

**No resol:** governança de codis històrics `#`, consum/alliberament post-Redsys KO de `UNIQUE`, binding de `curs.ID_PREU`, bypass del pricing OFF ni habilitació fiscal, que continuen en els seus fronts/decisions. `original/` i `codi-drive/` intactes.


### Ajust d'escalabilitat MEETING — FOR SHARE, sense serialitzar compradors

**SUPERADA PARCIALMENT PER aquesta addenda** la referència anterior a `trobades ... FOR UPDATE`. Com que un codi `MEETING` és legítimament **reutilitzable**, la relectura del prefix actiu al snapshot ara fa **`SELECT ... FOR SHARE`** (guard blob `b47a87b4addf837f73a716d57be95d9a72e00635`, commit `1780f22126f19363ff8e26b947d30da75f14cf0f`). Dos alumnes poden tenir simultàniament bloquejos compartits sobre la mateixa fila i inserir dos snapshots diferents; un administrador que actualitzi la regla o afegeixi un duplicat ha d'esperar fins al COMMIT/ROLLBACK en aïllament `REPEATABLE READ` amb next-key locks. Això és **disseny implementat**, no una prova MySQL real de locks.

El test de dues connexions ara inclou **dos compradors simultanis** sobre `MEETING` (ID_INSC 88/89 diferents), edit d'un administrador i inserció d'una fila amb el mateix prefix mentre la primera matrícula encara manté el `FOR SHARE`. Expectatives: ambdós compradors legítims completen, editor/duplicador rep lock wait timeout 1205. Fitxer `web/tests/uc020d_claim_two_connections_mysql_test.php` blob `952b895f03f6670f5c58941e66ff4c724f141628`; **NO EXECUTAT** MySQL. Contracte estructural `web/tests/uc020d_meeting_snapshot_contract_test.cjs` blob `3d7a607d47bae134da1addc93b0ed377246e500d`; inspecció directa dels blobs de GitHub, **15/15 PASS** de tots els invariants, sense afirmar execució integrada de l'script Node. L'SQL de preflight conté **7 SELECT-only** i no s'ha executat físicament.

El risc de bloqueig ampli per l'absència d'índex de prefix es conserva: fins i tot un `FOR SHARE` sobre un escaneig pot bloquejar escriptors sobre molta taula. No fixar rendiment ni aptitud de PROD sense MySQL i diagnòstic d'índexs; no crear DDL sense autorització. Cap canvi a #953, `original/`, `codi-drive/`, cobraments o flags.


### Evidència addicional de `trobades` al dump WEB-DEV

Anàlisi **local i només lectura** del dump aportat `web_dev (4).sql` (SHA-256 `f6aa7f7fc21ae3c84e801c6f2d3e835bd279e5f375670d918b56bf7604724d65`): taula `trobades` amb **15 registres**, **8 marcats `ESTAT=1`**, **6 d'aquests amb codi no nul**, i **0 grups de prefix actiu repetit** segons comparació normalitzada `casefold` Python. L'esquema exportat és **InnoDB** amb índex primari d'`ID` i índex d'`ID_URL`, **sense índex pel prefix del codi**. No s'exposen codis, DNI ni registres particulars.

Aquestes xifres només descriuen el dump del 16/10/2026, **no** el MySQL actual, la col·lació exacta ni una prova de locks/rendiment. El preflight versionat calcula per SQL de lectura exclusiva el nombre de prefixos duplicats actius; la prova real queda ajornada. **No deduir** que els codis de trobades del dump encara són vigents o compatibles amb tots els consumidors.
