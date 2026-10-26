# UC-009 — Auditoria nova i consolidació selectiva del resultat terminal (16/10/2026)

**Estat:** IMPLEMENTAT EN BRANCA; NO FUSIONAT; UC NO ACABADA; PRE/PROD NO-GO. Cap desplegament, AEAT real, DDL, FTP ni canvi de flags. Document nou d'estat vigent: conserva les fotos històriques, no les substitueix.

## 1. Baseline, fonts i governança

- Repositori: orgmeriemprismacat-del/verifactu; main **d86dbe48e24dc3156296b071f99cc0354ad4f418**.
- Fonts obligatòries: AGENTS.md (blob c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3); 00-control/01-governanca/registre-decisions.md (blob 384772e83d6d31df6d1cf3aa6fd5d7869bb4df0f); PROTOCOL-DECISIONS-2026-10-11.md; README.md, documentacio/README.md, sif/README.md, sif/config/ENVIRONMENTS.md.
- Decisions: **DEC-AEAT-F3-2026-10-04** (F3 exclòs de l'abast 1.0.0 i gate de DB), **DEC-AEAT-UC009-2026-10-12-01** (destí del ledger, RELEASE_ID, reconciliació i evidència), **DEC-PR-HYGIENE-2026-10-12-01** (respectar fonts de les PR històriques). Aquesta PR reforça una coherència de dades existent, **no** estableix nous criteris fiscals ni supera decisions: no correspon cap SUPERADA PER nou.
- Fonts preservades: [#213](https://github.com/orgmeriemprismacat-del/verifactu/pull/213) HEAD 9a583db69eeaddf02b343050e1c833fdc752df71; branques històriques #313, #316, #324 i #331; seguiment de deltes [#732](https://github.com/orgmeriemprismacat-del/verifactu/issues/732) i [#723](https://github.com/orgmeriemprismacat-del/verifactu/issues/723).
- Històric de la UC, NO revalidat automàticament: [auditoria 09/10](00-auditoria-reconciliada-2026-10-09.md), [UML](01-uml-actual-final-2026-10-09.md), [matriu d'accions](02-tracabilitat-i-acceptacio-2026-10-09.md), [represa 10/10](08-represa-i-contrast-main-2026-10-10.md), [decisió ledger 12/10](06-decisio-ledger-aeat-release-main-2026-10-12.md), [consolidació panell 13/10](2026-10-13-consolidacio-panell-aeat-notificacions-331-820.md). Les afirmacions antigues d'absència de RELEASE_ID/schema/F3 són fotos d'un SHA superat, no defectes del main present.

## 2. Flux real llegit a main, errors i recuperació

1. **Origen i dada fiscal**: productors d'emissió/rectificació (UC-001/004/005/014, segons operació) creen un registre congelat a factura, factura_registres, fiscal_queue i hash-chain. Aquesta auditoria comprova el consumidor UC-009, no atribueix completitud als productors.
2. **CLI worker**: sif/scripts/run-aeat-worker.php exigeix CLI i exactament un selector TEST/PROD, SIF_ENV i SIF_AEAT_MODE concordants, endpoint canònic; en PROD release gate privat i RELEASE_ID. Executa AeatPreflight, MigrationRunner::inspect i InvoiceTypeCoverageAuditService per F3 abans de crear el worker. Error de qualsevol gate: bloqueig abans de SOAP, sense filtrar secrets.
3. **Ordenació**: SerialWorker usa GET_LOCK per BD i només el primer registre no SENT; FiscalQueueRepository exigeix capçalera PENDING/RETRY exigible, claim amb CLAIM_TOKEN; PROCESSING/REVIEW/DEAD_LETTER o retry pendent bloquegen la cadena. FLOW_CONTROL_HOLD_REQUIRES_REVIEW bloqueja la xarxa fins recuperació expressa. Els stale PROCESSING passen a REVIEW, mai a reenviament automàtic.
4. **Abans de HTTP**: FiscalQueueProcessor comprova payload frozen/hash i RectificationSourceAeatSendGuard d'UC005; error fiscal/tecnològic de dependència → REVIEW i incidència sense insert a aeat_submission_attempt ni SOAP. Integrity mismatch → DEAD_LETTER. En cas vàlid, intent persistent amb ENVIRONMENT, ENDPOINT_CODE, RELEASE_ID, REQUEST_HASH i EVIDENCE_ID preassignat.
5. **Transport/evidència**: FlowControlledTransport grava un HOLD abans de HTTP i actualitza deadline segons TempsEsperaEnvio; si falla, preserva el resultat terminal i HOLD, sense retry per defecte. SoapTransport revalida la release abans del send, fa mTLS/HTTPS cap a endpoint admès, custodia request/response fora de public i parseja resposta XML/XSD amb ResponseParser, vinculada a emissor, factura, tipus i estat de línia.
6. **Resultat**: terminal ACCEPTED, ACCEPTED_WITH_ERRORS o REJECTED → registre de resposta HTTP 200 ancorat a SHA i ledger; fila fiscal i factura actualitzades, fiscal_queue STATUS=SENT (SENT indica terminal processat, **no ACCEPTED**). Xarxa/HTTP/parsing incert → UNCERTAIN, REVIEW, incidència; retry cec prohibit.
7. **Recuperació humana**: AeatReviewReconciliationService (últim intent terminal, hash original i resposta ancorada) i AeatEvidenceReconciliationService (últim intent UNCERTAIN, lectura privada verificada, endpoint/mode/release/HTTP i hash) fan reconciliació auditable sense segon SOAP. Dades: fiscal_queue, aeat_submission_attempt, aeat_worker_state, factura_registres, factura, errors_verifactu, operational_event i fitxers privats d'evidència. L'API sif/public/api/aeat/operations.php exigeix POST HMAC, READ i READ+RECONCILE per mutació; summary/list/detail/preflight; la projecció no exposa XML privat. Existeix infraestructura de notificacions via #825, **no prova de correu enviat**.
8. **Frontera de pantalla**: intranet/sif-registres-aeat.php i intranet/ajax/sif/sifAeat.php responen **503 UC009_PANEL_PENDING_CUTOVER** abans de carregar sessió. El codi posterior és candidat inacessible, NO flux operatiu d'usuari. Encara resten rols/sessió real, CSRF, menú, configuració, HMAC host i proves E2E.

## 3. Inventari de procedència i estat dels fitxers necessaris

| Fitxer o família | Blob SHA principal, contrast quan correspon | Classificació |
|---|---|---|
| sif/scripts/run-aeat-worker.php | eae36bc4… | Ja consolidat; gates mode/schema/F3, no restaurar font antiga #213 |
| sif/src/Aeat/SerialWorker.php, SoapTransport.php, FlowControlledTransport.php | e909da26… / ad26a6bd… / 824ec642… | Ja consolidats/adaptats, HOLD de #774 fusionada |
| sif/src/Repository/AeatSubmissionAttemptRepository.php i migració de RELEASE_ID | 4d51affe… / 4a96e681… | Ja consolidats en codi; DDL físic NO COMPROVAT |
| sif/src/Service/AeatEvidenceReconciliationService.php | e570122e… | Ja consolidat; no modificar |
| sif/src/Service/AeatReviewReconciliationService.php | e19537fe… a main | **Adaptat en aquesta branca**, comprovació terminal additiva |
| sif/src/Service/AeatTerminalResponseConsistency.php | nou d'aquesta branca | **Promoció/implementació nova** pura, sense canviar escriptures |
| sif/src/Repository/AeatOperationsReadRepository.php i test de lectura | 0cec6163… / 93fe4390… | Parcial; canvi pendent en PR **#922**; no competidor |
| sif/scripts/preflight-aeat-worker.php | e90824ed… | Ja consolidat parcial; millora REVIEW a PR **#924** |
| sif/tests/run-uc009-tests.php i workflow uc-009-audit.yml | 525ada0e… / d705cdd1… | Ja consolidats parcial; runner release gate PR **#979** |
| intranet/sif-registres-aeat.php | 7d8650c8…; codi-drive 30608ac6… | **Adaptat** 503, preparació nova PR **#995** |
| intranet/ajax/sif/sifAeat.php | a8f1ad5e…; codi-drive 402c67bf… | **Adaptat** 503, PR **#995** |
| intranet/js/sif-registres-aeat.js | 444a8b52…; codi-drive 7c3cfbab… | **Adaptat**, visibilitat SENT PR **#975** |
| intranet/css/sif-registres-aeat.css | 49bd28c1… igual que codi-drive | Ja consolidat; shell posterior PR **#995** |
| intranet/SifInternalAeatClient.php | f2f4923f…; codi-drive c35d8094… | **Adaptat**, diferència no significa regressió |
| intranet/preflight-sif-registres-aeat-menu.php | absent main; codi-drive 8582d4dc… | Pendent de promoció a PR **#877** |
| original/intranet/inc/comprovarSessio.php | 4077aeff… | Històric original **preservat**; no es prova UI AEAT antiga |
| documentacio-pendent-validacio i documents #213 | baselines històrics | Preservats; només docs vigents revalidats per contrast |

Les fonts **original/** i **codi-drive/** no s'han editat. La diferència d'overlay respon a barrera 503, components compartits, HMAC i preparació de pantalla; no s'ha restaurat cap camí fiscal legacy.

## 4. Defecte de coherència i correcció aïllada

**Prova estàtica de defecte preexistent:** en main, AeatReviewReconciliationService accepta STATUS terminal i resposta ancorada, però no vincula STATUS amb el camp RESPONSE_JSON.estado_registro ni amb RESPONSE_CODE/RESPONSE_CSV. Exemple adversarial: intent STATUS=ACCEPTED amb campo estado_registro=Incorrecto (resultat de rebuig). Si els altres camps de correlació/hashes són vàlids, la conciliació podria persistir ESTAT_AEAT=ACCEPTED. No hi ha evidència d'un incident real o d'acceptació remota falsa en producció.

**Canvi:** AeatTerminalResponseConsistency::assertConsistent és invocat **dins la transacció, abans de la primera mutació de conciliació**. Mapa canònic del ResponseParser: Correcto→ACCEPTED; AceptadoConErrores→ACCEPTED_WITH_ERRORS; Incorrecto→REJECTED. Qualsevol contradicció de línia, codi o CSV present retorna conflicte 409: la transacció es reverteix i REVIEW roman. Manté permisos, SHA/evidència, última attempt, idempotència i zero SOAP.

**Compatibilitat delimitada:** respostes històriques sense campo estado_registro continuen sotmeses als guards ja existents, sense inventar-ne l'estat. Endurir aquest cas requerirà evidència de dades/decisió addicional, no restauració cega d'històric. La nova comprovació no és ni verificació externa d'AEAT ni substitució de lectura d'evidència privada.

**Fitxers de codi/prova proposats:** Service AeatReviewReconciliationService.php; nou Service AeatTerminalResponseConsistency.php; Integration AeatReviewReconciliationServiceTest.php amb testRejectsContradictoryTerminalResponseBeforeFiscalStateUpdate; nou runner tests/run-uc009-terminal-response-pure.php (11 casos); nou workflow .github/workflows/uc009-terminal-response-pure.yml. Cap fitxer d'altres fronts ha estat tocat.

## 5. Dependències obertes i no implementació competidora

- [#922 UC077](https://github.com/orgmeriemprismacat-del/verifactu/pull/922): el main filtra incidències amb TIPUS_INCIDENCIA LIKE AEAT_% al resum/detall. FiscalQueueProcessor origina també **UC005_RECTIFICATION_SOURCE_AEAT_NOT_ACCEPTED** i **UC005_SOURCE_PREFLIGHT_TECHNICAL_FAILURE** amb cua REVIEW, ocultes al lector. Comentari publicat a #922 amb fitxer, condició, whitelist precisa i test MySQL summary/detail. La PR ja tracta **FISCAL_PAYLOAD_CONFLICT**: cal conservar aquesta millora; no s'han editat els dos fitxers que ja porta.
- [#924 UC054](https://github.com/orgmeriemprismacat-del/verifactu/pull/924): preflight CLI amb REVIEW a capçalera; candidat sense merge. Prova de fila REVIEW pendent d'entorn.
- [#995](https://github.com/orgmeriemprismacat-del/verifactu/pull/995): release gate revocable, plantilles de configuració, actor/cos preparat de la UI; barrera 503 preservada. #979: runner AeatReleaseGateTest. #975: SENT no igual ACCEPTED. #877: menú/descobriment.
- #723/#732: deltes històrics, mapper/procediments AEAT i compliment; no considerar complets per aquest lot.
- Cap dels canvis d'aquest document fa GO de menú, transport PROD o cutover.

## 6. Proves i gates posteriors

| Tipus | Estat honest |
|---|---|
| Revisió estàtica GitHub, inventari de SHA/main/PR/fonts i ordre de les crides | **PASS revisió estàtica**; no significa PHP/BD executats |
| Dos PHP nous: php -l, byte-for-byte igual als blobs Git publicats | **PASS 2/2** en PHP 8.4.24 local |
| Runner pur sense BD/AEAT amb autoload i SifException originals (4 blobs Git idèntics) | **PASS 11/11, FAIL 0**, local aïllat; no prova del repositori complet |
| Lint del servei i test MySQL modificats, runner amb autoload real, suite php sif/tests/run-uc009-tests.php | **NO EXECUTAT** en entorn complet (manca del projecte local i pdo_mysql) |
| Workflow GitHub amb passos reals, MySQL 8, concurrència/retry, AEAT TEST, certificat i HTTP, E2E sessió/rols/CSRF, notificacions i PRE | **NO EXECUTAT / PENDENT EVIDÈNCIA** |
| Merge, migracions, flags, FTP, producció | **NO FET — NO-GO** |

**Validació específica de la regressió en TEST:** sobre un MySQL **exclusiu i aïllat** amb migracions autoritzades, construir fila REVIEW + attempt terminal amb camps contradictoris i evidència fictícia ancorada; cridar reconcile; esperar 409, REVIEW intacte, factura_registres.ESTAT_AEAT=PENDING, zero AEAT_RECONCILE i zero segon SOAP. Executar també casos normals ACCEPTED/ACCEPTED_WITH_ERRORS/REJECTED.

**Paràmetres i entorns:** DEV pay-dev.prisma.cat / sif_dev; TEST pay-test.prisma.cat / sif_test; PRE pay-pre.prisma.cat / sif_pre; PROD pay.prisma.cat / factures. Cal comprovar configuració física real, SIF_ENV, SIF_AEAT_MODE, endpoint, certificat mTLS, evidencia privada, HMAC, release file privada i RELEASE_ID PROD, esquema RELEASE_ID, permisos i SQL del hosting sense exposar secrets. Plantilles .ini **no** acrediten paràmetres desplegats. En PROD, production_enabled continua sense activació expressa. No s'ha iniciat cap prova de xarxa ni migració.

**Resultat:** DOCUMENTAT aquest estat; IMPLEMENTAT només a branca; PROVAT únicament PHP pur delimitat; VERIFICAT A PRE/PROD no; DESPLEGAT no. **UC-009 NO TANCADA**.


## 7. Contrast posterior amb main i resultat real d'Actions (16/10)

Després de publicar la PR [#1026](https://github.com/orgmeriemprismacat-del/verifactu/pull/1026), la branca principal ha avançat des del tall d86dbe48e24dc3156296b071f99cc0354ad4f418 fins a **d457be972dbef5c3a3f210e652a7c494d8e2f3ca** (12 commits en un altre front UC-107). La comparació main...branca proposada mostra exactament els **6 fitxers d'aquest lot** i cap fitxer compartit amb els nous canvis de main; el repositori informa mergeable=true. Això no autoritza una fusió.

- [Workflow pur de la PR, run 38915689798](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38915689798): estat de GitHub **failure**, però el job terminal-response-pure té **steps=[]**. **FAIL CI/infraestructura de llançament; NO EXECUTAT funcionalment**; no es pot atribuir aquest failure a una assertion ni declarar PASS remot.
- [Workflow SIF MySQL, run 38915690252](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38915690252): estat **failure**, job sif-tests amb **steps=[]**. Igualment **NO EXECUTAT funcionalment**.
- El PASS 11/11 d'aquest dossier és només de l'execució local delimitada i no es transfereix a aquests runs.
- Condició pendent abans de cap fusió: recuperar un runner Actions amb passos realment executats o reproduir els mateixos comandos al checkout complet, i obtenir la regressió MySQL en una BD aïllada.

No s'ha corregit la infraestructura general d'Actions en aquesta branca perquè és una dependència transversal i no es vol crear una implementació competidora.


### Reexecució pura reforçada amb dependències reals del repositori

S'ha substituït l'autoload reduït i stub locals per còpies **byte a byte idèntiques** al main auditat de sif/src/autoload.php (blob 90a706911186688d3f4e81cdcd3ef137dddadbd8) i sif/src/Exception/SifException.php (blob 666b776e462322f5112b52908a178e9a026cc979). La classe nova (d97ef4303d7edf0aeb4a4bfe5435d26cb465a5b6) i el runner nou (a99ab8e9eedfa7a53ae5aa0fc3563c9a5e14c781) mantenen igualment els SHA de GitHub. PHP CLI 8.4.24: **4/4 php -l PASS, 11/11 comprovacions pures PASS, 0 FAIL** amb aquests quatre fitxers reals en un arbre aïllat. No cal pdo_mysql per aquesta prova. **No és** una execució MySQL, una prova del checkout sencer ni una execució de CI.


## 8. Continuació 17/10: vinculació exacta de l'intent al registre fiscal immutable

**Baseline contrastat:** main@66495067d3dc8b65868de3b5e1a017ceb46eca06. PR #1026 no fusionada. Les PR #995/#979/#975/#877/#924/#922 continuen obertes; els seus fitxers no es dupliquen.

**Mancança verificada per lectura de codi:** els dos serveis de conciliació AeatReviewReconciliationService (blob main e19537fe35ebea8bc72dd991eac8f608ce41f5fd) i AeatEvidenceReconciliationService (blob e570122e08a7478951ddf3583f7a9d763af66f37) seleccionaven aeat_submission_attempt només per UUID_ATTEMPT i FISCAL_QUEUE_ID, sense llegir ni corroborar FACTURA_REGISTRE_ID. El FK MySQL protegeix l'existència del registre referenciat, però no exigeix que correspongui al UUID_FACTURA i fiscal_order de la cua. Una FK creuada cap a una altra factura vàlida podia escapar dels guards de correlació. No consta cap incident real al hosting.

**Correcció executable incorporada a la PR #1026:**
- Nova classe sif/src/Service/AeatReconciliationRecordGuard.php: sota la transacció REVIEW existent, bloqueja SELECT del registre referenciat amb FOR UPDATE i exigeix que coincideixin ID del registre, ID de cua, UUID de factura i fiscal_order; torna a comprovar el payload/hash-chain immutable amb FiscalQueueRepository::assertImmutablePayload. No hi ha escriptures ni transport. Errors PDO propagats sense disfressar-los de conflictes fiscals.
- sif/src/Service/AeatReviewReconciliationService.php: selecciona FACTURA_REGISTRE_ID i valida el vincle després del request hash, abans de canviar cua/registre.
- sif/src/Service/AeatEvidenceReconciliationService.php: mateixa comprovació abans de llegir evidència privada i completar UNCERTAIN. No fa segon SOAP.
- Dos tests d'integració MySQL als respectius Aeat*ReconciliationServiceTest.php: intent vinculat a una altra factura/registre vàlid. S'espera 409, REVIEW/UNCERTAIN intactes, ESTAT_AEAT=PENDING i zero esdeveniments de reconciliació.
- sif/tests/run-uc009-record-binding-pure.php: 12 casos offline; workflow propi actualitzat amb proves pures i lint.

**Evidència real local:**
- PHP CLI 8.4.24, SHA de blobs idèntics al GitHub: guard 7013a918d3e88a243cc349ab162f8081df12b72f; runner 5c45bd17717edc65688b51654dd4826d72779608; autoload 90a706911186688d3f4e81cdcd3ef137dddadbd8; SifException 666b776e462322f5112b52908a178e9a026cc979.
- PASS sintaxi PHP 4/4; PASS 12/12 comprovacions pures; FAIL 0. Sense base de dades ni cap petició AEAT.
- NO EXECUTAT: els dos tests MySQL nous, suite sencera, CI real amb passos (la incidència Actions segueix oberta), TLS/mTLS/AEAT TEST, UI/rols/CSRF, PRE/PROD.
- Històrics amb FK incorrecta queden fail-closed en REVIEW: no corregir-los automàticament, no modificar FK, no fer segon enviament. No es proposa regla fiscal nova; no hi ha cap SUPERADA PER nova.

**Límit:** el nucli de reconciliació queda reforçat a la branca, no al main. Activació de panell i PR propietàries segueixen com a dependències separades. Cap merge, FTP, migració, secret ni canvi de flags. UC NO TANCADA.


## 9. Segona continuació 17/10 — contracte terminal històric i prova de cadena congelada

L'endpoint remot i la política de resposta AEAT no canvien. El validador pur AeatTerminalResponseConsistency verifica ara independentment el mapatge STATUS↔RESPONSE_CODE quan aquesta columna és present, i RESPONSE_CSV↔RESPONSE_JSON.csv quan el CSV està informat, fins i tot si un intent històric manca de RESPONSE_JSON.estado_registro. Només si cap d'aquests indicis existeix conserva el contracte anterior per a històric sense camps, sotmès encara a hash/àncora, release, canal, FK i snapshot. No es fabrica cap camp absent. Es manté el mapatge de ResponseParser vigent: Correcto/ACCEPTED, AceptadoConErrores/ACCEPTED_WITH_ERRORS, Incorrecto/REJECTED.

L'extensió dels tests inclou:
- 15 escenaris purs de terminal, incloent contradiccions de RESPONSE_CODE/CSV en JSON històric incomplet;
- 12 escenaris purs de la relació exacta cua↔intent↔registre;
- regressions MySQL als dos conciliadors amb una FK cap a una altra factura vàlida;
- una regressió MySQL al terminal amb HASH_FACT canviat després de congelar-se el registre;
- ampliació de la prova terminal MySQL per detectar les dues contradiccions històriques de codi/CSV sense estado_registro.

**Execució nova real PHP 8.4.24:** 15/15 + 12/12 = **27/27 PASS, zero FAIL**, en còpia local amb blobs Git exactes:
- AeatTerminalResponseConsistency.php: 3f3e129d1d0f878dd7f85636a03e2a4ea03a8253;
- run-uc009-terminal-response-pure.php: c91c609778f0af9828597c4d4762d9b63e23cf7d;
- AeatReconciliationRecordGuard.php: 7013a918d3e88a243cc349ab162f8081df12b72f;
- run-uc009-record-binding-pure.php: 5c45bd17717edc65688b51654dd4826d72779608;
- autoload.php i SifException.php canònics idèntics als blobs ja consignats.
Els quatre fitxers de les dues policies i runners han passat php -l. El paquet complet de tests d'integració i l'entorn real segueixen **NO EXECUTATS**.

**Revisió del main durant el lot:** main havia avançat a eedccad53b4b5a67bbdd7dc786590c71ec746fcd. Els dos serveis i els dos tests modificats per la nostra PR conserven els blobs canònics originals en aquest main; no s'ha detectat cap canvi competidor sobre aquestes quatre rutes. Les altres PR UC-009 romanen independents. La divergència històrica de commits s'ha de revalidar abans de fusionar, sense rebase/merge automàtic.

**Criteris que encara són pendents d'evidència:** invocar efectivament les tres regressions MySQL noves, proves positives del servei complet, permisos/HMAC/CSRF de sessió real, CI amb passos executats, certificat i enviament AEAT TEST, stores privats, READ/RECONCILE i identificació d'operador, revisió de les PR propietàries, aprovació de cutover de les dues entrades amb 503. Cap autorització de merge ni desplegament deduïda. Implementació additiva en branca; NO-GO PRE/PROD.


## 10. UML actualitzat del lot de reconciliació (implementat en branca)

El bloc següent **SUPERPOSA** el control nou al recorregut de reconciliació ja integrat al baseline de main. Els UML de 09/10 continuen com a testimoni del seu SHA; no es reetiqueten com a esquemes executables del HEAD nou.

~~~mermaid
sequenceDiagram
    actor O as Operador autoritzat
    participant API as API AEAT HMAC
    participant R as Reconciliació REVIEW
    participant DB as MySQL/ledger
    participant G as AeatReconciliationRecordGuard
    participant EV as EvidenceVerifier privat
    O->>API: POST reconcile / reconcile_evidence
    API->>API: READ + RECONCILE
    API->>R: queue_id + attempt_uuid + actor
    R->>DB: lock fila REVIEW i attempt
    R->>R: últim intent + estat + request hash
    R->>G: FACTURA_REGISTRE_ID + cua + fiscal_order
    G->>DB: SELECT registre per ID FOR UPDATE
    G->>G: FK, UUID_FACTURA, ordre, frozen hash-chain
    alt Vincle incorrecte o cadena canviada
        G-->>R: conflicte 409
        R-->>API: rollback, REVIEW intacte
    else Vincle coherent
        alt UNCERTAIN
            R->>EV: verificar fitxers privats + metadades TEST/PROD
            EV-->>R: hash/HTTP/XML/AEAT revalidats
        else Terminal persistent
            R->>R: STATUS ↔ estado_registro/RESPONSE_CODE/CSV
        end
        alt Resposta incoherent o incompleta
            R-->>API: conflicte 409, REVIEW intacte
        else Resposta verificada
            R->>DB: actualitzar cua/factura + auditar actor
            R-->>API: conciliació terminal sense reenvío
        end
    end
    Note over API,EV: Cap transport SOAP en cap branca de reconciliació
~~~

**Activitats diferides, no implementacions fictícies:** prova HTTP/actor/rol/CSRF de les entrades d'intranet encara bloquejades amb 503, recepció mTLS AEAT TEST, inspecció dels registres físics de sif_test/sif_pre, verificació de la migració RELEASE_ID i entorn físic, email/notificacions reals i sign-off PRE/PROD. El worker manté el seu recorregut independent (mode TEST/PROD, release gate, schema/F3, cua global i HOLD de ritme).


## 11. Continuació del 18/10 — «últim intent» no ambigu i prova PDO sense MySQL

**Baseline de revalidació:** main@569ab4a566a066a446ffef265636c451f74da4ee; PR #1026 DRAFT, no fusionada. El registre canònic ja incorpora DEC-GOV-UC-DEV-2026-10-16-01: separar l'estat del DESENVOLUPAMENT de la verificació d'entorn. Cap nou criteri fiscal aprovat o decisió antiga derogada.

### Defecte i correcció

Les dues conciliacions comprovaven la darrera attempt comparant només MAX(ATTEMPT_NO) per FISCAL_QUEUE_ID. L'esquema aeat_submission_attempt declara un UNIQUE (FACTURA_REGISTRE_ID, ATTEMPT_NO), no unicitat per cua: dues files de diferents registres poden compartir el màxim número i fer ambigu el ledger, encara que el worker ordinari sigui serial.

**Codi propi codificat a #1026:**
- Nou sif/src/Service/AeatLatestSubmissionAttemptGuard.php. Consulta sota el lock REVIEW els dos primers intents de la cua, ORDER BY ATTEMPT_NO DESC, ID DESC LIMIT 2 FOR UPDATE, amb ID de cua vinculat. Si dos intents comparteixen el número màxim, **cap dels dos no es concilia**; es conserva REVIEW per inspecció manual. Amb màxim únic comprova la mateixa fila exacta per ID, UUID_ATTEMPT i ATTEMPT_NO. IDs/tipus invàlids fail-closed.
- AeatReviewReconciliationService.php i AeatEvidenceReconciliationService.php recuperen també ID de l'attempt i executen aquest guard abans de cap escriptura o accés a evidència privada. La comprovació de FK del registre i la cadena fiscal del lot previ es conserva.
- Errors PDO propagats com a error d'infraestructura, no recategoritzats com a acceptació ni conflicte fiscal. Zero SOAP nou, zero canvis de BD/migracions, cap activació.
- Dues regressions MySQL noves, una per servei, amb dues attempts del mateix màxim i registres diferents, esperant 409, REVIEW i zero event. **Escrites però NO EXECUTADES**.
- Nou runner sif/tests/run-uc009-latest-attempt-pure.php: 20 casos (identitat, empat al màxim, segon número inferior, malformats, consulta amb FOR UPDATE i binding, PDOException). Workflow offline actualitzat.

**Execució real local:** PHP CLI 8.4.24, arbre temporal de 8 fitxers reconstruïts amb hashes Git byte-idèntics: 15/15 tests purs de resultat terminal, 12/12 de vincle fiscal i 20/20 d'últim intent/FakePDO. **Total 47/47 PASS, 0 FAIL; php -l 8/8 PASS; stderr buit.** La prova no és un checkout integral. Evidència, hashes, límits i comandos a [resultats 18/10](../../05-proves-i-evidencies/UC-009/2026-10-18-guards-pures-locals.json).

**NO EXECUTAT:** lint dels fitxers d'integració complets, suite MySQL 8, dues connexions reals, SOAP AEAT TEST/certificat, sessions/rols/CSRF/HMAC, E2E intranet, PRE/PROD i migracions. GitHub Actions amb jobs steps=[] continua sense evidència funcional.

**Classificació:** CODIFICAT EN BRANCA; PROVAT LOCALMENT només el contracte pur; NO FUSIONAT; UC-009 encara NO TANCADA. Les candidates propietàries #995/#979/#975/#877/#924/#922 i els seguiments #723/#732 es mantenen independents. No s'ha fet merge, DDL, FTP, canvi de flags, activació de 503 ni desplegament. PROD NO-GO.
