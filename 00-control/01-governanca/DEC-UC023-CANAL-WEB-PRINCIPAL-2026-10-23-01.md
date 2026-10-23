# DEC-UC023-CANAL-WEB-PRINCIPAL-2026-10-23-01 — Pagament fraccionat ordinari WEB/PAY, intranet excepcional

**Estat:** ACORDADA EXPRESSAMENT per la responsable el 23/10/2026, com a aclariment d'abast després de la revisió de la UC-023. **No és una nova forma de cobrament ni l'aprovació d'una nova ruta econòmica.**

**Expressió de la responsable:** «[Passar pagaments] és una opció de la pàgina de la intranet, només en cas d'error o de transferència. Si paguen des de la web, hauria de ser com un pagament normal».

**Abast:** UC-023 Registrar fracció; UC-014 CURS WEB/PAY/Redsys; UC-002 pagament sobre factura existent; UC-025 diagnòstic TPV; UC-052 incidències; «Passar pagaments» (issue #1233); PR #929, #1228, #1236, #1238. Preserva DEC-FRAC-2026-10-11-01..06, DEC-PASSAR-PAGAMENTS-2026-10-23-01 i DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.

## Decisió funcional

**1. Via ordinària/principal: WEB → PAY/Redsys → SIF.** Quan un alumne paga un curs en una o més fraccions des de la web, segueix el mateix checkout i confirmació de pagament que qualsevol compra. La selecció d'import/fracció, saldo pendent, intenció Redsys, `DS_ORDER`, callback signat, worker, alta/reús de factura i assignacions són responsabilitat dels components de compra CURS ja existents a **UC-014**, juntament amb les regles transversals UC-023. Secretaria **no** ha de comprovar manualment al banc ni prémer «Passar pagaments» per materialitzar una compra WEB confirmada; no afegir aquesta pantalla com a pas obligatori, segon checkpoint ni escriptor econòmic paral·lel.

**2. Mateixa regla fiscal independentment del canal.** Per cada cobrament **realment confirmat**, el SIF reusa la factura vàlidament emesa i pendent, si existeix, o emet **només la cobertura encara no facturada**, quan correspongui. El cobrament real es representa una única vegada amb `payment_transaction` (`CHARGE`), `payment_allocation` i atribucions `enrollment_fund_movement` segons els fluxos canònics, amb import exacte i idempotència. Una inscripció pot tenir múltiples fraccions/factures, però mai es factura dues vegades el mateix import.

**3. Via excepcional de la intranet: transferències i errors de processament.** «Passar pagaments» s'empra quan el cobrament s'ha fet per **BBVA/Caixa** i una persona autoritzada ha comprovat l'ingrés al banc, o quan hi ha una **incidència de pagament ja fet** que requereix recuperació/conciliació supervisada. No és una via alternativa per repetir els pagaments WEB/TPV que ja han funcionat.

**4. Recuperació TPV sense nou cobrament per defecte.** «Analitzador TPV» (UC-025) localitza possibles cobraments no processats o discrepants. Abans de qualsevol acció de recuperació, consultar `DS_ORDER`, intenció, notificació signada, cua/worker, `payment_transaction`, `payment_allocation`, factura i projecció WEB. Si el rebut Redsys ja està comptabilitzat, **no** crear un altre `CHARGE` ni una altra F1. Si el problema és només una projecció fallida, recuperar només la projecció. Si el resultat del cobrament és ambigu, mantenir `REVIEW_REQUIRED`. Un `INCIDENT` terminal **no** autoritza replay manual sense la política aprovada de UC-052/#1139.

**5. Confirmació humana exclusivament pertinent al pagament bancari manual.** La casella aprovada a DEC-PASSAR-PAGAMENTS-2026-10-23-01 per BBVA/Caixa no s'exigeix a l'alumne que paga per Redsys a la web. La persona que confirma un ingrés bancari deixa una evidència d'operador autenticat i auditada; aquesta no es presenta com a signatura independent del banc. El receptor fiscal alternatiu i les entitats guardades només s'utilitzen quan s'ha de confirmar una nova emissió i es tenen els permisos necessaris; no es reescriu el receptor de factures emeses.

## Evidència de codi i propietaris

**Baseline inspeccionada:** `main@cb6cbb2093334fb4a6f2b1d3e7b357710a78efc8`.

- La [fitxa vigent UC-014](../../documentacio/04-casos-us/UC-014/01-fitxa-funcional-vigent-2026-10-17.md) ja descriu selecció de total/fracció al checkout WEB, intenció PAY SIF, notificació signada, worker i cobertura fiscal. Components de `main` contrastats: `sif/src/Service/RedsysCourseSettlementHandler.php` (`4e017c7c3ad8da5db3d1f7f2ae28358310894e74`), `RedsysCourseInstallmentPaymentService.php` (`87088500474cd09fe2d3e9e4882e06030f401cd1`), `RedsysCourseReceiptIssuer.php` (`406d6737e2f24363be064f0b51fe79ec257057fa`). **Implementat a main no vol dir provat en entorn o desplegat**.
- #929 i #1228 desenvolupen la primera F1 manual quan no existeix factura, **no el checkout WEB ordinari**.
- #1236 i #1238 incorporen el contracte de revisió humana i la composició fiscal manual, **només per a la via excepcional**. No modificar automàticament el checkout WEB, ni crear un segon `TransactionRunner` d'alta dels pagaments Redsys.
- #916 analitza TPV, no registra cobraments per si sola. #903/UC-002 cobreix el consumidor sobre factura existent; les fronteres d'intranet econòmica segueixen bloquejades a `503` fins a acceptació conjunta. #1139/UC-052 exclou que es reactivi `Passar pagaments` per recuperar incidents terminals sense decisió explícita.

## Exemples d'acceptació

| Situació | Recorregut correcte |
|---|---|
| Alumne paga primera fracció de 50 € des de WEB amb targeta | Checkout WEB/PAY, confirmació Redsys, una sola liquidació SIF i F1 de la part sense cobertura, si pertoca. **No passar per la intranet.** |
| Alumne paga segona fracció de 40 € per Redsys | Segona ordre legítima, idempotència per rebut, factura prèvia o nova cobertura segons saldo i factures; cap operador. |
| Empresa té F1 total abans de pagar, l'alumne paga una part per WEB | Assignar a F1 existent; **no emetre una altra F1** pel mateix import. |
| Alumne fa una transferència a BBVA/Caixa | Comprovació humana bancària i via excepcional de la intranet, amb traça de referència, import, actor i receptor. |
| TPV pagat però callback/worker pendent o fallit | Diagnosticar ordre i cua, recuperar **el processament original** quan sigui segur; no repetir l'efecte econòmic. |
| SIF té CHARGE, però WEB no reflecteix el cobrament | Recuperar només projecció WEB, mai nova factura o CHARGE. |
| `DS_ORDER` ja processat | Retornar cobrament original/reutilització/conciliació, no tornar a cobrar. |

## Límits de l'acord

**Aprovat:** distinció via WEB normal vs intranet excepcional, sense passos manuals addicionals per a l'alumne. **No autoritzat per aquesta aclariment:** retirar `503/410`, barrejar recepcions TPV/transferència, saltar permisos, inventar dades bancàries, activar flags, executar migracions, modificar factures immutablement, fer merge o desplegar.

**Estat de lliurament:** DECISIÓ DOCUMENTADA en PR #1234 fins a eventual merge; ruta WEB existent en codi `main`, però la seva verificació física completa continua **AJORNADA**; via manual en PR #929/#1228/#1236/#1238, en branques i no operativa. Cap prova d'entorn executada per aquesta anotació.
