# UC-063 · Extensió tècnica — col·lisió DS_ORDER (2026-10-09)

**Estat:** canvi IMPLEMENTAT a branca, tests ESCRITS però NO EXECUTATS; desplegament NO VERIFICAT; **no autoritza merge funcional encara**. Aquesta extensió complementa l'auditoria documental ja fusionada via [PR #286](https://github.com/orgmeriemprismacat-del/verifactu/pull/286).

## Referència i límits

- Base: `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`.
- Branca: `audit/uc-063-race-ds-order-2026-10-09`.
- ORIGINAL: sense modificacions; PRODUCCIÓ: NO VERIFICAT; DESENVOLUPAT: només branca; FINAL: resposta segura davant duplicitat i cobertura E2E de tots els canals.
- No s'han modificat `original/`, `codi-drive/`, `web/`, `intranet*/`, migracions, callback ni worker. La frontera de cobrament segueix essent UC-003.
- Solapaments a reconciliar: #227 (repositori d'intencions i curs), #240 (endpoint genèric i grup), #211 i #267 (worker/callback).

## Troballa i correcció concreta

Al `main` de referència, `sif/src/Service/RedsysPaymentIntentService.php::create` consulta `RedsysPaymentIntentRepository::findByDsOrder` i després executa `insert`. La migració `sif/database/migrations/2026_06_19_000002_create_redsys_payment_intent.sql` imposa `UNIQUE(DS_ORDER)`, però amb dues peticions concorrents el segon INSERT pot llançar `PDOException` per `23000/1062` sense contracte idempotent.

La correcció local al servei captura **només** la clau duplicada MySQL (`SQLSTATE 23000`, error **1062**); rellegeix `DS_ORDER` amb `SELECT ... FOR UPDATE`, que és una *current read* fins i tot amb un snapshot `REPEATABLE READ` antic. Si coincideixen totes les dades semàntiques amb `sameIntent`, retorna el mateix UUID i `idempotency_reused=true`. Si difereixen, llança `SifException::conflict` (409). Si no hi ha DS_ORDER guanyador (possible col·lisió d'una altra clau), propaga l'error original. Tots els altres errors SQL es propaguen.

**No** s'ha introduït cap columna fictícia `PAYLOAD_HASH`, ni s'ha substituït el contracte per `PayloadIdempotencyValidatorInterface`: el `sameIntent` existent compara IDPAG, origen, import, terminal, titular tècnic, caducitat i snapshot canonicalitzat.

## Seqüència ACTUAL main (abans)

~~~mermaid
sequenceDiagram
    participant A as Sol·licitud A
    participant B as Sol·licitud B
    participant S as RedsysPaymentIntentService
    participant D as MySQL InnoDB
    A->>S: create(order,payload)
    S->>D: SELECT DS_ORDER (buit)
    B->>D: INSERT DS_ORDER + COMMIT
    S->>D: INSERT mateixa DS_ORDER
    D--xA: PDOException UNIQUE sense recuperació tipificada
~~~

## Seqüència FINAL candidata (branca, no desplegada)

~~~mermaid
sequenceDiagram
    participant A as Sol·licitud A (PDO A)
    participant B as Sol·licitud B (PDO B)
    participant S as RedsysPaymentIntentService
    participant R as RedsysPaymentIntentRepository
    participant D as MySQL InnoDB
    A->>S: create(order,payload)
    S->>R: findByDsOrder(order)
    R->>D: SELECT (snapshot antic)
    D-->>S: null
    B->>D: INSERT order + COMMIT
    S->>R: insert(order,payload)
    R->>D: INSERT
    D--xS: PDOException 23000/1062
    alt altra fallada SQL
        S--xA: propaga PDOException
    else clau duplicada
        S->>R: findByDsOrder(order, true)
        R->>D: SELECT FOR UPDATE
        alt ordre no trobada
            S--xA: propaga PDOException original
        else càrrega equivalent
            S-->>A: mateix UUID, idempotency_reused=true
        else càrrega diferent
            S--xA: SifException 409
        end
    end
~~~

## Acció → codi → dada → prova → evidència

| Acció | Codi | Dada i invariant | Prova afegida | Estat |
| --- | --- | --- | --- | --- |
| T04 Replay de carrera equivalent | `RedsysPaymentIntentService::create` i `::isDuplicateKeyViolation` | `UNIQUE DS_ORDER`, consulta actual; mateix UUID, fila única | `RedsysPaymentIntentTest::testConcurrentEquivalentDsOrderRecoversFromStaleRepeatableRead` | TEST ESCRIT, NO EXECUTAT |
| T05 Replay de carrera divergent | `::sameIntent` + `SifException::conflict` | mateixa DS_ORDER, terminal diferent; HTTP 409, fila immutable | `RedsysPaymentIntentTest::testConcurrentDivergentDsOrderReturnsTypedConflict` | TEST ESCRIT, NO EXECUTAT |
| Altres errors SQL | `::isDuplicateKeyViolation` | propagar errors diferents a `23000/1062` | Prova d'injecció de fallada DB pendent | PENDENT |
| Flux navegador i TPV | `course-intent.php` i adaptadors per canal | autoria i permisos, NO CHARGE abans del callback | UC63-T01, T06-T20 | PENDENT E2E |

La prova de carrera usa **dues connexions MySQL**, no mocks: A obre transacció amb `REPEATABLE READ` i fa SELECT abans que B insereixi; B confirma; A crea i comprova el tractament del duplicat. `TestDatabase::fresh/connect` exigeixen `SIF_ENV=test`, DSN local i nom `sif_test*`. Aquest test és de reproducció determinista del snapshot antiquat, no substitueix una prova de càrrega amb peticions reals.

## Gate d'acceptació

1. Executar el runner PHP en MySQL 8 de test aïllat i capturar stdout/stderr, versió, SHA, migracions i evidència T04/T05; tests **no executats** en aquesta intervenció.
2. Confirmar que `PDO::ERRMODE_EXCEPTION` opera a l'entorn (està configurat a `ConnectionFactory`), i que una col·lisió fora de DS_ORDER no es tracta com un èxit.
3. Contrastar el diff amb PR #227 i #240 rebasades, i executar regressió CURS/PACK/GRUP/REGAL/USOC i callback UC-003.
4. Revisar CI disponible i no inferir PASS a partir d'una llista de checks buida. E2E bancari, preproducció i producció segueixen **NO VERIFICATS**.
5. Sense gates superats: mantenir PR en draft; cap merge funcional ni desplegament.

**Conclusió:** correcció acotada revisable i diagrama traçable, no certificat de concurrència ni de pagaments.

## Reconciliació creuada comprovada: PR #240 i preservació PACK

**09/10/2026 — Troballa estàtica confirmada per SHA.** A `main`, `sif/public/api/redsys/intents/create.php` (blob `5cb65378b29414193b3838c38bc632db09faf798`) fa dispatch específic per `PACK` cap a `RedsysPackPaymentIntentService::create`. La versió de la PR #240 (blob `4e137b33587b6e74b5194c4d33b2b9dd0a698cd8`) fa dispatch per `GRUP` cap a `RedsysGroupPaymentIntentService`, però **ha perdut el dispatch PACK** i envia els packs al servei genèric. Això pot ometre la validació comercial de PACK si es prioritza el codi antic al conflicte.

**Acció externa registrada:** comentari a [PR #240](https://github.com/orgmeriemprismacat-del/verifactu/pull/240) amb blob SHAs i proposta de dispatch `PACK` → servei PACK; `GRUP` → servei GRUP; resta → servei genèric. El servei GRUP també té **signatures incompatibles** segons versió: `create(PDO $sifDb, PDO $legacyDb, array $input)` a main (blob `076aed24...`) versus `create(PDO $db, array $input)` a la branca #240 (blob `4ffad676...`). Cal integrar endpoint i servei del mateix model i provar ambdós canals.

**Decisió UC-063:** no tocar els fitxers d'UC-016 ni integrar #240 automàticament; aquesta PR #293 continua limitada a la recuperació de col·lisió DS_ORDER i proves pròpies. **Evidència funcional E2E:** pendent.

## Proves sense driver afegides a la mateixa branca

El complement de la PR #293 inclou **9 proves simulades** a `sif/tests/Unit/RedsysPaymentIntentRecoveryUnitTest.php` (blob actual `ca9b27db5d39808513e8a7f55c208da8093abbe2`) i un runner focalitzat `sif/tests/run-uc063-offline.php`. El doble de `PDO` només simula errors i lectures; **no certifica** la semàntica d'InnoDB, bloquejos ni concurrència amb dues connexions reals.

Cobreixen replay d'un duplicat equivalent; divergència en terminal; SQLSTATE/codi fora de `23000/1062`; duplicat d'una altra clau; divergència del snapshot; conservació d'estat de la fila existent; i hit inicial sense INSERT. La **matriu exacta de nou mètodes i l'estat d'execució** és a [03-proves-i-riscos.md](03-proves-i-riscos.md).

**Proves escrites, no executades com a suite del repositori.** El `php -l` acreditat a la intervenció anterior correspon al fitxer *antic de quatre proves*, no al nou fitxer ampliat. Executar `php -l sif/tests/Unit/RedsysPaymentIntentRecoveryUnitTest.php` i `php sif/tests/run-uc063-offline.php` sobre el checkout actual, conservar stdout/stderr i SHA. Després, amb la BD MySQL aïllada, T04/T05 i regressions de canals. Sense aquestes evidències, **no fusionar ni desplegar**.

## Evidència executada posterior — 2026-10-09

S'han executat les **9 proves unitàries simulades** sobre les versions reals de `RedsysPaymentIntentService` i `RedsysPaymentIntentRepository`, reconstruïdes amb nou fitxers locals de SHA idèntic a GitHub. **Resultat: 9 PASS, 0 FAIL; `php -l` PASS 9/9** amb PHP 8.4.24. Les afirmacions anteriors de «no executades» reflecteixen l'estat històric abans d'aquesta evidència. [Consulteu l'evidència amb SHA, comanda i sortida](05-evidencia-execucio-php-simulat-2026-10-09.md).

**Continua NO-GO:** T04/T05 amb dues connexions MySQL/InnoDB, E2E Redsys, compatibilitat entre PRs i CI segueixen pendents. El PDO simulat **no prova** transaccions reals.

## Identitat exacta en col·lació CI — nou control

La revisió del 09/10 ha trobat que `utf8mb4_unicode_ci` de la taula considera comparables alguns `DS_ORDER` amb caixa diferent. Com a conseqüència, `sameIntent` ha passat a comparar també **`(string) $existing['DS_ORDER'] === $intent['ds_order']`** per prohibir un fals replay. S'ha aplicat als dos camins de la mateixa funció: consulta inicial i `INSERT 1062` amb relectura `FOR UPDATE`.

**Cobertura afegida però pendent de validació:** 2 tests simulats nous a `RedsysPaymentIntentRecoveryUnitTest.php` (total actual 11) i 2 tests MySQL a `RedsysPaymentIntentTest.php`. El resultat antic 9/9 PASS del document 05 correspon als blobs anteriors. Vegeu [06 · col·lació, model i gates](06-collisio-ds-order-collation-2026-10-09.md). No s'ha alterat el DDL ni s'ha modificat `original/`.

## Validació de les 11 proves sobre el SHA actual — 2026-10-09

Confirmat amb PHP 8.4.24: **11 PASS, 0 FAIL** amb `php sif/tests/run-uc063-offline.php` i **9/9 lint PASS**. Tots els nou fitxers del runner local s'han contrastat exactament amb els Git blob SHA de la branca, incloent les dues regressions de caixa `DS_ORDER`. [Evidència 07 amb SHA i sortida](07-evidencia-runner-11-tests-2026-10-09.md). Els textos històrics anteriors del mateix fitxer de proves «no executades» són superats per aquesta nova evidència. **PDO simulat, no concurrència MySQL**; T04/T05 i E2E continuen pendents. **NO-GO merge.**
