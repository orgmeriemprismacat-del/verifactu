# FAC044 · Reassignació fiscal lliure i compensacions històriques

27/12/2026. Base `b153d32e022ec88040e353be80874bad505548c5`. [Decisió](../../../../00-control/01-governanca/DEC-INTRA-FAC044-FISCAL-HANDOFF-COMPENSACIO-2026-12-27-01.md).

## Evidència
- PHP WASM/SQLite: fiscal handoff (23 assercions) i compensació fiscal històrica (16 assercions), PASS. Contractes de cèntims i titular, signatura/estructura, partició única versus ambigua, claims SQL i rollback. No és una prova de l'emissió ni del writer complet amb BD real.
- Regressions: student-wallet-direct-transfer-sqlite (199), student-wallet-case-sqlite (10), student-wallet-summary-no-db (43), manual-historical-consumption-graph-no-db, manual-historical-external-transfer-sqlite, fac044-historical-credit-chain-sqlite, fac044-course-change-multi-fiscal-handoff-no-db, fac044-course-change-fiscal-producer-no-db i fac044-custody-prior-multi-scope-no-db PASS.
- PHP lint dels fitxers modificats, node --check, contracte de seguretat (94) i contracte de free-transfer PASS. També V12 HTML, context, invoice-route, shell, paritat estàtica, wallet, retirada, races i lectura aïllada PASS. Fixture de navegador omitida; les suites REGAL i invitació PAY no completades per dependències absents del checkout parcial local.
- Manifest PAY: dues classes noves incloses; no flags, ni configuracions privades, ni migracions modificades.

## Encara NV
MySQL real i locks simultanis; emissió fiscal amb propietari UC074/005 i F1; consentiment i aprovisionament del signant privat; HTTP Intranet/PAY, SIF/WEB i desplegament DEV. No s'ha escrit en cap entorn real. Casos sense atribució única acreditable es mantenen en REVIEW. No es declara paritat V12 ni GO operatiu.
