# UC-005 / UC-074 · Lot 2B — productor de classificació fiscal candidata (DRAFT)

> **Actualització del mateix DRAFT:** després de l'extracció del productor, s'hi han afegit els controls d'enllaç estricte al codi candidat: `FiscalCorrectionDecisionResolver` comprova `source_fingerprint`, `SOURCE_ENVIRONMENT`, `policy_version`, coherència fiscal i compatibilitat del tipus quan l'endpoint signat força `requireSourceFingerprint=true`; `RectificationCommandService` torna a comprovar el fingerprint original amb `FOR UPDATE` dins del callback transaccional, abans del commit. La consulta `FiscalCorrectionDecisionRepository::findApprovedByUuid` ja retorna `SOURCE_ENVIRONMENT`. **Implementat només a la branca DRAFT; proves MySQL i regressió no executades.** El mode permissiu del resolver queda per compatibilitat de fixtures històriques i **no** s'utilitza a l'endpoint UC-005 candidat. En el servei emissor el nou flag estricte és optatiu per a clients legacy, però és `true` al POST signat.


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

1. **UC-005 resolver a la candidata:** hi ha comprovació de `source_fingerprint`, `SOURCE_ENVIRONMENT` i versió de política amb flag estricte activat a l'endpoint. **Pendent provar-la amb MySQL i fixtures de decisions antigues/nova font**; a main continua existint el resolver antic fins a un merge aprovat.
2. **Commit de rectificativa sota lock:** el callback transaccional de la candidata consulta amb `FOR UPDATE`, comprova el guard d'origen i compara el fingerprint aprovat. **Pendent demostrar rollback, idempotència, concurrència i regressió** abans de fusionar.
3. **Estats AEAT:** aprovar i executar no equival a poder enviar. Abans d'enviar R, el worker ha de confirmar estat admissible de l'original i posar `REVIEW`/incidència si no ho és. El guard `FiscalCorrectionSourceGuard` sol no fa aquesta comprovació completa.
4. **Dades de negoci i fiscalitat:** casos taxes no estàndard, F2, F3, R5, rectificar R i import total zero queden explícitament exclosos o pendents de política.
5. **Evidència:** unit tests amb `mbstring` real, proves d'integració MySQL, credencials/test HMAC, duplicats, concurrència, rollback, idempotència, PRE i traça AEAT. Confirmació formal fiscal i de desplegament.

**Relació amb altres PR:** #329 i #334 estan integrades a main i **no s'han de duplicar**. #218 es conserva com a origen i NO s'ha de fusionar en bloc. Aquesta branca conté únicament el productor UC-074 proposat i les proves; cap habilitació en producció.


## Validació addicional del resolver estricte (09/10/2026)

S'han afegit `sif/tests/Unit/FiscalCorrectionDecisionResolverFakePdoTest.php` i `sif/tests/run-uc005-resolver-fakepdo-unit.php`, executats sobre còpies locals amb PHP CLI 8.4.24:

- **12 PASS / 0 FAIL** de `FiscalCorrectionDecisionResolver::resolve()` amb FakePDO. Escenaris: acceptació vàlida; absència o canvi de fingerprint font; mutació de dades de facturació; canvi de hash fiscal; entorn incorrecte; política obsoleta; canvi d'import; R5 incompatible amb F1; esdeveniment d'una altra factura; esdeveniment no aprovat; registre i factura original inexistents.
- `php -l` classe de test, runner i resolver: PASS.
- Verificats amb `git hash-object` idèntic als blobs de GitHub:

```text
59103aaf92fda82dde0f580454f57fc413c8dd1f  FiscalCorrectionDecisionResolverFakePdoTest.php
04cc1f84512edaf4b22d24d3edcac5c50b54950f  run-uc005-resolver-fakepdo-unit.php
ce71e8258b4a7c7ded8f09f3cc1f138a3cf016cf  FiscalCorrectionDecisionResolver.php
13ec3287b613e59f77fb8395cf9188f855958797  FiscalCorrectionDecisionRepository.php
7b24af84bfb12feb979498220f534077a7ea0cb3  FiscalCorrectionDecisionGuard.php
566fb9422e9b2a9e4929e62bd40d0c8fdcd22448  RectificationDecisionFingerprint.php
a980fe18f22be3c7fac63c3057b505372946b795  FiscalRectificationTypeCompatibility.php
```

**Limitació reproduïble:** l'extensió `mbstring` no està disponible al PHP CLI local. Per les fixtures estrictament ASCII s'ha utilitzat un shim temporal `mb_strlen` **fora del repositori**. Els tests en un servidor amb `mbstring` real encara són pendents. FakePDO no acredita MySQL, SQL real, transaccions, concurrència, endpoint signat HTTP ni comprovació abans del commit.

Aquests tests han quedat registrats al runner UC-005 i al workflow d'aquesta branca DRAFT. No es declara el productor funcionalment verificat; continua **NO-MERGE / NO-PROD**.

### Gate d'inicialització estricta (afegit el 09/10)

La candidata `FiscalCorrectionDecisionResolver` ha estat reforçada perquè la construcció amb `requireSourceFingerprint=true` **falli immediatament** amb error de configuració si manca `expectedPolicyVersion` o `expectedSourceEnvironment`. No és acceptable comprovar el fingerprint, però ometre silenciosament la coherència de política/entorn per configuració parcial del caller.

S'han afegit dos tests de constructor a `FiscalCorrectionDecisionResolverFakePdoTest`; ara hi ha **14 tests definits** en aquesta classe. Les **12 proves preexistents** s'havien executat (12/12 PASS amb shim ASCII local), però **els dos tests nous encara no consten executats sobre la classe completa**. Per tant no declarar 14/14 PASS. El guard es troba exclusivament a la PR DRAFT #366; MySQL8, HMAC, concurrència, CI i PRE continuen NO-GO.
