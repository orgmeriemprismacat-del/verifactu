# UC-082 — Gate econòmic: proofs estrictament posteriors al final de les dues captures

**Data:** 20/10/2026. **Propietari:** PR #1027 (DRAFT, no fusionada). Main revisat `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. Candidat inicial de #1027 `40d5764e6910665609a4e196e9361fb377e3a1d0`.

## Regla vigent i frontera
L'inventari UC-082 V2 compleix `COMPLETED` només com a diagnòstic. Per comparar econòmicament PACK/GRUP cal que els dos `summary.source_evidence[system].read_finished_at` estiguin congelats en els bytes originals (hash de captura), siguin instants vàlids i no siguin anteriors a `captured_at`. La lectura econòmica `proof.read_started_at` ha de ser **estrictament posterior al màxim dels dos finals**. Una prova que comença mentre encara es capturen SIF o WEB no pot passar. Un run històric sense aquest marcador conserva la lectura diagnòstica, però el gate retorna `REVIEW_REQUIRED / UC082_ECONOMIC_SOURCE_FINISH_MISSING_OR_INVALID`; no s'infereixen hores noves ni es reescriu cap run.

**SUPERADA PER aquesta correcció:** la comparació anterior amb `max(captured_at)`, que no assegurava la posterioritat. Es conserva la documentació històrica a 06.

## Dependències
- PR #992: `LegacyReconciliationSnapshotCapture.php` i `LegacyReconciliationBatchPlan.php` registren i projecten `read_finished_at` en la mateixa font i el lliguen al SHA; commit de referència `408f536601ef3713d28981bf89107e33869bba73`. No s'han copiat aquí.
- #918: `PdoLegacySharedEnrollmentEconomicSource` i `LegacySharedEnrollmentEconomicVerifier` aporten lectura posterior i verificació d'atribució, sense mutacions.
- #926: `RunIdentity`; no s'ha editat. Main encara conserva els repartidors comercials per ID ASC, sense implementar un motor competidor.
- DEC-UC082-REPARTIMENT-PER-ID-2026-10-18-01 documenta la regla aprovada només en aquesta PR. No es presenta com a integrada a main.

## Proves
Regressions de dobles en `sif/tests/run-uc082-economic-scope-coverage-no-db.php`: prova encavalcada => REVIEW_REQUIRED, inici després dels dos finals => cobertura consultiva; sense marcador, marcador malformat i final abans de l'inici => REVIEW_REQUIRED. No executades encara en aquest tall si no hi ha evidència de runner.
**NO-GO global:** el resultat consultiu manté `financially_verified_globally=false`, `uc082_complete=false`, `can_resolve_economic_sentinel=false` i `proof_source_authenticated=false`. No acredita atomicitat cross-host, procedència firmada, cap conciliació fiscal ni reparació.

**NO EXECUTAT:** MySQL/InnoDB real, concurrència, dues sessions, CI del nou head, composició #992/#1027/#918/#926, HTTP, configuració/grants DEV/PRE, E2E, Redsys, AEAT, SMTP o desplegament. Cap merge, DDL, flags ni FTP.
