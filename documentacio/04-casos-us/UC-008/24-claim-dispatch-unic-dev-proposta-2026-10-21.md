# UC-008 — Claim de dispatch d'un sol ús (PROTOTIP OFF/DEV, 21/10/2026)

**Estat:** implementat únicament a #1176 OPEN/DRAFT, no a main, sense desplegament. **DEC PREPSUBMIT PENDENT, NO APROVADA.** Històric 20–23 preservat.

## Defecte

El controlador només feia assertPrepared, una lectura. Dos POST mutadors directes de la mateixa reserva podien superar-la abans d'entrar al lifecycle. La UI ja rebutja reused=true, però això no protegeix el servei davant un client diferent o dues peticions paral·leles.

## Correcció publicada

IncidentCommandPreparation::claimDispatch valida sessió/actor/rol a través del controlador, flag DEV exacta, esquema efectiu sif_dev i clau, correlació, tipus, incident i hash JSON byte-exactes. En estat de preparació encara actiu i sense una altra transacció oberta, executa un sol UPDATE compare-and-set: DISPATCH_CLAIMED_AT passa de NULL a CURRENT_TIMESTAMP(6), amb COMPLETED_AT IS NULL i tots els camps d'identitat i payload al WHERE. Requereix execute=true i rowCount=1. Una segona petició retorna 409; un error SQL retorna 503 sanititzat a l'API.

El controlador sif/public/sif/incidencies/actions.php utilitza claimDispatch en comptes de la lectura assertPrepared només en les cinc mutacions de gestor i només quan el prototip es troba activable en DEV. No s'ha tocat el lifecycle/journal propietari #920, cap worker fiscal ni el projector #819/#1193. Sense retry, compensació, cancel·lació de claim ni escriptura a factures.

## Proveniència amb SHA del blob publicat

| Fitxer | SHA |
| --- | --- |
| sif/src/Service/IncidentCommandPreparation.php | 0fb22a7f1b4c2d06c1a481ffb72a987dca650815 |
| sif/public/sif/incidencies/actions.php | 2a5ab1c4d182f3c009c29e9a12dddce190df7a40 |
| sif/tests/run-uc008-durable-prepare-no-db.php | 8ba8f8463fe958e17dd2109c301468a6d1a9fae2 |
| sif/tests/run-uc008-durable-source-contract.cjs | c927ca8d83be26b0e121ffe0cd4cdf86c30c0622 |
| sif/database/diagnostics/2026_10_21_uc008_durable_prepare_schema_readonly.sql | 1318bf562f343dfba262c62517440ff85159875f |

## Evidència executada

- **PHP 8.4.24 CLI**, fitxers amb blobs exactament idèntics als de GitHub: tres lints PASS i FakePDO **30 PASS / 0 FAIL**, exit 0. Inclou manca de preparació, primer claim únic, segon claim 409, altre actor 409, payload alterat 409, UPDATE que retorna false 503 i REVIEW_REQUIRED després d'un claim sense journal.
- **Control negatiu** amb el mateix runner nou però el servei anterior recuperat byte-idèntic al blob Git f3facfe8a6d16f9bdffa3cff75303e4d112dff02: **24 PASS / 6 FAIL** precisament en les sis noves comprovacions del claim.
- Auditor estàtic, executat sobre el codi publicat: **41 PASS / 0 FAIL**. Última verificació JS prèvia del panell, sense canvis de frontend en aquest lot: **152 PASS / 0 FAIL** amb DOM/HTTP/Storage simulats.
- **NO EXECUTAT:** MySQL 8/InnoDB amb dues connexions reals, autocommit del hosting, cursa concurrent de dos POST, HTTP/CSRF/rols reals, projector/notificacions, PRE E2E, DDL, migracions ni activació. GitHub Actions sense passos executats acreditats no és una prova PASS.

## Límits del prototip i schema pendent

La proposta física de la DEC-UC008-DURABLE-PREPSUBMIT-PENDENT incorpora ara DISPATCH_CLAIMED_AT DATETIME(6) NULL. **És text de proposta, no una migració aplicada o aprovada.** El diagnòstic de només lectura d'information_schema inspecciona la columna però no s'ha executat. Una taula sense columna falla tancada. No s'han canviat DSN ni flags.

Aquest UPDATE hauria de confirmar-se abans de la transacció lifecycle original, no com una transacció conjunta. Una fallada posterior o resultat HTTP incert deixa la reserva reclamada sense reintent: cal acordar revisió manual, retenció, i quina evidència acredita la finalització. Encara no existeix un hash compartit immutable que vinculi PAYLOAD_SHA256 del JSON preparat i PAYLOAD_HASH del journal d'UC-081; #920 és el front propietari d'aquesta garantia.

**Conclusió: nou claim implementat i provat offline en una candidata DEV/OFF, NO-GO d'activació ni de UC-008 completa.** Pendent decisió i migració autoritzada, concurrència MySQL, contracte de payload amb #920, #819 i validació PRE. Sense merge, DDL/DML, FTP ni desplegament.


## Addenda 21/10 — errors de connexió sanititzats abans de tocar el ledger

S'ha identificat un defecte de la frontera HTTP: el controlador establia ConnectionFactory::make abans de classificar l'acció i d'aplicar la restricció OFF/DEV. Una PDOException o RuntimeException de connexió podia arribar al JsonResponse::fromThrowable general, que mostra el missatge original, incloent eventuals dades del DSN, esquema o sentència SQL.

**Correcció funcional publicada a la #1176:** l'acció es classifica després de validar la sessió/CSRF i abans de connectar a BD. L'opt-in explícit a fora de DEV per a una mutació es rebutja abans d'obrir PDO; les accions prepare/prepared_status desactivades també es rebutgen abans de connectar. La nova classe IncidentDurableRequestGuard defineix només les set operacions de mutació/preparació afectades; en aquest canal, la frontera d'errors final conserva les denegacions SifException 400/401/403/404/409/422 i converteix qualsevol altre Throwable intern, PDOException, error d'autoload/DSN i 5xx en 503 genèric, sense repetir el missatge original. No es canvia el JsonResponse compartit ni la resposta dels canals no experimentals.

**Evidència:**
- IncidentDurableRequestGuard.php Git blob ce3a5b1643c03ae7f499bbb7cc739342b49bae47, rellegit i reproduït byte-idèntic localment; PHP 8.4.24 lint PASS i 21 comprovacions locals dirigides PASS (flag estricta, set accions protegides, quatre excepcions internes censurades i cinc 4xx preservats).
- Controller actions.php Git blob 207e831d1e18b449b5d60bde3b7f91a2b48f6026; el runner de polítiques versionat run-uc008-durable-error-guard-no-db.php té blob 050850697564d2e5258b37ec78c8ea85e68647f3. El workflow integrat incorpora lint i execució nativa del runner en un checkout.
- Gate V8 de fonts actuals **44 PASS / 0 FAIL**, incloent comprovació que els guards precedeixen ConnectionFactory i l'error genèric protegeix el camí experimental.
- **NO executat:** test HTTP real del controlador, el runner complet publicat en checkout integral, connexió MySQL, concurrència, E2E, migració ni cap flag. No es presumeix que el canvi del controlador o els tests del workflow hagin passat a GitHub Actions.

Aquest increment és només seguretat additiva del prototip OFF/DEV. No resol el model de dades, el claim transaccional amb journal, el vincle immutable PAYLOAD_SHA256/PAYLOAD_HASH, la retenció/manual review, la dependència #819 ni les proves de PRE. **NO-GO i DEC PENDENT**. Cap merge, DDL/DML, FTP ni desplegament.

## Addenda 21/10 — Connexió del claim amb autocommit efectiu verificat

El claim d'un sol ús es fa abans de la transacció del lifecycle. Per evitar un fals èxit si el PDO té autocommit desactivat (o no se'n pot acreditar l'estat real), IncidentCommandPreparation::claimDispatch exigeix, just abans de l'UPDATE, una consulta de només lectura a SELECT @@SESSION.autocommit que retorni estrictament 1. Si és 0, NULL, no es pot llegir o produeix una excepció, retorna 503 i **no executa** l'UPDATE de DISPATCH_CLAIMED_AT. Es preserva igualment la denegació per transacció PDO ja oberta.

**Blobs Git revisats:** IncidentCommandPreparation.php df5962b9a5fc25b36aa49b0f8982a5fdd55b94de; runner FakePDO f19e4362f9f038aec2e1526159f34527148c1616, amb tres nous escenaris de prova (autocommit OFF, desconegut i error de consulta). Les tres proves estan versionades i afegides al workflow; **encara no s'ha acreditat l'execució nativa del runner complet d'aquest nou HEAD**, ni cap prova de MySQL real. El control estructural V8 de fonts publicades dona **45 PASS / 0 FAIL** i comprova que el test de configuració precedeix el CAS. L'última suite FakePDO nativa realment executada, anterior a aquesta addenda, era de 30 PASS; no se n'extrapola el resultat a les 33 proves actuals.

La comprovació MySQL de dues connexions i la persistència efectiva del claim segueixen NO EXECUTADES. Una transacció de lifecycle fallida pot deixar la reserva reclamada, cosa que requereix aprovació de revisió manual i prova de procedència de payload amb #920. El model físic continua NOMÉS PROPOSAT, flag OFF i DEC NO APROVADA; sense merge, DDL/DML, FTP ni desplegament.


## Addenda 22/10 — refusar els errors PDO silenciosos abans d'acreditar PREPARED o READY

**Defecte identificat sobre el servei publicat:** en mode PDO que no llança una excepció, el mètode prepare podia respondre prepared=true després d'un INSERT amb execute=false (o sense cap fila escrita), perquè ignorava la resposta d'execute. A status, un SELECT de reserves que retornava execute=false podia acabar en llista buida i READY, tot i que la lectura no s'havia acreditat. Aquesta confusió entre absència de dades i fallada de persistència no era acceptable.

**Canvi de codi a #1176:**
- L'INSERT de prepare ara exigeix statement real, execute===true i rowCount===1; el servei denega qualsevol altre resultat amb error 503 i no retorna prepared=true.
- La preparació mateixa exigeix no estar dins una transacció aliena i que l'autocommit efectiu de MySQL sigui 1 abans de l'INSERT, per acreditar una reserva durable abans de començar l'operació.
- La lectura de reserves de status rebutja prepare=false, execute=false i resultats mal formats; fa rollback de la transacció i no retorna READY. Les lectures de journal i identitat també comproven que el SELECT s'hagi executat i rebutgen un error, en lloc de tractar-lo com un registre absent.
- No es modifica el contracte de prova de payload, el claim unic i la restricció OFF/DEV. No s'introdueix DDL, una política de retry ni un escriptor fiscal.

**Regressions i evidència:** runner PHP FakePDO estès amb vuit casos nous de retorns falsos o zero, incloent INSERT, status, clau d'idempotència, journal, prepare() que retorna false, autocommit OFF i transacció externa. SHA del servei de #1176 **6776445b6353190648f390cac9f0a59158c5d8b6** i runner **9374cc0316c1065e7e38a92d2ee29563c9117ff5**. **Els casos nous s'han VERSIONAT però NO EXECUTAT com a PHP CLI natiu en aquesta passada**: no extrapolar el PASS del tall anterior. L'auditor estructural V8 sobre els blobs exactes actuals ha donat **49 PASS / 0 FAIL**, i sis suites JS de panell executades en V8 amb DOM/HTTP/Storage simulats **152 PASS / 0 FAIL**, sense canvis JS en aquest lot.

La fulla de ruta de GO continua exigint executar els nous casos PHP en un checkout integral, provar-ho amb MySQL 8 real i dues connexions, desenvolupar i aprovar la prova de payload compartit amb UC-081/#920, la política de retenció/manual review, el model de dades i DDL, resoldre #819 i fer proves d'HTTP/sessió/CSRF i PRE. La DEC segueix NO APROVADA, la flag OFF i la #1176 DRAFT. Sense merge, migració aplicada, dades reals, FTP o desplegament.
