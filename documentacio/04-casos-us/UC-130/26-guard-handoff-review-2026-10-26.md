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

- `intranet/tests/uc130_payment_handoff_mysql_test.php`: fixture de MySQL descartable posa temporalment una fila en REVIEW; `prepare` nou, `export` i `verifyOwnerIntent` han de tornar 409; els replays idèntics d'un `prepare` i d'un `verify` ja COMMITTED han de retornar només el journal històric i conservar la fila en REVIEW; `status` ha de mostrar REVIEW, `requestStatus` ha de conservar el resultat històric i no s'han de crear requests nous. Restabliment a QUEUED **només dins la fixture** per executar la regressió anterior. **No executat en aquesta sessió** (no hi ha instància `uc130-test-mysql` disponible).
- `intranet/tests/uc130_handoff_review_state_pure_test.php`: 8 comprovacions pures via reflexió del helper de producció, per estats admesos/desconeguts. **Sintaxi PHP 8.4.24 PASS**, SHA de blob local `0b1215777f304a794163e071e09aaa6700263421` igual al GitHub de la branca. **Execució de les 8 comprovacions contra la classe completa NO REALITZADA** en aquest entorn perquè no hi ha el checkout privat del repositori.
- `intranet/uc130/CommercialPaymentHandoff.php` actualitzat: blob `2f088e05040f4275a78dc162862a9759af0c6425` al primer commit d'aquesta branca; no confondre revisió de diff amb execució PHP.

## Dependències i límits de tancament

La PR #1320 està integrada i el circuit CURS preparat però inactiu; no cal fusionar #1099 ni #1319 com a prerequisite d'aquest guard. Segueixen pendents: revisió d'operador del protocol global -05 (triggers i càrrega), preparació privada DEV explícitament ajornada, regressions MySQL/HTTP sobre el nou head, les 17 proves UC107 ajornades i fiscalitat postcobrament **PENDENT VALIDACIÓ FISCAL**.

**NO** activar checkout, no fer DDL/grants, FTP ni banc/SMTP/AEAT; documentació i codi d'una PR independent, sense modificar main fins a revisió/integració selectiva.

## Revalidació complementària — consumidor d'intents ja creats

**Defecte de presentació després del primer guard.** El consumidor `CommercialOwnerCheckout::verifyReceipt()` rellegia només `snapshot_json,payload_hash` de l'outbox comercial, sense el seu `state`. Una consulta de l'operació econòmica prèviament `COMMITTED` podia continuar mostrant `OWNER_PREPARED` quan un operador havia posat el handoff a `REVIEW`, especialment si no hi havia launcher configurat. El launcher PAY ja revalidava l'outbox i denegava nous tokens, però l'estat exposat per Intranet no reflectia la incidència.

**Correcció acotada en aquesta mateixa PR:** ara el consumidor rellegeix `state`; qualsevol estat diferent de `QUEUED`/`ACKNOWLEDGED` manté el rebut històric i els UUID SIF consultables però retorna `state=REVIEW` i `launch_review_required=true`, sense invocar `mint()` ni publicar `launch_url`. Tant la consulta agregada `payment_checkout`, com `continuation_journal` i un replay exacte d'un `payment_consume` ja `COMMITTED` obtenen aquesta lectura reconciliada. L'entrada de journal continua `COMMITTED`; això **no** és una confirmació de pagament ni un desbloqueig. El PAY continua comprovant el mateix estat en cada ús d'un token anteriorment emès.

**Proves afegides en** `intranet/tests/uc130_owner_checkout_mysql_test.php` (fixture descartable existent, dos escenaris CURS complet i fraccionat): 
- handoff passat temporalment a `REVIEW` amb i sense launcher: cap `OWNER_PREPARED` enganyós ni `launch_url` nova, UUID originals visibles;
- consulta del request econòmic ja `COMMITTED` i replay idèntic conserven traçabilitat però retornen resultat viu `REVIEW`;
- un token PAY creat abans de marcar l'outbox `REVIEW` deixa de resoldre's (409), sense nous intents SIF.

**Estat d'evidència d'aquest increment:** codi i assertions **IMPLEMENTATS A LA BRANCA, NO EXECUTATS** en PHP/MySQL/HTTP/hosting en aquesta continuació. No traspassar els PASS locals de #1320 a aquest nou SHA. El test només canvia `REVIEW → QUEUED` dins d'esquemes sintètics descartables per neteja; el codi productiu no incorpora desmarcatge automàtic. Requereix execució `php -l` de les fonts canviades i les dues variants de la suite MySQL abans de considerar el guard completament verificat.

**Cap merge, cap DDL/grants, cap flags, cap FTP, cap intent bancari, correu ni AEAT.**
