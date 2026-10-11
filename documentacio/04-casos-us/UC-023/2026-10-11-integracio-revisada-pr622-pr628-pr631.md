# Fraccionament: integració revisada de #622, #628 i #631

Estat: implementació i proves locals completades en la branca de #655.
Migracions aplicades únicament a MySQL 8 aïllat amb dades sintètiques.
**Validació local alternativa per a integració de desenvolupament; PENDENT VALIDACIÓ FISCAL.** Sense desplegament.
No substitueix la qualificació PRE/AEAT, fiscal o del hosting.

## Baseline i selecció

Baseline main: `9f12d36fd9d044e93547f67bb4d272619e33ed5e`.
HEADs revisats: #622 `f3235200f9818ea86ff3ce9a8e7dacf1b6cd34ad`,
#628 `41f983906cebc9f5b5046df71fa826d5370b888b`,
#631 `c3a854985edd93a13f05815a19af2dbf866baced`.

S'ha fet una integració de tres vies dels fitxers canviats contra main,
preservant els canvis de main posteriors als punts de partida de les PR.
No equival a fusionar les PR originals. #622/#628/#631 es van tancar
sense fusionar per decisió expressa DEC-INT-FRAC-2026-10-11-02.

| Canvi | Decisió aplicada |
|---|---|
| Descomptes i línies fiscals de #622 | Conservar una única implementació; descartar les variants duplicades de #631 |
| Cobrament sobre factura prèvia de #631 | Conservar, sense exigir que el nou rebut hagi creat les línies fiscals antigues |
| Saldo SIF i bloqueig per inscripció de #628 | Conservar; no usar el primer paid_before com una segona obertura històrica |
| Materialització parcial global d'InvoiceRepository | Corregir: només la ruta explícita issueCourseInstallmentInvoice pot admetre import inferior a la línia comercial |
| Polítiques independents al worker | Connectar ConfirmedReceiptInvoiceRoutingPolicy; els altres planificadors es conserven com a contractes històrics, no com a autoritat del worker |
| Tipus comercial CURS obligatori | Corregir: verificar també CURS_PAYMENT amb identitat i snapshot congelat, sense reescriure dades històriques |
| Factura anterior ja pagada | Incloure-la com a cobertura esgotada; no rebutjar automàticament un cobrament posterior |
| Bloqueig advisory per ID_INSC + IDPAG | Corregir a ID_INSC per evitar callbacks concurrents del mateix curs amb contextos d'enllaç diferents |

## Contracte comercial real

El checkout normal de main crea operacions `CURS_PAYMENT`, amb origen
`ID_INSC:<id>|IDPAG:<idpag>|PAID_BEFORE:<centims>` i NET_AMOUNT del rebut.
El checkout Alumne PrisMa crea una operació `CURS` pel contracte complet.
No són intercanviables per un simple canvi de nom.

`CourseCommercialReceiptScope` verifica ambdós models i retorna el context
canònic d'inscripció i total contractual. Per CURS_PAYMENT, verifica origen,
IDPAG, import del rebut, import comercial, paid_before i contract_total del
PRICE_SNAPSHOT_JSON; no accepta un total només perquè el navegador l'enviï.
La cobertura fiscal nova s'agrega per inscripció, amb bloqueig compartit
`redsys_course_balance_lock`, sense sobreescriure els punters primaris.

El worker calcula els cobraments atribuïts a la inscripció al ledger SIF,
no sumant tot un IDPAG indiscriminadament. Transferències, reversions i
devolucions encara exigeixen reconciliació explícita.

Per una factura prèvia, el cobrament no ha materialitzat la seva línia fiscal.
La intenció immutable, payment_allocation i course_payment_fiscal_link
preserven la traça del nou rebut; no s'exigeix un enllaç MATERIALISED_AS
fals ni s'altera l'origen comercial de la factura antiga.

## Proteccions de main conservades

PaymentService conserva comparació de payload, reconciliació d'ingrés extern
i suport de diverses assignacions. La ruta general d'InvoiceService conserva
el guard de cobertura. L'emissor parcial continua restringit a cobrament
Redsys signat, positiu, relacionat i amb cobertura fiscal conciliada.

La documentació històrica d'UC-023 diu en diversos apartats que el builder
manual no accepta identificador de fracció: a main ja accepta operation_id,
installment_id, external_event_id i receipt_id. Cal llegir aquells apartats
com a històric anterior a la correcció, no com a inventari del codi vigent.
La clau antiga es conserva només per compatibilitat de reintents.

## Pendents tècnics resolts en aquesta revisió

- Un rebut mixt de 50 EUR assigna 30 EUR a una factura anterior i emet
  només 20 EUR nous. Un únic CHARGE de 50 EUR cobreix totes les assignacions.
  La ruta de diverses factures obertes també genera un únic pagament.
- La migració additiva `2026_10_11_000003_course_receipt_invoice_allocations.sql`
  crea `course_payment_fiscal_allocation`, amb import i qualificació per factura.
  El vincle singular històric es conserva com a punter primari, no com a total
  de la factura nova. No es modifica el hash d'una migració aplicada.
- InvoiceService/PaymentService executen el hook de settlement abans del
  commit: factura, pagament, assignacions, cobertura, vincles i fons són atòmics
  en la ruta real CURS. El pla es recalcula sota locks abans de numerar.
  Una fallada al ledger desfà també la part nova d'un rebut mixt.
- El replay comprova totes les assignacions i la intenció congelada completa.
  Una fallada posterior al commit es recupera des del rebut persistent i
  reprèn els passos posteriors, sense duplicar factura ni pagament.
- La data de transacció procedeix de Ds_Date/Ds_Hour del MerchantParameters
  signat, vinculat al PAYLOAD_HASH verificat. Es llegeix en Europe/Madrid;
  CREATED_AT no classifica una emissió nova. Sense data signada es bloqueja
  l'emissió; les notificacions antigues només de cobrament conserven fallback
  de data observada. Aquesta dada no afirma la data de liquidació bancària.
  Referència primària de paràmetres:
  https://pagosonline.redsys.es/desarrolladores-inicio/integrate-con-nosotros/parametros-de-entrada-y-salida/
- El checkout AP sense fraccionament continua imposant el total autoritatiu;
  el fraccionament explícit admet l'import parcial verificat. Les línies de
  descompte són separades i es prorrategen sobre cobertura fiscal acumulada.
- Correcció manual detectada per regressió: la referència sintètica diferencia
  els rebuts de la clau històrica (data/import/inscripció/usuari) i no oculta
  una referència bancària o DS_ORDER. Les claus d'idempotència es conserven;
  el replay recupera el PROVIDER_REF antic i el seu ordre de payload v1.

## Límits conservats i gates externs

1. **CI:** els runs anteriors fallen sense passos ni runner assignat;
   logs 404 BlobNotFound. No s'ha acreditat la causa i no es presenta com a
   error del codi o de facturació del compte. La indisponibilitat d'Actions ja era coneguda. La validació alternativa
   local documentada s'aplica a aquesta integració de desenvolupament;
   no s'inventa un requisit de CI verda absent de la protecció de branca.
2. **Històric fiscal:** nova cobertura rebutjada si hi ha factures antigues
   sense conciliació explícita al ledger. No es fa backfill automàtic.
3. **Rectificatives, canvis, baixes, devolucions:** es mantenen els guards;
   no s'infereix cobertura efectiva a partir de la sola resta d'un REFUND.
4. **Packs/grups/USOC finançat fraccionat:** es proven regressions dels canals
   existents, no una nova orquestració de fraccionament multipagador.
   USOC sense preu total aprovat continua rebutjat abans d'emetre.
5. **Intencions denegades/caducades i canvis d'IDPAG:** continuen exigint
   reconciliació explícita; no es converteixen automàticament en rebuts nous.
6. **Activació:** PRE/AEAT/PDF/QR, qualificació fiscal i hosting pendents.
   Integrar desenvolupament no acredita GO de producció.

## Validació local observada (PHP 8.3 / MySQL 8.0.46)

| Ordre | Resultat | Abast |
|---|---|---|
| Set runners purs del workflow | 73 PASS / 0 FAIL | Polítiques, imports, cobertura, descomptes i USOC |
| `php sif/tests/run-reviewed-course-receipts-mysql.php` | 15 PASS / 0 FAIL | Callback signat, cua i worker reals, curs normal 50+40, checkout AP amb brut 150/descompte 60/net 90, mixt 30+20, dues factures prèvies, rollback simple/mixt, recuperació després de commit, concurrència i corrupció de replay |
| `php sif/tests/run-reviewed-course-receipts-regression-mysql.php` | 176 PASS / 0 FAIL | Emissió general, pagaments, materialització, cobertura, fons, intents, AP, manual, packs/grups, guards USOC, transaccions, identitat externa i límits d'auditoria |

Els processos concurrents es connecten amb el lock d'inscripció retingut pel
coordinador; es deixa passar els dos després. Es comprova un únic cobrament
pel mateix DS_ORDER i el rebuig del segon cobrament quan excedeix el contracte.
La recuperació post-commit passa per RedsysCallbackWorker: RETRY després de
la fallada injectada, reintent amb la factura/pagament originals.

MySQL efímer local, sense xarxa Redsys/AEAT ni dades reals. El workflow inclou
servei MySQL 8 i els dos runners nous; aquests no equivalen a executar totes
les suites del repositori. Syntax i whitespace es verifiquen separadament.
No aplicar les tres PR originals per separat ni desplegar un paquet complet.

## Substitució aprovada de les PR originals

Meriem ha confirmat «aplica doncs» el 2026-10-11: #622, #628 i #631
queden tancades sense fusionar i substituïdes per [#655](https://github.com/orgmeriemprismacat-del/verifactu/pull/655).
Les branques i l'historial es conserven. Decisió canònica:
DEC-INT-FRAC-2026-10-11-02, al registre de decisions d'aquesta branca.

Aquesta aprovació només concentra el treball d'integració a #655.
No autoritza desplegament. La instrucció posterior «fes el que queda pendent
per fusionar 655» autoritza completar els pendents tècnics, registrat com
DEC-INT-FRAC-2026-10-11-03. Persistència mixta i proves locals resoltes;
CI i validació fiscal/PRE mantenen els seus estats separats.

## CI del codi publicat i reintent

Codi publicat i provat: `849e25442753fc96312c6552095672e1bb96eee5`.
[Workflow revisat, run 38177156666](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38177156666).
Els 17 workflows del primer intent acaben en failure. El workflow revisat
s'ha reintentat una vegada; també falla abans d'executar passos.

| Job (intent 2) | ID | Resultat | Runner | Passos |
|---|---|---|---|---|
| pure-contracts | 114581913333 | failure | runner_id=0, nom buit | cap |
| mysql-receipts | 114581913530 | failure | runner_id=0, nom buit | cap |

El log del segon job retorna 404 BlobNotFound. Les anotacions dels checks no
són accessibles mitjançant el connector disponible; no s'ha acreditat la
causa. No atribuir-ho a codi, billing o quota sense recuperar el missatge.
No publicar checks satisfactoris ficticis ni retirar proteccions de branca.
Aquest resultat es conserva com a evidència d'Actions indisponible; no és
un nou bloqueig automàtic de la integració. La validació alternativa local
és la descrita més amunt, sobre el codi 849e2544.

## Correcció del criteri d'integració — DEC-INT-FRAC-2026-10-11-04

Meriem ha recordat «ja saps que falla actions de github» després de
l'encàrrec de completar #655 per fusionar-la. La indisponibilitat d'Actions
era coneguda; presentar-la com un nou bloqueig automàtic va ser un error
de criteri de l'agent. El requisit afegit aquí de CI verda queda SUPERAT
PEL criteri de validació alternativa d'aquesta integració de desenvolupament.

Verificació GitHub: main a 2dcee01273b6525941218bbf787ad373ee3d2eb1,
protected=false; PR mergeable=true, sense revisions ni fils pendents.
La lectura de branch protection retorna 403 per permisos de la integració;
rulesets retorna 403 indicant que la funcionalitat requereix GitHub Pro o
repositori públic. No es modifica cap protecció ni es força un ref de main.

Criteri aplicat: codi exacte verificat localment amb 15 proves d'integració,
176 regressions seleccionades, 73 comprovacions pures i lint; main no ha
canviat des de la integració de baseline. Es fusiona mitjançant el mecanisme
normal de PR amb SHA esperat, conservant l'evidència dels checks fallits.
Aquest criteri és específic d'aquesta integració, no una excepció permanent
per a futures PR ni una aprovació de PRE, fiscalitat o desplegament.
