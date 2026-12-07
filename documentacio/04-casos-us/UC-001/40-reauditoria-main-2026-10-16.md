# UC-001 · Reauditoria independent de main i consolidació de proves

> **Continuació posterior:** [41 — lector de PDFs històrics custodiats](41-lector-documents-historics-2026-10-16.md). **SUPERADA PER 41** la manca d'implementació del pont de descàrrega històrica, el bloqueig local de les dues unitàries per mbstring i la classificació pendent de nou dependències petites. El tall i els logs d'aquesta reauditoria es conserven; no s'atribueix a main el codi de la continuació ni es declara custòdia/dades/entorn verificats.

**Tall:** `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, reconsultat abans de publicar. **UC-001 OBERTA / NO-GO operatiu.** Aquesta revisió no pressuposa la validesa de les auditories anteriors. [Evidència, SHA per fitxer i inventari](../../05-proves-i-evidencies/uc001-reauditoria-20261016/results.json).

## Abast, autoritat i fonts

Emissió/reutilització central, entrada interna signada, persistència fiscal, pagament inicial, sortida documental i lectura d'intranet necessària. Els productors comercials UC-002/003/004/014/015/016/019/023, rectificació UC-005/074, consulta UC-007 i documents UC-080 són dependències: aquesta passada no certifica totes les variants d'aquestes UC.

Consultats `AGENTS.md`, README del repositori/documentació/SIF/intranet, registre canònic i protocol `DEC-GOV-2026-10-11-01`, plantilla de PR i dossiers UC-001 00/34; també les regles `DEC-FRAC-2026-10-11-01..06`, `DEC-INT-PACK-GRUP-2026-10-12-01` i `DEC-SIF-2026-10-12`. Es conserva cobertura real, diners exactes, exempció explícita i separació de pagador/destinatari/titular dels fons. Cap decisió fiscal nova ni aprovació de F2, F3, R2/R5, pins o flags. La qualificació fiscal específica continua **PENDENT VALIDACIÓ FISCAL**.

**SUPERADA PER aquesta reauditoria**, únicament per al tall d'integració, recompte de dependències i proves executades aquí, la fotografia de 12/10 a l'inici del README i les afirmacions antigues de «0 behind» de #939. Es conserven íntegres documents, UML i evidències històriques; els seus PASS no es traslladen al SHA nou. El README està cobert per #939: no es crea una edició competidora.

| Front consultat | SHA head / merge | Estat comprovat |
|---|---|---|
| #809 · lectura/sessió/exempció | `c1def329324e172d8363973089ca48a7e981f46a` / `fb8cd13e93bf3a2d5e19d0d20017eb02f1d04c20` | Fusionada; conservar adaptacions de main. |
| #838 · writer WEB–SIF | `2294b6a53b8c63a63d15b04d63a4830c9ca9afa6` / `9539fa74eddb3e400434df3e6d68ed56f3698fe5` | Fusionada; no és absent ni s'importa una altra còpia. |
| #879 · frontera rectificativa | `d760ec7afeef9246fb624a3485ecc8c07aa0c4f7` | Oberta/draft; no main. |
| #936 · client documental | `7291f73c1b5651a2d761671c300605195d5c8530` | Oberta/draft; no main. |
| #876 · consulta/documents | `e5e60fccc4840f25534ad1611792f58926ed67d7` | Oberta/draft; no main. |
| #939 · candidata conjunta i pantalla històrica | `ce7bb8e2028b85f27db951ac861b01e0de29b347` | Oberta/draft; 82 commits ahead i **247 behind** del tall auditat; base comuna `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`. |

La comparació de #939 és l'estat observat, no una instrucció de merge/rebase ni una reconciliació realitzada. Els dos HEAD i els deltes es mantenen diferenciats.

## Recorregut llegit, errors i recuperació

| Entrada/tram | Recorregut canònic i persistència | Error/recuperació i límit |
|---|---|---|
| Emissió interna | `POST /api/factures/issue.php` → `InternalApiAuthenticator` → `InternalInvoiceIssueScopeResolver` → `InternalInvoiceIssuePayloadPolicy` → `InvoiceService::issueInvoice`. | Mètodes diferents: 405. HMAC/actor/rol/clau/temps i nonce es validen al servidor. JSON/payload rebutjats no entren a la transacció fiscal; el nonce de seguretat pot haver quedat registrat. Autenticació HTTP real no provada. |
| Fronteres de negoci | La política rebutja AEAT aportat pel client, Redsys i la via UC-004. El validador exigeix imports exactes i classificació fiscal. | El defecte de rectificatives genèriques **encara existeix a main**; #879/#939 el cobreixen. No bloquejar les rectificatives legítimes dins del servei compartit. |
| Transacció | `TransactionRunner` → `createOrReuseInvoice`; locks de cobertura quan corresponen, número/any fiscal i cadena → `InvoiceRepository::createInvoiceGraph`. | Rollback en excepció. Els guards especialitzats no són una prova d'absència de doble cobertura en totes les variants comercials. MySQL i dues connexions no executats. |
| Graf fiscal | `factura`, `factura_linia`, `factura_registres` ALTA, `factura_registre_control`, `fiscal_chain_state`, `fiscal_queue`, `fact_rels`; snapshot congelat i hash abans de commit. | Número/any contrastats amb data d'emissió; canvi d'any durant la transacció rebutjat. L'IDPAG no és una garantia general de factura única. |
| Pagament/replay | Pagament inicial via `PaymentRepository`, `payment_transaction`/`payment_allocation`; data de moviment explícita. Replay compara hash complet i moviment original. | Clau repetida incompatible, hash absent o pagament desaparegut → conflicte; no inventar un pagament. Duplicate-key es recupera rellegint dins una transacció nova. Timeout posterior al commit: mateixa clau i negoci, nova signatura/nonce. No canviar la clau per forçar una emissió. |
| PDF | `InvoiceService::withPdfJob` assegura `document_job` en la transacció; `scripts/run-document-worker.php` → `FiscalDocumentJobProcessor`, snapshot congelat i custòdia privada. | Reutilitza PDF READY preexistent; lease/attempt protegeixen finalització, STALE/reintents/incidència terminal separats. Lectura estàtica, sense renderer ni crash. Respectat l'ajornament #696. |
| Descàrrega SIF | `intranet/ajax/alumnes/sifDocument.php` → `SifInternalDocumentClient` → `POST /api/documents/download.php` → `InvoiceDocumentAccessService` → `PrivateDocumentStore`; autorització sobre factura/relacions, estat, path/hash i auditoria. | Es permeten CREATED/READY/ARCHIVED segons servei; estat admès no prova bytes vàlids. Document buit acceptat al store de main: defecte reproduït, propietat #876/#939. Client IPv6/límit cURL: #936/#939, no corregit aquí. |
| WEB després del commit | Hook existent d'`InvoiceRepository` → `WebInvoiceRelationOutbox` només si flag exacta `1`; worker `scripts/sync-web-invoice-relations.php` → writer de `WEB.fact_rels`. | #838 ja és main. Fallada WEB es recupera amb outbox/lease/backoff/conflicte; mai amb una factura o CHARGE nous. Flags continuen apagats. Migració històrica informada com a poblada no es presenta com a pendent per notes antigues; la integritat de dades i el writer nou són comprovacions diferents. |
| AEAT | `fiscal_queue` persistent → `scripts/run-aeat-worker.php` → preflight, esquema, tipus, `SerialWorker`, certificat/transport i release gate productiu. | Estat d'emissió/pagament/PDF separat d'acceptació AEAT. No s'ha executat el worker ni el transport; no es declara acceptació/rebuig fiscal validat. |
| Avisos | Productors comercials/outbox separats; consumer llegit `scripts/process-course-notification-outbox.php` i `NotificationOutboxDeliveryService`. | No hi ha SMTP universal implícit a `issueInvoice`. PENDING es reclama; SENT no es reenvia; SENDING ambigu i FAILED exigeixen revisió. Errors de correu no autoritzen repetir emissió/cobrament. No s'ha enviat cap correu. |
| Pantalla/lectura històrica | `alumnes-factura.php` → gate → sessió/context/rol → cercadors SIF i WEB/GESTIO separats; UC-005 és capacitat opcional i segregada. | Main continua incomplet i 503 per defecte. #939 aporta helper, modals i lector històric; no són main. La sortida PDF històrica de #939 és 405/410: **la descàrrega històrica custodiada continua absent**. |

## Comparació i consolidació per fitxer

L'evidència inclou els **42 prerequisits directes** del gate de main amb SHA `main`/`codi-drive`/`original` i SHA de #939 quan existeix, classificats individualment. No es confon «diferent» amb «incorrecte»: els dos AJAX mutadors tenen substitució deliberada 410, el JS staged elimina la cancel·lació, els clients tenen controls nous. La comparació íntegra del JS real contra `codi-drive` passa l'auditor de transformació exacta tant a main com a #939; tots dos retornen exit **3 / NO_GO_PENDING_UI_E2E**, tal com exigeix el seu contracte.

| Resultat dels 42 fitxers | Quantitat | Significat |
|---|---:|---|
| Ja consolidat | 10 | Blob canònic igual a codi-drive; no certifica desplegament. |
| Adaptat | 16 | Font canònica llegida i diferenciada; conservar millores actuals. |
| Substituït | 3 | Dos tombstones integrats i `js/general.js` substituït a la candidata per helper específic; aquest últim encara no és main. |
| Pendent de promoció | 3 | Dos modals i `descarregaFactura.php`, propietat #939. No copiar els originals. |
| Pendent de determinar | 10 | SHA/presència contrastats, sense lectura semàntica completa en aquesta passada; inclou el monòlit Intranet. No certificar-los en bloc. |

Main té **4/42 absències**: els dos modals, PDF llegat i `js/general.js`. #939 canvia el requisit general pel helper específic i incorpora el lector (43 fitxers en lectura / 45 amb UC-005); els tests de fixtures no equivalen a validar una instal·lació real. `Intranet.php` existeix a main. `original/` només s'ha llegit; no s'ha desenvolupat a `codi-drive/`.

El core fiscal sota `sif/src/` és canònic i ja desenvolupat: política, validador, servei, repositori, transacció, idempotència, any, snapshot, PDF i document reader consten amb blobs exactes al manifest. No hi ha una còpia `sif/src` homòloga a les arrels de contrast consultades que s'hagi de restaurar. No es promocionen els adaptadors comercials PAY per semblança de nom; són dependències de les UC productores.

**Únic canvi executable propi:** `sif/tests/run-uc001-reviewed-tests.php` comprova `mb_strlen` abans del primer test i abans de qualsevol `TestDatabase::connect`. Sense mbstring retorna `infrastructure_error`, zero casos i exit 1. Abans retornava 64 PASS i 2 FAIL funcionals aparents; un d'aquests errors amagava l'Error d'extensió sota una expectativa de SifException. No s'afegeix cap polyfill ni s'altera la validació de producció. Cap asserció existent eliminada o suavitzada. L'arxiu no figura al delta de #879/#936/#876/#939; la cerca de PR obertes pel nom no ha trobat una altra propietària.

## Proves d'aquesta passada

PHP **8.3.6**, Node **24.19.0**. Fonts seleccionades descarregades amb connector, **185 registres de font verificats byte a byte per Git blob SHA** abans de modificar el runner. No és un checkout Git complet. La candidata de prova combina fitxers canviats de #939 amb dependències exactes del main revisat; és una comprovació offline d'aquest overlay, **no** una reconciliació de la branca ni una prova de tot el seu HEAD.

| Ordre / font | Resultat real |
|---|---|
| `bash intranet/tests/run-uc001-boundary.sh` · main | **PASS**, 349 comprovacions + 9 casos CLI; 26 lints. |
| `php sif/tests/run-uc001-reviewed-tests.php --unit` · main abans del canvi | Exit 1; 64 PASS, 2 errors deguts a mbstring absent. **BLOQUEIG D'ENTORN**, no 2 bugs fiscals. |
| `bash sif/tests/run-uc001-integrated-no-db.sh` · overlay #939/main | **PASS**, script íntegre, exit 0: política 11; writer fake-PDO 4; projector; UC-007 52; boundary històric 21; preflight 83; assets 43; presenter fake 12; llista fake 8; HTTP local 6+14; destins 12; cURL fake 4; JS 14+12; 31 lints (29 fitxers del bucle i dos lints repetits) i sintaxi Node. |
| `bash intranet/tests/run-uc001-boundary.sh` · overlay | **PASS**, 355 comprovacions inicials i extensions del runner. Solapa amb la bateria anterior; no sumar com a cobertura única. |
| Tests #939 sobre política original de main | **FAIL esperat**, 8 PASS / 3 FAIL, exit 1: defecte de frontera encara present; #879/#939. No s'ha emès cap factura. |
| Runner UC-007 #939 sobre store/proxy originals de main | **FAIL esperat**, 24 PASS / 28 FAIL, exit 1: tres famílies de defectes ja cobertes per #876/#939. Inclou warning de conversió array a string. |
| Auditor CLI del JS real main i #939 | Sense blockers estàtics; **exit 3 esperat / NO-GO**, no exit 0 d'alliberament. |
| Runner propi corregit: lint, `--unit`, `--mysql`, argument invàlid | Lint **PASS**. Sense mbstring: unit/mysql retornen infraestructura, 0 tests, exit 1; argument invàlid exit 2. No s'ha connectat MySQL. |

Logs originals i JSON al directori d'evidències enllaçat. La instal·lació local de mbstring no s'ha pogut completar; no s'ha falsejat amb una implementació substitutiva. La branca amb el runner corregit encara requereix executar els 66 mètodes amb l'extensió nativa disponible.

**CI remota consultada de #939:** run `38840182443`, job `116778235386`, `failure`, `steps=null`. Això no acredita tests PHP fallits ni CI PASS. La bateria local és evidència separada.

## Pendents, propietàries i següents verificacions

- **Codi pendent d'integrar:** #879/#936/#876 i pantalla de #939. No es creen implementacions competidores ni es toquen els seus fitxers. Reconciliar #939 amb main preservant els 247 commits nous abans d'atribuir-li compatibilitat d'integració; aquests PASS no resolen tota la divergència.
- **Funcionalitat absent confirmada:** descàrrega de PDF històric amb correspondència real a bytes custodiats verificables. El 410 de #939 és una retirada segura, no un lliurament d'aquesta funció. No restaurar `generaFactura`/Dompdf ni inventar `document_id` des de factura relacionada.
- **Contrast pendent:** 10 dependències de pantalla marcades individualment; compatibilitat completa dels productors i cobertura sota concurrència per cada variant. No exigir la intranet sencera com a bloqueig indiscriminat de P1 WEB–PAY–SIF.
- **Configuració/dades:** PHP amb mbstring i pdo_mysql; connexions WEB/GESTIO/SIF del mateix entorn i permisos mínims; custòdia privada i hashes; migracions existents inventariades; configuració de HMAC/rols/release i pins només amb autorització corresponent. Aquesta passada no inspecciona les BDs reals ni canvia flags.
- **NO EXECUTAT:** MySQL8 real amb rollback, dues connexions, replay/timeout i canvi d'any; sessió/rol refrescat/revocació i HMAC reals; navegador; PDF/QR/custòdia/worker; SMTP/Redsys/AEAT; E2E DEV/TEST i hosting. No convertir HTTP amb ACL/BD fake en acceptació real.
- **Ajornaments preservats:** #696/crash-PDF requereix el seu TEST exclusiu i prerequisits previs; no s'executa. Tampoc es reprenen per inferència REGAL o UC-014a aparcats.

**Lliurament:** documentació i evidència noves + correcció del runner publicables en una PR pròpia acotada. DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVAT pel camí d'error d'infraestructura; integració, qualificació fiscal, dades, verificació d'entorn i desplegament pendents. **Cap merge, FTP, desplegament, migració de BD ni activació de flags. UC-001 no es declara acabada.**
