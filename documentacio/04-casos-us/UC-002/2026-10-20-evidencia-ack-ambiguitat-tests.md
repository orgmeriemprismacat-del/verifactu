# UC-002 — Revalidació de les regressions ACK i resultat ambigu (20/10/2026)

**Font:** PR #903, base `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`, HEAD funcional contrastat `8eae114a166a5d624adf134bf346dec597aae069`. Sense nou contracte fiscal.

## Defectes de les proves (no del writer)

1. `uc002-ambiguous-payment-ui.test.cjs` cercava el guard antic `sifUc002RequiresReconciliation(response, 200)` al callback `.done`. El codi nou exigeix `!sifUc002HasConfirmedPaymentAck(response)` abans de considerar un cobrament confirmat. La prova ara comprova aquest guard estricte i que la UI bloqueja el formulari en una resposta sense ACK.
2. `uc002-confirmed-browser-ack.test.cjs` construïa erròniament la fixture `mere ok=true` amb `{...acknowledged, ok: true}`, que heretava `command_confirmed`, `recovery_required=false`, UUID_PAYMENT vàlid i `idempotency_reused` booleà. Ara aquesta fixture és únicament `{ok:true}` i, com correspon, **no** acredita cobrament.

Aquests dos falsos FAIL provenien d'expectatives/fixtures desfasades, no de proves d'un CHARGE fallit. S'han adaptat exactament els dos tests propietaris dins de #903, sense tocar `SifPaymentCommandResult`, `PaymentService`, servidor fiscal, flags o altres PR. Històric conservat; **SUPERADA PARCIALMENT** la fotografia de tests obsolets.

## Evidència executada

Sobre fonts JS i tests amb blobs llegits directament de GitHub a `#903@7bbabedcfe384c265abf811b9d7ce6d1da430f4f`, la prova CJS versionada s'ha executat dins de V8 amb `fs/path/vm` substituïts per un host determinista que subministra la font exacta:

- `uc002-ambiguous-payment-ui.test.cjs` — **23/23 PASS**, inclosa classificació de `503` tipificat, 503 genèric ambigu i timeout.
- `uc002-confirmed-browser-ack.test.cjs` — **18/18 PASS**, inclosa la fixture aïllada `{ok:true}`, dades d'identitat i confirmació.
- `uc002-inflight-reopen.test.cjs` — **30/30 PASS**, bloqueig de comanda durant POST/ambigüitat i reobertura per factura.
- Sintaxi completa del JS de #903 a V8 — **PASS**.

**Límit:** això no equival a executar `node` natiu sobre un checkout complet, ni a E2E DOM/navegador, sessions/HMAC reals, MySQL8/dos connexions, correu, AEAT o PRE/PROD. El runner de #903 ja invoca els tres tests, però la suite agregada no està acreditada PASS en aquest HEAD. CI amb jobs `failure` sense evidència de passos tampoc es compta com PASS.

Ordres pendents per al checkout complet (sense activar endpoints):

```bash
node --check intranet/js/alumnes-pagaments.js
node intranet/tests/uc002-ambiguous-payment-ui.test.cjs
node intranet/tests/uc002-confirmed-browser-ack.test.cjs
node intranet/tests/uc002-inflight-reopen.test.cjs
```

**No s'ha fet:** merge, desplegament, FTP, SQL/DDL, flags, SMTP, Redsys o CHARGE. Les barreres 503/410 continuen vigents. UC-002 global: PARCIAL / NO-GO.
