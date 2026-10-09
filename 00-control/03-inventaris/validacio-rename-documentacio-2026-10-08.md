# Validació d'integritat del reanomenament documental

**Comparació immutable:** arbre del commit anterior `f5d97555ad44c4cff2ab0e393422e3fdc11021a6` contra arbre del commit `3990da96f5bcb91dcb94f284a8644b8fa80bbe78`.

| Mesura | Resultat |
|---|---:|
| Fitxers a `documentacio/` abans | 583 |
| Fitxers a `documentacio-pendent-validacio/` després | 583 |
| Camins relatius absents | 0 |
| Fitxers amb SHA de blob diferent | 0 |
| Camins relatius nous en aquell canvi | 0 |

**Conclusió limitada:** en aquests dos commits el reanomenament preserva els 583 blobs examinats. No implica que els documents siguin vigents, ni que les addicions i modificacions posteriors estiguin revalidades.

**Pendents:** comprovació global d'enllaços entre documents, assets referenciats, scripts, YAML i rutes de CI; si es fan canvis posteriors, conservar-ne la traça a les auditories. Mai deduir entorn PROD a partir de `main`.
