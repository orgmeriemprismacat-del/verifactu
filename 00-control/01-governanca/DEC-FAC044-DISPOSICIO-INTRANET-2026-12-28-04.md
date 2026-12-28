# DEC-FAC044-DISPOSICIO-INTRANET-2026-12-28-04

## Acord de Meriem (28/12/2026)

> doncs acaba d'adaptar l'anul·lació massiva pagada i els traspassos i conservacions de diners al circuit simplificat, sense autoritzacions externes innecessàries. integra-ho amb el main, en mode transitori, sense flags ni simulacions.

Continuació i superació parcial de [DEC-FAC044-ACCIO-INTRANET-2026-12-28-03](DEC-FAC044-ACCIO-INTRANET-2026-12-28-03.md). L'acció INTRANET amb ACL de negoci és la decisió, no un productor de documents d'autoritat extern ni una acreditació inventada. Mantenir origen i import real, fiscalitat executada, reserva, fences, versió de cas, idempotència, escriptor SIF i ACK WEB.

- CUR010/AL012: fill pagat ordinari d'anul·lació, cobrament directe únic, decisió UC006 REVIEW i rectificativa real completa. Reutilitzar la reserva exacta existent amb àlies causal del curs, sense signatura externa duplicada.
- FAC044/AL025: traspàs de reserva de baixa/anul·lació ordinària a una matrícula ordinària del mateix alumne i destinatari fiscal amb factura F1 existent, capacitat i rectificació origen. Validar i segellar la selecció a PAY, mantenint reserva fins la projecció/ACK.
- FAC044 conservació total/parcial sota cobertura fiscal real igual a l'import conservat i reserva actual. No alliberar diners rectificats i no protegits per una factura en vigor; no és crèdit lliure ni una devolució efectuada.
- No activar flags, no SQL mutatiu, ni migracions, ni crons nous. No alterar gate, permisos o proveïdors especials dels casos no coberts. Rectificació no emesa: resoldre pel circuit fiscal real vigent; no inferir classificació. Mantenir recuperació de moviments històrics, propietaris diferents, multi-arrel i compensacions complexes.

Evidència: lint de PHP/JS i 14 contractes purs locals PASS; DEV físic NV, sense creació ni mutació dels 15 expedients. Desplegament i proves: [runbook](../../documentacio/07-operacio-i-desplegaments/FAC044-DISPOSICIO-INTRANET-2026-12-28.md).


**SUPERADA PARCIALMENT PER [DEC-FAC044-RECTIFICACIO-SALDO-2026-12-28-05](DEC-FAC044-RECTIFICACIO-SALDO-2026-12-28-05.md)** en l'automatització de la rectificativa íntegra ordinària i la conservació de saldo lliure conciliat. La resta de límits es manté.
