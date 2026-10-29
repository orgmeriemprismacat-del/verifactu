# DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02 — Contracte comú de les dues relacions històriques

**Estat:** ACORDADA EXPRESSAMENT.  
**Data:** 18/10/2026 (Europe/Madrid).  
**Aprovació:** responsable del projecte, en el xat UC-001 del 18/10/2026, després de [DEC-UC001-INSC-FACTREL-2026-10-18-01](DEC-UC001-INSC-FACTREL-2026-10-18-01.md).  
**Confirmacions literals:** «`abc`, `-7` o números fora de rang NO SON VALIDS» i «`factures.factura_relacionada` ES IGUAL AL CAMP `inscripcions.FACTURA_RELACIONADA`».  
**Àmbit:** `WEB.factures.factura_relacionada`, `WEB.inscripcions.FACTURA_RELACIONADA`, `SifLegacyInvoiceMutationGuard`, UC-001/007 i issue [#444](https://github.com/orgmeriemprismacat-del/verifactu/issues/444).

## Contracte funcional compartit, sense excepcions per taula

| Valor de qualsevol de les dues columnes | Significat del registre legacy | Lectura del guard |
|---|---|---|
| SQL `NULL` | Cap factura relacionada i cap pagament legacy | `null`, **no** error |
| `''` | Cap factura relacionada i cap pagament legacy | `null`, **no** error |
| Zero numèric `0` o text `'0'` | Cap factura relacionada i cap pagament legacy | `null`, **no** error |
| ID decimal enter estrictament positiu, dins rang | Referència positiva a una factura històrica | Tornar l'ID i comprovar cobertura al SIF |
| `abc`, `-7`, decimals, espais, altres dades no enteres, número positiu desbordat | **Dada invàlida**, no absència de relació | `503` fail-closed, sense interpretar-la com a `null` |
| Fallada MySQLi, `fetch=false`, nombre de files incoherent | Lectura no fiable, no absència | `503`, sense autoritzar mutació legacy |

La representació textual d'un enter amb zeros inicials es normalitza decimalment; si el valor numèric és zero significa absència, i si és positiu es valida dins de `PHP_INT_MAX` abans de fer cast. La normalització no accepta signes, espais ni notació decimal/exponencial.

**Distinció essencial:** «sense pagament» és el significat de **l'estat històric registrat en aquests camps**, no una verificació autoritativa que no hi hagi una operació fiscal o cobrament nou al SIF. Qualsevol nou registre SIF confirmat es consulta per les seves fonts pròpies; aquesta decisió **no** autoritza a emetre o cobrar dues vegades.

## Ordre de controls — no saltejar SIF

1. Les vies `assertLegacyMutationAllowed` i `assertLegacyEnrollmentAllowed` consulten **primer** cobertura SIF per `source_type` i `source_ids`. Si ja hi ha cobertura: `409`, amb independència del valor històric.
2. Només si no hi ha cobertura per origen, s'executa la lectura preparada `SELECT ... WHERE ID = ? LIMIT 1` de la taula corresponent. `mysqli_stmt::num_rows` és **propietat**; les operacions `bind_param`, `execute`, `store_result`, `bind_result` i `fetch` es validen amb retorn explícit.
3. Si la relació és legítimament absent: el guard no fa una segona cerca per ID relacionat; això **no** anul·la la primera consulta SIF.
4. Si la relació és positiva: es fa segona consulta SIF per `factura_relacionada`; cobertura identificada retorna `409`.
5. Si les dades són invàlides o la consulta falla: `503` sense saltar-se controls ni autoritzar operacions legacy.

El valor `0` en una **crida d'API que exigeix un ID d'entrada positiu** no és el marcador d'absència emmagatzemat: aquests arguments es continuen validant per separat (`422`). Tampoc es modifica el significat de `PAGAMENT`, `A_PAGAR`, `IDPAG`, cobrament anticipat, fraccionaments, rectificatives, USOC, packs, ni la política de cobrament a `payment_transaction`/`payment_allocation`.

## Procedència, alternatives i traçabilitat

La primera decisió [DEC-UC001-INSC-FACTREL-2026-10-18-01](DEC-UC001-INSC-FACTREL-2026-10-18-01.md) **continua correcta** per a inscripcions, però queda **AMPLIADA PER aquest document** a `factures.factura_relacionada`. Queda **SUPERADA** la limitació anterior «no s'estén a factures» i **SUPERADA** la qualificació «pendent de decisió» per als valors invàlids indicats. No es reescriu l'històric. Rebutjades les alternatives de convertir `NULL`/zero/buit en corrupció o de convertir valors reals corruptes en absència de relació.

**Codi:** `intranet/SifLegacyInvoiceMutationGuard.php`, lector únic compartit de les dues taules; parser decimal segur amb límit `PHP_INT_MAX` i errors 503.  
**Proves:** `intranet/tests/test-uc007-legacy-relation-mysqli.php` distingeix files existents amb NULL, marcadors legítims per ambdues fonts, valors no numèrics, negatius, overflow, cobertura SIF inicial, segona cerca per ID positiu i denegació 503 sense segona consulta.  
**PR propietària:** [#1015](https://github.com/orgmeriemprismacat-del/verifactu/pull/1015); **integradora:** [#939](https://github.com/orgmeriemprismacat-del/verifactu/pull/939).  
**Issue de traçabilitat:** [#444](https://github.com/orgmeriemprismacat-del/verifactu/issues/444): decisions **resoltes**, però el diagnòstic agregat DEV/TEST i la verificació MySQL/concurrència/HTTP continuen **NO EXECUTATS**.

**Estat de lliurament:** DOCUMENTAT en candidata; IMPLEMENTAT en branca; PROVAT només si existeix execució acreditada del HEAD; VERIFICAT en BD/entorn NO; DESPLEGAT NO. No autoritza merge, migracions, flags o desplegament.
