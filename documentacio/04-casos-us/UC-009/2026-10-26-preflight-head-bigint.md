# UC-009 — Capçal de cua BIGINT exacte al resum i preflight (26/10/2026)

**Abast:** només les projeccions JSON de UC-009 que consumeix Intranet. La gestió de cues, els comptadors i la política de la UC-054 queden inalterats. Candidata PR #1297 (DRAFT, sense merge).

## Defecte

`FiscalQueueMetricsRepository::snapshot()` converteix l'ID de `fiscal_queue` a enter PHP, vàlid dins el límit BIGINT/MySQL 8. Però quan el resum o el preflight publiquen directament aquest enter com a número JSON, JavaScript pot arrodonir valors a partir de 9.007.199.254.740.993. El detall de la UC-009 ja havia estat corregit per usar strings; el resum i el preflight no.

No hi ha evidència que això s'hagi produït a l'entorn real; és un defecte de representació detectat en l'anàlisi de codi.

## Correcció acotada

La nova classe pura `sif/src/Service/AeatQueueHeadJsonProjection.php` accepta un capçal `null` o un array amb `queue_id` enter PHP positiu i retorna una còpia amb `queue_id` com a cadena decimal exacta. Rebutja valors nuls, negatius, flotants i cadenes no esperades per aquest contracte intern; els errors d'infraestructura no es converteixen silenciosament en un preflight correcte.

- `AeatOperationsReadRepository::summary()`: projecta només `queue.head.queue_id` cap a text.
- `sif/public/api/aeat/operations.php`, acció `preflight`: projecta el mateix camp abans del JSON.
- **No** modifica `FiscalQueueMetricsRepository`, `AeatQueueOperationalAlerts`, `SerialWorker`, `CLAIM_TOKEN`, els bloquejos de cadena o l'acceptació AEAT. `SENT` continua sense significar `ACCEPTED`.
- Inclou la classe al manifest PAY i el seu test pur al runner offline de UC-009, que passa de 24 a 25 ordres.

## Evidència i límits

S'han executat en PHP CLI 8.4.24 i directori temporal **10/10 casos del test pur**, amb `php -l` correcte per a classe i prova. Blobs byte-idèntics publicables: classe `be66275b3e3300f8036b96596ba2025eef740cbd`, prova `b9c93c492306d9239a84db929bdbaa5aa461f7f4`. Casos inclouen `null`, 1, `9007199254740993`, `PHP_INT_MAX`, zero, negatius, text, decimal flotant i camp absent.

**No executats encara:** els 25 controls del checkout complet, els consumidors HTTP reals, sessions/HMAC/CSRF, MySQL8/concurrència, AEAT TEST, PRE o deploy. El test pur no acredita el funcionament complet del resum/preflight. El panell Intranet i bridge segueixen HTTP 503; PROD OFF, sense DDL, SOAP ni fusió.

Seguiment: issue #1309 i E2E general #712. Cap nova decisió fiscal ni aprovació implícita de la UC-054.
