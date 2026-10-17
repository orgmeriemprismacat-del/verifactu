# UC-128 · Revalidació de paritat Unicode i dependències (17/10/2026)

> **VIGENT per l'últim delta Unicode de #945 i del confirmador PACK #1006. SUPERADA PARCIALMENT** la taula d'evidències del [dossier 19](19-paritat-unicode-limits-format-2026-10-17.md) pel canvi posterior dels guards de camps fiscals i els recomptes dels runners. El dossier anterior i els seus SHA es conserven com a històric. **Cap declaració de UC completa ni de GO fiscal.**

## SHA i propietaris comprovats

- `main@e61fb18b00840cf59219fb6d20077e73304e186c`: no conté el nou codi UC-128. El registre canònic de decisions coincideix amb el contingut sobre el qual s'ha reconstruït additivament el de #945, una sola DEC-UC128; la geonormalització postal avançada segueix **AJORNADA EXPRESSAMENT**.
- #945, [confirmació PAY/SIF](https://github.com/orgmeriemprismacat-del/verifactu/pull/945): `CourseBillingConfirmation.php@4330b159b797d5292bc13639ae246141f173ee4d`, `CourseBillingConfirmationPolicy.php@e648ec6c54c94e5810fbf4bb643f94fb985dd0b9`, `GroupBillingConfirmation.php@a8ef424a38312ad9b48ac748877d7d8146bfc898` i `GiftBillingConfirmation.php@ad8ad82f03660a01cf124851e2009d7688defe6d`.
- #1006, [confirmador PACK i sessions independents](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006): `PackBillingConfirmation.php@8ca6cceadc070dc4cc89c7279384dc7f156769e1`. **No s'ha duplicat ni editat aquest confirmador a #945.**
- #1067 és la candidata propietària conjunta del client HMAC UC004-V2, receptor INTRA i persistència UC-069; #942 manté mappers internacionals amb IDOtro OFF; #856 té preflight/fail-closed multireceptor sense productor de consentiment per inscripció ni executor atòmic N F1/1 CHARGE. #976 GRUP i #928 PDF/XML tenen proves i cutovers propis. No donar feina en PR per integrada a main.

## Recorregut funcional i errors coberts en aquest lot

1. Captura i confirmació fiscal editable del receptor real, separat del pagador declarat i del titular de targeta. CURS conserva `Uc019DeniedOfferConsentPolicy` canònic, oferta USOC denegada/NET/REQUEST_ID, CSRF i 422 sense nonce. GRUP/REGAL/PACK no inventen receptor d'alumne o participant.
2. Els validadors PAY i SIF, abans de congelar intenció, compten caràcters Unicode, no bytes; encara exigeixen província explícita per domicili ES, UTF-8 vàlid, text visible i XML representable. **També rebutgen un caràcter invisible de categoria Cf incrustat dins d'altres lletres** (ZWSP, control bidireccional). Una confirmació fiscal no autoritzada no obté un formulari editable ni un nonce.
3. Noms del pagador a CURS, GRUP, REGAL i PACK: valor tipat `string`, mínim 2 i màxim 150 punts de codi reals; no accepten ni `À` sol, ni 151 `À`, ni arrays POST convertits a `Array`, ni `Persona\u{202E}Pagadora`, ni text XML invàlid. Dos accents i 150 accents són admissibles com a longitud, subjecte a la resta de la validació.
4. Revalidació SIF signada i snapshot frozen: el mateix conjunt de guardes precedeix la intenció i el worker. Una operació amb `DS_ORDER`/receptor/import divergents requereix conflicte i conciliació, mai reescriptura de `BILLING_*`, PDF o registres AEAT. Documents/SMTP/AEAT/outbox continuen com a sortides no verificades en aquest lot.
5. **Internacional i multireceptor no acabats:** la classificació de `NIF/IDOtro`, tipus 07, CP no-ES i justificació d'N receptors fiscals jurídicament vàlids necessiten decisió fiscal. Sense prova real per inscripció i executor atòmic de diverses factures, #856 manté 409/REVIEW i flags OFF. L'ajornament de geonormalització no dispensa dades obligatòries o revisió de discrepàncies conegudes.

## Proves i estat

**PASS executable local, únicament del contracte PHP aïllat:** PHP CLI 8.4.24, `php -l` i execució normal i `php -n` de `/tmp/uc128_char_length_isolated.php`: **20/20 PASS** en cada mode; `/tmp/uc128_payer_unicode_contract.php`: **10/10 PASS** en cada mode. Reprodueixen el defecte original `strlen('À')=2`, comptatge de 100 accents, Cf incrustats i text XML invàlid. **Aquests temporals NO són runners exactes del repositori.**

**PASS revisió estàtica:** els blobs de les cinc classes de codi i de les vuit regressions s'han rellegit. Es preserven els guards XML/Cf de #1006 i les decisions de fiscalitat vigents; cap modificació en `original/` ni `codi-drive/`.

| Runner del nou HEAD | Esperades | Resultat |
| --- | ---: | --- |
| PAY fiscal pur `web/tests/uc128_billing_minimum_test.php` | 53 | NO EXECUTAT |
| SIF signat pur `sif/tests/run-uc128-fiscal-address-pure.php` | 62 | NO EXECUTAT |
| Delegats SIF GRUP/PACK/REGAL | 177 | NO EXECUTAT |
| Smoke PAY sessió/CSRF/UC019 | 36 | NO EXECUTAT |
| Render quatre pantalles PHP PAY | 275 | NO EXECUTAT |
| Prova de confirmació GRUP | 18 | NO EXECUTAT |
| Prova de confirmació REGAL | històric + 7 | NO EXECUTAT |
| Prova PACK propietària #1006 | 47 | NO EXECUTAT |

[**Evidència JSON, amb SHA de cada codi/prova i resultats reals contra esperats**](../../05-proves-i-evidencies/UC-128/2026-10-17-paritat-unicode-cf-estat-final.json).

Els `239/239 PASS` d'un HEAD antic acreditaven altres blobs: **no es reutilitzen com a resultat d'aquest increment**. Sense PHP lint complet dels fitxers exactes, CI amb passos acreditats, MySQL8/dues connexions, navegador/HTTP/TLS/HMAC real, Redsys, XML/PDF/QR/AEAT, SMTP o hosting. Les proves d'entorn expressament ajornades es mantenen fora d'aquest lot.

**Lliurament:** correcció funcional, regressions i documentació publicades a PR propietàries. **UC-128: implementada parcialment en candidates / NO-GO global**, no fusionada ni desplegada; pendents integració coherent, fiscalitat internacional/multireceptor i proves executores del nou HEAD. Cap merge, rebase, FTP, DDL, dades reals ni flags.

## Addenda de sintaxi del runner Python (17/10/2026)

Durant la inspecció del fitxer `web/tests/uc128_form_recovery_test.py`, s'ha detectat que el bloc nou de **24 comprovacions Unicode per les quatre pantalles** havia quedat indentat dins de cap bloc vàlid, després de les proves independents UC019. Això hauria provocat un error de parseig Python, no un FAIL funcional de la confirmació. **Corregit al mateix fitxer i mateixa PR #945**: commit `7944fdcdec399335fc2ad32a8a045cfa790a9d1c`, blob nou `6095c6f2efa1a8fa336f39a4fefa4f6dfa6454df`. Els casos han passat abans del tram UC019, **dins del bucle de variants** i s'ha conservat el total **275 esperats**.

**PASS inspecció estàtica d'indentació i lectura del blob GitHub**, però **NO EXECUTAT** encara `python3 -m py_compile` del fitxer complet recuperat ni les 275 proves amb les plantilles PHP. **SUPERADA PARCIALMENT** la referència al blob antic `99a7899fe68f565968a555a49283e119ba0eb4a0` de la taula anterior; mantinguda com a rastre del defecte trobat i corregit. [Evidència actualitzada](../../05-proves-i-evidencies/UC-128/2026-10-17-paritat-unicode-cf-estat-final.json).

## Addenda de tall main posterior (17/10/2026)

`main` ha avançat a **`351da1106a574a1b342a66ea3291dc6c49d17500`** després de publicar aquest dossier. La comparació selectiva `e61fb18b... → 351da1106a...` identifica 45 commits i 29 paths retornats; **cap** dels paths retornats són els confirmadors UC-128/UC-019, formularis de confirmació o registre de decisions (0 interseccions al conjunt examinat). Aquesta verificació és de **paths i SHA**, no constitueix prova d'integració ni garanteix que no hi hagi dependències semàntiques. La branca #945 continua sense merge/rebase i s'haurà de tornar a comparar amb l'últim main abans de l'eventual promoció.
