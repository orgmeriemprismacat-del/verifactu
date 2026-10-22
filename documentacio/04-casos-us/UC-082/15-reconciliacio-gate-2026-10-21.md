# UC-082 — Gate econòmic revalidat a la base actual (21/10/2026)

Main `ab6bed85cbab626661c80c9c4a422af69f9535a3`; antic HEAD #1027 `7594b43fbecbfefddcb045d88e5da3ceceef4c1b`, conservat a `archive/uc082-1027-before-main-reconcile-20261021-7594b43f`. Els 17 blobs originals es conserven sobre l'arbre íntegre de main, sense solapament amb els 6 paths canviats des de `bf492db536817dd200d075a8308df656cd75fb84`. `registre-decisions.md` manté el text preexistent de main i la DEC-UC082 ratificada; no es modifica la decisió aprovada. PR encara DRAFT, cap merge a main.

`LegacyReconciliationEconomicCoverageGate` es manté consultiu i comprova posterioritat de `read_finished_at` respecte dels previews econòmics. El productor/replay de lots és de #992; lector/verificador de #918, identitat offline de #926, release PAY de #976. No s'ha copiat cap implementació aliena.

PASS: comparació Git refs, absència de solapaments i conservació de blobs. NO EXECUTAT: integració real de dependències, tests PHP/E2E, MySQL, CI funcional, configuració DEV/PRE, flags i desplegament. NO-GO de conciliació global.
