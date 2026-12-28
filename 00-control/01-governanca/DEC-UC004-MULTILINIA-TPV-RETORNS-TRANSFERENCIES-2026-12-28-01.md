# DEC-UC004-MULTILINIA-TPV-RETORNS-TRANSFERENCIES-2026-12-28-01

Data: 28/12/2026. Abast: FAC-002, FAC-009, FAC-016, FAC-036, FAC-037, FAC-044. Continuació de la PR #2525. Candidata en mode transitori; sense activar flags ni executar moviments reals.

## Contractes

- Retorn TPV indirecte: registrar exclusivament un retorn extern efectivament acreditat, amb el rebut i l'origen Redsys signats (`redsys_origin`: UUID del CHARGE i DS_ORDER), notificació original validada, titularitat i quantitat confrontades, ordre de retorn distinta de l'original i idempotència del rebut. Cap operació contra el processador; no és una ordre d'enviament TPV. El mateix origen físic ha de cobrir totes les parts del rebut indirecte.
- Línies lliures independents: un únic REFUND extern pot liquidar diverses reserves autoritzades, de factures i titulars diferents si cadascuna acredita el dret i, per transferència a un titular diferent, el consentiment/cessió. Previsualització vinculada a expedients, versions i imports; revalidació amb locks i registre atòmic. Journal v2 amb atribució per aplicació de crèdit, expedient i origen; lectura compatible amb v1. Cap moviment artificial de matrícula. Igualment es preserva la titularitat provada en el terminal mixt natiu línia lliure + matrícula.
- Quota d'entitat USOC i retorns indirectes de matrícula: mateixa comprovació del CHARGE TPV i evidència de retorn; titular diferent requereix dret acreditat segons el terminal. No s'inventa una nova titularitat ni es modifica el receptor fiscal.
- Transferències històriques: lectura del dèbit d'origen i crèdit de destí únicament amb abast fiscal i matrícula exactes, moviment confirmat, productor històric reconegut, cadena monetària verificable, sense reversió i amb quadratura en cèntims. No es reconstrueixen ni reescriuen els moviments originals. Les arrels PACK/GRUP històriques actives sense arrel nativa poden projectar-se si la partició comercial materialitzada és exacta; es confronta amb el saldo anterior/posterior WEB. No es fa projecció destructiva per inferència, ni s'atribueix a arrels natives sense journal.

## Límits i acceptació

Segueixen en revisió els orígens TPV sense evidència signada, titularitats no acreditades, transferències sense abast o amb reversions i historials amb ajustos sense atribució inequívoca. Les combinacions heterogènies de terminals (USOC + línia lliure no nativa + matrícula/nativa en un únic rebut), múltiples aplicacions d'una mateixa línia en un únic expedient i rebuts històrics sense atribució de línia encara no tenen un terminal agregat general. No s'equipara la revisió amb una devolució executada.

Proves locals PHP-WASM/SQLite i contractes purs: devolució independent (28), compensació independent (29), compensació no nativa (21), terminal USOC (20), composició de rebuts (15), journal multilínia, cicle agrupat i projecció familiar. Les proves de distribució compartida donen 135 PASS i 1 FAIL (mateixa prova fallida a la base #2525; 134 PASS i 1 FAIL). Sintaxi PHP/JS i git diff --check. MySQL8 real, Sodium, HTTP DEV i proves reals TPV pendents. No s'han executat migracions ni desplegaments ni canviat cap configuració.
