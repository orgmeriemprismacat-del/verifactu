# UC-020b — Finalització SIF amb errors de lectura PDO qualificats (24/10/2026)

**Estat:** increment de desenvolupament a [PR #973](https://github.com/orgmeriemprismacat-del/verifactu/pull/973), no a main. Baseline consultat `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`. No altera decisions ni flux de pagament.

## Defecte i canvi

`SensitiveDiscountProjectionFinalizer::all()` verificava `execute() !== true` però convertia `fetchAll()=false` en `[]`. Això classificava una fallada de lectura SQL com si no existís el registre REVIEW, amb conflicte de negoci (409), en lloc d'indisponibilitat tècnica (503). El lector `one()` també necessitava convertir les excepcions PDO del `fetch()` en el 503 segur i genèric.

En el blob `sif/src/Service/SensitiveDiscountProjectionFinalizer.php@0dca46f7ca777ad3195a51425f775ffe69c1cf6a`, `one()` i `all()` capturen `PDOException` a `fetch/fetchAll` i llancen `SifException::unavailable`. `all()` denega també un resultat no-array, sense fer-lo passar per conjunt legítim buit. `one()` distingeix `false` d'absència de registre de qualsevol altre resultat no-array; els locks, check fiscal i els dos UPDATE CAS del finalitzador no canvien.

La prova pròpia `sif/tests/run-uc020b-projection-finalizer-fakepdo.php@941ba33484df0229e6b945bdf7596b0074369419` injecta excepcions als dos fetch i comprova resposta 503 i **cap escriptura durable**. La prova estructural `sif/tests/uc020b_finalizer_fetch_error_contract.test.cjs@873d219d355eb771d2663b77ec663e7c1c04c1eb` verifica 11 invariants.

**PASS V8 11/11** sobre fonts exactes recuperades de la branca de GitHub, amb imports Node simulats. **NO EXECUTAT nativament:** test PHP FakePDO ampliat, `php -l` dels blobs publicats, MySQL/InnoDB i dues sessions, API privada, HMAC, WEB, front i E2E. No atribuir els PASS antics de la PR a aquest HEAD.

La seqüència segueix sent: proposta i prova privada → journal `READY_FOR_WEB` → mutació WEB amb rebut immutable → comprovació de fence de tots els pagaments → finalització atòmica SIF `PRICE_PROJECTION/DONE` + `REVIEW/DONE`, sempre amb `payment_enabled=false` fins a autorització independent. `READY_FOR_WEB` no habilita pagament.

**Pendent UC-020b:** política documental tipus 5–8 i retenció, rols i grants, autoritat real del consentiment i proveïdor privat, conciliació de WEB/SIF i proves de cobrament transversals. No activar flags, aplicar DDL, FTP, merge ni desplegament.
