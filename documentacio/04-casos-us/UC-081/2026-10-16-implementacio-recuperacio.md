# UC-081 — Implementació de recuperació i journal (16/10/2026)

## Base i autorització

Continuació de #920 per instrucció de Meriem «continuem fins a accabar d'implementar el cas d'ús». Base de codi `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, HEAD de partida de la candidata `b5c3d0b3d8d8f9d9db9b4f6ee11a3d555dc0e019`. AGENTS, registre i DEC-GOV-2026-10-11-01 consultats. Implementació de la regla existent: reintent equivalent, estat vigent coherent i journal append-only; cap canvi de criteri fiscal, SLA, rol productiu o autorització d'entorn.

#733 és un seguiment OPEN; consulta de PR obertes i dels seus comentaris no identifica una implementació competidora dels tres fitxers de nucli editats. #864 porta el JavaScript, no es copia ni es modifica. #819 conserva el feed/projectors. Contrastats també paths de #995/#968/#992/#994/#924/#922/#852: cap dels tres fitxers editats hi apareix al tall consultat.

## Comportament implementat

### Replay i estat

`IncidentLifecycleService::assign/close/reopen` continua bloquejant la capçalera i executant journal+estat dins de TransactionRunner. Quan append reutilitza una acció, `IncidentActionRepository::assertCurrentLifecycleAction()` comprova amb lectura actual FOR UPDATE que és l'última ordre del mateix incident. ADD_EVIDENCE no supera per si sola una ordre de lifecycle.

- Mateixa clau i payload, ordre encara vigent: reutilització, mateix UUID, sense nou journal.
- RESOLVE → REOPEN → replay de RESOLVE antic: **409**, es conserva OPEN.
- RESOLVE antic → REOPEN → altre RESOLVE → replay del primer: **409** encara que els dos cicles acabin en RESOLVED.
- REOPEN antic rere un altre tancament, o ASSIGN antic després de reassignació: **409**; no es retorna un estat/responsable obsolet com si fos vigent.
- ASSIGN rere ADD_EVIDENCE pot reutilitzar-se quan no hi ha una ordre posterior.
- Canvi de payload, criteri incompatible, rol invàlid o estat no permès: denegació i rollback. Per recuperar-se d'un 409, recarregar l'expedient, revisar l'estat i formular una nova acció conscient amb nova clau; no regenerar claus i reintentar automàticament.

La comprovació cobreix les entrades API interna i browser perquè comparteixen el mateix servei. No introdueix un servei ni taula paral·lels.

### Tancament i compatibilitat amb hashes històrics

El criteri és material per a la idempotència. Les noves ordres de tancament passen `closure_criteria` al repositori; el hash afegeix el criteri i `closure_payload_version=2`. EVIDENCE_JSON de la nova acció conserva:

```json
{
  "_sif_closure_version": 2,
  "closure_criteria": "Criteri verificable de tancament",
  "evidence": {"reference": "evidència original aportada"}
}
```

La capçalera continua guardant CLOSURE_CRITERIA/RESOLUTION_NOTES; el journal reté ara el criteri de cada cicle després d'una reobertura. La UI existent renderitza el JSON d'evidència; no s'elimina el contingut original ni es promociona el JS de #864.

**No es reescriu cap hash ni acció històrica.** Per una acció antiga sense marcador v2, el repositori valida el hash antic i només admet replay si l'acció encara és l'última ordre i la capçalera bloquejada conserva exactament el criteri enviat. Si aquesta informació ja no es pot acreditar, 409. No s'inventa un criteri retrospectiu ni es rehasha el passat.

### Tancament automàtic AEAT

`IncidentRepository::resolveAeatQueueReview()` manté el mateix filtre d'incidències de main: factura, prefix de Queue ID, tipologia AEAT i estat OPEN/IN_PROGRESS. Els dos serveis AEAT existents continuen decidint si l'evidència terminal permet reconciliar; no canvien XML, estat fiscal ni transport.

El mètode bloqueja les capçaleres en ordre d'ID i, per cadascuna, afegeix RESOLVE amb:
- estat anterior/nou, severitat/responsable;
- actor `sif-system`, rol SYSTEM i motiu AEAT_QUEUE_RECONCILED;
- correlació AEAT_QUEUE:<ID> i evidència queue_id/uuid_factura;
- criteri explícit i clau idempotent vinculada a incident, cua i acció anterior.

Journal i capçalera comparteixen transacció. Si el caller ja en té una, usa SAVEPOINT, sense fer commit del caller; error intern restaura fins al savepoint i preserva el treball anterior. Sense caller, obre i tanca la transacció pròpia. Retry quan ja és RESOLVED no afegeix res; un nou cicle després de REOPEN té una ordre distinta.

L'event operatiu dels callers continua existint i no es substitueix. L'acció SYSTEM no suplanta l'actor humà de l'event operatiu. No es genera OPEN retrospectiu per una incidència històrica que no en tingui. Aquesta traça no certifica per si sola acceptació AEAT; els predicates dels callers no s'han relaxat.

## Fitxers i procedència

Tres fitxers de runtime adaptats **sobre les versions canòniques de main**, no copiats de codi-drive:
- IncidentLifecycleService.php, origen blob `9bcf9cc80d69498eb783e1c2af82e01535473d5e`.
- IncidentActionRepository.php, origen blob `285e01c16ac21b2cdb6be0cccb8007c9e4598203`.
- IncidentRepository.php, origen blob `83812c081f6a68509af86a91faa70a171a2ce19f`.

S'afegeixen IncidentLifecycleRecoveryTest, Uc081MemoryPdo i runner CLI no-db. Els tests dels dos callers AEAT incorporen assertions del journal: **preparats, no executats en MySQL**. El workflow específic executa contracte de fonts, lint i recuperació offline; el runner global descobreix també la classe nova d'integració.

La comparació de bridge/origen i la resta de procedència continua al dossier anterior. Original/codi-drive, migracions, serveis AEAT, UI #864, projectors #819 i configuració d'entorn intactes.

## Proves executades i límits

PHP 8.3.6:
- Codi de main amb els mateixos escenaris offline: **4 PASS / 10 FAIL**, exit 1, sense error de consulta no suportada.
- Codi corregit: **14 PASS / 0 FAIL**, exit 0.
- Contracte de fonts: **16/16 PASS**, només estàtic.
- Lint de tots els PHP recuperats/modificats: PASS.

Els 14 escenaris executen les classes reals de servei/repositoris i un **model PDO en memòria**, no un mock dels seus resultats. Cobreixen replay després de canvi de cicle, hash nou/antic, roles, scoped AEAT, segon cicle, rollback de caller, rollback de journal davant UPDATE fallit, batch AEAT amb fallada a la segona capçalera i savepoint amb treball del caller preservat. El model no acredita sintaxi SQL, índexs, isolation levels, deadlocks ni dues connexions.

Ordres:
```text
php sif/tests/run-uc081-boundary-contract.php
php sif/tests/run-uc081-recovery-no-db.php
```

Per MySQL, la classe IncidentLifecycleRecoveryTest usa TestDatabase::fresh() quan la suite global la construeix sense factory. La injecció d'error usa un trigger temporal de test i el retira en finally; no executar-la sobre dades a conservar.

**Intent MySQL local:** binari 8.0.46 i extensió PDO disponibles, però l'entorn impedeix crear sockets (`Operation not permitted`); el servidor local aïllat s'atura. No connexió MySQL ni suite acreditada. Cap migració del projecte o entorn real s'ha executat; la preparació local no és desplegament.

**NO EXECUTAT:** MySQL 8/dues connexions/locks/rollback real i tests complets dels dos callers, suite global, transport HMAC/CSRF/sessió/navegador, AEAT real, SMTP, menú/hosting i E2E PRE. Les verificacions ajornades d'altres fronts es mantenen ajornades. CI s'ha de consultar al commit publicat; un workflow configurat no és un PASS.

## Estat i treball restant

**Nucli lifecycle corregit en candidata**, amb proves locals acotades. Les troballes de codi de #733 sobre replay, criteri i absència de journal AEAT queden **SUPERADES PER aquesta implementació només en branca**; validació MySQL/callers i resta de #733 encara pendents. La #733 no es tanca.

UC completa: **PARCIAL / NO-GO operatiu**, perquè encara cal:
1. #864 per errors de UI, revisió/integració coordinada i navegador real.
2. #819 per reconciliar feed/projectors i contracte d'avisos; no activar segon writer o SMTP.
3. Proves MySQL/concurrència/callers i E2E del recorregut complet.
4. Configuració/ACL/secrets/menú efectius; política productiva de rols/SLA/notificacions quan correspongui. Gate actual limitat a DEV; PRE requereix autorització específica.

No és absent el lifecycle base de main ni s'ha d'implementar de nou la UI que ja existeix. Tampoc es declaren integrades les correccions d'aquesta candidata. **Sense merge, FTP, migracions de BD, flags, desplegament o activació.**


## Addenda 18/10/2026 — replays d'evidència i coherència capçalera/journal

**Nova continuació del mateix front #920**, sense PR competidora ni fusió.
Main observat durant la revalidació: `f6bb6fc926494f4ce4bb77bff9c37a749f186116` i després `69f3696fcd0de263e0c15e0880e0a80e51eb2ca5` (altres fronts continuen avançant).
Els tres blobs del nucli en aquell main continuaven els anteriors a #920:
`IncidentLifecycleService.php@9bcf9cc80d69498eb783e1c2af82e01535473d5e`,
`IncidentActionRepository.php@285e01c16ac21b2cdb6be0cccb8007c9e4598203` i
`IncidentRepository.php@83812c081f6a68509af86a91faa70a171a2ce19f`.
No interpretar aquests SHAs com una verificació automàtica de tots els commits posteriors.

### Dos defectes addicionals corregits a la candidata

1. **ADD_EVIDENCE en un cicle antic.** Amb estat inicial OPEN i gravetat/responsable iguals, el replay d'una evidència d'abans de RESOLVE → REOPEN podia superar el hash i retornar `ok=true, reused=true`. Ara `IncidentActionRepository::assertEvidenceReplayInCurrentCycle`, invocat en la branca reutilitzada de `IncidentLifecycleService::addEvidence`, bloqueja la lectura de l'última acció no-evidència. Si és posterior a la pròpia evidència, retorna **409**, sense cap INSERT/UPDATE. Les evidències posteriors dins el mateix cicle no impedeixen un replay legítim. Si l'històric no permet acreditar una ordre de cicle, falla tancat, no fabrica OPEN.
2. **Replay després de deriva de la capçalera sense journal.** La comprovació d'última ordre de #920 era necessària però no suficient quan un writer antic o una discrepància deixava la capçalera canviada sense afegir un esdeveniment. Ara els replays d'ASSIGN, RESOLVE/DISMISS i REOPEN exigeixen, sota el lock existent, que `ESTAT` correspongui a l'acció; ASSIGN també comprova responsable i els tancaments comproven `CLOSURE_CRITERIA` i `RESOLUTION_NOTES`. Si hi ha deriva, **409** amb exigència de recarregar/reconciliar, mai un fals èxit. Això no autoritza ni reimplanta cap writer de modificacions directes.

Tots dos canvis usen `errors_verifactu`, `sif_incident_action`, el servei i el repositori canònics de #920. Cap canvi de DDL, `TransactionRunner`, serveis AEAT, transport, flags, UI #864, projectors #819, original/ o codi-drive/. `IncidentRepository::resolveAeatQueueReview` i els seus predicats fiscals no es modifiquen en aquest increment.

### Proves noves, estat i límits

`sif/tests/Integration/IncidentLifecycleRecoveryTest.php` incorpora sis mètodes, descoberts pel runner existent `sif/tests/run-uc081-recovery-no-db.php`:

- replay d'evidència del mateix cicle després d'una altra evidència: mateixa acció, sense duplicat;
- replay d'evidència antiga després de RESOLVE → REOPEN: 409, sense mutació, i evidència nova acceptada amb clau nova;
- replay d'evidència després de nova assignació idèntica: 409 encara que estat i responsable coincideixin;
- replay d'assignació quan la capçalera retrocedeix sense journal: 409;
- replay de tancament quan varia només el criteri de capçalera: 409;
- replay de REOPEN quan la capçalera es torna a marcar tancada sense journal: 409.

Els tres tests de deriva simulen una **anomalia sintètica deliberada** amb `IncidentRepository::updateLifecycle` després d'una acció real del servei; no constitueixen un nou endpoint o flux autoritzat.

**REVISIÓ ESTÀTICA EXECUTADA** contra el codi publicat: 14/14 invariants PASS, 0 FAIL (wiring servei→repositori, lock i predicat de cicle, tres controls de capçalera, sis proves, descobriment dinàmic del runner, distinció main/branca).

**PHP de la nova versió i MySQL: NO EXECUTATS en aquesta sessió.** Els 14 PASS del dossier anterior corresponen a un HEAD previ i **no** s'atribueixen als sis tests afegits. La primera consulta de CI del HEAD `8d27f17a43cdc132053e4e7dadffecc7a49755e9` retorna, entre d'altres, run UC-081 `39081791886` i SIF MySQL `39081791846`, amb `completed/failure` però jobs amb `steps=[]`; **cap pas PHP/MySQL acreditat**. No es considera PASS ni defecte funcional reproduït per Actions.

**Pendent de revalidació abans d'integrar:** PHP lint i `php sif/tests/run-uc081-recovery-no-db.php` sobre el HEAD, suite MySQL amb les sis regressions, rollback/concurrència real, revalidació de #920 contra main avançat i fitxers solapats; després #864 UI i #819 notificacions sota els seus propietaris. Sessió/rols/HMAC/CSRF/menú, SQL aplicat, E2E DEV/PRE i notificacions reals continuen pendents d'entorn i de les autoritzacions corresponents. **UC-081 PARCIAL / NO-GO**, sense merge, DDL, FTP, desplegament ni activació.


**Comprovació PHP local complementària del predicat nou (18/10):** PHP 8.4.24, `php -l` PASS i 7/7 execucions PASS sobre una **extracció aïllada** d'`assertEvidenceReplayInCurrentCycle` amb PDO fictici (mateix cicle, cicle superat, manca de journal i IDs invàlids). Aquesta comprovació exercita el predicat nou, però **no executa el fitxer complet del repositori**, el servei real, la classe d'integració, SQL MySQL ni CI. No substitueix les sis regressions preparades ni les seves verificacions pendents.


## Addenda 18/10/2026 — atomicitat d'OPEN sota transacció externa i propietat dels savepoints

**Nou increment al mateix front #920; no integrat a main.** El recorregut continua essent `errors_verifactu` + `sif_incident_action`, amb journal OPEN append-only i sense crear retroactivament accions d'obertura en expedients històrics. Les regles fiscals, els callers AEAT, Redsys/document, els flags, els canals `original/` i `codi-drive/`, el JS #864 i els projectors #819 no es modifiquen.

### Defecte i canvi de codi

`IncidentRepository::openDetailedWithJournal()` no controlava una fallada entre l'INSERT de capçalera i l'INSERT del journal si el caller **ja tenia transacció**. L'excepció es propagava, però si un worker la capturava i acabava fent COMMIT d'una altra feina, es podia conservar una capçalera sense OPEN. Aquest és un defecte d'atomicitat acotat a la transacció del caller, no una política de reparació automàtica ni una autorització per ignorar errors.

Ara crea un `SAVEPOINT uc081_open_<identificador aleatori>` quan `PDO::inTransaction()` és true, abans de `openDetailed`. En acabar amb èxit el RELEASE preserva la transacció externa; en error fa ROLLBACK TO + RELEASE, elimina el nou incident sense OPEN i preserva les escriptures anteriors del caller. Quan el repositori és propietari de la transacció, conserva BEGIN/COMMIT/ROLLBACK. El nom és únic per no substituir checkpoints del caller.

Igualment, `resolveAeatQueueReview()` substitueix el SAVEPOINT fix `uc081_aeat_close` per un de propi `uc081_aeat_<identificador aleatori>`: abans la funció podia substituir i alliberar el savepoint homònim creat per la transacció del caller. Manté els mateixos filtres per factura/cua/tipus/estat, l'actor SYSTEM, el journal RESOLVE, la decisió d'evidència terminal del servei caller i cap reenviaament. No canvia les condicions de tancament AEAT ni el transport.

### Proves preparades en codi

S'afegeixen **quatre mètodes d'integració** a `IncidentLifecycleRecoveryTest`, utilitzant el model offline `Uc081MemoryPdo` existent o `TestDatabase::fresh()` MySQL amb aïllament:
1. Fallada sintètica de l'INSERT OPEN del journal dins la transacció del caller: desapareix la capçalera nova, es conserva la feina anterior i el caller pot acabar fent COMMIT. La prova MySQL utilitza un trigger temporal que afecta només el motiu `UC081_FAIL_OPEN`, creat abans de començar la transacció i retirat en finally.
2. Alta OPEN amb journal correcta dins transacció externa: el repositori no fa COMMIT; ROLLBACK del caller desfà capçalera i acció.
3. Replay amb la mateixa clau/payload en la mateixa transacció externa: només un OPEN, mateixa UUID, transacció del caller encara oberta.
4. Un caller crea un savepoint literal `uc081_aeat_close`, executa resolució AEAT nested, i pot tornar al **seu** savepoint sense perdre'l. El journal RESOLVE i el tancament s'eliminen en aquest ROLLBACK del caller.

Els escenaris estan preparats en la mateixa classe/runner existents, sense crear un segon framework o un segon escriptor d'incidències. La comprovació estructural feta després de publicar: **18/18 invariants PASS** en 4 blobs GitHub exactes (guard de SAVEPOINT, rollback, idempotència, SQL AEAT no relaxat, coexistència amb les correccions de replays anteriors i quatre nous tests).

**PHP / MySQL del HEAD d'aquest increment: NO EXECUTATS.** Els mètodes són proves preparades però no PASS, i una validació de codi textual no acredita sintaxi, SQL MySQL, triggers, bloquejos o recuperació real. També continuen pendents CI executable, suite global, HTTP/HMAC/CSRF, navegador, SMTP, entorns i E2E, preservant les verificacions ajornades expressament.

**Pendents específics:** comprovar el nou test amb `php sif/tests/run-uc081-recovery-no-db.php`, `php -l` sobre el HEAD publicat i la classe real en MySQL aïllat; revisar que el caller no converteixi un error d'obertura en èxit operatiu encara que la transacció pròpia es mantingui coherent. #733 continua oberta pels altres deltes; #864, #819 i #1023 conserven la seva propietat. UC-081 PARCIAL / NO-GO; sense merge, migració, flags, FTP o desplegament.


## Addenda 18/10/2026 — identificació de closures V2 per hash i evidència

**Tipus de canvi:** correcció de compatibilitat de la idempotència, **dins de la mateixa #920**. No introdueix criteri fiscal, política d'accés, canvi de nivell SLA ni DDL. No es modifiquen els registres ni els hashes històrics. `main` llegit durant aquesta continuació va avançar de `72f26c10384dd79ba25aebb4b1a819aaa8b26ae0` a `ad46034fa540eb50013149d2db46b833623e7eac` mentre altres fronts treballaven; cap dels dos SHAs s'ha utilitzat com si fos un merge de #920.

### Defecte de compatibilitat i solució

La primera implementació de `IncidentActionRepository::assertReplayMatches()` de #920 classificava els tancaments V2 mirant només `_sif_closure_version = 2` a `EVIDENCE_JSON`. La primera addenda d'aquest lot havia reforçat això exigint l'embolcall `closure_criteria + evidence`, però l'evidència antiga podia ser **aportada per l'usuari** amb les mateixes claus, fins i tot amb la forma completa de l'embolcall. Aquestes claus, per elles mateixes, **no acrediten el format del hash**. L'atribució de versió per estructura d'evidència queda **SUPERADA PER** la comprovació conjunta del contingut de l'embolcall i de la igualtat del `PAYLOAD_HASH` congelat amb el hash V2 calculat del payload original.

Implementació vigent **només en la branca**:
- Una ordre V2 vàlida verifica l'embolcall complet i el seu hash immutable, sense reescriure l'evidència.
- Quan el hash V2 no coincideix, es comprova estrictament el hash històric del payload legacy (sense inventar criteri dins el hash vell), que **només** permet replay si l'acció segueix essent la darrera ordre de lifecycle i el `CLOSURE_CRITERIA` de la capçalera bloquejada coincideix exactament.
- Evidències legacy amb un marcador `_sif_closure_version` o amb un JSON que imita tota l'estructura V2 ja no es classifiquen automàticament com a V2.
- Reutilitzar una clau amb criteri/evidència diferents, o recuperar una ordre superada per REOPEN, continua retornant **409**.

### Fitxers i evidència d'aquesta continuació

- `sif/src/Repository/IncidentActionRepository.php`: detecció vinculada a hash V2 i conservació del camí legacy protegit.
- `sif/tests/Integration/IncidentLifecycleRecoveryTest.php`: **2 casos nous** de regressió (marcador parcial i embolcall complet aportats a l'evidència històrica). Hi ha **26 mètodes test preparats** en total a la classe, però això no certifica la seva execució.
- `sif/tests/run-uc081-boundary-contract.php`: 2 invariants estàtiques noves per al hash versionat i els tests de col·lisió.
- `documentacio/04-casos-us/UC-081/README.md` i aquest dossier: estat i traçabilitat actualitzats.

**Comprovació estàtica executada** sobre blobs de GitHub d'aquests tres fitxers: **11/11 PASS**, només presència i coherència estructural; no equival a PHP runtime ni a DB.

**Prova PHP aïllada executada**: PHP **8.4.24**, `php -l` PASS i **8/8 PASS** d'un harness temporal amb la funció `assertReplayMatches` copiada del codi candidat, validador de hash compatible i doble PDO. Escenaris: legacy amb marcador parcial, legacy amb embolcall complet, V2 correcte, criteri canviat (409), ordre legacy superada (409), criteri de capçalera divergent (409). Això exercita la branca de decisió PHP i l'excepció, però **NO** executa la classe productiva sencera, la suite de 26 escenaris de la PR, les consultes SQL reals ni MySQL.

**Control negatiu de regressió, executat al mateix PHP 8.4.24:** substituint únicament la funció de classificació per la versió precedent de la #920 (blob `09b4e4c20585cfb558ba5a9268916688fe0037a7`), amb les mateixes vuit proves aïllades: **6 PASS / 2 FAIL**, exit 1. Els dos FAIL són els replays legacy vàlids amb marcador parcial o embolcall complet d'aspecte V2. Amb la funció corregida (blob `204df84dd599f0bdea0eb8fe40cf04affd845e23`): **8 PASS / 0 FAIL**, exit 0. `php -l` dels dos harness temporals: PASS. Això acredita el defecte i la recuperació de la **lògica aïllada**, no una execució de la classe sencera ni una prova d'InnoDB.

**NO EXECUTAT:** `php sif/tests/run-uc081-recovery-no-db.php` del HEAD complet, `php -l` de tots els fitxers de la PR, suite MySQL/concurrència, HTTP/HMAC/CSRF, AEAT real, UI #864, feed #819, SMTP, menú/sessió, entorns DEV/PRE i E2E. S'ha intentat l'accés de checkout directe en l'entorn local, però el GitHub privat no és accessible per DNS; el PHP local no disposa de `pdo_mysql`. GitHub Actions havia mostrat jobs amb `steps=[]`; no s'infereix PASS de CI.

**Estat:** DOCUMENTAT / IMPLEMENTAT **a la candidata #920**; PROVAT **només en la branca de lògica aïllada indicada**; VERIFICAT **estàticament en GitHub**; DESPLEGAT **no**. Manté les dependències #864, #819, #1023 i la issue #733. **UC-081 PARCIAL / NO-GO**. No s'ha fet merge, rebase forçat, FTP, DDL/DML, flags, AEAT o desplegament.


## Addenda 19/10/2026 — coherència material de replay ASSIGN/REOPEN

**Nou tall llegit:** `main@2e896a69ed75921cf65d157b1264f8590341eec5` i candidata #920 encara oberta/no integrada (HEAD de la continuació: `4f96156b25383ed204070ed1c3a3f60437465deb`). `AGENTS.md`, registre, protocol DEC-GOV-2026-10-11-01 i dossiers UC-008/081 governen el canvi. No aprova nova regla fiscal, criteri de reparació, rol, SLA, flag ni escriptor alternatiu.

### Defecte i codi corregit

Les versions precedents de #920 rebutjaven replays d'ASSIGN si diferien `ESTAT` o `ASSIGNED_TO`, i de REOPEN si diferia `ESTAT`. Això encara admetia un fals `ok=true/reused=true` si un writer antic, un error o una inconsistència deixaven **la mateixa capçalera d'estat però altres camps materials divergents** sense acció de journal.

`IncidentLifecycleService.php` ara exigeix, sempre sota el lock ja existent i després d'acreditar que l'acció reutilitzada és la darrera ordre:
- ASSIGN: `IN_PROGRESS`, destinatari exacte, `SEVERITY` exacta de l'ordre i absència de `RESOLVED_AT`, `RESOLUTION_NOTES` i `CLOSURE_CRITERIA`.
- REOPEN: `OPEN`, `ASSIGNED_TO = NULL` i camps de resolució/tancament nuls.

Una discrepància retorna **409**, sense afegir journal ni restaurar directament la capçalera. La recuperació és recarregar la incidència, revisar les accions i reparar per la UC/operació autoritzada; mai normalitzar sense evidència, canviar factures, reenviar AEAT ni repetir un cobrament. Es conserva l'equivalència del replay legítim quan tots els camps concorden i totes les millores anteriors de #920 (legacy/v2 hash, evidències, rollback, savepoints, journal AEAT).

**SUPERADA PER aquest complement, només en el contracte candidat:** la comprovació de replay de #920 que considerava suficient `ESTAT + ASSIGNED_TO` per ASSIGN i només `ESTAT` per REOPEN. No substitueix la decisió de lifecycle ni reescriu el passat.

### Fitxers, proves i dependències

Fitxers tocats en la mateixa PR #920: `sif/src/Service/IncidentLifecycleService.php`, `sif/tests/Integration/IncidentLifecycleRecoveryTest.php`, `sif/tests/run-uc081-boundary-contract.php`, aquest dossier i el README UC081. No s'ha modificat `original/`, `codi-drive/`, migracions, serveis AEAT/Redsys, `app.js` de #864 ni feed/projectors de la issue #819.

Quatre tests nous preparats a la classe d'integració:
- `testAssignmentReplayRejectsSeverityDriftWithSameAssignee`
- `testAssignmentReplayRejectsResidualClosureFields`
- `testReopenReplayRejectsUnjournaledAssignee`
- `testReopenReplayRejectsResidualClosureFields`

**Total en la classe: 30 mètodes de test** (26 previs + 4 nous); *no s'han executat com a classe completa en aquesta continuació*.

**Revisió estàtica executada sobre cinc blobs GitHub exactes:** **15/15 PASS**, cap FAIL, comprovant condicions del servei, presència de les quatre regressions i compatibilitat estructural amb les correccions de hash/journal/savepoint anteriors. No és prova PHP ni SQL.

**PHP 8.4.24 local, exercici aïllat dels predicats (no codi productiu íntegre):** `php -l` PASS; **13/13 escenaris PASS**, inclosos replays coherents i divergències de severitat, responsable, ESTAT i tres camps de tancament. Amb el predicat anterior, vuit dels estats anòmals no quedaven detectats. Aquest harness no executa `IncidentLifecycleService` real, la transacció, els dos repositoris, MySQL ni les 30 proves d'integració del repositori; no s'ha afegit al repo com si fos una suite completa.

**PENDENT / NO EXECUTAT:** lint dels fitxers productius complets del HEAD, `php sif/tests/run-uc081-recovery-no-db.php` (30 escenaris), MySQL aïllat/locks/dos clients/rollback real, CI funcional, HTTP/HMAC/sessió/CSRF, navegador, navegació Intranet, notificacions/SMTP, AEAT, DEV/PRE i E2E. L'entorn de contenidor actual disposa de PHP 8.4.24 però no de `pdo_mysql`; no hi ha checkout autenticat de GitHub accessible per la consola. Les proves d'entorn ajornades expressament no s'han executat.

**Estat:** implementat i publicat **únicament en #920**; evidència estàtica i predicats aïllats PASS, validació de servei/DB pendent, cap merge/desplegament. La UC global continua **PARCIAL / NO-GO**, amb #864 UI, #819 feed/projectors, #1023 preflight i #733 seguiment. Sense FTP, DDL/DML, secrets, flags, backfill ni reprocessament.


## Addenda 20/10/2026 — filtre AEAT literal i prevenció de tancaments aliens

**Estat:** canvi implementat exclusivament a la **mateixa PR #920, OPEN/DRAFT**, sense merge. Tall `main@2e896a69ed75921cf65d157b1264f8590341eec5`; `AGENTS.md`, registre, DEC-GOV-2026-10-11-01, contracte UC-008/081 i decisions d'entorn respectats. No es crea nova política fiscal; es corregeix el predicat literal existent `AEAT_`.

### Defecte reproduït

La reconciliació del servei caller (només després d'evidència terminal acreditada) delega el tancament de la incidència al mètode `IncidentRepository::resolveAeatQueueReview`. Aquesta consulta usava `TIPUS_INCIDENCIA LIKE 'AEAT_%'`. En SQL, el guió baix de LIKE representa **qualsevol caràcter**, no el literal `_`; per tant també seleccionava incidències `AEATX_REVIEW`, `AEAT-REVIEW` o `AEATX` si coincidien factura, estat i el text de cua. L'acció que segueix podia afegir RESOLVE SYSTEM i canviar ESTAT a RESOLVED sobre una incidència amb prefix **no AEAT_**.

**Prova SQL real local (SQLite en memòria, sense dades de projecte i sense DML sobre cap BD d'entorn):** fixture de 5 files sintètiques amb UUID de factura i text `Queue ID 42:`. La consulta anterior va seleccionar 4 files, incloses 3 de prefix indegut; la consulta amb el prefix literal va seleccionar només l'AEAT_REVIEW correcte. SQLite documenta el mateix significat del comodí `_` en `LIKE`. **No** és una prova de MySQL, índexs ni transaccions InnoDB.

### Codi corregit i abast

1. `sif/src/Repository/IncidentRepository.php`: `AND LEFT(TIPUS_INCIDENCIA, 5) = 'AEAT_'` en lloc del `LIKE` permissiu. Els altres filtres de factura, estats `OPEN/IN_PROGRESS`, text de `Queue ID`, ordre de locks i decisió d'evidència del caller **no canvien**. Ni HTTP AEAT, ni transport, ni XML, ni registre fiscal ni reintents.
2. `sif/tests/Support/Uc081MemoryPdo.php`: l'antic model falsificava la semàntica de `LIKE`, ja que tractava el prefix com si fos literal. Ara el model distingeix explícitament SQL antic (comodí) de SQL corregit (prefix literal) i rebutja predicats que no reconeix. No es presenta el model com a MySQL real.
3. `sif/tests/Integration/IncidentLifecycleRecoveryTest.php`: nou escenari `testAeatReconciliationRequiresLiteralIncidentTypePrefix`, amb una incidència `AEAT_REVIEW` i tres distractors `AEATX_REVIEW`, `AEAT-REVIEW`, `AEATX` sobre la mateixa factura/cua, a més d'una altra cua AEAT. Espera 1 resolució + journal, els altres OPEN sense journal nou, i replay sense canvis. El runner offline i la suite MySQL han de descobrir aquest escenari aïlladament.
4. `sif/tests/run-uc081-boundary-contract.php`: invariants del predicat exacte, del test i del model de comodí, sense canviar fronteres o flags.

**Regla SUPERADA PER aquesta addenda, només respecte del filtre de tipus de tancament automàtic AEAT:** considerar `LIKE 'AEAT_%'` equivalent a prefix literal. No supera històrics, polítiques de reobertura, criteris fiscals ni prova terminal del caller. `original/`, `codi-drive/`, UI #864, projectors #819, migracions i configuracions intactes.

### Evidència real i pendents

- **Prova SQL local executada, amb SQLite:** selecció antiga `[1,2,3,4]`, selecció corregida `[1]` (**PASS semàntic del filtre**).
- **Codi i proves publicats a #920:** quatre fitxers modificats i blobs reconsultats. La classe incorpora ara **31 mètodes de test preparats**, no 31 PASS.
- **NO EXECUTAT:** `php -l` dels fitxers complets, `php sif/tests/run-uc081-recovery-no-db.php`, el nou test sobre el model PDO real de la suite, el mateix test en MySQL, els dos callers AEAT integrats, concorrència/locks, HTTP/HMAC, sessió/CSRF, navegador, SMTP, DEV/PRE, dades històriques i E2E. PHP local té PDO bàsic però no `pdo_mysql`; el repo privat no és clonable per DNS des del terminal. No marcar GitHub Actions PASS si els jobs continuen sense passos.

**Documentat i implementat en branca, prova SQL semàntica executada; verificació de codi complet i entorn pendent.** UC-081 continua PARCIAL / NO-GO; #733, #864, #819 i #1023 es mantenen amb els seus propis blocs. Sense merge, desplegament, FTP, migracions, actualitzacions de BD d'entorn, flags, secrets o reenviament AEAT.


## Addenda 20/10/2026 — coherència capçalera/journal abans de tancament AEAT

**Abast:** només `IncidentRepository::resolveAeatQueueReview`, el model PDO de recuperació UC081 i tres regressions dins de la mateixa PR #920. Tall inicial: `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. Les correccions de #864 (JS), issue #819 (projectors), #1023 (inventari menú) i #733 (resta de deltes) continuen amb propietat independent. Cap regla fiscal modificada ni reenviament AEAT.

### Anomalia detectada i tractament fail-closed

Després de seleccionar les incidències AEAT per factura, cua, estat pendent i prefix literal `AEAT_`, el tancament automàtic només llegia l'ID de l'última acció del journal. Una capçalera que un escriptor antic hagués canviat a `OPEN` o `IN_PROGRESS` sense enregistrar `REOPEN`/`ASSIGN` podia ser tancada automàticament, afegint un segon `RESOLVE SYSTEM` i amagant la discrepància històrica.

**Correcció a la mateixa candidata:** `SELECT ID, NEW_STATUS FROM sif_incident_action WHERE INCIDENT_ID = ? ORDER BY ID DESC LIMIT 1 FOR UPDATE`. Sota el lock ja pres de `errors_verifactu`, el repositori exigeix `NEW_STATUS` igual a `ESTAT`. Si hi ha divergència, retorna **409**, fa rollback de la seva transacció/savepoint i no crea un nou journal ni rectifica la capçalera. El caller conserva l'obligació de validar l'evidència terminal; no es relaxa l'AEAT, els registres fiscals ni els filtres de tipologia/cua.

**Compatibilitat històrica preservada:** si no existeix cap acció de journal (`fetch() === false`), no es fabrica `OPEN` retrospectiu; el circuit pot afegir el `RESOLVE SYSTEM` actual quan el servei caller ja ha acreditat evidència terminal. Això conserva el comportament preexistent i deixa qualsevol diagnòstic o backfill històric sota autorització separada. Un `RESOLVE` històric amb capçalera tornada a `OPEN` sense un REOPEN acreditat **es bloqueja**.

### Implementació, procedència i proves

- `sif/src/Repository/IncidentRepository.php`: lock de l'última acció i comprovació d'igualtat `NEW_STATUS`/`ESTAT`, amb error de conflicte 409. Els savepoints únics, ordre de bloqueig i journal atòmic precedents es conserven.
- `sif/tests/Support/Uc081MemoryPdo.php`: suporta estrictament el SELECT `ID, NEW_STATUS` sobre l'última acció en el model sintètic, sense afirmar SQL MySQL.
- `sif/tests/Integration/IncidentLifecycleRecoveryTest.php`: regressions d'assignació no enregistrada, reobertura històrica sense journal i tancament d'una incidència antiga sense OPEN. **34 mètodes `test*` preparats** en aquesta classe (31 previs + 3 nous), sense atribuir PASS a cap que no s'hagi executat.
- `sif/tests/run-uc081-boundary-contract.php`: tres nous controls estructurals que preserven el lock, el filtre AEAT literal i el model.

**Revisió estàtica real de quatre blobs GitHub publicats:** **15/15 invariants PASS**, sense errors estructurals detectats. Això **no** prova sintaxi PHP, interacció completa dels serveis o InnoDB.

**NO EXECUTAT en aquesta passada:** `php -l` del codi íntegre publicat, `php sif/tests/run-uc081-recovery-no-db.php` amb 34 proves, MySQL/concurrència/callers AEAT, `php sif/tests/run-tests.php`, HMAC/CSRF/sessió, SMTP, navegador, DEV/PRE i E2E. El terminal PHP disponible no té `pdo_mysql` ni DNS funcional a GitHub; els mètodes estan versionats, però no substituïm una suite real per inspecció textual. Verificacions d'entorn ajornades continuen ajornades.

**Estat de desenvolupament:** defecte reproduïble per la incoherència del codi anterior detectat en revisió de fonts i guard implementat a la branca. Nucli UC081 candidat, **integració funcional i acceptació NO-GO** fins a proves reals. Cap merge, migració, FTP, flags, ALTER/DML, desplegament, actuació sobre registres reals ni AEAT.


## Addenda 20/10/2026 — proves PHP reals de la rutina AEAT i rollback de lots

**Codi candidat:** `IncidentRepository::resolveAeatQueueReview()` exacte del blob GitHub `e8f48b5804304bd30a1ab9ba7e98dd30d0620bc6` (mètode de 4.861 bytes). La còpia local del mètode provat i el fragment del blob publicat tenen el mateix **FNV-1a/32 `13c67f95` i la mateixa longitud de bytes**; la còpia provada no és una reimplementació lliure de les condicions, sinó el cos real de la funció de la candidata en un harness aïllat. `IncidentActionRepository`, `PDO::prepare`/resultsets i `updateLifecycle` s'han substituït per dobles locals explícits; la classe completa no s'ha executat.

**PHP CLI 8.4.24 local — EXECUTAT:** `php -l` PASS i **8/8 proves dirigides PASS** (exit 0) sobre aquest mètode i el model PDO:
1. OPEN coherent amb journal OPEN → RESOLVE SYSTEM i cap segon tancament en replay;
2. header `IN_PROGRESS` i journal OPEN → 409, rollback i cap acció nova;
3. header reobert sense REOPEN i últim RESOLVE → 409, sense journal nou;
4. incident històric sense `OPEN` → es registra només el RESOLVE actual, sense fabricar l'OPEN;
5. tipus `AEATX_REVIEW` → no seleccionat ni tancat;
6. col·lisió amb el savepoint del caller → el checkpoint del caller segueix accessible després del conflicte;
7. lot de dues incidències, segona divergent → rollback atòmic del tancament de la primera i del seu journal;
8. error nested sota transacció del caller → conserva el treball previ del caller i permet el COMMIT legítim sense tancament fals.

**Control negatiu executat** sobre la mateixa fixture i els mateixos vuit casos, substituint només el SELECT/control de coherència per la implementació precedent de la #920 que llegia `SELECT ID` i no comprovava `NEW_STATUS` (sense modificar el repositori publicat): **3 PASS / 5 FAIL, exit 1**, amb `php -l` PASS. Els cinc FAIL són replays falsament acceptats o lots no revertits davant divergències. Amb el mètode corregit del blob `e8f48b5804304bd30a1ab9ba7e98dd30d0620bc6`, **8 PASS / 0 FAIL, exit 0**, `php -l` PASS. S'acredita així una regressió negativa i positiva **de l'extracció PHP exacta** amb un model, no de MySQL ni del runner global.

**Limitació estricta:** aquest harness no és `php sif/tests/run-uc081-recovery-no-db.php` sobre un checkout complet. No prova el SQL exacte a MySQL, el control de FK/locks/aislament, la classe real de repositori/action, concurrència o un caller AEAT. Les dues darreres regressions s'han **afegit també** a `IncidentLifecycleRecoveryTest.php` com a `testAeatBatchJournalDriftRollsBackEarlierClosure` i `testAeatNestedJournalDriftPreservesCallerTransaction`, amb el model SQL/reader existent i els casos previstos per a `TestDatabase::fresh()` MySQL. Ara hi ha **36 mètodes test preparats**, no 36 PASS. El contracte estàtic exigeix les cinc regressions de coherència i històric.

**Per completar la validació del HEAD:** executar el runner PHP offline real, el `php -l` de tots els fitxers, proves MySQL 8 a `sif_test*` únicament si s'autoritza el muntatge de test, proves dels dos serveis callers AEAT, concurrència i E2E PAY/Intranet. No executar migracions ni probes d'entorn sense autorització; els dies d'evidència anteriors no acrediten aquest nou SHA.

**Conclusió del lot propi:** la protecció de coherència journal/capçalera, idempotència, savepoints i rollback de lots està implementada en la mateixa #920 amb proves del mètode executades de manera aïllada. La **UC-081 global** continua PARCIAL/NO-GO pels fronts #864/#819/#1023/#733 i per les proves d'entorn no fetes. Cap merge, FTP, DDL, flags, enviament AEAT, backfill ni desplegament.

## Integració sobre UC-008 / UC-081 — 20/10/2026

**Integració documental d'aquesta candidata conjunta (#1176):** els darrers deltes de `IncidentRepository` de #920 s'han promogut selectivament, mantenint `hash_equals` byte-exacte de l'IDEMPOTENCY_KEY aportat per l'integrador #1176. Els tres fitxers de model/proves/contracte s'han incorporat **byte a byte** del HEAD de #920. Les descripcions anteriors de «exclusivament #920» són històriques: aquestes millores existeixen també **en aquesta PR integradora**, no pas a `main`.

La UI d'aquesta PR utilitza `sessionStorage` amb custòdia pre-POST i recuperació read-only autoritativa; no s'ha substituït pel mecanisme en memòria més permissiu de la PR propietària #864. Qualsevol intent incert exigeix reconciliació/journal abans de crear una nova clau. **NO-GO fins a custòdia pre-submit durable entre dispositius, menú PRE i projecte de notificacions #819**, amb decisions/autoritzacions pendents.

**Proves integrades:** `IncidentLifecycleRecoveryTest` conté 36 casos preparats; els 8 PASS PHP de la font són del mètode extret i amb dobles, **no** una execució de la suite conjunta, de MySQL ni d'aquest HEAD. No s'activen flags, jobs, sync, notificacions o desplegament.
