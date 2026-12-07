# UC-128 — Correcció del consentiment PACK al front propietari #1006

**Data:** 28/10/2026. **Estat:** implementat en aquesta branca; revisió estàtica; regressions natives preparades i **NO EXECUTADES**. No és una certificació de main ni autoritza integració o desplegament.

## Font, problema i regla

- Front existent #1006, HEAD inicial `216f17599a2671ea12de5660270723475bafe95d`.
- Main de contrast `ebc252d5fbe687741405b14262c1feddb821b272`.
- [Incidència #1386](https://github.com/orgmeriemprismacat-del/verifactu/issues/1386): una correcció de camps fiscals/pagador o marcador malformats podia fallar abans de revocar la confirmació anterior.
- Aplicació de DEC-UC128-MINIM-2026-10-16-01 i dels límits de consentiment ja existents. Encàrrec exprés de continuar la implementació del 28/10; cap canvi de política fiscal, postal o comercial.

## Canvi i recorregut

`web/pagina_confirmar_facturacio_pack.php` classifica com a correcció la presència del marcador d'acció **o** de `billing_csrf`. Conserva l'autenticació de token/origen/abast. Passa els camps editables sense convertir arrays a text a `PackBillingConfirmation::confirm()`.

El confirmador afegeix un paràmetre opcional final `actionValid`, compatible amb els consumidors existents. Autentica sessió, token, scope i CSRF; revoca únicament el nonce d'aquell IDPAG; després comprova acció, dades fiscals i pagador. Un error autenticat no conserva el nonce anterior. CSRF fals o scope aliè no poden revocar una confirmació legítima. Només dades de tipus string i una acció vàlida poden tornar al formulari editable 422.

`begin()`, `requireConfirmed()`, límit de sessions, compatibilitat legacy, límits Unicode/XML, import, identitats i pagador separat es conserven. Cap canvi de DDL, rutes, manifest, secrets o flags. La continuació PAY només consumeix una nova confirmació vàlida.

## Regressions i evidència

S'amplia `web/tests/uc015_pack_billing_confirmation_test.php` sobre el test propietari existent: camps absents/arrays, identificació malformada, pagador invisible/malformat i acció absent/malformada; CSRF fals i scope canviat abans dels errors; revocació autenticada; conservació d'un altre IDPAG i reconfirmació vàlida. Les proves operen sobre les classes reals i dades sintètiques; el parser HTTP es tracta al runner de recuperació de #945.

- **PASS de revisió estàtica:** ordre d'autenticació, revocació i validació, signatures compatibles, preservació de mètodes no afectats. La candidata conjunta registra els blobs i recomptes exactes.
- **NO EXECUTAT / AJORNAT:** `php web/tests/uc015_pack_billing_confirmation_test.php`, lint PHP, HTTP, MySQL, E2E, Redsys, AEAT, PDF i SMTP. Es respecta [#1150](https://github.com/orgmeriemprismacat-del/verifactu/issues/1150); cap PASS natiu inferit de les fonts.

## Consolidació selectiva

La PR [#1387](https://github.com/orgmeriemprismacat-del/verifactu/pull/1387) recull aquesta mateixa correcció amb procedència explícita sobre main. No crea un confirmador alternatiu ni importa la resta de la branca #1006. Les diferències preexistents de main es preserven durant la promoció.

**SUPERADA PARCIALMENT PER aquesta correcció** la fotografia de #1386 que descrivia el defecte com a encara no implementat, únicament per aquests fitxers i quan s'identifica el commit publicat. **Integració a main encara pendent.** DEC-GOV-UC-DEV-2026-10-16-01 continua exigint un SHA integrat per certificar DESENVOLUPAMENT COMPLET.

La pàgina de #1006 és anterior al dispatch UC088. El port selectiu a #1387 conserva el dispatch per receptor i el text vigents de main; no s'importen a #1006 dependències UC088 incompletes ni s'elimina el circuit nou a la candidata. La lògica de correcció és la mateixa.
