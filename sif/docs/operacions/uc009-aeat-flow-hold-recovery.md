# UC-009 — Recuperació del bloqueig AEAT després de fallada de TiempoEsperaEnvio

Estat: **correcció proposada a PR #774, pendent de proves integrades i fusió**. Incidència: #744.

## Contracte de seguretat

La frontera de serialització AEAT grava a `aeat_worker_state.NEXT_SEND_AT` el valor `9999-12-31 23:59:59` **abans** d'enviar cap HTTP. És un HOLD operatiu, no el termini retornat per AEAT.

Després de la resposta del transport es persisteix `NEXT_SEND_AT = NOW() + max(60, flow_wait_seconds)` i només llavors queda alliberat el HOLD (s'ha de continuar respectant la data). Si la resposta remota arriba però falla la persistència del termini, no es pot reintentar cegament la factura; es conserva la resposta i la incidència `FLOW_WAIT_PERSIST_FAILED` i l'HOLD impedeix enviar les factures següents. `SerialWorker` retorna `FLOW_CONTROL_HOLD_REQUIRES_REVIEW`.

## Recuperació manual controlada (NO esborrar automàticament el HOLD)

1. Detenir les instàncies del worker AEAT. Confirmar entorn, BD, emissor i identitat de la release. No enviar manualment cap factura del lot.
2. Consultar `aeat_worker_state`, `fiscal_queue`, `aeat_submission_attempt`, les evidències originals i l'històric d'incidències. Determinar si l'última petició té resposta terminal confirmada, resultat incert o si no va iniciar HTTP. Reconciliar abans de recuperar.
3. Per a resposta **terminal coneguda**, preservar `UUID_ATTEMPT`, evidència, estat i hash. No reobrir ni repetir aquest registre per reparar el HOLD. Recuperar `flow_wait_seconds` del resultat remot persistent; si no és fiable o manca, no alliberar sense decisió operativa documentada.
4. Sota exclusió mútua (sense workers concurrents), persistir **un nou termini conservador a partir del moment de la recuperació**, no un valor retroactiu. Com a mínim `NOW() + max(60, flow_wait_seconds)` quan el valor és conegut; si hi ha ambigüitat, mantenir HOLD fins a reconciliació. Registrar evidència, operador, hora, motiu, factura, identificador d'intent i termini aplicat.
5. Reiniciar només després de verificar que `NEXT_SEND_AT` es manté en el futur i que l'ordre de `fiscal_queue` no s'ha alterat. La primera execució ha de retornar `WAIT` fins al termini. No modificar la cadena fiscal ni reenviar factures amb resposta terminal.

**No fer mai:** substituir el sentinel per `NULL` o per `NOW()` com a reparació; saltar el lock; suposar que una incidència és un bloqueig de ritme; confondre acceptació AEAT amb evidència de remesa completa.

## Evidències que cal obtenir abans de GO

- Proves unitàries que simulin ACCEPTED + 300 segons i fallada del segon UPDATE; sense HTTP quan falla l'HOLD previ.
- MySQL: dos workers i reinici, retentiva del bloqueig després del segon 61; no s'envia la factura següent fins a la data recuperada.
- Verificar que el primer registre conserva un únic intent terminal i els seus documents/evidències, sense recrear factura ni cadena.

La validació unitària sense MySQL no equival a una prova d'enviament real.
