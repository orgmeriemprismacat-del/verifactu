# UC-005 / UC-074 · Lot 2B — productor de classificació fiscal candidata (DRAFT)

**Data:** 2026-10-09. **Base inicial:** `main@c87108f8420071bd2427594c2cd5c130f2c3378e`. **Origen contrastat:** PR #218 @ `e6d16eb4383e01e738e0bd1897eab4c500f4e022`.

**ESTAT: DRAFT / NO MERGE / NO ACTIVAR** fins a proves MySQL 8 controlades, conciliació de la decisió i revalidació UC-005. Aquesta documentació descriu **codi desenvolupat en branca**, no codi en producció.

## Canvis selectius

- `sif/src/Service/FiscalCorrectionClassifier.php` recuperat de #218 amb el blob SHA idèntic `361a5c17df62575ea628edc23cb969613bdddd01`. Aprova una proposta humana de rectificativa dins transacció: carrega original amb lock, exigeix registre fiscal ALTA, verifica tipus F1/R1..R4 amb el guard ja fusionat (#329), comprova origen estable mitjançant fingerprint, valida payload executable, persisteix evidència auditada i reusa aprovació equivalent si la troba.
- `sif/src/Repository/FiscalCorrectionDecisionRepository.php` ampliat **sense eliminar** `findApprovedByUuid()`: cerca una decisió equivalent per UUID original, motiu, fingerprint de correcció, fingerprint de font, entorn, política, tipus i modalitat.
- `sif/public/api/factures/classify-correction.php` recuperat de #218 amb blob SHA idèntic `4cbe6479d36c63261ddfc2b5cdee63dd1d220202`: només POST, HMAC de cos brut amb `InternalApiAuthenticator`, rol fiscal independent, validador de camps i resposta JSON.
- `sif/config/sif.php`: nova clau `fiscal_correction.enabled` amb `SIF_UC074_CLASSIFICATION_ENABLED` **defecte 0**, roles explícits `SIF_UC074_CLASSIFICATION_WRITE_ROLES`, política `SIF_UC074_POLICY_VERSION` sense valor per defecte, `SIF_INTERNAL_UC074_SIGNED_PATH` específic. Configuració de la resta de UC preservada.
- `sif/tests/Integration/FiscalCorrectionClassifierTest.php` i `FiscalCorrectionClassificationHttpEndpointTest.php` de la PR #218, incorporats al runner UC-005 i al workflow existent.

## Comprovacions realitzades

- 18/18 **comprovacions estàtiques de presència de contracte** sobre blobs reals de GitHub (transacció, fingerprint font, correspondència d'origen, cerca d'equivalència, rol, endpoint POST signat, flags amb defecte 0, runner, CI). No són proves d'execució.
- No s'han executat `php -l` sobre aquests fitxers grans dins d'una còpia de repo completa, ni la suite MySQL 8, concurrència, HTTP, ni enviaments a AEAT. GitHub Actions pot retornar `failure` sense passos: investigar abans de classificar.
- No s'ha modificat `original/`, `codi-drive/`, `intranet/`, `web/`, `intranet-alumne/`, `intranet-tutor/` ni cap worker.

## Bloquejos abans de qualsevol merge d'aquest productor

1. **UC-005 resolver no revalida la font:** el codi de `main` de `FiscalCorrectionDecisionResolver` només controla `correction_fingerprint`. Cal bloquejar `source_fingerprint` absent i comprovar la foto fiscal actual, `SOURCE_ENVIRONMENT` i política vigent; evitar que una aprovació antiga autoritzi una font diferent.
2. **Commit de rectificativa sota lock:** `RectificationCommandService` ha de comparar fingerprint del registre fiscal original bloquejat i l'aprovació immutable abans de l'emissió; mantenir l'atomicitat original+R i idempotència.
3. **Estats AEAT:** aprovar i executar no equival a poder enviar. Abans d'enviar R, el worker ha de confirmar estat admissible de l'original i posar `REVIEW`/incidència si no ho és. El guard `FiscalCorrectionSourceGuard` sol no fa aquesta comprovació completa.
4. **Dades de negoci i fiscalitat:** casos taxes no estàndard, F2, F3, R5, rectificar R i import total zero queden explícitament exclosos o pendents de política.
5. **Evidència:** unit tests amb `mbstring` real, proves d'integració MySQL, credencials/test HMAC, duplicats, concurrència, rollback, idempotència, PRE i traça AEAT. Confirmació formal fiscal i de desplegament.

**Relació amb altres PR:** #329 i #334 estan integrades a main i **no s'han de duplicar**. #218 es conserva com a origen i NO s'ha de fusionar en bloc. Aquesta branca conté únicament el productor UC-074 proposat i les proves; cap habilitació en producció.
