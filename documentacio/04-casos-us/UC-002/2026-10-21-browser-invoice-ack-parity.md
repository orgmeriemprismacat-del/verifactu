# UC-002 — Confirmació d'un cobrament vinculada a la factura real

**Tall de treball:** 21/10/2026. **PR propietària:** #903 (`fix/uc002-confirmed-workspace-projection-20261015`). **Decisions:** `AGENTS.md`, registre de decisions, DEC-FRAC i DEC-UC088 vigents; no s'ha aprovat cap canvi fiscal nou. `main` consultat i la PR segueix sense promoció a main.

## Defecte i recuperació

El servidor ja havia incorporat `SifPaymentCommandResult::execute(..., $expectedInvoiceUuid)`, comparant qualsevol `uuid_factura` retornat amb la factura esperada; a `efectuarPagament.php` el contracte estava cablejat per a `registerPayment` i `APPLY_CREDIT`. En canvi, el guard del navegador `sifUc002HasConfirmedPaymentAck(response)` encara no rebia ni comprovava la factura del formulari. Un JSON aparentment vàlid amb UUID de pagament i de factura aliena podria desbloquejar la comanda del navegador si el servidor o un intermediari fallessin. El frontend no és autoritat fiscal, però tampoc no ha d'acceptar un ACK contradictori.

S'ha actualitzat el guard per exigir **`expectedInvoiceUuid` vàlid** (UUID fiscal de la finestra de cobrament). Si el SIF proporciona `uuid_factura`, ha de ser una cadena exactament igual al destí, ignorant només majúscules en l'hexadecimal. **L'absència de `uuid_factura` es manté permesa** en un `registerPayment` ordinari, ja que la versió actual de l'API pot ometre-la; l'API de crèdit sí la retorna i el wrapper PHP n'exigeix la presència. El guard conserva els altres controls: `ok=true`, `command_confirmed=true`, `recovery_required=false`, UUID_PAYMENT vàlid i `mutation_performed === !idempotency_reused`. Quan l'ACK no supera tots els controls, el formulari manté UNKNOWN i conserva `command_id` per conciliació, sense enviar cap CHARGE nou.

## Codi i proves publicades

- `intranet/js/alumnes-pagaments.js@05c4d4a17c09c925d04adff706bfbf4acec7b351`: guard `sifUc002HasConfirmedPaymentAck(response, expectedInvoiceUuid)`, cridat amb el `uuid` del formulari.
- `intranet/tests/uc002-confirmed-browser-ack.test.cjs@1487fda9bc86763332dfca5d5bad2d43eeb5d26c`: ampliat per cobrir la factura absent/incorrecta, tipus inesperat, UUID en majúscules, context esperat invàlid i compatibilitat d'ACK ordinari.
- `intranet/tests/uc002-ambiguous-payment-ui.test.cjs@9ecb8d720e0515fe1adc29a5c26fdc67879bca9b`: actualitzada l'assertion de cablejat perquè exigeixi la nova invocació amb `uuid`.
- `intranet/SifPaymentCommandResult.php@5e46769b634a3f9c478525ae0d1ac042391ed518`, controlador `efectuarPagament.php@39439e04db86a64c38bc51810c258aa8f03816ac` i test PHP existent `uc002-ack-invoice-target-test.php@ea6fd78686e976548ac787e54c677650dc4f20a2` contrastats. No s'han relaxat els 503 o els GET 410.

## Execució i abast de l'evidència

**V8 — deu fitxers JS canònics complets**: recuperats des de GitHub amb els seus SHA i avaluats sense modificar-ne les assercions, mitjançant adaptadors mínims de `fs/path/vm/assert/strict/process`. **10 suites PASS, 180 assertions PASS, 0 FAIL**. Les dues suites canviades donen 33/33 (ACK) i 33/33 (resultats incerts). Les altres vuit suites han passat 114 comprovacions. Aquest és el codi canònic executat amb un harness V8, **no** un procés Node CLI ni una prova del navegador real.

**PHP CLI 8.4.24 — 16/16 PASS**, sobre `SifPaymentCommandResult.php` byte-idèntic al blob GitHub (`git hash-object` verificat). Dos lints PHP PASS (classe i runner focal local). La prova enfocada comprova ACK amb factura absent (ordinari), factura coincident, factura diferent, replay, compensació amb UUID obligatori i paràmetres invàlids. **El test PHP canònic complet de 17 casos no s'ha executat íntegre**: l'últim cas exigeix el controlador materialitzat al mateix checkout, i s'ha revisat el seu cablejat per inspecció del blob real de GitHub.

[Evidència SHA i resultats](../../05-proves-i-evidencies/UC-002/2026-10-21-invoice-ack-browser-parity-180-v8.log). Les evidències anteriors de 171 casos UI són **superades parcialment** per aquest nou tall de 180 casos; els SHA antics es mantenen per a traçabilitat.

## Límits de tancament

**NO EXECUTAT:** runner total `bash intranet/tests/run-uc002-tombstones.sh` sobre checkout complet, `node` natiu, MySQL8 amb sessions concurrents, HTTP/HMAC/CSRF/sessió i permisos, navegador real, AEAT/SMTP, DEV/PRE/PROD. Els endpoints preparats continuen 503 i els mutadors GET retirats 410.

#929 continua propietària de la primera F1 MANUAL sense factura prèvia, amb atestació bancària independent i emissor fiscal atòmic pendents. #1167/#1130 mantenen el modal/notes, i #969/#946 les notificacions/journal. DEC-UC088 exigeix un receptor fiscal per CHARGE. Aquest front no duplica els escriptors d'aquests propietaris.

**Estat:** guard del navegador coherent amb ACK SIF IMPLEMENTAT I PROVAT AÏLLADAMENT a #903. **UC-002 global PARCIAL / NO-GO**. Sense merge a main, migració, DDL, flags, FTP, cobrament, SMTP ni desplegament.

## Revalidació final del formulari — 182 comprovacions V8

S'han afegit **dues proves al test canònic de lectura econòmica i registre**, no només al guard aïllat. Amb un acusament complet del SIF que inclou la mateixa `uuid_factura` que el formulari, el handler arriba a la confirmació tipada. Si l'acusament porta una `uuid_factura` aliena, el handler **no marca èxit, no substitueix el `command_id` original i mostra l'advertiment de conciliació**.

El blob nou de `intranet/tests/uc002-read-integrity-ui.test.cjs` és `f25dbf8bff04bcbc8e0627d1f7f0808839c91748` i aquest test ha passat **19/19** (abans 17/17). Després, reexecutades les deu suites canòniques completes de V8, **182/182 PASS i 0 FAIL**. [Log del tall de 182 casos](../../05-proves-i-evidencies/UC-002/2026-10-21-invoice-ack-workspace-182-v8.log).

**SUPERADA PARCIALMENT** l'evidència anterior de 180 proves V8. Cap canvi en l'estat de verificació d'entorn: aquestes proves encara no són Node natiu, navegador, HMAC ni MySQL. La PR continua DRAFT / NO-GO i els 503/410 es mantenen.
