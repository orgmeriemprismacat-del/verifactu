# UC-002 — Acusaments SIF contradictoris exigeixen conciliació

**Data:** 20/10/2026. **Branca propietària:** PR #903. **Main revisat:** `829ac867d93b27bafeba83ed4f626545774589dc` (inclou DEC-UC088 documental). Consultats `AGENTS.md`, protocol de decisions, DEC-FRAC i documentació UC-002; no s'aprova cap regla comercial ni fiscal nova.

## Defecte corregit

El normalitzador `intranet/SifPaymentCommandResult.php::execute()` acceptava HTTP 2xx, `ok=true`, `uuid_payment` vàlid i `idempotency_reused` booleà, però **ignorava si la resposta remota aportava camps de veredicte contradictoris**: `command_confirmed=false`, `recovery_required=true` o un `mutation_performed` incompatible amb `idempotency_reused`. El normalitzador podia sobrescriure aquests indicadors amb confirmació local positiva, habilitant una rotació de `command_id` malgrat la incertesa expressa. La API SIF actual normalment no afegeix aquests camps, així que es manté retrocompatibilitat amb l'ACK minimal.

## Correcció concreta

Els tres camps de veredicte són **opcionals**. Si existeixen, han de tenir els tipus/valors següents abans d'una confirmació:
- `command_confirmed === true`
- `recovery_required === false`
- `mutation_performed === !idempotency_reused`

Qualsevol contradicció deriva a `PAYMENT_RESULT_UNCONFIRMED`, `mutation_performed=null`, `recovery_required=true`, sense relectura ni nova invocació de comanda. Una lectura post-ACK fallida continua preservant l'UUID confirmat quan el veredicte inicial era coherent. No es tracta un 4xx/5xx de dispatch com a prova de rollback. `ISSUE_AND_PAY` continua exigint UUID de factura i de pagament.

**Codi propi:** `intranet/SifPaymentCommandResult.php@54d959a3bb1ff54f6a490bae39dfb83ec01a3bae`. **Prova ampliada:** `intranet/tests/uc002-command-result-test.php@0c15fdc3743bf08d8bf3ac755565abca532478ba`. El runner `intranet/tests/run-uc002-tombstones.sh` **ja executa** la prova; no cal cap canvi al runner per aquesta correcció. Sense codi fiscal alternatiu, clients nous ni modificació de vies retirades.

## Proves executades i límits

Materialització local dels **dos fitxers exactes**, amb layout de classes i tests com al repositori; `git hash-object` local = hashes publicats a GitHub. PHP CLI 8.4.24: **2 lints PASS**, `php intranet/tests/uc002-command-result-test.php`: **31 PASS / 0 FAIL, exit 0**. Inclou les 6 noves variants negatives i 4 controls addicionals d'ACK amb bits coherents/incoherents als dos valors de replay, sense relaxar els casos antics.

[Evidència nativa](../../05-proves-i-evidencies/UC-002/2026-10-20-payment-ack-contradiction-native.log).

**NO EXECUTAT:** suite completa `run-uc002-tombstones.sh` al checkout sencer, PDO/MySQL8/concurrència, transport HTTP SIF, HMAC/CSRF real, DOM/navegador, SMTP/AEAT i DEV/PRE/PROD. Un PASS de contracte PHP no acredita que el backend actual produeixi tots aquests veredictes ni la integració del navegador.

## Procedència, altres fronts i estat

Adaptació sobre la candidata de #903; `original/` i `codi-drive/` continuen només com a fonts de contrast. **SUPERADA PARCIALMENT** la conducta permissiva de l'ACK amb camps contradictoris; no se superen els talls 503/410. #929 conserva font bancària/comptable i primera F1 MANUAL, #1167/#1130 el modal/notes, #969 notificacions CURS, #946 journal/projecció, #1016/#1180/#1185 proves complementàries. La DEC-UC088 a main exigeix un sol receptor fiscal per CHARGE i no s'ha implementat aquí un guard fiscal competidor.

**PR #903: OPEN/DRAFT · UC-002 PARCIAL/NO-GO**. Sense merge, SQL/migració, flags, FTP, pagaments, factures, SMTP ni desplegament.
