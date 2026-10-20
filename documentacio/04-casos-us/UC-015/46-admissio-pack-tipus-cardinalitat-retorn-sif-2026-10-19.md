# UC-015 — Límits de matrícula, POST fiscal tipat i contracte exacte de resposta SIF

**Data del tall:** 19/10/2026. **Main consultat:** `2e896a69ed75921cf65d157b1264f8590341eec5`. **PR propietària d'integració:** [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099), OPEN/DRAFT, sense merge/desplegament/DDL/flags. Respecta `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`, registre canònic, protocol i `DEC-INT-PACK-GRUP-2026-10-12-01`. **SUPERADA PER aquest tall** la fotografia operativa de 681 dependències WEB-runtime i 82 PAY: la candidata ara declara 683 i 84, respectivament. Els dossiers anteriors es conserven com a històric.

## Tres defectes concrets corregits dins de la branca propietària

### 1. Lectura comercial completa i acotada: no cobrar un PACK parcial

A `web/inc/PackPaymentGate.php@e314cf2e83c66b504ab07cb0929272fcbd71c094`:

- La consulta PACK autoritativa `inscripcions JOIN curs` aplica `LIMIT 2001` com a sentinella, coherent amb el màxim de **2.000 cursos** que admet `PackEnrollmentMoneyAllocator` de #1138.
- Després de `store_result()`, valida `2 <= num_rows <= 2000` abans de llegir línies. La política pura `authorizeRows` comprova també els límits.
- Exigeix que `fetch()` acabi exactament en `null`, i que `count($rows) === num_rows`. Un `fetch() === false`, una interrupció o una família incompleta s'ha de rebutjar abans d'autoritzar l'import/crear la intenció SIF. No se'n seleccionen «els primers 2.000».
- Regressions `web/tests/uc015_pack_fraction_checkout_test.php@82edccd77e1cc98857b8a3938cb9f5b7566576d3`: 2.000 membres vàlids per 20 €, membre 2.001 rebutjat, família buida rebutjada. `web/tests/uc015_pack_bounded_scope_no_db.php@08bec56d0497efb8140ac8062466f23f0bf10ae5` exercita el lector real amb `mysqli` fictici quan s'executa amb `php -n`, incloses lectures interrompudes `false/null`. **Aquest runner que importa el gate complet encara NO S'HA EXECUTAT nativament en aquesta sessió.**

### 2. POST de confirmació PAY abans del detall de matrícules

`web/inc/PackPaymentConfirmationPost.php@853f7db488e13302d6d529c91c25794c876fb55b` és una política *pura* de transport. Amb el flag de confirmació fiscal habilitat, la pàgina `web/pagina_efectuar_pagament_grup_automatic.php@ff155d9fd60ef918dd770af8e5cc8e76a8d09670` l'executa abans de `PackPaymentGate::assertCanPrepare`: token de checkout obligatòriament string no buit i màxim 256 bytes; nonce obligatòriament string de 64 caràcters hexadecimals minúsculs. Denega arrays, floats, booleans i longituds o formats invàlids amb 409 genèric; **no** reemplaça `PackCheckoutToken::verify` ni la verificació real de CSRF, expiry, `IDPAG` o snapshot de `PackBillingConfirmation`. El SELECT inicial compartit que només classifica `G/P` ja s'ha executat: no afirmar que l'entrada sigui rebutjada abans de *tota* consulta SQL.

**PASS PHP natiu verificat:** `web/tests/uc015_pack_confirmation_post_no_db.php@8b01f260ec9568bf297b444e1e9b20d831f241`, **20/20 PASS**, sense base de dades, sessions o xarxa.

### 3. Validació del retorn HTTPS de la intenció SIF sense casts

`web/inc/PackIntentResponseGuard.php@f65c591d7c63a5c878452317f7ac3e6559ce5e15` valida abans de qualsevol formulari Redsys el resultat JSON retornat pel SIF després de la petició interna autenticada HMAC sobre HTTPS; **la resposta mateixa no porta HMAC de resposta**. Compara `uuid_intent` sintàcticament vàlid, `ds_order` canònic, `idpag` numèric tipat o cadena canònica exacta, `source_type=PACK`, `source_id`, import en EUR cèntims, moneda, terminal i `status=PENDING`. Un JSON array, booleà, float, document UUID malformat o `idpag='940junk'` no es pot normalitzar a un intent bancari legítim.

`web/pagina_efectuar_pagament_grup_automatic.php` utilitza `PackIntentResponseGuard::canonicalOrder` després de `SifPaymentIntentClient::create` i abans de preparar Redsys o crear el retorn opac del navegador. La verificació de transport, idempotència i preexistència de cobrament continua dins SIF; el guard no emet factures, CHARGE, ni ordres alternatives.

**PASS PHP natiu verificat:** `web/tests/uc015_pack_intent_echo_no_db.php@1da09ef84cf4fe97d7fb99b04737e652e36fc33b`, **74/74 PASS** amb respostes vàlides i malformades sintètiques; no és una prova d'HTTPS/HMAC real.

## Proves, manifest i gates

- **PASS EXECUTAT** sobre quatre fitxers PHP exactes de GitHub, comprovats amb `git hash-object`: 4/4 `php -l` i **94/94 assercions** (20 POST + 74 retorn) amb PHP 8.4.24.
- **PASS REVISIÓ ESTÀTICA:** 32 invariants de codi/rutes, ordre POST → gate → SIF → resposta → Redsys, SQL `LIMIT 2001`, cardinalitat completa i dependències privades, sense afirmar que s'hagi executat la suite Node original.
- **PASS INVENTARI D'ARBRE GIT:** `main@2e896a69...`, candidata examinada `0051a455bda9e0f70b2f9890b56715a97ccf09e9`, 969/969 rutes SIF, 124/124 WEB, 683/683 WEB-runtime i 84/84 PAY privades presents, **0 absents / 0 duplicats**, arbres recursius no truncats. Manifest SIF `98ce98420f731f0efadf0a096e47bc0d413fe22f`, PAY `0cf84fbb293dddacdcb8aa50c91283525277609d`.
- **NO EXECUTAT:** `php -n web/tests/uc015_pack_bounded_scope_no_db.php` carregant el gate complet, `php web/tests/uc015_pack_fraction_checkout_test.php` amb els casos 2.000/2.001, contracte Node complet, checkout HTTP complet, BD MySQL8 amb dues connexions, concurrència/idempotència de COMMIT, Redsys TEST signat, notificacions/outbox reals, PDF/QR/AEAT i E2E WEB–PAY–SIF. S'han afegit els runners corresponents a `.github/workflows/uc015-pack-verified-return.yml@e414d743721a20f0610761728e9cfcb7c98d48a1` perquè s'executin quan GitHub disposi de runner.
- **Corregit al front propietari #1006** el test de `mysqli` fictici: `class_exists('mysqli')` és cert per la definició de classe local fins i tot abans del punt del codi on apareix; s'ha substituït per `extension_loaded('mysqli')`, i el blob exacte del test s'ha promocionat a la #1099. No reactiva cap connexió real quan es fa servir `php -n`.

**Estat de desenvolupament i limitacions:** aquest lot aporta codi funcional preventiu i tests purs; no implica validació de facturació, cobrament ni dret fiscal multireceptor. `SharedReceiptWorkerBridge` continua bloquejant el cas de múltiples destinataris amb `SharedSingleRecipientWorkerBoundary`; falta l'executor N F1/1 CHARGE que ha de coordinar el front #856 amb la validació fiscal corresponent. No fusionar ni activar flags sense autorització expressa.
