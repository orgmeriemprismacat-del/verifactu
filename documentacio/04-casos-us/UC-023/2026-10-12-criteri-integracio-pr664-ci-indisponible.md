# DEC-INT-ATTR-2026-10-12 — Integració de desenvolupament PR #664 amb Actions indisponible

**Decisió de treball autoritzada per Meriem el 12/10/2026**: tractar la indisponibilitat de GitHub Actions com a incidència d'infraestructura i utilitzar els checks locals disponibles per valorar la **fusió de desenvolupament a main** de [PR #664](https://github.com/orgmeriemprismacat-del/verifactu/pull/664). Aquesta autorització **NO** aprova desplegament, fiscalitat, pagaments reals ni ometre les proves MySQL pendents.

## Evidència real abans de fusionar
- Head de codi revisat inicialment: `079e570c8b7fa75a876fe2627e354fc71cf642bd`; els canvis documentals de la decisió no han de modificar els serveis.
- Actions del head: 10 workflows reporten `failure`; comprovació de l'execució UC-006 `38182776855`, job `uc006-tests` amb `runner_id=0`, nom de runner buit i `steps=[]`. **Cap test de l'execució consultada no ha arrencat**. No interpretar `failure` com a fallada demostrada del codi ni com a PASS.
- **Alternativa local**: 5 escenaris PASS en PDO simulat de `PaymentFundAttributionIntegrityGuard` (doble lot, manca d'un cèntim, lot duplicat, inscripció incorrecta, assignació desquadrada); `php -l` PASS per `PaymentFundAttributionIntegrityGuard.php` i `GroupConfirmedReceiptFundAttributionService.php`, en PHP 8.4.
- GitHub: `mergeable=true`, sense revisions ni fils de revisió pendents. Comparació de la base de #664 amb el main consultat: els fitxers canviats posteriorment a main són de les àrees AEAT/UC-008/UC-063 i **no coincideixen** amb els 20 fitxers d'aquesta PR.
- **Límit declarat:** NO consten proves d'integració MySQL 8, dades reals, concurrència amb dues connexions, replay postcommit, devolucions/rectificatives completes, ni execució completa dels runners de la PR. La validació local disponible és parcial, no equivalent a la suite.

## Abast de l'autorització
- Es pot integrar #664 com a **codi de desenvolupament**, deixant explícits els pendents. No implica activar Redsys GRUP/PACK/manual ni considerar resoltes les regles de cobertura per fraccions.
- La decisió `DEC-FRAC-2026-10-11-01..06` no canvia. #629 s'ha portat de manera selectiva, #633 continua pendent. Si es detecta una regressió, corregir en una PR nova abans de PRE.
- **NO-GO de desplegament** fins a proveïr evidència MySQL 8 de factura→pagament→línia→inscripció→lot; pagaments compartits, canvis, baixes, devolucions, compensacions; idempotència, concurrència/rollback; i validació fiscal/PRE separada.
- Cap migració ni operació s'executa a `sif_dev`, `sif_pre` o producció per aquesta fusió.

**Estats:** DECISIÓ D'INTEGRACIÓ APROVADA · PROVES LOCALS PARCIALS · E2E PENDENT · DESPLEGAMENT NO AUTORITZAT.
