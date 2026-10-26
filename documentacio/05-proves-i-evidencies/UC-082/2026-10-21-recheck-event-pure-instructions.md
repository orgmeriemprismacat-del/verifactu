# UC-082 — Prova pura de l'event de revalidació (21/10/2026)

Runner executable `php sif/tests/run-uc082-recheck-event-pure.php`, amb 11 regressions. Reflexió PHP sobre el mètode real `LegacyReconciliationRunRepository::recheckEventMatches`, sense PDO, MySQL, configuració de servidor ni flags. Prova l'esdeveniment congelat legítim i rebutja canvis de pla, versió, UUID, reparacions i conservació de resolucions.

**Estat:** codi de prova versionat només a PR #992. Execució local del runner sobre checkout complet i CI **PENDENT**; no inferir PASS per l'existència del script. La prova no valida SQL, bloquejos InnoDB, autorització HTTP, integració de #918/#926/#1027 ni E2E. No merge, DDL, FTP ni deploy.
