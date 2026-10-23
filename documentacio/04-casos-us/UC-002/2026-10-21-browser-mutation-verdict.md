# UC-002 — Acusament de cobrament al navegador: coincidència estricta amb el veredicte SIF

**Data:** 21/10/2026. **PR propietària:** #903 (`fix/uc002-confirmed-workspace-projection-20261015`), sense duplicar cap altre front. **Baseline revisada:** main@`c9b69d6da6f746131402725da030fc81cc83a681`, #903@`5bff6235473fb9cb0c43a58c2c09843f8c663bb8`. `AGENTS.md`, registre/protocol de decisions, DEC-FRAC i DEC-UC088 continuen essent les regles de consolidació; aquest canvi no introdueix cap decisió fiscal nova.

## Fallada reproduïda

El servidor de la mateixa branca, `SifPaymentCommandResult::execute()`, retorna un acusament normalitzat amb `command_confirmed=true`, `recovery_required=false`, un UUID de pagament vàlid, `idempotency_reused` booleà i **`mutation_performed = !idempotency_reused`**. El guard del navegador `sifUc002HasConfirmedPaymentAck()` de `intranet/js/alumnes-pagaments.js` comprovava tots aquests camps **excepte** `mutation_performed`. Això permetia donar per confirmada una resposta incompleta, contradictòria, `null` o amb una cadena en el bit de mutació; després el handler netejava el bloqueig local i rotava `command_id`, sense prova tipada d'ACK.

Aquesta validació del navegador és defensa addicional, **no** nova autoritat econòmica; el ledger i les comprovacions del SIF continuen essent la font de veritat.

## Implementació pròpia de #903

La condició final de la funció ara exigeix **`response.mutation_performed === !response.idempotency_reused`**. Això rebutja els bits absents, `null`, cadenes, números i contradiccions amb el replay. El guard continua exigint `ok=true`, `command_confirmed=true`, `recovery_required=false` i `uuid_payment` UUID vàlid. El formulari ja fa `sifUc002HoldUnknownPayment()` quan no passa el guard, preservant la clau de comanda fins a conciliació sense tornar a enviar cap CHARGE automàticament.

- Codi: `intranet/js/alumnes-pagaments.js@bf479a0a841d88f1368c23dcfa6e539b1101d0ce`.
- Test existent ampliat: `intranet/tests/uc002-confirmed-browser-ack.test.cjs@874f9d0007216261d4341c902785d9241b0b7819`. Els dos ACK vàlids inclouen `mutation_performed` tipat (nova mutació `true`, reutilització `false`) i les variants negatives no el poden ometre ni contradir.
- El runner UC-002 ja executa la prova Node existent; cap via GET, endpoint 503, flag o origen fiscal s'ha modificat.

## Prova RED/GREEN executada

**Node v22.16.0** al contenidor local amb `vm.runInNewContext()`, invocant les funcions **literalment extretes dels blobs remots** (no una reescriptura aproximada). Per comprovar la identitat exacta del text de la funció s'ha calculat FNV-1a de 32 bits tant al contingut remot com al contingut executat:

| Fase | Blob origen | FNV-1a de la funció | Resultat |
|---|---|---|---|
| RED | `acfd6f9f093e805dd9f6046bbd7ebb230757e49a` | `9a42d22b` | **2 PASS / 6 FAIL** esperats |
| GREEN | `bf479a0a841d88f1368c23dcfa6e539b1101d0ce` | `aa2e0580` | **8 PASS / 0 FAIL** |

Casos: nou CHARGE vàlid, replay vàlid, bit absent, bit null, nou CHARGE amb `false`, replay amb `true`, valor `'true'` textual i valor `1` numèric. [Evidència exacta](../../05-proves-i-evidencies/UC-002/2026-10-21-browser-mutation-verdict-redgreen.log).

**Límit honest:** el test Node canònic s'ha actualitzat a #903, però **NO s'ha executat íntegre** contra els 816+ renglons del JS de la branca; s'ha executat només la funció real extreta, exactament igual a la font GitHub segons comparació de contingut i FNV. No s'ha fet una prova DOM/navegador, HTTP signat, MySQL8, HMAC/CSRF, concurrència ni desplegament. El FNV és control d'identitat del text del fragment provat, no una signatura criptogràfica ni prova de la resta del fitxer.

## Estat i dependències

**SUPERADA PARCIALMENT** la incoherència del guard d'ACK entre navegador i servidor. El global de UC-002 continua **OPEN/DRAFT / PARCIAL / NO-GO**, pendent de #929 (F1 manual amb font bancària autoritativa), #1167/#1130 (modal/notes), #969/#946 (notificacions/projecció) i verificació DEC-UC088 per receptor fiscal únic per CHARGE. Les barreres HTTP 503/410 continuen intactes. Sense merge, SQL/DDL, flags, FTP, pagament, factura, SMTP, AEAT ni desplegament.
