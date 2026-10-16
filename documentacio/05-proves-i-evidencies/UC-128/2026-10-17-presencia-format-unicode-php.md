# UC-128 · Evidència del control Unicode visible (17/10/2026)

**Repositori i tall:** `orgmeriemprismacat-del/verifactu`; `main@89859625f94629c56d83649cf7c62358a962f22d`; PR #945 inicial `e4f7fe5f5d4c0246b52ddde8e9503598b426e75b`. **Abast:** guard de presència de camps fiscals PAY/SIF i runners nous, no codi postal validat.

## PASS executat — únicament expressió regular PHP aïllada

- Runtime: PHP CLI **8.4.24**.
- Comandaments: `php -l /tmp/uc128-visible-fiscal-regex-check.php` → `No syntax errors detected`; `php /tmp/uc128-visible-fiscal-regex-check.php` → `UC128 isolated PHP 8.4 regex contract: 13/13 PASS`.
- Dades sintètiques: NBSP U+00A0, EM SPACE U+2003, NNBSP U+202F, ZWSP U+200B, RLO U+202E, BOM U+FEFF, `Àlaba / Araba`, `Carrer Fiscal 10`, cadena buida i bytes UTF-8 invàlids.
- Matriu de resultats: nou patró `/[^\\s\\p{Cf}]/u` → 0 per sis blancs/formats sols; antic `/\\S/u` → 1 per U+200B/U+202E/U+FEFF (control negatiu que reproduïa el defecte); nou patró → 1 per dos textos visibles; `preg_match('//u', "\\xFF")` → diferent d'1; cadena buida → 0. **13 PASS, 0 FAIL observats en aquest programa aïllat**.
- El programa aïllat no és un test versionat de l'HEAD de GitHub i no invoca els confirmadors reals; només verifica que l'expressió té el comportament descrit en PHP 8.4.24.

## PASS revisió estàtica de codi publicat

| Camí | Blob verificat a #945 | Delta |
| --- | --- | --- |
| `web/inc/CourseBillingConfirmation.php` | `efb6b805688ca2ce2c81aea3694395f96e1d3f66` | UTF-8 + presència no-Cf i província ES |
| `sif/src/Service/CourseBillingConfirmationPolicy.php` | `287e7e2007c007a863dba58c4c62ac8909ac9aec` | Mateixa regla a l'API signada |
| `web/tests/uc128_billing_minimum_test.php` | `0588dfbc641430d739f4bf6bc22abe1224a63693` | 15 negatives noves; total **33 previst** |
| `sif/tests/run-uc128-fiscal-address-pure.php` | `da8a727d57354299543bdee302464154937535e0` | 15 negatives noves; total **35 previst** |
| `sif/tests/run-uc128-delegated-fiscal-address-pure.php` | `941cde2f82238c0222baba9c829b525cdf6852de` | 45 negatives noves; total **93 previst** |

Verificat també que el guard de classificació UC087 `FiscalRecipientIdentificationBoundary.php` de #942, SIF #945 i còpia pura WEB #945 comparteixen el blob `18baaabd999c65a31ad5f10d9cb248bd982a3b3b`. No s'ha carregat des del filesystem d'un altre host.

## NO EXECUTAT i límits de confiança

**NO EXECUTATS** en aquesta reauditoria: `php web/tests/uc128_billing_minimum_test.php`, `php sif/tests/run-uc128-fiscal-address-pure.php`, `php sif/tests/run-uc128-delegated-fiscal-address-pure.php`, els altres runners PHP, la prova de render `python3 web/tests/uc128_form_recovery_test.py`, el runner Node, lint dels cinc fitxers **exactes** recuperats des de GitHub, els tests d'Actions del nou HEAD, i totes les proves MySQL/HTTP/TLS/CSRF real/Redsys/PDF/AEAT/SMTP/hosting.

**No atribuir PASS ni FAIL a aquests runners**. Els nombres **33/35/93** són recomptes esperats que els scripts imprimiran si s'executen fins al final. Els totals històrics (148 PHP/88 render i 180 PHP/104 render, segons els dossiers 06–08) es van obtenir en altres SHAs i no acrediten aquesta revisió. El workflow remote d'un HEAD anterior mostrava jobs en failure sense passos; no demostra FAIL funcional ni PASS d'aquest HEAD.

**Resultat:** codi + proves preparades/publicades al front propietari #945, contracte regex aïllat 13/13 PASS, revisió estàtica PASS, suite executora NO EXECUTADA; main no actualitzat, no merge, no deploy, no SQL/flags/secrets. [Dossier 09](../../04-casos-us/UC-128/09-reauditoria-presencia-unicode-i-fonts-2026-10-17.md).
