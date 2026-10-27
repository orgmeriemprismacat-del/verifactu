# UC-118 / UC-091 — connexió WEB de l'oferta presentada al journal comercial

**Tall:** 26/10/2026. **Estat:** IMPLEMENTAT EN BRANCA D'INTEGRACIÓ, SENSE MERGE, SENSE DDL/FTP/DEPLOY. **NO-GO FUNCIONAL** fins a proves de DB/HTTP/PAY/SIF.

## Procedència i límits

- Branca aïllada: `integration/uc118-uc091-web-handoff-20261026`.
- Fonts preservades: UC-118 PR #1287, HEAD `3a9d8c625165f2f71d19b20efe42631ad4c7165f`; UC-091 PR #1291, HEAD de la base `c5eda30a1214a14c7e0107cfc457067aa9b75194`.
- Els 24 fitxers modificats per UC-118 s'han promocionat mitjançant blobs exactes de #1287 sobre l'arbre de #1291. Les dues PR originals i `main` continuen intactes.
- UC-130 administra canvis i recàlculs d'un grup comercial d'empresa, fora d'aquest flux WEB d'un sol curs. UC-016/088 governen el pagament i la facturació, no s'han alterat.

## Circuit executable candidat

1. **GET del resum:** `DescompteGrup::mostraResumDades` rellegeix l'edició i tarifa seleccionades, exigeix almenys 3 membres, registra `groupQuotedSnapshotHash` i mostra el total. El controlador invalida proves anteriors, obté de l'objecte un context comercial sense dades personals i torna a llegir `curs/preu/descomptes_grup` amb `Uc091GroupTierQuoteReader`.
2. `Uc118Uc091GroupHandoff::assertCommercialIdentity` compara **curs, edició, ID_PREU, nombre de membres, preu base/unitari, descompte i total en cèntims exactes** amb el resum UC-118. Cap tarifa es reescriu silenciosament. Amb concordança, `Uc091GroupQuotePresentationGate::present` signa amb HMAC una oferta en el GET. El navegador rep els tokens separats `uc118_quote_token` i `uc091_quote_token` i la casella de confirmació desmarcada.
3. **POST posterior:** l'endpoint valida mètode/CSRF, tipus de grup, token i casella UC-118. Després rellegeix els preus a WEB i valida el token HMAC de UC-091 **presentat al GET anterior**, comprovant hash comercial, `REQUEST_KEY`, sessió i caducitat (màxim 900 s). Són errors 409 segurs només abans d'`IDPAG`/SMTP.
4. **Alta existent:** `DescompteGrup::enviarDades` ara exigeix totes dues proves per a altes noves. Les reserves `IDPAG`, la recuperació idempotent de `group_enrollment_attempts`, el preflight de tarifa, l'SMTP legacy i l'alta de membres continuen sent del seu propietari. El nou preflight comprova també motor InnoDB de `uc091_group_quote_snapshot` i configura l'aïllament REPEATABLE READ a la connexió WEB.
5. **Un únic COMMIT comercial:** dins la transacció que insereix el `group_enrollment_attempts`, el responsable i totes les inscripcions, es guarden els IDs reals dels membres. Abans de `commitTransaction`, `Uc118Uc091GroupHandoff::stageBeforeCommit` afegeix **només ara** `group_payload_sha256` (pot incloure comentaris i mailing) a la quota presentada i crida `Uc091GroupTierEnrollmentBridge::stageFromConfirmedSummary`. El journal rellegeix tarifa i membres amb locks i verifica `REQUEST_KEY/IDPAG/PAYLOAD_SHA256/A_PAGAR` contra les taules reals. Una fallada provoca ROLLBACK; com ja pot haver-hi SMTP intern anterior, es registra una incidència de resultat incert i es torna HTTP 503, **mai un 409 de reintent automàtic**.
6. El snapshot comercial és independent de `IDPAG` i del cobrament. No s'ha integrat cap nou intent bancari, factura ni connexió PAY/SIF en aquest tall.

## Dues empremtes diferents, mai intercanviables

- **A** = `group_quoted_snapshot_sha256`: hash de la composició comercial de la UC-118, vinculat amb la casella/tipus per la prova UC-118 i signat per UC-091 al GET.
- **B** = `group_payload_sha256`: hash d'idempotència final de `group_enrollment_attempts`, creat al POST amb comentaris/mailing i ID_PREU. Només es compara dins la transacció; no es fabrica durant el GET.
- Un hash SHA-256 no és per si sol una prova d'acceptació; la signatura HMAC i la prova de presentació són addicionals. Tampoc acrediten el receptor fiscal o el pagament.

## Dependències de deploy — NO executar automàticament

- `UC091_GROUP_QUOTE_HMAC_SECRET` s'ha de configurar **per entorn**, amb almenys 32 bytes aleatoris, fora del repositori. L'absència o configuració feble produeix 503 abans d'emetre una prova.
- La migració **només preparada** `web/database/migrations/2026_10_24_uc091_group_quote_snapshot.sql` ha d'estar revisada/aplicada explícitament, amb `InnoDB` i permisos d'escriptura inicial però no UPDATE/DELETE per a l'usuari aplicatiu. Cal revisar `performance_schema` per poder acreditar RR activa.
- Afegir tots els nous PHP, controller i JS i llurs dependències al manifest canònic de desplegament WEB quan el propietari faci la integració. No preparar un ZIP genèric des de `main`: la branca és una candidata parcial i encara té dependències d'altres PR.
- No modificar `main`, ni fer merge, DDL, FTP, activar flags, Redsys real o emetre factura.

## Proves preparades i pendents

Runner nou: `php web/tests/uc118_uc091_handoff_pure.php`, amb escenaris d'edició, preu en cèntims, ID_PREU, recompte, falta de HMAC, GET/POST, caducitat, canvi de sessió i rebuig del stage no autoritzat. És prova pura sense DB, **encara no acreditada amb execució nativa del HEAD complet**.

Executar `php -l` als cinc PHP nous/modificats, `php web/tests/uc118_group_presented_quote_gate_pure.php`, `php web/tests/uc091_group_quote_presentation_gate_pure.php`, `php web/tests/uc118_uc091_handoff_pure.php`, `node web/tests/uc118_group_locked_price_wiring_test.cjs` i `node web/tests/uc118_group_html_rendering_wiring_test.cjs` sobre el mateix checkout Git. Després a WEB-DEV: GET i POST amb sessions reals, dues edicions amb ID_PREU diferent, canvi de membres, timeout després d'afegir alumne, doble POST, SMTP pre-INSERT, 2 connexions MySQL8, dates/trams superposats, permisos/schema, rollback i recuperació; finalment WEB-DEV→PAY-DEV→SIF sense pagament de producció.

**No hi ha GO fins que els editors de tarifes també respectin el protocol de concurrència i la UC-091/016 superin el preflight fiscal abans de DS_ORDER.**


## Continuació 27/10/2026 — enduriment de l'entrada i límit de participants

**Integració en curs:** la branca #1328 ha incorporat dins la seva pròpia història la base UC-091 `11a84148e7d592b583220c54c43ad310252af510` (inclosa compatibilitat `MES` acadèmic alfanumèric); el codi no està a `main`, i les PR originals #1287/#1291 continuen obertes. Aquesta reconciliació no autoritza cap despliegament.

- `Uc118Uc091GroupHandoff::assertVerifiedBeforeEffects` es crida des de `DescompteGrup::enviarDades` abans d'obrir BD, reservar IDPAG o fer SMTP. Una crida directa que aporti només `$uc118PresentedQuoteVerified=true` no supera la verificació: es torna a validar `REQUEST_KEY`, la composició, tarifa, HMAC, sessió i moment real d'acceptació. Es rebutja un hash B avançat indegudament durant aquest preflight.
- El traspàs local ja **no conté el secret HMAC**. El servei el recupera del secret d'entorn en les verificacions; `verified_at` fixa l'instant de POST verificat, de manera que el journal no caduca una acceptació correcta pel sol fet que un lock transaccional hagi estat lent. La lectura actualitzada de la tarifa encara s'ha de fer amb locks abans de COMMIT.
- L'etapa de registre exigeix `STAGED_UNCOMMITTED`, mai accepta silenciosament un estat de reutilització inesperat en una alta nova. El lock UC-107 es comprova de nou just abans de COMMIT. Errors de registre després d'SMTP continuen retornant 503 per revisió manual.
- **Màxim comercial 2.000 membres:** l'afegit 2001 es rebutja abans de mutar sessió. Resum i alta POST ho revaliden abans de qualsevol efecte, amb HTTP 422 i missatge específic al navegador. El límit coincideix amb el lector UC-091 i el contracte de snapshot.
- L'ID de tarifa `ID_PREU` es valida canònicament: no es permet que un text malformat, amb zeros inicials o fora del rang enter de PHP es transformi per conversió en un altre identificador fiscal/comercial. Nous casos al lector fake WEB.
- **Pendent de negoci:** `descomptes_grup.CURS/MES` admet valors generals i específics al model original. No hi ha precedència acordada ni prova de dades reals, i el lector UC-118/091 només filtra per `ID_PREU`. Hem publicat el diagnòstic de només lectura `web/database/diagnostics/uc118_uc091_group_scope_preflight_readonly.sql`; fins analitzar-lo, no declarar la tarifa per àmbit funcionalment validada ni seleccionar un fallback inventat.

**Prova executada en aquest tall:** `web/tests/uc118_group_locked_price_wiring_test.cjs` sobre blobs GitHub actuals amb adaptadors V8 de fitxer i d'asserccions: **152/152 comprovacions de contracte estructural PASS**. Prova de renderitzat HTML: **14/14 PASS** sobre fonts del mateix treball. **NO són proves de Node CLI natiu ni de PHP.** S'han ampliat els runners PHP (prova HMAC d'entrada interna, signatura no retinguda, límit 2.000 i overflow d'ID_PREU), però encara **NO s'han executat amb PHP** en un checkout complet. Per fer-ho de forma reproduïble s'ha afegit `node scripts/uc118-uc091-native-gate.cjs`, que executa lint, tests PHP purs i contractes Node quan el repositori complet és al runtime. Aquest script tampoc no s'ha executat aquí; no es declara cap PASS natiu.

**Continua NO-GO:** migració quote/índex i permisos, configuració real `UC091_GROUP_QUOTE_HMAC_SECRET`, PHP CLI/Node natius, WEB-DEV/MySQL8 concurrent amb phantoms i editors de tarifa, HTTP amb sessió/CSRF, SMTP ambigu, custòdia i saldos SIF, receptor fiscal i `DS_ORDER` amb els fronts #1099/#976. Sense merge a main, sense DDL, FTP, flags, cobraments o desplegament.


## Enduriment addicional — 27/10/2026 (UC-118/091, #1328)

S'ha reforçat el traspàs de les inscripcions efectivament inserides cap al journal UC-091: `Uc118Uc091GroupHandoff::stageBeforeCommit` rebutja **identificadors de matrícula repetits** abans d'invocar cap consulta o escriptor del journal. La seqüència continua exigint IDs en forma de llista i recompte entre 3 i 2.000; el guard intern de UC-091 comprova després els IDs contra les files bloquejades, la tarifa, `IDPAG` i `PAYLOAD_SHA256`. S'ha afegit un cas de regressió al runner PHP `web/tests/uc118_uc091_handoff_pure.php`.

**Evidència del torn:** 5/5 comprovacions estructurals sobre blobs GitHub (unicitat pre-DB, cas de test, ordre abans del COMMIT, verificació POST abans de l'alta i absència de secret HMAC serialitzat). **No és execució del runner PHP ni prova MySQL.** Es conserva el NO-GO de la migració, concurrència, proves natives i decisió de precedència `descomptes_grup.CURS/MES`. Sense merge, DDL, FTP ni desplegament.


## Reconciliació efectiva amb UC-087 de main (27/10/2026) — tall nou, encara DRAFT/NO-GO

**Codi preservat selectivament, sense fusionar main:** font de la UC-087 integrada a `main@1232ce6906fa06949d88aa495093e66599af4a8a`, incloent `Uc087StudentDocument`, `Uc087GroupStudentDocument`, `Uc087LegacyStudentAccount`, `Uc087EnrollmentSchemaGuard`, les versions tipades `Uc107MysqliEnrollmentMutexStore`, `Uc107EnrollmentMutex`, `Uc107EnrollmentReceipt`, les pantalles de document acadèmic i el lector de confirmació de grup. No s'ha copiat un directori original ni creat un segon writer.

### Canvis coordinats

1. **Alta participant:** `DescompteGrup::afegirDadesAlumne` reté el guard de grup ja COMMITTED, límit actual 500 (real UC107), deduplicació del document normalitzat i invalidació immediata de la proposta UC118; a continuació normalitza `tipus_document`, `pais_emissor_document`, document, i desa les posicions 11/12 sense desplaçar les 11 històriques. El POST `afegirAlumne_desompteGrup.php` exigeix els dos camps nous i conserva POST+CSRF.
2. **Idempotència i preflight:** el lector `groupEnrollmentCommittedToken` s'ha reconciliat amb `main`: `LIMIT 2`, `store_result`, `num_rows`, EOF exacte i `errno`, amb hash antic només en recuperació d'una fila ja confirmada. Les altes **noves** exigeixen `Uc087GroupStudentDocument::map`, migració documental i estructura `USUARI INT` compatible, i càlcul del valor acadèmic sense truncaments abans d'IDPAG o correus. `Uc107MysqliEnrollmentMutexStore` rep el mapa de documents per acreditar col·lisions de tipus/país sota el lock preexistent.
3. **INSERT transaccional:** les inscripcions guarden `TIPUS_DOCUMENT` i `PAIS_EMISSOR_DOCUMENT`, `USUARI` verificat i `DATA_INSC=CURRENT_TIMESTAMP` sense alterar la transacció WEB ni l'estadi de la quota UC091. Contracte font: **27 placeholders = 27 tipus mysqli = 27 variables**. Els IDs físics realment inserits arriben al journal comercial abans d'un únic COMMIT.
4. **Navegador i recuperació:** el JS prové de la versió segura UC087 (single-flight, validació acadèmica, marcador numèric de sessió, prohibició de repetir un POST de participant amb ACK desconegut). S'hi incorpora la casella i els tokens UC118/UC091 només del GET previ. El token de confirmació d'inscripció es lliura a PAY per `POST confirmationToken`, amb ruta `sif/config/pay-web-routes.php` reconciliada; mai com a URL llegat o token fiscal improvisat.
5. **Inventari WEB/PAY candidat:** `sif/config/pay-domain-deployment.json` declara 137 `webFiles` i 693 `webRuntimeFiles`, únics. `sif/config/pay-web-dependencies.json` inclou els nous lectors i els components UC087. Es conserva el manifest **només a la branca DRAFT**, no equival a cap paquet FTP o runtime verificat.

### Proves i evidència reals d'aquest treball

- Contracte de font UC118 amb adaptadors de fitxers V8: **175/175 PASS**.
- Contracte de canal WEB / ruta PAY amb adaptadors V8: **47/47 PASS**.
- Contracte de presentació HTML amb adaptadors V8: **14/14 PASS**.
- Nou contracte integrat UC118/UC087/UC091, codi exacte de la branca amb adaptadors V8: **53/53 PASS**; guardat a `web/tests/uc118_uc087_integrated_contract_test.cjs`.
- Les quantitats anteriors són **comprovacions estructurals V8, NO Node CLI, ni PHP natiu o E2E**. El runner `scripts/uc118-uc091-native-gate.cjs` inclou aquests contractes, lint PHP, proves acadèmiques i fake-`mysqli`, i ha superat només l'anàlisi de sintaxi V8 del propi script. **El conjunt natiu encara no s'ha executat contra el checkout complet**.
- La prova PHP pura de l'àmbit de tarifes UC118, amb fitxers de procedència exacta, sí que va donar **20/20 PASS PHP8.4.24**, de manera estrictament aïllada; no valida els canvis posteriors del monòlit, MySQL ni PAY.

**NO-GO persistent:** aquesta PR continua divergida del `main` actual i no s'ha fet merge d'altres deltes recents. El preflight WEB MySQL8 `descomptes_grup.CURS/MES` encara necessita dades reals i protocol d'editors per a phantoms; la precedència general/específica no s'inventa. Pendent migració i permisos quote UC091, secret HMAC d'entorn, proves natives PHP/Node en checkout complet, HTTP/CSRF, SMTP incert, PAY/SIF/UC016, receptor fiscal, DS_ORDER. Sense DDL, FTP, desplegament o activacions.


## Tall de continuació 27/10/2026 — recuperació explícita després de resposta incerta (sense re-INSERT)

**Problemàtica resolta a la candidata:** una alta WEB pot haver arribat a COMMIT amb la resposta HTTP perduda; si l'HMAC de l'oferta caduca, el POST normal és rebutjat abans que el model comprovi la fila confirmada. Tornar a enviar l'alta o el correu és incorrecte. La resposta no demostra que el COMMIT s'hagi produït, de manera que tampoc no es pot assumir un rollback.

**Nou recorregut només de lectura:**
1. El primer POST de matrícula **no canvia** el contracte: GET previ, CSRF, confirmació explícita UC118, HMAC UC091, tarifa vigent, IDPAG i transacció InnoDB amb stage de quota.
2. Davant **HTTP incert** (inclou timeout/503) o **409 amb possible intent anterior**, la WEB mostra la possibilitat de **«Comprovar l'alta registrada»**. Aquest botó no torna a executar `enviarDades()`.
3. Únicament quan l'usuari prem el botó s'envia un segon POST amb `recuperar_confirmada=1` al controlador existent, amb el mateix **CSRF de sessió** i els valors de comentaris, mailing i modalitat capturats en el primer intent.
4. El controlador valida POST/CSRF/serialització del grup i crida `DescompteGrup::consultarInscripcioConfirmada` **abans** de les proves de tarifes GET/POST, perquè una oferta caducada no bloquegi llegir un COMMIT antic. El mètode NO crea cap oferta, no reserva IDPAG, no envia correus, no crea matrícules i no toca el SIF.
5. La consulta deriva la **mateixa empremta idempotent de l'alta** a través de `groupEnrollmentPayloadHashes`, compartida amb el writer original: hash llegat dels mateixos camps i hash actual amb `uc118_quoted_price_id`. Les normalitzacions es fan sobre clons de `Text`, sense mutar silenciosament l'objecte de sessió. `groupEnrollmentCommittedToken` només retorna el bearer ORIGINAL si troba una fila única confirmada amb `REQUEST_KEY` i un dels hashes exactes; rebutja incoherències, lectures truncades i files duplicades.
6. Amb alta confirmada: el servidor retorna el token original i la WEB continua cap a `descompte-curs-grup/confirmacio/` mitjançant **POST**, on PAY verifica el bearer contra el journal. Sense prova de COMMIT: HTTP **202 `PENDENT_REVISIO`**, amb avís de no repetir cap alta ni SMTP i derivació a Secretaria. Si la BD no està disponible o retorna un estat inconsistent: **503 de revisió**, sense accions econòmiques ni reintent.
7. Els errors de document acadèmic **422** i les sessions no autoritzades **403** es mostren diferenciats. No s'utilitzen GET de mutació ni URL amb bearer llegat. Nova versió d'asset `uc118-uc091-uc087-recovery-20261027` per evitar que el navegador reutilitzi un JS antic.

### Proves d'aquest tall i límit de l'evidència

- 186/186 comprovacions estructurals del contracte UC118 i 60/60 del contracte integrat UC087/118/091; 47/47 del canal WEB i 14/14 del resum HTML: **307/307 PASS en V8 amb adaptadors de fitxers de només lectura**, no pas Node CLI/E2E.
- Parse V8 del JS complet actual: PASS (no se n'ha executat cap callback en navegador real).
- Codi PHP de `groupEnrollmentPayloadHashes` i `consultarInscripcioConfirmada` extret **byte a byte del blob GitHub**: sintaxi `php -l` sense errors; **8/8 comprovacions PHP 8.4.24** amb col·laboradors sintètics (hash original, hash nou, missatge diferent, fila absent, recuperació exacta, connexió tancada, clau invàlida). **NO és PHP-lint del monòlit complet ni MySQL real.**
- Runner versionat `web/tests/uc118_group_readonly_recovery_pure.php` amb fake de lectura estricta i escenaris de replays confirmats/duplicats; també incorporat a `scripts/uc118-uc091-native-gate.cjs`. **Aquest runner contra el checkout complet encara NO s'ha executat**.

### Acceptació WEB-DEV obligatòria abans de considerar GO

1. Inscripció nova de 3 persones: GET→POST vàlids, una sola `group_enrollment_attempts`, un IDPAG, exactament 3 `inscripcions`, un `uc091_group_quote_snapshot`, un sol COMMIT.
2. Resposta perduda **després de COMMIT**: el botó de consulta retorna el bearer original i PAY mostra la confirmació; cap segon INSERT/SMTP/reserva.
3. Resposta perduda **després de SMTP, abans de COMMIT**, incloent rollback: consulta retorna 202/revisió; cap reintent automàtic, ni tampoc s'afirma que no hi va haver efectes.
4. HMAC GET expirat i alta ja confirmada: POST normal pot retornar 409, però la consulta explícita permet recuperar només la fila antiga.
5. Mateixa `REQUEST_KEY` amb participants, modalitat, comentaris, mailing o ID_PREU diferent: mai retorna el bearer d'altres dades; 503/revisió davant evidència inconsistent.
6. Dues connexions MySQL 8, fila única/duplicat del journal, EOF false, locks de tarifa CURS/MES, indexació i protocol dels editors: comprovats amb dades WEB-DEV i registre d'errors sense PII.
7. Confirmació PAY/SIF i receptor fiscal UC016/088, sense enviar cap càrrec real, abans de DS_ORDER.

**Estat:** CODI CANDIDAT IMPLEMENTAT, **DRAFT / NO-GO**. Sense merge a main, migracions, secret real, FTP, SMTP real, Redsys ni AEAT.


## Tall 27/10/2026 — eliminat SMTP irreversible anterior al COMMIT

**Aquesta secció preval sobre les descripcions històriques anteriors de «SMTP intern pre-INSERT».** La versió revisada de `web/DescompteGrup.php` no construeix **cap** `MailSMTPComvive` abans del `$connexio->commitTransaction()` que conserva conjuntament el `group_enrollment_attempts`, totes les `inscripcions`, els rebuts UC107 i la quota UC091 congelada. En una fallada de tarifes/locks, d'UC091, d'INSERT o de COMMIT, **no s'ha enviat cap correu d'aquest recorregut**, encara que l'IDPAG o un rebut preparatori puguin requerir revisió.

S'han traslladat els **10 punts de construcció SMTP** al `try` de notificacions posterior al COMMIT **sense canviar els destinataris ni les plantilles originals**. Aquest número designa punts de codi, **NO deu correus fixos**: quatre punts s'executen en bucles de participants i el flux pot arribar a **6 + 4 × participants** missatges. Cada constructor té immediatament abans una crida `groupAssertCommittedBeforeSmtp()`, que rebutja l'enviament si `groupEnrollmentCommitted !== true`, i immediatament després `groupRequireSmtpAccepted()`. El journal queda `SMTP_ACCEPTED` només després que tots els missatges s'hagin acceptat. Qualsevol fallada/timeout posterior al COMMIT marca `REVIEW_REQUIRED` quan sigui possible, conserva el bearer ja emès i **no repeteix la matrícula ni els missatges**.

**Limitació operativa real:** aquest enviament continua sent síncron; a 3 alumnes pot haver-hi 18 missatges i al límit tècnic UC107 de 500, 2.006. Aquesta càrrega de SMTP no s'ha validat i pot provocar timeouts. Cal decidir un outbox notificacional idempotent o una política explícita de volum abans d'obrir grups grans, sense alterar unilateralment el límit acadèmic de 500. El retorn de recuperació read-only UC118 ajuda a consultar un COMMIT si es perd la resposta, però **no** transforma SMTP en una cua.

**Evidència contrastada d'aquest tall:** 192/192 comprovacions estructurals del contracte UC118, 64/64 conjunt UC087/091, 47/47 canal WEB, 14/14 HTML i 18/18 específiques SMTP postcommit: **335/335 estructurals** sobre blobs GitHub de la branca, executades en V8 amb fitxers read-only (no Node CLI). **PHP 8.4.24:** `php -l` sobre el fragment exacte del guard `groupAssertCommittedBeforeSmtp` extret del blob GitHub, i 3/3 comprovacions d'estat amb classe mínima inert: PASS, **no** `php -l` del monòlit. El runner natiu `web/tests/uc118_group_smtp_guard_pure.php` està versionat i incorporat al `node scripts/uc118-uc091-native-gate.cjs`, però no s'ha executat sobre el checkout complet.

**GitHub Actions:** es va executar el workflow nou `uc118-uc091-web-offline.yml` sobre `657ca5a3f6d7b77b256129aa9fa3c34c829be176`; run `40444618672` = `failure` **amb zero passos publicats** i logs no disponibles (`BlobNotFound`). Aquest resultat no permet diagnosticar un test de codi ni afirmar PHP lint complet. El workflow s'ha restringit a `workflow_dispatch` (sense arrencada automàtica) per evitar repeticions de CI fallida; el CLI del gate continua disponible.

**Estat DRAFT / NO-GO:** continua pendent executar el PHP lint i les proves natives sobre el monòlit i les dependències reals, comprovar MySQL8 concurrent, la política de trams `CURS/MES`, migració i HMAC UC091, HTTP/CSRF, idempotència i custòdia fiscal WEB/PAY/SIF. `main` observat: `85f5205795b3e4051810d6a3d2fc499ae1733cfb`; cap merge, DDL, FTP, SMTP real, Redsys, AEAT ni desplegament en aquest torn.


### Guard addicional de lock abans del ventilador SMTP — 27/10/2026

El contracte del codi `Uc107EnrollmentBatchScope::confirmPersisted` executa `assertOwned()` i a continuació `release()` dels locks acadèmics després del COMMIT. El writer UC118 invoca `confirmPersisted($uc107LastGroupId)` **abans** del primer constructor SMTP postcommit. Per tant els 6 + 4×N missatges no mantenen els locks UC107 mentre s'envien. El test de font `web/tests/uc118_group_postcommit_smtp_contract.cjs` verifica aquests dos requisits addicionals (18/18 comprovacions estructurals). Aquest contracte és de codi, **no** una prova de concurrència amb MySQL 8.

La porta PHP `groupAssertCommittedBeforeSmtp()` és ara part del runtime i precedeix els 10 punts d'enviament; la seva prova nativa sobre excerpt inert (3/3) s'ha registrat separadament de la prova del monòlit complet. **Resta NO-GO fins a validar la transacció i les notificacions de DEV.**


## Continuació 27/10/2026 — lectura mysqli estricta per a UC118/091

La revalidació de tarifa i la custòdia comercial no poden considerar `mysqli_stmt::fetch() === false` com una terminació de files. Aquesta condició indica un **error de lectura**, encara que `errno` no contingui un codi. A la candidata s'han reforçat tres nivells:

- `Uc091GroupTierQuoteJournal`: comprovació explícita d'una sola fila vàlida i EOF net de `performance_schema`, de `group_enrollment_attempts` i de la revisió UC091; les consultes singulars duen `LIMIT 2 FOR UPDATE` per detectar ambigüitat. El bloqueig de participants només accepta files amb `fetch() === true`, acaba amb `fetch() === null` i `errno === 0`, i limita el recorregut WEB/UC107 a 500.
- `Uc091GroupTierQuoteReader`: el rellotge de servidor, l'estat transaccional, l'edició publicada i tots els trams `CURS/MES` han de retornar lectures **completes i sense errors**. No es pot calcular cap `rule_hash` immutable sobre una lectura parcial.
- `Uc118GroupCurrentPriceGuard`: la lectura del curs, preu base i tram vigent sota el lock de COMMIT només pot retornar si el final és `null` i `errno = 0`. Un `false` amb errno=0 es rebutja per seguretat.

S'han corregit les fixtures fake-`mysqli` antigues que simulaven erròniament EOF amb `false` i pressupostaven l'esquema antic del curs (sense `HORES`) o tram (sense `CURS/MES`). Els dos tests extensos de custòdia UC091 també creen ara el `rule_hash` comercial amb `course=G01`, `edition=10` i `hours=30`, tal com fa el lector real. Nova regressió `web/tests/uc091_group_journal_strict_fetch_fake_mysqli_no_db.php`: files absents, duplicades, incorrectes, `fetch` false amb errno 0 i 2013, `null` amb error, error de `bind_result`, membres incomplets i quantitats diferents. El native gate ja inclou **tres tests de journal amb `php -n`** i el nou contracte Node.

**Validació feta:** 376/376 assercions estructurals V8 en sis contractes independents, sobre SHA exactes dels blobs de la branca; parse V8 del script de gate, PASS. **NO s'han executat aquests nous tests PHP en un checkout natiu**, ni s'ha validat MySQL8. L'evidència amb SHA, tipus de test i pendents es troba a `documentacio/05-proves-i-evidencies/UC-118/2026-10-27-strict-mysqli-read-proof.json`. La CI remota segueix sense capacitat de reportar passos; no s'infereix cap PASS natiu.

**Estat:** DRAFT, **NO-GO** per a DEV fins al gate PHP/Node natiu, migració HMAC/UC091, prova MySQL amb concurrència, reconciliació final de main i proves HTTP/SMTP/PAY/SIF. Sense merge, DDL, FTP, activació, SMTP real o cobraments.


## Continuació 27/10/2026 — preflight de motors amb EOF estricte (UC-118/091)

**IMPLEMENTAT ÚNICAMENT A LA BRANCA DRAFT #1328; NO-GO.** L'escriptor `web/DescompteGrup.php` ha deixat d'acceptar implícitament una lectura parcial d'`information_schema.TABLES`: `Uc118GroupStorageEngineGuard::assertReady` exigeix **les vuit taules previstes**, exactament una fila per taula, motor InnoDB i `fetch_assoc() === null` al final net. `false`, inclòs quan no hi ha errno informat, una excepció SQL, una taula desconeguda, duplicada o no InnoDB rebutgen la inscripció abans de la reserva d'IDPAG i abans de qualsevol SMTP; el resultat mysqli s'allibera també en error. És un enduriment del contracte de transaccionalitat existent, no una nova política de dades, trams o fiscalitat.

- **Nou runtime WEB:** `web/inc/Uc118GroupStorageEngineGuard.php`; invocat per `web/DescompteGrup.php` abans de `SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ`.
- **Prova aïllada:** `web/tests/uc118_group_storage_engine_fake_mysqli_no_db.php` amb `php -n`, quinze escenaris que no consulten cap BD, no creen inscripcions i no envien correus. **PHP 8.4.24 local:** lint del nou runtime i del test **PASS**, `15/15 PASS` del fake.
- **Regressió del gate UC-091:** `web/tests/uc091_group_journal_strict_fetch_fake_mysqli_no_db.php` comprova ara `extension_loaded('mysqli')` en lloc de `class_exists('mysqli', false)`; PHP declara les classes sintètiques del fitxer abans d'executar el guard, de manera que la comprovació antiga era un fals positiu. Resta pendent executar aquest runner amb tot el checkout.
- **Inventaris:** `sif/config/pay-domain-deployment.json` incorpora la dependència WEB: **137 webFiles / 694 webRuntimeFiles, 0 duplicats**. `scripts/uc118-uc091-native-gate.cjs` incorpora lint, fake `php -n` i comprovació del manifest. `pay-web-dependencies.json` no es modifica perquè és el conjunt específic de fitxers transferits a PAY, i aquest preflight s'executa a WEB.

**Evidència i límits:** codi, test i manifest publicats a la candidata #1328; la prova aïllada s'ha executat localment, **NO** el runner natiu complet del repositori ni MySQL8 de dues connexions, ni HTTP/CSRF, SMTP postcommit, HMAC/migració UC-091, edicions/trams CURS/MES, PAY/SIF o concurrència d'editors de tarifa. Cap fusió amb `main`, DDL, FTP, activació de flags, Redsys, AEAT, correu real o desplegament.


## Continuació UC-118 · 27/10/2026 — single-flight de navegació i lectura única de l'edició

**Implementació publicada només a la candidata DRAFT #1328; NO integrada a `main`.** Es resolen dos defectes concrets de l'alta WEB que el nou preflight havia deixat al descobert, sense alterar pagaments, fiscalitat, notificacions ni polítiques de trams.

1. **Browser / doble POST:** `web/js1619773569/mostrarDescompteGrup.min.js` protegeix `enviarDades()` amb `grupAltaEstat`: `IDLE → SENDING` desactiva la confirmació abans de `$.ajax`. Un segon clic no genera cap nova petició. Un `200` no verificable, un timeout, un `503` o qualsevol resultat desconegut queden `OUTCOME_UNKNOWN` i **no poden reiniciar l'alta en aquesta pestanya**; únicament segueix disponible la consulta read-only `recuperar_confirmada=1` o Secretaria. Els rebutjos HTTP pre-efecte `403/405/409/422` exigeixen un nou GET de resum **completat amb èxit** per tornar a `IDLE`. Un GET mentre el POST és en curs no permet un reintent. La comprovació de dades de mailing incompletes també tanca el modal de càrrega sense emetre cap POST. Es manté la idempotència durable per `REQUEST_KEY` al servidor: el bloqueig del navegador **no la substitueix**.
2. **Dades acadèmiques únicament autoritatives en el writer:** s'han eliminat les **dues** consultes legacy `SELECT DATAI, DATAF, HORES, DATA_RESOL ...` sense comprovació de `fetch()` a `web/DescompteGrup.php`. El nou `web/inc/Uc118GroupEditionDetailsReader.php` llegeix **una única fila** publicada/no tancada amb `CURS/ANY/MES/ID_PREU` exactes, `LIMIT 2`, validació de dates/hores i final `fetch() === null` amb `errno=0`. Qualsevol fila absent, duplicada, corrupta o truncada falla abans de reservar IDPAG. Les dades retornades es reutilitzen en totes dues plantilles de confirmació, evitant una segona lectura potencialment divergent després de reservar IDPAG. Aquest control **no substitueix** la revalidació final de tarifes amb locks ni prova que les dates no hagin canviat des del GET original.
3. **Gate natiu coherent amb el refactor:** `web/tests/uc118_group_locked_price_wiring_test.cjs` comprova ara `Uc118GroupStorageEngineGuard` i la lectura d'edició única, no el SQL inline eliminat. Nou test `web/tests/uc118_group_submission_singleflight_contract.cjs` amb VM de Node sobre el cos del handler REAL (doble clic, timeout, 409, HTTP 200 invàlid, mailing incomplet), incorporat al gate; **pendent d'executar en checkout complet**.

**Proves nadiues parcials realment executades en entorn local amb PHP 8.4.24 i fitxers contrastats byte a byte:** `php -l` del nou reader i test: PASS; `php -n web/tests/uc118_group_edition_details_fake_mysqli_no_db.php`: **22/22 PASS**. Blob Git exactament igual al fitxer local provat: reader `a1fb47254a202b6bfcff1491df8dd88350ff13f7` i test `a6e94faf70f5ca7b40da944626e4954c1ea4e9ea`. Revisió estructural de cablejat JS/runner: **10/10 comprovacions** amb els blobs GitHub vigents (NO execució Node nativa). **NO** s'han executat `php -l web/DescompteGrup.php`, la suite completa, l'HTTP real, el navegador, MySQL8, SMTP o PAY/SIF.

**Manifest:** `sif/config/pay-domain-deployment.json`: **137 webFiles / 695 webRuntimeFiles, zero duplicats**. El gate `node scripts/uc118-uc091-native-gate.cjs` inclou el lector, el fake PHP i la prova JS; no s'ha executat íntegrament.

**Límits actuals:** cal revisar la dependència UC-091 #1291 que segueix avançant, la divergència amb `main`, configurar secret HMAC/migració i execució amb MySQL8 concurrent, revisar polítiques i dades de `CURS/MES`, provar SMTP/outbox i E2E WEB-DEV→PAY-DEV→SIF abans de qualsevol merge/desplegament. **No s'ha fet DDL, FTP, merge, SMTP real, Redsys, AEAT o activació.**


## Continuació 27/10/2026 — pare UC-091 sincronitzat i revisió acadèmica sota lock

**Integració només entre branques, mai a `main`:** #1328/`integration/uc118-uc091-web-handoff-20261026` incorpora el HEAD de #1291 `ed5072f746a34da114eddc54e16125c86159deb3` mitjançant commit de dos pares `9fd3cb618ea02dea3cd75c082fa6c473f3d40392`. Els 12 commits incrementals afectaven nou fitxers de documentació/lectors/tests SIF d'UC-091, **cap no coincidia amb els canvis propis d'UC-118**. Després, la comparació de #1291 amb #1328 és `behind=0`; el blob del writer WEB després d'aquesta sincronització continuava exactament `ec11ceda547c4b11d4d40989f66a6a1e007a428d`. Les PR #1287, #1291 i `main` no s'han modificat. L'actualització de base de la PR no converteix aquesta implementació en part de `main`.

**Nou risc resolt per codi:** una edició podia canviar `curs.DATAI`, `DATAF`, `HORES` o `DATA_RESOL` entre la lectura anterior a la reserva d'IDPAG i el COMMIT, tot mantenint l'ID de tarifa i el preu. El recheck de tarifa UC118 per si mateix no comparava tots aquests camps; els correus post-COMMIT podien contenir dades d'una edició ja modificada. S'aplica la regla tècnica existent de no validar una proposta obsoleta:
- `Uc118GroupEditionDetailsReader::read(..., bool $lockRow=false)` permet la consulta inicial normal i la relectura amb `FOR SHARE` en la transacció existent. Continua exigint `LIMIT 2`, edició publicada/no tancada, curs/any/MES/ID_PREU exactes i EOF mysqli net.
- `DescompteGrup::enviarDades` guarda les quatre dades de la lectura pre-IDPAG, i dins `beginTransaction` torna a llegir-les després que `Uc118GroupCurrentPriceGuard::loadCurrent(..., true)` hagi bloquejat la fila del curs. `assertUnchanged` rebutja qualsevol diferència **abans d'inserir `group_enrollment_attempts` i `uc091_group_quote_snapshot`**; el catcher ja existent marca revisió/rollback i cap SMTP precommit. Així el canvi té una lectura inicial i una **revalidació sota lock**; no són dues consultes legacy independents.
- Prova `web/tests/uc118_group_edition_details_fake_mysqli_no_db.php` ampliada amb `FOR SHARE`, comparació sense canvis, dates canviades, hores, resolució, truncament, ordre de claus i tipus invàlids. `web/tests/uc118_group_locked_price_wiring_test.cjs` comprova l'ordre exacte de les dues consultes i el veto abans del registre transaccional.

**Verificació local limitada però nativa:** PHP 8.4.24 `php -l` del lector i test PASS, `php -n web/tests/uc118_group_edition_details_fake_mysqli_no_db.php` **31/31 PASS**, amb fonts locals que coincideixen byte per byte amb els blobs GitHub: lector `43e6332bb033171b53eea8df78e34c7d29776e43`, test `e9304fc8aef6a941bb89c2eede7b98eaba75b753`. No hi ha prova MySQL real, ni gate Node/monòlit complet sobre un checkout del repositori. Les consultes i el guard no fan DDL, reserves, SMTP ni efectes fiscals.

**Continua NO-GO:** `main` és divergent, pendent de reconciliació selectiva; falta l'execució del gate natiu complet, MySQL8 RR amb dues connexions/editor de tarifes i phantoms, diagnòstic i precedència de `descomptes_grup.CURS/MES`, secret/migració UC-091, HTTP/CSRF/recuperació, SMTP/outbox i E2E WEB→PAY→SIF. El bloqueig de l'edició no decideix la política comercial ni qualifica receptors fiscals. Cap fusió a `main`, DDL, FTP, flags, correu real, Redsys o AEAT.


## Continuació 27/10/2026 — SMTP i token de confirmació validats abans d'IDPAG

**Codi implementat només a PR DRAFT #1328, mai a `main` ni al hosting.** Dues lectures residuals insegures de credencials SMTP i la generació no comprovada del token legacy podien fallar quan ja s'havia consumit una reserva d'IDPAG o després del COMMIT. Es manté el mateix contracte de correus, destinatari fiscal, idempotència UC107 i identificador de confirmació V1.

- `web/inc/Uc118GroupConfirmationKeyReader.php`, ja publicat al HEAD anterior, obliga a llegir **una sola** clau `keyEncriptar` activa, amb `LIMIT 2` i final `fetch()===null`; el writer ho fa **abans de claim UC107 i IDPAG**. Aquest tall l'ha incorporat al gate i al manifest WEB, sense duplicar el codi d'altres fronts.
- `web/inc/Uc118GroupSmtpCredentialsReader.php`: llegeix en **un sol SELECT**, `LIMIT 3`, els dos tipus originals `autentificacioInscripcioCopiaInscripcions` i `autentificacioInscripcio`. Rebutja configuració absent, duplicada, incompleta o lectura SQL parcial, inclòs `fetch()===false` amb `errno=0`. Preserva exactament la posició dels tres camps ja consumits pel writer. `web/DescompteGrup.php` substitueix el prepared statement llegat reexecutat i elimina el SELECT addicional **després de COMMIT**; els deu constructors SMTP continuen únicament després del COMMIT, amb `SMTP_ACCEPTED` o `REVIEW_REQUIRED`.
- `web/inc/Uc118GroupLegacyConfirmationEncoder.php`: verifica OpenSSL i prepara un IV aleatori criptogràfic de 16 bytes **abans de claim/IDPAG**. Després de reservar el mateix IDPAG, `issue()` comprova el ciphertext i crea el bearer V1 en el format original `base64(IV || HMAC-SHA256(ciphertext) || AES-128-CBC(ciphertext))`. No crea `gp2`, no canvia el secret d'entorn, ni el journal, ni la ruta de PAY. Un error criptogràfic rebutja explícitament la creació d'un token aparentment vàlid.
- `scripts/uc118-uc091-native-gate.cjs` incorpora el lint PHP i els executors nous, i `web/tests/uc118_group_locked_price_wiring_test.cjs` comprova l'ordre estricte: credencials → clau → IV → UC107/IDPAG → token V1 → registre/COMMIT → SMTP. **No acredita l'execució del gate complet**.
- Manifest WEB: **137 `webFiles` / 698 `webRuntimeFiles`, zero duplicats**; el canvi correspon només al canal WEB.

**Proves nadiues PHP locals en aïllament:** `php -n` dels fakes de clau, edició i SMTP, i `php` del generador del token: **16 + 31 + 24 + 25 = 96/96 PASS**, sense BD real ni correus. `php -l` dels helpers/tests nous: PASS. Els SHA dels PHP i dels tests provats coincideixen exactament amb GitHub. Revisió estructural complementària del wiring actual **12/12**, sense executar Node natiu ni el monòlit PHP complet. Les proves del token verifiquen decodificació, HMAC, AES i compatibilitat byte per byte amb el format preexistent, sobre claus i IDs exclusivament sintètics.

**NO-GO explícit:** falta `php -l web/DescompteGrup.php`, gate Node/PHP complet, MySQL8 amb concurrència real, diagnòstic de trams `CURS/MES`, secret HMAC i DDL UC091, prova HTTP/CSRF, recuperació després de timeout, volum i outbox SMTP, connexió WEB-DEV→PAY-DEV→SIF, validació fiscal i reconciliació amb `main`. No hi ha DDL aplicat, FTP, flags activats, SMTP real, Redsys, AEAT, fusió ni desplegament.

## Continuació 27/10/2026 — immutabilitat acadèmica des del GET visible fins al POST i el COMMIT

**Implementat exclusivament en la branca filla** `fix/uc118-academic-get-post-freeze-20261027`, derivada de la candidata DRAFT #1328 (`f0ba8553ef9b04aa413ec2e88d067c4d4bbb9248`). **No és a `main`, no s'ha fusionat ni desplegat.**

### Forat corregit
La candidata prèvia llegia `curs.DATAI`, `DATAF`, `HORES` i `DATA_RESOL` dues vegades al POST (abans d'IDPAG i, amb locks, abans del COMMIT), però **no les vinculava al GET anterior**. Un editor podia modificar durada, resolució o dates sense tocar `ID_PREU` o import; les revalidacions del POST comparaven una versió ja modificada amb ella mateixa. **També es mostrava la cadena `dates` arribada del navegador**, potencialment diferent de les dates reals de la fila `curs`. Les dues discontinuïtats queden corregides sense reescriure el hash històric d'idempotència.

### Contracte de codi aplicat
- `Uc118GroupPresentedQuoteGate::fingerprint` vincula el SHA comercial existent, tipus `grup/centre-escolar` i les quatre dades acadèmiques validades amb un hash SHA-256 canònic, sense dades personals ni secrets. Manté el bearer aleatori i la prova de sessió GET→POST de 900 segons.
- `ajax/mostrar_resum_dades_descompte_grup.php` obté l'edició autoritativa WEB amb `Uc118GroupEditionDetailsReader`, substitueix **el text visible `Dates` originat a `$_GET`** per `Inici/Final/Durada/Resolució` exactes de WEB i només després presenta el bearer. `Uc118GroupSummaryHtml::withAuthoritativeAcademicDates` falla si falta o es duplica el marcador HTML legacy, i escapa tot el contingut. L'oferta acceptada és la que l'usuari pot veure; cap IDPAG ni SMTP al GET.
- `ajax/enviaDades_DescompteGrup.php` comprova POST+CSRF, rellegeix les quatre dades i rebutja la confirmació anterior si han canviat, **fins i tot sense variació de preu**; només després verifica l'HMAC UC091 i entrega el bearer validat a l'escriptor.
- `DescompteGrup::enviarDades` torna a validar el bearer GET contra la seva lectura real anterior a l'IDPAG. Les crides internes amb un booleà/HMAC comercial no poden ometre el consentiment acadèmic. Continua la tercera comprovació sota bloqueig de `curs` abans del COMMIT; la recuperació read-only no exigeix nova oferta.
- No canvia la política de trams `CURS/MES`, imports, qualificació fiscal, pagaments ni el ventilador SMTP post-COMMIT.

### Evidència real, distingida de les comprovacions estàtiques

- **PHP 8.4.24 natiu:** `php -l` de **quatre** fitxers PHP aïllats PASS (4/4), `web/tests/uc118_group_presented_quote_gate_pure.php` **22/22 PASS** i `web/tests/uc118_group_summary_html_escaping_pure.php` **22/22 PASS** (**44/44 assercions**). Els quatre fitxers executats coincideixen byte a byte amb els blobs GitHub.
- **Comprovació estructural V8 sobre fonts GitHub:** **30/30 PASS**; inclou ordre lectura→HTML autoritatiu→bearer GET→POST→escriptor, verificació sota lock, absència SMTP abans COMMIT i presència dels dos runners PHP i el JS al gate.
- `web/tests/uc118_group_locked_price_wiring_test.cjs` ampliat; **no s'ha executat nativament amb Node** el runner sencer sobre un checkout complet.
- [Evidència JSON exacta](../../05-proves-i-evidencies/UC-118/2026-10-27-academic-get-post-immutability.json).

**PENDENT / NO-GO:** PHP lint de monòlit i controladors, gate natiu complet PHP/Node, MySQL8 amb dues sessions/editor, preflight HMAC/migració UC091 i trams `descomptes_grup.CURS/MES`, HTTP/CSRF i concurrència/recovery, proves de volum SMTP/outbox i WEB-DEV→PAY-DEV→SIF; revalidar contra els nous HEAD de #1328 i `main`. **Cap fusió, DDL, FTP, flags, SMTP, Redsys, factura o desplegament.**

**Reconciliació sense promoció (27/10/2026):** la branca filla #1365 s'ha sincronitzat amb el nou HEAD de #1328 `8ad37e6e294126876b9a737428d325653d5b95b7` mitjançant el commit de dos pares `baf48045a2e12630139f03b2e7e64cb54198cb00`. L'arbre preserva les noves comprovacions SMTP i el codificador de confirmació legacy del front paral·lel, i afegeix el guard acadèmic i el resum GET real sense sobreescriure'ls. La PR #1365 és **OPEN/DRAFT, mergeable**, però **cap PR s'ha fusionat** amb #1328 o `main`. Repetides 30/30 comprovacions V8 sobre els blobs reconciliats i 44/44 PHP purs sobre fitxers amb SHA inalterats; continua pendent el gate complet/DEV i el NO-GO operatiu.
