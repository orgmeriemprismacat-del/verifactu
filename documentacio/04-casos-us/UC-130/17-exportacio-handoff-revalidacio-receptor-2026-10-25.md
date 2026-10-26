# UC-130 · Exportació de handoff: revalidació del receptor i de l'ACK SIF

**Data de continuació:** 25/10/2026. **Estat:** implementat en branca / proves noves publicades, **NO PROVAT com a suite GitHub/MySQL en aquest increment**. Base `main@175bb506144a2b13223f310a83e5a79e8eb4536f`, branca `feat/uc130-commercial-workbench-20261024`, PR #1315 **DRAFT**. El disseny de les decisions funcionals -01/-02/-03/-04 es conserva a PR #1301, encara fora de main; el protocol -05 de triggers/receipt fence continua **PROPOSAT/PENDENT REVISIÓ TÈCNICA**, sense activació.

## Defecte / escenari de risc

Un handoff creat amb la confirmació fiscal de receptor R1 persistia un `snapshot_json` immutable. El mètode `export()` verificava que la versió comercial fos la mateixa però **no rellegia si la confirmació fiscal SIF vigent havia canviat des de `prepare()`**, de manera que podia tornar a exposar per consum econòmic una proposta antiga amb R1 quan SIF ja acreditava R2 o una nova versió de perfil fiscal. Un `ACKNOWLEDGED` anterior podia continuar exportant-se tot i que la intenció econòmica associada hagués canviat després del reconeixement. **No consta cap cobrament ni incident productiu derivat**: és un defecte detectat per revisió estàtica de la branca.

## Correcció executable acotada

1. `CommercialPaymentSnapshot::assertFreshRecipient($frozen,$freshBindings)`: comparació exacta de `recipient_reference`, `recipient_version` i `identity_hash` per **tots** els `enrollment_ids` del snapshot. Cap selecció de receptor enviada pel navegador. Si manca una matrícula/hi ha lectura incompleta: `UC130_HANDOFF_RECEIVER_UNCONFIRMED` (503); si divergeix el receptor/perfil fiscal: `UC130_HANDOFF_RECEIVER_CHANGED` (409).
2. `CommercialPaymentHandoff::export()`: rellegeix el receptor via `CommercialPaymentSnapshot::resolveBindings` a SIF abans de retornar el payload. Si SIF no és accessible, retorna 503; ni `requestStatus` ni els replays de journal donen permís per fer un export antic. Si la fila consta `ACKNOWLEDGED`, rellegeix també la intenció SIF i recalcula el hash d'evidència abans d'exportar. ACK alterat/inaccessible: `UC130_HANDOFF_OWNER_REVIEW` (409).
3. `payment_authorized` segueix **sempre fals**. El payload comercial és una proposta congelada, no un permís bancari, ni un consentiment fiscal nou. Les UCs econòmiques propietàries han de comprovar el payload complet, estat i versió **en el seu propi límit de persistència**. Aquesta lectura immediatament anterior a export **no és un lock transaccional entre SIF, INTRANET i el consumidor**.

## Fitxers, SHA de blob i proves

| Fitxer | SHA publicat a PR #1315 | Acció |
| --- | --- | --- |
| `intranet/uc130/CommercialPaymentSnapshot.php` | `68e4653ce9c66baaed9f51db1f1fc53a6b81bbb7` | Nova revalidació pura de receptor |
| `intranet/uc130/CommercialPaymentHandoff.php` | `7f0310f5338eed5c964a7f9f4d479bf7120261e6` | Guard a `export()` i ACK actual |
| `intranet/tests/uc130_payment_snapshot_test.php` | `e7df3980773507ec70855decf885806e99bd8423` | Proves de perfil canviat, lectura incompleta i matrícula incorrecta |
| `intranet/tests/uc130_payment_handoff_mysql_test.php` | `0593d5f23418fea8f861c68f51cf9534485396ca` | Proves reals PDO candidates: canvi de domicili fiscal, SIF offline, ACK posteriorment alterat, restauració sense mutar el payload |

**Executat en aquest increment:** `php -l` i **4/4 smoke checks** sobre una reproducció temporal aïllada de la política d'igualtat de receptors (PHP local). **Aquestes quatre comprovacions NO són l'execució del fitxer del repositori ni de les suites completes**. Els SHA de blob s'han llegit després de la publicació amb el connector GitHub. No afirmar PHP lint de la classe completa, ni PASS de les noves proves PHP/MySQL, fins a executar exactament els fitxers publicats.

**Pendent d'executar en checkout complet amb MySQL local descartable:**
- `php -l intranet/uc130/CommercialPaymentSnapshot.php`
- `php -l intranet/uc130/CommercialPaymentHandoff.php`
- `php intranet/tests/uc130_payment_snapshot_test.php`
- `UC130_HANDOFF_MYSQL_TEST=1 UC130_MYSQL_HOST=uc130-test-mysql UC130_MYSQL_PASSWORD=<test-only> php intranet/tests/uc130_payment_handoff_mysql_test.php`
- Regressió HTTP/auth/CSRF i E2E owner del payload comercial; no dependre de GitHub Actions KO.

## Increment posterior — exclusió transaccional d'esborranys oberts

Una comprovació addicional ha trobat que `prepare()` refusava una proposta mentre hi hagués un esborrany comercial `DRAFT`, però `export()` només comprovava la versió comercial. Un handoff preparat quan el grup estava confirmat podia, doncs, exportar-se **després** d'haver començat una nova proposta de composició/preus, abans de publicar-la.

**Correcció al codi:**
- `CommercialPaymentHandoff::export()` ara treballa dins `CommercialRepository::transaction()` amb `group(...,true)`, `row(...,true)` i consulta `SELECT draft_id ... state='DRAFT' ... FOR UPDATE`. Rebutja amb `UC130_HANDOFF_UNCONFIRMED_DRAFT` (409) qualsevol exportació amb un esborrany obert, fins i tot si el handoff i la versió comercial antiga coincideixen. Si la versió ha canviat, continua donant `UC130_HANDOFF_STALE_VERSION` (409).
- Aquesta transacció reaprofita la política InnoDB, l'ordenació de locks i la protecció de lectura de la branca; no introdueix un writer de pagaments. La revalidació SIF de perfil/ACK de l'increment anterior continua dins del mateix límit d'export.
- S'ha ampliat `uc130_payment_handoff_mysql_test.php`: crea esborrany nou després d'un handoff QUEUED, exigeix 409 a `export()`, comprova que el journal i l'outbox continuen intactes, descarta l'esborrany i llavors verifica que el mateix payload congelat és exportable.
- **SHA del fitxer executable després de la correcció:** `fc1cc636288069c1914802d30c0af1bbe4e660dd`. **SHA del test ampliat:** `2809ca7c6b6d4441ba7cb9ed4c42658872656f3d`.

**Verificació d'aquest increment:** s'ha revisat i publicat el diff a GitHub; la prova MySQL nova **NO EXECUTADA** aquí perquè manca un checkout/fixture MySQL local disponible per aquesta sessió. El requisit de revalidació al moment de consum en el servei econòmic propietari continua: el lock de l'exportació no acompanya el payload després de finalitzar la resposta. No presentar aquesta comprovació com a atomicitat entre INTRANET i PAY/SIF.

## Dependències de tancament

- La PR econòmica propietària ha d'incorporar el contracte d'instantània comercial confirmada a la creació real de nous intents; UC-130 **no** emet un nou CHARGE, factura, enllaç PAY ni modifica `IDPAG` / `A_PAGAR` històrics.
- L'eventual activació del receipt fence -05 necessita revisió operativa, permisos i càrrega, no deriva d'aquesta correcció.
- Sense validació del hosting i de la cursa real PAY/SIF no hi ha certificació E2E ni autorització de desplegament.

**Accions expressament no executades:** merge, DDL, grants, flags, FTP, Redsys real, AEAT, SMTP o desplegament. La UC-130 global continua **INCOMPLETA / NO-GO operatiu**.
