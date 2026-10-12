# UC-001 — Represa individual, fitxa i cobertura del 12/10/2026

**Objectiu:** emetre o reutilitzar una factura sense duplicar numeració, registre fiscal, cobrament ni treball PDF. **Resultat: PARCIAL REVALIDADA; UC-001 NO TANCADA; NO-GO de canal i desplegament.** Les proves locals del perímetre seleccionat passen, però la sessió real i els adaptadors de consulta encara no estan integrats íntegrament. Aquesta addenda actualitza l'estat; els dossiers 00–19 es conserven com a fotografies històriques.

**Base contrastada:** `main@5807760c1d8b930f1bf8fa421011253541f7258d`. **Commit de correcció i proves:** `eb31ba9804db62ef35e5de63661990aadf6f529a`. **Branca/PR:** `audit/horaria-uc-001`, [#770](https://github.com/orgmeriemprismacat-del/verifactu/pull/770). **Xat:** `01a12f16-ceef-7302-b851-fd62e1e4164c`; recupera `01a12edd-1de2-70b0-840a-00e7e118b56a`, interromput per capacitat del model.

## Fonts, decisions i reconciliació

- [Registre canònic](../../../00-control/01-governanca/registre-decisions.md), [DEC-GOV-2026-10-11-01](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), `AGENTS.md`, README general, de documentació, WEB i INTRANET i [fronteres d'entorn](../../../sif/config/ENVIRONMENTS.md).
- [DEC-FRAC-2026-10-11-01..06](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md) i DEC-FACT-FRACC-2026-10-11: cobraments ja coberts s'assignen; només el romanent facturable no cobert origina emissió. Les fraccions de cursos entren per la via especialitzada; no canviar el guard genèric per admetre qualsevol cobrament. Qualificació fiscal: **PENDENT VALIDACIÓ FISCAL** per cas.
- [DEC-DOC-PDF-2026-10-12-01](../../../00-control/01-governanca/DECISIO-PDF-EMISSIO-TRANSVERSAL-2026-10-12.md): job PDF dins la transacció; un error documental no reemet la factura. El document conserva l'estat de quan es va redactar; en aquesta base `InvoiceService::withPdfJob` i el servei de recuperació ja existeixen i se n'han executat proves locals.
- [Fitxa històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-001.md), [auditoria 02/10](../../../documentacio-pendent-validacio/07-uml-integrat/uc-001-auditoria-tracabilitat-2026-10-02.md), [revalidació 07/10](../../../documentacio-pendent-validacio/07-uml-integrat/uc-001-revalidacio-2026-10-07.md), dossiers [00](00-fitxa-i-estat-2026-10-09.md), [01](01-inventari-i-tracabilitat-2026-10-09.md), [03](03-proves-evidencies-i-gates-2026-10-09.md) i [19](19-inventari-33-dependencies-2026-10-10.md). No traslladar les afirmacions històriques de PASS/pendent a una versió nova sense reexecució.
- Les fonts #207/#225/#226/#228/#244 ja estaven integrades segons els dossiers reconciliats: no repetir-ne la incorporació. `InvoiceService` actual inclou fraccions, assentament compartit i PDF; cap còpia antiga el substitueix.
- [#645](https://github.com/orgmeriemprismacat-del/verifactu/pull/645), head inspeccionat `b20934ea8c7383fbf99fda603e14356587f110ce`: sessió UC-007 i família/paginació candidates. La substitució íntegra del repositori antic perdria mètodes actuals. No promoure el bootstrap ni aprovar-ne els pins per la seva existència.
- [#501](https://github.com/orgmeriemprismacat-del/verifactu/pull/501), head inspeccionat `a2cca79b49782d47d288df00a09081ec6f7e8eca`: delta fiscal pendent; la versió antiga d'`InvoiceService` perdria `issueCourseInstallmentInvoice`, `settleSharedConfirmedReceipt` i PDF. Reconciliar només el delta i obtenir la validació fiscal corresponent.
- [#703](https://github.com/orgmeriemprismacat-del/verifactu/pull/703): UC-004 documental/intranet candidata, amb sessió i dependències pendents; no importar el subflux des d'UC-001. [#697](https://github.com/orgmeriemprismacat-del/verifactu/pull/697): recuperació WEB V1 apagada, no autoritza pagament. [#696](https://github.com/orgmeriemprismacat-del/verifactu/pull/696): hosting DEV/TEST incomplet, prova PDF real bloquejada; no executar-la sobre dades reals.
- Google Drive: consulta `UC-001` sense resultats; cerca `Verifactu` i inventari de [INTRANET NOVA](https://drive.google.com/drive/folders/1-AnvOj2xqbiPAIWvmRr-sAt9qKlfNzXG), limitat als primers 100 fills. [alumnes-factura.php](https://drive.google.com/file/d/1yj4IHUUH9CSCwQSIoGRnS_eX4gZcvf9R/view) té metadades de modificació `2025-10-15T14:39:14.627Z`, però la lectura textual retornà contingut buit: **no s'acredita contrast del cos**. Ni la data de Drive ni el nom del fitxer són evidència del servidor actual.

No s'ha pres una decisió funcional o fiscal nova. La correcció LF preserva el contracte de pins ja vigent; no relaxa cap comprovació de bytes ni autoritza flags.

## Fitxa funcional contrastada

**Actors:** servidor intern autenticat amb HMAC i rol d'emissió configurat; operador via adaptador autoritzat; workers mitjançant vies específiques. Alumne i tutor no tenen accés implícit a l'emissor genèric. La consulta exigeix dret de lectura independent del dret de rectificació.

**Entrada:** comanda comercial coherent, clau idempotent, origen, receptor, línies/totals, sèrie i traça; emissor i dades natives AEAT són del servidor. El canal no pot inventar un cobrament Redsys ni eludir UC-004 amb `emesa_abans_cobrament`.

**Precondicions:** migracions i connexió correctes, identitat i classificació fiscal suficients, actor/scope vàlids, dades postals aptes per PDF, any d'emissió resolt al servidor. La cobertura comercial transversal només funciona si existeix `uuid_operation`; aquesta precondició no és universal per tots els callers.

**Flux nou:** validar → transacció → locks d'origen quan pertoqui → comprovar clau/cobertura → any fiscal → seqüència i cadena → factura/línies/relacions/ALTA/control/cua → eventual cobrament i assignacions → job PDF → estats i auditoria → commit.

**Replay:** mateixa comanda recupera UUID/número/job; payload diferent falla 409. Un replay que travessa el canvi d'any manté l'any original. Un error abans de commit desfà el graf i no consumeix definitivament la seqüència.

**Sortida:** UUID, número visible, reutilització, estats fiscal/econòmic/documental i job PDF. `PENDING` no significa PDF READY; cua AEAT no significa registre acceptat remotament. La descàrrega requereix autorització, ruta privada i hash.

**Alternatives i errors:** POST obligatori a l'API, 401/403 segons identitat/permís, 409 per divergència/cobertura, 422 per entrada incompatible, 500 genèric sense detalls interns. Pàgina staged 503 abans de sessió/HTML si falta un prerequisit; GET-only quan el gate passa; mutadors antics 410. Errors documentals es recuperen per job, no per reemissió.

## ORIGINAL / ACTUAL PRODUCCIÓ / DESENVOLUPAT / FINAL acordat

| Element | ORIGINAL | ACTUAL PRODUCCIÓ | DESENVOLUPAT a la base | FINAL acordat i pendent |
|---|---|---|---|---|
| Emissió i mutació | `original/intranet/Intranet.php`, AJAX i JS amb writes legacy; absència de `original/intranet/alumnes-factura.php` a la ruta exacta | **PENDENT**: cap manifest, commit o traça d'UC-001 del servidor | SIF central + guard; dos AJAX d'escriptura retirats a intranet | Només fronteres SIF revisades; adaptar tots els callers amb permisos i origen autoritatiu |
| Pantalla/consulta | JS original i fonts de consulta preservades | **PENDENT** sessió, rols, rutes i versió real | `alumnes-factura.php` staged, GET-only, 503 de fàbrica; consulta UC-007 i rectificació UC-005 segregades | Sessió validada, lectura/descàrrega completes i prova navegador abans d'activar |
| Idempotència/cadena | Numeració i writes legacy no acrediten el model SIF | **PENDENT** duplicitats/cadena d'entorn real | Transacció, clau/hash, any servidor, locks, ALTA/control/cua; proves locals PASS | Conservar replay i cobertura de tots els orígens; reproduir contenció i recuperació a l'entorn candidat |
| Fraccions | No assumir equivalència amb cobertura actual | **PENDENT** | Via `issueCourseInstallmentInvoice`; emissor genèric rebutja manifests compartits incompatibles | Decisions DEC-FRAC i validació fiscal; packs/grups/USOC resten subfluxos dependents |
| PDF/AEAT | Documents legacy de referència | **PENDENT** PDF custodiat/QR/AEAT associats a una emissió real | Job PDF atòmic i recuperació local; snapshot fiscal central; cua AEAT | Prova durable amb renderer real, custòdia/descàrrega i trajecte AEAT TEST; cap deploy inferit |

La [comprovació hosting del 12/10](../../05-proves-i-evidencies/HOSTING-DEV-PRE-2026-10-12/auditoria.json) només acredita punts HTTPS/placeholder DEV/PRE i declara `deployed_sha=null`. No cobreix el perímetre d'UC-001 ni PROD. **No hi ha diagrama ACTUAL PRODUCCIÓ acreditat.**

## Matriu per pàgina, apartat i acció

Rutes AJAX relatives a `intranet/ajax/`; les absents es contrasten amb `codi-drive/intranet-actual/`, sense promoció. Les proves estan detallades a [22](22-proves-evidencies-i-pendents-2026-10-12.md) i els blobs al [manifest](23-manifest-fonts-i-dependencies-2026-10-12.json).

| ID / acció | PHP/JS i endpoint | Permís/dades/integració | Evidència executada / mancança |
|---|---|---|---|
| A01 Obrir `/alumnes/factura/` | `intranet/alumnes-factura.php`, `Uc001InvoicePageCutoverGate` | Gate abans de sessió; 33 prerequisits, 35 amb UC-005; GET-only | 75 assertions gate, 35 mock; 3 camins CLI 503; sessió/HTTP real PENDENT |
| A02 Sessió i menú/main | `LegacyInvoiceReadContext`, `inc/comprovarSessio.php`, `ajax/mostrarMain.php`, `js/general.js` | Revalidar identitat/rol; no usar el pin com aprovació de seguretat | Context present amb deserialització sense allowlist; bootstrap/main/JS general absents. Dependència #645; 28 assertions de pins no acrediten sessió |
| A03 Cerca usuari i ordenació | `alumnes-factura.js`, `alumnes/mostrarTaulaUsuaris2.php`, `consultaUsuarisFacturaRelacionada.php` | Lectura autoritzada; criteris de cerca, DNI/ID només dins perímetre permès | JS inspeccionat/sintaxi PASS; AJAX absents. SQL/escaping/volum/navegador PENDENT |
| A04 Llista de factures SIF | `uc007SifSearch`, `alumnes/sifFactures.php`, `SifInternalApiClient` | HMAC/rol i FULL/MINIMAL, paginació i relacions | Client existent preservat; AJAX absent; família/paginació #645 PENDENT |
| A05 Llista històrica/fallback | `cercarUSuari`, `alumnes/mostrarTotesFacturesUsuari_Factures.php` | Lectura; no tornar a habilitar mutació fiscal | AJAX absent; 3 residus de cancel·lació a JS de referència; staged els suprimeix; fallback real PENDENT |
| A06 Detall/modal fiscal | `uc007` render, `alumnes/mostraModalConsultaInformacio_Factures.php` | Escapar sortida, limitar relacions/documents segons permisos | Modal absent; resposta/render permisos sobre servidor i navegador PENDENT |
| A07 Preview legacy i paginació PDF | `mostrarModalPrevisualitzaFactura`, `alumnes/mostraModalPrevFactura_Factures.php` | Lectura, identificador i contingut sense via d'edició | PHP absent; DOM, pàgines i paritat visual PENDENT |
| A08 Descarregar SIF/legacy | `uc007DescarregarDocumentSif`, `uc007DescarregarFacturaLlegada`, `alumnes/sifDocument.php`, `descarregaFactura.php`, `SifInternalDocumentClient` | POST/credentials same-origin, ACL, fitxer privat/hash | Els dos AJAX i client documental absents. Sessió, HTTP, bytes PDF/QR PENDENT |
| A09 Editar factura antiga | `alumnes/guardarDadesFactura_Factures.php` | Retirada sense sessió/BD/write | Tombstone 410 GET/POST/PUT PASS CLI; writer de referència amb G-003/G-001 no es promou |
| A10 Anul·lar factura antiga | `alumnes/anularFactura_Factures.php` | Retirada; correcció legítima via UC-005 | Tombstone 410 GET/POST/PUT PASS CLI; cancel·lació antiga eliminada exactament del staged JS |
| A11 Classificar/preview/confirm UC-005 | `uc005RectificationRequest`, `SifRectificationAccess`, `alumnes/sifRectificarFactura.php` | Flag independent, dret d'edició, CSRF/fingerprint/classification_event_uuid | 21 assertions rol i 35 mock; capacitat opcional no valida UC-005 íntegra; E2E/dependències PENDENT |
| A12 Recursos i estats/errors UI | pàgina, sis CSS, jQuery/Bootstrap/FontAwesome externs, `uc007MostrarError` | Assets, escapes, cancel·lació de peticions, estats fiscal/PDF/AEAT | 35 assertions inventari; CSS absents, CDN/capçaleres/visual/navegador PENDENT; no declarar aplicació desplegable |
| A13 Emetre API genèrica | `POST /api/factures/issue.php`, `InternalApiAuthenticator`, scope/payload policy | Cos cru HMAC, anti-replay, rol configurat; exclou Redsys/UC-004 | Scope/policy i contracte estàtic PASS; 2 tests auth MySQL i peticions HTTP loopback signades PASS; hosting/sessió real PENDENT |
| A14 Validar receptor/imports/any | `InvoicePayloadValidator`, `FiscalYearResolver`, `FiscalPdfPreissueValidation` | Totals/línies, dades postals, any servidor Europe/Madrid | Tests unit i canvi d'any MySQL PASS; causa d'exempció dels callers/#501 PENDENT |
| A15 Crear/reutilitzar/rollback | `InvoiceService`, `InvoiceRepository`, `FiscalSequenceRepository`, `TransactionRunner` | `factura`, línies, `fact_rels`, cadena/control/cua, auditoria | IssueInvoiceTest PASS; 2 connexions conteses PASS; cobertura sense uuid_operation no universal |
| A16 Cobertura curs/fracció | `issueCourseInstallmentInvoice`, `CommercialCourseInvoiceCoverageRepository` | Receipt real validat, descompte separat, cobertura de l'operació | 5 tests MySQL: dues fraccions, replay, excés, prèvia/reconciliació, sense cobrament; Redsys/E2E i variants mixtes externes PENDENT |
| A17 Cua PDF i recuperació | `DocumentJobRepository`, `InvoicePdfJobRecoveryService`, `recover-missing-pdf-jobs.php` | Job atòmic, clau UUID+PDF+versió, dry-run/apply explícit | Tests locals job/replay/recuperació PASS; no renderer/hosting; #696 PENDENT |
| A18 Preflight/verificador | `preflight-invoice-issue.php`, `verify-invoice-issue-preproduction.php` | Només lectura, integritat de número/hash/predecessor/control i sanejament | CLI/tests locals amb fixtures i corrupció controlada PASS; cap certificat/PRE real acreditat |
| A19 Altres canals/entrades | WEB/UC-014/015/016/017/019, UC-004, manuals; portals alumne/tutor | Callers específics abans de frontera SIF; només consulta segons ACL als portals | No s'ha promogut cap carpetada. Portals sense implementació executable en aquesta base; #697/#703 i altres UC continuen dependències, no finalitzades |

## Justificació de cada fitxer del lot

| Fitxer | Decisió i motiu | Estat |
|---|---|---|
| `.gitattributes` | LF explícit per JS staged, dos tombstones i JS de referència: el contracte preexistent compara Git blobs exactes; CRLF produïa falsos bloquejos. Els blobs de les fonts es conserven | IMPLEMENTAT/PROVAT local; cap relaxació de pins |
| `sif/tests/run-uc001-reviewed-tests.php` | Runner CLI acotat reutilitza tests existents, separa `--unit`/`--mysql`, protegeix BD localhost `sif_test*` i advisory lock compartit amb runner general | IMPLEMENTAT/PROVAT; no hosting |
| `sif/tests/Integration/InvoiceIssueContentionTest.php` | Dues connexions reals i transaccions superposades; timeout/deadlock esperat, retry igual/rebuig 409 del canvi; una factura/registre/cua/job/número | IMPLEMENTAT/PROVAT 2/2; no càrrega massiva |
| `sif/tests/Integration/InvoiceIssueSignedHttpTest.php` | Endpoint PHP real en HTTP loopback amb signatura/rol/anti-replay, nova emissió/reutilització, 409 divergent i 422 AEAT injectat; servidor temporal aturat en finally | IMPLEMENTAT/PROVAT local; no hosting ni sessió legacy |
| Dossier 20/21/22/23 i `evidencies/2026-10-12/` | Fitxa, UML, cobertura, blobs, sortides reals, pendents; revalidació selectiva preservant fotografies antigues | DOCUMENTAT, verificable per evidència |
| `00-control/04-auditories/registre-auditories-horaries.json` | Reserva recuperada, xat/base/PR/resultats/pendents; no convertir fitxa històrica en tancament | DOCUMENTAT; UC-001 resta oberta |

**Fitxers runtime conservats:** `sif/src/`, `sif/public/` i els helpers/pàgina/JS ja integrats. **No promocionats:** les 23 dependències absents, bootstrap/context de sessió no aprovats, writers de referència, adaptadors d'altres UC i portals buits. Tenir sintaxi vàlida o origen conegut no demostra permís, esquema, contracte ni E2E. `original/` i els blobs de `codi-drive/` romanen intactes.

## Condició de tancament

UC-001 només es tanca quan A01–A19 tenen codi/dependències contrastats i les proves del seu perímetre acreditades, inclosa frontera d'autenticació i caller. El lot #770 és apte per revisar com a correcció de packaging/tests/documentació; **la seva fusió no satisfà aquests gates ni acredita desplegament**. Pendents concrets, entorn i següent acció a [22](22-proves-evidencies-i-pendents-2026-10-12.md).
