# UC-082 — Reconciliació de #1027 amb main (21/10/2026)

**Base:** main `bf492db536817dd200d075a8308df656cd75fb84`; HEAD anterior `6e417259cf29545b4a85b528544cfddc302b6b98`, conservat a `archive/uc082-1027-before-main-reconcile-20261021-6e417259`. 16 fitxers de la PR, transportats per SHA excepte el registre de decisions (reconstruït additivament sobre main). Cap merge a main.

**Solapaments:** des de `ad46034fa540eb50013149d2db46b833623e7eac`, main ha canviat 200 fitxers; 1 solapament (registre canònic), resolt conservant totes les entrades actuals de main i `DEC-UC082-REPARTIMENT-PER-ID-2026-10-18-01` una sola vegada. Cap altra política, fiscalitat ni flags substituïts.

**Dependències:** #992 és propietària del motor de lots; la prova `run-uc082-recheck-predecessor-pure.php` és idèntica al blob de #992. #918 és propietària del lector/verificador UC-053 i #926 de RunIdentity, encara en branca. No s'integren ni dupliquen aquí.

**Codi:** `LegacyReconciliationEconomicCoverageGate::assess` requereix `read_finished_at` de les dues fonts i un preview iniciat després del màxim dels finals; un run històric sense final queda REVIEW_REQUIRED. El resultat conserva `uc082_complete=false`, `financially_verified_globally=false` i `can_resolve_economic_sentinel=false`.

**Proves:** comparació de SHA i arbre Git PASS; tests PHP i CI efectius en checkout conjunt, MySQL/InnoDB, grants, sessions, HTTP, PRE/PROD i E2E NO EXECUTATS. Sense merge, DDL, FTP, flags ni desplegament.
