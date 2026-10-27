# UC-088/18 — Auditoria i implementació de l'agrupació multiconcepte

> **Fotografia històrica del 26/10:** el [dossier21 del 27/10](21-completitud-implementacio-2026-10-27.md) completa en l'arbre local els connectors que aquí es registraven com a pendents. Es conserven íntegres les proves i el resultat d'aquest tall; la verificació de hosting/desplegament continua separada.

**Data:** 26/10/2026. **Base auditada:** `46da43261aa29de0360ac4d99bf7830c6a7c5e6a`. **Abast:** codi local del classificador documental, frontera central de validació, receptor fiscal de CHARGE multifactura i comprovació de les peces UC-088 ja existents. Aquesta revisió no canvia decisions de negoci ni constitueix una qualificació tributària.

## Fonts i dependències contrastades

S'han llegit `AGENTS.md`, el registre i protocol de decisions, `DEC-FRAC-2026-10-11-01..06`, `DEC-INT-PACK-GRUP-2026-10-12-01`, la decisió UC-088 de 20/10 i els dossiers 02–17. La fitxa i l'UML a `documentacio-pendent-validacio/` són antecedents, no el contracte vigent.

Consulta de GitHub del 26/10/2026, sense modificar PR:

| PR | HEAD consultat | Estat observat | Implicació |
| --- | --- | --- | --- |
| #856 | `724f0f3c309756a14766cc084fdffc1be5190ce6` | OPEN / DRAFT / no fusionada | Preflight i fraccions; no importar el writer bloquejat ni el disseny retirat N receptors/1 CHARGE |
| #1099 | `701d17a22eb9cf5f3315e412dcbe052151b95132` | OPEN / DRAFT / no fusionada | Integració candidata; declara expressament pendents l'adaptador autoritatiu, les parts, els intents i la liquidació separada |
| #932 | `7be157da393cb606b347b5123f7e3ad40b28aa27` | OPEN / DRAFT / no fusionada | Dossier i runners; no acredita un classificador runtime integrat |
| #1006 | `216f17599a2671ea12de5660270723475bafe95d` | OPEN / DRAFT / no fusionada | Checkout/retorn PACK parcialment promocionat; conservar la propietat del front |

## Matriu d'auditoria de la base

| Requisit | Evidència executable a la base | Troballa i acció |
| --- | --- | --- |
| Decidir agrupació independentment del pagament | Builders PACK/GRUP creen diverses línies; l'UML només proposava `MultiConceptInvoiceDecisionService` | Falta un classificador explícit. Incorporar decisió documental sobre components ja qualificats i impedir contradiccions explícites al document únic |
| Un receptor fiscal i un emissor per document | `billing` de capçalera, `FiscalRecipientIdentificationBoundary`, emissor runtime de `FiscalSnapshotFactory` | La capçalera no demostra identitat per cada concepte; no ignorar metadata explícita incompatible ni transformar-la en autorització legal |
| Totals, descomptes i línies exactes | `InvoicePayloadValidator::assertLineTotalsMatchHeader`, `DecimalAmount`, builders i `SharedInstallmentFiscalLineBuilder` | Ja existeix conciliació en cèntims. Reutilitzar-la; la carència de l'UML històric està superada |
| Règim fiscal per línia | `FiscalMapper::desglose` suporta desglossos EXEMPT, TAXABLE i NOT_SUBJECT | Règims diferents no impliquen necessàriament documents diferents. Conservar la semàntica del mapper i l'exempció explícita; no inferir E1 per a qualsevol producte |
| Cobertura anterior i fraccions | `ConfirmedReceiptInvoiceRoutingPolicy`, `SharedReceiptDistributionCoordinator`, emissors d'instal·lament | La nova agrupació no substitueix el routing ni reemet una factura existent |
| Fracció seleccionada d'un sol receptor | `PackRecipientPaymentSlicePlanner`, consentiment scoped i lector de primera fracció | Peces pures/read-only ja presents, sense intent bancari independent connectat |
| Segones fraccions i traça per línia | Ledger pur, projector d'assignacions i pont del dossier17 | Falta l'adaptador SQL autoritatiu complet; factura multilínia històrica sense atribució explícita continua en REVIEW |
| Vincular receptor legal per matrícula | Preparació, guards de mutació/referències i preview bloquejat | No són escriptors ni prova de dret fiscal. No desactivar el 409 deliberat del prototip de #856 |
| Cobrar receptors diferents sota el mateix IDPAG | DEC-UC088 i guards fail-closed | Calen pagaments separats amb identitats pròpies. L'executor complet continua pendent |
| Impedir un CHARGE multifactura amb receptors diferents | `PaymentRepository::createPayment` no tenia comprovació fiscal transversal | Incorporar guard sobre capçalera i snapshot ALTA originals, també en replay; el mateix receptor amb diverses factures continua permès |
| Custòdia i reintent de documents | Lectura fiscal compartida, classifier de resultats i worker boundary | Verificar regressions; una factura compartida no es pot lliurar a un alumne sense autorització |
| Executabilitat de les proves UC-088 | Un runner PHP tenia una coma absent i tres scripts estàtics cercaven signatures/seleccions antigues | Corregir el runner i els selectors dels tests; executar PHP i Node natius, sense substituir-los per inspeccions de text |

## Implementació d'aquesta revisió

`MultiConceptInvoiceDecisionService::decide` rep una llista de components `{component_id, issuer:{nif}, invoice, existing_invoice_uuid?}`. Cada `invoice` és un snapshot F1 complet, amb any explícit i moneda EUR, que passa pel validador fiscal existent. La proposta ordena components de manera determinista i agrupa nova cobertura per emissor, receptor, sèrie, any, tipus, moneda i context documental compatible. Les diferències d'operació comercial, dates o condicions de preemissió no es descarten per agrupar. Retorna:

- `SINGLE_DOCUMENT_COMPATIBLE`, `SEPARATE_DOCUMENTS_REQUIRED` o `REVIEW`;
- `documents` amb identitats, `component_ids` i total; `existing_documents` amb identitat prèvia preservada;
- `new_invoice_required` i empremta `decision_sha256` del conjunt canònic.

`new_invoice_required` descriu cobertura candidata i no és una ordre d'emissió. Un UUID de factura prèvia repetit, una cobertura parcial sense links quantitatius o el mateix UUID de línia comercial repetit entre components de nova cobertura porta a REVIEW; no es reparteixen imports inventats. Línies de producte/descompte legítimes dins un mateix component no es confonen amb components duplicats. Documents especialitzats diferents de F1 o monedes diferents d'EUR també requereixen revisió en aquest contracte.

`assertSingleDocument` està connectat a `InvoicePayloadValidator`, a `FiscalSnapshotFactory::freeze` i a `RegistrationSnapshot::invoice` abans de llegir la cadena fiscal. Contrasta metadata explícita `issuer`, `issuer_nif`, `billing`, `recipient`, `billing_recipient`, `fiscal_recipient` i `recipient_key`, incloent valors presents amb `null`. La comprovació de règims, bases, quotes i màxim de 12 detalls reutilitza `FiscalMapper::assertQualifiedInvoiceLines`; no es crea una segona taula fiscal de decisions.

El desglose es comprova tant per component com per grup resultant: dos components vàlids individualment no poden declarar-se compatibles si el document conjunt supera el límit de detalls fiscals.

El classificador documental i el guard central conserven aquestes fronteres:

1. Treballar amb conceptes i dades fiscals ja qualificats pel circuit propietari; no deduir emissor o receptor de l'alumne, la targeta, el primer ítem o l'`IDPAG`.
2. Separar documents quan les identitats o condicions documentals són incompatibles, preservar factures preexistents i conservar línies, imports i correlació dels components.
3. Revalidar qualsevol metadata fiscal explícita de les línies al validador central abans de numeració o persistència. La seva absència conserva el contracte històric de capçalera i no es presenta com a acreditació jurídica individual.
4. Mantenir l'emissor real fixat server-side per `FiscalSnapshotFactory` i els guards UC-087/069. No introduir múltiples emissors a la mateixa cadena fiscal.
5. No convertir un pla documental en una ordre de cobrament ni en un bypass dels guards de fraccions, intents o cobertura.

També s'ha tancat una manca transversal del writer econòmic. `PaymentSingleRecipientGuard::assertLocked` es crida des de `PaymentRepository::createPayment` abans d'inserir el moviment, per a CHARGE que abasta dues o més factures. Llegeix amb locks la capçalera i el primer registre ALTA de cada factura, exigeix paritat de l'identificador i compara la identitat fiscal canònica. La identitat NIF admet la seva normalització de presentació; IDOtro conserva la tupla país/tipus/document. Aquesta lectura històrica no activa el flag d'emissió IDOtro. Identitats diferents, snapshot absent o contradictori → 409 abans d'escriure. `PaymentService` aplica la mateixa barrera sobre les assignacions persistides després de validar l'equivalència del replay, abans d'aliases o callbacks.

`InvoiceService` també comprova el bloc original de pagament abans de construir les assignacions canòniques, perquè aquella transformació no descarti selectors no suportats. La seva via pròpia de replay d'una factura amb cobrament aplica el mateix guard fiscal després de contrastar les assignacions guardades.

Les devolucions/compensacions i el replay antic d'una sola factura conserven els seus contractes. El guard no crea els dos intents independents que necessitarien receptors diferents ni canvia el destinatari d'una factura històrica.

La frontera econòmica també rebutja selectors de fracció encara no executables (`recipient_payment_scope`, `confirmed_recipient_payment_scope`, `selected_inscription_ids` i `recipient_key`) a l'arrel i a les assignacions, incloent `null`, abans de consultes o escriptures. Una variant de majúscules o espais de CHARGE no pot evitar la comprovació.

La revisió conserva la compatibilitat de F2 sense metadata fiscal addicional. L'absència d'un camp opcional no és una afirmació d'elegibilitat legal, mentre que una contradicció explícita no es pot ignorar.

## Criteris de prova

- Dos conceptes del mateix emissor i receptor: agrupació compatible i totals exactes.
- Mateix `IDPAG` amb receptors diferents: separació documental i cap autorització de CHARGE conjunt.
- Emissor, receptor o document explícit d'una línia contradictori: rebuig abans de persistència.
- Diferents règims fiscalment classificats: conservació dels desglossos sense imposar una separació arbitrària.
- Factures prèvies, descomptes i cèntims: no reemetre, no duplicar ni perdre imports.
- Entrada malformada, component duplicat, identitat no canònica i metadata present amb `null`: error tipificat.
- Reexecució de runners UC-088 existents i comprovació de compatibilitat dels builders i emissors afectats.
- CHARGE multifactura: mateix receptor acceptat; receptor diferent, ALTA absent/alterat i replay mixt rebutjats abans d'escriptura o callback.

**Resultats focals ja executats:** PHP **8.4.27**, Node **24.19.0** i MySQL **8.4.13** locals. El PHP s'invoca amb el wrapper disponible a `/workspace/cloud-setup/bin/php`; no es pressuposa una ordre `php` al PATH general.

| Comprovació | Resultat executat | Límit |
| --- | --- | --- |
| `run-uc088-payment-single-recipient-no-db.php` | 33/33 comprovacions correctes | Classe real amb PDO sintètica, selectors no suportats i variants de CHARGE |
| `run-uc088-multiconcept-decision-no-db.php` | 80/80 comprovacions correctes | Classificador, context documental, règims mixtos/desglose agregat, cobertura prèvia i fronteres centrals sense BD/xarxa |
| `run-uc088-payment-single-recipient-mysql.php` | 6/6 tests correctes | MySQL local aïllat: rebuig abans d'escriure, writer directe, mateix receptor/replay, dos pagaments per receptors diferents dins el mateix IDPAG, replay antic mixt sense aliases i emissor públic que no descarta selectors |
| 19 runners PHP UC-088 purs / amb PDO sintètica, inclosos els dos nous | 19/19 runners correctes, 576 assercions, després de corregir la coma absent | Proves natives PHP; no equivalen a E2E bancari |
| 15 scripts estàtics JS UC-088 | 15/15 scripts correctes, 348 controls, després d'actualitzar tres selectors | Contractes de fonts, separats dels runners PHP executats |
| Lint de 15 fitxers PHP afectats | 15/15 correctes | Validació de sintaxi separada de les proves de comportament |

**Comparació de regressions:** la suite completa del HEAD base, executada separadament sobre el seu arbre immutable, dona **3.271 PASS / 367 FAIL**. La comparació focal de 28 classes afectades dona **152 PASS / 58 FAIL a la base**, i **158 PASS / 58 FAIL al candidat final**: els 210 casos comuns tenen el mateix resultat, els 58 missatges de fallada són idèntics i els sis casos nous són correctes. **Cap regressió nova en aquest conjunt comparat.** La suite general no és verda: les fallades preexistents no s'han reclassificat com a èxits i el resultat focal no certifica totes les altres funcionalitats.

La primera execució exploratòria de la suite general va acabar **ABORTED** i queda exclosa dels recomptes. La comparació utilitza l'execució posterior completa de la base. Cap PASS es dedueix de les evidències estàtiques antigues.

**Evidència reproduïble:** [resultats locals, versions, ordres i límits](../../05-proves-i-evidencies/UC-088/2026-10-26-local-validation.json). El sisè cas MySQL de la frontera pública `InvoiceService` ha passat en la repetició final i està inclòs en el recompte focal consolidat de 158/58. La comprovació final de grouping80, guard33 i MySQL6 no detecta canvis de fonts durant l'execució.

## Estat i continuació

**DOCUMENTAT:** auditoria, fitxa i UML vigents en aquest conjunt local de canvis. **IMPLEMENTAT:** classificador documental, guards centrals d'emissió i CHARGE/replay en l'arbre local. **PROVAT:** 34 runners PHP/JS, sis casos MySQL locals i comparació focal anterior. **VERIFICAT AL HOSTING:** no. **DESPLEGAT:** no.

El tancament operatiu complet requereix: font SIF verificable d'elegibilitat per servei, lector SQL íntegre sota locks, vinculació de parts transaccional i idempotent, intents independents per receptor, settlement/assignacions/replays i recuperació postcommit. També cal validació fiscal dels tercers i comprovació de Redsys/AEAT/documents als entorns corresponents. **UC-088 global PARCIAL / NO-GO** fins que aquests requisits tinguin evidència; la compatibilitat documental resol només el seu àmbit.
