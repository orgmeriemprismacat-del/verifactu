# UC-010 — implementació del panell i frontera del pas 15 (29/10/2026)

> **ACTUALITZACIÓ DE DEPENDÈNCIA (29/10/2026):** aquesta fitxa conserva el tall històric de #1410@`c6bb6020`. **SUPERADA PARCIALMENT PER** l'autorització [EXEC-MIGRACIO-TRANSICIONS-TRIGGERS-LAB-2026-10-29-17](../../../00-control/01-governanca/EXEC-MIGRACIO-TRANSICIONS-TRIGGERS-LAB-2026-10-29-17.md) i l'assaig a [#1410@`b78161b0`](https://github.com/orgmeriemprismacat-del/verifactu/pull/1410): el pas15 i el prefix15–20 ja han estat qualificats **exclusivament en laboratoris aïllats** amb els cinc noms de triggers autoritzats. El límit següent és21 i resten68 fitxers. Els apartats històrics següents que diuen «pas15 bloquejat per prohibició total de DROP» descriuen el tall anterior, **no l'estat actual**. No s'infereix cap permís per a DEV/PROD, migracions globals, activació, desplegament ni fusió. La PR #873 no modifica #1410.

**Main auditat:** `bb95be488c51ab96be01252af434f083fad696b6`. **Branca propietària reutilitzada:** PR #873, head precedent `0e16c152273f6c2983a4542e23b32a5cd6351ef0`. **Migració 4BD:** PR #1410, head `c6bb602010df7fcd1dce0c80f47384bff5a61489` (no modificada).

## Decisions, procedència i abast
Revisats `AGENTS.md`, registre i protocol de decisions, fitxa UC-010, PR #814 (nucli de governança fusionat), #873 (panell pendent) i #1410 (prefix SIF). S'apliquen `DEC-GOV-2026-10-11-01` i `DEC-GOV-UC-DEV-2026-10-16-01`; no s'introdueix una nova política fiscal o d'activació ni una excepció a DROP.

## Implementat en aquesta candidata
1. Recuperació de la #873: resposta SIF estricta `ok === true`, clau idempotent preservada davant resultat ambigu de mutacions, preflight invalidat davant canvi d'evidència/versió, 4xx explícit reparable i logout només confirmat.
2. Tornada al canal canònic per entorn: `sif/public/sif/versions/index.php` reutilitza `IncidentIntranetUrl::forEnvironment` de la UC-008, amb URL escapada a `data-intranet-base`. Ni l'HTML ni `app.js` redirigeixen fixament a producció des de DEV/PRE.
3. UUID de mutació únicament per `crypto.randomUUID` o `crypto.getRandomValues`. Sense CSPRNG, l'acció falla tancada abans de trametre's, inclosos els formularis de registre, declaració i activació.
4. Versions carregades fora d'ordre: el número de sol·licitud invalida respostes antigues; tancar el detall impedeix que una resposta pendent el torni a obrir; el canvi de selecció bloqueja accions sobre la versió anterior.
5. S'afegeixen regressions Node i PHP i s'enganxen al workflow UC-010, amb `intranet/` en els paths vigilats. Sense crear una segona implementació, cap nou ledger, ni alterar `MigrationRunner`.

## El pas 15 correspon a l'estructura, no al panell
`#1410` ha qualificat en laboratori el prefix 1–14. El pas 15 del pla original és `2026_10_08_000006_harden_uc010_authoritative_inserts.sql`, que substitueix el cos de `trg_sif_version_validate_insert` creat al pas 14. MySQL requereix `DROP TRIGGER`/`CREATE TRIGGER` per fer-ho; la prohibició explícita de DROP continua vigent. No s'infereix autorització d'aquesta petició per fer DROP, saltar aquest pas, modificar SHA o registrar manualment el ledger. El propietari de les 74 migracions posteriors continua sent la #1410; un procediment de transició controlada requeriria aprovació expressa, preflight, quiescència, backup/restore, recuperació d'interrupció i postflight.

## Estat de verificació
- **DOCUMENTAT:** fitxa, README i dossier.
- **IMPLEMENTAT:** codi, regressions i workflow en la candidata #873, no a `main` per aquest commit.
- **PROVAT:** la #873 precedent documentava 25 proves Node i 12 PHP pures sobre el seu head original; no s'atribueixen al nou codi. Proves noves i CI del nou head per executar, així com MySQL 8, concurrència, HTTP i E2E.
- **VERIFICAT:** contractes i procedència estàtica sobre els SHA citats; no és certificació de resultats natius.
- **DESPLEGAT:** no. No s'ha aplicat cap SQL, activat cap flag, fet FTP, emès cap factura, enviat res a AEAT o fusionat la PR.

**Dictamen:** canal UC-010 desenvolupat en la candidata, integració i qualificació operativa pendents. **NO-GO** per a la migració SIF integral i producció.

## Continuació: coherència de reintents i ACK (29/10/2026)

S'han reproduït quatre defectes sobre el codi del panell abans de la correcció: canvi de payload sota la mateixa clau després d'una resposta 503; doble submit mentre el primer estava pendent; declaració confirmada presentada com error per fallada de `view`; i registre confirmat presentat com error per fallada de `runtime`. S'han afegit proves negatives de reproducció i regressions.

La implementació conserva el payload complet de la petició fins a ACK explícit o rebuig explícit 4xx; un canvi de versió, document, motiu o backup bloqueja un replay ambigu abans d'arribar a `actions.php`. Un únic formulari només pot tenir una mutació activa. Després d'ACK `{ok:true}` la clau s'allibera; un error de refresc només genera l'avís «consulta posterior no actualitzada», mai transforma el resultat fiscal en fallada. Les consultes tardanes de versions i els preflights contradictoris també són descartats.

**Abast:** `sif/public/sif/versions/app.js`, proves Node i contracte PHP. No canvia `SifVersionService`, el ledger, migracions ni permisos. Els nous casos són proves de DOM/fetch sintètics, no MySQL, HTTP o fluxos productius. El pas15 continua en #1410, bloquejat sense aprovació de DROP.

## ACK autoritatiu i reintent després de refresc incomplet

Nova regressió reproduïda: `{ok:true}` sense identificador del recurs de governança — versió, declaració o activació es tractava com un ACK vàlid i es perdia la clau idempotent. La UI ara exigeix un identificador `UUID_VERSION`, `UUID_DECLARATION` o `UUID_ACTIVATION`, segons el cas, i vincula `VERSION_CODE` o `UUID_VERSION` (i la versió de declaració) amb el payload enviat. Un 200 sense aquests camps continua sent ambigu: es preserven ID i dades i només s'admet un replay exactament idèntic.

Una mutació amb ACK complet però amb error posterior de refresc no es pot tornar a enviar com una nova acció fins que una consulta manual correcta confirmi la vista, sense bloquejar altres formularis o alterar el servidor. Proves addicionals cobreixen les tres classes de resposta incompleta, mismatch de receptor i el gate de verificació posterior. Cap migració DDL o canvi a #1410.

## Vista de bloquejos read-only de la UC-010

El panell mostrava `database_version` (últim fitxer SQL conegut pel codi) sota l'etiqueta «Versió BD», tot i que el ledger no n'acredités l'aplicació. La vista ara indica «Versió BD requerida pel codi» i mostra comptadors de comprovacions físiques fallides, migracions no verificades (pendents **o** divergents), primera migració no verificada i guards UC-010 no superats. Si el catàleg de comprovacions no està disponible, mostra explícitament «No disponible», no un 0 enganyós.

Les dades procedeixen exclusivament de `RuntimeVersionInspector::inspect()` i `MigrationRunner::inspect()`; es presenten escapades i **no autoritzen cap DDL**. Els noms de migracions no es tradueixen automàticament als «passos» del pla de #1410 perquè poden respondre a altres prefixos o estats. El pas15 continua governat per #1410 i el veto de DROP.

## Evidència del tancament d'aquest increment

Regressions del panell: **50/50** en simulació DOM/fetch V8 sobre els blobs PHP/JS referenciats. Evidència a [`2026-10-29-panel-v8-50-casos.json`](../../05-proves-i-evidencies/UC-010/2026-10-29-panel-v8-50-casos.json). El runner Node nadiu, el runner PHP nadiu (ara amb contractes de retorn, idempotència/ACK i diagnòstic runtime), MySQL8, HTTP i hosting **continuen sense execució acreditada en aquest increment**. La PR resta DRAFT, sense fusió ni aplicació fiscal.

## Continuació 29/10 — cap refresh antic pot desbloquejar una mutació

S'ha reproduït una carrera amb dos refrescos simultanis: el més recent falla, però la resposta antiga és descartada sense error i el primer `refreshAll()` retorna `true`, aixecant el bloqueig de la mutació confirmada sense cap consulta actualitzada. També es reproduïa aquest fals èxit amb `{ok:true}` sense `runtime` o sense l'array `versions`.

La correcció vincula cada refresc a una generació; només `loadRuntime`, `loadList` i `loadDetail` que hagin consumit una resposta de l'última generació poden completar-lo. Respostes incompletes de lectura o amb activacions/declaració malformades es rebutgen, no es converteixen en llistes buides. El formulari de declaració també exigeix que la consulta posterior s'hagi aplicat a la mateixa versió abans d'aixecar-ne el bloqueig.

Sis noves regressions de DOM/fetch sintètics documenten la carrera, la pèrdua de dades de lectura i la preservació de l'ACK davant actualitzacions obsoletes. Sense DDL, canvis a cap repositori fiscal, `MigrationRunner`, `#1410`, flags ni producció.

## Continuació 29/10 — el preflight ha de correspondre a l'operació exacta

Dues regressions negatives demostraven que `preflight.ok=true` amb un altre `UUID_VERSION` o amb una altra evidència `UUID_EVIDENCE` podia aparèixer com a GO al navegador. La resposta de `SifVersionService::preflightOutput()` ja aporta `version`, `runtime`, `declaration`, `backup_required` i `backup`, però el consumidor no els comprovava materialment.

Ara, només per mostrar un GO tècnic, el consumidor exigeix que la versió i la declaració aprovada coincideixin amb l'UUID seleccionat, que el candidat sigui DRAFT, que el runtime i esquema siguin verificats i que el backup retornat coincideixi amb la referència consultada quan se n'ha proporcionat una. Si no es requereix backup, una petició sense referència pot rebre `backup:null`; no s'infereix que un backup sigui acceptable per absència de dades. La comprovació d'errors `checks` i `failed` es conserva.

El servidor **continua fent el preflight autoritatiu sota bloqueig en activar**; aquest guard de client és defensa addicional contra respostes malformades o creuades, no un mecanisme que autoritzi activacions. Proves de DOM/fetch sintètics i contracte PHP ampliades sense canviar cap servei ni taula.

## Evidència i estats independents — tall actual del canal

- **Codi:** PR #873, base `main@bb95be488c51ab96be01252af434f083fad696b6`, sense alteració de les fonts SIF de migració.
- **Proves verificades en aquest torn:** [62 casos V8 de DOM/fetch sintètic](../../05-proves-i-evidencies/UC-010/2026-10-29-panel-v8-62-casos.json), sense errors ni omissions. Pin de codi `ca20e7b7548b4a3acf2940d6dd442702842ba818`; els canvis posteriors són només d'evidència/documentació.
- **CI:** workflow `UC-010 SIF version governance checks` run `40965457389` conclou `failure`; el connector no ha retornat passos o logs suficients per atribuir-lo a un error funcional del PHP/JS. No hi ha cap PASS natiu acreditat sobre aquest HEAD.
- **Pendents:** execució real `node --test`/PHP, MySQL 8/concurrència, HTTP/autenticació del panell, reconciliació i activació sobre entorns autoritzats. PR DRAFT, sense merge.
- **Migració:** #1410, cap nou `MigrationRunner` a #873; prefix1–20 qualificat només en laboratori al HEAD `b78161b0fd892e07249b3b76040f0b782a1c1678`, resta21–88 (68 passos). La substitució de triggers no habilita el hosting.


## Continuació backend UC-010 — integritat del release i la declaració (29/10/2026)

**Defecte contrastat en el codi de main i de #873:** SifVersionService::registerCurrentRuntime() llegia l'evidència del runtime abans de començar la transacció, i attachDeclaration() calculava el SHA-256 del document privat abans d'adquirir el bloqueig de la versió. Com que SELECT FOR UPDATE no bloqueja fitxers ni configuració, una alteració intermèdia podia registrar una evidència obsoleta. Aquesta correcció desenvolupa el contracte d'integritat UC-010 vigent, no una nova decisió fiscal.

**Canvis executables:**
- Uc010EvidenceSnapshotGuard compara Git revision, artifact hash, config hash, database version, environment, complete i schema_verified amb una segona inspecció dins la transacció; divergència = conflicte 409 abans d'inserir candidata.
- Per al document responsable, compara el path canònic, SHA-256 i bytes del PDF sota el lock de la versió i novament després de l'append del journal però abans del COMMIT. Divergència = rollback.
- El registre preserva un replay idempotent ja compromès encara que el runtime hagi canviat després: relectura per clau idempotent dins la transacció i abans de la segona comprovació dels bytes.
- La classe de proves Uc010EvidenceSnapshotGuardTest queda incorporada a run-uc010-tests.php i hi ha un runner CLI autònom sense MySQL. VersionPanelUiContractTest comprova estàticament els punts d'invocació del backend i l'ordre de les comprovacions.

**Evidència nativa:** [PHP 8.4.24: 8/8 PASS, 3 lints PASS i sis blobs Git idèntics](../../05-proves-i-evidencies/UC-010/2026-10-29-evidence-snapshot-php84-native.json). Les proves natives s'han executat en un muntatge local reduït amb dependencies exactes de Git i documents temporals sintètics (inclosa mutació amb la mateixa longitud); no en un checkout complet ni contra MySQL. El servei SifVersionService complet i el nou contracte d'orquestració continuen pendents d'execució nativa/E2E.

**Límits:** els hashes sota lock redueixen el risc TOCTOU però no fan atòmics els bytes del filesystem amb MySQL. Cal mantenir custòdia immutable i preflight final en activar. L'actualització del workflow dedicada al runner nou ha estat bloquejada pels controls de publicació; el test s'incorpora al runner selectiu ja existent i es pot executar independentment per CLI. Sense SQL en hosting, DROP, flags, merge o desplegament.

**Dependència #1410:** prefix 1–20 qualificat únicament en laboratori; els passos 21–88 continuen pendents.


## 30/10/2026 — Finestra final de l'evidència en registrar i activar

### Defectes detectats a la candidata anterior

- El registre de candidata comprovava el runtime abans de l'INSERT, però no repetia la comprovació després de persistir la versió i els esdeveniments d'auditoria.
- L'activació repetia el preflight sota el lock de sif_version_state abans de modificar el pointer i el journal, però els locks de MySQL no immobilitzen el release físic ni els documents privats.

### Codi executable a la PR #873

- SifVersionService::registerCurrentRuntime() incorpora una segona inspecció de runtime després d'appendMutationEvents() i abans del COMMIT, només quan es crea una nova versió. Un replay idempotent ja confirmat manté el resultat.
- SifVersionService::activate() captura la ruta, el hash SHA-256 i els bytes de la declaració després del preflight transaccional; assertApprovedDeclarationHash() compara el document físic amb l'evidència aprovada abans d'actualitzar versió, pointer o journal.
- Després de VERSION_ACTIVATED i els esdeveniments de traçabilitat, el servei torna a inspeccionar runtime i document abans de finalitzar la transacció. Una divergència detectada genera excepció 409 i TransactionRunner intenta revertir tota l'operació. Sense MySQL real, no es certifica el rollback.
- VersionPanelUiContractTest incorpora un contracte de l'ordre de crides, inclòs al runner pur del canal.

### Evidència reproduïble i límits

[PHP 8.4.24 natiu, 10/10 PASS i SHA exactes](../../05-proves-i-evidencies/UC-010/2026-10-30-evidence-snapshot-final-php84-native.json): autoload, SifException, Assert, guard, test i runner contrastats per git hash-object. Proves amb documents sintètics temporals i sis lints PHP correctes. Els dos casos nous validen la correspondència del SHA-256 aprovat i el rebuig de documents modificats o metadades invàlides.

**No executat ni acreditat:** servei complet sobre MySQL8, concurrència amb dues connexions, fallades forçades després d'escriure esdeveniments, rollback real del pointer i dels journals, HTTP/browser, hosting o CI funcional verda. Les 62 regressions V8 del panell pertanyen al tall anterior.

**Limitació física:** la darrera lectura redueix però no elimina la finestra entre el filesystem i el COMMIT SQL. Es mantenen custòdia privada immutable, manifest, evidència de backup, permisos i preflight d'activació.

**Frontera #1410:** aquesta continuació no modifica cap SQL, MigrationRunner, trigger ni ledger. El prefix SIF 1–20 es va qualificar únicament en laboratori; els passos posteriors continuen pendents de qualificació i no s'autoritza execució a DEV/PROD.


## Dependència de migració vigent al 30/10/2026

La PR #1410 ha avançat en paral·lel al head c21cf98d8fbe05d3713538514cc7fce15eb71151: prefix canònic1–26 qualificat només sobre laboratoris aïllats; **62 passos pendents**. El tram27–37 és el següent treball de migració i el38 requereix estudiar un CHECK, fora de l'excepció limitada a DROP TRIGGER aprovada a EXEC17. Els apartats històrics d'aquest dossier que indiquen el pas15 o el límit21 com a primer bloqueig queden SUPERATS PARCIALMENT exclusivament pel treball de laboratori del front propietari. UC-010 no modifica MigrationRunner ni el SQL i no aprova aplicar-ho a DEV/PROD.

## 30/10/2026 — Persistència SQL fail-closed i identificació del journal

### Defectes reproduïts

Les classes canòniques de la UC-010 `SifVersionRepository::activate()` i `SifVersionActivationRepository::append()` no exigien ACK de totes les escriptures. En mode PDO silenciós, un `UPDATE` de `sif_version_state` que retornés `false` o afectés zero files podia ser acceptat; l'alta del journal d'activació que retornés `false` o una lectura de retorn absent podia acabar en un resultat incomplet sense error. L'ús operatiu de `PDO::ERRMODE_EXCEPTION` redueix la probabilitat, però no substitueix l'acreditació d'escriptura.

### Implementació exacta a PR #873

- `SifVersionRepository::activate()` exigeix que els UPDATE de supersessió i de candidata hagin executat amb èxit; la candidata ha d'afectar exactament una fila. L'UPDATE del singleton `sif_version_state` ha de ser confirmat i afectar exactament una fila. Zero o múltiples files provoquen conflicte, cap resposta d'èxit.
- `SifVersionActivationRepository::findByIdempotencyKey()` no interpreta `execute() === false` com un registre absent.
- `SifVersionActivationRepository::append()` exigeix `execute() === true` i `rowCount() === 1`, comprova el readback del mateix UUID d'activació, la versió i l'estat `ACTIVATED`, i valida el hash idempotent del payload utilitzant el validador existent.
- S'ha afegit `Uc010PersistenceAckTest` (PDO/PDOStatement sintètics i sense connexió) i el seu runner, integrats també en els runners canònics `run-uc010-channel-pure.php` i `run-uc010-tests.php`. No s'ha creat cap nou executor SQL ni modificat cap migració o ledger.

### Evidència executable

[Rebut 20/20 PHP 8.4 natiu, 11 blobs exactes i prova negativa](../../05-proves-i-evidencies/UC-010/2026-10-30-pdo-activation-ack-php84-native.json). Els 11 fitxers (dos repositoris complets, TransactionRunner, validador d'idempotència, contracte, UUID, excepcions, autoload, Assert, test i runner) s'han reconstruït aïlladament i els seus SHA Git coincideixen amb el HEAD publicat. Tots passen `php -l`. Les 20 proves passen sobre el codi nou. Substituint només els dos repositoris pels blobs originals exactes, les mateixes proves donen **4 PASS, 16 FAIL**; són errors negatius esperats i preservats, no una falsa certificació del codi anterior.

Inclou la crida real de `TransactionRunner::run()` contra PDO simulat: les fallades de punter/journal generen una crida a `rollBack()`, i el cas correcte genera un sol `commit()`. **No és una prova de durabilitat InnoDB**, concurrència amb dues connexions, SQL al hosting o integració del servei complet.

### Estat i límits

**DOCUMENTAT i IMPLEMENTAT:** a la branca #873. **PROVAT:** 20 unitats PHP natives amb PDO simulat, sense BD; els 10 tests PHP del guard físic i les 62 regressions V8 del panell són tall independent. **VERIFICAT al hosting i DESPLEGAT:** no. El CI no té un PASS funcional acreditat. Sense autorització per a SQL en DEV/PROD, DROP, migració, activació, flags o merge.

**Frontera #1410:** la qualificació del prefix SIF1–26 en laboratoris aïllats i els 62 passos pendents continuen sent propietat del front de migració, no dels repositoris UC-010.


## 30/10/2026 — Tancament del lot de codi d'integritat de persistència

**Fonts auditades:** `main@bb95be488c51ab96be01252af434f083fad696b6`, PR #873 (HEAD del lot `64e376087c25875a9f0d224208caa0ecf96862e1`), control preexistent #814 i el front de migració #1410 (HEAD `76061595d66387fed6041427ac7b5bb67ebd7620`). Hi ha **zero fitxers comuns** entre els canvis oberts #873 i #1410 en aquest tall. No s'ha creat cap segon migrador ni cap canvi de decisió fiscal.

**Defectes corregits en codi real:**

1. El registre de candidata i l'aprovació de declaració exigien el retorn d'una fila després de l'INSERT, però no verificaven sistemàticament l'ACK del PDO, la cardinalitat ni la identitat completa de la fila recuperada. Ara es valida `execute()===true`, `rowCount()===1`, hash idempotent, claus, estat DRAFT/APPROVED i tots els camps d'evidència del payload. L'hora d'aprovació continua essent autoritativa de MySQL; només s'exigeix que consti.
2. El journal d'activació comprovava l'UUID, la versió i l'estat, però no tots els camps persistits: declaració, backup, actor, rol, motiu, correlació, entorn, Git i hashes. La lectura posterior ara exigeix concordança exacta, inclosos camps intencionadament exclosos del hash de payload per a reintents.
3. Els SELECT de les claus idempotents i les lectures per UUID no poden interpretar un `fetch()===false` amb SQLSTATE d'error com una absència legítima. Distingim resultat buit (`00000`/`02000`) de fallada; `execute()===false` falla tancat.
4. El guard de manifest de release compara també els vectors físics complets de `schema_checks` i `manifest`, no només les cinc empremtes resumides i dos booleans. Això evita acceptar vectors de migració o comptadors de fitxers canviats entre la lectura prèvia i la transaccional.

**Proves realment executades:** [rebut de 51 proves PHP natives](../../05-proves-i-evidencies/UC-010/2026-10-30-pdo-guard-51-casos-natius.json). `Uc010PersistenceAckTest` executa **38/38** casos sobre classes completes dels tres repositoris amb un `PDO/PDOStatement` sintètic; `Uc010EvidenceSnapshotGuardTest` executa **13/13** casos sobre hashes, ruta privada, manifest i schema-checks. Lint PHP 8.4.24 sense errors dels 18 fitxers locals exercitats. Els 15 blobs de fonts i tests de GitHub coincideixen amb els provats, i el runner PHP pur de la UC-010 executa els mètodes públics de regressió per reflexió.

**Anàlisi de compleció (separació obligatòria):** el subrecorregut de persistència i recuperació UC-010 té les defenses necessàries publicades en candidata. No es pot certificar `DESENVOLUPAMENT ACABAT` **a main**, segons `DEC-GOV-UC-DEV-2026-10-16-01`, fins que la PR sigui integrada i les dependències canòniques conciliades. Tampoc es pot certificar funcionalment rollback InnoDB, locks reals de MySQL8, HTTP i hosting només amb dobles PDO. Les proves del panell V8 tenen evidència separada 62/62 al tall anterior.

**Frontera exacta:** #1410 governa migracions SIF i conserva el seu NO-GO per aplicació integral. El front UC-010 no autoritza `DROP`, migració DEV/PROD, activació, flags, FTP, AEAT o merge. La QA d'entorn no és el mateix que el criteri de desenvolupament, però la manca d'integració a main impedeix certificar aquest últim per a tota la UC.


## Front de migració vigent al darrer contrast (30/10/2026)

La PR #1410 ha progressat al head `76061595d66387fed6041427ac7b5bb67ebd7620` amb el prefix SIF **1–37 provat només en laboratori**, 51 fitxers posteriors per qualificar i el pas38 en **PENDENT DE DECISIÓ** per la substitució d'un CHECK. L'autorització EXEC17 limitada a cinc triggers no s'estén a aquest CHECK ni a entorns reals. Aquesta actualització **supera parcialment** els talls antics del dossier sobre 1–14, 1–20 i 1–26, sense reclassificar-los com a execució d'entorn. La PR UC-010 no modifica SQL, MigrationRunner ni decisions del front #1410.
