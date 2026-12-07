# UC-003 — Certificació estàtica de desenvolupament, 16/10/2026

> **Nota de vigència · 18/10/2026 (SUPERADA PARCIALMENT per [UC-003/23](23-consolidacio-postmerge-2026-10-18.md)).** La certificació següent és una fotografia **històrica** del `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` del 16/10. Els defectes de resultat terminal (#994/#1014), alliberament de lock (#1043) i comparació binària de la notificació (#1112) es van consolidar **després**; no s'infereix completitud retroactiva d'aquell SHA. Consulteu el [README vigent](README.md) per al desenvolupament compartit actual, dependències d'altres UC i proves ajornades. Les referències de PR encara «obertes» que consten a continuació descriuen la data original, no el seu estat present.

**Qualificació:** **DESENVOLUPAMENT DEL NUCLI UC-003 ACABAT**.  
**Límit explícit:** recepció i processament **asíncron compartit Redsys en PAY/SIF**, des d'un callback signat amb intenció vàlida fins a resultat de liquidació, projecció prevista i transició terminal o incidència; no és una certificació global de tots els checkouts i variants P1.  
**Baseline revisat:** `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` (16/10/2026).  
**Tipus d'avaluació:** lectura, traçabilitat i contrast **estàtic** de codi/PR; **cap prova executada en aquesta passada**, per instrucció expressa de la responsable.  
**Regla de classificació:** [DEC-GOV-UC-DEV-2026-10-16-01](../../../00-control/01-governanca/DEC-GOV-UC-DEV-2026-10-16-01.md).

## Què queda certificat com a desenvolupament integrat

1. **Entrada bancària** `sif/public/api/redsys/callback.php`: només POST; verificació de signatura Redsys i identitat comercial, custòdia durable de l'evidència signada; clau V1 retirada exclusivament per a custòdia/revisió, no com a autorització fiscal moderna.
2. **Correlació i cua** `RedsysCallbackService` i repositoris: `DS_ORDER` signat exacte, import, moneda i terminal; deduplicació de notificacions, `VALIDATED` en cua, denegacions `ERROR` sense cobrament, autoritzacions tardanes `REVIEW` i casos anòmals amb incidència.
3. **Worker asíncron** `process-redsys-callback-queue.php`, `RedsysCallbackWorker`, `RedsysCallbackQueueRepository`: CLI fail-closed, worker identificat, selecció general o dirigida per `DS_ORDER`, claim atòmic, `LOCKED_BY + ATTEMPTS`, recuperació de leases, `GET_LOCK` per ordre i revisió del claim abans de cap efecte econòmic.
4. **Execució econòmica** `RedsysCallbackDispatcher` i els handlers registrats: snapshot d'intenció, resolució per `SOURCE_TYPE`; el tram CURS llegit vincula rebut confirmat a cobertura existent o emissió de part no coberta, admet rebut mixt i reús de CHARGE per `DS_ORDER`. El nucli no inventa una factura nova en cada notificació.
5. **Postcommit i terminals** `RedsysLegacySyncingProcessor`, `RedsysWorkerResultClassifier` i el worker: projeccions per variant, outbox del circuit CURS, resultat `PROCESSED` només amb `ok=true`, `uuid_factura` i `uuid_payment` vàlids; `RETRY` per errors recuperables i `INCIDENT` amb journal atòmic per errors funcionals o intents esgotats. Els replays econòmics usen les claus i rebuts persistits; no es reemet automàticament per recuperar una projecció externa.

**Persistència relacionada:** `redsys_payment_intent`, `redsys_signed_callback_evidence`, `redsys_notifications`, `redsys_callback_queue`, factures i pagaments del SIF, relacions/assignacions, incidències i outbox quan correspongui. No s'ha certificat l'esquema instal·lat físicament en cap hosting.

## Inventari de blobs de codi contrastats a main

| Ruta | Blob SHA Git | Resultat de revisió |
| --- | --- | --- |
| `sif/public/api/redsys/callback.php` | `15bf0259ffab16f13c4c5ee31626a3db17a25e14` | Entrada signada/custòdia, integrada |
| `sif/src/Service/RedsysCallbackService.php` | `fbbbe4430615c08f9d7e659bae877c82e54a1221` | Correlació exacta i notificació, integrada |
| `sif/src/Repository/RedsysSignedCallbackEvidenceRepository.php` | `b96637a22f49f4252aff313ed9676ae888a46671` | Evidència i guard preefectes, integrat |
| `sif/src/Repository/RedsysCallbackQueueRepository.php` | `c5fcbe6c8b15fb655657b7e10940fb39a41be920` | Cua, CAS i fencing, integrat |
| `sif/src/Service/RedsysOrderCriticalSection.php` | `d7982ef2ac7156f0e960a2ac1127f144589f8d75` | Mutex `DS_ORDER`, integrat |
| `sif/src/Service/RedsysCallbackWorker.php` | `3758593ff86ec2f136b22ac6612fe9a832befc94` | Claim, terminal i recuperació, integrat |
| `sif/scripts/process-redsys-callback-queue.php` | `a0f2101ac95b373853a44537ad1767923b3b91b1` | CLI i wiring, integrat |
| `sif/src/Service/RedsysWorkerResultClassifier.php` | `925dee3e61c29d1b0be06280ae6da338add6d783` | Classificació estricta, integrada |
| `sif/src/Service/RedsysCallbackDispatcher.php` | `46ab4f38ab819494fc46670826b1a737c7d946aa` | Dispatch per snapshot, integrat |
| `sif/src/Service/RedsysLegacySyncingProcessor.php` | `9465957d4b90405398ce73223e9e507bd584b639` | Efectes postcommit per variant, integrat |
| `sif/src/Service/RedsysCourseSettlementHandler.php` | `4e017c7c3ad8da5db3d1f7f2ae28358310894e74` | Cobertura/replay CURS inspeccionat |
| `sif/src/Service/RedsysCourseInvoiceService.php` | `fe1dabfcd694cc8cdea72980c795b6af461d4b2b` | Emissió/reprise CURS inspeccionades |
| `sif/src/Service/InvoiceService.php` | `c3fa418373b14752b1ad90b1e86c2776dfcd6127` | Mètodes d'emissió i fracció identificats |

L'inventari fixa una revisió estàtica selectiva de les peces principals; no significa lectura exhaustiva de tots els auxiliars transitivament invocats ni que una absència de regressions estigui provada.

## Reconciliació de fronts i procedència

**Fusionats a `main`:** #898 (custòdia signada/lock/guard), #901 (CLI/resultat terminal), #875 (correlació exacta), #835 (cèntims/rebut mixt CURS) i #838 (outbox/writer durable WEB–SIF). No es torna a portar #314/#340/#839 en bloc ni s'interpreten els seus heads com a codi diferent que calgui restaurar.

**Dependències fora de la certificació del nucli compartit:**
- **UC-063, PR #960 oberta:** defecte de format en la creació **genèrica** de `DS_ORDER`; pot permetre una intenció no compatible amb la custòdia. És **pendent real de codi del productor**, no «pendent de tests» ni una correcció ja integrada. No iniciar aquesta via genèrica fins a integrar-la.
- **UC-052, PR #919 oberta:** parser del diagnòstic de salut de cua; eina operativa de només lectura, no camí fiscal del worker.
- **UC-019, PR #902 oberta:** consumidor complementari SMTP de PACK/REGAL, separat de la liquidació i del correu CURS canònic.
- **UC-088, PR #962 oberta:** política multireceptor PACK/GRUP i representació de factures múltiples. Un `uuid_factura` singular del worker no certifica l'executor de N F1 per receptors diferents. No activar multireceptor.
- **WEB–SIF:** el writer #838 ja està en codi, però el seu desplegament, esquema i flags continuen subjectes a la seva pròpia qualificació. Altres recorreguts complets WEB, retorn d'estat, enviament SMTP, PDFs i AEAT no formen part d'aquesta certificació de nucli.

**Procedència `original/` / `codi-drive/`:** es manté l'inventari contrastat en [auditoria 14/10](auditoria-consolidacio-2026-10-14.md). El codi canònic és una adaptació; la diferència amb l'origen no implica defecte. No s'ha identificat cap fitxer nou segur per promocionar dins d'aquest abast ni s'han reactivat mutadors fiscals heretats.

## Distinció obligatòria d'estats i proves

| Eix | Estat 16/10/2026 |
| --- | --- |
| **DESENVOLUPAMENT UC-003 nucli compartit** | **ACABAT — certificat per revisió estàtica** |
| DOCUMENTAT | Aquesta certificació i dossiers previs; la certificació nova resta **en branca fins a merge autoritzat** |
| IMPLEMENTAT a `main` | Sí, per a les peces anteriors; cap codi runtime nou en aquest lot |
| PROVAT en aquesta revisió | **NO EXECUTAT per instrucció explícita** |
| Proves MySQL, 2 workers, HTTP Redsys, postcommit i E2E | **AJORNADES, no bloquegen el certificat de desenvolupament** |
| Validació d'entorn i desplegament | **NO ACREDITATS**; no GO de cobrament real ni PRE/PROD |

**Pendents de codi propis del nucli certificat:** cap defecte propi identificat en els fitxers i el recorregut revisats. Això no equival a absència garantida de bugs; si una prova posterior detecta una regressió del nucli, es reobre concretament aquell defecte.

**SUPERADA PARCIALMENT**, quant a la qualificació de desenvolupament, la frase històrica «UC-003 continua PARCIAL» basada en MySQL/CI/E2E pendents. Els dossiers anteriors, els resultats antics i els gates de desplegament es conserven sense reescriptura.

**No realitzat en aquesta passada:** tests (cap), operacions de BD, activacions de flags, desplegament, FTP, canvis a `original/` o `codi-drive/`, o merge.
