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

## Limitacions explícites

L'entorn no té `mbstring` ni `pdo_mysql`. Per executar el harness s'ha utilitzat **només al bootstrap temporal** una substitució de `mb_strlen()` basada en `strlen()`; totes les entrades d'aquesta prova són ASCII. **No s'ha modificat la classe versionada ni el codi del repositori.** La prova no cobreix Unicode, HTTP/HMAC, base de dades, concurrència, integritat d'auditoria, XML, AEAT, ni el validador central `InvoicePayloadValidator`.

**Pendent abans de merge funcional:** executar els runners oficials `sif/tests/run-uc005-resolver-fakepdo-unit.php`, `sif/tests/run-uc005-tests.php`, proves de `InvoicePayloadValidatorTest`, tests MySQL `sif_test` i regressions de worker. GitHub Actions issue #235 continua sense donar resultat útil dels steps. Cap GO de producció derivat d'aquest PASS focalitzat.
