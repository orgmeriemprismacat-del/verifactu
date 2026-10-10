# UC-108 — Correcció del fals positiu de la prova GET_LOCK de dues sessions

**Data:** 10/10/2026 · **Branca:** `fix/uc-108-lock-contention-false-positive-2026-10-10`.

**Estat:** correcció i regressions executades amb connexió simulada; **NO-GO per a MySQL real / alta / producció**.

## 1. Troballa funcional i tècnica

La prova opt-in `web/tools/uc108_mysql_two_session_lock_probe.php`, introduïda a #425, feia servir `catch (RuntimeException)` per considerar satisfactòria l'obtenció denegada d'un bloqueig a la segona sessió. Això era massa ampli: un error de `prepare`, `bind_param`, `execute`, `fetch`, connexió o el resultat `NULL` podien marcar el test com a **PASS fals** sense demostrar contenció.

La classe `web/Uc108StrictReadSession.php` ja diferenciava el valor escalar intern `0/1/NULL`, però **no exposava al caller un motiu tipificat** que permetés al probe reconèixer només `GET_LOCK()=0`.

## 2. Correcció implementada

Nou tipus a `web/Uc108StrictReadSession.php`:
`Uc108NamedLockAcquisitionException extends RuntimeException` amb propietat `reason`:

| Retorn observable de GET_LOCK | Resultat de l'adaptador | El probe el compta com a contenció? |
|---|---|---|
| `1` | Lock adquirit | No: el competidor no ha estat bloquejat |
| `0` (numèric o string) | `reason=CONTENDED` | **Sí, únicament aquest cas** |
| `NULL` | `reason=UNKNOWN` | **No, prova fallida** |
| Error de preparació, bind, execute, fetch o valor invàlid | Excepció de consulta | **No, prova fallida** |

La prova CLI es limita a capturar `Uc108NamedLockAcquisitionException` amb `reason === 'CONTENDED'` i deixa pujar les altres excepcions al seu resultat global de fallada. Encara exigeix ACK, entorn no productiu i dues connexions independents. No escriu dades ni consulta files d'alumnes.

## 3. Proves i evidències

`web/tests/uc108_named_lock_contention_test.php` (blob Git `18fba7b969b8d14440008ee1e0d9f86761410f8d`) conté **25 comprovacions PASS** executades localment amb PHP 8.4.24 i fake SQL. Entre d'altres:
- GET_LOCK=1 vàlid; GET_LOCK=0 tipificat, inclosa resposta string.
- GET_LOCK=NULL = UNKNOWN i mai contenció, tot tancant el statement.
- SQL `prepare`, `bind`, `execute`, `fetch` fallits o `throw` no equivalen a una contenció correcta.
- Resultat escalar inesperat rebutjat, clau i timeout parametritzats.
- Semàntica del `catch` de la prova: només 0 és acceptable, NULL i errors fan fallar la comprovació.

La suite `web/tests/run_uc108_backend_boundary_checks.sh` incorpora el nou test i el seu lint. La prova MySQL real **encara no s'ha executat** i l'entorn PHP local no disposa d'extensió `mysqli`; els resultats només acrediten lògica simulada.

## 4. Seqüència prevista

```mermaid
sequenceDiagram
    participant A as Connexió A
    participant B as Connexió B
    participant M as MySQL controlat
    A->>M: GET_LOCK(k, 0)
    M-->>A: 1
    B->>M: GET_LOCK(k, 0)
    alt Contenció verificable
        M-->>B: 0
        Note over B: CONTENDED (únic PASS esperat)
    else Error / resultat desconegut
        M-->>B: NULL / error SQL
        Note over B: UNKNOWN o excepció; FAIL
    end
    A->>M: RELEASE_LOCK(k)
    M-->>A: 1
    B->>M: GET_LOCK(k, 0)
    M-->>B: 1
```

## 5. Gates

No equival a disposar de dues sessions MySQL verificades. Cal executar el probe en una base no productiva controlada i conservar l'evidència, corroborar DDL/índexs i l'estat `INSC_CURS`, després implementar l'INSERT idempotent i l'outbox. No s'ha connectat cap handler ni canviat `original/`, `codi-drive/` o `sif/`.
