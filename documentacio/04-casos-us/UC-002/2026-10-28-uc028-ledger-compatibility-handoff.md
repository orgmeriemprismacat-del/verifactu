# UC-002 / UC-028 — Compatibilitat de procedència indirecta (28/10/2026)

**Front propietari:** PR #903 (UC-002), `34b1f6907ce37698620e2a2b7a8b9590fe3537fe` abans d'aquest canvi.
**Consumidor i prova de contracte:** PR #1390 (UC-028), proposta `tools/uc028/owner-handoff-903-main.patch`.
**Estat:** canvi de codi publicat en aquest front; no significa que tota la PR #903 sigui fusionable o acabada.

La regla general continua exigint que un REFUND nou només consumeixi fons directes de la mateixa factura. Per a una aresta `REFUND_EXIT` indirecta **preexistent**, el replay pot reconèixer-la exclusivament quan `RefundRegistrationMonetaryLineage::assertCompletedRefund` valida una inscripció UC-028 `COMPLETED`, amb journal, identitat, atestació, pagament, N assignacions, claims, planificació, procedència i empremtes íntegres.

El canvi additiu de 14 línies es troba a `ensureSingleConsumerProvenance()` i retorna la procedència ja existent només en aquest supòsit. No crea cap nou moviment, no autoritza `PREVIEWED`, ni converteix un bo comercial en fons. Si la classe UC-028 no és disponible, `class_exists` fa que es conservi el rebuig anterior. Això manté el front #903 executable de forma autònoma sense importar un mòdul d'una PR encara oberta.

**Proves:** el hunk exacte sobre la versió owner anterior es va assajar en còpia temporal (52 PASS); la versió de `main` que conserva les seves millores de scopes supera 72 PASS amb aquest hunk, incloent tests negatius de claims. Escriptura real MySQL, concurrència, HTTP, entorns i CI: NO EXECUTAT. Les proves estan versionades a PR #1390, `documentacio/05-proves-i-evidencies/UC-028/2026-10-28-development/`. La propagació d'aquesta mateixa regla al ram de release d'UC-028 ha de preservar exactament aquest patch i no copiar el fitxer antic d'aquesta PR.

**Separadament:** `CREDIT_CREATE` amb scopes sobre un traspàs UC071 sense scopes té un 409 preexistent abans de cap REFUND; no queda corregit per aquest hunk. Seguir a #739/#927.

No es modifica `original/`, `codi-drive/`, secrets, dades, fiscalitat, DDL, flags, FTP o desplegament. Aquest document preserva les decisions de DEC-FRAC-2026-10-11-05 i el guard restrictiu.
