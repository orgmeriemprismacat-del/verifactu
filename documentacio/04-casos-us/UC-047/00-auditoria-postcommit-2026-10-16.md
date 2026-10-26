# UC-047 — Auditoria delimitada de sincronització postcommit SIF → llegat (16/10/2026)

**Estat:** PARCIAL / NO-GO funcional. **Tall main:** `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`. Cap merge, activació, migració, FTP ni desplegament.

## Regla i procedència
Segons `AGENTS.md` i `DEC-GOV-2026-10-11-01`, el SIF és la font fiscal/econòmica. La projecció llegada s'executa després del commit i el seu fracàs no reemet factura ni recrea càrrec. La fitxa històrica `documentacio-pendent-validacio/06-fitxes-funcionals/uc-047.md` (blob `03e21c634ee22eee9507ef582a3ea92280d308f9`) és `STRUCTURED_DRAFT_NEEDS_CASE_REVIEW`, no evidència d'E2E. L'UML històric `documentacio-pendent-validacio/07-uml-integrat/uc-047-sincronitzar-estat-cap-llegat.md` (blob `54b9eb4aed781abcf0b4342f3289a69e1cbf9dbd`) és anterior a canvis de codi i **queda SUPERAT PARCIALMENT per aquesta relectura**: el repositori actual ja inclou `LOCATE(UUID_FACTURA,OBSERVACIONS)`, que evita repetir exactament el marcador del mateix UUID. No implica idempotència per versió/estat ni detecció de conflictes.

## Recorregut observat (revisió estàtica)
- `sif/src/Service/RedsysLegacySyncingProcessor.php` (blob `9465957d4b90405398ce73223e9e507bd584b639`) invoca primer `inner->process()`, i després despatxa projeccions diferenciades: deute de curs retirat, rebut compartit, CURS, PACK, GRUP i el resum `syncAfterSifSuccess` si hi ha `legacy_sync`. L'èxit del procés fiscal i la confirmació de commit són responsabilitat de l'adaptador intern; no estan demostrats pel nom d'aquest wrapper.
- `sif/src/Service/LegacySyncService.php` (blob `3e01a8825cdf8a112e970a2f8e08b65e86dfcd07`): `syncAfterSifSuccess(legacyDb,relations,uuidFactura,numVisible,estatCobrament)` accepta relacions `REGAL` i `INSCRIPCIO`; ignora altres tipus i relacions sense `source_id`. No retorna recompte per fila, checkpoint, incidència ni confirmació del commit previ. PACK/GRUP utilitzen mètodes addicionals de projecció de pagament amb locks i guardes SIF, no equivalents a aquest resum.
- `sif/src/Repository/LegacySyncRepository.php` (blob `050ebcdca74bce47325087e8c79c947176bea3ed`): per INSCRIPCIO fa `UPDATE inscripcions`, conserva `FACTURA_RELACIONADA` prèvia mitjançant `COALESCE` i afegeix marcador SIF a `OBSERVACIONS` només si el UUID no hi apareix; per REGAL escriu marcador idempotent per UUID a `regal.OBSERVACIONS`. Els dos `execute()` no validen `rowCount` ni fan relectura de postcondició. Una fila absent o un enllaç antic divergent poden donar èxit aparent. La mateixa UUID amb un estat de cobrament nou no canvia la nota anterior.
- Error SQL en el bucle: propaga excepció; sense transacció llegada propietària del resum complet, pot quedar un subconjunt actualitzat. El commit SIF anterior no es desfà. Reintent no pot comportar cap nova factura, moviment fiscal ni `CHARGE`. La sortida `legacy_sync_executed=true` no acredita per si sola consistència de totes les files llegades.

## Inventari i promoció
| Element | Classificació al tall | Acció |
| --- | --- | --- |
| `LegacySyncService.php` | Ja consolidat parcialment al canònic; defectes pendents | No sobreescriure amb còpia antiga |
| `LegacySyncRepository.php` | Ja consolidat parcialment al canònic; verifica idempotència només per UUID textual | Cal guard/relectura i conflicte explícit amb proves; no promogut aquí |
| `RedsysLegacySyncingProcessor.php` | Canònic amb múltiples circuits especialitzats | No duplicar adaptador |
| `ClaimPaymentLegacySyncService.php`, `CourseLegacyPaymentSyncService.php` i projectors especialitzats | Codi canònic existent, abast per canal pendent de validar | Contrastar proves i E2E per variant |
| `codi-drive/` i `original/` | Referències d'origen, no autoritat postcommit | No s'ha identificat fitxer necessari a promocionar sense riscos |
| Fitxa i UML antics UC-047 | Històric disponible, part de descripció desactualitzada | Conservar; aquest dossier en rectifica límits |
| Aquest dossier | Adaptat/canònic documental en aquesta branca | No equival a UC completada |

## Dependències i col·lisions
- PR **#838** oberta (HEAD `2294b6a53b8c63a63d15b04d63a4830c9ca9afa6`): writer/outbox `web.fact_rels`; NO integrada, no replicar. Té contracte grup-document WEB versus origen/línia SIF.
- PR **#918** oberta (HEAD `cc978ddd4b160e174550ae29a6935f50f4d6ab03`): inspector offline de divergència UC-053; no és reparació productiva ni checkpoint UC-047.
- PR **#883** oberta (HEAD `6a109a837d86187440950c818f682768c66928a6`): clarificació de migració històrica poblada 13/10 versus sincronització nova encara separada.
- PR #234 és **closed / no merged** al consultar-la; no inferir que el seu contingut sigui main.
- UC-053 (divergència), fact_rels, Redsys/UC-003, curs/pack/grup/regal i conciliació de cobrament només en la mesura que consumeixen la projecció; les correccions fiscals i econòmiques corresponen als seus fronts.

## Proves i recuperació exigides
**Revisió estàtica:** PASS per identificar les rutes i els riscos anteriors, no és test executable.
**Proves executades en aquesta auditoria:** NO EXECUTAT (PHP, SQL, CI i integració). No atribuir PASS dels tests existents sense executar-los.
**Entorn:** NO EXECUTAT (MySQL WEB/SIF, sandbox Redsys, SMTP, PRE i PROD).

Casos pendents: sync nominal INSCRIPCIO/REGAL, reintent amb mateix UUID i mateix/diferent estat, fila inexistent, `FACTURA_RELACIONADA` contradictòria, falla a N-èsima inscripció, caiguda postcommit, ordre de locks i concurrència, rollback WEB sense rollback fiscal, worker replay idempotent i traça/incident recuperable. Per cada cas acreditar UUID factura/pagament, ID inscripció, versió i postcondició consultada al WEB. Quan hi ha `NOT_FOUND` o `CONFLICT`, bloquejar èxit funcional i obrir incidència; **aquests codis són contracte a decidir/implementar, no sortides actuals**.

**Pendent de codi/decisió:** resultat tipificat per relació, política de conflictes de factura llegada, versió d'estat i checkpoint, transacció/resumibilitat de projecció i registre durable d'incidències. Qualsevol canvi compartit amb els fronts anteriors exigeix coordinar fitxer/prova/PR abans d'implementar-lo. Validar esquema real, credencials separades per entorn, dades i permisos abans de proves d'integració.

**Conclusió:** documentació reconciliada parcialment; funcionalitat UC-047 **NO-GO** fins a completar i executar les proves i les correccions de recuperació.


## Addenda d'implementació UC-047 — 16/10/2026 (branca #946, no integrada)

**Nou tall contrastat:** main `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`. La PR #838 **ja és merged**; l'afirmació de la secció de dependències anterior («#838 oberta») és un antecedent del tall `e786a4c` i queda **SUPERADA PER** aquest estat. #918 i #883 segueixen obertes al tall de la relectura.

### Canvi executable proposat, sense migració ni flags
- `sif/src/Service/LegacySyncPostCommitVerifier.php` **NOU, només PR #946**: valida identificadors de font i referència llegat, deduplica relacions equivalents, bloqueja cada fila `INSCRIPCIO`/`REGAL` en ordre determinista amb `SELECT ... FOR UPDATE` dins una transacció WEB pròpia, i verifica **després** del repositori que existeixin fila, marcador exacte per UUID/número/estat i grup documental esperat quan s'ha proporcionat.
- `sif/src/Service/LegacySyncService.php`: `syncAfterSifSuccess()` delega el resum al verificador. **No** es toquen els projectors econòmics PACK/GRUP ni els lectors del ledger.
- `sif/src/Repository/LegacySyncRepository.php`: **sense canvis**; es preserven `LOCATE(UUID)` i `COALESCE(FACTURA_RELACIONADA,...)`. El verificador impedeix que el seu `void` o un `UPDATE` que afecti zero files es presenti com a sincronització real; si un estat nou no es pot reflectir amb aquest esquema, falla tancat.
- `sif/tests/Integration/GiftLegacySyncProjectionTest.php`: mock del regal adaptat a dues relectures bloquejades i transacció WEB pròpia.
- `sif/tests/run-uc047-postcommit-no-db.php`: 14 escenaris reproduïbles amb PDO simulat (nominal N inscripcions, replay, canvi d'estat mateix UUID, fila absent, rollback, conflicte grup, no-op SQL, regal, no relacions vàlides, ID invàlid, duplicat contradicori/compatible, transacció preexistent i salts de línia a la marca). Comanda: `php sif/tests/run-uc047-postcommit-no-db.php`.

### Error i recuperació després del canvi
- `INSCRIPCIO`/ `REGAL` absent, camp de consulta absent, grup llegat incompatible, SQL aparentment correcte sense postcondició, o mateix UUID amb estat canviat: es llança `SifException` (409), es fa ROLLBACK del **lot de resum WEB**; mai es desfà el commit fiscal anterior, no es crea `CHARGE` ni cap factura.
- A PACK/GRUP, la projecció de `PAGAMENT` és **una operació WEB separada anterior**, i pot haver fet COMMIT abans del resum. Aquest verificador **no** ofereix atomicitat entre totes dues; el worker ha de reprendre idempotentment la fase del resum.
- Els errors propaguen l'excepció cap al consumidor Redsys. **No** existeix encara un checkpoint durable per relació/versió ni es demostra una incidència persistent de cada fallada. No afirmar que el resultat del worker `legacy_sync_executed` equivalgui a la reconciliació de totes les bases.

### Política pendent que impedeix el GO
La nota `OBSERVACIONS` només deduplica per UUID, no per **versió d'estat**. Amb el verificador, un segon estat del mateix UUID (per exemple `UNPAID` → `PAID`) ja no queda falsament com a sincronitzat: es retorna conflicte, fins que es decideixi una projecció estructurada/versionada, els seus consumidors i recuperació. **PENDENT DE DECISIÓ funcional/tècnica; no aprovar silenciosament un nou model d'estats ni reescriure la nota antiga.** També cal confirmar el contracte de `FACTURA_RELACIONADA` quan una inscripció té antecedents multi-document. Cap nova regla fiscal queda aprovada per aquesta PR.

### Proves i evidència
- PHP 8.4.24 CLI, entorn local aïllat: **PASS** de 14 escenaris PDO simulats del verificador, amb hash Git de `LegacySyncPostCommitVerifier.php` coincident amb el blob publicat `c41a5659dac3cd51d6448910a6fd218ff4c70d98`; el runner local té també el mateix blob publicat `27a972b3c7558841cf1b316fcba7767e07c7d076`. Sintaxi del verificador i runner: **PASS**.
- No s'ha executat tota la suite oficial `sif/tests/run-tests.php`, ni PDO MySQL, ni proves de dues sessions, Redsys sandbox, hosting, SMTP, CI, PRE ni PROD. Els mocks del runner no equivalen a provar els locks MySQL, la persistència de la incidència o el procés Redsys real. **No certificar E2E.**
- Pendent contrast d'entorn amb dos workers/retorn Redsys, factura fiscal original immutable, variants PACK/GRUP/REGAL i evolució de l'estat de cobrament. Els tests històrics de PACK i la compatibilitat dels consumers pendents de reexecució després dels canvis mereixen revisió separada.

**Estat de lliurament UC-047 al tall:** DOCUMENTAT a PR #946; IMPLEMENTAT PARCIALMENT a la branca; PROVAT parcialment (offline); VERIFICAT EN MYSQL/DEV: NO; DESPLEGAT: NO. **NO-GO**. Cap merge, FTP, dades, migracions o flags executats.

## Contrast concret de codi-drive / original / canònic (sense promoció cega)

| Fitxer i procedència | SHA blob consultat | Classificació | Per què |
| --- | --- | --- | --- |
| `sif/src/Service/LegacySyncService.php` · main | `3e01a8825cdf8a112e970a2f8e08b65e86dfcd07` | **Adaptat en #946**, no integrat encara | Conserva les millores de saldo fresc PACK/GRUP; el resum deriva al verificador |
| `sif/src/Repository/LegacySyncRepository.php` · main | `050ebcdca74bce47325087e8c79c947176bea3ed` | **Ja consolidat, amb límits** | No s'ha restaurat el write antic de pagament; el nou control verifica la postcondició |
| PR #234 arxivada · servei/repositori | `e3551bd58b32651d57e9c2fa9741318147812e38` / `63487d18a58cab1a03bef15e1ad7f121ad1db418` | **Substituïts; NO promocionar** | Incloïen `PAGAMENT=A_PAGAR` directe en PACK/GRUP sense comprovació fresca del ledger |
| `intranet/ajax/alumnes/efectuarPagament.php` · main | `d79af654a4caccc6764b646f9cd3649641b5d4b8` | **Canònic adaptat però circuit bloquejat** | El fitxer retorna HTTP 503 i `return` abans del seu codi de pagament SIF; no afirmar funcionalitat activa |
| `codi-drive/intranet-actual/ajax/alumnes/efectuarPagament.php` | `c8494ae641e924352e5cb92b81bfd1278761c659` | **Referència candidata; no promoció directa** | Conté `issueInvoiceWithPayment` i `registerPayment`, però la barrera 503 de main és una contenció explícita pendent de cutover |
| `original/intranet/ajax/alumnes/efectuarPagament.php` | `ff46d67acc3e3a85ccca76b13b9add6f3d55deb3` | **Substituït** | Retorna a `Intranet::efectuarPagament` amb paràmetres GET; no restaurar escriptura fiscal llegada |
| `web/PagamentRegalAutomatic.php` · main | `b26cc6c77ef84b84237143b37962cd4a69404e9b` | **Canònic amb consumidor de marcador pendent de determinar** | La lectura contrastada no mostra el reconeixement `sifPaid` que apareix a la candidata |
| `codi-drive/pay-prisma-cat-canvis-verifactu/PagamentRegalAutomatic.php` | `edd9cdda901956ed334284f8d9ed0035cde06506` | **Pendent de revalidar al front REGAL** | Detecta `SIF ... PAID UUID` en `regal.OBSERVACIONS`; coordinar amb UC-017/018, PR #934 i front aparcat #837, no copiar en bloc |

**Límit transaccional no verificat:** els tests PHP amb PDO simulat assumeixen semàntica de rollback. Abans d'utilitzar la projecció en entorn real cal confirmar que `inscripcions` i `regal` utilitzen motors amb transaccions efectives (p. ex. InnoDB); una transacció PDO sobre MyISAM **no** garanteix rollback. També cal assegurar `PDO::ERRMODE_EXCEPTION` al hosting i provar les dues connexions SIF/WEB amb permisos acotats.

**Pendents addicionals:** revisar la persistència real del consumidor `RedsysLegacySyncingProcessor` davant error postcommit i l'estat terminal del job, sense duplicar les correccions de UC-003; verificar que la UI de regal llegeix el marcador del document correcte abans de concedir drets. L'activació del pagament de la intranet és una decisió i prova de canal diferent d'UC-047.

## Precisió de recuperació comprovada a `main` — 16/10/2026

Lectura de `sif/src/Service/RedsysCallbackWorker.php` (blob `3758593ff86ec2f136b22ac6612fe9a832befc94`): el worker **no** tracta tots els errors postcommit igual.
- `SifException` amb codi **409 o 422**: `INCIDENT` terminal de la cua del job, via `markIncident()` i `IncidentRepository::openDetailedWithJournal()`; **no hi ha RETRY automàtic**. Exemples UC-047: fila inexistent, grup contradictori, UUID amb nou estat no projectat o dades d'entrada invàlides. La reparació/reobertura posterior requereix procediment autoritzat i contrast del SIF; cap segona factura.
- Error de lectura/preparació WEB o transacció WEB que no pot començar/confirmar-se: la branca UC-047 retorna ara **503** mitjançant `SifException::unavailable()`, classificable pel worker com a **RETRY** amb backoff fins al màxim configurat; si s'esgota, deriva a `INCIDENT`. Una fallada de COMMIT pot ser ambigua: el replay ha de verificar marcador/estat abans de crear cap canvi.
- `RedsysCallbackWorker::assertCompletedResult()` i `RedsysCallbackQueueRepository::markProcessed()` impedeixen marcar el job `PROCESSED` si no hi ha `ok=true` i UUID de factura/pagament. Això no prova, per si sol, una recuperació per cadascuna de les relacions d'UC-047.

**SUPERADA PER aquest contrast:** qualsevol formulació anterior del dossier que descrigui de manera genèrica una excepció UC-047 com «retryable» o que negui l'existència d'incidència durable de job. Hi ha incidència durable **per job**, però no checkpoint ni semàntica de reparació **per relació**.

### Evidència local actualitzada
PHP 8.4.24: **16 escenaris PASS** (14 originals + fallada transitòria de SELECT i COMMIT ambigu) amb mocks PDO. Els blobs Git verificats coincideixen: verificador `316ac2c3850a8d2d469bb3dfbcc30c33f0a48d04`, runner `6efd1b37de13613d966ec310be8ca7ff7d282e17` i repositori canònic `050ebcdca74bce47325087e8c79c947176bea3ed`; sintaxi `php -l` PASS. També s'ha executat **PASS** el mètode nominal de regal adaptat en un harness focalitzat que usa el blob Git exacte del test `9e7a817ec998ad04c6458b617a35dd03f63a84d5` i un delegador equivalent, **no la suite oficial completa**.

Els workflows GitHub del HEAD de #946 indiquen `failure`, però els jobs `sif-tests`, `php-and-sif-tests` i `pay-domain` inspeccionats tenien **zero passos**. No atribuir aquests vermells al codi sense logs d'errors executats. Proves MySQL/InnoDB i E2E encara **NO EXECUTADES**.

## Tall posterior: barrera explícita de commit SIF i 19 regressions offline

**Nou fitxer adaptat a la PR #946:** `sif/src/Service/RedsysLegacySyncingProcessor.php`, canònic anterior `9465957d4b90405398ce73223e9e507bd584b639`, nou blob `5a14dcd766be009badf46dc107191afa0a2ea088`. Només quan `result['legacy_sync']` és un array, comprova `result['ok'] === true` i `!$sifDb->inTransaction()` abans d'invocar projectors de PACK/GRUP o el resum `syncAfterSifSuccess`. Rebutja una operació no confirmada amb 409 sense escriure cap fila WEB.

**Abast de la barrera:** no modifica els camins diferenciats `WITHDRAWN_COURSE_DEBT`, `shared_receipt_sync` ni CURS sense payload `legacy_sync`. Els seus controls segueixen essent propis dels altres fronts. `result['ok']=true` i `inTransaction=false` són requisits necessaris, però no una prova criptogràfica d'un commit ni una conciliació independent de la BD fiscal.

**Proves addicionals:** al runner `sif/tests/run-uc047-postcommit-no-db.php` (blob `b43fccc385bfe770db865b0e4e10efd338d067e3`) s'han afegit 3 casos de wrapper Redsys:
- amb SIF encara dins transacció, cap anotació WEB (409);
- amb processador fiscal `ok=false`, cap anotació WEB (409);
- amb `ok=true` i transacció SIF finalitzada, el resum s'aplica i `legacy_sync_executed=true`.

**Evidència real d'aquesta revalidació:** PHP 8.4.24 CLI, 19 escenaris **PASS** amb mocks PDO; `php -l` PASS dels fitxers verificats. Els blobs del verificador `316ac2c3850a8d2d469bb3dfbcc30c33f0a48d04`, wrapper `5a14dcd766be009badf46dc107191afa0a2ea088`, repositori original canònic `050ebcdca74bce47325087e8c79c947176bea3ed` i runner `b43fccc385bfe770db865b0e4e10efd338d067e3` coincideixen byte a byte amb els fitxers executats localment. **L'harness local substitueix temporalment només `LegacySyncService` i `SifException` amb delegadors equivalents** per aquests tests focalitzats; no és una execució de tota l'aplicació. Cap controlador SQL PDO real està disponible en aquest entorn. Per tant PDO MySQL, efectes a InnoDB, concurrència, Redsys sandbox, CI funcional i E2E **NO EXECUTATS**.

**Pendents expressos abans de marcar UC-047 acabada:** política/versionat de notes quan canvia l'estat per al mateix UUID, reparació i checkpoints per inscripció, recuperar manualment els jobs amb incident sense repetir l'operació fiscal, confirmació de motors transaccionals `inscripcions`/`regal`, regressions sobre els consumidors complets amb PDO MySQL i comprovació d'entorn DEV. Conservem NO-GO funcional, PR esborrany i cap merge/deploy.

## Tancament de la verificació estructural transaccional (branca #946)

La implementació no assumeix que `PDO::beginTransaction()` garanteixi reversibilitat quan la taula és MyISAM. El verificador fa ara un preflight de lectura a `information_schema.TABLES` per cadascuna de les taules del lot (`inscripcions` i/o `regal`, de la BD connectada amb `DATABASE()`) i només permet escriure si `ENGINE = InnoDB`. No executa cap `ALTER TABLE`, DDL ni migració. Si no existeix informació del motor o és no transaccional, retorna **409** i no s'inicia la projecció. Si la consulta d'inspecció falla per infraestructura, retorna **503**. El preflight és una salvaguarda, no equival a haver validat el motor o els permisos efectius del hosting.

**Arxius actualitzats, blobs verificats byte a byte local/GitHub:**
- `sif/src/Service/LegacySyncPostCommitVerifier.php`: `76db931d66a305e47567d9c6a6058544dfe5fe76` (nou preflight InnoDB);
- `sif/tests/run-uc047-postcommit-no-db.php`: `63aff47abfff9b3286d6b78c47f35a3aa581376d` (19 escenaris anteriors + 2 casos de motor);
- `sif/tests/Integration/GiftLegacySyncProjectionTest.php`: `1aeeca7dfc888a0c0cee09f6d5fc2a3efae3b4e9` (mock de metadata del motor).

**Provat:** PHP 8.4.24, **21 PASS** amb simulacions PDO, prova focalitzada nominal de regal PASS amb el test publicat i servei delegador equivalent, `php -l` PASS dels fitxers revisats. **NO EXECUTAT:** transaccions MySQL/InnoDB reals, dos workers, proves d'entorn, tota la suite oficial o Redsys sandbox. Les dades i motors reals de `web_dev`/`web_pre` i `gestio` no s'han consultat: el preflight pot retornar NO-GO fins que estiguin comprovats.

**Estat UC-047:** millora funcional de seguretat implementada **a la branca** i no a `main`. Seguim amb **NO-GO funcional** per absència d'un contracte aprovat de versió de cobrament, checkpoint per relació i verificació E2E. Cap merge, FTP, migració, flags ni desplegament.


## Complement de revisió UC-047 — bloqueig preprojecció d'un resultat terminal incomplet

A `RedsysCallbackWorker::assertCompletedResult()`, `PROCESSED` exigeix `ok=true`, `uuid_factura` i `uuid_payment` no buits. La via `legacy_sync` de `RedsysLegacySyncingProcessor` comprovava `ok` i el final de transacció SIF, però podia començar la projecció WEB amb `uuid_payment` absent: després, el worker rebutjaria igualment el resultat terminal. Aquesta branca afegeix una comprovació prèvia de `uuid_payment` (cadena no buida), sense canviar l'emissió ni el cobrament SIF. La regressió `sif/tests/run-uc047-postcommit-no-db.php` incorpora absent/buit i verifica cap mutació llegada. **Proves noves no executades en aquesta revisió**, i no equival a E2E ni a política de recuperació resolta.


## Regressió d'integració antiga reemplaçada (UC-047 / PACK)

`sif/tests/Integration/RedsysLegacySyncingProcessorTest.php` encara donava per esperada l'escriptura directa `PAGAMENT = A_PAGAR` i un PACK sense `uuid_payment`. Això és incompatible amb el `LegacyPackLedgerProjectionGuard` canònic i amb `RedsysCallbackWorker::assertCompletedResult()`. El test s'ha **adaptat**: exigeix `409` i cap escriptura WEB quan falta l'identificador de cobrament, i el doble PDO declara que no hi ha transacció SIF oberta. La prova positiva PACK amb fons originals verificats continua sent responsabilitat de la seva suite i de MySQL; aquí no es declara PACK complet. **Test adaptat NO EXECUTAT en aquesta revisió.**


**Revalidació del contracte de resultat del worker:** `RedsysCallbackWorker::assertCompletedResult()` exigeix **tots dos** `uuid_factura` i `uuid_payment` com a cadenes no buides. El preflight d'UC-047 s'alinea també amb el tipus de `uuid_factura` (sense convertir silenciosament un enter a marcador llegat); s'afegeix el cas de regressió amb UUID factura de tipus no textual. **Nova regressió NO EXECUTADA** en aquesta revisió; el tall continua NO-GO.


## Evidència focalitzada de la barrera Redsys UC-047 (16/10)

S'ha extret **literalment** el bloc dels dos guards previs a l'escriptura WEB de `RedsysLegacySyncingProcessor.php` (blob `a55561c90cf31e05668df72f2e3b5d70dd3a605d`) i executat en un harness PHP 8.4.24 aïllat. `php -l`: **PASS**; **7 comprovacions PASS**: resultat nominal, SIF encara en transacció, `ok=false`, `uuid_payment` absent, `uuid_payment` en blanc, `uuid_factura` de tipus numèric i UUID factura buit. En tots els casos invàlids s'obté conflicte 409 **abans** d'invocar la projecció.

Aquest és un **test focalitzat del guard**, no l'execució del fitxer complet ni de la suite versionada. `pdo_mysql` no està instal·lat en aquest entorn local (PDO sense drivers); per tant, `sif/tests/run-tests.php`, SQL/InnoDB, simultaneïtat, callback-worker real i E2E **NO EXECUTATS** aquí. La branca resta DRAFT / NO-GO.
