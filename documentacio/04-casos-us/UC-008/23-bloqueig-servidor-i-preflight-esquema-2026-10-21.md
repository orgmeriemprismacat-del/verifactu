# UC-008 — Bloqueig independent d'estat durable i recuperació local (21/10/2026)

**Estat:** correcció implementada i versionada dins #1176 OPEN/DRAFT. En aquesta passada no s'ha activat el protocol, creat cap taula, fet DDL/DML, merge o desplegament. La decisió del ledger continua **PENDENT**.

## Defecte reproduït

La versió anterior compartia un únic booleà mutationNeedsReview entre el registre local de sessionStorage i la reserva durable actor-bound del SIF. Si prepared_status indicava REVIEW_REQUIRED per un altre comandament pendent, la recuperació d'una ordre local anterior amb una fila journal exacta podia executar clearPendingOperation o reconcilePreviousSessionPending i posar mutationNeedsReview=false. Això desfeia la barrera visual del servidor; encara que la unicitat de BD hauria de rebutjar la nova preparació, no és admissible basar la protecció del panell només en aquest segon control.

**Exemple sintètic:** actor amb comanda antiga ASSIGN de la incidència 7, journal confirmat; reserva durable activa de la incidència 9 sense journal; resposta prepared_status = REVIEW_REQUIRED. La neteja de la primera ordre **no** pot autoritzar una nova mutació mentre la segona continuï pendent.

## Correcció aplicada, sense modificar el contracte de negoci aprovat

- sif/public/sif/incidencies/app.js introdueix durableServerBlocked independent del marcador local.
- Una fallada de prepared_status torna a bloquejar les mutacions abans de la consulta, encara que la lectura anterior fos READY.
- clearPendingOperation només neteja la seva identitat local, no allibera el bloqueig servidor. reconcilePreviousSessionPending exigeix les dues condicions per a permetre una ordre nova.
- Si el journal local es confirma mentre el servidor roman REVIEW_REQUIRED, la UI conserva un avís de revisió i no mostra èxit com a alliberament de la cua ni restableix el formulari de forma que amagui el pendent.
- No s'ha retocat el servei PHP d'incidències, els workers AEAT/Redsys/PDF ni el projector #819. La lògica de servidor continua tenint la seva pròpia barrera 409.

## Proves exactes d'aquesta passada

Amb els fitxers llegits del HEAD Git de #1176 i executats en V8 amb Node builtins i DOM/HTTP/Storage simulats:

| Runner | PASS | FAIL |
| --- | ---: | ---: |
| run-uc008-panel-mutations.cjs | 60 | 0 |
| run-uc008-pending-recovery.cjs | 39 | 0 |
| run-uc008-journal-receipt.cjs | 13 | 0 |
| run-uc008-previous-session-refresh.cjs | 11 | 0 |
| run-uc008-logout-contract.cjs | 9 | 0 |
| run-uc008-durable-browser-contract.cjs | 14 | 0 |
| **Total V8** | **146** | **0** |

Tres regressions dirigides noves comproven recuperació local simultània amb reserva de servidor REVIEW_REQUIRED, recuperació de marcador d'una sessió anterior amb bloqueig servidor i error de lectura després d'un READY anterior. El gate run-uc008-durable-source-contract.cjs comprova **29/29 PASS**, incloent que el preflight SQL conté exactament tres SELECT sense instruccions d'escriptura.

**PHP natiu revalidat sobre còpies byte-idèntiques de GitHub** amb PHP 8.4.24: IncidentCommandPreparation.php blob 575c734d0bbb21e665ebde132314c30ed19e4341, actions.php blob 2672779e25c49bc4aed2f11f4b9a3c47bd5958fe i runner de FakePDO blob b3839372d421e924e0fb2a5fa1b2a3eaca4262ac: 3 lint PASS; **14/14 PASS, exit 0** del runner amb PDO simulat. Aquesta comprovació revalida el PHP que no s'ha modificat durant la correcció del JS, però no és prova de MySQL real, concurrència o HTTP.

## Preflight de dades de només lectura publicat, NO EXECUTAT

sif/database/diagnostics/2026_10_21_uc008_durable_prepare_schema_readonly.sql consulta exclusivament information_schema.TABLES, information_schema.COLUMNS i information_schema.STATISTICS de les tres taules pertinents. No consulta registres, actors, claus ni imports. **No s'ha executat contra sif_dev, sif_pre o producció.** La nova taula proposada no s'ha creat i la seva existència i estructura no es pressuposen.

## Pendents que bloquegen la declaració de completitud

La DEC-UC008-DURABLE-PREPSUBMIT-PENDENT-2026-10-21 continua NO APROVADA. Cal acordar model de dades, migració autoritzada i provada sobre entorn aïllat, política de neteja manual de preparacions sense journal, durada de retenció, concurrència real de dues connexions MySQL/InnoDB, sessió/CSRF/roles, enllaços i menú PRE, dependència de notificacions #819 i E2E de recuperació. L'estratègia conservadora impedeix alliberament sense prova; no improvisar un autoritzador de retry.

**Estat de la branca:** codi corrector + regressions + diagnòstic de dades només de lectura IMPLEMENTATS A #1176; SIMULACIÓ i PHP offline PROVATS; ENTORN/BD/CI amb passos verificats NO ACREDITATS; DESPLEGAT NO. Sense merge ni activació.


## Addenda — tall de connexió DB realment verificat (21/10)

**SUPERADA PARCIALMENT** la descripció de PHP «inalterat / 14 PASS» d'aquest document i del dossier 22 en la part concreta d'enduriment de l'esquema. La versió actual de la integradora afegeix a IncidentCommandPreparation::prepare, assertPrepared i status una comprovació real **SELECT DATABASE()** sobre el PDO efectiu. Només permet l'esquema literal **sif_dev**, a més de la flag exacta i l'entorn DEV, de manera que SIF_ENV=development mal configurat cap a factures, sif_pre o un esquema buit falla amb 503 sense crear reserves ni consultar/completar-les. El missatge d'error no reflecteix el nom de la base.

**Nou SHA dels blobs publicats, contrastat amb fitxers locals byte-idèntics:**

- sif/src/Service/IncidentCommandPreparation.php: 3e2bd4cd8e3a136590a4e38018842e48f3bf9b6b.
- sif/tests/run-uc008-durable-prepare-no-db.php: 798629ad4bf186bc12c18d7830c9ba9965b5e4fb.
- sif/public/sif/incidencies/actions.php continua al blob 2672779e25c49bc4aed2f11f4b9a3c47bd5958fe.

**Proves PHP 8.4.24 reexecutades localment sobre les fonts exactes:** dos lint PASS; **19/19 PASS i exit 0**, incloent cinc negatives noves (DB efectiva factures, sif_pre, esquema buit, assertPrepared després de canvi a factures, opt-in desactivat). La prova utilitza FakePDO i substitueix SELECT DATABASE() per un doble de dades; **NO comprova la connexió PDO/MySQL real**, privileges, concurrència ni estat físic de sif_dev. El gate de font JS sobre la revisió actual: **32/32 PASS**, ara exigeix l'ús de SELECT DATABASE() als tres punts. El preflight de metadades segueix NO EXECUTAT.

El doble guard no substitueix l'aprovació de l'arquitectura, ni valida la generació de l'índex ACTIVE_ACTOR_HASH en MySQL 8, ni acredita desplegament. La flag continua OFF, la migració no existeix/aplica, i la DEC continua **PENDENT DE DECISIÓ**.


## Addenda — Sanitització d'errors SQL i límit de lectura bloquejada (21/10)

**Defecte verificat per inspecció:** JsonResponse::fromThrowable publica el text del Throwable com a error JSON. Quan faltés la taula, els camins prepare, prepared_status o assertPrepared podien propagar PDOException amb dades internes SQL/esquema. Es corregeix al controlador d'incidències amb dos blocs catch(PDOException) que retornen un SifException 503 genèric. No canvia la semàntica de validació ni els codis 403/409/422 del servei, ni el JsonResponse compartit.

**Limitació del SELECT bloquejant:** el status del ledger consulta com a màxim dues reserves amb LIMIT 2 FOR UPDATE, suficients per distingir 0, 1 o múltiples files actives de l'actor. Dues files continuen sent conflicte 409 i rollback. No equival a prova de locks MySQL real.

**Proves executades amb fonts byte-idèntiques a GitHub:**
- IncidentCommandPreparation.php blob **2b1dc83a5789e0ccc976fd68edb14ada1e384bf5** i runner run-uc008-durable-prepare-no-db.php blob **e50f7777c7b5cbb439aebb6756b5e75fcef01902**: dos lint PHP 8.4.24 **PASS**, runner de FakePDO **21 PASS / 0 FAIL**, exit 0. Nous escenaris de múltiples reserves actives artificials i d'error SQL durant status amb rollback.
- Les sis suites JS del panell executades amb V8 i dobles DOM/HTTP/Storage: **146 PASS / 0 FAIL** (60+39+13+11+9+14).
- Auditor estàtic run-uc008-durable-source-contract.cjs amb fonts exactes: **35 PASS / 0 FAIL** (inclou el control de PDOException/503 i LIMIT 2).
- **NO EXECUTAT:** endpoint HTTP real amb sessió, resposta JSON de PDOException de servidor amb fixtures, connexions MySQL/InnoDB, col·lacions i dues sessions concurrents, DDL o E2E PRE. La protecció de resposta PDO està comprovada estàticament, no funcionalment amb HTTP.

L'estat durable continua OFF/DEV i la decisió PREPSUBMIT encara no està aprovada. La taula no s'ha creat ni migrat. Cap merge, migració, flags, FTP, AEAT ni deploy.


## Addenda — Prova de payload de la recuperació encara incompleta

La revisió creuada de IncidentCommandPreparation.php (mètodes identity/journalMatches) i IncidentActionRepository.php (mètode append, PayloadIdempotencyValidator) demostra que els hashes actuals proven continguts **diferents**: el ledger conserva el SHA-256 del JSON original, mentre que el journal guarda el SHA-256 canònic d'una projecció servidor. El join només per actor, incident, tipus, clau byte-exacta, correlació i UUID_ACTION NO confirma semànticament totes les dades originals. **No interpretar el READY de la simulació FakePDO com a prova de payload complet**.

Criteri pendent de reconciliar amb #920 abans de GO: hash immutable o prova de procedència comuna, escrita en la mateixa transacció que l'acció journal/lifecycle, compatible amb dades històriques, i prova negativa de mateix ID/key/actor però cos diferent. Aquesta passada no toca el repositori ni les classes de #920 i no aprova nous camps/DDL. El mode durable continua OFF/DEV i la DEC-UC008-PREPSUBMIT continua PENDENT DE DECISIÓ; no activar aquest prototip fins que l'invariant estigui resolt.

Els resultats previs de 21 FakePDO PASS i 35 contractes estàtics són vàlids *dins el seu abast*, però no certifiquen aquesta equivalència semàntica ni MySQL real.


## Addenda — correcció del fals READY per identitat sense payload (21/10)

**Defecte confirmat i corregit, SUPERADA PARCIALMENT la simulació de READY anterior:** la presència de UUID_ACTION i coincidència byte-exacta d'actor, tipus, correlació i clau al journal no pot demostrar que l'ordre HTTP preparada sigui la mateixa que el payload executat pel lifecycle d'UC-081. Aquest servei conserva PAYLOAD_SHA256 del JSON del navegador; el journal d'UC-081 desa el hash de la projecció validada pel servidor. La funció status no té una prova comuna i, per tant, ara mai escriu COMPLETED_AT en presència d'una preparació activa; retorna REVIEW_REQUIRED i retry_authorized=false. Pot indicar journal_identity_confirmed=true, però payload_provenance_confirmed=false. READY segueix sent possible quan no existeix cap reserva activa de l'actor.

**Evidència executable sobre Git blobs:** IncidentCommandPreparation.php SHA 38e186393969117a0872ab6f0eab2f3f7afd805c, runner FakePDO SHA 6514612ce0106f95ecbe5c1940218971c2eda500. PHP 8.4.24: 2 lint PASS i **22/22 PASS** (exit 0). Control negatiu executat amb el servei anterior SHA 2b1dc83a5789e0ccc976fd68edb14ada1e384bf5 i els tests actuals: **20 PASS / 2 FAIL**, exclusivament pels dos casos de fals READY. Contracte estructural publicat: **35/35 PASS**. No MySQL/InnoDB/HTTP real executat.

**Límit:** el prototip és estrictament fail-closed i no apte per a activació operativa. Per desbloquejar reserves legítimament executades manca definir i aprovar amb #920 un hash o token de procedència escrit de forma immutable i atòmica amb el journal, més política de revisió manual de preparacions sense resultat. Cap codi competidor dins IncidentActionRepository o lifecycle, ni DDL, flags, merge o desplegament. La DEC roman PENDENT DE DECISIÓ.


## Addenda — transaccions confirmades sense fals READY (21/10/2026)

S'ha comprovat una altra situació de fallada: un controlador PDO podria retornar `false` a `beginTransaction()` o `commit()` sense llançar una excepció. El lector del ledger ara comprova explícitament el valor de retorn de totes dues crides; si és diferent de `true`, rebutja la conciliació amb 503 i mai afirma READY ni REVIEW_REQUIRED com a resultat confirmat. Quan el commit fracassa mantenint la transacció activa, la ruta d'excepció fa rollback.

**Proves executades realment sobre els bytes publicats a #1176:**
- Servei `IncidentCommandPreparation.php`: SHA **f3facfe8a6d16f9bdffa3cff75303e4d112dff02**.
- Test `run-uc008-durable-prepare-no-db.php`: SHA **4475d906d10b571a7f33495bb64f840e4927dadd**.
- PHP 8.4.24: lint de tots dos **PASS**, runner FakePDO **24 PASS / 0 FAIL**, incloent inici i confirmació de transacció que tornen `false`, negació del READY i rollback.
- Contracte estàtic sobre els fitxers exactes, executat en V8: **36 PASS / 0 FAIL**.
- La prova de payload sense vincle segueix fail-closed: fins i tot amb journal identity confirmada, `COMPLETED_AT` roman NULL i `REVIEW_REQUIRED` no desbloqueja l'actor.

**SUPERADA PARCIALMENT** l'evidència anterior de 21/22 casos i els seus SHA de codi del servei; es conserven com a històric amb abast i data. Aquest nou PASS és exclusivament de PHP amb PDO simulat, NO de MySQL/InnoDB, HTTP, concurrència ni de les verificacions d'entorn expressament ajornades. La DEC PREPSUBMIT segueix pendent; l'esquema no ha estat creat ni aplicat i la flag roman OFF/DEV. Sense merge, migració, flags, FTP o desplegament.


## Addenda — comprovació de preparació fresca, no reutilitzada (21/10)

**Defecte reproduït al contracte navegador-PAY:** el servidor provisional pot contestar amb prepared=true, reused=true i retry_authorized=false quan rep una reserva repetida amb la mateixa clau i hash de contingut. La UI anterior acceptava el rebut sempre que prepared=true i retry_authorized=false, i podia emetre una altra mutació POST, malgrat que el resultat de la primera execució encara era incert. Una reserva existent NO és una nova autorització de dispatch.

**Correcció publicada a sif/public/sif/incidencies/app.js:** abans d'enviar qualsevol dels cinc POST mutadors en mode durable cal un rebut amb valors booleans literals prepared=true, reused=false i retry_authorized=false. Un reused=true, un camp reused absent, null, 0 o cadena, o una preparació amb error bloqueja l'enviament original; es conserva el marcador local i no es crea una clau idempotent nova. No es relaxa el comportament OFF ni el contracte REVIEW_REQUIRED.

**Prova de regressió reproduïda:** runner versionat sif/tests/run-uc008-durable-browser-contract.cjs, blob Git 7aea27f71a21a92fca81f2abdb62121c17f0a86e, executat en V8 contra app.js actual blob 2b58b5fc3fdf13060e848a8571d22783e31dbef4: **18 PASS / 0 FAIL**. El mateix runner amb app.js anterior blob 47919f32a82fac85877122b2209effc8bb706425: **15 PASS / 3 FAIL**, en els dos casos que exposaven acceptació indeguda del rebut duplicat/ambigu. Sis suites del panell reexecutades amb els blobs actuals: **150 PASS / 0 FAIL** en V8/DOM/HTTP simulats. Auditor de fonts run-uc008-durable-source-contract.cjs: **37 PASS / 0 FAIL** amb nova barrera de reutilització.

Aquesta prova no estableix garantia at-most-once davant un client maliciós o dues connexions simultànies: el ledger provisional encara no té una transició atòmica de dispatch. Només el journal canònic i les seves invariants d'idempotència poden limitar duplicacions. Les garanties completes requereixen una decisió de contracte de dispatch i proves MySQL/HTTP, junt amb l'enllaç immutable del payload de #920. **No deduir GO del nou PASS.** Mode OFF/DEV, DEC PREPSUBMIT NO APROVADA, no migració ni activació.


## Addenda — protecció contra respostes de recuperació fora d'ordre (21/10)

**Defecte de concurrència del navegador reproduït:** si dues crides de refreshAll fan prepared_status alhora, una resposta antiga READY podia arribar després d'un REVIEW_REQUIRED més recent i desactivar el bloqueig local sense que el servidor hagués certificat la reserva en aquell últim control. De manera semblant, un error de transport d'una consulta obsoleta podia substituir la informació ja validada per la consulta més recent.

**Correcció publicada:** app.js introdueix durableStatusSerial. Cada comprovació durable adquireix un identificador de consulta; després del POST read-only, una resposta que no correspon a la consulta més recent no pot canviar el guard. La gestió d'errors també ignora errors d'una consulta obsoleta. Abans de preguntar al servidor, el panell continua aplicant el bloqueig conservador. No es toca cap transacció, idempotency key, servei de lifecycle, projector ni escriptor fiscal.

**Evidència reproduïda en V8 amb respostes asíncrones controlades:** runner sif/tests/run-uc008-durable-browser-contract.cjs blob b21a6772cb79f5ed918054f9f4776dd53b1495de, app.js blob 68083d04d4543f74825d281e2d864b8065a24252: **20 PASS / 0 FAIL**. Mateix runner amb app.js anterior blob 2b58b5fc3fdf13060e848a8571d22783e31dbef4: **18 PASS / 2 FAIL** precisament als dos casos de respostes invertides i error obsolet. Sis suites JS totals **152 PASS / 0 FAIL** (60 + 39 + 13 + 11 + 9 + 20), amb DOM/HTTP/Storage simulats. Gate estructural actual **38 PASS / 0 FAIL** sobre fonts de GitHub. El PHP no s'ha modificat: FakePDO natiu 24/24 PASS en la passada anterior, sense equivalència amb MySQL real.

**Límit expressament mantingut:** l'ordre de completament de consultes de navegador no constitueix prova d'atomicitat entre PREPARED i journal. El ledger continua DEV/OFF i REVIEW_REQUIRED per payload sense prova comuna. Queden pendents contracte transaccional aprovat amb #920, model DDL, concurrència MySQL, #819, HTTP/CSRF/sessió i PRE E2E; NO-GO, sense merge/DDL/flags/deploy.
