# UC-023 — Prevalidació fiscal bloquejada per cobrament compartit

**Estat: candidata de desenvolupament sense efecte fiscal / NO-GO E2E.**

La capa de negoci ja aporta:
- SharedCommercialInvoiceCoverageRepository::lockCoverage: factures, saldos i vincles immutables;
- SharedReceiptDistributionCoordinator::route: factura prèvia, nova o cobrament mixt;
- SharedReceiptFundPersistenceService: atribució i titularitat, només dins d'una transacció confirmada.

Però mancava obtenir el destinatari i les inscripcions del mateix SIF, sense
confiar en el navegador ni en el NIF del pagador de la targeta.

## Nova frontera de lectura

SharedReceiptSifRoutePreflight::routeLocked exigeix una transacció SIF ja
oberta, UUID_OPERATION canònic, IDPAG confirmat, DS_ORDER i import real.
Bloqueja i contrasta tota la família de cobertura, l'operació, l'únic
PAYER de l'obligació i les línies de producte amb el registre de parts.

SharedReceiptCommercialParticipantPolicy valida:
- IDPAG d'origen: GRUP = IDPAG:n, PACK = IDPAG:n|PACK:id;
- destinatari fiscal de la factura = NIF del PAYER congelat del contracte
  aprovat per l'stager; no es dedueix de l'alumne o del titular bancari;
- línies del grup vinculades a PARTY_ROLE=PARTICIPANT, pack vinculades
  a l'únic PARTY_ROLE=PAYER comercial;
- inscripcions úniques, extretes del SNAPSHOT_JSON immutable del SIF,
  no d'imports del browser, i sumes NET_AMOUNT estrictes en cèntims;
- desquadraments, discrepàncies de receptor o identitat = 409 (fail-closed).

El resultat s'envia al planificador existent: acció i assignacions
d'una factura prèvia/nova/mixta **sense facturar ni cobrar res encara**.

### Límits i següent desenvolupament

Aquest preflight NO verifica per ell mateix la firma Redsys; el caller ha
d'haver verificat notificació, intent, IDPAG i data/temporalitat fiscal.
No emet una factura, no toca payment_transaction, no crea CHARGE ni lots
i no és un endpoint HTTP. Encara no està invocat pels workers.

El treball següent és unir la ruta al worker sota el mateix lock i transacció:
nou import descobert => factura fiscal correcta; un sol CHARGE =>
N payment_allocation => cobertura neta per línia/inscripció =>
SharedReceiptFundPersistenceService => auditoria, outbox i replay.
Si hi ha destinataris diferents, descomptes no acreditats, reemborsaments
històrics o titularitat no justificada, REVIEW i no emissió automàtica.

Proves pures preparades a sif/tests/run-shared-commercial-scope-pure.php.
Cap MySQL, php -l, E2E ni PRE executats per aquesta implementació.
