# UC-002 — Validació anticipada de les metadades del rebut manual

**Tall:** 21/10/2026. **Propietària:** PR #903, mateixa branca de treball. `main` revisat a `c9b69d6da6f746131402725da030fc81cc83a681`. Decisions vigents: registre, protocol, DEC-FRAC i DEC-UC088. No es modifica fiscalitat, identitat del pagador ni contractes de l'AEAT.

## Defecte reproduït

`intranet/Uc002PaymentInputFields::extract()` comprovava que les metadades opcionals de cobrament fossin cadenes, però no verificava longitud ni codificació UTF-8 ni caràcters de control. Una petició JSON de la intranet podia construir una ordre per al SIF amb referència, banc o correlació de més de **120 caràcters Unicode**, tot i que el SIF ja limita `reference`, `bank` i `correlation_id` a aquesta longitud en el seu validador/evidència d'auditoria. La pantalla canònica limita `notes` a 500 caràcters; un client podia ignorar el `maxlength`.

El perill era produir errors de validació tardans, després de la preparació de la comanda, o metadades que no corresponien al contracte existent. No es diu que hi hagi hagut cobraments afectats.

## Implementació publicada a #903

A `Uc002PaymentInputFields::extract()` es conserva l'absència de camps opcionals, el trim i el rebuig 422 de tipus no textual. Abans de retornar cada camp no buit:
- `reference`, `bank`, `correlation_id`: màxim **120 punts de codi UTF-8**; es rebutgen controls ASCII interns (NUL, CR, LF, TAB i DEL).
- `notes`: màxim **500 punts de codi UTF-8**, amb salts de línia interns permesos, com en un camp descriptiu.
- UTF-8 invàlid es rebutja amb codi 422. No es limita amb bytes `strlen` per evitar truncar accents vàlids.

No s'introdueix cap autoritat fiscal nova. El SIF continua validant sota el seu propi contracte i la petició encara queda subjecta a ACL, CSRF, idempotència i els guards fiscals de la ruta.

**Blobs exactes:**
- Codi `intranet/Uc002PaymentInputFields.php@257777a247cb44ccf2cad9b17b422ab62ecdc6c7`.
- Test de la suite canònica ampliat `intranet/tests/uc002-input-fields-test.php@6319439a7986469718b99490420b74f7184f464b`. Inclou els camps i casos Unicode, sobrelímit, UTF-8 invàlid i control intern. El runner existent ja el convoca.

## RED/GREEN PHP real amb el codi original i el nou

La classe PHP s'ha reconstruït localment **byte-idèntica** als blobs GitHub, verificada amb `git hash-object`. PHP CLI 8.4.24, sense MySQL, sessió, diners ni comunicació HTTP:

| Fase | Blob classe | Resultat de 18 casos |
| --- | --- | --- |
| RED (abans) | `5cb8618a861eebd4a746d93ef8646b045797c126` | **7 PASS / 11 FAIL** |
| GREEN (després) | `257777a247cb44ccf2cad9b17b422ab62ecdc6c7` | **18 PASS / 0 FAIL** |

La sintaxi PHP del fitxer nou: **PASS**. Els 18 casos cobreixen els quatre límits Unicode, els quatre sobrelímits, quatre seqüències UTF-8 malformades, tres famílies de controls interns, notes multilínia, normalització i tipus no textual.

[Evidència RED/GREEN](../../05-proves-i-evidencies/UC-002/2026-10-21-metadata-pre-dispatch-redgreen.log).

**Límit honest:** aquesta és una prova enfocada en la classe real; el test canònic ampliat no s'ha executat íntegrament amb `SifPaymentWorkspace.php` de la branca. Tampoc s'han executat el runner complet, PHP amb totes les extensions, MySQL8, transport HTTP/HMAC/CSRF/sessió, navegador, concurrència, SMTP, AEAT ni entorns DEV/PRE/PROD.

## Estat i dependències externes

**SUPERADA PARCIALMENT:** falta de límit i validació Unicode en metadades opcionals del rebut UC-002. `original/` i `codi-drive/` continuen immutables; no s'ha substituït el validador SIF global. Els endpoints preparats mantenen 503 i els GET retirats 410.

**UC-002 global PARCIAL/NO-GO**: #929 primera F1 manual i font bancària independent; #1167/#1130 modal/notes; #969/#946 notificació/journal, comprovacions de receptor únic DEC-UC088 i acceptació E2E. Cap merge, SQL/DDL, flags, FTP, factura, pagament, SMTP o deploy.
