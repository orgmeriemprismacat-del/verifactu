# UC-082 — Reconciliació #992 sobre main (22/10/2026)

**main revisat:** `0f26c771c20e01863a66637d59e715ebeece1566`; propietari anterior `1079d9a3b499f1d7a7dd43310bcfc7018ef893e2`, arxivat a `archive/uc082-992-before-20261022-reconcile-1079d9a3`. PR #992: 49 fitxers de canvi, amb els mateixos blobs Git traslladats sobre l'arbre actual de main. Els 59 fitxers actualitzats a main des de la base de #992 no solapen cap d'aquests paths.

Es mantenen les correccions de `UC082_RECHECK` i `UC082_ECONOMIC_REVIEW` (hashes, duplicats i reason), i la vinculació de `reconciliation_run.INPUT_HASH` a l'historial econòmic. Codi i regressions dels dossiers 13, 16 i 18, sense reescriure ni duplicar el lector UC-053 (#918), el gate (#1027), RunIdentity (#926) o el manifest de #976.

La branca de composició no fusionada `audit/uc082-composed-offline-20261022@47cbdb13bc55de5c1ee1088ab85ca0f48d15f169` inclou aquests blobs congelats juntament amb les dependències, amb runner `sif/tests/run-uc082-composed-offline.sh`. Verificació Git de la composició: PASS (119 paths, 0 absències en els components crítics), runner **NO EXECUTAT**. PHP/MySQL/E2E real i CI que executi passos continuen pendents; els últims jobs CI consultats tenien steps=0.

Cap merge a main, deploy, FTP, flags ni DDL. La correcció en branca és independent de la validació en entorn; UC-082 global NO-GO.
