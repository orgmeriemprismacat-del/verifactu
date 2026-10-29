# UC-107/19 · Rebut acadèmic exacte i ACK PACK/GRUP consistent

**Data:** 17/10/2026. **Basat en `main@31f60eeddc10f329ec202f0b7886756b0f8bc14f`.**
**Branca de desenvolupament:** `fix/uc107-batch-ack-enrollment-ids-20261017`. **Cap merge/desplegament.**
Regles vigents: `DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01`
(`DNI+CURS+ANY+MES`, `INSC CURS=0/1`, incloses matrícules impagades)
i decisions V2/recuperació del mateix cas. Aquesta correcció no modifica
cap política comercial/fiscal.

## Defecte de codi verificat en el main inicial

El nou rebut `Uc107EnrollmentReceipt::complete()` i
`completeComponent()` només exigia dos enters positius, després escrivia
`uc107_enrollment_receipt.ID_INSC`/status COMMITTED. No contrastava
en aquella transacció que l'ID de matrícula lliurat fos realment la
fila de **la mateixa identitat acadèmica i IDPAG** que tenia el mutex.
Això deixava un marge d'error d'integració amb un lastInsertId d'un altre
escriptor/participant, fins i tot sense duplicar GET_LOCK. No equival a
afirmar que ja s'hagi reproduït amb MySQL real.

La protecció batch `Uc107EnrollmentBatchScope::completeReceipt()` retenia
només booleanos de components; `confirmPersisted(lastId)` reconeixia un
últim ID arbitrari >0 mentre el recompte de components fos igual.
El caller actual de PACK i GRUP passa l'ID obtingut del darrer INSERT
**després de COMMIT**, però aquest invariant no era exigit pel servei.

## Correcció executable publicada en aquesta branca

1. `web/inc/Uc107EnrollmentReceipt.php`: nou guard privat
   `assertExactEnrollment(IDPAG,ID_INSC)`. Executa
   `matching(null)` ja existent, consulta preparada
   `SELECT ID,IDPAG FROM inscripcions WHERE DNI=? AND CURS=? AND ANY=?
   AND MES=? AND INSC CURS IN ('0','1') LIMIT 2 FOR UPDATE`
   sobre **la mateixa connexió mysqli que ha fet l'INSERT**. Exigeix una
   única fila i ID/IDPAG exactes **abans** d'emetre V2 o marcar el rebut
   COMMITTED. El lock acadèmic es conserva; la consulta veu la fila
   inserida en la mateixa transacció, però **no acredita per si sola
   que COMMIT ja s'hagi executat**.
2. `web/inc/Uc107EnrollmentBatchScope.php`: conserva ID_INSC real per
   nom de lock, impedeix reutilitzar un ID de participant en un segon
   component abans d'alterar-ne el rebut, i exigeix que
   `confirmPersisted(lastId)` rebi l'ID del darrer component completat
   i que tots els IDs siguin únics. Com abans, els escriptors han de
   cridar aquesta confirmació **només després del COMMIT**.
3. `web/tests/uc107_attempt_receipt_offline_test.php`: prova preparada
   de denegació de matrícula d'ID estrany o IDPAG incorrecte abans de
   COMMITTED, seguit del cas original positiu.
4. `web/tests/uc107_batch_receipt_offline_test.php`: regressions
   preparades de component ambigu, dos components amb el mateix ID,
   ACK d'ID arbitrari/antic, retenció de mutex i desbloqueig positiu.
   Les proves s'han **versionat, no executat**, d'acord amb ajornament.

## Circuit i errors

- **CURS/USOC/TALLER:** `enviarInscripcio*.php` fa autorització i
  relectures comercials, mutex UC107, receipt `STARTED`, IDPAG
  persistent, SMTP/journal UC106, transacció WEB, INSERT de matrícula,
  `complete()` verificat, COMMIT i `confirmPersisted` del scope.
  `UC107_RECEIPT_ENROLLMENT_MISMATCH` provoca rollback/review,
  no reenviament cec ni un segon IDPAG.
- **PACK:** `web/ajax/enviarInscripcioPack.php`, i **GRUP**:
  `web/DescompteGrup.php`, continuen amb journal del producte,
  mutexos acadèmics ordenats, `startReceipts()` atòmic abans d'IDPAG,
  IDPAG compartit legítim, transacció conjunta i
  `completeReceipt()` per persona. Aquest guard rebutja
  `UC107_INVALID_BATCH_RECEIPT` si es reutilitza el mateix ID en
  dues claus diferents; un ID final absent/incorrecte dóna
  `UC107_BATCH_RECEIPT_INCOMPLETE`, sense ACK positiu.
- **Recuperació:** errors d'INSERT, SMTP, commit/connexió incerts,
  alliberament fallit de locks i claims persistents passen pel
  circuit de revisió; no es reconstrueix automàticament un pagament,
  ni s'escriu una factura/AEAT per resoldre una duplicació.
  El cas històric d'un pagament bancari real té recuperació separada
  (UC-003/UC-009 i la conciliació corresponent).

## Classificació de procedència

| Fitxer | Blob inicial | Classificació |
| --- | --- | --- |
| `web/inc/Uc107EnrollmentBatchScope.php` | `41441a42aae9e2575790e2750c1b0952839239c4` | **Adaptat** sense alterar el lock order ni l'IDPAG compartit |
| `web/inc/Uc107EnrollmentReceipt.php` | `c8675ba4c111046e8d03008df975a18f18c6980d` | **Adaptat** reutilitzant `matching()` existent; sense nou model de dades |
| `web/tests/uc107_batch_receipt_offline_test.php` | `25f6fa93b251f9b9cee2b181d719a5597c7255f4` | **Adaptat**, regressions versionades però NO EXECUTADES |
| `web/tests/uc107_attempt_receipt_offline_test.php` | `592b26ec72e18a7f9d91128706e1022e797c510b` | **Adaptat**, regressions versionades però NO EXECUTADES |
| `web/ajax/enviarInscripcioPack.php`, `web/DescompteGrup.php` | `2a9199efa57bdeca8ddc9ebe7b03cbd95f59d3e5`, `f92159e04b20d891bf1fbb5f8b6c97a2a698304d` | **Ja consolidats a main, NO tocats**; preservats altres fronts i les transaccions |
| `codi-drive/web-actual/ajax/enviarInscripcioPack.php`, `codi-drive/web-actual/DescompteGrup.php` | `2984d114e02b2686e1756856a281706117e364d8`, `75967f7ee77ad68654619cc74071dfa7bb2a4d8b` | **Referències històriques, substituïdes/adaptades** per canònic; no restaurar |
| `original/web/ajax/enviarInscripcioPack.php`, `original/web/DescompteGrup.php` | `817cf52d1cbc6bd6f85bf95ad1e9bbc551bb0ec1`, `dcda092f484ddf962d0ad4869514b32aa093846e` | **No modificar; originals preconsolidació** |
| `web/database/migrations/2026_10_16_uc107_enrollment_receipt.sql` | `052a52b0941534f9213c54b493cd7329a8e99c9f` | **Ja versionada; no aplicada**, no cal DDL nova |
| `documentacio/04-casos-us/UC-107/README.md` | Arxiu compartit amb PR #1055 | **No tocat per evitar col·lisió**; aquest dossier queda enllaçat des de les proves diferides i PR pròpia |

Els helpers de rebuts/mutexos són implementació UC107 nova sense un
homòleg directe a `original/` o `codi-drive/`. «Diferent de legacy»
**no** és «incorrecte». No es modifiquen els canals fiscals ni
`original/`, `codi-drive/`, `sif/`, les PR propietàries de
preus/CJ/USOC o la pantalla del portal en #1054.

## Proves preparades, NO executades i límit real

Aquesta sessió només acredita **revisió estàtica del codi publicat**.
No s'han executat `php -n`/Node, MySQL real, dos threads de concurrència,
HTTP, Moodle, SMTP, Redsys, SIF/AEAT ni E2E: les 17
`UC107-FIN-01..17` continuen expressament ajornades al final del
desenvolupament. Queda per validar també que el mapping `INSC CURS`
i les collations dels esquemes reals compleixen el contracte vigent,
i verificar l'aïllament del lock amb dues sessions reals.

**Gates independents:** #1054 (botó de portal UC106), #1055 (engine
InnoDB del binding Moodle), altres fronts USOC/PACK/GRUP segons propietat,
migracions WEB preparades i no aplicades, permisos del hosting, flags
OFF i secrets no provisionats. L'existència dels helpers nous o
d'aquest dossier **no** acredita UC107 completada, desplegada ni
proves E2E superades.

## Diagnosi preparada sense tocar BD

`web/database/diagnostics/UC107_RECEIPT_INTEGRITY_READ_ONLY.sql`
afegeix **set SELECT**, primer de metadata de motor i després només
recomptes agregats: estat per canal, rebut COMMITTED sense ID,
referència a matrícula/IDPAG inexistent o diferent, repetits per
ID_INSC, component PACK/GRUP amb token individual i rebut individual
sense token. **No retorna cap DNI, nom, ID individual, hash de request
ni el bearer**. Un recompte no autoritza corregir dades: casos històrics
postbaixa/pagament requereixen revisió acadèmica i econòmica.
La taula `uc107_enrollment_receipt` només està definida en DDL
preparada; executar els SELECT 02–07 abans d'instal·lar-la produiria
error SQL. **Cap consulta s'ha executat aquí.**

Contracte pur preparat:
`web/tests/uc107_receipt_diagnostic_readonly_contract_test.cjs`.
No s'executa ara perquè es manté l'ajornament fins al final de
desenvolupament.

## Evidència estàtica del lot (sense proves finals)

[Resultat de comprovacions sobre blobs GitHub exactes](../../../documentacio/05-proves-i-evidencies/UC-107/2026-10-17-rebut-identitat-revisio-estatica.json): **73/73 comprovacions estructurals de l'últim tall PASS**, que comproven el guard de matrícula, l'ACK per IDs reals, l'ordre dels cinc escriptors, la privadesa i la naturalesa només-SELECT de set consultes diagnòstiques. **No** és un PASS de PHP/Node natiu, MySQL, Redsys o les 17 proves ajornades.

## Enduriment de la frontera del replay PACK/GRUP

`Uc107EnrollmentReceipt::begin()` és compartit pels clients individuals i
pel preflight de components PACK/GRUP. Quan troba un receipt anterior del
mateix `REQUEST_HASH`, els canals `PACK`/`GRUP` **no poden reemetre un
comprovant individual V2**, fins i tot si un futur caller els passa una clau
mestra vàlida. El canvi introdueix la denegació explícita
`UC107_BATCH_REVIEW_REQUIRED` **després** de validar el hash de payload,
canal i `RECONCILED_ABORTED`, i **abans** de qualsevol lectura/reemissió
acadèmica, `saveReceipt()` o generació d'un bearer. Els intents nous
continuen retornant `null` i `startBatch()` els gestiona com abans; les
confirmacions legítimes es recuperen exclusivament pel journal PACK/GRUP.
No es perd ni es modifica cap evidència durable davant del conflicte.

Regressió sintètica preparada en `web/tests/uc107_batch_receipt_offline_test.php`:
component PACK COMMITTED + clau sintètica no buida →
`UC107_BATCH_REVIEW_REQUIRED`, sense cap escriptura. **NO EXECUTADA**
perquè pertany al paquet final expressament ajornat.

### Cas límit de regressió: GRUP amb un únic participant

El guard de canals PACK/GRUP no és redundant: un GRUP amb un únic membre
pot tenir exactament una fila per IDPAG, de manera que l'antic camí genèric
de replay podria arribar a emetre un V2 individual si rebés una clau
vàlida. S'afegeix fixture d'aquest cas amb registre del producte
`GRUP` ja COMMITTED i una única matrícula, seguit de
`begin('synthetic-valid-master-key')`: s'ha d'obtenir exclusivament
`UC107_BATCH_REVIEW_REQUIRED`, i el recompte d'escriptures ha de
mantenir-se constant. **Prova PREPARADA, NO EXECUTADA** per l'ajornament
explícit de la suite.

## Contracte de tipus de rebut, sense vies alternatives

L'API del servei impedeix ara confondre canals, independentment dels
callers actuals: `complete(IDPAG,ID_INSC,key)` **només** admet
`CURS/USOC/TALLER`; qualsevol `PACK/GRUP` falla amb
`UC107_BATCH_COMPONENT_TOKEN_FORBIDDEN` abans de validar matrícula o
crear un V2. A la inversa, `completeComponent(IDPAG,ID_INSC)` **només**
admet `PACK/GRUP`, i un individu falla amb
`UC107_INDIVIDUAL_RECEIPT_REQUIRES_TOKEN` abans de marcar COMMITTED.
Els cinc escriptors canònics segueixen utilitzant les crides existents
compatibles. La negativa de replay afegida abans també preserva el journal
de producte. Regressions sintètiques versionades però **NO EXECUTADES**
per l'ajornament de la suite.

### Atomicitat obligatòria de l'inici de lot

`Uc107EnrollmentReceipt::start()` és un mètode públic utilitzat pels
canals individuals. En PACK/GRUP queda expressament prohibit
(`UC107_BATCH_ATOMIC_CLAIM_REQUIRED`) **abans de crear cap STARTED**.
Així s'evita que una crida equivocada iniciï només un participant i deixi
un intent durable orfe abans d'IDPAG o SMTP. L'única via correcta
és `Uc107EnrollmentReceipt::startBatch()`, que prepara els participants
i usa un únic `INSERT` InnoDB atòmic. El caller PACK/GRUP existent
ja utilitza aquest mètode i no canvia.

Regressió preparada sobre el model sense DB: `start()` individual amb
canal PACK ha de donar `UC107_BATCH_ATOMIC_CLAIM_REQUIRED` i no ha
de crear cap claim ni escriptura. **NO EXECUTADA** (ajornament vigent).

### Revisió del HEAD ampliat

Els 61 controls estàtics del tall inicial **SUPERATS PARCIALMENT PER**
la nova revisió de **104/104** del commit
`51814b86ebb34c768da47c5f7c03141bd247d365`.
La revisió addicional inclou les fronteres individuals vs producte,
replay, `startBatch()` atòmic, GRUP d'un membre, ID/IDPAG exactes,
l'ordre dels cinc escriptors i les set consultes SELECT sense projecció
de PII. Resultat i SHA de blobs a
`documentacio/05-proves-i-evidencies/UC-107/2026-10-17-rebut-identitat-revisio-estatica.json`.
No s'ha executat cap prova PHP/Node/SQL ni prova final d'entorn.

## Unicitat acadèmica durant la confirmació del rebut

El `matching($idpag)` de la primera candidata era massa restringit:
podia trobar exactament la fila inserida mentre existia una **segona
matrícula acadèmica activa del mateix DNI/CURS/ANY/MES amb un IDPAG
diferent**, creada per una via llegada no protegida amb el mutex.
La versió actual de `assertExactEnrollment()` usa `matching(null)`
amb `LIMIT 2 FOR UPDATE`: exigeix una sola fila activa per tota la
clau acadèmica i després verifica que tant `ID_INSC` com `IDPAG`
siguin exactament els esperats. No canvia la clau ratificada ni
modifica els estats històrics D/M.

S'han ampliat les regressions sintètiques individuals i PACK amb un
duplicat `0/1` d'IDPAG diferent aparegut després d'adquirir el
mutex, simulant un caller llegat que no adopta UC107. S'espera
`UC107_RECEIPT_ENROLLMENT_MISMATCH` sense enregistrar COMMITTED
ni emetre V2. **Proves preparades, NO EXECUTADES**.
La correcció defensiva no substitueix connectar totes les vies
d'alta rellevants al mateix mutex ni les proves MySQL reals.

## Regla de replay coherent amb la unicitat acadèmica

La mateixa exigència de **fila activa única per DNI/CURS/ANY/MES** també
s'aplica a `Uc107EnrollmentReceipt::begin()` quan es presenta una
capacitat original d'intent individual. Ara reconsulta la clau sencera
amb `matching(null) LIMIT 2 FOR UPDATE`, i compara IDPAG i ID_INSC
amb la fila única obtinguda per l'IDPAG del rebut. Un segon registre
actiu `0/1` amb IDPAG diferent, o múltiples files compartint IDPAG,
obliga a `UC107_ATTEMPT_REVIEW_REQUIRED`: no es torna un token
anterior aparentment vàlid mentre l'estat acadèmic sigui ambigu.
No es cancel·la ni es corregeix automàticament cap matrícula.
Els estats D/M no bloquegen el predicat ratificat.

Prova sintètica preparada: replay vàlid inicial, incorporació d'una
segona matrícula activa amb IDPAG diferent → denegació sense nou
rebut; retirada sintètica del conflicte → replay del mateix token
original. **NO EXECUTADA** per l'ajornament.

## Preflight addicional al punt atòmic d'inici de lot

`Uc107EnrollmentReceipt::startBatch()` ara també exigeix directament
les condicions de durabilitat del primer component, abans de fer el
`INSERT` multinivell. Reutilitza `begin('')` del canal PACK/GRUP
(no emet bearer ni fa escriptures si l'intent és nou) per comprovar
`@@autocommit`, les taules `inscripcions`/
`uc107_enrollment_receipt` amb InnoDB i l'absència d'una petició
anterior no reconciliada. La inspecció usa la **mateixa connexió mysqli**.
És una defensa de l'API per si un caller futur invoca la funció estàtica
sense haver executat el preflight habitual de `startReceipts()`.

El mock SQL conserva valors InnoDB/autocommit per defecte i afegeix
fixtures 0/MyISAM/taula absent; la prova preparada exigeix errors
`UC107_JOURNAL_REQUIRES_AUTOCOMMIT`,
`UC107_INNODB_REQUIRED` i
`UC107_JOURNAL_SCHEMA_REQUIRED` abans de cap STARTED.
**NO EXECUTADA**. `@@autocommit=1` no certifica per si sol
l'absència d'una transacció explícita; els callers canònics mantenen
l'ordre obligatori del journal abans de l'inici de transacció i això
s'haurà de verificar en MySQL real a les proves finals.

## Revisió de coherència del lot ampliat — tall final del 17/10/2026

**HEAD de codi revisat:** `34e5de9ac5163ba53482a7fb1494480c349b6718`.
**PASS estàtic: 122/122; FAIL estàtic: 0.** Aquesta és una bateria
redefinida de comprovacions de textos/blobs, ordre d'invocació, preflights,
segregació de canals i SQL sense escriptures; els recomptes de 61 i 104
anteriors són fotografies històriques, **SUPERADES PARCIALMENT PER** aquesta.
L'evidència JSON sobreescrita conserva SHA exactes de set fonts crítiques.

Les proves `php -n`, Node CLI, lints natius, MySQL 8, HTTP, Moodle,
SMTP, Redsys, SIF/AEAT i `UC107-FIN-01..17` romanen expressament
**NO EXECUTADES** fins a la fase final acordada. Els canvis d'aquest lot
segueixen en PR draft no fusionada, sense migracions, configuració de
secrets, flags ni desplegament.

### Precisió de l'últim tall documental

La suite estàtica de l'HEAD executable `1fb39aa7821a62a25fdeb6912c649161a0eed8ad`
ha tornat a comprovar **122 invariants (122 PASS, 0 FAIL)**, incloses
les expressions `instanceof` sense precedència ambigua. Les quantitats
intermèdies 61, 104, 129 i 124 provenen de revisions amb conjunts
d'asserts diferents, són fotografies **SUPERADES PARCIALMENT PER** aquest
tall i no s'han de sumar ni comparar com una suite funcional. Cap
prova nativa PHP/Node, SQL de dades o d'entorn s'ha executat.

## Vinculació del rebut amb l'esquema físic WEB seleccionat

**Defecte detectat després del tall anterior:** un `Uc107EnrollmentReceipt`
podia rebre el nom de la BD acadèmica com a paràmetre i construir-ne
`ACADEMIC_KEY`, però la mateixa instància no contrastava el valor
amb el `DATABASE()` real de la connexió `mysqli`. Això podia
afectar un caller futur si reutilitzava la sessió després d'un canvi
de BD, malgrat els guards del `Uc107EnrollmentWriteScope` dels writers
canònics. La regla del mutex continua essent específica de la BD WEB.

`Uc107EnrollmentReceipt` conserva `database` com a camp privat i
comprova amb `SELECT DATABASE()` **de la mateixa mysqli** que
l'esquema real coincideixi exactament amb el de la clau:
`UC107_DATABASE_SCOPE_CHANGED` davant discrepància, DB no
seleccionada o resultat ambigu. El guard s'aplica a `begin()`,
`start()`, `assertStartAllowed()`, `recordIdpag()`,
`complete()` i `completeComponent()`. El `startBatch()`
a més exigeix que tots els components de la mateixa connexió
tinguin **el mateix esquema** que el primer, abans de l'`INSERT`
atòmic. Els callers vigents fan servir `databaseScope()` de la
connexió acadèmica i no necessiten cap canvi.

Les fixtures de mysqli incorporen `selectedDatabase` i consultes
`SELECT DATABASE()`. Regressions sintètiques preparades: canvi
de web_dev a web_pre en `begin`, `start`, `recordIdpag`,
`complete`, `startBatch`; mescla web_dev/web_pre dins d'un
sol lot; verificació de **zero writes** als camins rebutjats.
**Proves preparades, NO EXECUTADES**, incloses les proves MySQL de
sessions i els escenaris finals UC107-FIN-01..17.

## Preflight durador també a l'API d'alta individual

El guard d'InnoDB/autocommit de `begin()` era indispensable per
detectar un esquema no transaccional, però el mètode públic
`Uc107EnrollmentReceipt::start()` permetia, teòricament, una
crida directa sense haver passat pel `begin()` previ dels tres
writers existents. Això podia crear un `STARTED` amb
`course_enrollment_attempt_journal` absent, motor MyISAM o
`@@autocommit=0`. Els wrappers canònics ja criden `begin()`,
però la seguretat ha de residir també en el servei compartit.

`assertDurableJournalContext()` centralitza el mateix control de
`DATABASE()`, `@@autocommit=1` i presència/motor InnoDB de les
taules WEB i del journal UC106 quan és CURS/USOC/TALLER.
Ara tant `begin()` com `start()` l'exigeixen **abans** de crear
el claim. `recordIdpag()` exigeix `DATABASE()` concordant i
`@@autocommit=1` just abans d'escriure l'estat `ID_RESERVED`:
si un caller canviés el mode de transacció després del claim
però abans del checkpoint, falla tancat, sense fingir que el
`IDPAG` sobreviurà a un `ROLLBACK`. La via PACK/GRUP
segueix exigint el `startBatch()` atòmic i els mateixos preflights.

Regressions sintètiques preparades, **NO EXECUTADES**:
`start()` individual sense `course_enrollment_attempt_journal`,
amb MyISAM o autocommit OFF; `recordIdpag()` individual i de
PACK/GRUP amb autocommit OFF, assegurant que no s'han modificat
els estats de cap component. No s'han executat proves PHP/Node
natives ni contra MySQL real.

**Límit conscient:** `@@autocommit=1` només confirma la variable
de sessió. No detecta necessàriament un `START TRANSACTION`
explícit ja iniciat. Els escriptors actuals mantenen
`STARTED/ID_RESERVED → BEGIN → INSERT+receipt → COMMIT`;
el compliment físic d'aquest ordre, els permisos i el comportament
del hosting s'han de provar a la suite final ajornada.

## Contracte estàtic reproduïble del cicle de rebuts

S'ha preparat `web/tests/uc107_receipt_lifecycle_contract_test.cjs`
perquè la fase final pugui revisar automàticament la seqüència
`begin → start/startBatch → recordIdpag → complete →
COMMIT → ACK`, la pertinença del rebut a la BD WEB,
el preflight InnoDB/autocommit, la separació dels canals i
les cinc cadenes de writers. És **una comprovació estructural de
fonts**, no emula MySQL ni certifica durabilitat, que només pot
acreditar-se amb transaccions reals. **NO EXECUTADA** en aquesta
fase, d'acord amb l'ajornament explícit de les suites PHP/Node.

## Coherència de payload del producte en STARTED atòmic

`Uc107EnrollmentReceipt::startBatch()` comprova ara que els
`PAYLOAD_HASH` interns de tots els rebuts siguin idèntics, a més
d'esquema, connexió física, canal i clau acadèmica única.
Això impedeix que un caller futur agrupi components PACK/GRUP
pertanyents a **dues peticions de producte diferents** en un mateix
`INSERT STARTED`, sense tocar el replay o el payload signat propi
de cada producte. `Uc107EnrollmentBatchScope::startReceipts()`
ja transmet el mateix hash de payload per a tots els components
i continua compatible.

El model prepara un test negatiu amb `PACK` sobre una sola
`mysqli`, mateix WEB i dues identitats, però dues empremtes
de producte diferents: `UC107_INVALID_BATCH_RECEIPT` abans
de qualsevol escriptura. El contracte estructural Node també
exigeix aquest guard. **Proves PREPARADES, NO EXECUTADES.**

## Revisió final del codi d'aquesta iteració

**SHA de codi revisat:** `81ea65ce4ff3d04ef0d1d8e1dfdcfc3ac44892af`
(`main` inicial d'aquest lot `31f60eeddc10f329ec202f0b7886756b0f8bc14f`).
**124/124 comprovacions de fonts/SQL/ordre PASS, 0 FAIL**,
amb blobs exactes al JSON de proves estàtiques.
El primer tall de 123 PASS + 1 fals negatiu documental
s'ha reconciliat reexaminant el text (majúscula
`No detecta necessàriament`); **no hi havia fallada de codi**.
Els comptatges anteriors 61/104/122/124 d'altres fotografies
són revisions de subconjunts diferents i estan
**SUPERATS PARCIALMENT PER aquesta revisió**, no són tests
PHP/Node acumulatius.

**Codi nou revisat:** vinculació de la sessió física amb
`DATABASE()` en tot el cicle, bloqueig de `start()`
sense context UC106/WEB InnoDB, comprovació d'autocommit
abans de `ID_RESERVED`, unicitat acadèmica per tota la clau,
autenticació separada dels rebuts i no barrejar esquemes,
canals o payloads de dos productes en `startBatch()`.
L'ordre dels escriptors originals queda inalterat.

**Proves preparades (no executades):**
`web/tests/uc107_receipt_lifecycle_contract_test.cjs`,
`web/tests/uc107_attempt_receipt_offline_test.php`,
`web/tests/uc107_batch_receipt_offline_test.php` i
`web/tests/uc107_receipt_diagnostic_readonly_contract_test.cjs`.
No s'ha executat PHP/Node CLI, MySQL ni cap `UC107-FIN-01..17`;
no s'ha aplicat cap migració ni canvi d'entorn. Un
`START TRANSACTION` explícit no queda descartat únicament
per `@@autocommit=1`, i exigirà comprovació real
dels escriptors i sessions en el final de desenvolupament.

## Propietat real del mutex dins el servei de rebuts

**Continuació del 17/10/2026:** fins ara els cinc escriptors
adquirien `Uc107EnrollmentWriteScope`/`Uc107EnrollmentBatchScope`,
però `Uc107EnrollmentReceipt` mateix podia ser invocat directament
sense acreditar que la seva connexió tingués el `GET_LOCK`
acadèmic `uc107:reg:<hash>`. La verificació només del nom
de la BD WEB o un SELECT `FOR UPDATE` no substitueix
l'exclusió mútua entre dues sessions.

La candidata implementa `assertAcademicMutexOwned()` amb la mateixa
consulta ja emprada pel store canònic:
`SELECT COALESCE(IS_USED_LOCK(?), 0) = CONNECTION_ID()`
sobre **el mateix mysqli del rebut**, vinculat a l'`academicKey`
del seu DNI/CURS/ANY/MES i esquema WEB. Retorna
`UC107_LOCK_OWNERSHIP_LOST` si el lock no existeix,
pertany a una altra sessió o el resultat és ambigu.
No intenta adquirir el lock implícitament; tots els callers
han de passar pel scope existent.

La verificació s'exigeix abans de consultar o reutilitzar
una capacitat en `begin()` (i de retornar-ne el V2),
abans del precheck/claim de `start()/startBatch()`,
abans de reservar `IDPAG` a `recordIdpag()`, i abans
d'`complete()` o `completeComponent()`.
El `startBatch()` revalida cadascun dels mutexos durant
el preflight de cada component, no només el primer.

El model sintètic `mysqli` té ara `ownedLocks` per
sessió. Els wrappers de lot simulats el sincronitzen
quan adquireixen i alliberen locks. Regresions preparades:
intent individual sense propietat (amb una altra sessió
que sí que té el lock), pèrdua del lock abans
d'`ID_RESERVED`, abans de COMMITTED i abans del
replay original; pèrdua de tots els locks en un lot
i d'un membre abans de `completeReceipt`. En tots
els casos s'espera denegació sense nova escriptura.
**NO S'HAN EXECUTAT** aquestes regressions, ni les
proves natives PHP/Node, MySQL concurrent, E2E, ni
`UC107-FIN-01..17`.

No és una regla acadèmica nova: aplica el contracte
de mutex ja acordat a la frontera del rebut privat,
sense canviar la decisió de duplicats `INSC CURS=0/1`,
l'IDPAG compartit legitimament per PACK/GRUP,
preus, SMTP ni cap registre fiscal.

### Regressions de lot per propietat de *tots* els mutexos

S'afegeixen dos casos de `startBatch()` directe al model sense
BD real: amb **el primer lock absent** es denega abans de
cap claim, i amb **el primer lock acreditat però el segon
absent** també es denega abans de cap `INSERT STARTED`.
Això prova estructuralment el preflight de cada component,
sense pressuposar que el primer `GET_LOCK` autoritza
totes les inscripcions d'un PACK/GRUP.
**Regressions preparades, no executades.**

## Evidència de l'auditoria de propietat de mutex — tall actual

**Commit amb codi revisat:** `ef799dc1fc642d2da0e267918057913981130a97`.
Sobre blobs GitHub exactes s'han avaluat **72 controls
estàtics, 72 PASS i 0 FAIL**, incloent-hi la igualtat
de l'SQL de `IS_USED_LOCK(?)` amb el store original,
la seva execució sobre el mateix `mysqli`, els cinc
escriptors i la comprovació individual de tots
els membres d'un PACK/GRUP.

**SUPERADA PARCIALMENT PER aquesta revisió:** la
fotografia de 124 comprovacions de l'anterior tall
`81ea65ce4ff3d04ef0d1d8e1dfdcfc3ac44892af`
i les fotografies precedents 61/104/122.
Són conjunts diferents d'asserts estructurals,
no s'han d'acumular ni interpretar com a suites
PHP o Node superades.

`web/tests/uc107_attempt_receipt_offline_test.php` i
`web/tests/uc107_batch_receipt_offline_test.php`
tenen casos de propietat absent, aliena i perduda,
però aquests, el contracte Node, MySQL real,
la concurrència i `UC107-FIN-01..17` segueixen
**NO EXECUTATS** fins a la fase final de desenvolupament.
Cap fusió a main, cap DDL aplicada, cap flag
activada, ni cap efecte acadèmic/econòmic real.

## Reconciliació operativa de rebuts: no avortar evidència existent

El CLI canònic `web/scripts/reconcile-uc107-receipt.php` és un
procediment **només per operadors DEV/PRE**, amb `--read-only`
o `--commit-abort` explicitat, `REQUEST_HASH` i lock acadèmic
sense mostrar DNI, correus o bearers. El tall anterior permetia
qualificar d'apte un `STARTED/ID_RESERVED` si
`ID_INSC IS NULL` i no hi havia inscripcions amb el seu
`IDPAG`; no contrastava `RETURN_TOKEN` ni la forma
canònica de l'estat, ni tornava a verificar sota el
`FOR UPDATE` que l'`ACADEMIC_KEY` rellegida fos el
mutex original.

Aquest lot prepara una correcció executiva, **sense executar-la**:
- després d'adquirir `GET_LOCK`, rellegeix `ACADEMIC_KEY`,
  `STATUS`, `IDPAG`, `ID_INSC` i `RETURN_TOKEN`
  sota `FOR UPDATE` i exigeix coincidència exacta
  d'academic key amb el lock;
- elegibilitat d'avortament només si no hi ha `ID_INSC`
  **ni token**, `STARTED` té `IDPAG NULL`
  o `ID_RESERVED` disposa d'`IDPAG` enter positiu
  representable, i no es detecta cap matrícula del
  `IDPAG` original;
- una consulta `SELECT EXISTS` agregada detecta si
  **un altre rebut UC107 de la mateixa clau acadèmica**
  té un `IDPAG` que apunta a una matrícula activa `0/1`.
  En aquest cas l'avortament es denega i la sortida
  agregada reflecteix matrícula present, sense exposar
  cap identificador personal.

**Límit que no s'oculta:** una matrícula creada per un
escriptor llegat que no té cap rebut UC107 pot no
ser detectable a partir d'un hash acadèmic no reversible.
La consulta no és prova exhaustiva d'absència de cobrament
ni d'activitat SMTP. L'operador segueix obligat a
revisar el cas i els sistemes econòmics; cap reconciliació
automàtica autoritzada. La ruta UC-018 BES CANVIA
té propietat funcional separada i continua aparcada;
aquest lot no la modifica.

S'ha preparat
`web/tests/uc107_operator_abort_contract_test.cjs`
per comprovar l'estricte contracte de CLI a partir
del codi font sense connectar-se a la BD. **NO EXECUTAT**
ni el test Node, ni el CLI, ni la migració de WEB,
ni els escenaris UC107-FIN-01..17.

### UPDATE d'avortament també condicionat a la mateixa fila bloquejada

A més de `SELECT ... FOR UPDATE`, l'ordre manual
`--commit-abort` revalida ara **en el mateix UPDATE**
el `REQUEST_HASH`, `ACADEMIC_KEY` i l'`IDPAG`
rellegits sota lock (`IDPAG <=> ?` permet comparar
`NULL` de `STARTED` sense reinterpretar-lo com a zero).
Conserva els requisits de `ID_INSC IS NULL`,
`RETURN_TOKEN IS NULL` i estats `STARTED/ID_RESERVED`,
i l'exigència que s'afecti exactament **una fila**.
No queda autoritzat alterar dades si hi ha discrepància.
També considera inelegible un rebut amb canal desconegut
o amb `PAYLOAD_HASH` invàlid, encara que l'estat sembli
pendent. Aquests casos exigeixen revisió manual, no reparació
automàtica. El contracte de codi de l'operador incorpora
aquestes condicions, **sense executar el CLI ni les
proves ajornades**.

### Aïllament de sessió de l'operador

El CLI de reconciliació rebutja explícitament una connexió
`mysqli` amb host persistent `p:` o sense host seleccionat.
Els `GET_LOCK` només s'utilitzen en sessions independents,
no retornables a un pool si hi ha una fallada o un rollback
incert. És coherent amb la segregació de connexions del
journal UC106 i manté la limitació DEV/PRE; cap credencial
no s'ha modificat. Contracte estàtic preparat, **NO EXECUTAT**.

### El CLI no llegeix cap bearer V2 en clar

El preflight de l'operador necessita saber si hi ha
`RETURN_TOKEN` però no necessita materialitzar-ne el contingut
sensible a la sessió PHP. La consulta bloquejada retorna
`(RETURN_TOKEN IS NULL) AS TOKEN_ABSENT` i la política
d'avortament exigeix `TOKEN_ABSENT=1`. El token
**mai no és seleccionat com a text**, ni es retorna o es
registra a la sortida. L'`UPDATE` ja conservava també
`RETURN_TOKEN IS NULL`. Aquest canvi només redueix
la superfície d'exposició de secrets i no modifica l'elegibilitat.
El contracte estructural s'ha actualitzat; **no executat**.

## Evidència final de la revisió de reconciliació — tall actual

**Codi revisat:** `6dbd42470ac0d05b9238fa7060942d662da20139`.
**73/73 comprovacions estàtiques PASS, 0 FAIL**, sobre
blobs exactes incloent el CLI d'operador, la verificació
d'absència de bearer, l'`UPDATE` condicionat a
`ACADEMIC_KEY + IDPAG`, el bloqueig de connexions
persistents, els rebuts i els lots UC107.
El primer recompte de 72 PASS i 1 fals negatiu
era un error del patró textual del comprovador
(afegia un parèntesi inexistent), revalidat
amb la conjunció PHP real: no era una fallada
del codi. Les fotografies estàtiques anteriors
queden **SUPERADES PARCIALMENT PER** aquest tall;
els recomptes no són suites natives comparables.

Les proves `web/tests/uc107_operator_abort_contract_test.cjs`,
els altres tests PHP/Node i `UC107-FIN-01..17`
estan **PREPARATS / NO EXECUTATS**. El CLI
`--commit-abort` **NO S'HA EXECUTAT** i no ha
modificat cap dada. Només l'operador autoritzat
pot executar aquest canvi després d'una revisió
acadèmica, econòmica i de notificacions.

## Risc evitat: avortar un component de PACK/GRUP o ignorar un intent germà

La consulta CLI d'un `STARTED/ID_RESERVED` individual no
pot demostrar que un altre participant del mateix PACK/GRUP
sigui segur d'avortar. Per la decisió existent d'atomicitat
de producte, `--commit-abort` **no és elegible per als canals
PACK i GRUP**: el seu journal i procediment de reconciliació
de producte n'han de gestionar tots els participants. El CLI
continua disponible en mode `--read-only` per diagnosticar-los
sense cap canvi de dades. A la sortida agregada es marca
`product_reconciliation_required=true` per a aquests canals.

Un altre buit en el gate anterior era la consulta
`JOIN inscripcions`: **no trobava un segon rebut de la mateixa
clau acadèmica** si aquest seguia `STARTED` o
`ID_RESERVED` sense matrícula confirmada. La nova consulta
`SELECT 1 ... WHERE ACADEMIC_KEY=? AND REQUEST_HASH<>? AND
STATUS<>'RECONCILED_ABORTED' LIMIT 1 FOR UPDATE`, sota el mateix
`GET_LOCK`, impedeix avortar si existeix qualsevol rebut
germà no retirat, encara que no tingui cap `IDPAG` ni alta
acadèmica. Davant error SQL, també falla tancat. La sortida
agregada incorpora `other_academic_attempt_present`, separat
de `enrollment_present`: un intent pendent **no es presenta
com si fos una matrícula ja confirmada**.

Aquest enduriment conserva la regla ratificada
`DNI/CURS/ANY/MES` i els estats `0/1`, no canvia
el pagament compartit legítim ni crea cap avortament automàtic.
Les comprovacions negatives s'afegeixen al contracte
`uc107_operator_abort_contract_test.cjs` **preparat i no
executat**; el procediment operatiu real continua diferit.

### Diagnòstic agregat de les incidències evitades

`web/database/diagnostics/UC107_RECEIPT_INTEGRITY_READ_ONLY.sql`
passa de **7 a 9 consultes SELECT**; no es modifica cap
taula ni retorna cap `REQUEST_HASH`, clau acadèmica,
`ID_INSC` ni `RETURN_TOKEN` en clar.

La consulta 08 compta les claus acadèmiques que tenen
**més d'un rebut no retirat**, inclosos intents
`STARTED/ID_RESERVED` que encara no tenen matrícula.
Això ajuda a detectar el cas que abans escapava
del CLI quan només comparava IDPAG amb
`inscripcions`. La consulta 09 compta rebuts
marcats `RECONCILED_ABORTED` que, inconsistentment,
encara conserven una matrícula o un bearer.
Cap recompte autoritza canviar estats, cobraments ni factures.

El contracte de només-lectura s'actualitza a 9 SELECT
amb la mateixa exclusió de projeccions sensibles.
**No executat amb Node ni amb MySQL real**;
revisar primer DDL aprovada, permisos i entorn WEB.

### No sobrescriure una resolució d'incident anterior

La taula de rebuts admet `RESOLUTION_JSON` per conservar
l'actuació de reconciliació. Un rebut en estat provisional
amb aquesta columna ja emplenada és una situació inconsistent
que **no autoritza a sobreescriure l'evidència**.
El CLI només consulta `(RESOLUTION_JSON IS NULL) AS
RESOLUTION_ABSENT` (no n'extrau ni publica el contingut) i
requereix valor 1 per oferir l'avortament manual.
L'`UPDATE` té addicionalment `RESOLUTION_JSON IS NULL`,
de manera que una altra actuació no pot substituir silenciosament
una resolució anterior. El cas queda per revisió manual;
cap esborrat ni compensació automàtica.
**Test de contracte preparat, no executat.**

## Reconciliació UC107 també protegida per l'evidència independent UC106

En els canals individuals `CURS/USOC/TALLER`, els writers
també creen `course_enrollment_attempt_journal` en una
**connexió independent**; és una traça operativa duradora
diferent del rebut UC107. Un `STARTED/ID_RESERVED`
sense matrícula al rebut UC107 **no prova** que aquest
journal UC106 no tingui un `IDPAG` reservat,
matrícula persistida o una incidència `REVIEW_REQUIRED`.

El CLI ara exigeix, per als canals individuals,
la taula UC106 amb motor **InnoDB** i fa un
`SELECT EXISTS` de només lectura sota el lock acadèmic:
cerca `REVIEW_REQUIRED` per la mateixa clau,
un checkpoint amb l'`IDPAG` exacte de l'intent,
o una matrícula `INSC CURS=0/1` referenciada
des del journal UC106. Qualsevol evidència impedeix
`--commit-abort`; si falta l'esquema o falla la consulta,
el CLI falla tancat. La sortida informa només
`uc106_operational_evidence_present` i
`uc106_journal_applicable`, sense UUID, nom,
DNI ni token.

**No es bloquegen simplement tots els journals
UC106 antics amb estat PERSISTED**: una matrícula
històrica de baixa D/M i una alta legítima posterior
no es poden reinterpretar com a duplicació acadèmica.
El guard exigeix idpag exacte o vinculació
a una fila **activa 0/1**, i també manté
com a conflicte qualsevol REVIEW_REQUIRED
sense resoldre de la mateixa clau.

PACK/GRUP mantenen els seus journals de producte
i el CLI ja en denega l'avortament per component.
Aquesta correcció no substitueix la revisió
econòmica, bancària i SMTP de l'operador:
una incidència sense checkpoint no demostra
absència de totes les activitats llegades.

El contracte estructural prepara les comprovacions
UC106 i exigeix l'ordre després del preflight
acadèmic i abans de l'UPDATE manual. **No s'ha
executat cap PHP/Node/MySQL, ni cap avortament
o prova UC107-FIN-01..17.**

### Diagnòstic del desacoblament entre journals UC107 i UC106

S'afegeix la **consulta 10** al diagnòstic
`UC107_RECEIPT_INTEGRITY_READ_ONLY.sql`, que
compta només de manera agregada els rebuts
individuals UC107 pendents amb incidència
`REVIEW_REQUIRED`, checkpoint de l'`IDPAG`
original o matrícula encara activa `0/1`
en el journal UC106 independent. La consulta
NO projecta cap dada de cap alumne, UUID,
hash d'intent ni bearer. **Requereix
`course_enrollment_attempt_journal` amb
DDL aplicada**; primer consultar metadata,
sense executar 02–10 si falta la taula.
El contracte estàtic s'actualitza a **10 SELECT**
i segueix sense cap crida contra MySQL.

## Revisió final sobre l'evidència UC106 — tall actual

**Codi revisat:** `a81274a387e36cc477051d40f58e0d7c6749c143`.
**125/125 verificacions estàtiques PASS, 0 FAIL** sobre els
blobs GitHub fixats al JSON
`2026-10-17-rebut-identitat-revisio-estatica.json`.
Inclou el nou bloqueig de conciliació d'un membre
PACK/GRUP, l'existència de rebuts germans pendents,
la traça UC106 amb `IDPAG`/matrícula/estat
`REVIEW_REQUIRED`, i les **10 consultes SELECT**
diagnòstiques sense projecció de dades personals.
Els conjunts de proves estàtiques dels talls 61,
72, 73, 104, 122 i 124 són antecedents
**SUPERATS PARCIALMENT PER** aquest; no se sumen
ni equivalen a PHP/Node/MySQL funcional superat.

**Estat independent:** codi actualitzat a PR draft;
proves PHP/Node natives **NO EXECUTADES**,
`UC107-FIN-01..17` **PENDENTS AL FINAL**,
MySQL 8 real, SMTP, Redsys, PAY/SIF i
desplegaments **NO VERIFICATS**. El CLI
`--read-only` i `--commit-abort` **NO
S'HAN EXECUTAT**; cap dada ni registre fiscal
ha estat alterat.

## Correcció del fals negatiu UC106 STARTED sense IDPAG coincident

S'ha corregit un defecte identificat al predicat de
reconciliació introduït en aquesta mateixa PR:
un `course_enrollment_attempt_journal` amb
`STATE='STARTED'` podia contenir una
reserva `IDPAG` pròpia, mentre que el rebut
UC107 encara constava `STARTED / IDPAG NULL`
per una caiguda entre les dues escriptures.
La comparació anterior `j.IDPAG = ?` amb
paràmetre NULL no trobava la reserva i
`REVIEW_REQUIRED` no incloïa `STARTED`.
El CLI podia indicar falsament que l'intent
UC107 era apte per a l'avortament.

**Solució executiva:** els journals UC106
`STATE IN ('STARTED','REVIEW_REQUIRED')` per la
mateixa clau acadèmica impedeixen ara
`--commit-abort`, **amb independència de
l'IDPAG i de si existeix una matrícula**.
La condició precedent per `PERSISTED` amb
`IDPAG` exacte o matrícula encara
activa `0/1` continua igual. Un històric
`PERSISTED` amb baixa D/M i `IDPAG`
diferent no és automàticament una duplicitat
del nou intent.

**Cost conscient de seguretat:** si hi ha
un journal UC106 `STARTED` antic que no
s'ha resolt, el CLI UC107 continuarà marcant
el cas com a pendent; no es crea cap nou
estat `RESOLVED` UC106 sense una decisió
aprovada. És preferible aturar l'avortament
a declarar absència d'evidència que no
es pot demostrar. Caldrà revisar i
resoldre el journal UC106 i els efectes
SMTP/pagament amb l'equip en una
fase operativa separada.

La consulta diagnòstica 10 s'alinea amb
aquesta política, i els contractes
estàtics comproven els dos estats.
**Cap prova PHP/Node/MySQL ni conciliació
real executada.**

### Diagnosi concreta de la finestra UC106 reservada / UC107 sense IDPAG

La consulta 11 de `UC107_RECEIPT_INTEGRITY_READ_ONLY.sql`
compta els rebuts individuals `STARTED` amb `IDPAG NULL`
que tenen un journal UC106 de la mateixa clau acadèmica en
`STARTED/REVIEW_REQUIRED` amb `IDPAG` ja reservat.
Aquest és el cas de caiguda que la regla anterior no identificava.
La sortida és **només un recompte**, sense IDPAG, DNI,
`REQUEST_HASH` ni claus de mutex. Total del dossier diagnòstic
actual: **11 consultes SELECT preparades**. No s'han executat;
requereixen les DDL UC106/UC107 aprovades al mateix esquema WEB.

## Bloqueig d'entorn verificat als scripts DDL canònics

S'ha inspeccionat el DDL `inscripcions` versionat a
`main` (17/10/2026), no una taula real de hosting:

- `web/database/bootstrap/web_dev_2026-10-10.sql`,
  blob `3bd79d719f7fea584112a419430c0820b1aed395`:
  `inscripcions` està declarat `ENGINE=MyISAM`,
  `latin1_spanish_ci`, amb `INSC CURS` per defecte `0`.
- `web/database/schema-next/web_dev_greenfield_2026-10-10.sql`,
  blob `1268df21ce052bd17ee21cf10786d45a0f9bceab`:
  `inscripcions` està declarat `ENGINE=InnoDB`,
  `utf8mb4_unicode_ci`, també amb `INSC CURS`
  per defecte `0`.

El servei de rebuts i el CLI requereixen **InnoDB** per
`inscripcions` i els seus journals, precisament per
garantir rollback atòmic de la matrícula i del rebut.
Per tant, un WEB-DEV que s'hagi construït literalment
sobre l'`inscripcions` del bootstrap MyISAM és
**NO-GO per a UC-107** fins a haver completat
una migració de motor/col·lació revisada i
comprovada al hosting. No s'infereix l'estat
real del hosting del DDL repositori.

La correcció del motor és propietat del pla
de separació WEB/migracions de BD, no d'aquest
lot de rebuts. No s'ha executat un
`ALTER TABLE`, no s'ha generat cap migració
que faci una conversió cega, i no s'ha canviat
cap dada real. La prova d'InnoDB i
`UC107-FIN-01..17` romanen diferides.

## Evidència de revisió del bloqueig UC106 STARTED — tall actual

**SHA de codi comprovat:** `18297a762e1bf44466ed46e669aad9cdb96c832c`.
**93/93 comprovacions estructurals PASS, 0 FAIL**, amb
els SHA exactes de fonts al JSON de proves estàtiques.
La revisió inclou explícitament `j.STATE IN ('STARTED','REVIEW_REQUIRED')`,
`IDPAG` original NULL, integritat de rebuts i lots,
11 SELECT sense projecció d'identificadors, cinc escriptors,
i anotació de la diferència MyISAM/InnoDB del DDL.
Els conjunts de 72/73/125 comprovacions anteriors són
**antecedents SUPERATS PARCIALMENT PER aquesta revisió** i
no s'han de sumar ni equiparar a proves natives.

**NO EXECUTAT:** tests PHP/Node, MySQL, preproducció,
CLI `--read-only`/`--commit-abort`, correus,
Redsys, AEAT, ni UC107-FIN-01..17. **NO MERGE, NO DDL,
NO DEPLOY, NO FLAGS.**

## Preflight executiu WEB-DEV/WEB-PRE sense efectes

**Script nou preparat, no executat:**
`web/scripts/preflight-uc107-readonly.php`.

És un CLI tancat fora de `SIF_ENV=development` / `preproduction`
i dels esquemes `web_dev` / `web_pre`, amb
`WebDatabaseConfig` i connexió `mysqli` no persistent.
Només consulta les metadades del mateix `DATABASE()`,
`@@autocommit`, `information_schema.TABLES`,
`COLUMNS` i `STATISTICS`, i verifica per `SELECT EXISTS`
la inicialització del comptador `idpag_sequence`,
sense recuperar-ne el valor. Els quatre elements de la
frontera acadèmica i de pagament han de ser InnoDB:
`inscripcions`, `uc107_enrollment_receipt`,
`course_enrollment_attempt_journal` i `idpag_sequence`.
Comprova les columnes esperades i l'índex primari
**d'una sola columna** sobre `REQUEST_HASH` i `ATTEMPT_ID`.

La recuperació V2 informa separadament de
`uc107_confirmation_reissue_audit` i
`uc106_campus_enrollment_binding`, també en InnoDB
si algun dia s'autoritza activar-la. Amb flag
OFF, un esquema encara absent **no es declara compatible
per a una activació futura**: l'script informa
els booleans reals de metadades i del flag actual.
No reimplementa la lògica de titularitat Moodle
propietat de #1054/#1055 ni els guards fiscals UC-019.

La sortida és JSON de booleans, sense credencials,
DNI, IDPAG, tokens, rows individuals ni stack traces.
`schema_compatible_for_deferred_core_tests` és
només una **observació de metadades**, no una certificació
de l'entorn: per contracte,
`execute_final_tests`, `activate_recovery_flag`,
`apply_migrations`, `deploy_or_merge` i
`real_payment_or_fiscal_operations` es mantenen
**sempre a false**. L'`@@autocommit=1` de la sessió
inspectora tampoc no certifica la transacció real
del writer.

La regressió estructural
`web/tests/uc107_preflight_schema_contract_test.cjs`
queda versionada i **NO EXECUTADA**. L'execució futura
d'aquest preflight és una comprovació operativa
per a l'equip amb el hosting i les migracions
autoritzats, no un mecanisme d'aplicar-les.

### Compleció del preflight de claus úniques V2

El preflight comprova també que l'auditoria de reemissió
`uc107_confirmation_reissue_audit` disposi d'una clau
**única d'una sola columna sobre REQUEST_HASH**, per
evitar replays de sol·licituds signades. Igualment exigeix
la clau primària única `ENROLLMENT_ID` de
`uc106_campus_enrollment_binding` i les columnes
d'ID Moodle, origen i verificació previstes per la DDL.
No valida ni activa cap vinculació de persona: aquesta
continua sent responsabilitat dels fronts UC-106
(#1054) i UC-107 V2 (#1055) i les proves finals.
El contracte font del preflight queda actualitzat;
**no s'ha executat ni el script PHP ni el test Node**.

## Eliminació d'intents orfes abans de la reserva global d'IDPAG

El `reserveIdPag()` real a
`web/ConnexioBBDD_PreparedStatment.php` (main blob
`42776e8d4d7967203fdb254c3fdbac3ec254749d`)
reserva IDPAG en una sessió MySQL independent fent
`UPDATE idpag_sequence ... WHERE ID=1`. Si la taula
és absent, MyISAM o no està inicialitzada, el writer
pot haver persistit `STARTED` als journals sense poder
acabar l'alta, encara que no s'hagi enviat cap SMTP.

Per evitar-ho, `Uc107EnrollmentReceipt::assertDurableJournalContext()`
ara exigeix, **abans de qualsevol claim individual o
PACK/GRUP**, que `idpag_sequence` existeixi en el mateix
esquema WEB, sigui **InnoDB** i tingui la fila singleton
`ID=1`, comprovada només amb `SELECT EXISTS`.
El circuit individual exigeix quatre taules en InnoDB:
`inscripcions`, `uc107_enrollment_receipt`,
`idpag_sequence` i `course_enrollment_attempt_journal`.
Els productes PACK/GRUP exigeixen les tres primeres,
a més del journal propi de producte controlat en el seu
front. Denegacions: `UC107_JOURNAL_SCHEMA_REQUIRED`,
`UC107_INNODB_REQUIRED` o
`UC107_IDPAG_SEQUENCE_NOT_INITIALIZED`.

S'han actualitzat el model `mysqli` i les regressions
sintètiques individuals i de lot per taula absent,
MyISAM i seqüència sense singleton: cap pot crear
`STARTED` durable. El contracte estàtic del cicle també
exigeix el nou preflight. **Proves PHP/Node PREPARADES,
NO EXECUTADES**, així com MySQL i tot el paquet final.
La comprovació de la seqüència inicialitzada no substitueix
la validació que el comptador no sigui inferior als màxims
històrics: això continua sent del preflight de l'allocator
(UC-014) i de la migració autoritzada.

### Diagnòstic de metadades coherent amb l'allocator

El `SELECT 01` del diagnòstic agregat UC107 ara inclou
`idpag_sequence` (imprescindible per reservar IDPAG),
`uc107_confirmation_reissue_audit` i
`uc106_campus_enrollment_binding` (dependències V2).
El resultat continua limitat als noms i motors de taula,
sense cap registre d'alumnes, IDPAG ni bearer. Continua
havent-hi **11 consultes SELECT**, preparades però no
executades, i no substitueixen el preflight CLI d'InnoDB.

## Tall de codi i evidència de l'allocator/preflight WEB — 17/10/2026

**Codi revisat:** `001faa2ab740355ea1ddf6a2021d8f50d95ca5b1`.
**150/150 comprovacions estructurals PASS; 0 FAIL**, amb
SHA exactes dels 12 fitxers font crítics en
`2026-10-17-rebut-identitat-revisio-estatica.json`.
La revisió cobreix la nova protecció d'`idpag_sequence`
abans de `STARTED`, l'script CLI de només lectura,
les claus úniques de journals i reemissions,
11 SELECT diagnòstics i l'ordre dels cinc escriptors.
Els recomptes anteriors 93/125/72 són altres fotografies
**SUPERADES PARCIALMENT PER** aquest tall; no es poden
sumar ni presentar com a proves PHP/MySQL de concurrència.

**Implementació:** PR draft #1056, 15 fitxers UC107.
**Provat nativament:** NO EXECUTAT.
**Verificat en hosting:** NO VERIFICAT.
**Desplegat/migrat/activat:** NO.
**Tests UC107-FIN-01..17:** PENDENTS AL FINAL.

L'esquema antic de bootstrap WEB es conserva MyISAM i
`schema-next` el descriu InnoDB; l'estat real del
hosting no s'ha consultat. Cap migració automàtica,
cap credencial ni flag modificada en aquest lot.
