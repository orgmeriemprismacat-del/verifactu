# UC-013 — Bloqueig preventiu de substitució S amb delta USOC

**Data:** 10/10/2026. **Origen:** PR #522; extracció limitada de codi i tests sobre `main` actual. **Estat:** canvi integrable en codi; release/PROD **NO-GO** sense proves de BD i canals.

## Problema i decisió

El formulari de baixa USOC expressa `rectification_amount` com a **diferència signada**. El builder de rectificatives `SUBSTITUCIO` interpreta aquest camp com a **import final corregit**. L'AEAT exigeix, per S (opció 1), les quantitats finals i les originals a `ImporteRectificacion`; per I, la diferència directa. Per tant, enviar -75 i -25 com a totals finals S seria incorrecte.

El canvi **denega S** per a `fiscal_action=RECTIFY` en `UsocCancellationExecutionService::normalizePayerDecision` (HTTP 422); només admet `DIFERENCIES` fins que s'implementi un flux S amb imports finals acreditats. `normalizeRequest` es crida al principi de `execute()`, abans del `findByRequestId`, `executions->begin`, `issueByUuid` o devolució: el rebuig no ha de generar cap efecte fiscal/econòmic. S'actualitzen també les fixtures i asserts MySQL del test d'integració USOC.

## Verificació efectuada

- Paritat de blobs SHA GitHub de la PR #522 amb els dos fitxers d'aquesta candidata: **2/2 exacta**:
  - `sif/src/Service/UsocCancellationExecutionService.php`: `e59bcd40536342f59ed4e123feb0e5e1203133a2`;
  - `sif/tests/Integration/UsocCancellationExecutionServiceTest.php`: `b8ce3fcf1d5ab7a1c857379b0e1a814070dd8490`.
- Revisió d'ordre del codi `execute`: la normalització/rebuig té lloc abans de crear checkpoint, cobrar, reemborsar i emetre una rectificativa.
- Runner sense MySQL **exactament versionat** `sif/tests/run-uc013-usoc-s-mode-no-db.php`: Git blob SHA `e3be8de43bac4367f47d8fa7ca3f22a2b1bf793b`, contrastat amb `git hash-object` del fitxer local de 2416 bytes; `php -l`: **PASS**. Variant temporal d'aquest mateix runner substituint `bootstrap.php` per un stub local (mètode reproduït): **10 PASS / 0 FAIL**. El runner original sobre el servei real encara **NO EXECUTAT**.

- PHP **8.4.24** sobre harness temporal amb una **reproducció aïllada del mètode** `normalizePayerDecision` i dels helpers monetaris, amb `SifException` mínim, sense BD. `php -l`: **PASS**. **10 PASS / 0 FAIL**: I negativa per alumne i entitat; S majúscula/minúscula rebutjada 422; mode desconegut/buit; motiu absent; NO_FISCAL_EFFECT; DEFER_FISCAL; acció fiscal no reconeguda. Aquesta execució **no és el runner oficial ni carrega la classe completa del checkout GitHub**, i no valida altres mètodes PHP.

## Pendents abans de desplegar

- **Sense PASS oficial de** `UsocCancellationExecutionServiceTest` amb MySQL 8 i `sif_test`; abans del release provar absència de factura R, relació, checkpoint i moviment econòmic si s'envia S, i totals I per dos pagadors.
- Revisar la interfície que encara pugui oferir S per a una baixa USOC. Mostrar missatge explícit o desactivar S sense afirmar que està implementada.
- **P0 no tancats**: no hi ha classificació UC-074 i causa legal explícita per al R1 de default; el refund pot mancar `source_enrollment_id`, el ledger per inscripció i la reconciliació del pagament extern resten pendents. Una devolució no ha de provocar una R automàtica.
- Comprovar mapping AEAT TEST de R/I i l'efecte fiscal real de l'operació abans del desplegament.

**Font normativa oficial:** https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html

**Sense canvis SQL, entorn de producció, FTP, AEAT ni dades reals en aquesta integració.**
