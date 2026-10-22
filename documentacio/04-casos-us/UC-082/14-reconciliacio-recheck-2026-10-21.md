# UC-082 — Reconciliació selectiva i replay d'auditoria (21/10/2026)

Main verificat `ab6bed85cbab626661c80c9c4a422af69f9535a3`, PR #992 parent anterior `3ea2a1050feb991b7fe0c8a0000deee4d315636d`, conservat a `archive/uc082-992-before-main-reconcile-20261021-3ea2a105`. Els 45 blobs de la PR s'han reposicionat sense alteració sobre main; cap solapament amb els 6 fitxers modificats a main des de `bf492db536817dd200d075a8308df656cd75fb84`. La PR segueix DRAFT; no és merge a main.

## Canvi propi d'aquest increment
`LegacyReconciliationRunRepository` valida `CHANGESET_JSON` en el replay de `UC082_RECHECK` i en la lectura de l'històric, contrastant identitats, plan_hash, versions i els booleans de NO reparació / preservació UC-053. Les regressions PDO de lot estan a `run-uc082-batch-no-db.php`. El runner pur real per reflexió és `run-uc082-recheck-event-pure.php`.

## Evidència
Prova local aïllada del mètode reproduït en PHP 8.4.24: **11 PASS / 0 FAIL**, no equivaleix a execució de la classe publicada. Proves PHP del checkout conjunt, MySQL/locks, API/CSRF, CI, DEV/PRE, enviaments, E2E i desplegament **NO EXECUTADES**. Les PR alienes #918/#926/#1027 no s'han importat ni editat; manifest PAY #976 pendent de coordinació. Sense DDL, FTP, flags, merge ni desplegament.
