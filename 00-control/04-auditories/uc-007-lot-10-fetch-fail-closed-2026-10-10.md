# UC-007 — Lot 10: denegar error de fetch() en relacions llegades

> **Port integrat 11/10/2026:** aquests recomptes de proves són evidència històrica de #440/#464, no resultats executats sobre el nou `main`. La verificació MySQLi real, permisos UC-001/007 i preproducció continuen pendents.

**Data:** 10/10/2026. **Issue:** [#443](https://github.com/orgmeriemprismacat-del/verifactu/issues/443). **Estat:** desenvolupat en branca apilada sobre la [PR #440](https://github.com/orgmeriemprismacat-del/verifactu/pull/440), **no integrat a main, NO CUTOVER, NO DEPLOY**.

## 1. Baseline i dependències

- `main` en iniciar l'auditoria: `ebee4d34b01edf27a6aa2dc9d8d68a8dd5ce0ac4`, però **no** conté la correcció `num_rows` de la PR #440.
- Base exacta de la branca d'aquest lot: `#440@bc9b68075cb97d8ee661eb27ab87f0331443e008`. **El lot 10 és dependent del lot 9; no crear una PR independent contra main que dupliqui la reparació `num_rows()`.**
- Classe compartida: `intranet/SifLegacyInvoiceMutationGuard.php` en PR #440, blob `65121e6e4e22ee007347ef26fc41b17970d9273e`.
- Consumidors públics: `assertLegacyMutationAllowed()` i `assertLegacyEnrollmentAllowed()`. Cadascun consulta primer la cobertura per origen i, si el SIF no cobreix l'origen, consulta `factures.factura_relacionada` o `inscripcions.FACTURA_RELACIONADA` per `legacyRelation()`.
- Altres UC compartides: UC-001 (guard de mutacions), UC-005 (rectificació) i UC-007 (consulta SIF); documentació de #301, paginació #321, sessió #409/#417 i política lectura #418 **no tocades**.

## 2. Quatre estats

| Estat | Resultat |
|---|---|
| ORIGINAL | `original/` immutable. El guard SIF és un component nou; no atribuir-lo al codi original ni a producció |
| ACTUAL PRODUCCIÓ | **NO VERIFICAT**; sense desplegament ni MySQL real inspeccionat |
| DESENVOLUPAT | El guard de #440 feia `$stmt->fetch();` sense comprovar el resultat, podent tractar `false` com a `null`. Candidat lot 10: `if ($stmt->fetch() !== true) { closeStmt(); throw RuntimeException(..., 503); }` |
| FINAL | Si hi ha fila però la lectura és incompleta, denegar amb 503 abans que el writer decideixi continuar. Absència legítima de fila segueix retornant `null`; relació històrica malformada resta al lot #444 |

## 3. Fitxers i decisions

| Fitxer | Decisió | Impacte |
|---|---|---|
| `intranet/SifLegacyInvoiceMutationGuard.php` | MODIFICAR el bloc de `legacyRelation()` estrictament després de `bind_result()` | No alterar SQL ni criteris fiscals |
| `intranet/tests/test-uc007-legacy-relation-mysqli.php` | AMPLIAR el test ja creat a #440 | `fetch() = false` factura/inscripció; 503; tancament de statement; 1 sola consulta SIF per origen |
| `intranet/tests/run-uc007-legacy-relation-mysqli.sh` | REUTILITZAR **sense duplicar** | Runner existent de #440; el nou test queda automàticament inclòs |
| `original/`, `codi-drive/`, `sif/`, `web/`, altres canals | NO TOCAR | Evitar interferència amb altres UC |

## 4. Traçabilitat per acció

| Acció | Codi | Dades | Proves | Estat |
|---|---|---|---|---|
| Llegir relació factura | `legacyInvoiceRelation → legacyRelation` | `factures.factura_relacionada` | Fake que retorna fila+fetch false → 503 | Implementat en branca; runner nou pendent executar sobre checkout exacte |
| Llegir relació inscripció | `legacyEnrollmentRelation → legacyRelation` | `inscripcions.FACTURA_RELACIONADA` | Fake que retorna fila+fetch false → 503 | Implementat en branca; runner nou pendent executar sobre checkout exacte |
| Denegar al consumidor | `assertLegacyMutationAllowed / assertLegacyEnrollmentAllowed` | Primer cerca `source_type/source_ids` i després relació | Stub SIF: no hi ha segona consulta després d'error fetch | Test incorporat, pendent execució CI |
| Absència legítima | `legacyRelation` | zero files | retorn null sense error | Cas existent preservat |
| Valor malformat | `legacyRelation` | text invàlid/negatiu | actual retorna null | **PENDENT #444** |

## 5. Diagrama de seqüència: delta ACTUAL → FINAL

```mermaid
sequenceDiagram
    autonumber
    actor O as Operador intranet
    participant G as SifLegacyInvoiceMutationGuard
    participant S as SifInternalApiClient
    participant D as ConnexioWeb / mysqli_stmt
    O->>G: Guardar factura/inscripció llegada
    G->>S: searchInvoices(origen)
    alt SIF governa origen
        G-->>O: 409
    else SIF indisponible/incoherent
        G-->>O: 503
    else Origen no cobert
        G->>D: SELECT FACTURA_RELACIONADA WHERE ID=?
        D-->>G: num_rows
        alt zero files
            G-->>O: No hi ha relació; continuar resta de guards
        else files presents
            G->>D: fetch()
            alt fetch no és true [FINAL LOT 10]
                G->>D: closeStmt()
                G-->>O: 503 (no es pot certificar absència)
            else fetch true
                D-->>G: valor de relació
                G->>S: searchInvoices(factura_relacionada)
                S-->>G: cobertura / 409 / 503
            end
        end
    end
```

## 6. Proves i evidència

- **Executat localment en PHP 8.4.24:** una reproducció aïllada del mètode amb `mysqli_stmt` simulat, `php -l` PASS i **6/6 PASS** (absència, valor vàlid, històric malformat preservat, `fetch() = false` → 503, cleanup, recuperació posterior). Aquesta reproducció **no** equival a executar els fitxers exactes del repositori.
- A la branca GitHub s'ha ampliat el test real de #440 de **17 casos a 24 casos**: 3 nous al lector privat i 4 als consumidors públics. L'existència del test **no** és un resultat PASS fins a executar el runner en un checkout real i a CI.
- **Pendent:** `bash intranet/tests/run-uc007-legacy-relation-mysqli.sh`, suite UC-001/007, MySQLi real, HTTP, permisos, preproducció i evidència de deploy.

## 7. Porta d'acceptació

1. Integrar o revalidar #440, retargetar el lot 10 a `main` només quan #440 estigui fusionada, revisar SHA i HEAD actual.
2. Executar runner exacte i CI amb PHP + MySQLi; per `fetch() = false` i fila existent garantir 503 i zero mutacions, tant en factura com inscripció.
3. Comprovar que les excepcions i `closeStmt` no perden connexions ni canvien el contracte extern.
4. Tractar valors malformats separadament amb #444 i preflight de dades; no habilitar flags, fer merge insegur o desplegar aquesta branca.

**Dictamen: correcció acotada escrita amb test de regressió ampliat; VALIDACIÓ PARCIAL, NO-GO per a merge final i desplegament.**
