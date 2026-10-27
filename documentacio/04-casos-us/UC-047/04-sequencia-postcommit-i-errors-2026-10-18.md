# UC-047 — Seqüència executable i límits d'errors (18/10/2026)

**Estat:** documentació revalidada sobre la candidata #946, no integrada a `main` ni provada en MySQL real. **SUPERADA PARCIALMENT:** la representació del flux sense journal/revisió de l'[UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-047-sincronitzar-estat-cap-llegat.md); es conserva per traçabilitat, no es promociona com a regla vigent.

**Regla:** DEC-UC047-STATE-2026-10-16-01. SIF és font fiscal/econòmica; la projecció WEB s'executa *després* del commit SIF, sense reemetre ni cobrar de nou. `VERSION_NO` és operatiu per UUID de factura, no una versió fiscal. Cap transacció distribuïda.

## Seqüència nominal i canvi concurrent

```mermaid
sequenceDiagram
    autonumber
    participant P as Productor / Redsys validat
    participant S as SIF / factura i pagaments
    participant R as LegacySummaryRecoveryService
    participant J as Journal + revisió SIF
    participant W as WEB InnoDB
    participant C as Lector WEB REGAL

    P->>S: Confirma emissió/cobrament (commit independent)
    S-->>P: UUID_FACTURA / UUID_PAYMENT
    P->>R: syncAfterSifSuccess(..., sifDb)
    R->>S: GET_LOCK per UUID_FACTURA
    R->>S: Valida factura, fact_rels, payment_allocation
    S-->>R: Número, estat i fonts confirmats
    R->>J: Captura revisió monotònica
    R->>J: beginAttempt: petició, ítems, ATTEMPT
    J-->>R: Journal confirmat
    R->>W: Transacció, locks, notes i estat + historial
    W-->>R: COMMIT WEB (UPDATED / ALREADY_SYNCED)
    R->>S: Postflight assertSource (factura, fonts, pagament)
    alt Font/pagament invàlid després del commit
        R->>J: REVIEW_REQUIRED + esdeveniment
        R-->>P: Error 409, sense VERIFIED
    else SIF indisponible després del commit
        R->>J: RETRY + esdeveniment
        R-->>P: Error 503, sense VERIFIED
    else Fonts vàlides
        R->>J: VERIFIED + checkpoints per font
        alt Estat econòmic ha canviat durant WEB
            R->>S: Relectura; nova revisió (fins a 3 passades)
        else Estat vigent confirmat
            R-->>P: VERIFIED + revisió aplicada
            C->>W: SELECT estat estructurat
            W-->>C: Últim estat observat
        end
    end
    R->>S: RELEASE_LOCK
```

## Recuperació sense nova operació fiscal

```mermaid
flowchart TD
    A[Operador privat o reintent existent] --> B[Consulta per projection key]
    B --> C{REVIEW_REQUIRED?}
    C -->|Sí| D[Reobertura explícita: actor i motiu]
    C -->|No| E[Recuperació idempotent]
    D --> E
    E --> F[Revalidar SIF actual i fonts]
    F --> G{Vàlid?}
    G -->|No| H[REVIEW_REQUIRED o RETRY]
    G -->|Sí| I[Revalidar WEB + historial i revisió]
    I --> J{Estat vigent i història predecessora íntegra?}
    J -->|Sí| K[ALREADY_SYNCED / VERIFIED]
    J -->|No, manca historial| H
    J -->|No, cal actualitzar| L[Projectar l'estat vigent en transacció WEB]
    L --> M[Postverificar fonts i pagament SIF]
    M -->|Vàlid| K
    M -->|No| H
    K --> N[SUPERSEDED si la petició antiga té una revisió inferior]
```

## Persistència i actors

| Component | Escriptures permeses |
| --- | --- |
| `factura`, `payment_transaction`, `payment_allocation`, `fact_rels` SIF | **Cap** des d'UC-047; únicament SELECT i relectura |
| `sif_legacy_summary_revision` | Cursor operatiu monotònic per factura; no fiscal |
| `sif_legacy_summary_projection`, `_item`, `_event` | Journal, checkpoints i esdeveniments append-only |
| `inscripcions` / `regal` WEB | Resum llegat i `FACTURA_RELACIONADA` compatible; cap saldo nou |
| `sif_legacy_summary_state`, `_history` WEB | Estat vigent i historial per UUID/font/revisió, en la mateixa transacció WEB |
| Lector `SifLegacySummaryReader` | SELECT WEB; l'estat no autoritza factura, pagament ni dret acadèmic |

No hi ha enviament propi de correu, PDF, XML o AEAT. El worker Redsys i les notificacions pertanyen als seus serveis propietaris. `codi-drive/` i `original/` són fonts de contrast, no runtime.

## Traçabilitat de regressions

| Cas | Prova candidata | Naturalesa |
| --- | --- | --- |
| Parcial→pagat→devolució i reintent antic | `run-uc047-versioned-no-db.php` | PDO simulat |
| Fila d'historial predecessor absent o revisió WEB corrupta | El mateix runner · historical chain | PDO simulat, pendent d'executar |
| Font retirada després del COMMIT WEB | `run-uc047-versioned-no-db.php` · postflight scope | PDO simulat, pendent d'executar |
| Assignació de pagament invalidada després del COMMIT WEB | El mateix runner · payment scope | PDO simulat, pendent d'executar |
| Indisponibilitat del SIF després del COMMIT WEB | El mateix runner · RETRY i recover | PDO simulat, pendent d'executar |
| Locks, FK, INNODB, commit real, MySQL/HTTP REGAL | Proves DEV/PRE amb dades sintètiques | **NO EXECUTAT** |
| Entrades de manifest SIF/WEB | `Contract/uc047-release-manifest-contract.php` | FAIL mentre #976 no integri dependències |

**NO-GO d'entorn:** autorització separada necessària per executar migracions, proves físiques i desplegament. Cap merge, migració ni flag en aquest canvi documental.
