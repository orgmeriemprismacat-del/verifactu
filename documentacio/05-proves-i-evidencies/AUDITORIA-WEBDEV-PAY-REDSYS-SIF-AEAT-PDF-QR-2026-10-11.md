# Auditoria transversal WEB-DEV → PAY → Redsys → SIF → AEAT → factura/PDF/QR

Data del tall: 11/10/2026. Baseline: `main@4a0e1db4b320e97880f26c7387fff7ca58b182c9`.
Autorització: petició expressa de Meriem d'auditar tot el procediment i les PR que s'estan unificant.
Estat: **AUDITORIA ESTÀTICA TRANSVERSAL + PROVA JS ACOTADA. NO ACREDITA E2E NI HOSTING.**
Aquest informe no modifica cap regla aprovada, no fusiona PR funcionals ni activa cap entorn.

## 1. Resultat executiu

El repositori conté un nucli fiscal substancial: emissió transaccional, numeració/cadena central, mapper fiscal des d'un snapshot immutable, cobraments i assignacions, callback curt, worker amb fencing, cua AEAT serial, evidència request/response i custòdia documental amb verificació de hash. **Encara no està tancat el procediment executable complet des del navegador fins al PDF descarregable i l'AEAT real.**

Els buits principals observats són:
1. el checkout canònic de curs continua preparant l'ordre i callback legacy; activar els seus flags de cutover el bloqueja, no el connecta al nou servei;
2. la via general d'emissió/cobrament auditada no encua el PDF automàticament;
3. el ledger AEAT de main fixa `ENVIRONMENT=preproduction`, inclòs quan el transport productiu està autoritzat;
4. el guard de font de rectificativa existeix però el worker fiscal no el crida;
5. les correccions de referències externes/savepoints, carrera DS_ORDER i journal OPEN dels tres workers són encara candidates;
6. la recuperació de PDF després d'escriure però abans de completar pot entrar en conflicte perquè tFPDF posa l'hora actual als bytes;
7. packs i grups no tenen el mateix contracte d'emissió de fraccions que el curs normal/AP.

**#655 està fusionada**, commit 4a0e1db4b320e97880f26c7387fff7ca58b182c9. Els 264 PASS locals que documenta són evidència històrica del seu abast (15 integració + 176 regressions + 73 pures); aquesta auditoria no els ha repetit ni els estén a PDF/QR, AEAT real, navegador o hosting.

## 2. Fonts i mètode

Llegits AGENTS.md, README del repo, WEB i SIF, índex documental, registre canònic, protocol de decisions i decisions de fraccionament. Decisions aplicables: DEC-GOV-2026-10-11-01, DEC-FRAC-2026-10-11-01..06 i DEC-INT-FRAC-2026-10-11-01..04. Es respecta F3 fora d'abast segons DEC-AEAT-F3-2026-10-04.

S'ha consultat l'inventari de PR obertes, metadades i diff de 27 PR relacionades; s'han llegit íntegrament 16 fitxers candidats seleccionats i 133 fitxers de la baseline localitzats al circuit (codi, configuració, migracions i proves). El nombre de fitxers recuperats **no significa revisió semàntica exhaustiva de cada línia de tot el repositori**.

Comparació dirigida de fitxers entre main i caps de PR: checkout #578/#227, worker fiscal #541/#615, intents #652, pagaments #657, ledger #313 i conciliació #316. Comparació Git main↔head per #578/#227/#652/#657/#615/#541/#313. Les conclusions funcionals es recolzen en lectura de codi; les descripcions de PR serveixen de context, no de prova d'execució.

Les consultes de main a l'inici i al final d'aquest tall retornen el mateix SHA. Qualsevol merge posterior exigeix revalidar els deltes afectats.

**Executat aquí:** `node web/tests/pay_domain_frontend_test.cjs` amb Node v24.19.0 → exit 0, PASS. S'ha usat la prova original de main i els seus bundles recuperats, sense reescriure-la. Comprova helpers de dominis, rebuig de rutes insegures, vuit iniciadors amb dobles DOM/AJAX, POST de pack, cache versions i retorns same-origin.

**No executat aquí:** PHP/lint (PHP no instal·lat), MySQL, concurrència real, HTTP/navegador sobre hosting, cron/supervisor, Redsys TEST, AEAT TEST/PROD, render/decodificació del PDF real, migracions al servidor. No s'han consultat credencials ni escrit sobre bases de dades.

## 3. Matriu real del procediment

| Etapa | Implementació a main | PR/pendents relacionats | Evidència i límit |
| --- | --- | --- | --- |
| WEB-DEV → PAY-DEV | Helpers PHP/JS, router allowlist i runtime privat | #578, #612, #558 | JS acotat PASS; overlay requereix una release prèvia completa i configuració física |
| Checkout curs | Gates legacy + API SIF course-intent disponible | #227, #211; #655 ja integrada | Falta connexió canònica del navegador al nou intent |
| Checkout pack | Snapshot, stager, intent i comprovació del contracte retornat | #216/#271, #627, #652 | Camí automàtic exigeix pagament complet; no E2E de fraccions |
| Checkout grup | Intent amb flag i obligació comercial; cobrament posterior sobre factura existent | #210/#240, #627/#633 | No equival a factura per fracció no coberta; atribució quantitativa pendent al camí revisat |
| Callback Redsys | POST, signatura, comerç, moneda, terminal/import, notificació + job transaccionals | #227, #211 | Caducitat/callback tardà no comprovats al receptor canònic revisat |
| Worker Redsys | Claims amb worker/attempt, reintents, estat terminal amb UUID factura/pagament | #615 | PROCESSED significa èxit del processador, no PDF ni AEAT acceptat |
| Curs normal/AP | Receipt mixt/multifactura atòmic; un CHARGE per ordre; fiscalització del descobert | #655 fusionada | Proves locals documentades a #655; PRE/PDF/AEAT no coberts |
| Facturació central | Seqüència + cadena + snapshot + queue en transacció | #180/#229 històriques, #501 parcialment solapada | Mapper canònic ja rebutja causa absent; no restaurar mapper antic |
| Cobraments/idempotència | Hash de payload, referències externes, saldo/guards | #657, #652 | Referències múltiples, callbacks en transacció externa i carreres exigeixen proves |
| Cua fiscal | Ordre global; claim token; REVIEW davant resultat incert | #313/#316/#324, #541/#615 | No és una cua de prioritat comercial; cron i estat real no acreditats |
| Transport AEAT | mTLS, TEST/PROD exactes, gate productiu, XML/evidència privada | #313/#316/#324 | Ledger de main fixa preproduction; prova certificat no és enviament acceptat |
| PDF | Snapshot ALTA verificat + worker idempotent | #317/#343, #615 | Connector automàtic general absent al camí revisat; UC-004 sí disposa d'ensurePdf |
| QR | URL RFC3986 UTF-8, M, 35 mm per defecte, etiqueta/legenda | #180 històrica | Decoder opcional; falta lectura del QR dins del PDF final del hosting |
| Custòdia/descàrrega | Publicació immutable, SHA després de relectura, ACL + hash + audit | #317/#343/#645 | Configuració/permissions/backups i accés efectiu pendents |

## 4. Troballes prioritzades

P1 = bloqueja donar per complet o activar el circuit afectat. P2 = coherència/robustesa/verificació pendent. Una troballa estàtica no és una incidència observada en producció.

### AUD-WEBPAY-01 · P1 · El checkout de curs no consumeix el nou intent

[web/pagina_efectuar_pagament_automatic.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/web/pagina_efectuar_pagament_automatic.php) té aquesta semàntica:
- flag de cutover fals: ordre `random_int`, MerchantURL `/realitzaPagamentAutomatic.php`, preparació legacy;
- cutover cert i drenatge fals: HTTP 503;
- cutover cert i drenatge cert: HTTP 410.

No hi ha aquí una crida a `course-intent.php` ni a un client que reutilitzi la resposta SIF. En canvi, l'API i `RedsysCoursePaymentIntentService` existeixen. [#655](https://github.com/orgmeriemprismacat-del/verifactu/pull/655) tanca la liquidació fiscal del worker, **no aquesta connexió del navegador**. [#578](https://github.com/orgmeriemprismacat-del/verifactu/pull/578) conserva aquesta mateixa semàntica en la còpia checkout-legacy. [#227](https://github.com/orgmeriemprismacat-del/verifactu/pull/227) és l'antecedent candidat, amb codi a codi-drive que cal promocionar selectivament.

Acceptació: doble submit/retry reutilitza l'intent i DS_ORDER, imports/facturació/titularitat es reconstrueixen al servidor, token/CSRF/TTL verificats, callback exacte SIF, cap preparació legacy nova després del cutover i ordre antiga drenada amb evidència.

### AUD-DOC-02 · P1 · Falta el connector general emissió → cua PDF

[sif/src/Repository/InvoiceRepository.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/src/Repository/InvoiceRepository.php) insereix factura/línies/registres/control/cadena/fiscal_queue/relacions; [sif/src/Service/InvoiceService.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/src/Service/InvoiceService.php) no encua `DocumentJobRepository`.
Els serveis Redsys curs/pack/grup i serveis manuals llegits tampoc ho fan. La prova `IssueInvoiceTest` admet `status.document=null`.

[sif/src/Service/InvoiceBeforePaymentService.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/src/Service/InvoiceBeforePaymentService.php) i [sif/src/Service/InvoiceBeforePaymentDocumentQueueService.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/src/Service/InvoiceBeforePaymentDocumentQueueService.php) sí encuen PDF en UC-004, després del commit i amb estat d'error independent. Aquest connector específic no cobreix la resta de factures.

Conseqüència: es pot completar un cobrament/emissió sense que `run-document-worker.php` tingui cap job per a aquella factura. Tenir renderer i worker no prova generació automàtica.
Acceptació: connector comú durable i idempotent, recuperació de factures sense job, retry sense factura nova, un job per factura/tipus/versió, estat PDF visible i descàrrega autoritzada. No fer dependre el callback bancari d'un render síncron.

### AUD-AEAT-03 · P1 · Ledger TEST/PROD incorrecte en main

[sif/src/Repository/AeatSubmissionAttemptRepository.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/src/Repository/AeatSubmissionAttemptRepository.php) escriu literalment `preproduction` en `begin()`.
[sif/src/Aeat/SerialWorker.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/src/Aeat/SerialWorker.php) instancia el repositori sense context de destí ni release. El transport, en canvi, suporta producció amb gate i desa metadata productiva al bundle.

Conseqüència: un enviament productiu autoritzat pot quedar amb bundle PROD i ledger PRE. No afirmar que el gate productiu resol la traçabilitat del ledger.
[#313](https://github.com/orgmeriemprismacat-del/verifactu/pull/313) proposa migració RELEASE_ID i propagació del context; [#316](https://github.com/orgmeriemprismacat-del/verifactu/pull/316) comprova coincidència de bundle/ledger/endpoint/release; [#324](https://github.com/orgmeriemprismacat-del/verifactu/pull/324) amplia preflight/read model.

Acceptació: preservar gates actuals, portar aquests deltes sobre main, comprovar migració física, TEST sense release, PROD amb release coherent, rebuig explícit de bundle TEST aplicat a intent PROD.

### AUD-AEAT-04 · P1 · Guard de rectificativa existeix, però no es crida al worker

[sif/src/Service/RectificationSourceAeatSendGuard.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/src/Service/RectificationSourceAeatSendGuard.php) existeix.
[sif/src/Service/FiscalQueueProcessor.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/src/Service/FiscalQueueProcessor.php) passa de `assertImmutablePayload` a crear intent i enviar; no crida `assertSendable`.

[#381](https://github.com/orgmeriemprismacat-del/verifactu/pull/381) i [#541](https://github.com/orgmeriemprismacat-del/verifactu/pull/541) proposen la connexió abans de l'intent/HTTP, amb REVIEW i incidència diferenciant error fiscal i fallada tècnica. El delta de #541 llegit no s'ha integrat a main. Això és independent que el productor de rectificatives tingui els seus propis guards.

Acceptació: aplicar el guard al worker real, zero intents remots si falla, comprovar tots els originals en cas multioriginal (el guard revisat selecciona el primer vincle amb LIMIT 1), idempotència, compatibilitat dels productors/auditories i tests amb rebuig/canvi de fingerprint.

### AUD-IDEMP-05 · P1 · Referències externes i transaccions reentrants

[sif/src/Repository/PaymentRepository.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/src/Repository/PaymentRepository.php) selecciona una referència prioritària i `findByExternalReceipt` pot persistir un claim abans de validar tota l'equivalència econòmica. [sif/src/Service/PaymentService.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/src/Service/PaymentService.php) té camí `registerPaymentInTransaction` sense savepoint local per desfer un intent parcial si un caller captura l'excepció i continua la transacció externa.

[#657](https://github.com/orgmeriemprismacat-del/verifactu/pull/657) llegeix les referències múltiples sense mutar, contrasta semàntica d'assignació i crea savepoints per create/reuse/callback. El diff dirigit preserva els guards de saldo/fraccions de main, però encara requereix reconciliació/proves combinades amb #655.

Acceptació: referències contradictòries 409 sense claims nous, aliases històrics coherents, rollback del callback sense conservar pagament/assignacions/audit parcial, replay v1 i mixt #655 intactes, concurrència real amb dues connexions.

### AUD-IDEMP-06 · P2 · Carrera de creació DS_ORDER

[sif/src/Service/RedsysPaymentIntentService.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/src/Service/RedsysPaymentIntentService.php) fa SELECT i després INSERT sense recuperació de duplicate key en aquest punt. Dues peticions que no veuen la fila poden competir; la UNIQUE evita dues files, però la perdedora pot fallar en lloc de reutilitzar.

[#652](https://github.com/orgmeriemprismacat-del/verifactu/pull/652) recupera exclusivament MySQL 23000/1062, fa lectura bloquejant del guanyador i compara `sameIntent`. El diff llegit conserva la suma PACK en cèntims de main.
Això **no** garanteix que dues ordres diferents per a una mateixa inscripció quedin deduplicades: cal conservar els locks de negoci del servei específic.

### AUD-CALLBACK-07 · P1 · Caducitat i callback autoritzat tardà

[sif/src/Service/RedsysCallbackService.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/src/Service/RedsysCallbackService.php) comprova ordre/import/moneda/terminal i encua els VALIDATED; no contrasta EXPIRES_AT en aquesta recepció.
El candidat #227 té camí CURS tardà → notificació REVIEW + incidència, sense job fiscal. Es manté com a proposta; no copiar tot el seu receptor antic sobre main.

Acceptació: distingir callback duplicat ja liquidat, ordre expirada encara no liquidada i resultat KO; conservar el cobrament signat per conciliació, evitar nova intenció que amagui deute/cobrament anterior, no emetre a partir de dades no fiables. No confondre data bancària signada (#655) amb data d'arribada o caducitat del token del navegador.

### AUD-PACKGRUP-08 · P1 · Contracte de fraccions diferent entre canals

PACK: `RedsysPaymentIntentService::validatePackSnapshot` exigeix suma de línies=expected_amount; `PackPaymentCommercialStager` exigeix net=expectedAmount; `RedsysPackInvoiceService` exigeix factura=cobrament. El camí és de pagament complet.

GRUP: `RedsysGroupInvoiceService` reutilitza UUID_FACTURA de l'obligació i registra cobraments posteriors. La primera factura es construeix des del total de línies. Pot encaixar amb una factura prèvia obligatòria, però no és demostració de la regla general factura per fracció no coberta per a tots els destinataris.

#655 limita expressament l'activació a curs normal/AP; no activa packs/grups/USOC. [#627](https://github.com/orgmeriemprismacat-del/verifactu/pull/627) és un planner pur, sense persistència/bloqueig ni adaptació completa del checkout. [#240](https://github.com/orgmeriemprismacat-del/verifactu/pull/240) manté el model factura única de grup i s'ha de contrastar amb la decisió posterior, no fusionar com a universal.

Acceptació: decidir/aplicar cobertura real per canal i destinatari sense inventar una nova regla, un CHARGE per rebut, assignació exacta factura/línia/inscripció/titular, fraccions successives i mixtes, rollback i compensacions.

### AUD-FUNDS-09 · P1 · Atribució de pagaments compartits incompleta

El worker de curs usa `CourseEnrollmentFundAllocationService`; PACK usa `PackEnrollmentFundAllocationService` després del commit fiscal. El worker de grup instanciat a main no incorpora el connector de fons per participant que descriu #210.

Els planners/adapters de grup existents no acrediten que el procés real els cridi. [#629](https://github.com/orgmeriemprismacat-del/verifactu/pull/629) és rellevant per evitar reconstruir l'import íntegre d'una factura compartida per cada alumne; [#633](https://github.com/orgmeriemprismacat-del/verifactu/pull/633) és només taula/repositori de lock, no integració bilateral amb empresa i Redsys.

Acceptació: suma per UUID_PAYMENT=assignacions fiscals=lots d'origen; reintents post-commit no dupliquen lots; atribució quantitativa obligatòria en factures compartides; titularitat no deduïda del pagador; baixes/canvis/refunds conserven origen. La verificació E2E d'aquest cicle continua pendent.

### AUD-INCIDENT-10 · P2 · Journal OPEN no uniforme als workers

Els tres productors revisats usen `openDetailed`. Main ja disposa d'`IncidentRepository::openDetailedWithJournal`, que crea incidència + acció OPEN en transacció i evita repetir journal quan reutilitza.
[#615](https://github.com/orgmeriemprismacat-del/verifactu/pull/615) canvia les crides dels tres workers; el seu delta fiscal és localitzat i compatible conceptualment amb #541, però cal una sola versió reconciliada de FiscalQueueProcessor.
Limitació: no repara per si sola incidents antics ja oberts sense journal; la via reutilitzada no afegeix OPEN retroactivament.

### AUD-RUNTIME-11 · P1 · WEB/PAY és overlay, no release autònoma

[sif/public/pay-web.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/public/pay-web.php) exigeix `SIF_PAY_WEB_ROOT` privat, resolució realpath i fitxer allowlisted. [sif/scripts/build-pay-dev-overlay.cjs](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/scripts/build-pay-dev-overlay.cjs) declara `readyToActivate=false` i necessita una release prèvia amb dependències.

`web/` no inclou tota la connexió legacy/classes/templates utilitzades. #578 proposa un overlay i dependències, però el checkout de curs copiat continua antic i algunes URLs d'assets llegides apunten a www.prisma.cat.
`ConnectionFactory` no valida per si sola que el DSN correspongui a l'entorn; el mapa documental no prova configuració física.

Acceptació al hosting: htdocs/public com DocumentRoot, private/config i private/documents fora d'HTTP, runtime complet revisat, web_dev/sif_dev/gestio_dev segons funció i mapatge explícit, sense PROD accidental, migracions/índexs inventariats read-only. No reinstal·lar sif_dev per assumir que li falta tot.

### AUD-PRIVACY-12 · P1 · Tokens i tercers a PAY

Les plantilles canòniques de pagament llegides carreguen GTM/gtag; Referrer-Policy evita referrers, però un script que s'executa dins la pàgina pot observar-ne URL/DOM. No s'ha demostrat exfiltració.
[#271](https://github.com/orgmeriemprismacat-del/verifactu/pull/271) proposa fragment/POST→cookie HttpOnly i URL neta, però modifica codi-drive/web-actual, no la font canònica actual.
[#612](https://github.com/orgmeriemprismacat-del/verifactu/pull/612) canvia Font Awesome i preserva els carregadors d'analítica; el seu propi text marca aquest pendent. `PayCheckoutRemoteScriptAudit` de main bloqueja scripts remots fora de l'allowlist, que no inclou GTM.

Acceptació: contracte de tokens/TTL/propòsit, cap bearer/PII a page_location o analytics, revisió del DOM i peticions del navegador, promoció canònica dels productors/consumidors, prova de preflight sobre la release real. L'optimització d'icones no resol aquest circuit.

### AUD-QR-13 · P2 · Generar PNG/PDF no acredita decodificació final

`VerifactuFiscalPdfRenderer` exigeix M, PNG i %PDF; no decodifica el QR.
`VerifactuDocumentRuntimeVerifier` retorna `ok=true` amb `qr_decode_round_trip=null` si no hi ha decoder. És un estat parcial conegut, no PASS de lectura.

Acceptació: rasteritzar/obrir el PDF final, decodificar amb lector independent, comparar URL exacta i mida efectiva de 30–40 mm, prova UTF-8 i número/total de factura, multipàgina/rectificativa. Les factories de main ja ofereixen tfpdf + PHP QR i hi ha vendor versionat; els errors històrics de Dompdf/qrencode no són prova que encara faltin aquestes alternatives.

### AUD-QR-14 · P2 · Normalització permissiva en URL QR

`AeatInvoiceQrUrlBuilder::amount` usa `is_numeric` + float/number_format, i `date` usa createFromFormat sense comprovar que la data no s'hagi normalitzat.
Els imports/data ordinàriament venen del snapshot persistit i validat; no s'ha demostrat QR incorrecte per un cobrament de main. Risc de contracte: entrada amb subcèntims/notació científica o data impossible pot normalitzar-se silenciosament.

Acceptació: decimals exactes i validació de data per round-trip, errors explícits, preservar format canònic actual de números enters/negatius i prova de límits.

### AUD-PDF-15 · P2 · DEV pot emetre una factura no imprimible

`FiscalSnapshotFactory` només exigeix tota l'adreça del destinatari/emissor en entorns qualificats PRE/PROD; el renderer de PDF complet F1 exigeix camps també a DEV.
Conseqüència: una fixture incompleta pot emetre a DEV i després fallar el PDF. Això no s'ha d'atribuir automàticament a permisos/Dompdf.
Acceptació: fixtures DEV completes per al circuit E2E i prevalidació coherent abans d'emetre. Preservar la identitat de l'emissor del snapshot, no substitució amb config actual.

### AUD-PDF-16 · P1 · Reintent post-escriptura amb PDF no determinista

`FiscalDocumentJobProcessor::processNext` sempre torna a renderitzar abans de `writeVerified`. La clau de custòdia depèn de UUID_FACTURA/tipus/versió/UUID_JOB i es manté al reintent. `PrivateDocumentWriter::existingResult` exigeix que els bytes/hash nous siguin exactament els ja publicats.

En el motor real per defecte, `TfpdfPdfEngine` no fixa una data determinista. El vendor versionat `sif/vendor/tfpdf/tfpdf.php` assigna `CreationDate = time()` i la desa a la metadata del PDF. Per tant, si hi ha caiguda després de publicar el fitxer i abans de registrar/completar el job, un reintent en un segon posterior produeix bytes diferents i entra en conflicte amb la mateixa clau immutable.

És una **deducció estàtica concreta**, no una fallada executada aquí. No proposa relaxar el hash o sobreescriure el PDF custodiat.
Acceptació: prova amb tFPDF real, primera escriptura correcta + fallada de commit, rellotge posterior + retry; ha de recuperar els bytes originals verificats o generar bytes deterministes des del snapshot, completar la metadata/job una vegada i mantenir el mateix SHA. Cal tractar igualment la cursa entre dues leases i comprovar Dompdf si s'activa.

## 5. Cues, prioritat i recuperació

| Cua | Selecció real | Protecció/retry | Implicació |
| --- | --- | --- | --- |
| Redsys | AVAILABLE_AT, ID; claim transaccional; target DS_ORDER | LOCKED_BY + ATTEMPTS; delays 1/5/15/60 min; incidents per conflictes o esgotament | No hi ha prioritat comercial explícita al selector revisat. Un error no ha de desaparèixer sota PROCESSED |
| Documents | CREATED_AT, ID, elegibles; SKIP LOCKED | UUID_JOB/ATTEMPTS; lease; immutable output + hash; ERROR terminal | Paral·lelitzable; PDFs no encuats no es generen |
| AEAT | primer ID amb STATUS<>SENT, sota worker serial | CLAIM_TOKEN; hash immutable; RETRY/due; UNCERTAIN/lease caducat→REVIEW | No saltar REVIEW/DEAD_LETTER/retry no vençut per accelerar altres factures |
| Notificacions | claim individual outbox | SENDING ambigu exigeix revisió, no SMTP automàtic duplicat | No és acreditació que el correu hagi arribat; worker/delivery real pendent |

`SENT` de cua AEAT significa transport finalitzat, també per REJECTED; no és equivalent a ACCEPTED. `PROCESSED` Redsys tampoc certifica PDF READY ni resposta AEAT.

No s'ha trobat en els selectors revisats una cua comuna de prioritat CURS/PACK/GRUP/PDF/AEAT. Si “cua de prioritats” vol dir ordre de desenvolupament/integració, veure secció 7; si vol dir ordre operatiu del hosting, falta evidència de scheduler i dimensionament real. No s'aprova crear un scheduler nou per aquest informe.

## 6. PR candidates i risc de regressió

| PR | Resultat del contrast | Tractament recomanat |
| --- | --- | --- |
| #655 | Fusionada; receipt mixt/multifactura de curs/AP | Preservar codi, migració i evidència; no restaurar #622/#628/#631 |
| #652 | Delta DS_ORDER localitzat; conserva PACK cents | Reconciliar i provar concurrència; no és E2E complet |
| #657 | Deltes idempotència/aliases/savepoints sobre serveis actuals | Validar conjuntament amb #655; prioritat alta |
| #615 | Journal dels tres workers; delta fiscal de 4 crides | Reconciliar amb #541; provar incidents/replay |
| #541 / #381 | Guard de font abans d'intent remot | Unificar una via; comprovar multioriginal i productors |
| #313 → #316 / #324 | Ledger/release, conciliació i preflight | Extreure deltes, preservar gates/evidence actuals; no importar baseline antiga |
| #227 / #211 / #156 | Checkout/recepció/coverage històrics | Recuperació selectiva; #227 conté codi-drive; preservar settlement #655 |
| #578 | Overlay canònic/diferenciació carpetes | Reconciliar amb main; no és solució del checkout curs ni release completa |
| #612 | Icones/bundles, analítica intacta | Separar validació visual del gate de tokens/privacy |
| #216 / #271 | Tokens PACK/GRUP i privacitat | Promocionar només productor/consumidor pertinent a fonts canòniques |
| #210 / #240 / #147 | Grups/participants/obligació única | Revalidar contracte contra decisions de fraccionament actuals |
| #627 | Planner econòmic pur | Integrar després el lector/locks/persistència/adapters; no anunciar fraccionament resolt |
| #629 / #633 | Lots d'origen / lock empresa-Redsys preparat | Verificar connectors, multifactura i efecte real al ledger |
| #317 → #343 | Backend documental + UI UC-004 | Integració combinada i ACL/polling/download al hosting |
| #645 | Lectura família fiscal/ACL candidats | Extracció de funcions; no substituir InvoiceReadRepository actual en bloc |
| #180 / #229 / #501 | Propostes antigues amb mapper/fiscalitat | Gran part central ja a main; auditar cada delta abans de tornar-lo a portar |
| #558 | Taules/bridge DEV/històric | Inventari físic; no deduir importació de dades ni migracions per una PR |

Comparació de gràfics de commits al tall (ahead/behind no mesura per si sola el nombre de correccions pendents):

| PR | Ahead | Behind | Estat |
| --- | ---: | ---: | --- |
| #578 | 135 | 67 | diverged |
| #227 | 197 | 822 | diverged |
| #652 | 1 | 9 | diverged |
| #657 | 11 | 7 | diverged |
| #615 | 11 | 35 | diverged |
| #541 | 2 | 246 | diverged |
| #313 | 30 | 499 | diverged |

No hi ha recomanació de fusionar íntegrament una branca només perquè la seva descripció digui “neta”, “reconciliada” o “main actual”: són afirmacions datades. La prova és el delta contra aquesta baseline.

## 7. Ordre de treball proposat (no decisió nova aprovada)

1. **Congelar els deltes d'integració sobre main després de #655:** inventari de codi/DDL, preserving tests i contractes de fraccions.
2. **Idempotència base:** #657 + #652 amb regressions de receipts mixtos, manual i PACK; scopes/locks coherents.
3. **Tancar entrada web del curs:** portar deltes mínims de #227/#211 a font canònica; token/privadesa, intent i callback SIF; preservar drenatge d'ordres antigues.
4. **Connectar PDF de totes les emissions:** job durable/idempotent, recuperació i estat/descàrrega; validar conjuntament #317/#343 quan aplica.
5. **AEAT:** deltes #313/#316/#324 + guard #541, mantenint ordre serial, release i evidència. Combinar #615 al mateix worker final.
6. **PACK/GRUP/manual compartit:** #627 i atribució real; revisar #240 davant les decisions vigents, incorporar #629/#633 quan pertoqui.
7. **Release DEV i E2E PRE real:** manifest complet, preflights físics, ordres/test AEAT, PDF/QR i evidència del SHA final.

L'absència de runner a Actions és una incidència coneguda. No repetir-ho com a veto nou ni donar verd fictici. Qualsevol via alternativa ha d'executar els tests pertinents al SHA final i deixar resultat/versionat; DEC-INT-FRAC-...-04 és específica de #655, no una dispensa universal de proves.

## 8. Bateria pendent per tancar tot el procediment

| Escenari | Resultat exigible |
| --- | --- |
| Curs normal / AP amb preu net congelat | Intenció autoritativa, rebut exacte, línia curs/descompte, factura pel descobert |
| 50+40 abans/després de començar | Dos rebuts; cobertura corresponent; deute restant coherent; cap factura fictícia per inici/final |
| Factura prèvia completa | Cobraments sobre la cobertura existent; zero factures duplicades |
| Mixt 30 existent + 20 nou / multifactura | Un CHARGE; assignacions exactes; nova factura només de 20; rollback total |
| Doble clic/retry/ordre concurrent | DS_ORDER/intenció reutilitzats quan equivalen; 409 sense efectes quan divergeixen |
| Callback duplicat/KO/firma/comerç/import invàlids | Sense emissió/cobrament nou indegut; errors registrats sense PII |
| Callback tardà/expirat i data signada absent | REVIEW o bloqueig traçable segons contracte; cap data bancària inventada |
| Worker cau abans/després del commit | Recuperació idempotent; cap UUID_PAYMENT/factura/lot duplicat; fencing del worker antic |
| Pack/grup/manual diversos alumnes/pagadors | Distribució per factura/línia/inscripció/titular; totals exactes; sense atribució íntegra per cada alumne |
| AEAT ACCEPTED/ACCEPTED_WITH_ERRORS/REJECTED | Estat i CSV/evidence correctes; SENT separat d'ACCEPTED |
| AEAT timeout/resposta corrupta/BD falla després d'HTTP | REVIEW/UNCERTAIN; evidència ancorada; cap reenviament cec |
| Rectificativa original rebutjada o fingerprint canviat | Guard abans d'intent; zero HTTP; tots els originals examinats |
| Ledger/bundle TEST↔PROD o release discrepant | Rebuig de conciliació, sense estat final fals |
| PDF pending/error/retry/orfe després d'escriure | Job durable, cap reemissió fiscal; sortida immutable; diagnòstic i recuperació |
| QR del PDF UTF-8/negatiu/rectificativa/multipàgina | Decode independent=URL fiscal exacta; mida i textos verificats |
| Descarrega alumne/empresa/intranet, scope mínim | ACL fail-closed, només autoritzats, hash verificat i log; directori privat inaccessible |
| DEV/PRE isolation i tracking | Cap ruta/DSN/callback PROD accidental; cap bearer o PII observat a analytics |
| Canvi/baixa/refund posterior | Origen econòmic i factures originals conservats; rectificació fiscal i retorn financer separats |

## 9. Evidències i caps consultats

- [#156](https://github.com/orgmeriemprismacat-del/verifactu/pull/156): `d254a2e569a8f4c1dcf26c68310a962c63de4c14`; audit(UC-003): Redsys asíncron, factura UC-004 prèvia i hardening (rebased).
- [#180](https://github.com/orgmeriemprismacat-del/verifactu/pull/180): `7701368e9783d13f0a6cc144d7f0ea9674c0bf03`; AEAT compliance: mapper fiscal central, PDF/QR, entorns i correccions.
- [#210](https://github.com/orgmeriemprismacat-del/verifactu/pull/210): `355c5f6879d604c577d957dd165c09cae1afc023`; UC-016: tancar checkout GRUP, ledger per participant i sync post-SIF.
- [#211](https://github.com/orgmeriemprismacat-del/verifactu/pull/211): `0dad7c5fafd7e0a0c6becdae94e21fa0c290003c`; audit(UC-003): delivery package on current main.
- [#216](https://github.com/orgmeriemprismacat-del/verifactu/pull/216): `320e8b3cc401bc55958a4b8811be2fcdec746256`; UC-015 · SEC-015-02 + acceptació dirigida DS_ORDER · frontera PACK/GRUP.
- [#227](https://github.com/orgmeriemprismacat-del/verifactu/pull/227): `b7742a424aed4575cf73f9ccc9095a6324a66146`; fix(UC-014): tancar frontera navegador-checkout i reconciliar auditoria.
- [#229](https://github.com/orgmeriemprismacat-del/verifactu/pull/229): `39cdc906581fe14112175e27ca3deec4139695e6`; integration(UC-001): candidata d'entrega F-112 + F-107 + F-114 + F-115.
- [#240](https://github.com/orgmeriemprismacat-del/verifactu/pull/240): `6b9084656798631194234e5327fb881c9f1ea67c`; feat(UC-016): GRUP Redsys amb factura única i cobraments múltiples (F-119).
- [#271](https://github.com/orgmeriemprismacat-del/verifactu/pull/271): `9844c88b40909f9b4ae64872cf2a97f93e8a5461`; feat(SEC-015-02): migració navegador gp2 PACK/GRUP amb caducitat (DRAFT).
- [#313](https://github.com/orgmeriemprismacat-del/verifactu/pull/313): `4455327f8ebf8b128ad17809eacabaa6f7113bc0`; fix(UC-009): ledger AEAT TEST/PROD, RELEASE_ID i gates schema/F3 del worker.
- [#316](https://github.com/orgmeriemprismacat-del/verifactu/pull/316): `e6187219d50cd3dff093aae79d9e9800bae0a398`; fix(UC-009): conciliar REVIEW/UNCERTAIN només amb evidència i release coherents.
- [#324](https://github.com/orgmeriemprismacat-del/verifactu/pull/324): `12d914285138952c5c7750260e6bdb55c4d8f773`; fix(UC-009): preflight API schema/F3, required checks i projeccio release.
- [#317](https://github.com/orgmeriemprismacat-del/verifactu/pull/317): `9dbf699f0a65c8c5d25c78a53d1313c5c990b452`; feat(UC-004 P06): recuperar backend documental signat i proves dirigides.
- [#343](https://github.com/orgmeriemprismacat-del/verifactu/pull/343): `72b50a76bbe68556dd6c68dda16d036424ee9025`; feat(UC-004 P06): migració intranet amb polling protegit, proxy PDF i proves.
- [#381](https://github.com/orgmeriemprismacat-del/verifactu/pull/381): `70e9e2dc9e09a92da870c6c5a3552c758623a596`; draft(UC-005/009): worker AEAT reconciliat amb 13 proves #378.
- [#501](https://github.com/orgmeriemprismacat-del/verifactu/pull/501): `a2cca79b49782d47d288df00a09081ec6f7e8eca`; Fiscal: consolidar exempció E1 acreditada i eliminar fallbacks EXEMPT.
- [#541](https://github.com/orgmeriemprismacat-del/verifactu/pull/541): `cb2e42ee4b36930c21338fb8612f3cdd56f900a4`; integration(UC-005/009): guard AEAT sobre UC-074 #540 i UC-006 integrada.
- [#558](https://github.com/orgmeriemprismacat-del/verifactu/pull/558): `8d3989812bf41195af9913e30418d298c3df63b7`; WEB/GESTIO DEV: 66+14 taules i pont grup FACTURA_RELACIONADA → UUID SIF (sense imports).
- [#578](https://github.com/orgmeriemprismacat-del/verifactu/pull/578): `0cb95373453afc2ad12739f6916d31a4f3cbe610`; refactor(pay): fonts canòniques WEB/PAY i runtime privat amb gates de desplegament.
- [#612](https://github.com/orgmeriemprismacat-del/verifactu/pull/612): `2bff6e4ceddccd8487d0801e436c23ce8ce6e470`; fix(web/pay): Font Awesome 7.3.1 Free SVG+JS, sense CSS legacy.
- [#615](https://github.com/orgmeriemprismacat-del/verifactu/pull/615): `9b05d847028e38e445e95420569e7745842cb140`; integration(UC-008): unificar Redsys, document PDF i AEAT amb OPEN journal atòmic.
- [#627](https://github.com/orgmeriemprismacat-del/verifactu/pull/627): `5ef054cec1595149d3e45ec9091d3f3ff01c904f`; SIF: contracte comú de distribució de fraccions per packs, grups i factures manuals.
- [#629](https://github.com/orgmeriemprismacat-del/verifactu/pull/629): `516cb8ce8a7c3edc8e090d3d80357636280c4642`; UC-006/UC-023: traçabilitat de fraccions en devolucions, canvis i baixes.
- [#633](https://github.com/orgmeriemprismacat-del/verifactu/pull/633): `88e51ec2e7e1e90d061671b2ca23608dd2a61c71`; draft(UC-021): serialitzar pagament d'empresa i Redsys per inscripció (#144).
- [#645](https://github.com/orgmeriemprismacat-del/verifactu/pull/645): `b20934ea8c7383fbf99fda603e14356587f110ce`; draft(UC-007): unificar PR antigues #321 i #409 sense retrocedir main.
- [#652](https://github.com/orgmeriemprismacat-del/verifactu/pull/652): `9a31523d4b3c1c4dcc108341e2d899b00236cca4`; draft(UC-063): carrera DS_ORDER reconciliada amb imports PACK exactes (#625 + #650).
- [#657](https://github.com/orgmeriemprismacat-del/verifactu/pull/657): `5cf3ca20cfdbea745531227a7419434098c46333`; fix(UC-002): recuperar deduplicació multirebut sense retrocedir main.

Fonts principals addicionals:
- [AGENTS.md](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/AGENTS.md)
- [00-control/01-governanca/registre-decisions.md](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/00-control/01-governanca/registre-decisions.md)
- [00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md)
- [sif/config/ENVIRONMENTS.md](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/config/ENVIRONMENTS.md)
- [sif/scripts/process-redsys-callback-queue.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/scripts/process-redsys-callback-queue.php)
- [sif/scripts/run-aeat-worker.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/scripts/run-aeat-worker.php)
- [sif/scripts/run-document-worker.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/scripts/run-document-worker.php)
- [sif/src/Repository/FiscalQueueRepository.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/src/Repository/FiscalQueueRepository.php)
- [sif/src/Repository/DocumentJobRepository.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/src/Repository/DocumentJobRepository.php)
- [sif/src/Service/VerifactuFiscalPdfRenderer.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/src/Service/VerifactuFiscalPdfRenderer.php)
- [sif/src/Service/PrivateDocumentWriter.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/src/Service/PrivateDocumentWriter.php)
- [sif/src/Service/InvoiceDocumentAccessService.php](https://github.com/orgmeriemprismacat-del/verifactu/blob/4a0e1db4b320e97880f26c7387fff7ca58b182c9/sif/src/Service/InvoiceDocumentAccessService.php)

**Lliurament d'aquest informe:** DOCUMENTAT en branca/PR d'auditoria; IMPLEMENTAT = cap canvi funcional; PROVAT = JS acotat indicat; VERIFICAT = estat/SHAs i deltes estàtics descrits; DESPLEGAT = cap acció. Les recomanacions són propostes d'integració. La qualificació fiscal específica, l'enviament real i la verificació del hosting continuen pendents d'evidència.
