# UC020b · 409 descompte documental + fraccionament, 16/11/2026

**Registre:** `ref=a7f5a1c67bd35b7a`, `stage=PENDING_WRITER`, `http=409`, `UC020B_PENDING_COMBINATIONS_NOT_APPROVED`.

La UI emet `pagFrac=yes` si la casella de fraccionament és activa; `UC020bPendingSelectionGuard` només admetia `no/No/NO/0`. Els mateixos 409 també poden resultar d'una promoció, saldo o novell; contrastar el POST real sense dades personals abans d'atribuir-los únicament al fraccionament.

**Decisió funcional ACORDADA el 17/11/2026; implementació en branca fins a proves/fusió (sense desplegament):** registrar la preferència de fraccionament en el camp `inscripcions.FRACCIONAT` i vinculada al fingerprint immutable que verifica PAY/SIF. Mantenir `PAGAMENT=0`, `VALID_DESC=0`, `payment_enabled=false`, sense Redsys, emissió, compte ni plaça. Un replay del mateix token amb una preferència diferent és conflicte 409. Les signatures/snapshots històriques de pagament únic no canvien. El staging SIF enregistra la preferència només quan és fraccionada i continua `PENDING_VALIDATION`.

**Fitxers:** guard, writer WEB, verificador de rebut SIF, stager SIF i proves pures/FakePDO WEB/SIF. DDL no necessari. Ni `original/` ni `codi-drive/` no es modifiquen.

**Proves preparades, no executades en hosting:** `web/tests/uc020b_pending_selection_pure.php`, `web/tests/uc020b_pending_enrollment_writer_fakepdo.php`, `sif/tests/run-uc020b-pending-receipt-integrity-pure.php`, `sif/tests/run-uc020b-web-commercial-stager-fakepdo.php`. Pendent PHP lint, MySQL8, HTTP HMAC, documents, Secretaria, Redsys, AEAT, FTP i E2E posterior a validació.

**Governança:** [decisió aprovada de 17/11/2026](../../../00-control/01-governanca/DEC-UC020B-FRACCIONAMENT-2026-11-17-01.md); [proposta històrica](../../../00-control/01-governanca/DEC-UC020B-FRACCIONAMENT-PENDENT-2026-11-16-01.md). La funcionalitat està aprovada, però la branca no està fusionada ni desplegada en aquest tall. Comprovar que no hi hagi una matrícula/rebut pendent abans de reintentar el POST amb un token diferent.
