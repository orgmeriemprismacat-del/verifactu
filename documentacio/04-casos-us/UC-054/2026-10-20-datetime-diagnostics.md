# UC-054 — Validació fail-closed dels DATETIME de diagnòstic AEAT

**Data de revisió:** 20/10/2026. **Main consultat:** `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. **#1147 abans del lot:** `9c8d65b739532a0ddf256f1b3d597b11f3b9ec10`. **Codi nou (commit de la candidata):** `5a98e2644bd920b10cc6c055c579d19fafa0e6e7`. Aquesta implementació és de **lectura operativa** i continua **en branca DRAFT, no a main**.

## Defecte i justificació

`FiscalQueueMetricsRepository::snapshot()` ja validava els valors enters abans de convertir-los, però per `NEXT_RETRY_AT` i `LOCKED_AT` només exigia un `string` no buit; `oldest_actionable_at` acceptava qualsevol valor convertint-lo a cadena, i `aeat_worker_state.NEXT_SEND_AT` només es comparava amb el sentinel de HOLD. Un valor impossible (per exemple `0000-00-00 00:00:00`, 29 de febrer no de traspàs o hora 24) podia passar com a diagnòstic vàlid, o un `NEXT_SEND_AT` incorrecte podia quedar interpretat com a absència de HOLD.

MySQL defineix els tres camps de cua i `aeat_worker_state.NEXT_SEND_AT` amb semàntica de **DATETIME sense zona horària**. El sentinel `9999-12-31 23:59:59` és legítim. El diagnòstic no ha de corregir, normalitzar ni esborrar aquests valors silenciosament.

## Implementació (sense mutacions)

En `sif/src/Repository/FiscalQueueMetricsRepository.php`, el validador privat `validMysqlDateTime(mixed)` exigeix `AAAA-MM-DD HH:MM:SS` amb fracció opcional de fins a sis dígits, any dins del rang MySQL DATETIME (**1000–9999**), `checkdate` i hora/minut/segon dins dels límits. No altera el fus horari, no converteix a timestamp Unix i manté vàlid el sentinel 9999.

- `head.next_retry_at` i `head.locked_at`: si no són NULL, han de ser dates vàlides.
- `oldest_actionable_at`: NULL quan la consulta no retorna valor; sinó, cadena DATETIME vàlida.
- `aeat_worker_state.NEXT_SEND_AT`: NULL o absència de fila continuen admesos per la inicialització del worker; una fila amb valor invàlid genera excepció, i el sentinel continua produint `flow_control_hold=true`.

En cas de valor incorrecte el repositori llança `UnexpectedValueException`; el preflight CLI ja torna `ready_to_send=false` amb error redaccionat i l'API falla tancada sense retornar SQL ni secrets. **Només SELECT.** No crea una segona comprovació de dates al worker ni autoritza cap retry/SOAP.

## Proves i evidència

`sif/tests/run-uc054-metrics-fail-closed-no-db.php` amplia el doble PDO sobre el repositori real. Preserva els 18 casos anteriors i incorpora 16 casos nous sobre dates amb zero, anys de traspàs, precisió, HOLD i `oldest_actionable_at`. El workflow UC-054 ja executa aquest mateix runner; no s'ha creat un workflow competidor.

**PASS executat en aquesta passada:** 16/16 casos sobre la funció pura de validació DATETIME reproduïda amb el mateix patró PHP del canvi preparat (`php -l` PASS); **aquesta és una prova aïllada de l'algorisme**, no el runner complet sobre el blob Git.

**CODIFICAT / NO EXECUTAT en aquesta passada:** els 34 casos del runner PDO actualitzat, els 6 casos del runner `queue-head`, el runner dels contractes CLI/API, MySQL, concurrència i HTTP/AEAT. Les execucions anteriors tenen SHA propis i no es reutilitzen com a resultats d'aquest codi. [Evidència i SHA](../../05-proves-i-evidencies/UC-054/2026-10-20-datetime-diagnostics-no-db.json).

## Dependències i decisions no alterades

`SerialWorker` i `FiscalQueueProcessor::recoverStaleLocks` continuen fora del lot: el defecte de rellotge de la **recuperació real** és de UC-077/#922. El `DEAD_LETTER` fora del capçal continua subjecte a `PROP-UC054-QUEUE-HEAD-2026-10-18-01`, **PENDENT DE RATIFICACIÓ**. La intranet continua amb 503 fins al cutover propi de UC-009/#1147. Sense alteracions a `original/`, `codi-drive/`, manifest PAY, secrets ni entorns.

**Estat:** codi proposat en candidata DRAFT, cobertura PDO escrita, test aïllat de l'algorisme PASS, verificació real de BD/AEAT NO EXECUTADA; **NO-GO PRE/PROD**. Sense merge, FTP, DDL, flags ni enviaments.
