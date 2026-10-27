# Fitxa funcional vigent — UC-088

**Versió:** 2.1, revisada el 27/10/2026. **Nom:** decidir agrupació i línies d'una factura multiconcepte. **Estat:** implementació local completa de l'abast actiu PACK/GRUP amb NIF; verificació de hosting i desplegament separats. [Circuit i evidència vigents](21-completitud-implementacio-2026-10-27.md).

## Objectiu i actors

Donada una operació amb diversos conceptes comercials, determinar quins poden compartir document fiscal i quins han de quedar separats. La decisió conserva el receptor, l'emissor, els imports, el tractament fiscal i els orígens de cada component. L'orquestrador SIF executa la regla; WEB/PAY i la intranet aporten comandes autenticades pels seus circuits, amb els permisos i comprovacions propis.

L'`IDPAG` és un vincle comercial i no determina el nombre de factures. Pagador declarat, titular dels fons, alumne i destinatari legal no són intercanviables.

## Precondicions i entrada

- Components identificats i no duplicats, dades comercials congelades, imports EUR exactes i tractament fiscal explícit.
- Emissor i receptor acreditats pel circuit propietari, tipus de document i condicions documentals coherents. Una dada enviada pel navegador no constitueix prova del dret fiscal.
- Cobertura fiscal anterior i historial econòmic rellegits sota locks quan el cas produeix una emissió o un cobrament. El planificador pur no executa aquestes lectures.
- Actor, canal, clau idempotent i correlació disponibles abans de la persistència segons el gateway del circuit corresponent.

## Regles vigents

| ID | Regla | Font |
| --- | --- | --- |
| UC088-R01 | Cada document té un únic emissor i receptor fiscal. Conceptes compatibles poden compartir document; no s'imposa factura única per IDPAG | DEC-INT-PACK-GRUP i DEC-UC088 |
| UC088-R02 | Cada pagament real correspon a un únic receptor. Si difereixen els receptors, fer pagaments separats, amb DS_ORDER i UUID_PAYMENT independents | DEC-UC088 de 20/10 |
| UC088-R03 | La factura vàlidament emesa conserva la seva identitat; el cobrament posterior s'hi assigna sense tornar a emetre la part coberta | DEC-FRAC-01 |
| UC088-R04 | Línies, descomptes, bases, impostos i total quadren en cèntims. Cap import es corregeix silenciosament | DEC-FRAC-03/05 i validador SIF |
| UC088-R05 | Una diferència de règim no és per si sola una ordre de separar documents; el mapper manté els desglossos de línia classificats | Contracte executable FiscalMapper |
| UC088-R06 | L'emissor fiscal real prové de la configuració server-side; cap concepte pot substituir-lo amb un emissor aliè al document | Frontera FiscalSnapshotFactory |
| UC088-R07 | Entrada amb receptor no acreditat, metadata contradictòria, cobertura incompleta o intent pendent deriva a error/REVIEW | DEC-UC088 i guards SIF |
| UC088-R08 | Amics és una variant aparcada i llibres una venda històrica d'una altra societat; no són noves variants a implementar | Decisions de perímetre de 16/10 |
| UC088-R09 | CHARGE sobre dues o més factures, nou o en replay: capçalera i ALTA originals han d'acreditar la mateixa identitat fiscal sota locks | DEC-UC088 i PaymentSingleRecipientGuard |

**PENDENT VALIDACIÓ FISCAL:** elegibilitat legal del destinatari segons servei i tercer pagador. Aquesta fitxa no substitueix l'assessorament ni aprova classificacions noves.

## Flux i sortida

1. El circuit propietari autentica la comanda i aporta els components comercials i fiscals ja qualificats.
2. La decisió documental compara identitats i condicions, conserva la cobertura preexistent i prepara els documents compatibles.
3. El validador central comprova la forma, identitats explícites, dades UC-087, línies i totals abans de numeració.
4. L'emissor SIF existent revalida sota la seva transacció els drets, la cobertura i la idempotència; emet només allò que correspon. El classificador no emet ni cobra.
5. La persistència fiscal/econòmica i la recuperació posterior segueixen el circuit propietari; outbox, documents i notificacions no causen una segona factura o un segon CHARGE.

La sortida del classificador és `SINGLE_DOCUMENT_COMPATIBLE`, `SEPARATE_DOCUMENTS_REQUIRED` o `REVIEW`, amb les identitats dels documents i components, els totals, la cobertura existent preservada i l'empremta de decisió. Un document no F1, moneda no EUR, cobertura parcial no quantificada, UUID de factura prèvia repetit o UUID de línia comercial solapat entre components de nova cobertura porta a REVIEW en aquest contracte. Les diferències de context comercial, dates o preemissió es conserven en la decisió de separació. Els UUID fiscals i econòmics nous només existeixen quan els crea el servei transaccional corresponent. La consulta mostra exclusivament documents autoritzats per al destinatari.

Quan un CHARGE abasta diverses factures, el writer econòmic comprova el receptor sobre els registres fiscals originals de totes elles. El replay revalida les assignacions guardades abans de callbacks o reparacions; un resultat mixt no es tracta com a èxit per tenir la mateixa clau idempotent.

## Errors i recuperació

Entrada malformada → error de validació; identitat o cobertura incompatible → conflicte/REVIEW. Un reintent equivalent reutilitza la identitat persistent del circuit corresponent. Cap error autoritza escritures alternatives al llegat, inventar un receptor o recobrar una notificació bancària ja registrada.

## Implementació, proves i pendents

El detall verificable del codi i les proves s'actualitza al [dossier18](18-auditoria-implementacio-agrupacio-2026-10-26.md). L'[UML20](20-uml-actual-final-2026-10-26.md) diferencia la frontera actual del circuit objectiu pendent.

El dossier21 implementa l'adaptador autoritatiu, binding de receptor confirmat al checkout, reserva i intent per receptor, settlement separat, recuperació, consulta i notificació, amb acceptació local i concurrència. Les PR #856/#1099/#1006 no s'han importat en bloc ni equivalen a funcionalitat integrada. Hosting, serveis externs i qualificacions fiscals especials continuen separats; cap activació o desplegament s'ha fet.

**Traçabilitat:** [decisió UC-088](../../../00-control/01-governanca/DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md), [DEC-FRAC](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md), [registre](../../../00-control/01-governanca/registre-decisions.md), [històric de la fitxa](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-088.md).
