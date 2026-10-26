# UC-009 — Consolidació única de desenvolupament sobre main (18/10/2026)

**Estat exacte:** CODIFICAT EN BRANCA D'INTEGRACIÓ · NO FUSIONAT A MAIN · ENTRADES INTRANET DESACTIVADES PER 503 · NO DESPLEGAT. El desenvolupament del subrecorregut de cua AEAT, intent, evidència, consulta i conciliació és candidat complet en aquesta branca; **la UC global encara no pot declarar-se integrada ni operativa**. Cap canvi de configuració real, secret, DDL, flag, FTP, certificació PRE o transport AEAT live.

## 1. SHA, decisions i procedència

- **Repositori:** orgmeriemprismacat-del/verifactu
- **main fixat com a pare de la candidata:** 6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6 (18/10/2026). No inferir que cap commit posterior de main queda incorporat.
- **Branca integrada:** integration/uc009-consolidacio-selectiva-20261018. Consultar el HEAD real i el [manifest exacte](2026-10-18-manifest-integracio-selectiva.json); l'índex fixa la procedència de cada blob, no diu que el codi sigui a main.
- **PR font, totes preservades sense merge:** #1026 (integritat terminal, FK i darrera attempt), #995 (accés preparat/release/plantilles), #979 (runner release gate), #975 (SENT ≠ ACCEPTED), #877 (diagnòstic de menú), #924 (readiness amb REVIEW, propietària UC-054) i #922 (incidències de cua, propietària UC-077).
- **72 fitxers font:** 65 blobs Git exactes dels heads d'origen, 7 adaptats. Adaptacions: plantilla development AEAT amb flags UC020c/d OFF de main preservats; read model d'operacions i test d'UC-077 ampliats només amb dos tipus UC005 que bloquegen l'enviament. Les altres quatre adaptacions són l'índex README UC-009, el JS i test de panell #975 per a capçal/HOLD i intents empatats i el test de contracte d'UI #995 adaptat al nou guard compartit. El runner d'UC-054 torna a ser exactament el de #924 actualitzat. Cinc fitxers propis d'integració inclouen aquest dossier, el workflow, l'inspector de blobs, el test Node de navegador simulat i el manifest PAY compost des del main recent. El manifest documenta els blobs de font i cada adaptació. Cap port en bloc d'original ni de codi-drive.
- **Governança vigent:** AGENTS.md; registre-decisions.md; DEC-AEAT-F3-2026-10-04 (F3 exclòs de 1.0.0); DEC-AEAT-UC009-2026-10-12-01 (destí/RELEASE_ID/ancoratge/recuperació sense SOAP); DEC-PR-HYGIENE-2026-10-12-01 (fonts preservades); DEC-GOV-UC-DEV-2026-10-16-01 (desenvolupament separat de proves). No es redefineix criteri fiscal ni s'aprova l'enviament PROD.
- **Històric SUPERAT només com a foto del main del seu moment:** dossiers 09/10 i 10/10 que indiquen absència de migració RELEASE_ID, worker schema/F3, API read model i pàgina adaptada. Els serveis corresponents ja són a main al tall 18/10; el nou lot continua **en branca**. Es conserven les fitxes/UML originals, així com #213, #313, #316, #324 i #331. La subsanació/anul·lació de #723 **no** es dona per implementada pel fet d'existir el transport.

## 2. Recorrregut executable auditat

1. Productors SIF d'altres UC creen el snapshot fiscal immutable, factura_registres, fiscal_queue i hash. No s'invoquen API fiscals legacy com a alternativa d'enviament.
2. **CLI remissió:** sif/scripts/run-aeat-worker.php exigeix exactament --send-test o --send-production, SIF_ENV/AEAT_MODE/endpoint canònics, gate privat i RELEASE_ID només en PROD, AeatPreflight, MigrationRunner::inspect i auditoria d'exclusió F3 abans del processador.
3. **Worker serial:** SerialWorker aplica GET_LOCK a l'emissor/BD, head ordenat no SENT i fencing CLAIM_TOKEN. REVIEW/PROCESSING/DEAD_LETTER/retry no vençut no se salten. FlowControlledTransport guarda HOLD persistent abans de xarxa: si no pot persistir-se, no s'envia. Si es perd la capacitat d'actualitzar el temps d'espera després de resposta, conserva resposta terminal i HOLD per recuperació manual.
4. **Abans de SOAP:** FiscalQueueProcessor valida payload/hash encadenat, guard fiscal UC005, i crea l'aeat_submission_attempt amb registre, cua, ENVIRONMENT, ENDPOINT_CODE, RELEASE_ID, request hash i EVIDENCE_ID. Desacord fiscal o error tècnic → REVIEW i incidència específica; resultat incert → UNCERTAIN + REVIEW; corrupció d'integritat → quarantena. No reintentar un resultat potencialment enviat sense conciliació.
5. **Transport:** SoapTransport torna a consultar el release gate abans de cada HTTP PROD, fa SOAP mTLS només contra endpoint AEAT permès, desa request/response privats ancorats i valida XML/XSD, emissor, identitat de factura i estat de línia. SENT vol dir resultat processat, no ACCEPTED.
6. **Consulta/operació:** API sif/public/api/aeat/operations.php només POST HMAC, actor/rol, READ i READ+RECONCILE; summary, list, detail, preflight. API preflight incorpora schema, àmbit fiscal, capçal bloquejat REVIEW/DEAD_LETTER, HOLD durable i alertes due/stale; no filtra secrets, XML privat o gate file. Lector d'incidències inclou AEAT_*, FISCAL_PAYLOAD_CONFLICT i les dues excepcions exactes UC005 pre-SOAP; altres incidents UC005 queden fora.
7. **Conciliació protegida:** dues rutes separades. Terminal exigeix darrera attempt no ambigua, estat persistit coherent amb estado_registro/RESPONSE_CODE/CSV, resposta HTTP 200 SHA ancorada i hash de request immutable. UNCERTAIN llegeix el bundle privat verificat amb endpoint/mode/ENVIRONMENT/RELEASE_ID i resultat AEAT. Ambdues comproven FACTURA_REGISTRE_ID ↔ UUID_FACTURA/fiscal_order i hash-chain sota lock; dues attempts amb mateix màxim ATTEMPT_NO bloquegen totes dues. Qualsevol contradicció → 409/REVIEW, sense segon SOAP i sense actualització fiscal; èxit → cua/registre i event d'auditoria en una transacció.
8. **INTRANET preparada però OFF:** intranet/sif-registres-aeat.php i intranet/ajax/sif/sifAeat.php conserven HTTP 503 incondicional **abans de sessió i configuració**, sense bypass per flag. El cos preparat empra LegacyInvoiceReadContext + SifAuthenticatedActor, SifAeatAccess, CSRF en mutacions, SifInternalAeatClient HMAC same-origin, assets locals i marcador SENT neutre. Preflight de menú és exclusivament de consulta, no insereix apartats ni activa la pantalla. La integració de notificacions #825 continua sense acreditar entrega SMTP o sincronització efectiva.

**Persistència principal:** factura, factura_registres, fiscal_queue, aeat_submission_attempt, aeat_worker_state, errors_verifactu i operational_event, més fitxers d'evidència en directori privat. Les migracions són **codi existent**; aquest canvi no n'executa cap.

## 3. Matriu de consolidació i dependències

| Àmbit | Candidat i procedència | Estat |
| --- | --- | --- |
| Worker, ledger, preflight schema/F3, evidència | Versions vigents de main, no sobrescrites per històric #213 | Integrats a main abans d'aquest lot |
| Controls nous de conciliació | Blobs exactes #1026: AeatTerminalResponseConsistency, AeatReconciliationRecordGuard, AeatLatestSubmissionAttemptGuard, serveis i tests | **En candidata**, no a main |
| Permisos/release, plantilles i UI preparada | #995, inclosa adaptació DEV que conserva UC020c/d OFF | **En candidata**, 503 intacte |
| Menú | #877 exacte, només lectura | **En candidata**, no menú activat |
| Estat SENT/ACCEPTED + capçal/empat | JS/test #975 adaptats per representar les alertes i no oferir reconciliació amb màxim d'intents duplicat | **En candidata**, no visible amb 503 |
| Prova de release | #979 exacta, runner principal + lint | **En candidata**, encara no executada contra MySQL |
| Readiness REVIEW, capçal DEAD_LETTER i HOLD | 19 fitxers #924 del HEAD 1e0a1928b8c5d3ccee7dbf9124861b62d02d92db exactes, incloent servei, API, mètriques, gate de release i proves | **En candidata**; proposta operativa encara pendent de ratificació; no canvia worker real |
| Incidències UC-077 i UC-005 | #922 preservat + 2 exclusions UC005 específiques afegides, test adaptat | **En candidata**, no obre un altre lector |
| Històric fiscal no resolt | #723 i #732 (mapper/subsanació/anul·lació, AEAT release i evidències) | **Pendent del seu front**, no inventar cobertura |

No s'han tocat els heads d'origen. La candidata proposa una integració única; si s'arriba a autoritzar una fusió cal reconciliar o tancar administrativament les fonts després de comprovar els deltes per evitar integracions paral·leles.



### Comprovació addicional del contracte UC-054

El primer HEAD de #924 aportava un runner nominal amb només dos dels sis estats obligatoris i es va corregir provisionalment a la candidata; aquesta adaptació queda **SUPERADA PER** la nova versió propietària #924@37df3a2c506d149022f0f5a6873dcea44de9549d. S'han promocionat els 18 fitxers vigents exactes amb els tests de capçal, HOLD i manifest release. La implementació estricta de llindars amb positiveThreshold (config explícita 0/invàlida falla tancada) prové també del nou HEAD #924. La regla que tracta DEAD_LETTER al capçal per sota del llindar està **PENDENT DE RATIFICACIÓ** segons PROP-UC054-QUEUE-HEAD-2026-10-18-01; no es converteix en autorització d'enviament. Els runners complets de la nova composició no s'han executat.

### Verificació de procedència integrada

Nou script PHP sense BD ni xarxa: [check-integrated-manifest.php](../../05-proves-i-evidencies/UC-009/check-integrated-manifest.php). Recalcula el SHA Git dels bytes (blob + mida + NUL + contingut) dels 72 fitxers font i dels cinc fitxers auxiliars propis; compara les 65 còpies exactes i set adaptacions amb el manifest, comprova que no s'han promocionat fitxers d'original/codi-drive, que les dues entrades retornen 503 abans d'accés i que la plantilla PROD conserva PRODUCTION_ENABLED=0. S'executarà abans de les proves offline del workflow conjunt. **És CODI DE VALIDACIÓ ESCRIT, NO PROVA EXECUTADA** en aquesta sessió; si les fonts canvien, revisar i repinnar el manifest justificadament.


### Gate de proves preparat però no acreditat

Workflow nou: .github/workflows/uc009-integration-offline.yml. Inclou sintaxi PHP/JS, barrera 503, cos de pàgina/bridge amb dobles, HMAC/actor/menu, controls purs de release/cua/conciliació, test Node amb DOM/fetch simulats, gate PAY i proves Python HTTP exclusivament en loopback. No executa MySQL, AEAT extern, migracions ni canvis de producció. **No declarar PASS** fins a disposar de jobs Actions amb passos reals o executar-los en un checkout complet i identificat. La incidència transversal d'Actions amb steps=[] continua separada.



### Correcció funcional incorporada — empaquetatge PAY i preflight visual

El manifest PAY de la base de la candidata tenia 956 entrades SIF, mentre que el main més recent en tenia 963 (set dependències de Redsys/InvoiceBeforePayment aportades per altres fronts). S'ha recompost a partir de les 963 de main, **sense eliminar-ne cap**, i s'hi han incorporat quatre classes runtime imprescindibles: AeatQueueOperationalAlerts, AeatTerminalResponseConsistency, AeatReconciliationRecordGuard i AeatLatestSubmissionAttemptGuard. Total de 967 entrades, sense duplicats. El test propietari de #924 --check-current i l'inspector del nostre manifest comproven aquesta presència. **Només codi de preparació de release; cap fitxer publicat al hosting.**

En el cos inactiu del panell, el JS mostra ara els camps redaccionats queue_alerts i queue_head del preflight i manté advertiments de HOLD/REVIEW sense exposar XML, noms fiscals ni credencials. Si dos intents tenen el màxim ATTEMPT_NO igual, no apareix cap botó de conciliació; continua sent el servei SIF qui imposa l'invariant sota lock. S'ha afegit un runner Node de DOM i fetch falsos amb tres escenaris preparats; **no executat encara sobre checkout complet**. L'API i la pantalla romanen protegides per 503 abans de sessió.

**Evidència real local nova, acotada:** PHP CLI 8.4.24, AeatQueueOperationalAlerts reproduït amb el darrer blob SHA **e1f290136e8928edf46c903c0681d0cc4cf9fd2a**, idèntic al de l'autor #924. php -l PASS, **27/27 escenaris PHP PASS, 0 FAIL**: 17 de cua/capçal/HOLD i 10 de llindars (absents, explícits i invàlids). És un smoke amb harness aïllat, no la suite sencera ni cap MySQL, HTTP, mTLS, CI o desplegament.

**Verificació real Node 22.16 addicional:** script de gate manifest d'UC-054 reconstruït amb el seu blob Git exactament 0d4ee0cd80ae99d8e4af4d9c7dca45b65c0cc7a7. Sintaxi Node PASS, prova pròpia de fixtures **5/5 PASS** i comprovació sobre un **manifest sintètic local** també PASS. Això no substitueix executar el gate sobre el manifest real de 967 fitxers al checkout; la presència de les quatre dependències i la conservació de set entrades post-base s'han contrastat separadament via GitHub amb SHA del manifest. Cap connexió de xarxa, migració ni release real.


## 4. Evidència disponible i pendents separats

**Revisió estàtica nova en aquesta branca:** comprovats els 503 incondicionals, access shared, JS SENT neutre, menu read-only, release gate revocable, readiness queue, visibilitat dels dos bloquejos UC005, test de gate, PROD disabled i els flags comercials DEV preservats: **11/11 contractes de font PASS**. Les comprovacions de text no són execució PHP, HTTP ni MySQL.

**PASS històrics, només pels seus SHA:** #1026 aporta 47/47 proves pures offline PHP 8.4.24 i 8/8 lint en còpia byte-exacta. #995, #975, #877 i #924 aporten les proves locals descrites als seus dossiers; el candidat conjunt **no** hereta els resultats com a suite conjunta verda. El JSON d'evidència de #1026 es preserva exacte.

**NO EXECUTAT en aquesta consolidació:** suite PHP integració/MySQL sobre el commit compost, concurrència dos workers, proves navegador/sessió/CSRF/HMAC, certificat/test SOAP real, inspecció de dades/migracions de sif_test i sif_pre, notificacions i publicació de menú. GitHub Actions històric retorna failure amb jobs sense passos; la conclusió és «CI no executat funcionalment», no FAIL de codi ni PASS. Aquests tests d'entorn es mantenen ajornats expressament i no són una excusa per ocultar manca de codi.

**PENDENTS de codi/decisió del cas global:** revalidar els requisits fiscals separats dels productors #723, procediments d'anul·lació/subsanació sota les seves UC, i resoldre #732 amb la fotografia actual de main; estudiar permisos/menú i l'ordre de cutover en entorn real abans de treure el 503. Encara no es pot certificar el desenvolupament global a main segons DEC-GOV-UC-DEV-2026-10-16-01.

**Límits d'autorització:** aquesta branca no és release. No fer merge, desplegament, FTP, DDL, activació de flags, retirada de 503, enviament AEAT TEST/PROD o modificació de credencials/certificats sense autorització expressa. PROD NO-GO.




## 5. Reconciliació del manifest PAY/WEB amb main i contracte real del builder

**Main revisat:** de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b; manifest main blob cb9ebd762c54d9fe8ab5ed67f104870d9acdeff7, procedent de la PR #1166 (UC-087). La candidata UC-009 continua basada en 6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6; no s'ha fet merge, rebase ni publicació.

**Anàlisi correcta de #1166:** la PR afegeix quatre dependències WEB UC-087 a webRuntimeFiles i retira inc/PrismaPayUrls.php **d'aquest array únicament**, perquè PrismaPayUrls ja és a webFiles. El builder copia webFiles i webRuntimeFiles al mateix destí; declarar la mateixa ruta en tots dos provocaria un error de col·lisió. La incorporació inicial feta en aquest front que tornava a posar PrismaPayUrls a webRuntimeFiles ha quedat **SUPERADA PER la correcció de l'invariant del builder**. La meva observació anterior a #1166 s'ha rectificat al seu comentari original, sense demanar canvis al front propietari.

**Manifest final preparat a #1147 (no a main):** composició des de les fonts del main actual amb les quatre classes AEAT noves i cap declaració WEB duplicada: **967 sifFiles, 124 webFiles i 676 webRuntimeFiles**, intersecció WEB/WEB-runtime **0**. PrismaPayUrls és a webFiles només; FiscalRecipientIdentification i les tres dependències inc/uc087/{AeatRecipientCountryCatalog,FiscalRecipientIdentificationBoundary,SifException}.php són a webRuntimeFiles només. Les set dependències PAY post-base Redsys/InvoiceBeforePayment continuen conservades i els camps d'entorn/kind/webScope no canvien.

**Gate de regressió executable, encara no executat al checkout complet:** el verificador documentacio/05-proves-i-evidencies/UC-009/check-integrated-manifest.php valida aquests arrays, les cardinalitats, absència d'intersecció, quatre nous serveis AEAT, set dependències PAY recuperades, SHA de fonts, dues barreres 503 i PROD OFF. El test Node del propietari UC-054 verifica AeatQueueOperationalAlerts al manifest PAY, sense executar FTP, release, SOAP ni SQL.

Distingir estrictament manifest preparat de paquet real enviat: **NO-GO PRE/PROD**, sense desplegament o activació. El main posterior a aquest SHA requereix reconciliació additiva de nous canvis abans de qualsevol integració.


## 6. Tancament del conjunt físic WEB/PAY per al manifest UC-087

**Defecte de composició residual detectat 18/10:** el manifest de la candidata ja declarava les quatre dependències WEB UC-087, però la branca, basada en un main més antic, **no en contenia els quatre fitxers PHP físics**. Tampoc no tenia el fitxer sif/config/pay-web-dependencies.json de 76 rutes que consulta el preflight privat; la seva versió antiga només en declarava 72. Això és **codi/integració realment absent a la branca** i no una prova d'entorn ajornada.

**Correcció selectiva aplicada a #1147:** s'han incorporat com a blobs Git byte-idèntics del main ja integrat els quatre fitxers WEB següents: web/inc/FiscalRecipientIdentification.php, web/inc/uc087/AeatRecipientCountryCatalog.php, web/inc/uc087/FiscalRecipientIdentificationBoundary.php i web/inc/uc087/SifException.php. Igualment, l'inventari privat sif/config/pay-web-dependencies.json de **76 declaracions** i dos runners read-only del front de manifest ja fusionat #1166: sif/tests/run-uc087-webpay-manifest-contract-no-db.cjs i sif/tests/run-pay-main-manifest-parity-no-db.cjs. **Set fitxers transitivament necessaris i exactes**, sense tocar ni duplicar l'implementació fiscal d'UC-087 o els heads dels propietaris.

**Contracte final del builder:** sif/config/pay-domain-deployment.json conserva els 963 PAY originals del main actual més quatre serveis AEAT nous (967), els 124 webFiles i els 676 webRuntimeFiles, amb **zero interseccions** entre WEB i WEB-runtime. PrismaPayUrls pertany només a webFiles. Els quatre fitxers UC-087 apareixen a webRuntimeFiles i a pay-web-dependencies.json, i existeixen ara al codi WEB de la candidata. La descripció de #1166 confirma que això és necessari per al checkout privat PAY i WEB-DEV, sense crear còpies duplicades.

**Tests executable sense xarxa que s'han afegit al gate compost:** lint PHP de les quatre fonts; test Node de contracte UC-087 amb fixtures sintètiques i en mode --require-sources contra el workspace; comparador de paritat PAY en mode --self-test (no necessita origin/main); i inspector PHP de procedència adaptat per comprovar els 12 fitxers addicionals pinats, la llista de 76 dependències, la disponibilitat de quatre fitxers, el manifest disjunt i totes les altres barreres 503/PROD. Aquestes ordres **encara NO S'HAN EXECUTAT sobre el checkout conjunt**, amb Actions sense runner. Això no autoritza ni preprod ni desplegament.

**Estat separat:** implementació i composició selectiva CODIFICADES EN BRANCA, tests preparats, cap verificació integral/BD/AEAT o release executada. L'impacte sobre altres UC queda limitat a conservar les seves dependències públiques exactes, no a reobrir ni decidir la fiscalitat UC-087/128.


## 7. Tancament de la clausura física completa del manifest SIF/WEB

La llista de 967 entrades SIF encara tenia **un únic fitxer PHP realment absent de l'arbre de la candidata**, malgrat estar declarat per la versió de manifest recuperada del main: sif/src/Service/RedsysSignedCallbackReviewService.php (servici del front UC-051 ja fusionat). Aquest desajust no afectava exclusivament UC-009, però impedia considerar el paquet PAY físicament complet en aquesta branca. S'ha promocionat de main el fitxer exacte (blob Git **14e98d9f262d1111ee537e4f27583c0ee9e58078**) sense modificar ni duplicar el servei propietari, el worker ni les regles del callback.

**Comprovació independent executada via GitHub connectat:** consulta de l'arbre recursiu de la branca després d'aquest port, sense truncament, comparació amb les tres llistes del manifest. Resultat: **967/967 SIF**, **124/124 WEB**, **676/676 WEB-runtime** rutes físiques presents, 0 absents, amb els dos inventaris WEB disjunts. Aquest resultat és una prova estàtica de bytes/path al repositori, **no** un paquet FTPS generat, un checkout executat, PHP integrat o una verificació de funcionament.

**Prevenció de regressió:** el checker read-only de la mateixa PR inspecciona ara el fitxer físic de cadascuna de les tres llistes (al directori canònic del canal), rebutja rutes relatives insegures/symlinks fora de l'arrel, duplicats WEB/WEB-runtime i totes les absències. També continua comprovant 72 fonts propietàries, les dependències transversals byte-exactes, els 503, el PROD OFF i la disponibilitat del manifest privat de 76 entrades. El port de RedsysSignedCallbackReviewService queda documentat com un **fitxer addicional de main**, sense cap modificació funcional. Encara queda **NO EXECUTAT** el checker PHP en un checkout complet d'aquest HEAD; GitHub Actions amb steps=0 no acredita una execució.

Les decisions #723/#732 i PROP-UC054 pendents no es resolen per tenir un arbre físic complet. La UC-009 global no es declara integrada ni operativa. No merge, desplegament, FTP, DDL, flags ni enviaments.


## 8. Continuació 19/10 — main actual, guard PDO i font històrica #213

**Tall de consulta:** main@2e896a69ed75921cf65d157b1264f8590341eec5. PR #1147 DRAFT, NO FUSIONADA. El propietari #924 ha avançat a c034f93a19641e6efd4a215a75f6943739363d84, i s'han promocionat els set paths nous o modificats: FiscalQueueMetricsRepository calcula ara l'antiguitat dels locks amb el **rellotge de MySQL**, usant LOCKED_AT < DATE_SUB(NOW(), INTERVAL ? SECOND) amb els segons parametritzats, sense barrejar horaris del servidor PHP i de la BD. La proposta operativa UC-054 de capçal DEAD_LETTER/HOLD resta **PENDENT DE RATIFICACIÓ**.

**Dependència PAY preservada:** sif/src/Service/DocumentDownloadId.php (blob cf176e66eaf32766dbe02c658b9734b73e9cdc2e), ja integrada en el main nou, però absent de l'arbre candidat anterior, promocionada exacta. Manifest additiu de main: **968 SIF, 124 WEB i 676 WEB-runtime**, zero intersecció WEB. Comprovació d'arbre GitHub no truncat: **968/968 + 124/124 + 676/676 fonts físiques presents**. Prova estàtica de declaració i codi, no package-builder, FTP ni operació real.

### Prova offline nova del servei existent

Nou runner sif/tests/run-uc009-record-binding-pdo-no-db.php: reutilitza el servei real AeatReconciliationRecordGuard::assertBound() i el repositori real FiscalQueueRepository::assertImmutablePayload(), amb dues consultes SELECT simulades per PDO sense esquema MySQL ni secrets. Deu escenaris: registre vinculat i hash-chain correcte, FK d'una altra factura, ordre fiscal diferent, registre absent, payload congelat absent/modificat, hash de cadena corrupta, cua incorrecta, identificador no decimal i PDOException original propagada. Verifica FOR UPDATE, paràmetres vinculats i absència de SQL de mutació. **Runner i workflow CODIFICATS; NO EXECUTATS sobre un checkout complet**. No declarar PASS sense execució.

### Conciliació documentada de la font #213

Font #213@9a583db69eeaddf02b343050e1c833fdc752df71, 45 rutes, contrastades amb main@2e896a69ed75921cf65d157b1264f8590341eec5 i amb el candidat d'aquesta continuació. [Classificació i SHA ruta per ruta](2026-10-19-reconciliacio-font213.json):
- **24/45** blobs exactes (incloent migració RELEASE_ID, tests, fitxes/UML i evidències històriques, sense atribuir-les al main executable actual).
- **21/45** rutes diferents amb versió nova o adaptada, **0 absents**. No substituir les dues fonts codi-drive/ immutables; l'intranet canònic nou segueix preparada darrere barrera 503.
- SerialWorker, preflight, API, read model i dos reconciliadors continuen amb les garanties més recents: encadenament, F3 exclòs, HOLD, RELEASE_ID, última attempt inequívoca, registre fiscal exactament vinculat, cadena immutable i transport HMAC.
- Les proves de reconciliació i workflow actuals preserven els casos antics i incorporen regressions. Un únic test antic de plantilla no conserva el nom perquè exigia el mateix placeholder issuer-nif als quatre entorns. És **SUPERAT PER** la separació fiscal actual: DEV usa development-test-issuer-nif, TEST isolated-test-issuer-nif i PRE/PROD legal-issuer-nif; els valors de les plantilles són literals d'exemple, mai identitats reals. S'ha ampliat AeatRuntimeTemplatesTest amb comprovacions de NIF/nom per entorn i placeholders de productor, sense copiar el test obsolet.

**Estat:** els paths de la PR #213 tenen ubicació i classificació, però això és una auditoria de procedència, no certificació de tots els requisits de #723/#732. Anul·lació i subsanació continuen en fronts fiscals separats. Proves PHP/MySQL de checkout, concurrència, HTTP/session/rols i AEAT TEST no executades en aquesta continuació, i no són substituïbles per GitHub Actions sense passos. Sense merge, SQL/DDL, flags, obertura 503, dades reals, SOAP ni desplegament.


## Addenda 21/10 — paritat amb les fonts PACK ja integrades a main, sense activar retorn

**Problema detectat per comparació de tres arbres Git:** el main inicial de la #1147 no contenia les fonts PACK status/retorn que van quedar integrades posteriorment a main mitjançant #1201 i #1202. Amb el main revisat ab6bed85cbab626661c80c9c4a422af69f9535a3, el delta de fonts propi de la candidata i el main compartien només dues divergències: sif/config/pay-domain-deployment.json i sif/config/pay-web-dependencies.json. Les vuit altres rutes modificades a ambdós talls tenien blobs idèntics. Aquest és un problema de paritat de branca antiga, **no és una implementació nova de PACK dins UC-009**.

**Recuperació estricta:** s'han importat com a blobs Git exactes de main nou rutes que mancaven de l'arbre candidat: el SIF public/api/redsys/pack-status.php, tres serveis SIF de lectura PACK (PackReturnFiscalProjectionPolicy, PackReturnReceiptStatusPolicy i RedsysPackPaymentStatusService), i les cinc fonts WEB del retorn protegit (consulta AJAX, script, pàgina i dos helpers). També s'han actualitzat a bytes exactes del main fusionat el registre de rutes sif/config/pay-web-routes.php i el repositori RedsysPaymentIntentRepository que distingeix errors PDO dels resultats absents. Cap fitxer existent dels fronts propietaris s'ha reescrit, i les URLs de retorn PACK continuen sota SIF_REDSYS_PACK_RETURN_READ_ENABLED=0 / 503.

**Manifests recomposats additivament:** la definició SIF actual del main tenia 965 fitxers, WEB 127 i WEB-runtime 676; la candidata preserva aquestes llistes i afegeix únicament quatre guards AEAT del seu abast i els tres serveis read-only PACK ja fusionats però encara no declarats a l'inventari main. **Candidat: 972 SIF, 127 WEB, 676 WEB-runtime**, intersecció WEB/WEB-runtime zero. L'inventari privat PAY web-dependencies es recupera exacte del main amb 81 entrades (abans 76), no se'n copien continguts de producció. El verificador de la branca detecta absències, paths insegurs, col·lisions i dependències exactes; el workflow offline prepara lint dels fitxers suplementaris, sense operar cap canal real.

**Verificació estàtica real efectuada:** arbre Git recursiu no truncat de la #1147 a bc6e5362e53464a7a04b0ab080788ba8f59cb123 comparat amb les quatre llistes del paquet: **972/972 SIF, 127/127 WEB, 676/676 WEB-runtime i 81/81 dependències PAY privades, cap fitxer absent; zero rutes WEB solapades**. No és execució de builder, PHP/Node complet, MySQL, Redsys o AEAT real.

**Estat de desenvolupament:** aquesta paritat impedeix perdre codi PACK que ja és canònic en un futur merge, però no amplia ni certifica el flux PACK fraccionat, no autoritza obrir cap flag, retirar el 503 del panell AEAT o desplegar. La UC-009 en aquesta branca manté el seu recorregut de remissió i reconciliació preparat; la validació fiscal de #723, el seguiment de #732 i la ratificació de PROP-UC054 continuen externs. Proves MySQL8/entorn i merge a main separats. **NO-GO PRE/PROD.**
