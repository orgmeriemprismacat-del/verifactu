# UC-088/13 — Integritat de referències fiscals de tota la família PACK (21/10/2026)

**Decisió:** `DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01` vigent a main. Un `IDPAG` pot contenir diverses compres; cada `CHARGE/UUID_PAYMENT` té exactament un receptor fiscal. **Base auditada:** `main@917a77c4c9e3547e31fae4ad6826cbf01428d0f2`. **Front propietari:** PR #856; promoció estricta de cinc blobs de codi/runner a una branca neta sobre main, sense fusionar la PR DRAFT.

## Defecte
La primera lectura read-only `PackRecipientCommercialPartyLockedPreviewRepository` validava la família comercial i els antecedents, però la comprovació de `PARTICIPANT_PARTY_KEY` era incompleta: un identificador amb prefix `legacy-nif-sha256:` podria ser orfe (cap `PAYER` real), pertànyer a una operació aliena o al rol incorrecte. També podia passar desapercebuda una vinculació fiscal orfe en **una matrícula no seleccionada**. El guard final de col·lisions no substitueix la comprovació de totes les referències preexistents.

## Correcció de codi
1. `sif/src/Repository/PackRecipientCommercialPartyLockedPreviewRepository.php` ara llegeix **totes** les files de `commercial_operation_party` de l'operació amb `SELECT ... FOR UPDATE` sota la mateixa transacció de les línies i altres verificacions. **No accepta** un mapa de parts fiscals proporcionat pel navegador.
2. Nou guard pur `sif/src/Service/PackRecipientCommercialPartyReferenceGuard.php`: per cada part comprova UUID d'operació, clau canònica, rol `PAYER` o `BILLING_RECIPIENT`, no duplicitat de clau/rol i NIF. Per a cada `BILLING_RECIPIENT`, verifica que `fiscal-inscription-nif:` correspon al hash del NIF canònic de la part i que el nom fiscal és XML-safe. Per a cada línia, seleccionada **o no seleccionada**, la seva `PARTICIPANT_PARTY_KEY` ha de referenciar una part real de la **mateixa** operació i amb el rol coherent. No infereix el destinatari fiscal d'un `PAYER`.
3. Després d'aquesta comprovació, es manté `PackRecipientCommercialPartyMutationGuard::inspect` canònic com a segona barrera per import net immutable, suma de cèntims i col·lisions. **Només retorna un preview.** Cap `INSERT`, `UPDATE`, intent Redsys, factura ni canvi de rol comercial.

## Evidència i proves
- `sif/tests/run-uc088-pack-party-reference-integrity-no-db.php` — test pur PHP preparat amb 2 positives i 18 negatives: PAYER/fiscal orphan, rol erroni, operació aliena, NIF/hash inconsistents, text XML malformat, doble clau/rol, UUID de línia i referències personalitzades.
- `sif/tests/run-uc088-party-locked-preview-integrity-no-db.php` — runner preparat amb el repositori **real** sobre PDO sintètica, amb lectures `SELECT ... FOR UPDATE` i casos de banca/història fiscal, PAYER orfe i referència fiscal d'inscripció no seleccionada.
- `sif/tests/run-uc088-party-reference-locked-static.cjs` — **25/25 comprovacions de contracte de font PASS**, executant el JS exacte en V8 aïllat amb cinc blobs reals de GitHub. **No és una execució nativa de PHP, Node CLI o MySQL.**
- **Ajornat/no executat:** els dos runners PHP amb checkout complet, SQL MySQL 8/locks/gap locks i concurrència, HTTP/HMAC, Redsys, AEAT/PDF, SMTP i DEV/PRE/PROD. Cap GO ni evidència funcional no comprovada.

## Frontera operativa
El prototip `PackRecipientCommercialPartyWriter` continua exclusivament a #856, amb rebuig `409` incondicional **abans de SQL**: cap flag el pot habilitar. El preview no acredita el dret fiscal d'una matrícula ni garanteix la reserva bancària. Abans d'activar el procés complet cal la font comprovable d'elegibilitat segons el servei, vinculació transaccional idempotent sota CAS, suport de segones fraccions i factures preemeses, intents independents `DS_ORDER/UUID_PAYMENT`, callbacks/replays i proves E2E.

**Sense DDL, FTP, secrets, flags, dades reals, càrrecs, AEAT ni desplegament. Estat global UC087/088: PARCIAL/NO-GO.**
