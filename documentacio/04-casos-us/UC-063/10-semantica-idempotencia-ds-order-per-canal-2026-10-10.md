# UC-063 — Semàntica de DS_ORDER per canal i regressió transversal

**Data:** 10/10/2026. **Repo:** `orgmeriemprismacat-del/verifactu`. **PR candidata:** [#293](https://github.com/orgmeriemprismacat-del/verifactu/pull/293), **DRAFT / NO-GO**.

## Troballa de compatibilitat confirmada per codi i proves reals del repositori

L'idempotència no sempre es determina per la mateixa clau al primer nivell de servei. No s'ha d'aplicar la política estricta de `DS_ORDER` del servei genèric indiscriminadament als wrappers de pagament comercials.

| Àmbit | Regla documentada en codi | Font concreta | Estat |
| --- | --- | --- | --- |
| **Servei genèric SIF**, `RedsysPaymentIntentService::create` | `DS_ORDER` ja registrat: només reutilitzar si el DS_ORDER és **exactament igual** i el payload/snapshot és equivalent; si no, **409**. En cas d'INSERT duplicat `23000/1062`, fer `SELECT FOR UPDATE` per recuperar la fila vencedora | `sif/src/Service/RedsysPaymentIntentService.php` a PR #293 | **Implementat a branca; 11 tests PDO simulats PASS històrics** |
| **CURS**, `RedsysCoursePaymentIntentService::existingIntentResult` | Si existeix l'intent canònic per operació comercial i s'ha indicat un `requestedDsOrder` no buit **diferent**, rebutjar amb 409. Només PENDING, sense callback i no caducat | `sif/src/Service/RedsysCoursePaymentIntentService.php`: `hash_equals($dsOrder, $requestedDsOrder)` | **Llegit i contrastat estàticament a main / branca** |
| **PACK**, `RedsysPackPaymentIntentService::existingIntentResult` | Si l'operació comercial ja té un intent PENDING equivalent i sense callback, retornar **l'UUID i el DS_ORDER canònics originals** encara que el reintent hagi generat **un altre DS_ORDER**; no crear segon intent | `sif/src/Service/RedsysPackPaymentIntentService.php` i `sif/tests/Integration/RedsysPackPaymentIntentServiceTest.php::testRetryReusesCanonicalPackIntentEvenWhenCheckoutGeneratedAnotherOrder` | **Regla intencional acreditada pel test existent a main, test no executat aquí** |
| **GRUP** | S'ha de contrastar el servei i el dispatch efectivament integrats de PR #240; existeix risc documentat d'omissió del dispatch PACK | `sif/public/api/redsys/intents/create.php` i PR #240 | **Pendent de reconciliació** |
| **REGAL** | El servei genèric comprova snapshot/estat de pagament i DS_ORDER; el canal té altres restriccions de regal i callbacks | `RedsysPaymentIntentService::validateGiftSnapshot`, PR #211/#267 | **Pendent E2E/callback** |
| **USOC_ALUMNE** | Circuit comercial especial de CURS/USOC; no inferir paritat només de la validació genèrica | `RedsysCoursePaymentIntentService` i integració USOC | **Pendent E2E/fiscal** |

### Contrast testual explícit

`sif/tests/Integration/RedsysPackPaymentIntentServiceTest.php` defineix `testRetryReusesCanonicalPackIntentEvenWhenCheckoutGeneratedAnotherOrder` i crea:

```php
$first = $service->create($db, $this->input('910000000011'));
$second = $service->create($db, $this->input('910000000012'));

Assert::same(true, $second['idempotency_reused']);
Assert::same($first['uuid_intent'], $second['uuid_intent']);
Assert::same('910000000011', $second['ds_order']);
```

Aquest contracte **no és un defecte** que hàgim d'alterar dins de la UC-063: és una estratègia d'idempotència basada en l'operació comercial i el checkout no ha de processar el segon DS_ORDER com a nova intenció.

## Modificació acotada de la PR #293

S'ha ampliat **només** `sif/tests/run-uc063-mysql-races.php` amb una setena prova seleccionada, precisament `testRetryReusesCanonicalPackIntentEvenWhenCheckoutGeneratedAnotherOrder`, per preservar aquesta semàntica quan s'integri la correcció genèrica.

La llista ara és **6 proves dirigides de la UC-063 + 1 regressió transversal PACK**. El workflow `.github/workflows/uc063-offline-idempotency.yml` incorpora la classe de prova i el servei PACK a les rutes que disparen la CI, la sintaxi de la prova a `php -l` i actualitza el nom del job a **7 tests**. **Cap fitxer de producció de PACK no ha estat modificat.** La correcció genèrica es manté concentrada a `RedsysPaymentIntentService.php`.

### Quatre estats

- **ORIGINAL:** material legacy preservat a `original/`, sense atribuir-li la semàntica del SIF nou.
- **ACTUAL (main):** CURS i PACK tenen una política explícitament diferent, contrastada amb el test PACK; el servei genèric de `main` encara no incorpora la correcció `DS_ORDER` de la PR #293.
- **DESENVOLUPAT (PR #293):** comparació exacta genèrica, recuperació amb `FOR UPDATE`, 11 proves PDO simulades històricament PASS i runner d'integració ampliat a 7 tests.
- **FINAL candidat:** proves reals `sif_test*` MySQL 8.4 **7/7 PASS** amb la regressió PACK, més CI funcional, regressions CURS/GRUP/REGAL/USOC i integració de PR relacionades, sense confondre-les ni sobrescriure-les.

**IMPORTANT:** l'ampliació a 7 mètodes només s'ha **verificat estàticament** en aquesta continuació. No hi ha execució acreditada del nou runner amb MySQL real, i els checks de GitHub Actions continuaven fallits sense logs útils. El 11/11 PASS documentat anteriorment correspon a PDO **simulat**, no cobreix aquesta prova PACK de MySQL.

**Gate:** PR #293 continua **DRAFT / NO-GO**. No fer merge ni deploy fins a acreditació amb BD local descartable, controls de seguretat i compatibilitat intercanal.

## Validació focalitzada posterior del runner 7/7

La selecció de proves s'ha contrastat amb els mètodes públics existents: **7/7 referències verificades estàticament**. L'executor actual de set proves, `run-uc063-mysql-races.php@9a1e0c4f9c3dd39ada6fda793368dab8902ad1ff`, ha passat `php -l` i els dos controls negatius d'autorització/infraestructura (**exit 2**). El `bootstrap.php` i l'autoload han coincidit amb els seus Git blob SHA originals. Resultat i comandes exactes a la [fitxa 08](08-runner-mysql-guardat-2026-10-09.md).

**Important:** l'encapçalament «runner 7/7» es refereix a la **selecció de set proves existents**, no a set proves superades en MySQL. Els set mètodes encara **no s'han executat** contra InnoDB; no inferir PAS.
