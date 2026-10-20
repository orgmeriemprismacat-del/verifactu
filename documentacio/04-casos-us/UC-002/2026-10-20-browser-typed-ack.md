# UC-002 — Confirmació del cobrament al frontend només amb ACK tipificat

**Abast:** continuació selectiva de la PR [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903) sobre main `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. No canvia cap servei SIF, executor fiscal, signatura HMAC, SQL o altre front.

## Problema i contracte

La UI acceptava `response.ok === true` com a justificació per mostrar èxit, invalidar el formulari i rotar el `command_id`, sense exigir `command_confirmed=true`, `recovery_required=false`, UUID de rebut vàlid i `idempotency_reused` booleà. Un 200 parcial o una resposta inesperada no acredita el moviment confirmat.

`sifUc002HasConfirmedPaymentAck()` ara valida tots aquests camps abans de la transició d'èxit. Un 200 que no acrediti el cobrament queda bloquejat per reconciliació amb la comanda original: cap nou submit, cap UUID inventat ni reintents automàtics. Les respostes legítimes de derivació `ok=false, mutation_performed=false` es continuen mostrant sense afirmar cap cobrament. El 503 pre-dispatch i les respostes 410 antigues no canvien. El backend `SifPaymentCommandResult` ja retorna el contracte complet, també en replays.

**Canvis:** `intranet/js/alumnes-pagaments.js`; prova nova `intranet/tests/uc002-confirmed-browser-ack.test.cjs`; actualització de runner i README. No s'edita `original/` ni `codi-drive/`. **SUPERADA PARCIALMENT** la interpretació insegura de l'ACK a la UI; UC global continua PARCIAL/NO-GO, especialment #929 (fracció/emissor), #1167/#1130 (modal), #969 (notificacions) i #946 (WEB/journal).

Proves dirigides de funció pura i wiring del JS (sense navegador, sense POST ni diners):
```bash
node --check intranet/js/alumnes-pagaments.js
node intranet/tests/uc002-confirmed-browser-ack.test.cjs
```
Les proves reals HTTP/HMAC/DOM amb el 503 retirat, MySQL8, concurrència, SMTP i entorns romanen **NO EXECUTAT / AJORNAT**; no retirar 503 ni activar cap flag.
