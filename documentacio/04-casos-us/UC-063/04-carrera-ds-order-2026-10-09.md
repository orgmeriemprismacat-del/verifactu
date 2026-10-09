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
