# Evidència de prova PHP aïllada — UC-074, frontera R2/R5

**Data:** 10/10/2026. **Àmbit:** PR #511 (extracció #500 + política #510). **Tipus:** prova focalitzada, NO suite de repositori.

## Font exacta

- Classe real copiada temporalment des de `sif/src/Service/FiscalCorrectionDecisionGuard.php` de la branca `integration/uc074-pr500-main-2026-10-10`.
- SHA de blob Git verificat amb `git hash-object`: `eb0a8d4bcd903fd083ee40d2448e52e4b661eef2` (coincident amb GitHub).
- `sif/src/Exception/SifException.php`: SHA `666b776e462322f5112b52908a178e9a026cc979`, també coincident.
- PHP CLI 8.4.24. `php -l` de les dues classes: **PASS**, sense errors de sintaxi.

## Prova real executada

S'ha carregat la classe real sense modificar-ne el contingut i s'ha executat un harness temporal sobre nou casos amb `assertRectification()`.

| Cas | Resultat |
| --- | --- |
| `R1` autoritzat amb `UC-74`, mode coherent | PASS |
| `R3` autoritzat amb `UC-74`, mode coherent | PASS |
| `R4` autoritzat amb `UC-74`, mode coherent | PASS |
| `R2` rebutjat amb codi 422 | PASS |
| `R5` rebutjat amb codi 422 | PASS |
| Font `UI` no autoritzada, 422 | PASS |
| Decisió `SUBSANATION` en lloc de `RECTIFICATION`, 409 | PASS |
| Mode d'execució diferent del classificat, 409 | PASS |
| Motiu fiscal buit, 422 | PASS |

**Resultat observat:** `9 PASS / 0 FAIL` (exit 0).

## Segona prova real — compatibilitat d'origen

La revisió ha identificat que `FiscalRectificationTypeCompatibility` admetia R2 per a F1 fins i tot després del bloqueig al guard UC-074. S'ha corregit **a la mateixa branca** i actualitzat `FiscalRectificationTypeCompatibilityTest.php` perquè només R1/R3/R4 es considerin compatibles.

- Classe PHP real: `sif/src/Service/FiscalRectificationTypeCompatibility.php`; Git blob SHA contrastat **`10b87d318df76f9c346484c1870edd0dc2b287e6`**.
- `php -l`: **PASS** amb PHP CLI 8.4.24.
- Harness temporal independent: 9/9 **PASS**, exit 0.
- Casos: F1→R1/R3/R4 acceptats; F1→R2 i F1→R5 rebutjats 409; F2 d'origen denegat 409; factura ja rectificativa com a origen denegada 409; sèrie A/R incompatible denegada 409; tipus R9 denegat 422.

**Balanç conjunt dels dos probes aïllats:** 18 PASS / 0 FAIL, amb classes font verificades per SHA. Aquest balanç **no** és el resultat del runner oficial, no prova el validador complet ni acredita BD, API o AEAT.

## Limitacions explícites

L'entorn no té `mbstring` ni `pdo_mysql`. Per executar el harness s'ha utilitzat **només al bootstrap temporal** una substitució de `mb_strlen()` basada en `strlen()`; totes les entrades d'aquesta prova són ASCII. **No s'ha modificat la classe versionada ni el codi del repositori.** La prova no cobreix Unicode, HTTP/HMAC, base de dades, concurrència, integritat d'auditoria, XML, AEAT, ni el validador central `InvoicePayloadValidator`.

**Pendent abans de merge funcional:** executar també la suite oficial de compatibilitat fiscal i les regressions afectades de classificació.  executar els runners oficials `sif/tests/run-uc005-resolver-fakepdo-unit.php`, `sif/tests/run-uc005-tests.php`, proves de `InvoicePayloadValidatorTest`, tests MySQL `sif_test` i regressions de worker. GitHub Actions issue #235 continua sense donar resultat útil dels steps. Cap GO de producció derivat d'aquest PASS focalitzat.
