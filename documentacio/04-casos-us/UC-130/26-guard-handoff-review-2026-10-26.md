# UC-130 — Guard fail-closed de handoff econòmic en estat REVIEW

**Data:** 26/10/2026. **Base de treball:** `main@c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45` (ja conté PR #1315 i el checkout selectiu #1320). **Branca de correcció:** `fix/uc130-handoff-review-guard-20261026`. Codi inactiu, sense desplegament/DDL/grants/flags.

## Defecte delimitat

`uc130_payment_handoff.state` permet `QUEUED`, `ACKNOWLEDGED` i `REVIEW`. La versió de main comprovava la versió del grup, els esborranys, el receptor i els intents SIF, però no excloïa explícitament `REVIEW` com a origen de `prepare()`, `export()` i `verifyOwnerIntent()`. Això permetia que una nova acció tractés una fila marcada per revisió com si fos una preparació comercial reutilitzable, sempre que les altres condicions es complissin. Aquesta auditoria **no acredita que el cas hagi succeït al hosting**.

## Correcció

`CommercialPaymentHandoff::assertLiveState()` només admet `QUEUED` i `ACKNOWLEDGED`. Qualsevol estat absent/desconegut o `REVIEW` retorna `UC130_HANDOFF_IN_REVIEW` HTTP 409 **abans** de crear una nova petició, exportar-la o convertir-la en ACK. S'aplica:

- a una `prepare` nova quan el snapshot semànticament idèntic ja existeix però està en REVIEW;
- a l'exportació dins la transacció i el lock comercial existent;
- a la verificació d'un owner intent anterior a la mutació de l'outbox.

No es toca l'estat del journal ni l'auditoria, i `list/status/requestStatus` continuen operatius perquè Secretaria/Gestió puguin conciliar. La repetició **exacta** d'un requestId ja COMMITTED continua retornant el resultat històric (no és autorització de nou cobrament). No s'implementa cap `REVIEW → QUEUED` automàtic: requereix tractament explícit d'incidència, sense inventar política fiscal.

## Proves afegides i estats

- `intranet/tests/uc130_payment_handoff_mysql_test.php`: fixture de MySQL descartable posa temporalment una fila en REVIEW; `prepare` nou, `export` i `verifyOwnerIntent` han de tornar 409; `status` ha de mostrar REVIEW, `requestStatus` ha de conservar el resultat històric i no s'han de crear requests nous. Restabliment a QUEUED **només dins la fixture** per executar la regressió anterior. **No executat en aquesta sessió** (no hi ha instància `uc130-test-mysql` disponible).
- `intranet/tests/uc130_handoff_review_state_pure_test.php`: 8 comprovacions pures via reflexió del helper de producció, per estats admesos/desconeguts. **Sintaxi PHP 8.4.24 PASS**, SHA de blob local `0b1215777f304a794163e071e09aaa6700263421` igual al GitHub de la branca. **Execució de les 8 comprovacions contra la classe completa NO REALITZADA** en aquest entorn perquè no hi ha el checkout privat del repositori.
- `intranet/uc130/CommercialPaymentHandoff.php` actualitzat: blob `2f088e05040f4275a78dc162862a9759af0c6425` al primer commit d'aquesta branca; no confondre revisió de diff amb execució PHP.

## Dependències i límits de tancament

La PR #1320 està integrada i el circuit CURS preparat però inactiu; no cal fusionar #1099 ni #1319 com a prerequisite d'aquest guard. Segueixen pendents: revisió d'operador del protocol global -05 (triggers i càrrega), preparació privada DEV explícitament ajornada, regressions MySQL/HTTP sobre el nou head, les 17 proves UC107 ajornades i fiscalitat postcobrament **PENDENT VALIDACIÓ FISCAL**.

**NO** activar checkout, no fer DDL/grants, FTP ni banc/SMTP/AEAT; documentació i codi d'una PR independent, sense modificar main fins a revisió/integració selectiva.
