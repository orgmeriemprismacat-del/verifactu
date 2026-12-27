# DEC-INTRA-FAC044-FISCAL-HANDOFF-COMPENSACIO-2026-12-27-01

Data: 27/12/2026. Mandat de Meriem: acabar el propietari fiscal FAC-044 i traspassos històrics mixtos, compensacions sense atribució fiscal, integrar main en mode transitori sense activar flags.

## Contracte i titularitat
- FAC044 conserva el propietari dels lots i del moviment monetari; UC074/UC005 i el propietari d'emissió F1 continuen sent els productors fiscals. No es crea una factura, un cobrament o una rectificativa des d'una inferència històrica.
- `FAC044_FREE_FISCAL_REQUEST_V2`: proposta no executable si manca capacitat de F1 de destinació o hi ha rectificació. La mateixa referència pot preparar-se de nou després dels documents fiscals reals.
- `FAC044_FREE_FISCAL_APPROVAL_V2`: afegeix `fiscal_documents.corrections` (mapa UUID F1 origen → UUID rectificativa i UUID classificació UC074) a l'aprovació privada V1. La signatura preexistent cobreix la petició, actor, lots i cèntims, destinacions, finestra temporal i SHA de l'abast actualitzat. No es transmet clau privada ni s'amplien permisos.
- Separació exacta de cèntims per origen i nova F1, relació DIFERENCIES individual, titular, snapshots congelats i auditoria nativa, absència d'assignació/consum de rectificativa, noves F1 dedicades i lliures. Revalidació abans de l'escriptura. Reclamacions immutables de documents a sif_audit_event, dins la mateixa transacció SIF i sota les files bloquejades, respectades també per UC071; PREPARE/ACK existent. V1 no permet reutilitzar una factura corregida.
- Les compensacions sense els dos punters fiscals es projecten contextualment només si el rebut complet COMPENSATION/CONFIRMED, identitat del crèdit, assignacions CREDIT_COMPENSATION i línies F1 originals acrediten una única partició de lots enters. Reconciliació conjunta del residu fiscal de CASH mixt. Conservació de la identitat física, sense canviar punters, imports, crèdits ni factures. No hi ha FIFO ni adjudicació proporcional. Relectura nativa del crèdit i del graf segueix obligatòria.
- Límits de cerca (màxims de files i passes del resolutor) i REVIEW davant ambigüitat, més d'una línia candidata, reversió, procedència incompatible, falta de titularitat/consentiment o partició física no acreditada.

## Límits explícits
No és un productor automàtic de rectificatives ni noves F1: emissió per propietaris natius i aprovació privada independent abans del moviment. Cas directe dedicat, no facturació compartida, no reutilització d'un original ja reclamat en una segona reassignació parcial. El graf contextual no converteix inferència en autorització d'escriptura ni resol una compensació sense assignació fiscal existent, o un lot mixt físic sense tall durable. Cap gate, secret, migració o mode modificat; no s'activa cap flag. Sense GO de desplegament.

[Evidència local](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-27-fac044-traspassos-fiscals-compensacions-historiques.md).
