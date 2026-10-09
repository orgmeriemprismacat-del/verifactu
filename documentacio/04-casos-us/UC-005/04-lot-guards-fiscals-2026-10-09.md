# UC-005 · Lot funcional 1 — Guards fiscals purs i execució unitària

**Data:** 2026-10-09. **Base:** main@d0bb549aa1d7229ffcc230beca2d1e1fbc651431.  
**Origen contrastat:** PR #218, branca audit/uc-005-gaps-2026-10-08@e6d16eb4383e01e738e0bd1897eab4c500f4e022.  
**Tipus de canvi:** classes a sif/ sense connexió al runtime existent, proves unitàries i CI de la UC-005. **No activa cap endpoint ni feature flag.**

## Canvi implementat

| Fitxer | Acció | Font / observació |
|---|---|---|
| sif/src/Service/FiscalRectificationTypeCompatibility.php | afegit, blob idèntic a PR #218 | a980fe18f22be3c7fac63c3057b505372946b795 |
| sif/src/Service/FiscalCorrectionSourceGuard.php | afegit, blob idèntic | 24df774570dd05f78227ee933fb13df90d284450 |
| sif/src/Service/FiscalCorrectionSourceFingerprint.php | afegit, blob idèntic | 7abf37ab3b6c38e56efd99a9b579d970388dbd44 |
| sif/tests/Unit/FiscalRectificationTypeCompatibilityTest.php | extraït i **corregit** | PR #218 test F1 sense TIPUS_SERIE='A': no podia demostrar el cas positiu. Afegits 4 tests (sèrie absent, tipus desconeguts, normalització) |
| sif/tests/Unit/FiscalCorrectionSourceGuardTest.php | afegit, blob idèntic | 39fd6b8b2a481b31153fb214c69ffb2ca5b23341 |
| sif/tests/Unit/FiscalCorrectionSourceFingerprintTest.php | afegit, blob idèntic | 6ccb1dd184e9301f2c4c7c5d6472b29f36607795 |
| sif/tests/run-uc005-fiscal-guards-unit.php | afegit | executa les 3 classes de tests sense MySQL |
| sif/tests/run-uc005-tests.php | ampliat | incorpora els tres tests a la suite MySQL principal UC-005 |
| .github/workflows/uc005-rectification.yml | ampliat | paths dels guards, php -l i test pur abans de MySQL |

## Política funcional del lot

- `FiscalRectificationTypeCompatibility` deixa passar **F1 sèrie A → R1..R4** i falla tancat per F2, F3, R sobre R, R5, sèrie incoherent o tipus desconegut. És la política tècnica proposada a PR #218, **no una aprovació fiscal general de qualsevol cas**.
- `FiscalCorrectionSourceGuard` requereix registre ALTA, rebutja històriques NO_VERIFACTU, REJECTED i divergència d'estats AEAT quan ambdues parts estan informades. La validació prèvia a TRANSPORT ha de ser més estricta: aquest guard **no comprova que l'original ja estigui ACCEPTED**.
- `FiscalCorrectionSourceFingerprint` inclou dades estables de factura i hash+payload del registre immutable, ignorant els estats mutables del cicle AEAT/factura. L'acceptació de correccions serà segura només quan productor, resolver i commit revalidin la font.

## Proves executades realment durant el lot

**PHP CLI:** 8.4.24, entorn local separat, sense MySQL ni GitHub Actions.  
**Validació d'identitat:** les tres còpies locals del codi de guard tenen **git hash-object idèntic** als blobs GitHub del lot; també ho tenen `SifException.php`, `PayloadIdempotencyValidator.php` i el contracte del validator utilitzats pel smoke test.

- `php -l` als tres fitxers de guards: 3/3 sense errors de sintaxi.
- `php test-smoke.php` local: **24 PASS / 0 FAIL**, cobertura de F1/R1..R4; F2/F3/R* source/R5/series absent o incoherent/tipus invàlid; guarda ALTA/històric/REJECTED/divergència; fingerprint variable i immutable; hash o payload inexistents.
- **Execució real del runner publicat a la branca:** `php sif/tests/run-uc005-fiscal-guards-unit.php` en una còpia local mínima amb els 3 guards, els 3 fitxers de test, `Assert.php`, `bootstrap.php`, `autoload.php` i les dependències. **19 PASS / 0 FAIL**, exit 0. Tots aquests fitxers s'han contrastat mitjançant `git hash-object` amb els blobs exactes publicats a GitHub (vegeu SHA a continuació).
- El smoke anterior (24 PASS / 0 FAIL) és suplementari, no substitueix el runner publicat.
- Runner UC-005 MySQL complet, navegador/HTTP, CI sobre el head de la PR i E2E: **NO EXECUTATS / NO VERIFICATS**. Les Actions de la PR han respost failure amb `steps=[]`, sense poder inferir-ne la causa.

### Evidència SHA — classes

```text
a980fe18f22be3c7fac63c3057b505372946b795 FiscalRectificationTypeCompatibility.php
24df774570dd05f78227ee933fb13df90d284450 FiscalCorrectionSourceGuard.php
7abf37ab3b6c38e56efd99a9b579d970388dbd44 FiscalCorrectionSourceFingerprint.php
666b776e462322f5112b52908a026cc979       SifException.php
6d2403e986e3e9e552bab898b6eaa24a7e13d109 PayloadIdempotencyValidator.php
```

## Compatibilitat/riscs i control d'altres UC

- SIF compartit: cap classe preexistent de servei, repositori o endpoint funcional modificada; només `run-uc005-tests.php` i workflow (ambdós relacionats amb tests) es modifiquen.
- `original/`, `codi-drive/`, `intranet/`, `web/`, `intranet-alumne/`, `intranet-tutor/` no s'han tocat.
- UC-074 i UC-009 depenen de futura integració d'aquests guards; **el fet de tenir classes noves NO significa que les crides de producció les executin**.
- La PR #218 continua obsoleta/conflictuada per la reorganització; no portar el seu runtime conjunt, especialment fitxers històrics.
- `main` es mou simultàniament: revisar `main...head` i conflictes abans de fer merge.
- Altres perfils AEAT complexos, import total zero i una R sobre R segueixen NO-GO fins política fiscal, codi i proves específiques.

## Següents lots pendents

1. L2 productor UC-074 i estat de la decisió: integrar proveïdor d'aprovació, rols separats i fingerprint font/policy/environment.
2. L3 resolver + confirm: revalidació del fingerprint d'origen sota lock, sense relaxar idempotència o altres UC.
3. L4 guard de cua AEAT: estat d'original ACCEPTED/ACCEPTED_WITH_ERRORS, REVIEW i incidència, sense efectes invisibles.
4. L5 producció documents + intranet definitiu: no duplicar components compartits.
5. Evidència MySQL8/concurrència, CI, E2E TEST/PRE, AEAT i PDF/XML/QR, desplegament acreditat.

### SHA de la prova unitària executable
```text
f09c2422f7beb1ce5b410335fa6515a327c253fc FiscalRectificationTypeCompatibilityTest.php
39fd6b8b2a481b31153fb214c69ffb2ca5b23341 FiscalCorrectionSourceGuardTest.php
6ccb1dd184e9301f2c4c7c5d6472b29f36607795 FiscalCorrectionSourceFingerprintTest.php
bd5d95a374ed8d0049fb5e8854cd93e54bbe6e44 run-uc005-fiscal-guards-unit.php
36d925aeaedb0bf83b62ef02736514554d22389f bootstrap.php
90a706911186688d3f4e81cdcd3ef137dddadbd8 autoload.php
d0d2e652fd7129cc9009d9fd1091e0ef1230721f Assert.php
```

**Estat del lot:** IMPLEMENTAT EN BRANCA; 19/19 proves unitàries del runner real i 24/24 smoke local, SHA de codi i test contrastats; suite MySQL i CI GitHub NO VERIFICADES; UC-005 global NO-GO.
