# DEC-INTRA-FAC036-TPV-INTENT-SENSE-COBRAMENT-2026-12-28-01

**Acord explícit de Meriem, 28/12/2026.** La intenció Redsys sense cobrament no és un moviment econòmic. En el registre manual d'un TPV real acreditat per l'Analitzador, el mateix DS_ORDER d'una intenció CURS pendent no ha d'exigir anul·lar-la o demostrar que mai no es va cobrar.

## Abast i precedència

Rectifica només la prohibició absoluta d'un intent en el circuit REPORT_LINKED de FAC-036 (primera fracció ordinària CURS, mateix alumne i destinatari, mateix IDPAG, import, terminal, moneda i operació congelada). Es conserva la prova CSV custodiada i autoritzada, les ACL, els bloquejos i la reclamació única de la comanda. No canvia la comprovació d'una transferència sobre una **altra** comanda pendent, ni la cancel·lació/renovació UC112, ni els propietaris PACK/GRUP/USOC/REGAL, ni la fiscalitat acordada.

* Una intenció sense cobrament, factura, job, revocació o evidència bancària prèvia es pot vincular al comprovant extern real sense substituir la intenció, esborrar-la ni fabricar una notificació. Alias, import, destinatari, operacions, recaptacions o cobertures incompatibles continuen en revisió.
* La custòdia ja existent del registre extern conserva la identitat congelada de l'intent i el seu digest dins BASELINE_JSON. Un únic CHARGE i lot; la projecció WEB és l'existent. L'emissió històrica reaprofita el graf comercial original de UC023 i la seva aprovació; no crea cap moviment nou.
* La notificació signada posterior que coincideix amb el comprovant és evidència addicional. El worker verifica la cobertura completa, l'alta, la traça del F1, la projecció WEB i la titularitat del cobrament abans de donar ACK al job. Reutilitza el F1 i el CHARGE i completa el read model del TPV sense tornar a enviar el correu, facturar o projectar diners. Si encara falta emissió, el worker conserva el circuit de reintents/incidència. Si el gate d'ACK històric ja està habilitat, l'emissió completa el job original inactiu (mai un lease viu).
* Una notificació contradictòria, una altra intenció o una operació consumida no equivalen a aquest supòsit. Es conserva el mecanisme de revisió i el fence de duplicats.

## Evidència i operació

Candidat de codi: ManualExternalTpvReceipt, ManualHistoricalReceiptFamily, Uc023ManualCommercialSnapshotProducer, ManualWorkspaceHistoricalFiscalCommand, ManualHistoricalTpvHandoff, RedsysCallbackService i RedsysCallbackWorker. Prova pura manual-external-tpv-pending-intent-no-db.php (identitat coincident, deu discrepàncies, pagament previ i canvi posterior d'estat), regressions de declaració TPV i classificació UC023, lint PHP WASM. Sense DDL, canvi de configuració/flags, simulacions operatives ni dades DEV modificades. Validació MySQL de concurrència, proves HTTP, notificació Redsys real i desplegament FTP pendents. No es declara GO.
