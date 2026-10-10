# UC-005 — Evidència d'execució aïllada del control CLI (2026-10-11)

**Estat:** PASS AÏLLAT (15/15) / CI + MySQL + AEAT TEST: NO EXECUTATS  
**Branca:** `fix/aeat-rectification-immutable-origin-2026-10-10`  
**PR:** [#526](https://github.com/orgmeriemprismacat-del/verifactu/pull/526)  
**Entorn de la prova:** PHP 8.4.24 CLI, sense `pdo_mysql`, `mbstring` ni `dom` disponibles en aquesta sessió. No és el servidor ni el runtime desplegat de PrisMa.

## Integritat del codi executat

Es va copiar en un directori temporal aïllat el codi de les dues classes corresponents a GitHub. Es van contrastar els Git blob SHA amb `git hash-object`, que inclou capçalera `blob <size>\0`:

| Classe | SHA del blob GitHub | SHA de la còpia executada | Resultat |
| --- | --- | --- | --- |
| `sif/src/Service/RectificationCliExecutionPolicy.php` | `f054da14e6ca9c10cb61a8deb6a56cb511eda055` | `f054da14e6ca9c10cb61a8deb6a56cb511eda055` | IDENTIC |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` | `666b776e462322f5112b52908a178e9a026cc979` | IDENTIC |

El `php -l` de totes dues classes va respondre **No syntax errors detected**.

## Execució funcional aïllada

Es va executar un harness PHP temporal que invoca `RectificationCliExecutionPolicy::assertAllowed()` amb 15 variacions i compara el codi de l'excepció quan s'espera rebuig:

| Cas | Esperat | Resultat |
| --- | --- | --- |
| Preview a DEVELOPMENT amb tipus explícit | Permès | PASS |
| Emissió a TEST amb opt-in explícit | Permès | PASS |
| Emissió a DEVELOPMENT sense opt-in | 403 | PASS |
| Emissió a PRODUCTION | 403 | PASS |
| Alias PROD | 403 | PASS |
| PREPRODUCTION | 403 | PASS |
| Preview PRE | 403 | PASS |
| Tipus omès | 422 | PASS |
| R2 explícit | 422 | PASS |
| R5 explícit | 422 | PASS |
| Referència absent | 422 | PASS |
| SUBSTITUCIO amb total final negatiu | 422 | PASS |
| SUBSTITUCIO amb total final zero | 422 | PASS |
| SUBSTITUCIO amb total final positiu | Permès | PASS |
| Estructura `aeat_fields` aportada externament | 422 | PASS |

**Resultat observat: `15 PASS, 0 FAIL`.** La prova valida exactament la classe de control, no la integració completa del script. El runner integrat al repositori (`sif/tests/run-uc005-cli-safety-pure.php`) conté a més comprovacions d'ordre de connexió, però **no s'ha executat íntegrament** en aquesta sessió.

## Limitacions i NO-GO

- No s'han executat els scripts CLI amb una connexió SIF real; no es demostra l'absència de vies alternatives en tots els serveis.
- No s'ha executat `php sif/tests/run-uc005-tests.php` amb MySQL ni cap prova AEAT TEST.
- `ManualRectificationPayloadBuilder` encara conté fallback R1 en la ruta monolínia i la via PHP interna d'USOC necessita integrar una decisió UC-074 verificada. No considerar la incidència transversal tancada.
- No es poden utilitzar aquests resultats per declarar PR #526, PRE/PROD o el motor complet conformes.

## Comprovació completa pendent

```bash
php sif/tests/run-uc005-cli-safety-pure.php
php sif/tests/run-rectification-aeat-contract-pure.php
php sif/tests/run-uc005-tests.php
```

Executar en `sif_test` controlat, recollir l'evidència de cada runner i completar les proves XML/XSD/transport amb AEAT TEST abans de donar GO.
