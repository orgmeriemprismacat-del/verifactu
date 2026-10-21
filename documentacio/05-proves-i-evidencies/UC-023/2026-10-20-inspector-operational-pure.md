# UC-023 — Regressió independent de la traça operacional

**Data:** 20/10/2026 · **Àmbit:** diagnòstic read-only, sense cap dada o emissor real.

## Execució PHP local real (sense repositori complet)

```text
PHP 8.4.24
php -l [mètode operacional extraït en classe de proves]    PASS
php [harness sintètic de la política operacional]          8 PASS / 0 FAIL
```

**Verificació final després del commit `57ee42afd453361eab37bf3380863cec2e2173b4`:** el fragment exacte de `hasMatchingOperationalEvent` publicat a GitHub té Git blob `9d4159490d1eb52bb9abd2d67ffc692fc724cb9a`, idèntic al fragment PHP del harness local reexecutat amb **8 PASS / 0 FAIL** i lint PASS. **SUPERADA PER aquest hash final** la traça del candidat anterior `5c3a4ea0907088695dea4c20bb60b811cad5b9a1`, que diferia només en comentaris de font. La prova comprova la regla de recorregut de totes les files del mateix UUID i detecta una contradicció després d'una fila bona. La classe canònica i el runner complets **no s'han executat sobre un checkout complet** en aquesta iteració; el resultat no acredita ni MySQL ni un flux d'emissió.

## Regressions versionades

`sif/tests/run-uc023-evidence-inspector-pure.php`: 5 escenaris nous de replay coherent, dues identitats contradictòries, estat de moviment inconsistent i altra operació econòmica independent. El nombre de casos definits és **51** en el codi de la PR, no 51 PASS executats. Un CHECK negatiu del CLI final implica REVIEW_REQUIRED i exit 1; cap backfill ni mutació.

**NO EXECUTAT:** MySQL 8, 2 sessions, CLI original+PDO, banc, HMAC, HTTP, fiscal, PDF/QR, AEAT, PRE/PROD. L'evidència històrica de 46 casos és anterior i no se suma a aquest lot. Els flags continuen OFF. Sense merge, migracions, secrets, FTP o deploy.
