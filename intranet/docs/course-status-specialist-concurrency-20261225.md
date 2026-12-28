# CUR-010 · Concurrència WEB i propietaris especialitzats (25/12/2026)

Estat: **candidat de codi**, mode transitori preservat. No s'activa cap flag i no s'executa DDL, operació real, correu ni desplegament.

## Frontera durable

**Actualització 28/12/2026 (SUPERADA la ubicació anterior):** marcador durable a `intra_cur010_edition_admission`, no a la taula `curs`. La fila de `curs` continua sent el punt de serialització. La concessió necessària al propietari central és SELECT/INSERT/DELETE de la taula auxiliar (no UPDATE de columna); cal revisar permisos i triggers amb la migració, sense crear comptes. Les referències històriques a la columna queden superades.

El propietari privat DEV reclama el marcador de l'edició en WEB sota el lease SIF existent abans de crear l'arrel i congelar el cens. La barrera de fila compartida pels triggers obliga els escriptors anteriors a acabar abans de congelar el cens i exclou els posteriors. El marcador és un mirall del request original; no és un segon journal ni una autoritat fiscal. Només l'absència acreditada de l'arrel o la prova terminal del ledger SIF permeten alliberar-lo. Un error/reinici parcial conserva l'exclusió; la recuperació és del request original, no crea una arrel nova. La composició continua exigint les ACL i gates existents.

La candidata `web/database/schema-candidates/2026_12_25_cur010_admission_fence_dev.sql` cobreix inserts, updates, deletes directes sobre inscripcions i canvis de curs/edició; protegeix dades acadèmiques, identitat i econòmiques, no autoritza mutacions fiscals. L'excepció acadèmica UC006 es vincula al journal de la baixa original. Accés privat al marcador: SELECT de les dades necessàries, UPDATE limitat a CUR010_ADMISSION_REQUEST i EXECUTE de la funció de prova; mai concedir TRIGGER/DDL al procés. La funció verifica presència, tipus de triggers i motor, no el hash del seu cos ni els grants. El DBA ha de verificar cossos/definers i precedència dels triggers existents, índex únic d'edició, col·lacions, columnes i grants reals (incloent finalitzador), comptes sense privilegis d'eludir l'exclusió i arrels pendents abans d'instal·lar. No aplicar-la a PRE/PROD com si fos una migració aprovada. Les insercions noves en edicions anul·lades també queden bloquejades; cal qualificar els imports històrics.

Ingressos natius del mutex SIF: bescanvi REGAL (incloent reconciliació de l'entrega), execució d'anul·lació USOC, canvi de curs USOC amb origen/destí, emissió de factura d'entitat USOC, canvi del pagador GRUP. Es conserva el replay terminal validat pel propietari original. Els checkouts/callbacks originals CURS, PACK, GRUP i USOC alumne, cobrament entitat i cobraments transitoris ja protegits no es reimplementen.

## Propietaris especialitzats i límits

El lector de fets diferencia PACK, GRUP, USOC, REGAL i vinculació compartida ambigua. El planificador retorna SPECIALIST_REVIEW_REQUIRED, sense convertir-los en UC006 ordinària ni resoldre el root per inferència. Els fills ordinaris independents encara poden avançar. El resultat mostra el propietari que requereix revisió.

| Supòsit | Handoff de negoci pendent |
| --- | --- |
| PACK | Atribució exacta al participant/línia, aprovació de repricing/deute/devolució i política del rebut compartit; ACK acadèmic, FAC044 i comunicacions del fill. |
| GRUP | Atribució i decisió econòmica del participant en rebut compartit, titularitat/pagador, efecte sobre altres participants; ACK del fill i comunicacions. |
| USOC | Autorització de cadascun dels dos pagadors (alumne/entitat), rectificació o devolució exactes i ACK acadèmic/FAC044 al root. L'endpoint existent no substitueix el productor/handoff massiu. |
| REGAL | Acreditar dret consumit, comprador vs beneficiari i vinculació fiscal original; decisió explícita sobre reactivació del dret o devolució; ACK del fill i comunicacions. No inferir el tractament pel preu zero. |

No es considera complet el circuit d'anul·lacions especialitzades. No es declara que tots els escriptors concorrents estiguin qualificats: resten escriptors sobre altres taules (p. ex. regal), cascades/DDL/TRUNCATE, integracions Moodle i processos directes fora del perímetre, permisos reals i revalidació del postcommit de cada propietari.

## Validació

Proves PHP de fake PDO: barrera abans del cens, crash/orfe/recovery/lease perdut; locks natius i canvi de la matrícula; classificació dels especialistes i no bloqueig dels fills independents. Lint PHP i JS. MySQL 8 real no executat: provar dues connexions escriptores independents, commit anterior/entrada posterior, canvi origen/destí, bloqueig de marcador, rollback, deadlock/retry i recuperació del request original, grants diferenciats, garantia del journal i finalitzador, amb flags OFF fins a acceptació expressa. HTTP autenticat, cues FAC044, Moodle i SMTP reals NV.

## Increment posterior · escriptors USOC i REGAL

S'amplia la protecció dels propietaris natius USOC a validació secretaria (journal SIF → mutació WEB → ACK i outbox), begin/complete de validació i conciliació de cas amb postcommit de promocions; també preparació de canvi de curs (origen), binding de destí i handoff de confirmació (origen i destí). El binding compara els IDPAG amb les files WEB sota lease. El propietari USOC admet estat M a l'origen quan el servei natiu l'admet; no amplia l'elegibilitat del propietari ordinari. La preparació anterior al destí no autoritza la seva inserció. En OFF no s'afegeix cap consulta ni es modifica la lògica econòmica. Les ACL, els controls d'auditoria i els casos d'error/recovery originals es preserven; no es fan replays d'efectes per recuperar bloquejos.

`web/database/schema-candidates/2026_12_25_cur010_gift_admission_fence_dev.sql` complementa la candidata inicial: bloqueja INSERT/UPDATE/DELETE de regal vinculat sota la mateixa fila d'edició, tant per l'enllaç antic com pel nou. Les noves assignacions a edicions anul·lades es deneguen. El procés privat comprova totes dues funcions de readiness abans de marcar/refredar el cens. Si es va provisionar la candidata inicial, la nova extensió requereix qualificació i instal·lació manual abans de poder executar CUR010; l'absència de la funció torna 503. Les compres de regal sense matrícula de destí no s'exclouen. Els regals amb enllaços històrics orfes exigeixen reconciliació abans d'editar. Revisar l'ordre de triggers, privilegis del definer de la procedura, InnoDB, índexs de claus i col·lacions, i la semàntica de les referències USAT reals. Les proves de codi són fake PDO, no una validació MySQL de triggers.

**Límit:** no s'ha implementat cap executor econòmic/ACK acadèmic massiu dels quatre propietaris amb aquest increment. El ledger ordinari UC006 i FAC044 encara exclouen aquests productes. La barrera de root no permet executar unilateralment el circuit individual mentre l'edició està exclosa: és necessària una autorització nativa vinculada al root i al fill, una porta especialitzada sota el lease i un rebut durable del propietari verificable pel manifest. No es pot convertir un pla, un saldo zero WEB o una resposta HTTP en autorització/ACK; el root es conserva pendent. Concretar la política de repricing PACK/GRUP, la reserva separada segons el titular USOC i el tractament del dret REGAL quan no hi ha acord acreditat. Els escriptors externs/Moodle, DDL, altres taules i integracions físiques encara s'han de qualificar. Sense flags ni DDL executat.

## Increment · reserves FAC044 i escriptors de pagador compartit

El receptor natiu pot reutilitzar l'expedient de baixa ordinària acreditat amb els lots originals o residuals després de liquidació UC028 amb ACK. No crea una nova reserva. Els lectors privats independents de protecció i rebut són necessaris; no s'activa cap flag. Una reserva amb split posterior segueix requerint el propietari especialitzat i la prova específica. El receptor revalida el hash original (lots pendents més consum acreditat) abans de l'enllaç indivisible.

La candidata `web/database/schema-candidates/2026_12_25_cur010_group_payer_admission_fence_dev.sql` complementa la barrera durable per INSERT/UPDATE/DELETE de respGrups, incloent IDPAG antic/nou i cadascuna de les edicions vinculades. Requereix índex IDPAG, verificació real de cursor amb locking read, triggers, definers, granuralitat, dues sessions i grants; no s'ha executat. Ara readiness exigeix les tres candidates; si no està provisionada la nova funció, CUR010 denega abans del marker. Els escriptors externs i la resta de taules no queden certificats per aquest increment. Els quatre handoffs especialistes amb l'arrel continuen pendents; no es dedueix cap aprovació econòmica.

## Increment · handoff del coordinador als quatre propietaris

El cens WEB congela la classificació comercial original (ORDINARY, PACK, GRUP, USOC, REGAL o revisió) en el manifest i el fingerprint. Les arrels antigues que no contenen aquesta classificació no es converteixen automàticament en arrels especialitzades. Una classificació ambigua o certificat emès no habilita cap executor.

La composició privada admet un `CourseCancellationSpecialistBridge` amb un port per propietari, sense registre públic ni flag nou. La implementació de cada port ha de llegir les seves aprovacions durables independents, efectuar un únic pas natiu autoritzat i revalidar el lease i la identitat. Les fases del coordinador són ECONOMIC_READY → ACADEMIC_READY → FAC044_READY → ACKNOWLEDGED. Un estat desconegut o REVIEW no és autorització; una fase no es reintenta a la mateixa invocació. El coordinador no converteix la resposta de l'executor en ACK: exigeix el rebut existent de l'arrel SIF, l'esdeveniment acadèmic canònic correlacionat al fill, la fila WEB tancada pel mateix actor, el cas FAC044 exactament vinculat i la supressió del comunicat individual. La prova final torna al finalitzador i l'outbox originals; no és un nou journal. L'ACK dels tutors continua dependent del circuit d'alumnes original.

Els comunicats especialitzats requereixen prova d'atribució econòmica al destinatari (SELF_VERIFIED) per informar imports i mètodes. Per tercers (THIRD_PARTY_REVIEW), el comunicat acadèmic és neutre: ni imports ni mètodes del pagador, ni afirma que l'alumne no hagi pagat, ni ofereix disposar de diners aliens. Secretaria contactarà el titular per l'altre circuit; el missatge no crea cap autorització ni retorn. El cas FAC044 manté el seu import original. Aquesta variant de contingut requereix acceptació funcional de Secretaria.

**Important:** el factory estàndard i el seu exemple continuen sense cap port econòmic especialitzat concret. No s'han implementat els quatre productors natius que han de proporcionar l'aprovació, executar els efectes, acreditar els lots i persistir l'ACK FAC044. Tampoc s'ha habilitat una excepció acadèmica especialitzada al trigger candidat WEB: l'excepció existent només acredita el journal UC006 ordinari. Cal el handoff natiu autoritzat de cada propietari, no una escriptura de journal artificial. Les arrels especialitzades sense propietari continuen en REVIEW. Les proves de fixtures recorren les 12 fases dels quatre propietaris i els dos passos del tancament/comunicats; no són una certificació de propietaris realment connectats. MySQL, ACL, cossos de triggers, HTTP, Moodle i SMTP reals NV; cap flag activat, cap DDL executat ni desplegament.

### Regressió de comunicats recuperada

`MailSMTPComvive` torna a exposar `prepareEnvelope`, `qaEnvelope` i `sendQaEnvelope` amb la signatura compartida, conservant `MailConfig` i els controls QA. Proves locals PHP WASM: envelope signat i redirecció QA sense SMTP, handoff de comunicats (inclòs tercer) i fixtures dels quatre ports PASS. No s’ha fet cap enviament ni validació de transport real.

### Interfície de desament real (DEV)

Eliminat el mode local de simulació. Els estats són botons només si el servidor autoritza el runtime privat; el botó de desament fa el POST de confirmació real (l'impacte és consulta opcional). La capçalera de resultats té layout propi, taula responsive, icones i desament centrat. Quan falta un propietari especialitzat, el constructor de root nou falla abans d'assignar-lo i d'executar baixes ordinàries: no hi ha una baixa parcial per manca d'instal·lació d'un port. Les arrels existents es recuperen amb la seva referència, no es migren. El missatge de resultat ho distingeix de l'efecte incert. El transport existent envia exclusivament a SIF_DEV_SMTP_TEST_RECIPIENT si ja està habilitat; QA no és ACK del destinatari natural. Cap flag, migració o desplegament.

Els quatre ports econòmics/acadèmics continuen pendents d'implementació nativa completa; no s'han substituït per un executor ordinari ni per una simulació.


## Increment · repartiment protegit i reús del saldo residual

FAC044 accepta la comanda split_protected a través del mateix runtime i permisos de retenció. El propietari natiu només exposa capacitat amb les dues closures privades independents provisionades; revalida el scope i import exacte, lease i drets dels rebuts. No s'infereix protecció de la referència d'acord introduïda. L'autorització sense conservació segueix mantenint el romanent pendent. CUR010 només reutilitza split segellat de la reserva UC006 REVIEW amb el hash original reconstituït, i el receptor revalida els efectes UC028 i la protecció actual abans de l'enllaç. No crea una nova reserva. El connector legacy-idpag queda denegat quan es demana la barrera; l'escriptor CERTIFICAT de CourseOutcome bloqueja l'edició dins la mateixa transacció. Les proves locals PHP WASM i node --check són PASS; no s'han executat SQL, proves MySQL/HTTP/SMTP/Moodle ni desplegat. Els quatre ports especialistes reals i la qualificació d'escriptors externs segueixen pendents.


## Business decision confirmed by PrisMa (25/12/2026)

- PACK: preserve original prices of the remaining courses; amounts attributable to the cancelled course are held pending decision in FAC-044.
- GRUP: preserve original prices of the remaining participants; only the cancelled participant's attributed funds enter FAC-044 pending decision.
- USOC: keep student and entity ownership separate in FAC-044, both pending decision; no automatic refund. Affiliate discount must not be mistaken for entity financing.
- REGAL: the consumed right stays pending decision; no automatic refund, reinstatement or second redemption.

The specialist bridge now takes the entire physical IDPAG commercial family under the edition and cross-channel WEB leases for every native write phase. The original root is borrowed; sibling edition locks are NOWAIT and the original graph and prices/payment projections are rechecked before and after the provider. Unresolved PAY intentions, callbacks without a receipt and ambiguous REGAL linkage block execution. This is a prerequisite, not a financial or academic completion receipt.

**Still open:** native producers for exact FAC-044 holds (including separate USOC ownership and non-monetary REGAL pending review), independently authorized academic writers and their receipt-based ACK/readback. Do not configure a fake provider or consider these locks an implementation of the four executors. No flag changes, no simulation, no schema execution.


### FAC044: reserves especialistes després de l'ACK acadèmic (25/12/2026)

El receptor privat `CourseCancellationSpecialistFac044` comprova l'arrel CUR010, el fill congelat, el comprovant acadèmic canònic correlacionat amb la baixa, la fila WEB tancada pel mateix actor, l'exclusió del comunicat individual i el lease de la família comercial. Requereix la decisió durable `PENDING_DECISION` del port natiu, les titularitats acreditades i les autoritzacions FAC044 actuals. No rep imports del navegador.

- PACK/GRUP: reconciliació del CHARGE complet, inclosos germans, per les fonts UC090 de cobertura i titularitat compartida. Reserva només lots residuals exactes de la matrícula anul·lada, separats per titular acreditat. Sense reatribució ni canvi de preu.
- USOC: separació STUDENT/ENTITY per les factures del cas de finançament natiu, contrast dels cobraments nets amb lots reals, PAGAMENT de l'alumne i titularitats diferents. El descompte d'afiliat conserva un sol rol. Si no es pot acreditar l'atribució, es denega, no es pressuposa saldo de l'entitat.
- REGAL: expedient FAC044 `ENTITLEMENT_REVIEW` de zero cèntims per al dret consumit verificat, visible com a pendent de decidir, sense autorització de retorn ni reactivació. L'estat és VARCHAR en l'esquema FAC044 existent; no cal DDL.
- Cada expedient té origen immutable per titular/rol, reserva i event inicial propis. Tots els expedients i l'ACK especialitzat es persisteixen en la mateixa transacció SIF. L'ACK conserva el conjunt de casos; recuperació llegeix els casos exactes i l'ACL, no reexecuta una reserva. La UI i el resum compten els dos expedients USOC i distingeixen REGAL sense import.
- Quan manca evidència, existeix una reserva anterior que cal conciliar, o hi ha un lot d'ascendència no directa, el receptor continua en revisió; no reassigna ni inventa lots. El productor ha de proveir la seva aprovació persistent amb la nova interfície `CourseCancellationSpecialistReservationPort` i el registre d'escriptors econòmics/acadèmics previs. El factory per defecte segueix sense aquests quatre productors; no es declara disponible una anul·lació especialitzada completa només pel fet que el receptor FAC044 estigui implementat.

Proves locals PHP WASM de particions/ACK, política i resum + lint PHP i JS; no MySQL/HTTP/Moodle/SMTP reals, cap flag activat, cap simulació d'usuari, cap migració ni desplegament.
