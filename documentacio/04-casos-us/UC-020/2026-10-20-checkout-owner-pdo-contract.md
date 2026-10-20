# UC-020 / UC-019 — Checkout Alumne PrisMa: idempotència PDO i resultat de transacció

**Data de consolidació:** 20/10/2026. **Repositori:** `orgmeriemprismacat-del/verifactu`. **Main consultat:** `2e896a69ed75921cf65d157b1264f8590341eec5`. **Branca propietària:** [PR #1060](https://github.com/orgmeriemprismacat-del/verifactu/pull/1060), HEAD auditat abans del canvi `aaf56edbe3fdfbd68ff04ff128537de32321ca04`. **Sense merge ni activació d'entorns.**

## Propietat i codi

`PrismaStudentCourseCheckoutService.php` és una dependència UC-020/AP compartida amb UC-019 denegació USOC. El fitxer és propietat de **#1060**: s'hi afegeix una correcció selectiva directament a la mateixa PR, **no** una còpia competidora a #1162. Es conserva l'algorisme fiscal/comercial existent, les signatures públiques, el snapshot congelat, els imports i el mateix SQL de conciliació.

| Font | Blob GitHub |
| --- | --- |
| Servei de checkout, HEAD previ #1060 | `d8871388e88477fb67ade709b1cf09e71cafe353` |
| Servei de checkout amb enduriment PDO | `c7b014599d7465ffe49d60736737a1280c901029` |
| Runner nou `sif/tests/run-uc020-checkout-owner-pdo-offline.php` | `e0c9ac34946aff5c018e06161e4dd4ab1bb93050` |

## Errors identificats i resultats esperats

**A. Intencions Redsys pendents**: `assertNoUnsettledIntent` feia `prepare/execute/fetchAll` sense comprovar `false` en mode PDO silenciós; això podia confondre una consulta no executada amb absència de rebuts, permetent continuar cap a un DS_ORDER nou. Ara el resultat tècnic fals o `PDOException` és **503** sense exposar SQL; un `fetchAll=[]` correcte continua significat «sense antecedents». Les files ja existents mantenen els seus controls originals: mateixa intenció no notificada (reintent idempotent), quota anterior notificada VALIDATED amb un CHARGE confirmat, o conflicte **409**. Els recomptes de rebuts nuls/malformats/fora de rang són **503**, no zero implícit.

**B. Matrícula llegada**: els helpers `one` i `execute` exigeixen `prepare` vàlid i `execute()===true`. `fetch(false)` amb SQLSTATE `00000/02000` és fila absent legítima, mentre que SQLSTATE `null`, error o `PDOException` són **503**. No es canvia la validació comercial de l'alumne.

**C. Transacció**: `beginTransaction()===false`, `commit()===false` o error PDO no poden confirmar una intenció creada. Tres helpers privats (`beginTransactionRequired`, `commitRequired`, `rollBackRequired`) exigeixen el resultat real de PDO. Un commit incert queda com a **503 amb reconciliació obligatòria**: no s'ha de respondre `INTENT_CREATED` ni crear un segon intent a cegues. La ruta de captura de fallades del servei conserva el rollback quan la transacció continua oberta; si el rollback falla, també és indisponibilitat 503. **No es garanteix amb aquests tests el resultat físic d'un commit ambigu**; cal inspecció del journal/intent abans de reintentar.

## Prova executable i precisió de l'evidència

`php sif/tests/run-uc020-checkout-owner-pdo-offline.php` executa per `ReflectionMethod` els sis mètodes privats de producció amb dobles PDO/PDOStatement sense inicialitzar dependències externes de checkout. Cobreix errors `prepare/execute/fetch/fetchAll`, modes excepcional i silenciós, SQLSTATE, recomptes de rebuts, intencions prèvies i resultats `begin/commit/rollback`. El test conserva `FOR UPDATE`, paràmetre d'inscripció i les transicions de reintent.

**Evidència local real:** PHP 8.4.24, **47/47 PASS / 0 FAIL**, exit 0, amb les sis implementacions de mètode extretes sense modificar del blob `c7b014...` dins una classe mínima per aïllar les dependències. S'han comprovat els extractes byte a byte per longitud i checksum determinista: bloc `assertNoUnsettledIntent` 3123 bytes, `83f6f149`; bloc de transaccions/helpers 2755 bytes, `e51f82dd`. `php -l` de la classe mínima i el runner PASS. **NO s'ha executat localment un checkout complet ni el lint de les 769 línies del fitxer sencer**: el workflow nou executa el runner contra el fitxer complet de la PR quan GitHub Actions tingui passos funcionals. No traslladar un PASS de l'extracte a tot el servei, MySQL o CI. Cap secret, DB real, xarxa, Redsys o SOAP.

## Dependències i gates

- [#1162](https://github.com/orgmeriemprismacat-del/verifactu/pull/1162) endureix els repositoris AP, mutex de matrícula, guards de pagador, revocacions i saldo, amb proves parcials locals; **també DRAFT, no integrada**.
- [#1143](https://github.com/orgmeriemprismacat-del/verifactu/pull/1143) aporta cobertura fiscal `InvoiceBeforePaymentCoverageRepository` sota el seu propietari; `main` encara té `fetchAll=false` fail-open.
- [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) és propietària del repositori i servei Redsys compartit, encara en integració.
- #1156/#963 són responsables del WEB/AP i preview; #1052 del PriceGuard i la denegació; #973 del dret documental sensible i les decisions fiscals no tancades.

**NO EXECUTAT / ajornat:** transaccions reals MySQL, dues connexions, Redsys sandbox/replay, WEB↔PAY HTTP/HMAC/CSRF, SMTP, PDF/QR/AEAT, E2E DEV/PRE/PROD, DDL, GRANTs i desplegament. **UC-020 global PARCIAL / NO-GO**. No merge, no activar flags ni enviar dades reals.