# UC-015 — Coherència del resultat terminal PACK amb la F1 real

**Data:** 17/10/2026 · **Owner:** PR [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006) (DRAFT) · **Abast:** retorn de consulta SIF→PAY del rebut PACK, sense canviar emissió, fiscalitat, CHARGE, callback, worker o WEB. **Main de consulta:** `8b7efc6d33391703e711e8cefd4119d20bb31c16`; decisions vigents `DEC-FRAC-2026-10-11-01..06` i `DEC-INT-PACK-GRUP-2026-10-12-01`. No introdueix decisió fiscal nova.

## Defecte reproduït, abans de corregir-lo

`SharedReceiptFiscalDocuments::project()` persisteix dins el mateix `RESULT_JSON` del callback: `status='PROCESSED'`, `uuid_factura` i `num_visible` d'ancoratge, `invoice_allocations`, `fiscal_documents`, recompte i scope SINGLE/MULTIPLE, i `fiscal_status` escalar només si hi ha **una sola** F1. La política de retorn comparava ja els F1 detallats amb `payment_allocation` i `factura.NUM_VISIBLE`, però **ignorava la contradicció entre aquests detalls i els camps resumits del mateix RESULT_JSON**. El worker es podria trobar com `PROCESSED` a la cua amb resultat JSON `status='INCIDENT'`, o resum `num_visible='F1/FOREIGN'`, mentre els detalls i sumes quadraven: la política ho acceptava indegudament.

Reproducció PHP 8.4 del **blob anterior real** `PackReturnFiscalProjectionPolicy.php@d4f9b4a8ca47309e53f6483f966252d006610d98` sobre dada sintètica: ACCEPT dels tres exemples contradictoris (número visible incorrecte, status INCIDÈNCIA i `fiscal_status` inconsistent). No es pressuposa que aquests incidents s'hagin produït en producció.

## Canvi funcional en el mateix front #1006

Només `sif/src/Service/PackReturnFiscalProjectionPolicy.php`, blob nou **`6af182f937298d57a0655eb4fd9960b10ccccecf`**:

- **Quan existeixen `fiscal_documents` i hi ha `status` al resultat**, només `PROCESSED` és coherent amb la cua finalitzada.
- Quan existeix `num_visible` escalar, ha de ser literalment el mateix número fiscal immutable de la **F1 d'ancoratge**, no un número d'una altra factura del mateix rebut o un tipus incorrecte.
- Quan existeix `fiscal_status`, només és legítim per a una única F1 i ha de ser el **mateix snapshot intern** que `fiscal_documents[0].status`. No es compara amb l'estat **actual** de cobrament/AEAT al SIF, que legítimament pot evolucionar després del commit.
- Rebut històric sense `fiscal_documents` o amb forma antiga parcial manté la verificació econòmica/owner anterior, sense imposar retrospectivament camps nous. Cap recalcul d'import, creació de F1, correcció de dades fiscals, reintents o segon cobrament: discrepància → `REVIEW`.

## Proves executades realment

**Fonts recuperades per la connexió GitHub, copiades en un directori PHP temporal aïllat i comprovades amb `git hash-object` contra els blobs GitHub originals.** Tots els SHA enumerats són idèntics als executats:

- `PackReturnFiscalProjectionPolicy.php@6af182f937298d57a0655eb4fd9960b10ccccecf` i `run-uc015-pack-fiscal-projection-no-db.php@a9d2539dd0d973354662ad13e094304a6ccac167`: **66/66 PASS** en PHP 8.4.24. Són els 49 casos previs més 17 per coherència d'ancoratge/estat/resum fiscal i compatibilitat històrica. `php -l` de tots dos: PASS.
- **Nou test de la unió real productor/lector**, `sif/tests/run-uc015-pack-worker-producer-return-no-db.php@0fb697600f10094b2c1829d7d3f7ffd1da1567b4`: **23/23 PASS PHP 8.4.24** i `php -l` PASS. No crea arrays artificials de sortida fiscal com si fossin el worker: executa **el productor canònic** `SharedReceiptFiscalDocuments::project()` i passa el resultat al guard real `PackReturnFiscalProjectionPolicy::matches()` amb assignacions SIF sintètiques. Casos 1F1/2F1, nova F1 vs preemesa, ordre de ledger, status mutable, UUID i imports, cobertura incompleta, precisió decimal, duplicitats i no-emissió.
- Dependències del test productor→lector exactes de main: `SharedReceiptFiscalDocuments.php@e8e17768d123a72cb5da23ad9b0eb6661197b75a`, `DecimalAmount.php@1cc97a4125df109da1f73664fc5b4e9bc3f22dd9`, `SifException.php@666b776e462322f5112b52908a178e9a026cc979`. No s'han modificat ni duplicat en #1006; es consumeixen directament des de main.
- **7 nous escenaris publicats però NO EXECUTATS** en el runner complet de `PackReturnReceiptStatusPolicy::classify()` (`sif/tests/run-uc015-pack-return-no-db.php`), que combinen worker, notificació bancària i lots. No atribuir-los el PASS del runner pur.

Workflow `.github/workflows/uc015-pack-verified-return.yml` actualitzat: inclou test productor→lector i triggers pels fitxers rellevants; **el CI remot no s'ha pogut verificar perquè les Actions fallaven abans d'iniciar passos**. No comptar un fitxer de workflow com a prova executada.

## Pendents independents i estat final

Encara **NO EXECUTATS** en aquest lot: suites PHP integrades amb tots els repositoris, MySQL 8 amb dues connexions i locks, Redsys sandbox i signatura real del callback, cookies/navegadors, SMTP/outbox, PDF/QR/AEAT, builder PAY físic, DEV/PRE/PROD i proves E2E.

**Altres PR propietàries**: #976 ha de conciliar quatre paths SIF PACK al manifest compartit; #1051 té guards de checkout GRUP que comparteixen la pàgina PACK/GRUP i requereixen fusió selectiva; #856 encara no té l'executor N F1 / 1 CHARGE multireceptor legalment qualificat. No editar els seus fitxers ni donar per integrada una PR oberta. **PENDENT VALIDACIÓ FISCAL** de les excepcions internacionals/multireceptor.

**Estat:** DOCUMENTAT i IMPLEMENTAT en #1006; 66 + 23 proves natives focalitzades PASS; cap GO d'entorn, merge, DDL, desplegament, FTP, flags ni pagament real. **UC-015 GLOBAL PARCIAL / NO-GO**.
