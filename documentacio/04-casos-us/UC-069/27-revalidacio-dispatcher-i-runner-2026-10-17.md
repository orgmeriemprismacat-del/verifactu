# UC-069 / 27 — Revalidació de dispatcher legacy i contracte de la suite offline

**Tall revisat:** 17/10/2026. **main:** `f76463b7fedddbd566518c9fcb2b9967f3ba12f6`. **PR #1125 abans d'aquest canvi:** `8c82a1b70e39004a4dfdb12596d86a8aac2b1ded`. **Estat:** correcció de prova i traçabilitat a la mateixa candidata DRAFT; NO integrat a main, NO desplegat.

## 1. Defecte reproduït de la suite composta

El test `intranet/tests/uc069_integrated_boundary_static.cjs` (blob abans del canvi `c94169d39f535cc49f83e21a0772eb3a085bc04f`) buscava directament al YAML cinc ordres `php sif/tests/...` amb dependència PDO. Després del cablejat del workflow únic (blob `0012a13ee5350d0f2aa02d356f15dac09d8e7e9c`), el YAML ja no inclou aquestes ordres: invoca el runner `sif/scripts/run-uc069-offline.sh --quick` i `--all`. El runner (blob `ce02b966f3069d849d6b50690faae7a7c0374cf2`) **sí conté els cinc tests** en mode `--all`, tots amb `php` i no amb `php -n`; la matriu del workflow prepara `pdo_mysql`.

**Reproducció estàtica amb els tres blobs exactes:** 5/5 comprovacions de cerca directa al YAML = falses; 5/5 presències al runner = certes, i 5/5 absències de `php -n` = certes. L'asserciò anterior de la suite produïa **FAIL fals**, no un error de les classes fiscals.

**Correcció:** el mateix test verifica ara la llista al runner real, el mode PDO, i la delegació de les dues modalitats des del workflow. Cap canvi de política fiscal, classe executable, flag, API ni script de desplegament. El test ja està cridat pel runner, sense afegir un segon workflow.

## 2. Contrast de la ruta llegat amb els tres arbres

| Fitxer | Comparació i classificació | Conclusió |
| --- | --- | --- |
| `intranet/Intranet.php` | main blob `5fbd833c4e04922101ceb49d6df71c00b67d8d7d`; drive `1c264f683a9030c3e9954e0dd69dd6b42aeeef17`; original `80ad7ade3df319607e3ce2bcf5a12d9326b4db13` | **Ja consolidat i adaptat** en main per altres UC; la classe encara conté `__mostrarPage_Alumnes_GeneraFacturaAbansPagar()` i mètodes històrics. Això **no** acredita que la ruta històrica estigui publicada; no substituir el fitxer complet per drive/original. |
| `intranet/ajax/mostrarMain.php` | main blob `ab3dd6a9315474a7f4d6cbe88b013f68c7d7272a`; drive `d6cd4655737643d3e945f47a3e41c9b44c518152` | **Substituït deliberadament** el dispatcher general legacy: el canònic limita GET a `Uc001InvoicePageView::ROUTE` amb autorització de lectura. No crida `Intranet::mostrarPage`, ni deserialitza sessions legacy. No restaurar el dispatcher de drive. |
| `intranet/alumnes-genera-factura-abans-pagar.php` | candidat #1125 blob `749ddb2aa85b99fdfdf97a51fdde6834f8798723`; drive `e3cc579fab0baaa30196362c03fa769c3b404320` | **Adaptat en candidata, no main**: 503 incondicional abans de `inc/comprovarSessio.php`; JS amb versió V2. La còpia drive té includes i URL PROD fixes; no promocionar-la de nou. |
| `intranet/js/alumnes-genera-factura-abans-pagar.js` | candidat `cb7f1e10a728b1be849c77b87ef68db78327bd59`; drive `b801e84a6629e676c3d324e3f38c147182fba266` | **Adaptat en candidata** amb V2, control de preview caducada i seguiment documental. La diferència no és una regressió en si. |
| `intranet/Date.php` | candidat, drive i original: blob exacte `567fc49567a90297169cca4cc81d81625e3833ca` | **Promogut a candidata** com a dependència llegat exacta; absent de main d'aquest tall. |
| `intranet/ajax/alumnes/generaFacturaElectronica_Factures.php` | main tombstone `1c8f0754fd43758623cba1c7c53ff522844f22b7`; original mutador `350ab3d75e2e81d22ee228fb47c5b44b65783d77` | **Substituït a main per HTTP 410** sense connexions ni escriptures. No recuperar la implementació original. |

**Nou control estàtic:** `uc069_integrated_boundary_static.cjs` detecta si el dispatcher general llegat recupera `mostrarPage`/deserialització o si el mutador 410 es reactiva. Això delimita el codi canònic versionat, **no** demostra què hi ha físicament al hosting; qualsevol altre consum d'`Intranet.php` necessita revisió del seu propi punt d'entrada.

## 3. Recorregut, regla i dependències vigents

Regla **DEC-UC069-CONFIRM-2026-10-16-01**, ja acordada a main per #1065: dades de receptor fiscal visibles, editables, acceptades explícitament per actor autoritzat i revalidades contra proposta de servidor; snapshot/hash i evidència immutable lligats a la factura. La pantalla separada universal està **SUPERADA PARCIALMENT** quan la confirmació integrada és equivalent; la necessitat de consentiment no queda superada.

Recorregut preparat, no actiu: INTRANET pàgina + cinc AJAX **503** → sessió/CSRF/actor i client HMAC V2 (només després de cutover autoritzat) → SIF `before-payment.php` **503** abans d'autoload → validador JSON real/país i document explícits, V1 només preview, V2 amb booleà literal → preparació fiscal autoritativa i `fingerprint` → `issueInvoice` amb `beforeCommit` → `billing_profile_history` + `sif_audit_event` en la mateixa transacció → job PDF/QR del mateix UUID. Errors: identitat/consentiment invàlids bloquejats; canvi de proposta o replay sense evidència = 409 / nova previsualització, **no duplicar factura**; error documental posterior es tracta sense nova emissió. Cobraments/notificacions realment enviades resten fora del GO de la UC.

**No absorbits ni duplicats:** #942 UC087 IDOtro/AEAT, #945 WEB/PAY i UC128, #856 multireceptor, #976 manifest PAY (sis PHP UC069 encara sense incloure); #928 PDF/QR/custòdia. La província ES exigeix confirmació/procedència; postal avançat UC128 i crash PDF en BD compartida queden ajornats expressament.

## 4. Proves i qualificació

- **DEFECTE CONFIRMAT per inspecció executable de les cadenes dels blobs GitHub:** 5 requisits PDO al workflow antic incomplerts perquè és el fitxer equivocat; 5/5 presents al runner, matriu PDO i ambdós modes `--quick`/`--all` presents. Aquest resultat **no equival** a PASS del test Node complet.
- **CONTROL DE COMENTARIS HISTÒRICS:** el tombstone HTTP 410 documenta textualment `Intranet::generarFacturaElectronica_Alumnes()` en un comentari, sense executar-lo. La primera comprovació estàtica nova el va identificar falsament com a crida. El test publicat ignora comentaris PHP `//` i `/* ... */` abans de buscar instruccions executables. Aquest és un ajust del test, no del tombstone ni del codi fiscal.
- **CODI DE TEST REPARAT A BRANCA:** dos nous contractes estàtics de ruta readonly i tombstone 410. Execució completa del test Node i del runner PHP de checkout s'ha de registrar **NO EXECUTAT** mentre no hi hagi una còpia local íntegra i proves efectives del HEAD resultant.
- **CI:** al HEAD previ la run `39066329476` del workflow UC069 falla amb jobs PHP 8.2 i 8.4 `steps=null`; no acredita ni PASS ni defecte PHP. Reconsultar noves runs després del commit; no convertir aquests estats en evidència funcional.
- **REVALIDACIÓ ESTÀTICA VERIFICADA sobre #1125@`da75921506c2dfc47eb3ed4c62eecfba63eeea76`: 23/23 PASS, 0 FAIL**, amb 17 fonts exactes obtingudes de GitHub, incloent 7 barreres 503, HMAC/consentiment, bridge, writer, els 5 tests PDO, dispatcher readonly i tombstone 410. És una avaluació de condicions estàtiques sobre les fonts via connector, **no** l'execució del runner natiu Node/PHP en checkout. [Evidència reproduïble i SHAs](../../05-proves-i-evidencies/UC-069/2026-10-17-uc069-pr1125-23-comprovacions-estatiques.json).
- **NO EXECUTAT / PENDENT D'ENTORN:** MySQL 8 dual sessió, locks/replay, HTTP real HMAC/CSRF, ACL descàrrega/PDF/QR, XML/XSD/AEAT, Redsys/SMTP, migracions, flags, FTP, DEV/PRE i desplegament.

Aquest document complementa [25](25-consolidacio-unica-2026-10-17.md) i [26](26-validacio-tancament-prs-2026-10-17.md), que són fotografies històriques amb els seus SHA; no els substitueix ni modifica decisions. **UC-069 global: PARCIAL / NO-GO d'activació.** Cap merge ni operació d'entorn autoritzada.
