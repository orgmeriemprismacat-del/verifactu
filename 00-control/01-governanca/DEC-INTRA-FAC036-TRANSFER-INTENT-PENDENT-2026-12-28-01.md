# DEC-INTRA-FAC036-TRANSFER-INTENT-PENDENT-2026-12-28-01

**Acord explícit de Meriem, 28/12/2026:** quan hi ha una intenció Redsys pendent sense cobrament, cal poder registrar la transferència real rebuda sense autorització de cancel·lació bancària de l'intent.

## Abast i precedència

SUPERADA PARCIALMENT la regla anterior de DEC-INTRA-FAC036-OPERACIO-PREVIEWS-2026-12-28-01 i DEC-INTRA-FAC036-TPV-INTENT-SENSE-COBRAMENT-2026-12-28-01 que bloquejava qualsevol transferència per una intenció oberta. Aquesta excepció s'aplica al primer cobrament ordinari CURS UC023: un únic intent CREATED/PENDING amb operació INTENT_CREATED, cap factura ni CHARGE, mateixa inscripció, IDPAG, import, contracte, moneda i graf comercial original de UC014. No és una renovació, revocació o cancel·lació UC112. No permet inventar un cobrament, substituir la comanda o el seu snapshot, ni alterar les portes de negoci.

- La comprovació de l'assistent distingeix intent de cobrament. Comprova l'absència de notificacions, evidència signada, jobs, revocacions, custòdies i claims del DS_ORDER i aliases. Si l'evidència no concorda manté revisió.
- El propietari original confirma la transferència amb banc, referència, data, import i dades fiscals. Reutilitza el graf comercial original; l'enriquiment fiscal i la prova de l'intent queden al dispatch durable, no reescriuen el snapshot ni la intenció. Validacions fiscals, d'import, cobertura, deduplicació i autorització originals intactes.
- L'ordre advisory compartit amb ingress i worker es pren abans de FLOW i es manté a través dels commits d'aprovació/recepció. La prova es torna a contrastar sota bloqueig abans del commit fiscal. No es marca la intenció com cobrada per transferència.
- Si arriba després un TPV signat genuí, és un cobrament diferent, no un ACK de la transferència. El circuit existent de l'excés CURS el deriva a incidència (amb diagnòstic d'excés si les portes ja existents estan habilitades). Si encara hi ha saldo però el mateix esdeveniment congelat ja s'ha utilitzat per la transferència, queda en incidència per assignació nova, sense duplicar factura ni acreditar automàticament aquell rebut al mateix esdeveniment.

Alternatives descartades: cancel·lació obligatòria de qualsevol intent; esborrat o canvi fictici d'estat; reutilitzar el F1 bancari com a justificació d'un segon cobrament. Els intents múltiples, imports diferents del graf congelat, l'emissió de nou esdeveniment per a TPV tardà parcial i els especialistes PACK/GRUP/USOC/REGAL no s'amplien en aquesta excepció.

## Evidència i desplegament

Candidat FAC-036: Uc023PendingTpvTransfer, Uc023ManualCommercialSnapshotProducer, Uc023HistoricalCommercialReconciliation, ManualWorkspaceUc023Guard/Command, ManualLinkedSettlementReader, RedsysCourseSettlementHandler i JS de factura manual. Prova PHP pura de 20 discrepàncies i identitat coincident, regressió de classificació UC023, lint PHP WASM i node --check. Cap DDL nou; desplegar fitxers modificats i classe nova junts per FTP als canals respectius. Sense modificar ni activar flags, sense simulacions operatives. Pendent validar MySQL real de sessions independents, prova HTTP sobre compra real i callback signat real; no GO automàtic ni afirmació de desplegament.
