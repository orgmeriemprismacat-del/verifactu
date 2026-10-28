# UC054 · Regla vigent de cua i correcció del dictamen anterior

**Integració de l'addenda UC031 comprovada:** #1392, merge `ef345ce3bc0a1d329a9bc6b85d808d1dcbf14bcc`. [Arbre, fonts i límits verificats](../UC-031/06-integracio-main-2026-10-28.md). **SUPERADA PER aquesta comprovació** la qualificació de candidata de l'addenda següent. La política de reintents, HOLD i les verificacions d'entorn es conserven.

## Addenda UC031 — 28/10/2026

La continuació del front #924 comparteix FiscalQueueSchedulingHead amb worker/claim i conserva `counts.DEAD_LETTER` com a recompte històric. Afegeix `resolved_terminal` i `unresolved_dead_letter`, verificats contra certificats atòmics de correcció; les alertes fan servir els no resolts i el capçal real. Un canvi concurrent incoherent falla tancat; els callers antics sense projecció compten tots els terminals com a bloquejats. HOLD, REVIEW, pressupost d'intents, llindars i rellotge SQL es conserven. [Regla i proves de la candidata UC031](../UC-031/04-desenvolupament-complet-2026-10-28.md). Aquesta addenda no modifica la política de reintents ni acredita main o entorn.

**ID:** DEC-UC054-RETRY-CONFIRMACIO-2026-10-26-01. **Estat:** CONFIRMACIÓ EXPRESSA d'una regla preexistent; no nova política fiscal ni d'activació.

La responsable recorda expressament: «quan detectàvem un problema, es reintentava a partir de la cua 3 vegades i si segueix fallant es marca a revisar com a incidència» i autoritza continuar després de comprovar-ne la documentació. El dossier UC077 §2.6 ja documentava maxAttempts=3 per defecte, comptat com tres reclamacions/intents totals, no tres HTTP demostrats ni un primer intent més tres. Aquesta continuació conserva exactament aquest contracte; no varia el parser configurable ni interpreta una proposta de diagnòstic com una nova regla de remissió.

Error reintentable abans de resultat remot conegut → RETRY amb backoff i pressupost limitat → DEAD_LETTER i incidència en esgotar-lo. Resultat remot incert → REVIEW/UNCERTAIN directe per impedir duplicació. Conflicte immutable demostrat → quarantena/incidència; una PDOException de lectura no és demostració de corrupció i ara segueix retry limitat. Cap segon SOAP de resolució automàtica.

**SUPERADA PARCIALMENT PER aquesta comprovació** la motivació de bloqueig del dictamen `2026-10-26-dictamen-certificacio-global.md`: la proposta `PROP-UC054-QUEUE-HEAD-2026-10-18-01` sobre alertes de DEAD_LETTER posterior al capçal no és una nova decisió necessària per implementar el recorregut vigent. Es conserva com a proposta històrica no adoptada per canviar llindars. Es mantenen el bloqueig del capçal, REVIEW, HOLD i llindars actuals; no s'aprova saltar una fila ni reintentar-la manualment.

UC054 cobreix operar la cua, persistir/resoldre el resultat tècnic i generar la incidència quan requereix revisió. Executar una subsanació, anul·lació o rectificativa posterior correspon als casos fiscals específics. #723 no es tanca i no s'afirma desenvolupada tota la família fiscal; el seu estat obert no demostra una manca en el recorregut propi UC054. #732 té matriu de 45 fonts reconciliades (0 paths absents) a la candidata, preservada; no és un segon bloqueig genèric d'UC054.

Traça: FiscalQueueRepository::claimNext/fail, FiscalQueueProcessor::failure/reviewHold/recoverStaleLocks, SerialWorker::runOnce, ledger/evidència i read-model/API/consumidor Intranet. Configuració efectiva de cada entorn haurà de conservar la política de 3 intents; no es verifica ni s'activa aquí.
