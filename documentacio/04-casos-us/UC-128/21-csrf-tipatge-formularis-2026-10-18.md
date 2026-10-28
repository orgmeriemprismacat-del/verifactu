# UC-128 · CSRF tipat a les quatre pàgines PAY (18/10/2026)

> **VIGENT per aquest delta de #945; SUPERADA PARCIALMENT** la conclusió del dossier 20 sobre la inexistència de defectes de tipus POST addicionals. La normalització postal avançada segueix expressament ajornada. No es modifica el confirmador PACK propietari de #1006.

## SHA i recorregut

Tall inicial: `main@3c5a869d487c6e66fc980ccf50a9700239af5a7f`; PR #945 abans d'aquest lot `b5cd4369914c0211582c3385887915fc794c6342`, oberta sense merge, amb conflictes. La comparació de dependències manté #1067 (UC004-V2), #942 (UC087/IDOtro OFF), #856 (multireceptor fail-closed) i #1006 (confirmador PACK) com a propietaris aliens. No existeix GO fiscal internacional/multireceptor.

A les plantilles PAY CURS/GRUP/PACK/REGAL, el valor `billing_csrf` arribava de `$_POST` i es convertia amb `(string)` abans de cridar el confirmador i abans de reutilitzar-lo a la recuperació 422. Una petició amb `billing_csrf[]=spoofed` podia provocar una conversió PHP d'array a text i contaminar la via de recuperació. El CSRF correcte generat pels quatre confirmadors és hex minúscul de 64 caràcters; la comprovació de tipus i sintaxi **no substitueix** la comparació `hash_equals` del confirmador, ni autoritza cap cobrament.

**Correcció publicada:** en cada bloc `if ($confirmed)`, es requereix `is_string($billingCsrf)` i `preg_match('/^[a-f0-9]{64}$/D', $billingCsrf) === 1` abans de normalitzar camps. Tipus incorrectes, longitud incorrecta i CSRF falsos segueixen **409 sense nonce, sessió ni editor 422**; un error fiscal corregible amb CSRF autèntic segueix **422 amb text escapat**, sense generació de nonce. La mateixa cadena tipada s'empra si cal reconstruir el formulari. Les regles fiscals, import i consentiment UC019 resten inalterats.

| Fitxer propietari de #945 | Blob nou | Commit |
| --- | --- | --- |
| `web/pagina_confirmar_facturacio_automatic.php` | `dd357c035195973d24e41de06a8f1deec77da3c1` | `1e27d8d6a2cba871ddd51990ab534437f37e2c13` |
| `web/pagina_confirmar_facturacio_grup.php` | `d7d092b54bea506e795841ad4b454651d04e6fde` | `fdb166ef54eb02ff0fb349c919d51dea95e1ae08` |
| `web/pagina_confirmar_facturacio_pack.php` | `710a51b8386b27bdd5a735e1e6274dc9e5236e30` | `8e0bfd43aba4197fbca6ae35efa034a7d8eb53e8` |
| `web/pagina_confirmar_facturacio_regal.php` | `aeb813fd6e17a7fcb23ed7e49a048e7b8d3b8c55` | `d048c64b83a636df14da79529d5971d0137e8e20` |
| `web/tests/uc128_form_recovery_test.py` | `992ad642049277920bb526ec27143ee6f20a907a` | `5f7d734ad9b1cab1d0e32ecc0d1e02753fec57ee` |

## Verificacions

- **PASS estàtic GitHub:** 4/4 plantilles tenen comprovació explícita de tipus, regexp hexadecimal i reutilització del valor tipat; el runner conté quatre variants × quatre inputs malformats (array, objecte, nombre, buit). Els blobs han estat rellegits després de publicar-se.
- **NO EXECUTAT:** `python3 web/tests/uc128_form_recovery_test.py` (**291 assercions previstes**, 16 noves), `php -l` dels cinc fitxers exactes, CI remota d'aquest SHA i prova HTTP/session/browser.
- **NO EXECUTAT D'ENTORN:** HMAC real, MySQL 8, Redsys/callback/worker, PDF/QR/XML/AEAT, SMTP, DEV/PRE/PROD. Respectar el calendari de validacions ajornades expressament.
- Els `239/239 PASS` antics, 19 PASS UC019 i contractes Unicode aïllats continuen sent històrics i **no acrediten** aquest delta.

**NO-GO de la UC completa:** #945 no està fusionada; la fase mínima és candidata, i la fiscalitat internacional/multireceptor encara no pot activar-se. Cap merge, rebase, desplegament, FTP, DDL ni flags.
