# UC-128 · Auditoria del límit postal i consolidació controlada (16/10/2026)

> **VIGÈNCIA: SUPERADA PARCIALMENT PER [02-coordinacio-uc087-csp-2026-10-16.md](02-coordinacio-uc087-csp-2026-10-16.md).** Les referències posteriors d'aquest dossier a canvis dels dos validadors compartits i al total de 41 PASS corresponen al HEAD històric de #945, abans de detectar el solapament amb #942. Ara el delta compartit s'ha retirat, el JavaScript inline incompatible amb la CSP també, i els contractes de província són pendents a #942. Consultar 02 per a l'estat vigent. No projectar proves antigues sobre el HEAD actual.

**Estat:** AUDITORIA ESTÀTICA PARCIAL · NO-GO · **FASES FUNCIONALS ACORDADES**; resten decisions operatives/fiscals i implementació. Aquest document no acredita execució E2E ni implementació postal completa.

## Tall exacte
- main: `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`.
- `AGENTS.md`: blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`.
- Fitxa històrica `documentacio-pendent-validacio/06-fitxes-funcionals/uc-128.md`: `93d5643e5e8030d6c6abab528ebd4f15f4899d7b`.
- UML històric `documentacio-pendent-validacio/07-uml-integrat/uc-128-normalitzar-adreca-cp-poblacio-abans-factura.md`: `0b1cee3e6e819ad75140d33f7d49aacce8cef02a`.
- `sif/src/Repository/LegacyCourseSnapshotRepository.php`: `2cc89998d3232b512247f1665c471f26f59b73d5`.
- `sif/src/Service/LegacyCourseInvoicePayloadBuilder.php`: `10860401d8b69f34e3bdc526838ac576e79b6f3c`.
- `sif/src/Service/InvoicePayloadValidator.php`: `5d479ef1f3f91b3196929bfc97da7c1eb5bd94be`.
- `sif/src/Repository/InvoiceRepository.php`: `a376bde31c6cbc6075d25fbfd3fd0ece0fcf828a`.
- Protocol de decisions: `cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`.

## Regla vigent / límit
La factura emesa i el seu snapshot fiscal són immutables. La normalització postal és **abans** de congelar receptor i adreça; no s'actualitzen retroactivament `BILLING_*` o PDF. El receptor empresa no hereta automàticament l'adreça de la inscripció. No s'accepta una proposta geogràfica com a confirmació del receptor.

**ACORDADA PRIORITZACIÓ** segons [DEC-UC128-MINIM-2026-10-16-01](../../../00-control/01-governanca/DEC-UC128-MINIM-2026-10-16-01.md): primer identificació/confirmació de receptor i dades fiscals necessàries; la manca de normalitzador geogràfic no bloqueja per si sola el desenvolupament; validació automàtica CP–població, propostes i servei extern queden per a una fase posterior. **PENDENT UC128-DEC-001 parcial:** requisits precisos per país i tipus de document, qui resol contradiccions conegudes i en quins casos és obligatòria la revisió; no són aprovats per aquest acord. No introduir heurístiques de CP espanyol universals ni aprovar automàticament `poblacions_validar`.

## Recorregut efectivament comprovat al codi (parcial)
1. `LegacyCourseSnapshotRepository::findInscriptionByIdpag` llegeix `ADRECA`, `Codi_Postal`, `Poblacio` de `inscripcions`.
2. `LegacyCourseInvoicePayloadBuilder` prefereix `confirmed_billing` si existeix; la branca alternativa construeix `billing.address/cp/city` amb les dades de la inscripció. La comprovació de `confirmed_billing` exigeix cadenes no buides per nom, NIF, adreça, CP, ciutat, país i email, però no acrediten correcció geogràfica.
3. `InvoicePayloadValidator::validate` comprova `billing.name` i `billing.nif`, però no fa correspondència país–CP–població.
4. `InvoiceRepository::insertInvoice` persisteix `BILLING_ADRECA/CP/POBLACIO/PROVINCIA/PAIS` provinents del payload; si manca país aplica `ES`. Aquesta inserció no acredita validació postal.
5. **Frontera de confirmació PAY verificada:** `web/pagina_confirmar_facturacio_{automatic,grup,pack,regal}.php` presenten dades editables i la confirmació; les quatre variants consumeixen `web/inc/CourseBillingConfirmation::normalize` (directament CURS o per `Gift/Group/PackBillingConfirmation`). Després d'aquest lot, `country=ES` obliga `province` no buida; país estranger no obliga província espanyola. UI avisa i `required` s'actualitza al navegador, però no substitueix el guard del servidor.
6. **Frontera signada SIF verificada:** `RedsysCoursePaymentIntentService` consumeix `CourseBillingConfirmationPolicy::normalize`; `RedsysGift/Group/PackPaymentIntentService` consumeixen respectivament `Gift/Group/PackBillingConfirmationPolicy`, que deleguen el bloc fiscal a `CourseBillingConfirmationPolicy`. El resultat alimenta `confirmed_billing`, `declared_payer` i la confirmació congelada; `assertSameFrozen` rebutja canvis de província en el reintent equivalent.
7. **No acreditat:** normalitzador geogràfic, expedient postal amb decisió, verificació de tots els canals d'intranet, propagació postal per destinació, notificació i recuperació E2E. La mera presència de SQL de canvi de dades personals no demostra executor UC-128.

## Fitxers i procedència
| Fitxer/conjunt | Classificació del tall | Acció |
|---|---|---|
| `LegacyCourseSnapshotRepository.php` | Ja consolidat com a lector, no com a validador UC-128 | Preservar |
| `LegacyCourseInvoicePayloadBuilder.php` | Ja consolidat com a constructor, comportament postal parcial | No canviar sense decisió; rastrejar receptors |
| `InvoicePayloadValidator.php` | Ja consolidat com a validador fiscal general, no postal | No introduir política arbitrària |
| `InvoiceRepository.php` | Ja consolidat com a writer fiscal immutable | Preservar |
| `documentacio-pendent-validacio/06-fitxes-funcionals/uc-128.md` | Històric; pendent revalidació completa | No promocionar en bloc |
| `documentacio-pendent-validacio/07-uml-integrat/uc-128-*.md` | Històric; models OBJECTIU i PARCIAL | Conservar i distingir d'executable |
| Confirmació mínima del receptor i dades pre-snapshot | Parcial / pendent de traça E2E | Aplicar la decisió aprovada; coordinar amb UC-112 i UC-069, sense competir |
| Normalitzador geogràfic avançat (font/versió/catàleg/propostes) | Fase posterior acordada, no acreditada | No condicionar el desenvolupament nominal només a aquesta integració |
| `web/inc/CourseBillingConfirmation.php` i `sif/src/Service/CourseBillingConfirmationPolicy.php` | Ja consolidats; **adaptats en aquesta PR** (province ES obligatòria) | Conservar el comportament de país estranger, confirmació, replay i receptor separat del pagador |
| `web/pagina_confirmar_facturacio_{automatic,grup,pack,regal}.php` | Ja consolidats; **adaptats en aquesta PR** (avisos i `required`) | No retirar els CSRF/nonce/contractes previs |
| `web/ajax/enviarInscripcio.php` vs `codi-drive/` i `original/` | Canònic adaptat; `poblacions_validar` només rep candidats | No restaurar via GET ni confondre candidat amb validació |
| `intranet/ajax/alumnes/guardarDadesFactura_Factures.php` vs `codi-drive/` i `original/` | **Substituït/retirat**: canònic desactiva edició fiscal directa | Mai ressuscitar writer llegat; seguir SIF |
| Altres writers `codi-drive/` i `original/` | **Pendent de determinar** | Revalidar per perímetre, sense promoció massiva |

## Errors i recuperació exigits, no acreditats
- CP/població **conegudament** discrepants: no corregir-les silenciosament; el criteri exacte de revisió manual abans d'emetre resta pendent. L'absència d'un servei postal extern no bloqueja per si sola el desenvolupament.
- País estranger: no forçar CP espanyol; política de país encara no aprovada.
- Receptor empresa diferent d'alumne: utilitzar la font fiscal confirmada.
- Canvi després de `DS_ORDER`: mantenir snapshot signat immutable; determinar nova confirmació/intenció.
- Factura ja emesa: preservar `BILLING_*` i tramitar revisió/classificació UC-074/UC-005 si escau.
- Fallada de propagació: marcar destí pendent i reintentar idempotentment quan hi hagi writer aprovat; no afirmar reparació.
- Concurrència/idempotència/permís denegat: falten proves de circuit complet.

## Dependències i no-solapament
UC-112 (snapshot pre-TPV; PR #935 oberta), UC-069 (confirmació fiscal i UI; PR #944 només documentació), UC-087 (camps receptor/país ES per defecte; PR #942 només documentació), UC-120 (canvi posterior), UC-074/005 (correcció fiscal), canals PAY/WEB/intranet i persistència entre WEB–SIF. Els fitxers executables del present lot es van contrastar contra `main` i les PR conegudes (#856, #852, #874, #939, #944, #942): no s'ha identificat solapament de fitxers en les PR inspeccionades. **No modificar fitxers d'una altra PR sense conciliació.** No donar #935/#942/#944 ni el canvi d'aquesta PR per integrats a main.

## Proves i estats
- **DOCUMENTAT:** aquest dossier, [DEC-UC128-MINIM](../../../00-control/01-governanca/DEC-UC128-MINIM-2026-10-16-01.md) i [evidència de proves](../../05-proves-i-evidencies/UC-128/2026-10-16-validacio-minima-pay-sif.md), en branca.
- **IMPLEMENTAT PARCIALMENT:** dos validadors PAY/SIF endurits i quatre pantalles amb camp de província condicionat a país ES; cap validació geogràfica ni mutació de factura, cap canvi dels serveis Redsys compartits.
- **PASS executat local:** PHP 8.4.24, dos runners exactes segons blob Git, `11/11 PAY + 12/12 SIF + 9/9 PAY UC-014 + 9/9 SIF UC-014 = 41/41`; `php -l` dels dos validadors i les seves dependències/runners; `node --check` del JS comú. Comparació estàtica dels quatre scripts de pàgina i dos writers legacy.
- **FAIL CI REMOTA sense passos:** workflow UC-128, run `38830180381`; jobs PHP 8.2/8.4 finalitzats `failure` però amb llista de passos buida i logs 404. **No es presenta com a FAIL de regressió PHP** ni com a PASS de CI.
- **NO EXECUTAT:** `php -l` de les quatre pàgines, navegador/HTML/CSP real, PHP 8.2 local, MySQL, HTTP, Redsys, SMTP, PDF/QR, AEAT, concurrència i E2E; no atribuir resultats de PR alienes. Comparació exhaustiva dels altres writers i configuració/dades d'entorn pendent.
- **DESPLEGAT:** NO. Sense merge, FTP, migració, flags o dades modificades.

## Risc de compatibilitat i retorns
- Els lectors PAY GRUP i REGAL preomplen `province=''` i `country='ES'`. Això força el receptor a completar la província en la pantalla abans de confirmar; comprovar UX/avisos a DEV i efecte d'una política CSP restrictiva.
- Els intents `PENDING` antics amb província ES buida poden requerir revisió i nou consentiment; no alterar el snapshot signat/ordre existent per superar el guard. Les vies particulars de cobrament GRUP/PACK no es donen per validades per aquests tests.
- `InvoicePayloadValidator` genèric no s'ha canviat; una emissió directa sense la frontera de confirmació PAY pot encara portar província buida i s'ha d'auditar en els seus propis canals abans de considerar completa UC-128.

## Criteris pendents abans de GO
Prioritat acordada i registrada (DEC-UC128-MINIM-2026-10-16-01): comprovar dades fiscals exigibles i confirmació del receptor abans de snapshot, sense condicionar-ho a una API postal avançada. **Resten pendents:** contrastar camps fiscals obligatoris per país/tipus de factura, autorització/confirmació, i gestió de contradiccions conegudes; inspeccionar writers i adaptadors WEB/INTRA respecte de `codi-drive` i `original`; integrar el gate mínim pre-snapshot en el front propietari sense competir amb #935; acreditar traça, idempotència i proves de receptor empresa, DS_ORDER, concurrència, fallada de propagació i factura emesa; validar amb MySQL i E2E autoritzat. La font postal, proposta, regla versionada, validació CP/ciutat i normalitzador automàtic són **fase posterior**, no un gate de desenvolupament per si sols.

**Aquest dossier és una peça de consolidació documental limitada i no un tancament funcional.**
