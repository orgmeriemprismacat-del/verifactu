# UC-001 · Lot 6 — flag del guard de mutacions llegades fail-closed

**Data:** 09/10/2026. **Base:** `main@2235b2d2f86e6960253caf463a55180f4eaeddea`. **Abast:** correcció de l'adaptador compartit de la intranet desenvolupada; no és una migració dels endpoints ni una validació de producció. Dependència principal: [issue #294](https://github.com/orgmeriemprismacat-del/verifactu/issues/294), [lot 5 G-003](08-writers-concurrencia-i-gate-2026-10-09.md).

## Troballa contrastada (G-012)

A `intranet/SifLegacyInvoiceMutationGuard.php` (blob de partida `00365fb435225ce6e241b5fce576bd15fad454bb`) els tres mètodes `assertLegacyMutationAllowed`, `assertLegacyEnrollmentAllowed` i `assertLegacyRelationAllowed` començaven amb:

```php
if (!$this->enabled()) {
    return;
}
```

Quan `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS` era absent, fals o invàlid, una **crida explícita al guard** podia retornar sense haver comprovat actor, origen fiscal ni cobertura del SIF. La prova prèvia `test-uc001-sif-boundary.php` contenia deliberadament el cas `guard disabled does not call client or actor`, anteriorment esperat com a èxit. No confondre aquesta flag de desplegament amb una prova real de seguretat.

**No és cap incident de producció acreditat:** els AJAX de factura no estan incorporats a `intranet/ajax/alumnes/` i no hi ha manifest d'entorn real.

## Canvi implementat a `intranet/`

S'ha substituït el retorn silenciós dels tres mètodes per la crida `$this->assertProtectionEnabled()`. El mètode, privat i sense dependències noves, retorna 503 si `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS` no és explícitament una flag booleana verdadera; evita fer consultes/efectes abans del falliment. Un cop habilitada la flag, continua la verificació preexistent de `SIF_UC007_QUERY_ENABLED`, la validació d'ID/actor i el contracte SIF (consulta real, resposta 200 + ok/results o 503, factura coberta 409).

| Flags SIF | Resposta del guard invocat |
|---|---|
| `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS` absent / `0` / buida / invàlida | 503, **mai retorn silenciós** |
| Protecció `1`, consulta UC-007 `0`/absent | 503 |
| Totes dues `1`, resposta SIF positiva amb cobertura | 409 |
| Totes dues `1`, resposta de consulta fiable i sense cobertura | El guard de consulta pot retornar; **NO** representa autorització per escriure |
| Consulta SIF incerta, error HTTP, `ok` invàlid, contracte ambigu | 503 |

**Atenció als canvis de comportament:** és un enduriment intencionat de la semàntica del guard; qualsevol consumidor que abans interpretés el flag `0` com a bypass ara rep 503. No activa automàticament cap ruta. Si algun altre UC utilitza el mateix helper, cal provar-ne la compatibilitat en la suite transversal abans d'activar o desplegar-lo. El nou comportament és fail-closed **quan el guard és invocat**; no evita una ruta que ni tan sols el crida.

## Proves executades i evidències

- `intranet/SifLegacyInvoiceMutationGuard.php`: blob nou `9a3bd116dd376e5a3bb8c982df5b6a62cbf94b8b`. `php -l` **PASS**, SHA de la còpia local exacte al de GitHub (PHP 8.4.24).
- `intranet/tests/test-uc001-sif-boundary.php`: blob nou `a83dc4fee40b43e8e24081dbb0318df1ecf5d7bb`, `php -l` **PASS**, mateixa paritat exacta; **28/28** assercions passen amb `SifInternalApiClient` **stub local** (no HTTP); `SifAuthenticatedActor.php` és el blob original verificat `74f5970bf8bb12ff68cf00cce93b71d19b10f4b7`.
- Prova addicional dirigida del guard (còpia byte-idèntica) sobre flag `0`, buida, absent, valor invàlid, controls SIF/actor: **14/14 PASS** en PHP 8.4.24. És una prova local auxiliar, no afegida com a segon test de repositori; la suite existent ara inclou aquests casos.
- **NO executats:** client real `SifInternalApiClient` (652 línies), consulta remota, base de dades, PHP E2E, navegador, full runner del checkout complet i GitHub Actions funcional. Cap desplegament.

## UML: canvi de l'ACTUAL desenvolupat al FINAL preparatori

```mermaid
sequenceDiagram
    autonumber
    actor Operador
    participant AJAX as AJAX mutador (encara no migrat)
    participant Guard as SifLegacyInvoiceMutationGuard
    participant Flag as Flags entorn
    participant SIF as SIF UC-007 query
    Operador->>AJAX: POST (candidat, no actiu)
    AJAX->>Guard: assertLegacyMutationAllowed
    Guard->>Flag: SIF_BLOCK_LEGACY_INVOICE_MUTATIONS
    alt absent, 0 o invàlida
        Guard-->>AJAX: HTTP 503 (fail closed)
    else habilitada
        Guard->>Flag: SIF_UC007_QUERY_ENABLED
        alt consulta inactiva
            Guard-->>AJAX: HTTP 503
        else consulta habilitada
            Guard->>SIF: Cerca cobertura (actor/criteri)
            alt cobertura o error
                SIF-->>Guard: resultat
                Guard-->>AJAX: HTTP 409 o 503
            else sense cobertura acreditada per aquesta consulta
                SIF-->>Guard: resultats buits vàlids
                Guard-->>AJAX: retorn de consulta
                Note over AJAX,Guard: Encara NO hi ha lock transaccional, idempotència o CSRF integrat
            end
        end
    end
```

## Gates encara oberts

1. **G-001/G-002:** token CSRF de sessió generat per pàgina, enviat per JS i validat pels dos POST.
2. **G-003/G-010/G-011:** esquema definitiu per fer les rectificacions al SIF i mutacions econòmiques amb reserva fiscal atòmica, protecció contra cursa i deduplicació durable; dos sistemes no es coordinen amb un únic lock local.
3. **G-004/G-006:** validar la resposta UC-007 amb API/actor reals i la flag activada. El guard no s'hauria de poder ometre en cap ruta.
4. **G-012:** aquest lot tanca **el bypass del flag al codi de `intranet/`**; no tanca el bypass de rutes sense guard ni l'operació de cutover.
5. **PREPROD/PROD:** proves multi-connexió MySQL, HTTP, permisos, tolerància a fallades, factures i rectificatives reals amb dades de prova, releases, manifest i logs. **NO-GO** fins evidència.

**Canvis intencionadament absents:** `original/`, `codi-drive/`, `sif/`, fitxers UC-005/007, AJAX, JS, HTML i desplegaments. Ni publicació ni activació de flags.
