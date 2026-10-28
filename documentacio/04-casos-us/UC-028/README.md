# UC-028 — Registrar una devolució

**Auditoria nova: 28/10/2026.** Baseline revisada: `main@ebc252d5fbe687741405b14262c1feddb821b272`.
**Estat global: IMPLEMENTACIÓ PARCIAL.** Hi ha un nucli econòmic i consumidors reals integrats; aquest lot publica correccions pròpies i documentació revalidada en una branca. No acredita desenvolupament complet de la UC general, integració del lot a main, validació al hosting ni desplegament.

## Contracte revalidat

UC-028 registra al SIF una devolució econòmica sobre una factura existent. No ordena el retorn al banc i no acredita, per la sola existència de `payment_transaction.ESTAT=CONFIRMED`, que el banc l'hagi executat. La classificació fiscal i una eventual rectificativa són UC-074/005; registrar el retorn no emet factura, número fiscal, hash o registre AEAT.

El camí amb inscripció origen persisteix un `REFUND`, la seva assignació `INVOICE_REFUND`, la sortida `REFUND_EXIT` i el consum dels lots de la mateixa factura. Una referència/clau reutilitzada exigeix coherència econòmica. El canal auditat ha de conservar `REQUESTED` i el resultat terminal; els efectes econòmics i el terminal correcte comparteixen transacció. Un error de procedència no pot deixar una devolució parcial encara que el consumidor capturi l'error i confirmi altra feina.

Fonts aplicades, sense nova regla de negoci o fiscal: [AGENTS](../../../AGENTS.md), [registre de decisions](../../../00-control/01-governanca/registre-decisions.md), [protocol](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), entrades «Fase 5» de 05/06 i «Fase 11 devolucions manuals» de 12/06, `DEC-UC086-IMPLEMENTACIO-2026-10-26-01` i [UC006/T006-06 i gate 4](../UC-006/03-proves-evidencies-i-gates.md). El rebuig de Redsys sense font autoritativa ja existeix al consumidor de canvi de curs de main.

## Canvis d'aquest lot

- `ManualRefundService`: la sortida de fons i la procedència passen al callback `afterPersist` de `PaymentService`, dins els savepoints existents de creació i reús. Es respecta la transacció/connexió del consumidor i es reutilitza `TransactionRunner` quan el servei posseeix la transacció. `BEGIN`/`COMMIT` no confirmats no retornen èxit ni provoquen una repetició automàtica.
- `ManualRefundActionService`: l'entrada manual rebutja `method=REDSYS` amb 409 dins el gateway auditat, perquè no té lector d'evidència autoritativa del proveïdor. Una referència o un booleà no el substitueixen. També rebutja el replay manual Redsys: cal consultar/reconciliar el moviment existent, sense crear una altra clau per esquivar el rebuig. El builder i el servei intern continuen disponibles per a consumidors que verifiquin l'evidència.
- Prova i runner UC-028 nous; els tests d'integració que porta #1338 es preserven. No s'editen `PaymentService`, `TransactionRunner`, el repositori de fons ni els executors propietat d'altres PR.
- Dossier, recorregut, procedència, dependències i evidència abans/després. Cap promoció del writer llegat.

## Dossier

- [Auditoria, recorregut, recuperació i pendents](01-auditoria-recorregut-2026-10-28.md).
- [Matriu de consolidació i comparació amb origen](02-matriu-consolidacio-2026-10-28.md).
- [Proves, logs, SHA i límits](../../05-proves-i-evidencies/UC-028/2026-10-28/README.md).

## Vigència de la documentació anterior

Es conserven la [fitxa històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-028.md) i l'[UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-028-registrar-devolucio.md); no s'han promocionat íntegrament.

**SUPERADA PER `EXEC-UC028-AUDITORIA-CONSOLIDACIO-2026-10-28-01`, només en els punts revalidats:** la descripció del nucli com a incapaç de registrar sortides per inscripció, comparar el payload idempotent o limitar el consum als lots de la mateixa factura: aquestes peces existeixen a main i s'han rellegit. També queda superada l'afirmació que només hi ha classes sense cap consumidor: CLI, baixa, canvi de curs i cancel·lació USOC tenen wiring identificat.

**No superats:** evidència bancària real, identitat del titular, canal general d'operador/recuperació, variants compartides, dependències #905/#1295 i qualificació d'entorn. La instrucció genèrica de la fitxa històrica sobre «emetre factura abans de cobrar si no existeix» no s'aplica a UC-028: aquest servei exigeix factura existent i no crea una venda per registrar una devolució.

## Estats separats

| Dimensió | Estat d'aquest lot |
| --- | --- |
| DOCUMENTAT | Sí, abast revalidat i fonts fixades. |
| IMPLEMENTAT A MAIN | Nucli i consumidors enumerats al dossier; les correccions d'aquest lot encara pertanyen a la candidata. |
| IMPLEMENTAT EN BRANCA | Correccions de transacció i frontera manual Redsys, tests i dossier. |
| PROVAT | PHP natiu amb PDO/persistència d'events simulats; recompte i logs a l'evidència. |
| CI REMOTA | Primera publicació: 14 workflows FAIL / 18 jobs sense passos executats, patró de #235. Cap PASS de CI; IDs i SHA a l'evidència. |
| VERIFICAT AL HOSTING | No; SQL, locks, HTTP entre hosts i proveïdors pendents. |
| DESPLEGAT | No. Sense merge, FTP, migracions, flags ni serveis externs. |

La UC completa no s'ha de tancar perquè aquest dossier o la prova del sublot siguin correctes.
