# UC-128 · Auditoria del límit postal i consolidació controlada (16/10/2026)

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
5. **No acreditat:** endpoint/pantalla de proposta, expedient postal amb decisió, proveïdor geogràfic, propagació per destinació, notificació i recuperació. La mera presència de SQL de canvi de dades personals no demostra executor UC-128.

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
| `codi-drive/` i `original/` de formularis i writers | Comparació funcional pendent per fitxer | No restaurar GET, SQL fiscal antic ni copiar en bloc |

## Errors i recuperació exigits, no acreditats
- CP/població **conegudament** discrepants: no corregir-les silenciosament; el criteri exacte de revisió manual abans d'emetre resta pendent. L'absència d'un servei postal extern no bloqueja per si sola el desenvolupament.
- País estranger: no forçar CP espanyol; política de país encara no aprovada.
- Receptor empresa diferent d'alumne: utilitzar la font fiscal confirmada.
- Canvi després de `DS_ORDER`: mantenir snapshot signat immutable; determinar nova confirmació/intenció.
- Factura ja emesa: preservar `BILLING_*` i tramitar revisió/classificació UC-074/UC-005 si escau.
- Fallada de propagació: marcar destí pendent i reintentar idempotentment quan hi hagi writer aprovat; no afirmar reparació.
- Concurrència/idempotència/permís denegat: falten proves de circuit complet.

## Dependències i no-solapament
UC-112 (snapshot pre-TPV; PR #935 oberta), UC-069 (receptor entitat), UC-120 (canvi posterior de dades), UC-074/005 (correcció fiscal), canals WEB i intranet, i persistència entre WEB–SIF. **No modificar fitxers d'una altra PR sense conciliació.** Aquesta auditoria no assumeix #935 integrada a main.

## Proves i estats
- **PASS revisió estàtica:** inspecció dels quatre blobs PHP, AGENTS, fitxa i UML històrics i protocol.
- **NO EXECUTAT:** PHP CLI, proves unitàries, MySQL, HTTP, Redsys, SMTP, PDF/QR, AEAT, concurrència i E2E; no atribuir resultats de PR alienes.
- **NO EXECUTAT:** comparació línia a línia de `codi-drive` i `original` (requereix audit per fitxer), i verificació de configuració/dades d'entorn.
- **DESPLEGAT:** NO. Sense merge, FTP, migració, flags o dades modificades.

## Criteris pendents abans de GO
Prioritat acordada i registrada (DEC-UC128-MINIM-2026-10-16-01): comprovar dades fiscals exigibles i confirmació del receptor abans de snapshot, sense condicionar-ho a una API postal avançada. **Resten pendents:** contrastar camps fiscals obligatoris per país/tipus de factura, autorització/confirmació, i gestió de contradiccions conegudes; inspeccionar writers i adaptadors WEB/INTRA respecte de `codi-drive` i `original`; integrar el gate mínim pre-snapshot en el front propietari sense competir amb #935; acreditar traça, idempotència i proves de receptor empresa, DS_ORDER, concurrència, fallada de propagació i factura emesa; validar amb MySQL i E2E autoritzat. La font postal, proposta, regla versionada, validació CP/ciutat i normalitzador automàtic són **fase posterior**, no un gate de desenvolupament per si sols.

**Aquest dossier és una peça de consolidació documental limitada i no un tancament funcional.**
