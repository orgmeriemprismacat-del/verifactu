# UC-112/45 · Identificadors decimals exactes: evitar alias per saturació d'enters PHP

**Data:** 17/10/2026. **Estat:** correcció CURS **IMPLEMENTADA EN BRANCA #1096**, NO integrada a `main`; prova de mètodes PHP exactes executada; suites completes de les versions actualitzades i E2E NO EXECUTADES. Sense merge, DDL, dades, flags, FTP ni desplegament.

> **REVALIDACIÓ DE MAIN DURANT L'AUDITORIA:** `main@999286dba23351ee60692858e8bd337fc643520b`, +219 commits i 277 rutes respecte de `8b7efc6d...`. Les 15 rutes modificades per #1096 no se solapen amb aquesta diferència, però sí que han canviat dependències de preu, inscripció, UC-020c/UC-116 i el manifest PAY. `sif/config/pay-domain-deployment.json@63ceaac7b7af98a474d58a39c9fb898f425a3ed4` declara ara **956 SIF, 124 WEB i 673 runtime WEB**, incloses ambdues classes CURS. **No** s'ha restablert el manifest antic del tall 908/124/653 ni s'ha fet rebase, merge o package físic. Aquest contrast d'arbre és estàtic, no certificació d'entorn.
>
## SHA i perímetre

- **main rellegit:** `2257d198e81bf408697a80a2d7fa8530ca269153`. El corpus d'UC-112/42 confirma la consolidació bancària de #1077; #1096 no reescriu ni repeteix aquest codi.
- **Norma de governança:** `AGENTS.md`, registre de decisions, protocol obligatori `DEC-GOV-2026-10-11-01`, `DEC-UC112-RENEWAL-2026-10-16-01` i decisions de fraccionament (11/10). No es canvia una decisió de negoci, només la verificació estricta de la identitat ja exigida.
- **Codi CURS propietari del canvi:** `sif/src/Service/CourseIntentSnapshotValidator.php@66e7fb1eaf7c8b6459ddcb03411445dc548b897e`; `sif/src/Service/CoursePaymentCommercialStager.php@e05faaa1431b60ceb402ea2b90b9c4f99b11b345`. Són deltes de #1096, no presents a main.
- **Proves versionades, ara ampliades:** `sif/tests/run-uc112-course-frozen-nondiscount-no-db.php@c23a07dff0b32f9732465bdf5271d68389cb8d13` (**49 exemples** + 10.100 cèntims); `sif/tests/run-uc112-course-staging-balance-no-db.php@7f2a141792bb5937a635747a52e8850faad838a0` (**30 exemples** + 10.100 cèntims). Els scripts comproven la classe de producció real i errors abans de SQL però **encara NO s'han executat completament en aquests blobs actuals**.
- `sif/tests/uc112-pre-tpv-frozen-snapshot-contract.cjs@712dbc28ff40c493e50733f16e233d7e3670df98`: gate estàtic ampliat i **6 fixtures preparades, no executades en aquest blob**.
- `sif/tests/run-uc112-selective-offline.php@be31f54515192e86c757de33f101127cde7fc5dd`: 32 subprocessos preparats, no executats íntegrament.

## Defecte reproduït i correcció

PHP 8.4.24 converteix dues cadenes diferents, `9223372036854775808` i `9223372036854775809`, al mateix enter `9223372036854775807` (`PHP_INT_MAX`). El `positiveInt()` anterior feia `(int) $normalized` **abans de rebutjar sobrepassaments**. En snapshots amb `ID`/`id`, `IDPAG`/`idpag` i `payment.IDPAG/idpag`, dues identitats no equivalents podien igualar-se accidentalment. També `true` podia esdevenir `1` i `42.0` esdevenir `42`.

Els dos mètodes CURS ara **només admeten `int|string`**, comproven digits decimals sense signe, eliminen zeros inicials només per a la comparació de rang, rebutgen zero i valors superiors a `PHP_INT_MAX` **abans del cast**, i mantenen les cadenes `00042` com a ID legítim 42. `SifException::validation` (422) abans de cap ordre nova o consulta comercial incorrecta. No modifica el càlcul comercial, la fiscalitat E1, la reserva de places ni els snapshots immutables existents.

### Activitat focalitzada (contracte de validació abans de SQL)

```mermaid
flowchart TD
  A[Context i ordre CURS reconeguts] --> B{ID o IDPAG és int/string?}
  B -- No --> X[422 · Denega]
  B -- Sí --> C{Només dígits decimals?}
  C -- No --> X
  C -- Sí --> D{1 ≤ ID ≤ PHP_INT_MAX?}
  D -- No --> X
  D -- Sí --> E{Àlies i identitats congelades concorden?}
  E -- No --> Y[409 · Conflicte sense ordre]
  E -- Sí --> F{Import i saldo congelats concorden?}
  F -- No --> Y
  F -- Sí --> G[Preflight comercial existent]
  G --> H[Persistència d'operació / intenció segons canal]
  H --> I[TPV: només després dels guards restants]
```

Aquest diagrama és el **camí validat en codi**, no una prova d'execució E2E; els guards de disponibilitat UC-115 i fiscalitat de cada canal segueixen independents.

### Relació de classes (sense noves classes productives)

```mermaid
classDiagram
  class CourseIntentSnapshotValidator {
    +validate(snapshot, idpag, sourceId, expectedAmount)
    -positiveInt(value, field) int
  }
  class CoursePaymentCommercialStager {
    +stage(db, context, idpag, requestedAmount, paidBefore, contractTotal, fractional, createdBy)
    -positiveInt(value, label) int
    -assertFrozenReceiptWithinContract(requested, paid, total)
  }
  class RedsysPaymentIntentService {
    +create(db, input)
  }
  RedsysPaymentIntentService --> CourseIntentSnapshotValidator : validador de CURS
  CoursePaymentCommercialStager ..> CourseIntentSnapshotValidator : contracte d'identitat equivalent
```

No s'ha introduït una dependència runtime entre els dos serveis; la línia puntejada només descriu una regla compartida. **No** s'ha alterat el model de dades (`redsys_payment_intent`, `commercial_operation`, `commercial_operation_line`) ni els diagrames històrics generals de l'UC-112.

## Evidència de proves realment executades

- En una sandbox aïllada amb **PHP 8.4.24**, s'han extret els dos mètodes `positiveInt` publicats exactament, sense alterar bytes; fragments verificats amb **FNV-1a32 `d1ee15b9` (1083 bytes) i `a0813706` (1041 bytes)**. `php -l` del harness PASS.
- **Validador, cos del mètode: 30.014 PASS / 0 FAIL**. **Stager, cos del mètode: 30.014 PASS / 0 FAIL**, amb 10.000 IDs vàlids provats com a int, decimal i cadenes de zeros inicials (30.000) més 14 entrades malformades o massa grans cadascun. **Total 60.028 PASS**; exit 0.
- Reproducció separada del mètode genèric anterior: `'9223372036854775808'` i `'9223372036854775809'` esdevenen ambdós `PHP_INT_MAX`. Aquesta altra peça s'ha notificat al seu **propietari #852** sense implementar-la en #1096.
- **22/22 comprovacions estàtiques PASS** sobre els 7 blobs exactes de serveis/test/runner/manifest de #1096. Aquestes comprovacions són revisió de fonts, no execució PHP ni Node.
- [Evidència amb blobs, mètodes exactes, stdout SHA-256 i limitacions](../../05-proves-i-evidencies/UC-112/2026-10-17-overflow-identitat-curs-pure.json).

**NO EXECUTAT en el nou tall:** execució dels runners completes **49 + 30 exemples** sobre les dues classes; suite global 32 processos; Node actualitzat de 6 fixtures i comprovació sobre checkout complet; tests MySQL, banc, Redsys, HMAC real, worker, factura, AEAT/PDF/QR/SMTP i entorns. Els antics **41/41, 25/25 i 5/5** són PASS només dels **blobs anteriors**, conservats en UC-112/44; no es reutilitzen com a resultat del codi més recent.

> **ACTUALITZACIÓ DEL FRONT PROPIETARI #852 · 17/10/2026:** després de comunicar el defecte al propietari, la PR #852 ha publicat `RedsysPaymentIntentService.php@1d252956b00a59e2f81a67a6ca8bd25ae4737722` al head `9115e92e6ddbd519e328072afe9ead815d137ef5`. La comprovació de rang contra `PHP_INT_MAX` i el rebuig de booleans/floats estan ara **IMPLEMENTATS EN BRANCA #852**, **no a main**; per tant queda **SUPERADA EN BRANCA** l'afirmació de l'apartat següent que el propietari encara no havia corregit el parser. L'execució PHP 8.4.24 del mètode nou de l'owner (`optionalPositiveInt`, 1.021 bytes, FNV-1a32 `d41726a6`) ha donat **11/11 PASS**, sense executar `create()` ni transaccions de banc. La nova implementació genèrica exigeix representació decimal *canònica*, sense zeros inicials ni espais; els nostres validadors CURS segueixen acceptant `00042` per compatibilitat amb snapshots històrics. No es força l'equivalència de totes dues fronteres sense revisar productors i política vigent. La correcció de #852 continua pendent de reconciliació/integració autoritzada a main, sense proves bancàries reals.

## Dependència entre propietaris, sense duplicar

- `sif/src/Service/RedsysPaymentIntentService.php::optionalPositiveInt`: **main blob `9fe759bab50da2eb146896023b79256a31628f10`**, **#852 blob `59b4b040c4223ea6b3fa5470c35f7b19957380a7`**. Aquest mètode també presenta saturació; és responsabilitat de #852. Prova prescrita: els dos enters fora de rang, bool, float → 422; `00042` → 42; màxim legítim → acceptat; invocació `create` sense INSERT indegut. **Pendent de corregir pel propietari** i de reconciliar amb main. No crear un altre patch.
- #978 UC-020c i UC-020d són propietaris de l'snapshot promocional seqüencial i acumulatiu; canvis de main en `LegacyCourseSnapshotRepository`, fiscalitat/manifest i documentació **no** han de ser substituïts amb codi antic. #976 GRUP, #856 PACK/F-01, #852 F-03 i #1010 README UC-112 segueixen els seus fronts.
- UC-115 capacitat i reserva **PAUSADA**; els sis stagers revisats registren `capacity_snapshot_json = null`. La branca no inventa reserves ni activa cap control pendent de decisió.

**Estat separat:** codi CURS additiu **IMPLEMENTAT EN PR**; mètodes exactes **PROVATS OFFLINE**; suites completes del nou tall **NO EXECUTADES**; verificació de dades i entorn **PENDENT**; `main` i desplegament **INALTERATS**. UC-112 global **PARCIAL / NO-GO d'entorn**.
