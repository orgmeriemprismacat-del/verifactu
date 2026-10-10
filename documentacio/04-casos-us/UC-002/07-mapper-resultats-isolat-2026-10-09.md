# UC-002 — Extracció segura del mapper de resultats SIF

**Data:** 2026-10-09. **Abast:** una peça del codi desenvolupat de PR #215 es promou a `main` sense activar-la i sense canviar cap flux de pagament.

## Fitxers exactes recuperats de la PR #215

| Fitxer | SHA Git del blob origen i destí | Abast |
|---|---|---|
| `sif/src/Service/PaymentOutcomeMapper.php` | `594f81d46970372887537512de27688b2b089d33` | Classe pura que exposa `success()`, `failure()`, `status()` i `publicMessage()` |
| `sif/tests/Unit/PaymentOutcomeMapperTest.php` | `84be635ffcebc63e4a7e0c5a1c287c9e69f9b223` | Quatre proves unitàries existents de #215, sense MySQL |

Les còpies es fan **bit a bit** de la branca `audit/uc-002-closeout-2026-10-07`. No es canvien signatures, lògica, espais de noms ni el directori del SIF. El codi de `main` no instància ni importa encara aquesta classe al `register.php`; l'extracció és **inerta**.

## Contracte contrastat

- Èxit amb `idempotency_reused=true` → `REUSED`; en altres casos `success()` retorna `CREATED`.
- Excepció amb codi 409 → `CONFLICT`.
- Excepció amb codi 503 o `PDOException` reconeguda com a problema transitori (SQLSTATE 40001 o driver 1205, 1213, 2006, 2013) → `PENDING_RETRY`, HTTP 503.
- Validació/permís, errors desconeguts → `ERROR`.
- HTTP 5xx no exposa detalls d'excepcions internes: missatge públic genèric.

**Precondició obligatòria quan s'activi a l'endpoint:** només cridar `success()` després de comprovar que `ok=true`. La funció actual no valida `ok` i no ha de convertir una resposta incorrecta en `CREATED`. La promoció inerta no demostra que el futur endpoint compleixi aquesta precondició.

## Proves executades localment, reproduïbles

- PHP CLI **8.4.24**.
- `php -l` dels dos fitxers originals copiats: **PASS**.
- Quatre mètodes del `PaymentOutcomeMapperTest` original: **4/4 PASS**, **25 assercions PASS**.
- SHA calculat amb `git hash-object` sobre els fitxers exactes de la còpia local:
  - `PaymentOutcomeMapper.php`: `594f81d46970372887537512de27688b2b089d33`.
  - `PaymentOutcomeMapperTest.php`: `84be635ffcebc63e4a7e0c5a1c287c9e69f9b223`.
  - `SifException.php` (dependència de main, sense canviar): `666b776e462322f5112b52908a178e9a026cc979`.

Per executar només aquestes proves es va utilitzar una còpia exacta del mapper, la classe original del test i `SifException.php`, amb un petit `Assert::same` aïllat funcionalment equivalent a l'assercció del repositori; **no** és una execució de la suite completa `sif/tests/run-tests.php` (necessita MySQL). Cap dada fiscal ni econòmica es toca.

## Estat / gates

- **IMPLEMENTAT:** classe i prova unitària afegides a `sif/`; estructura intacta.
- **VERIFICAT:** 25 assercions unitàries locals i identitat SHA origen-destí.
- **PENDENT:** execució CI/MySQL/HTTP, integració de `register.php`, comparació de resultats amb els clients intranet i restants consumidors, comprovació de retorns falsos.
- **PRODUCCIÓ:** no verificada, sense cap desplegament.
- **PR #215:** continua **NO_GO**. Aquesta extracció no integra el seu ledger, les validacions transversals ni els canvis en endpoints.

Vegeu [comparació de contracte](05-reconciliacio-contracte-api-compartida-2026-10-09.md) i [matriu de consumidors](06-matriu-consumidors-api-i-regressions-2026-10-09.md).
