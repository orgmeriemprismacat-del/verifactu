# UC-108 · Prova integrada amb cinc classes reals i sessió MySQL estricta

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-108.** L'alta gratuïta no genera factura ni cobrament; consentiment, confirmació i matrícula continuen essent estats diferenciats. Les PR de recuperació i bloqueig d'altes no es donen per integrades.
> [Contrast funcional i components al tall local](revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

Data: 10/10/2026 · Branca: `test/uc-108-strict-composition-five-real-classes-2026-10-10`.
**Estat:** 25/25 proves locals amb PHP 8.4, només `mysqli` simulada. **NO-GO** d'alta i desplegament.

## 1. Objectiu i treball reutilitzat

La PR #425 (`main@b0e78ccddde6be4e216fa4e75a60441e480bd65e`) va introduir `Uc108StrictReadSession`. La seva suite de 48 proves era aïllada; la PR #396 ja tenia 17 proves de les altres classes reals, però amb una altra doble de connexió. Aquesta prova nova tanca **l'encaix efectiu entre aquests dos paquets** sense tocar codi funcional existent.

Es carreguen des de `web/` les **cinc classes de producció candidata reals**:

| Classe | Blob SHA de `main` reproduït localment |
|---|---|
| `Uc108Validation` | `bc2498fedd8b64c8707b3333ac4c285fb61e7487` |
| `Uc108LegacyRegistrationReadModel` | `570aa3a5f606f956f6e5158a5914d1f4bc5e5a5c` |
| `Uc108EnrollmentReadCoordinator` | `541fcddf7c0d675daad3b67f2676efbdcdd38890` |
| `Uc108AtomicEnrollment` | `37bb090c854dd3427bda6579e513a9531dae5b83` |
| `Uc108StrictReadSession` | `19f9630840294f4207a86eee29c657c93c060e7e` |

**Única simulació:** `mysqli` i `mysqli_stmt` via classes PHP de test. No s'utilitzen dues sessions reals, ni esquema legacy, ni dades d'alumnes.

## 2. Test desenvolupat

`web/tests/uc108_strict_composed_transaction_test.php`, blob Git SHA `3814ce811133220f31282219b6301d828988c289`.

Executat a PHP 8.4.24: `php -l` correcte i **25/25 PASS**. La identitat Git blob d'aquest test i de les cinc classes carregades s'ha comparat amb la branca de GitHub.

Les comprovacions inclouen:

- Seqüència exacta de **3 SELECT preflight → GET_LOCK → BEGIN → 3 SELECT recheck → COMMIT → RELEASE_LOCK**, amb vuit statements creats i tancats.
- Llista exacta de consultes i els paràmetres bind del slug, ID de ruta enter, NIF normalitzat i clau opaca (sense document en text pla).
- `CANDIDATE_UNVERIFIED` només lectura: `phase=UNDER_LOCK`, `writeAllowed=false`, **sense INSERT**.
- Duplicat `INSC_CURS=1` o registre històric `INSC_CURS=0` que apareixen entre lectures; canvi de curs o revocació de ruta; duplicat ja visible al preflight sense lock.
- `GET_LOCK` amb retorn 0; `RELEASE_LOCK` amb retorn 0 després de COMMIT; `COMMIT` amb `false`, `ROLLBACK` amb `false`, error SELECT dins transacció i dos errors de neteja combinats.
- `Uc108AtomicOutcomeException` amb `COMMIT_OUTCOME_UNKNOWN`, `ROLLBACK_UNCERTAIN`, `COMMITTED_RELEASE_FAILED`, `FAILED_RELEASE_FAILED` sense donar permisos d'escriptura.
- La `allowlist` estricta de SELECT continua rebutjant una consulta inesperada després del flux normal.

El runner `web/tests/run_uc108_backend_boundary_checks.sh` incorpora el lint i l'execució d'aquesta suite. **No s'ha executat aquí tot el runner ni la CI remota sobre aquest commit.**

## 3. Diagrames DESENVOLUPAT i límits

```mermaid
sequenceDiagram
    participant C as Uc108EnrollmentReadCoordinator
    participant R as Uc108LegacyRegistrationReadModel
    participant S as Uc108StrictReadSession
    participant M as MySQL (simulada en el test)
    C->>R: inspect() preliminar
    R->>S: prepare() de 3 SELECT permeses
    S->>M: 3 SELECT / bind / fetch
    M-->>R: Tastet i cap registre
    C->>S: GET_LOCK(key)
    S->>M: GET_LOCK = 1
    C->>S: BEGIN
    C->>R: inspect() de nou
    R->>S: 3 SELECT permeses
    S->>M: 3 SELECT dins transacció
    M-->>R: Decisió de lectura
    C->>S: COMMIT + RELEASE_LOCK
    S->>M: COMMIT i RELEASE_LOCK = 1
    C-->>C: writeAllowed = false
```

La prova acredita la **compatibilitat PHP entre components**, no una garantia transaccional real. `GET_LOCK` només és cooperatiu: no impedeix que un altre writer no coordinat escrigui `inscripcions_reptes`. La lectura prèvia tampoc és transaccionalment autoritativa.

## 4. Criteris per sortir del NO-GO

1. Executar `web/tools/uc108_schema_inventory.php` sobre MySQL controlat read-only per confirmar el DDL i els índexs reals.
2. Executar el probe opt-in `web/tools/uc108_mysql_two_session_lock_probe.php` sobre dues connexions reals, conservant evidència i sense credencials.
3. Comprovar integració real amb `ConnexioBBDDSTMT::connexio`, estat `INSC_CURS`, normalització NIF/NIE, comparació de codi i writers que no comparteixen lock.
4. Preparar i provar **en una transacció MySQL de prova**, amb registre únic canònic i outbox, el futur INSERT. No inferir que `CANDIDATE_UNVERIFIED` l'autoritza.
5. Corregir handler POST, confirmació v2, mailing/baixes UC-125, SMTP i activació manual a Moodle. Cap desplegament abans del conjunt de gates.

`original/`, `codi-drive/`, `sif/`, esquemes, endpoints i fluxos d'altres casos d'ús es mantenen intactes.
