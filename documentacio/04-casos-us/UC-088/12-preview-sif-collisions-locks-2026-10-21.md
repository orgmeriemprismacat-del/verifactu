# UC-088/12 — Preview SIF sota locks de la vinculació fiscal (21/10/2026)

**Base verificada:** `main@cf72f8b37c44f1ff9564b32d985e19d077ce3b31`. **Front propietari:** #856. **Decisió:** DEC-UC088, un receptor per CHARGE; diferents receptors, pagaments separats.

`PackRecipientCommercialPartyLockedPreviewRepository::inspectLocked` és una consulta transaccional read-only que valida una operació PACK i tota la família comercial del SIF, no les dades del navegador. Demana transacció externa, bloqueja l'operació, línies, part fiscal, intents Redsys, callbacks, cobraments, orígens PACK i factures/materialitzacions antigues amb `SELECT ... FOR UPDATE`. Amb qualsevol història no conciliada falla tancat. Crida finalment `PackRecipientCommercialPartyMutationGuard::inspect` (ja integrat a main) amb **files obtingudes pel mateix SIF**.

La sortida és un **preview de col·lisions**, no una autorització legal ni un cobrament. No insereix `BILLING_RECIPIENT`, no actualitza `PARTICIPANT_PARTY_KEY`, no reserva `DS_ORDER` ni emet factures. L'esborrany `PackRecipientCommercialPartyWriter` continua exclusivament a #856 i rebutja **sempre** abans de SQL, fins i tot si se'n configura el flag. La comprovació d'elegibilitat fiscal de les matriculacions no disposa encara d'una font SIF independent suficient.

**Prova:** `sif/tests/run-uc088-party-locked-preview-static.cjs` amb **19/19 PASS** (JS exacte executat en V8 aïllat amb tres blobs exactes de GitHub: adapter, runner, guard). **No executat:** PHP/Node natius del checkout, fake PDO funcional, MySQL8/concurrència, HTTP, Redsys sandbox, AEAT, PDF, SMTP, DEV/PRE. No és acreditació E2E. No DDL, FTP, flags, secrets, dades reals, càrrecs ni desplegament.

**Resten:** autoritat fiscal verificable i validació del dret de receptor per servei, escriptor transaccional CAS i idempotència, llibre de segones fraccions, reserves bancàries `DS_ORDER` independents i execució E2E. UC087/088 global PARCIAL / NO-GO.
