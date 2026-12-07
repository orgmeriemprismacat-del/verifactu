# UC-054 — Reconciliació de la candidata #1147 amb main

**Tall:** 21/10/2026 · **main** `c9b69d6da6f746131402725da030fc81cc83a681` · **#1147 abans d'aquesta nota** `32b184290b1ba6c09b5cb008f9e74aa1fa64c159` · **base** `6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6`. La PR segueix **OPEN/DRAFT, NO MERGED**.

## Conciliació per blobs, sense reinstal·lar el codi origen

S'han comparat les **120 rutes** modificades per #1147 a la base, a main i a la candidata mitjançant arbres Git complets no truncats: **71** no documentals i **49** documentals. Això evita el límit de 300 fitxers del diff de GitHub.

Entre les 71 rutes no documentals, **61** tenen el contingut de main sense modificar respecte a la base, **9** ja coincideixen byte a byte entre main i la candidata, i **una** té tres versions diferents: `sif/config/pay-domain-deployment.json`. Aquesta única diferència és una **adaptació intencionada**: el manifest #1147 conserva **totes les 964 entrades SIF de main en el mateix ordre** i només hi afegeix les classes AEAT `AeatLatestSubmissionAttemptGuard`, `AeatQueueOperationalAlerts`, `AeatReconciliationRecordGuard` i `AeatTerminalResponseConsistency`. WEB (**124**) i WEB-runtime (**676**) són llistes idèntiques a main. No s'ha substituït ni modificat el manifest.

Les **49 rutes documentals** no presenten divergència concurrent; **48** són incorporacions de la candidata. Les fonts històriques a `original` i `codi-drive` segueixen intactes.

## Verificació física del manifest

Amb els arbres Git candidats **no truncats**: **968/968 SIF**, **124/124 WEB**, **676/676 WEB-runtime**, **1.768/1.768 fitxers presents**, cap path absent, cap duplicat SIF, cap path SIF insegur, cap solapament WEB/WEB-runtime. Manifest candidat blob `79c091920828b57bf8abb20568887ca0dbd646d1`.

Aquesta comprovació **no substitueix** un build físic, el control complet de hashes d'un paquet, un merge-tree o les proves sobre l'entorn de destí.

## Proves i pendents independents

Els **112/112 casos dels cinc runners oficials offline UC-054** estan acreditats al manifest [d'execució exacta](../../05-proves-i-evidencies/UC-054/2026-10-21-execucio-real-38-metrics-policy.json). Continuen **NO EXECUTATS** els contractes restants sobre checkout complet, MySQL/concurrència/locks, HTTP/HMAC/RBAC/CSRF, AEAT TEST, SMTP, navegador/hosting i release real. GitHub Actions ha fallat abans dels passos de codi.

**Dependències:** UC-077/#922 manté la propietat de `FiscalQueueProcessor::recoverStaleLocks`; no duplicar-la. `PROP-UC054-QUEUE-HEAD-2026-10-18-01` per DEAD_LETTER posterior al capçal continua pendent de ratificació. La pàgina i el bridge de la Intranet continuen **HTTP 503**.

**Estat:** codi UC-054 desenvolupat en la candidata, no integrat a main ni validat d'entorn. **NO-GO PRE/PROD.** Sense merge, rebase, FTP, DDL, flags, SOAP ni desplegament.

[Matriu JSON de SHA, procedència i tancament físic](../../05-proves-i-evidencies/UC-054/2026-10-21-reconciliacio-tres-vies-i-closure.json).
