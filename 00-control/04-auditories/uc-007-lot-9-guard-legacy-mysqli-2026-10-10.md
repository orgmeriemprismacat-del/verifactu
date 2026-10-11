# UC-007 · Lot 9 — guard de relacions llegades MySQLi (10/10/2026)

> **Port integrat 11/10/2026:** aquests recomptes de proves són evidència històrica de #440/#464, no resultats executats sobre el nou `main`. La verificació MySQLi real, permisos UC-001/007 i preproducció continuen pendents.

**PR aïllada — NO CUTOVER / NO DEPLOY.** Origen de la troballa: [issue #434](https://github.com/orgmeriemprismacat-del/verifactu/issues/434). Component compartit UC-001/UC-007 amb efecte potencial en els writers UC-005.

## 1. Baseline i fonts contrastades

- `main` inicial d'aquest lot: `d41b9c4d0f69c718de6d45c09cde78f869fa9090`. `intranet/SifLegacyInvoiceMutationGuard.php` blob original de `main`: `a6e7d858134e746385d039e038094260849b5b59`.
- Mètode existent `legacyRelation()`, línies 165–194: la consulta parametritzada a `ConnexioWeb` executa `$stmt->store_result()` i després **`$stmt->num_rows()`**. En MySQLi `mysqli_stmt::num_rows` és **propietat**, no mètode.
- Consumidors reals en la mateixa classe: `assertLegacyMutationAllowed()` consulta `factures.factura_relacionada` i `assertLegacyEnrollmentAllowed()` consulta `inscripcions.FACTURA_RELACIONADA`; tots dos fan una consulta per origen al SIF abans de la consulta de relació. `assertLegacyRelationAllowed()` no utilitza aquest lector de BD.
- Dependències: `intranet/SifAuthenticatedActor.php` blob `74f5970bf8bb12ff68cf00cce93b71d19b10f4b7`; `SifInternalApiClient`, `ConnexioWeb`, flags `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS` i `SIF_UC007_QUERY_ENABLED`.
- Altres PR revisades: #341/#354/#423 ja a `main`, #229 és una PR extensa no apte per integrar en bloc, #418 corregeix la mateixa interfície errònia en una classe **diferent** de consulta. No s'han duplicat aquestes classes.
- El SQL s'ha contrastat amb `original/intranet/ConnexioIntranet.php` com a model històric de `prepare`, `closeStmt`, però **ORIGINAL no demostra la instal·lació actual**.

## 2. Quatre estats

| Estat | Evidència / límit |
|---|---|
| ORIGINAL | `original/` immutable, sense canvis en aquest lot; no s'ha afirmat que aquest nou guard existís a l'original |
| ACTUAL PRODUCCIÓ | **NO VERIFICAT**; no hi ha consulta MySQLi real ni hash de desplegament |
| DESENVOLUPAT | `intranet/SifLegacyInvoiceMutationGuard.php` candidat: canvi puntual a **`$stmt->num_rows`**; blob **`65121e6e4e22ee007347ef26fc41b17970d9273e`** |
| FINAL | Guard que decideix la protecció per origen i relació amb dades reals fiables, denega accés/mutacions davant errors, no confon absència de relació amb fallada de BD, i registra evidència E2E |

## 3. Prova reproduïble i límits

```bash
bash intranet/tests/run-uc007-legacy-relation-mysqli.sh
```

**Executat al banc de proves local (PHP CLI 8.4.24)**:
- `php -l`: 3/3 fitxers PHP sense errors.
- **Guard anterior:** 6/17 controls PASS, 11 errors reals `Call to undefined method Uc007LegacyStatement::num_rows()` sobre el fake sense aquest mètode.
- **Guard corregit:** **17/17 PASS**: no hi ha relació invoice/enrollment; relació positiva als dos orígens, SQL parametritzat i taula/ID correctes, valors històrics no vàlids amb contracte preexistent, fallada simulada `execute()`, cleanup nominal i fluxos públics de factura i inscripció amb cerca SIF simulat (bloqueig 409 de relació coberta, primera cerca per origen, error SIF 503).
- Els quatre fitxers del banc de proves són bytes exactes dels blobs Git:
  - Guard `65121e6e4e22ee007347ef26fc41b17970d9273e`
  - Actor `74f5970bf8bb12ff68cf00cce93b71d19b10f4b7`
  - Test `866cd1d45168c17028b179baca93d02526b118ac`
  - Runner `4611f91ce4c820bb7ac3e19b02f999831b685b9b`
- **MySQLi PHP extension NO disponible al banc de proves**. El doble té `num_rows` com a propietat i no implementa `num_rows()`; NO és una prova contra una BD real o servidor HTTP.
- Proves de l'UC-001 en el repositori complet, CI d'aquesta branca, concurrència i preproducció **pendents**. Ni el fake ni les dades sintètiques demostren absència de regressions.

## 4. Traçabilitat i UML focalitzat

| Acció | Font | Dades | Evidència | Estat |
|---|---|---|---|---|
| Revisar cobertura SIF per origen legacy invoice | `SifLegacyInvoiceMutationGuard::assertLegacyMutationAllowed` | `factures.ID` + `factura_relacionada` | SQL fake, ruta de mètode privat | PROVAT PARCIAL |
| Revisar cobertura SIF per inscripció | `assertLegacyEnrollmentAllowed` | `inscripcions.ID` + `FACTURA_RELACIONADA` | SQL fake, ruta de mètode privat | PROVAT PARCIAL |
| Llegir relació MySQLi | `legacyRelation` :165–194 | `SELECT ... WHERE ID = ? LIMIT 1` | 10/10 proves amb fake fidel | PROVAT / MySQL REAL PENDENT |
| Bloquejar mutació quan el SIF governa la relació | `hasSifInvoice` / `blocked` | `fact_rels` indirectament via API | suite UC-001 existent, E2E pendent | NO VERIFICAT en aquest lot |
| Revalidar sessió i permisos | PR #409/#417/#418, UC-001 | `apartats`, `usuaris` | proves parcials separades | PENDENT |

```mermaid
sequenceDiagram
  actor Operador
  participant Guard as SifLegacyInvoiceMutationGuard
  participant SIF as SifInternalApiClient
  participant SQL as ConnexioWeb / mysqli_stmt
  Operador->>Guard: assertLegacyMutationAllowed / EnrollmentAllowed
  Guard->>Guard: flags + actor + identificador
  Guard->>SIF: searchInvoices(origen)
  alt Cobertura SIF o resposta insegura
    Guard-->>Operador: 409 / 503
  else Origen no cobert
    Guard->>SQL: SELECT relació WHERE ID=? LIMIT 1
    SQL->>SQL: store_result()
    SQL-->>Guard: num_rows (propietat)
    alt Relació coneguda
      Guard->>SIF: searchInvoices(factura_relacionada)
      SIF-->>Guard: cobertura
    else Sense relació
      Guard-->>Operador: retorna sense bloqueig per relació
    end
  end
```

## 5. Riscos no resolts — no confondre amb el defecte corrigit

- **Fetch fals tot i una fila declarada**: el codi ignora el retorn de `$stmt->fetch()`. Si falla, `$relation` pot no estar definida i es tracta com a `null`; això pot deixar passar una mutació. Requereix correcció fail-closed i test separat, no s'ha canviat la semàntica silenciosament.
- **Relació històrica malformada**: `abc`, negativa o zero retorna `null` com una relació absent; cal estudiar dades antigues reals abans de decidir una denegació 503.
- **Error de BD durant lectura**: revisar el tancament de statements en camins d'excepció, transaccions, i errors retornats als endpoints.
- **No hi ha prova de dades reals `factures/inscripcions`**, ni del desplegament; original i codi-drive preservats.
- **Integració #418 i #423**: revisar els guards d'autorització i els lectors UC-007/UC-005 conjuntament abans de cutover.

**Veredicte del lot:** fix mecànic del contracte MySQLi i test focalitzat reproduïble, apte per revisió en PR **draft**, no autoritza merge ni desplegament sense comprovació conjunta de regressions.


## 6. Seguiment de riscos adjacents i regressions

- [Issue #443](https://github.com/orgmeriemprismacat-del/verifactu/issues/443): amb `num_rows > 0` i `fetch() === false`, el contracte actual pot retornar `null` i deixar passar la segona consulta de cobertura; reproduït localment amb fake, **no corregit en aquesta PR mecànica**.
- [Issue #444](https://github.com/orgmeriemprismacat-del/verifactu/issues/444): relació històrica no numèrica/negativa tractada com a absència. Preflight MySQL de dades imprescindible abans d'enduriment de semàntica.
- El test ampliat usa `SifInternalApiClient` simulat només dins de la fixture: comprova seqüència de criteris d'origen i `factura_relacionada`, errors 409/503 i retorn normal. **No executa SIF real**.
