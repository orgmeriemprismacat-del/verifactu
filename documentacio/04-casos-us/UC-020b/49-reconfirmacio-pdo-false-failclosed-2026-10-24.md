# UC-020b — lectura i CAS de reconfirmació amb PDO fail-closed (24/10/2026)

**Canvi executable en PR #973, no a `main`.** Baseline consultat `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`; propietari `audit/uc020b-sensitive-invoice-projection-20261016`. La política documental sensible, els permisos i els flags continuen pendents d'aprovació/activació, i no són alterats aquí.

## Defecte de codi

A `SensitiveDiscountProjectionReconfirmation::acknowledge()`, en un PDO amb retorns silenciosos, l'UPDATE CAS de `discount_evidence_work` podia retornar `false` i l'única comprovació de `rowCount()` el classificava erròniament com un conflicte comercial (409), no com a indisponibilitat tècnica (503). Els helpers `one()/all()` executaven SELECT sense verificar l'èxit de `execute()`; `all()` també tractava `fetchAll()=false` com un conjunt buit. Aquesta ambigüitat dificulta reconciliar un intent després d'error de BD i no s'ha de tractar com a denegació de dret ni `READY_FOR_WEB`.

## Correcció en la PR propietària

- `sif/src/Service/SensitiveDiscountProjectionReconfirmation.php@af2760b85ea53838cd3a383a074db6dcc7a110e3`: si `execute() !== true` en lector o UPDATE, retorna `SifException::unavailable` sense confirmar cap dret, amb codi 503. `fetchAll()` de tipus no-array també és fallada tècnica. Conserva l'UPDATE `WHERE REQUEST_ID + WORK_KIND + STATUS + PAYLOAD_HASH`, transacció, exactitud del consentiment per `request_id`, `rowCount()===1` i rollback.
- `sif/tests/run-uc020b-projection-reconfirmation-fakepdo.php@1694ea08322a30c96b0b803c45505d84f2ae18e4`: el fakePDO permet forçar un `execute=false` sense excepció just a l'UPDATE; afegeix prova de 503 i que `READY_FOR_WEB` no quedi persistit.
- `sif/tests/uc020b_reconfirmation_pdo_failclosed_source.test.cjs@5e7a50f42f5bc6a47ca44f8734d4d20e3e84eb86`: 9 comprovacions estructurals dels guards i fixtures de rollback.

## Proves i limits

**PASS 9/9** en V8 amb `node:fs/path/assert` simulats i els tres fitxers exactes de GitHub: prova **estàtica**, no PHP ni MySQL real. Els dos canvis PHP són **publicats i pendents d'execució nativa** (PHP lint, FakePDO complet i suite de 38 runners en checkout); els PASS històrics de #973 corresponen als seus SHA anteriors i no acrediten automàticament aquest commit.

El nou guard classifica com indisponible un retorn PDO explícitament fals, però **no prova** recuperació física d'un COMMIT incert, doble sessió, HMAC/HTTP, dades reals, pagament o factura. No habilita la reconfirmació fins que hi hagi font privada d'autoritat, catàleg aprovat i fence de cobrament per tots els canals.

**Sense merge, flags, DDL, migracions, FTP, SMTP, Redsys, dades personals reals ni desplegament.** L'estat global UC-020b continua PARCIAL / NO-GO. Aquesta correcció no modifica #963/#1156/#1162, UC019 ni la política d'UC116.
