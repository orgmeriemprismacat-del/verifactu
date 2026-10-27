# UC-016 · GRUP ordinari: un IDPAG, N inscripcions i cobrament conjunt (24/10/2026)

**Regressió de consolidació executable; no és una decisió nova ni un canvi de negoci.** Branca derivada de la integradora [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099) `f05287b257afea0bb4854f8f66803c8380446d44`. Sense canvis a `main`, `original/`, `codi-drive/`, serveis de producció, esquemes o configuració.

## Contracte aprovat i perímetre

Un `IDPAG` identifica l'operació comercial conjunta del GRUP i es pot reutilitzar com a vincle de **N inscripcions**. **No s'ha de crear automàticament un IDPAG, receptor o factura per cada inscripció.** El GRUP ordinari amb **un únic receptor fiscal legítim** pot cobrar conjuntament l'import pendent de les N inscripcions. La factura comuna és possible quan correspon fiscalment i hi ha la cobertura adient; **la política anterior de «factura única obligatòria per IDPAG» està SUPERADA PER** `DEC-INT-PACK-GRUP-2026-10-12-01` i `DEC-FRAC-2026-10-11-01..06`: una mateixa compra pot tenir successius cobraments i diferents factures vàlidament emeses quan falta cobertura. Cada cobrament Redsys té la seva identitat `DS_ORDER`/`UUID_PAYMENT`; això **no divideix l'IDPAG comercial**.

La UC-088 de diferents destinataris per un mateix `IDPAG` té un perímetre funcional separat i **no bloqueja aquesta prova del GRUP ordinari**. El seu guard `SharedSingleRecipientWorkerBoundary` es conserva; no obrir el checkout per a repartiments fiscals no implementats. Casos de tercers o obligacions especials: **PENDENT VALIDACIÓ FISCAL**.

## Recorregut i regressió publicada

Nou runner `sif/tests/run-uc016-one-idpag-multiple-enrollments-no-db.php` amb 8 casos:

- Escenari de referència: `IDPAG=1500`, tres matrícules `701/702/703` de `100.00 EUR`, un únic UUID de factura anterior vàlida.
- Cobrament íntegre `300.00`: exactament tres assignacions `100.00` a les inscripcions, totes sobre la **mateixa factura**.
- Cobrament fraccionat `80 + 120 + 100`: 701 rep `80+20`, 702 rep `100` i 703 rep `100`; tots els imports sumen `300.00` sense nova factura fictícia.
- `150+150`: mateix saldo final i dues distribucions parcials legítimes.
- Ordre de visualització dels membres independent del repartiment canònic.
- Reexecució del mateix pla pur determinista; **no** demostra que Redsys/worker impedeixin un segon CHARGE.
- Delta zero no es converteix en nova assignació de cobrament.
- Excés d'un cèntim, matrícula duplicada, identificador invàlid i formats monetaris exponent/subcèntim rebutjats.

La font de diners d'aquesta prova és **una factura ja emesa i una família d'imports congelats**: `GroupPaymentAllocationPlanner` i `GroupPaymentAllocationPayloadAdapter` són funcions pures i no creen pagaments, factures, `fact_rels` o `IDPAG`. No presentar el test com a validació de la cardinalitat efectiva a MySQL ni del contracte complet del checkout.

## Resultat executable i procedència

Es van llegir els fitxers reals de GitHub i copiar byte-idèntics al runtime PHP 8.4.24. Hashes Git blob verificats:

- Runner nou: `d5da94555e41c71f480c05d222ecdf2cfc125ea0`
- `GroupPaymentAllocationPlanner.php`: `f68b507afe64b0cf991944999ed808514d5600b1`
- `GroupPaymentAllocationPayloadAdapter.php`: `85d117d15a24e45e1cc87167eb637b0eab568d84`
- `SifException.php`: `666b776e462322f5112b52908a178e9a026cc979`

**PHP 8.4.24: 8 PASS / 0 FAIL** (execució normal); **8 PASS / 0 FAIL** amb `php -n`. `php -l` de fitxers executats PASS. Còpia local amb autoloader mínim equivalent, no el bootstrap complet de SIF. [Evidència JSON](../../05-proves-i-evidencies/UC-016/2026-10-24-one-idpag-multi-enrollment-php84.json).

Reexecutar amb el checkout complet quan estigui disponible:

```bash
php sif/tests/run-uc016-one-idpag-multiple-enrollments-no-db.php
php -n sif/tests/run-uc016-one-idpag-multiple-enrollments-no-db.php
```

## Què continua pendent d'implementació i integració

**No duplicar els fronts propietaris.** GRUP `#976/#1099` té els serveis, el postcommit SIF→WEB pertany a UC-047, la composició de correu pre-SMTP està a #1017, els fragments de checkout a #1051/#1078/#1163. La mancança física anterior de `web/inc/SifLegacySummaryReader.php` s'ha tornat a verificar i està resolta a main i #1099; el builder complet i la validació d'entorn continuen pendents a [#1142](https://github.com/orgmeriemprismacat-del/verifactu/issues/1142).

Abans de declarar la UC-016 implementada a `main`, falta integrar de manera selectiva el codi candidat propietari, comprovar que el primer cobrament i els següents comparteixen `IDPAG` comercial i reconcilien les inscripcions amb cobertura de factura prèvia/descoberta, i confirmar que outbox, postcommit i retorn són consumits realment. **NO EXECUTAT**: MySQL amb dues sessions, emissió F1 i CHARGE reals, callbacks Redsys, cues, SMTP, PDF/QR, AEAT, E2E i empaquetat estricte. Github Actions amb jobs buits no substitueix aquestes proves.

**Resultat:** regressió pura provada i documentada; UC-016 encara PARCIAL. Cap merge, FTP, DDL, flag ni desplegament.


## Complement 24/10 — comprovació dels lots SIF abans de projectar WEB

**No n'hi ha prou amb un repartiment pur vàlid:** després de registrar diversos cobraments del mateix GRUP, la projecció WEB només pot reflectir els imports acreditats si **tots els CHARGE i totes les assignacions de factura** es reconcilien amb els **lots de fons per inscripció i la titularitat immutable**. No s'ha modificat la política de negoci ni el motor de liquidació.

La regressió addicional `sif/tests/run-uc016-grup-postcommit-ledger-no-db.php` crida consecutivament les **classes de producció reals** `GroupPaymentAllocationPlanner`, `GroupPaymentAllocationPayloadAdapter` i `SharedReceiptLegacyLedgerPolicy` sobre el mateix UUID d'operació i una única factura prèviament emesa:

- Tres inscripcions de 100,00 €, tres rebuts de 80,00 + 120,00 + 100,00 €, tres CHARGE sintètics i **quatre lots** de fons sintètics → 300,00 € conciliats; import final **100,00 € per inscripció**.
- Després del primer rebut, el resultat admissible és 80,00 € per al primer alumne i zero per als altres dos; **no** marcar el GRUP complet.
- Bloquejos comprovats quan manca un lot, n'hi ha un duplicat, es canvia l'ID d'inscripció, manca titularitat, l'operació o factura és aliena, la cobertura bancària global no quadra, el CHARGE no està confirmat, falta el rebut exigit o se sobrepassa l'import d'un participant.

**Resultats executats:** PHP CLI 8.4.24, `php` **12 PASS / 0 FAIL** i `php -n` **12 PASS / 0 FAIL**, sintaxi de runner i política PASS en ambdós modes. El runner publicat té el Git blob **`0e7cd7a97c5cfb37317c665e0c11b006d29a1881`** i la política productiva és byte-idèntica al blob **`779eed96bd87e5df9c6475197eecce4a095f9652`**. [Evidència exacta](../../05-proves-i-evidencies/UC-016/2026-10-24-group-postcommit-ledger-php84.json).

**Límit important:** la prova és de dades simulades i de polítiques pures. `SharedReceiptLegacyLedgerPolicy` no rep el `IDPAG` com a argument: és responsabilitat del seu caller `SharedReceiptLegacyProjectionService` comprovar el `IDPAG` i llegir les files SIF/WEB autoritatives; aquest caller **no** s'ha executat amb MySQL. No s'han emès factures, cobrat diners, projectat WEB, creat outbox, enviat SMTP ni executat E2E.

Execució al checkout complet:

```bash
php sif/tests/run-uc016-one-idpag-multiple-enrollments-no-db.php
php sif/tests/run-uc016-grup-postcommit-ledger-no-db.php
```

**Estat de tancament:** 8 casos previs + 12 casos addicionals executats com a suites pures; **UC-016 no declarada implementada ni validada en entorn**. Reconciliar el lot en #1099 sense fer merge automàtic.


## Revalidació del manifest PAY després dels darrers merges a main (24/10)

La fotografia inicial que indicava que faltava `web/inc/SifLegacySummaryReader.php` ha estat **SUPERADA PER** el nou estat verificat de main i de la integradora #1099:

- El fitxer existeix a ambdós arbres amb el mateix Git blob **`c975d17abf2205d75d5fcdb107ee0e1c6042af19`**.
- Els dos manifests declaren `inc/SifLegacySummaryReader.php` a la llista `webFiles`. Blobs de manifest: main **`efda9d2ec98f4b2ac31b2f394b6a27fe24225315`**, #1099 **`9bf5e22de62d203a7221dd94f8a26eaa7171d78f`**.
- Aquesta inspecció **resol només la manca física anterior d'aquesta ruta**, no certifica un builder `--require-complete`, paritat de tots els fitxers de release, cap hosting ni la validació funcional UC-047. Conservar l'issue #1142 com a seguiment de proves d'entorn, no com a prova que el fitxer encara és absent.

#1099 ha avançat amb canvis aliens després de la base d'aquesta branca de tests; els blobs del planificador, adaptador i política ledger revisats han continuat idèntics al HEAD comprovat. Cal reconciliar la branca abans d'integrar-la, sense force-push ni merge automàtic.


## Complement 24/10 — exercici del caller real de projecció WEB (PDO sintètic)

El planificador i `SharedReceiptLegacyLedgerPolicy` ja disposaven de 20 comprovacions pures. Per evitar confondre-les amb el cablejat real s'afegeix `sif/tests/run-uc016-shared-projection-caller-no-db.php`, que importa la classe real `SharedReceiptLegacyProjectionService` i li passa dues connexions `PDO` simulades, sense base de dades.

**10 escenaris codificats**: tres cobraments de 80+120+100 € en un sol `IDPAG=1500` per a tres inscripcions, projecció de 100 € per matrícula; replay amb imports absoluts; primer cobrament parcial 80 € sense marcar el grup complet; `IDPAG` bancari equivocat; obligació SIF aliena; matrícula vinculada a un altre `IDPAG` amb rollback de les escriptures anteriors; lot incomplet; ajustament històric; matrícula de tipus no GRUP; i saldo WEB anterior superior als diners SIF verificats.

La fixture retorna files sintètiques de `payment_transaction`, `commercial_operation`, línies comercials, `payment_allocation` i `enrollment_fund_movement`. **No valida** SQL contra MySQL ni locks concurrents. La transacció simulada només restaura estat WEB fictici; no prova el funcionament real del hosting ni del callback.

**Procedència:** `SharedReceiptLegacyProjectionService.php` és Git blob `070806ae3af589d2da38b3aff4c4f7f2e624c850` tant a main com a candidata; `SharedReceiptLegacyLedgerPolicy.php` és `779eed96bd87e5df9c6475197eecce4a095f9652`. Runner nou Git blob `039c51bee9a34cce0aad588e084bc7bc584c126c`.

**Verificació en aquesta represa:** 10 escenaris identificats i 7 comprovacions estructurals del codi **PASS per inspecció estàtica de font**. **NO EXECUTAT** el nou runner amb l'autoloader complet ni acreditat el lint del blob publicat, PHP sobre les classes versionades, MySQL, Redsys, worker, HTTP, SMTP, PDF, AEAT o E2E. Les 20 comprovacions pures de l'apartat anterior no s'han tornat a executar avui.

```bash
php -l sif/tests/run-uc016-shared-projection-caller-no-db.php
php sif/tests/run-uc016-shared-projection-caller-no-db.php
```

**Integració pendent:** #1302 divergeix de #1099 (comparació: 8 ahead / 46 behind respecte a la integradora). Sense rebase, merge, force-push, DDL, FTP, flags ni desplegament. La UC-016 continua PARCIAL/NO-GO.


## Reconciliació a la integradora #1099 i execució PHP real — 24/10

Aquest dossier i sis fitxers més de #1302 s'han promocionat per Git blob a la candidata [#1312](https://github.com/orgmeriemprismacat-del/verifactu/pull/1312), derivada de `#1099@701d17a22eb9cf5f3315e412dcbe052151b95132` (sense merge a la integradora ni a main). Compare inicial: **1 ahead / 0 behind i set fitxers només afegits**.

### Error d'IDPAG detectat i corregit en la candidata
A `SharedReceiptLegacyProjectionService::sync()`, la conversió `(int) ($sync['idpag'] ?? 0)` acceptava lexemes com `'1500bad'` i els reduïa a `1500`, la qual cosa podia seleccionar el CHARGE del grup 1500 malgrat una identitat de payload incorrecta. La candidata valida ara **integer positiu o cadena decimal canònica positiva dins del rang enter** abans de fer consultes: denega textos amb sufix, exponent, decimal, booleans, arrays, `null`, zero i overflow. La cadena `'1500'` continua sent vàlida. És un reforç del perímetre existent, no un canvi de política de facturació.

La modificació del servei SIF (únic fitxer productiu en aquesta candidata) té blob Git `77fb52509c2913543306fa90c0ddf979d4c3339d`, partint del blob anterior `070806ae3af589d2da38b3aff4c4f7f2e624c850`. Runner amb 12 escenaris `67e5067b20a7be2411d49a9de41c4cf7feb4f1d5`; política ledger `779eed96bd87e5df9c6475197eecce4a095f9652` i excepció `666b776e462322f5112b52908a178e9a026cc979` inalterades.

### Resultat verificat
PHP **8.4.24 CLI** executant les fonts bytes-idèntiques (hash Git comprovat) amb connexions `PDO` simulades: **12 PASS / 0 FAIL**, exit 0, `php -l` PASS per projector, política i runner. El **control negatiu** amb el projector antic genera **11 PASS / 1 FAIL esperat**: falla el rebuig d'IDPAG malformat i demostra que la nova regressió distingeix el defecte. `php -n` no carrega `PDOStatement` en aquest runtime, per tant el runner amb PDO **no és executable** en aquest mode; no és un FAIL de negoci.

Aquesta evidència **supera** les notes anteriors que deien que el runner de projecció només havia estat inspeccionat estàticament. Evidència actualitzada: `documentacio/05-proves-i-evidencies/UC-016/2026-10-24-shared-projection-caller-fake-pdo.json`.

### Límits i sortida
S'han provat classes reals i PDO fictici; encara **NO** s'ha executat MySQL real, dues sessions, SQL de producció, Redsys, callback, worker/outbox, SMTP, AEAT, builder de release o E2E WEB-DEV→PAY-DEV. La PR #1312 continua DRAFT i requereix reconciliació autoritzada amb #1099, verificació d'entorn i el seguiment dels owners abans de classificar la UC-016 com a completament implementada. No merge, FTP, DDL ni flags.


## Addenda · validació de totes les identitats comercials del projector

Durant la continuació del 24/10 s'ha detectat que la validació de l'IDPAG d'entrada (ja resolta en aquesta candidata) no s'aplicava encara a tots els límits de dades: el projector convertia amb `(int)` tant `SNAPSHOT_JSON.source_id` de les línies fiscals com `inscripcions.IDPAG` de WEB. Per tant, un literal textual no canònic com `701bad` o `01500` podia prendre el valor enter d'una matrícula o un grup existent abans de la conciliació. Encara que les dades normals de MySQL sovint siguin enteres, la projecció ha de **fallar tancada** si les fonts no coincideixen en identitat canònica.

La candidata `SharedReceiptLegacyProjectionService.php@d8d9734a15117d107139dd854fbb5ed9f953c648` centralitza `canonicalPositiveId()` i l'usa **abans** de llegir el CHARGE pel DS_ORDER, en cada `commercial_operation_line.SNAPSHOT_JSON.source_id`, i en cada matrícula WEB rellegida sota `FOR UPDATE`. Permet enters positius i cadenes decimals canòniques positives representables com a enters; denega sufixos, zeros inicials, booleans, exponent, arrays, zero i overflow. No modifica el ledger, la política fiscal, els rebuts o els PDF.

Runner ampliat a **15 casos codificats** `sif/tests/run-uc016-shared-projection-caller-no-db.php@0afccaee6f4ff5d1edfc014030a290eabac33210`. Els tres casos nous comproven format canònic legítim dels camps fiscals/WEB, línia fiscal amb àlies i matrícula WEB amb àlies més rollback de transacció simulada.

**Resultats reals acotats d'aquesta addenda:** sis comprovacions estructurals de font Git PASS; reproducció literal del mètode validador en PHP CLI 8.4.24: 16/16 valors acceptats/rebutjats com s'esperava, sintaxi PHP PASS. **No s'ha executat el runner nou de 15 casos amb els blobs productius exactes** (ni fet `php -l` al fitxer complet actual). Els 12 PASS de l'apartat precedent corresponen a **la versió anterior** del runner i projector: conservar-los com a evidència històrica, no reutilitzar-los per declarar PASS de la candidata actual. Dades de prova i límits en `documentacio/05-proves-i-evidencies/UC-016/2026-10-24-shared-projection-caller-fake-pdo.json`.

Continuen **NO EXECUTATS**: PDO/MySQL de hosting i bloquejos reals, callback/worker postcommit sota errors, persistència de Redsys i idempotència bancària, sender de correu, builder estricte, AEAT, HTTP i E2E. La PR #1312 segueix DRAFT sobre #1099. **Cap merge, DDL, FTP, flag ni deploy; UC-016 global PARCIAL.**


## Addenda · identitat fiscal estricta abans del repartiment del CHARGE

La revisió del servei pre-commit ha identificat una conversió equivalent a la ja corregida en la projecció: `GroupConfirmedReceiptFundAttributionService::allocate()` convertia `factura_linia.SOURCE_ID` amb `(int)` abans de lliurar les línies a `GroupPaymentAllocationPlanner`. Un valor no canònic com `701junk` podia passar a ser l'ID de la matrícula 701, malgrat que el planificador pur rebutja aquests formats si els rep sense convertir.

**Correcció de codi publicada només a #1312:** `sif/src/Service/GroupConfirmedReceiptFundAttributionService.php@369e689d9cbdd1f4db63fdfe21516916d34063ab` exigeix que cada SOURCE_ID de línia INSCRIPCIO sigui un enter positiu o cadena decimal canònica positiva dins del rang enter, abans d'acumular i repartir diners. Preserva els guards de línies de descompte, import de factura, cobrament CONFIRMED, pagaments històrics i atomicitat. Fitxer anterior `@13469fc66078f32051b3433da3e4b95bf6b25e73`, encara present a main/#1099.

S'afegeix `sif/tests/run-uc016-group-fiscal-source-id-no-db.php@4924cafa64a8e89a1547e30c3c23e96b7941fc81`: **12 escenaris codificats** amb el servei de producció i un PDO simulat que detecta si s'ha arribat a consultar `payment_allocation`. Les variants malformades han de fallar abans del ledger; les IDs canòniques han de continuar avançant fins a la lectura de pagaments. Aquest sentinel **no** demostra la liquidació final ni les assignacions persistides.

**Estat de verificació exacte:** lectura GitHub de codi i runner, 8 controls estàtics PASS; reproducció local del validador en PHP 8.4.24 amb 16 valors PASS (no és una execució del servei complet). **Encara no executat** el runner nou de 12 casos amb les classes reals, el lint del blob complet, PDO MySQL, Redsys, outbox o E2E. Evidència estructurada a `documentacio/05-proves-i-evidencies/UC-016/2026-10-24-group-fiscal-source-id-guard.json`.

Els dos reforços productius d'aquesta PR afecten només el SIF GRUP i la projecció compartida PACK/GRUP, no activen el circuit multireceptor de la UC-088. Cal reconciliar-los amb la integradora #1099 en el moment corresponent i repetir les proves en entorn. **No fusionada, ni DDL, FTP, flags, notificacions reals o deploy.**


## Addenda 25/10 — imports DECIMAL sense coerció abans de distribuir el CHARGE

Una nova revisió del recorregut `RedsysGroupInvoiceService → GroupConfirmedReceiptFundAttributionService → GroupPaymentAllocationPlanner` ha detectat que el parser intern del servei d'atribució del GRUP feia `trim((string) $value)`. Aquesta conversió acceptava automàticament quantitats no autoritzades, com un `float` o un booleà, abans de contrastar-les amb el CHARGE. Això vulnera el principi de comparar imports DECIMAL exactes sense arrodoniments, encara que el driver MySQL normalment retorni els DECIMAL com a cadenes.

**Correcció a la candidata #1312:** `sif/src/Service/GroupConfirmedReceiptFundAttributionService.php@7b0132045ca7be753ba963dd3b7f4ea3117fbc99` verifica `is_string($value)` i el patró monetari **abans** d'interpretar cèntims. Ja no fa cast ni trim. Preserva com a legals `'0.00'`, `'1.5'`, `'100'`, `'100.00'` i altres cadenes decimals exactes dins de rang, sense arrodonir. Denega enters/floats/bools/arrays/null, espais, notació exponencial, zeros inicials i imports amb fraccions de cèntim. No canvia la política de factures ni crea CHARGE.

S'ha versionat `sif/tests/run-uc016-group-attribution-exact-money-no-db.php@679aeea33d49e35974c3e0d3bccc84013a50ad6c` amb **25 escenaris** que invoquen per reflexió el parser de la classe real, sense necessitat de connexió. **Executat localment** el fragment literal del parser corregit amb PHP 8.4.24: **25 PASS / 0 FAIL**, exit 0 i lint PASS del fragment. **NO EXECUTAT** el runner versionat complet que importa la classe SIF, ni la classe completa amb MySQL, ni Redsys/worker/outbox/E2E. No s'ha de presentar la reproducció acotada com a prova d'integració. Evidència: `documentacio/05-proves-i-evidencies/UC-016/2026-10-25-group-exact-decimal-source-boundary.json`.

**Tancament pendent:** reexecutar les tres regressions d'IDPAG/ledger i aquest runner al checkout real, validar SQL MySQL i concurrència, idempotència del callback bancari, projecció WEB postcommit i release amb PAY-DEV/WEB-DEV. PR #1312 continua DRAFT contra #1099: cap merge, FTP, DDL, flags o desplegament.


## Tall 26/10 — identitat íntegra dels lots i execució dels runners exactes

La revisió del recorregut `SharedReceiptLegacyProjectionService → SharedReceiptLegacyLedgerPolicy → WEB` ha detectat que l'adaptador convertia `ID_FACTURA_LINIA`, `ID_INSC_DESTI` i `FISCAL_SOURCE_ID` a `int` abans de validar-los. Fins i tot amb els guards anteriors, una font fiscal malformada podia passar de `'701tail'` a matrícula `701` en aquesta última frontera. **No es tracta d'atribuir un nou import:** el defecte era la possible pèrdua d'identitat en interpretar el ledger.

**Correcció a la candidata #1312 (no a main):**
- `sif/src/Service/SharedReceiptLegacyProjectionService.php@3a2277c453895b87bd6732d5da35fde256777aa5` preserva els valors SQL originals dels tres identificadors del lot, sense casts.
- `sif/src/Service/SharedReceiptLegacyLedgerPolicy.php@b35818c2047d26192b94dc2561cd806deaa5dab9` valida `invoice_line_id`, `id_insc` i `fiscal_source_id` com a enters positius o cadenes decimals canòniques dins de rang, abans de reconèixer el lot. Es mantenen la comprovació de titularitat, el conjunt complet de CHARGE i les sumes per inscripció.
- `sif/tests/run-uc016-grup-postcommit-ledger-no-db.php@8b3612b225f0af3a6655089a57bd143d1395ad10`: quatre regressions noves (16 casos totals) per valors numèrics canònics i identitats amb sufix, zero inicial, notació exponencial, booleans, arrays i overflow.

**Execució local efectiva de les fonts exactes de GitHub, PHP CLI 8.4.24:** els Git blob dels fitxers PHP d'origen i dels quatre runners s'han verificat amb `git hash-object`. S'ha utilitzat un carregador mínim en lloc del bootstrap complet; les dependències del constructor del servei d'atribució s'han simulat quan el runner només comprova el límit pre-SQL. `php -l` PASS i **61 PASS / 0 FAIL** sumant els quatre runners versionats: `8/8` planificació, `16/16` ledger, `12/12` frontera fiscal abans de payment_allocation i `25/25` parseig decimal per reflexió. A més, un harness local independent sobre la política de ledger exacta ha passat `43/43`; el control negatiu, amb conversió anterior reconstruïda (no blob històric exacte), produeix `17` fallades esperades.

**Límits:** aquestes proves no executen SQL contra MySQL, transaccions reals, Redsys, el callback/worker complet, outbox/SMTP, builder estricte, FTP ni el recorregut E2E. Tampoc proven el runner complet `run-uc016-shared-projection-caller-no-db.php` en la seva darrera versió de 15 casos. Els `61 PASS` no són un GO d'entorn.

Evidència canònica d'aquesta continuació: `documentacio/05-proves-i-evidencies/UC-016/2026-10-26-native-four-runners-php84.json` i `2026-10-26-ledger-lot-identity-php84.json`.

**Integració encara separada:** `main@c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45` i `#1099@701d17a22eb9cf5f3315e412dcbe052151b95132` han divergit (32 commits de main per darrere de #1099; #1099 resta DRAFT i `mergeable=false`). No s'ha mogut #1099, no s'ha fusionat #1312, ni fet DDL, FTP, flags o desplegament. El guard UC-088 multireceptor continua vigent.


## Tall 26/10 nit — cinquè runner real del projector WEB superat

S'ha superat **el bloqueig de prova offline del projector compartit** dins la candidata conjunta [#1334](https://github.com/orgmeriemprismacat-del/verifactu/pull/1334). He recuperat de GitHub els **cinc fitxers PHP exactes** de la branca `integration/uc016-guards-release-combined-20261026`, els he escrit en un directori temporal local i he comprovat cadascun amb `git hash-object` abans de fer-los servir:

- `sif/tests/run-uc016-shared-projection-caller-no-db.php@5ec1a7510c49f74acebc1ad1a0aaf687000a2666` (**18 escenaris**, no 15).
- `sif/src/Service/SharedReceiptLegacyProjectionService.php@3a2277c453895b87bd6732d5da35fde256777aa5`.
- `sif/src/Service/SharedReceiptLegacyLedgerPolicy.php@b35818c2047d26192b94dc2561cd806deaa5dab9`.
- `sif/src/Exception/SifException.php@666b776e462322f5112b52908a178e9a026cc979`.
- `sif/src/autoload.php@90a706911186688d3f4e81cdcd3ef137dddadbd8`.

**Execució efectiva:** PHP CLI **8.4.24**, extensió `PDO` carregada, `php -l` PASS en els cinc fitxers i el runner executat amb `error_reporting=E_ALL`, exit code 0: **18 PASS / 0 FAIL**. Es prova el servei real de projecció, les regles reals del ledger, els seus quinze casos previs més tres comprovacions d'identificadors de lot sense coer­ció, transaccions/rollback i reintents. `PDO` i `PDOStatement` són falsos deterministes: **no s'ha executat cap consulta SQL real ni un cobrament**.

Els quatre runners natius d'UC-016 executats anteriorment tenen una evidència separada de **61/61 PASS**; el balanç de cobertura offline publicada és **79/79 PASS**, sense comptar proves duplicades de harnesses auxiliars. Aquest tall **supera** expressament les anotacions històriques del dossier que deien que el cinquè runner era pendent o tenia 15 escenaris.

Nova evidència: `documentacio/05-proves-i-evidencies/UC-016/2026-10-26-native-projector-postcommit-php84.json`.

**Integració/DEV pendents:** builder real `--require-complete`, validació del manifest privat PAY al checkout complet, dependències transversals, MySQL 8 i locks/dues sessions, Redsys TEST i duplicats `DS_ORDER`, outbox/correus, verificació HTTP WEB-DEV→PAY-DEV i E2E. GitHub Actions continua amb execucions anteriors que no arribaven a cap pas; no atribuir cap resultat al CI. **Ni #1334 ni #1099 no s'han fusionat o desplegat.**

**Risc nou de reconciliació:** `main@46da43261aa29de0360ac4d99bf7830c6a7c5e6a` ha avançat respecte de l'integrador, que GitHub classifica amb **121 commits darrere de main**; aquesta xifra substitueix els talls anteriors de 32. No rebasejar ni copiar en bloc sense auditar decisions i deltes dels altres fronts. **UC-016 = implementació parcial provada offline, NO-GO de DEV fins superar builder/integració.**


## Tall 26/10 tard — builder PAY privat restaurat i 35 proves natives

La reconciliació amb `main` ha identificat que la candidata mantenia el builder antic de #1099 i podia publicar en `web-dev/htdocs` rutes de retorn **PACK** sensibles quan constaven als manifests amplis. Per no refer-ne la implementació ni solapar el front UC-015, s'ha promocionat **literalment** el builder de `main` al candidat conjunt #1334:

- `sif/scripts/build-pay-dev-overlay.cjs@9551ab2cc46385187a23d47cbd8d04af6bc20ca2` (SHA exactament igual a `main` del tall auditat).
- El builder conserva el retorn privat GRUP i exclou el retorn PACK de `web-dev/htdocs` tant en `webFiles` com en `webRuntimeFiles`. La funció de còpia deduplica únicament la mateixa font+destí, continuant rebutjant col·lisions amb fonts diferents.
- S'ha ampliat `web/tests/pay_domain_release_safety_test.cjs@fa83cacf3e82262f1a74ef90e315dbdb66213436` amb les proves de filtratge privat PACK per les dues llistes i la còpia única del helper `PrismaPayUrls.php`; també s'ha corregit la fixture per no materialitzar accidentalment fitxers absents i incloure els tres helpers GP2 quan el builder els exigeix.

**Execució nativa local:** Node.js **22.16.0**, els dos fitxers byte-idèntics de GitHub verificats amb `git hash-object`, `node --check` PASS; test del builder real en un arbre de fonts **sintètic i aïllat**, amb guia sintètica, **35/35 PASS, 0 FAIL**, exit 0. Les dues proves noves de privadesa fallen explícitament en una còpia mutada **només en local** on s'han eliminat els guards de PACK (**33 PASS, 2 FAIL esperats**). Aquest control negatiu no ha modificat GitHub. Evidència: `documentacio/05-proves-i-evidencies/UC-016/2026-10-26-native-builder-pack-privacy-node22.json`.

**Limitació estricta:** el test sintètic del builder no executa la còpia íntegra de les 1076+ fonts en checkout real ni els inspectors PHP de `--require-complete`. No és un certificat de paquet DEV, ni prova MySQL, Redsys, outbox, FTP o E2E. Les 79 proves PHP offline de la UC-016 continuen acreditades separadament.

**Risc pendent de la integradora:** la comparació de tres arbres complets (base, main, #1099) ha aïllat conflictes addicionals a `NotificationMailComposer`, `RedsysGroupPaymentIntentService`, manifest PAY i cinc runners UC-002/UC-023 antics esborrats a #1099 però amb versions noves a main. Cal continuar la reconciliació selectiva amb els owners, no forçar merge de 121 commits. `#1334` continua DRAFT, sense cap merge ni desplegament.


## Tall 26/10 nit — reconciliació dels guards UC-130 i UC-088 al PAY

Els deltes de tres vies del **RedsysGroupPaymentIntentService** mostraven dues proteccions legítimes no presents alhora en la integradora: `main` incorporava la barrera `Uc130LegacyCheckoutOwnershipGuard::withLegacyIdpag` abans de llançar qualsevol creació d'intent GRUP, mentre que #1099 incorporava `SharedPaymentFractionIngressBoundary::assertNoIgnoredSelection` per no ignorar una selecció fiscal per receptor UC-088. La candidata conjunta **#1334** ja porta físicament la classe UC-130 amb el blob de `main`, però fins aquest tall no en cridava la barrera des del flux GRUP.

**Correcció implementada únicament a #1334:** `sif/src/Service/RedsysGroupPaymentIntentService.php@b93caf3c6f5a3d62819817d861b3e2cc01cfcb3f`. `create` crida l'embolcall `Uc130LegacyCheckoutOwnershipGuard::withLegacyIdpag` i només dins de la seva operació executa `createInternal`, que conserva **com a primera validació** `SharedPaymentFractionIngressBoundary::assertNoIgnoredSelection`. Les funcions existents de validació de quantitats exactes, `IDPAG`, confirmació fiscal, stager, `DS_ORDER` i registre no es reescriuen.

La nova regressió `sif/tests/run-uc016-group-ownership-and-fraction-gates-no-db.php@30cefa17dfb41647ac1741e17147cf4f61b54f74` conté **sis casos**: rebuig de selecció UC-088 directa o dins de `billing_confirmation`, rebuig encara amb valors buits/null, rebuig de `IDPAG` no canònic i rebuig UC-130 de transaccions SIF/WEB ja obertes abans d'una admissió. El workflow de #1334 està actualitzat per executar-lo.

**Evidència d'aquest tall:** sis comprovacions **estàtiques del codi i manifest Git PASS**; **NO** executat encara el nou runner PHP complet de sis casos ni provades transaccions MySQL/locks de la UC-130. No sumar aquests sis casos als **79/79 PASS** anteriors fins a una execució efectiva. Evidència `documentacio/05-proves-i-evidencies/UC-016/2026-10-26-grup-uc130-uc088-gate-composition.json`.

La integració és una preservació dels guards aprovats en fronts diferents, no una autorització nova de multireceptor, ni canvi de la configuració `PRISMA_UC130_ENABLED`. La #1099 continua per reconciliar amb main, especialment composer de correus UC-130/USOC i cinc proves UC-002/UC-023. **No merge, no DDL, ni FTP, flags o desplegament.**


## Addenda 27/10/2026 — selectors fiscals profunds del GRUP ordinari (PR #1350)

**Defecte reproduït en PHP natiu sobre fonts Git exactes:** l'entrada ordinària i el worker de receptor únic no rebutjaven mapes fiscals (recipient_map, billing_by_inscription, recipient_scoped_protocol, etc.) amagats dins metadades arbitràriament imbricades. Els guards anteriors cobrien altres selectors a qualsevol nivell i mapes a arrel/scope/items, però no aquest supòsit. Test de prepatch: **5 PASS / 14 FAIL** en l'ingress i **2 PASS / 6 FAIL** en el worker congelat; no és evidència d'un cobrament bancari efectuat.

**Implementació en DRAFT, no a main:** SharedPaymentFractionIngressBoundary amplia únicament el rebuig de seleccions fiscals explícites; SharedSingleRecipientWorkerBoundary aplica el mateix escàner profund al snapshot signat abans dels guards històrics. Es conserva íntegrament createRecipientScoped() / protocol UC088_V1 a la ruta separada, sense generar nous CHARGE ni alterar autoritat fiscal. Un GRUP/PACK d'un únic receptor i metadades no fiscals segueixen admesos. Aquest canvi **aplica** DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT i DEC-FRAC, **no introdueix una nova decisió**.

Regressió versionada sif/tests/run-uc016-nested-recipient-map-ingress-no-db.php: **28/28 PASS PHP 8.4.24**, lint PASS en fixture aïllada de blobs exactes. El test complementari run-uc016-group-ownership-and-fraction-gates-no-db.php s'amplia per comprovar create() + PDO fals, però **encara no s'ha executat nativament contra el checkout complet**; workflow l'hi incorpora. Evidència i hashes: [2026-10-27-nested-recipient-ingress-native-php84.json](../../05-proves-i-evidencies/UC-016/2026-10-27-nested-recipient-ingress-native-php84.json).

**NO-GO:** no donar per superats el builder --require-complete, la resta de suites PHP, MySQL8/locks, Redsys TEST, callback, projector WEB, outbox, HTTP WEB/PAY-DEV, SMTP/PDF/AEAT o FTP. Els jobs Actions consultats tenen zero passos (problema d'infraestructura) i no certifiquen el gate. PR #1350 DRAFT; no merge a main ni activació de flags.


### Addenda 27/10/2026 — paritat amb PACK (UC-015, dependència de UC-016)

La regressió ja existent run-uc088-fraction-ingress-no-db.php exigia el guard profund en cinc fronteres; la relectura de la candidata detectà que mancaven les crides de RedsysPackPaymentIntentService i PackBillingConfirmationPolicy (3/5 abans, **5/5 comprovacions estàtiques després**). La branca #1350 incorpora les dues crides abans d'escollir snapshot o normalitzar el consentiment; no substitueix l'escriptor ni el circuit separate UC088_V1.

La prova nativa aïllada del PackBillingConfirmationPolicy original no mostrava un 409 previ; després de la correcció retorna 409 abans de requerir CourseBillingConfirmationPolicy. El runner nou amplia la cobertura a **28/28 PASS natius**, amb fonts Git exactes. **La ruta completa de PACK i els tests fake PDO de create() encara no s'han executat** amb checkout real. Són canvis en dependència UC-015: requereixen revisió del seu owner abans de fusionar #1350 a main. Els 5/5 controls estructurals no són una prova bancària.

Evidència revalidada: [2026-10-27-nested-recipient-ingress-native-php84.json](../../05-proves-i-evidencies/UC-016/2026-10-27-nested-recipient-ingress-native-php84.json). El gate de release continua NO-GO; zero DDL, FTP, pagaments, SMTP, AEAT o activacions.


### Comprovació de no-regressió sobre suites originals (27/10/2026)

En una fixture aïllada PHP 8.4.24 s'han executat sense alterar-los els runners originals verificats per Git blob: run-uc088-worker-single-recipient-boundary-no-db.php **144/144 PASS** i run-uc088-fraction-ingress-no-db.php --pure-only **49/49 PASS**. Juntament amb les 28 comprovacions del runner nou, hi ha **221 assertions PASS de tres suites** (algunes redundants, NO E2E). El segon runner no s'ha executat en mode checkout complet; l'ordre de les cinc crides de guard s'ha contrastat estàticament (5/5). El builder PAY --require-complete i la validació d'entorn continuen pendents.
