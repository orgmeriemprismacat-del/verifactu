# UC-088/11 — Prevalidació pura de col·lisions abans d'assignar el receptor fiscal a una inscripció

**Data:** 21/10/2026. **Propietari del codi:** PR #856. **Main revisat:** `8ad7eadac467e089cb1e672b240563f391288cc5`. **Decisió:** DEC-UC088, un receptor fiscal per pagament i cobraments diferents si els receptors són diferents.

## Motivació

`PackRecipientCommercialPartyPreparation` (ja a main) prepara comandes per assignar **només inscripcions seleccionades** a un receptor fiscal, conservant el `NET_AMOUNT` comercial íntegre i el `PAYER` històric. Aquestes comandes encara no són una transacció autoritzada ni un SQL executable. Un escriptor futur ha de comprovar les col·lisions amb l'estat comercial real i no reassignar una línia ja congelada d'un receptor a un altre, ni confondre els cèntims d'un rebut parcial amb el preu de matrícula.

## Implementació

Nova classe pura `sif/src/Service/PackRecipientCommercialPartyMutationGuard.php`. `inspect($prepared,$operation,$lines,$parties)` rep **tota** la família comercial i l'estat de la part fiscal candidata procedents del SIF, com a files que el futur adaptador haurà de bloquejar. **No autentica ni bloqueja per si mateixa** aquestes files: són dades de treball per a un escriptor futur que haurà de rellegir-les dins la mateixa transacció, comprovar fonts legals i usar CAS amb `rowCount` exacte.

Proteccions implementades:
- operació PACK canònica, IDPAG, estat `READY_FOR_PAYMENT`, moneda EUR, classificació `BILLABLE` i absència de `UUID_INTENT`, `UUID_PAYMENT` i `UUID_FACTURA`;
- receptor fiscal NIF canònic, text fiscal XML segur/120 Unicode, `party_key` determinista diferent de `legacy-nif-sha256`, empremta de la confirmació i correu;
- 2..500 línies comercials completes, cada `UUID_LINE` i `source_id` immutable i únic, imports `NET_AMOUNT` exactes i idèntics als de les comandes, `receipt_allocation` estrictament positiva i no superior al preu comercial net;
- preserva totes les inscripcions no seleccionades, ordena els IDs i impedeix canviar de receptor fiscal si `PARTICIPANT_PARTY_KEY` ja apunta a una part no legacy;
- permet planificar alta de nova part, associació a una part fiscal congelada **amb mateixa empremta**, o replay total `ALREADY_BOUND` sense canvis; una vinculació parcial és `REVIEW/409`, no un replay automàtic;
- només retorna una estructura de previsualització amb `bind_lines`, `selected_ids` i `untouched_ids`; **no produeix SQL, ni DS_ORDER/UUID_PAYMENT, ni una factura**.

## Límit crític d'autorització

El prototip de `PackRecipientCommercialPartyWriter` continua **només a #856** i `apply()` retorna un conflicte 409 **incondicionalment**, abans de qualsevol consulta. La dada d'entrada `authorization.source=SIF_FISCAL_ENTITLEMENT_VERIFIED` d'aquell prototip **no és una prova independent** del dret fiscal i no s'ha considerat suficient per desactivar el guard. És coherent amb la decisió: el receptor s'informa a la pantalla de **cada** pagament, sense revisió manual addicional generalitzada, però l'elegibilitat legal/fiscal segons la categoria i la integritat de les dades comercials continuen requerint un origen SIF verificable. No s'han de substituir per una etiqueta fabricable pel caller.

## Proves

- Runner PHP pur **preparat, no executat en el checkout complet**: `sif/tests/run-uc088-pack-recipient-binding-mutation-guard-no-db.php`, amb alta nova, reutilització, reintent exacte, col·lisions, partial-applied, preu net immutable, import superior al net, identificadors duplicats, pertinença completa i Unicode XML.
- Runner estàtic `sif/tests/run-uc088-binding-mutation-guard-static.cjs`: **19/19 PASS** en V8 aïllat sobre els **tres blobs GitHub exactes**. Aquest resultat **no** equival a PHP natiu, MySQL 8, locks, semàntica `rowCount`, executabilitat fiscal, callback Redsys o E2E.
- **NO EXECUTAT/ajornat**: PHP real de l'arbre complet, DB/concurrència, pagaments o reserves Redsys, AEAT/QR/PDF, notificacions, SMTP, DEV/PRE i release final.

**Estat:** contracte de col·lisions pur integrable, escriptor transaccional jurídicament autoritzat **PENDENT**. L'entrada PAY, el circuit de reserves per receptor, successives fraccions i replays continuen en altres fronts oberts. Cap DDL, flags, secrets, FTP, càrrec real o desplegament.


## Addenda 21/10/2026 — conciliació de l'import agregat seleccionat

`PackRecipientCommercialPartyMutationGuard::inspect` exigeix ara que la comanda de persistència contingui un **`receipt_amount` canònic i estrictament positiu**, i que la suma de `commands[].receipt_allocation` sigui **exactament la mateixa** en cèntims. A banda d'això es manté la prohibició d'excedir el `commercial_net_amount` íntegre de cada inscripció. La diferència entre suma de línies i rebut és conflicte 409, mai correcció per arrodoniment; també rebutja absència, zero i fraccions de cèntim.

El test PHP pur ha incorporat negatives d'import global alterat, línia de rebut modificada, camp absent i subcèntim. `run-uc088-binding-mutation-guard-static.cjs` ha passat **21/21 comprovacions estàtiques** en V8 aïllat. **No s'ha executat PHP natiu o MySQL real.** El prototip de writer continua només al front #856 i està bloquejat incondicionalment.
