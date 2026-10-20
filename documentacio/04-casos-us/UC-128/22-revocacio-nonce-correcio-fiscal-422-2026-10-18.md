# UC-128 · Reintents i revocació de nonce després d'una correcció fiscal fallida (18/10/2026)

> **Estat del lot: CODI PUBLICAT EN PR PROPIETÀRIES / NO INTEGRAT A MAIN.** Aquest dossier **SUPERA PARCIALMENT** el dossier 21: el fet que una resposta fiscal 422 no mostri cap nonce nou no garantia que un nonce *anterior* de la mateixa sessió quedés invalidat. La geonormalització avançada continua expressament ajornada; no hi ha nova decisió fiscal.

## Tall i defecte reproduïble

- Repositori `orgmeriemprismacat-del/verifactu`; main inicial `2d5d100555bb26e1e9e84a96ce5d5136bb31c919`.
- #945: CURS `web/inc/CourseBillingConfirmation.php@4330b159b797d5292bc13639ae246141f173ee4d` i GRUP `web/inc/GroupBillingConfirmation.php@a8ef424a38312ad9b48ac748877d7d8146bfc898` abans del canvi.
- #1006: PACK `web/inc/PackBillingConfirmation.php@8ca6cceadc070dc4cc89c7279384dc7f156769e1` abans del canvi. El multi-PACK per IDPAG i el mode llegat v1 són propietat d'aquesta PR, no de #945.
- **Recorregut anterior:** confirmació fiscal vàlida → `nonce_hash` emmagatzemat → mateix CSRF i scope autoritzats, correcció amb província/adreça incorrecta → error 422 abans de sobreescriure `confirmed` → **nonce anterior encara disponible** per a `requireConfirmed`. Una UI sense nonce nou no constitueix revocació del consentiment anterior.

Aquest defecte és independent de CP estranger, IVA, tipus NIF/IDOtro o necessitat d'un executor N F1. No cal adoptar polítiques fiscals noves per evitar un token anterior després de demanar corregir dades.

## Correcció per propietari, sense duplicitats

Quan el **CSRF, el context comercial i la sessió** ja s'han comprovat, però **abans de normalitzar** la nova dada fiscal, es retira `confirmed` de la sessió. Amb una validació fallida, l'excepció tanca la sessió PHP i persisteix l'anul·lació; no s'emet nonce nou. Si la correcció és vàlida, s'escriu immediatament el nou `nonce_hash` i no es pot tornar a usar l'anterior. Una petició amb CSRF fals falla *abans* de tocar el consentiment existent.

| PR | Fitxer i blob nou | Commit |
| --- | --- | --- |
| #945 CURS | `web/inc/CourseBillingConfirmation.php@536cd1d63a32a5682fde8887bd900735866190a7` | `4159a7c9056b9d2cb10265580201a816572ca4d6` |
| #945 GRUP | `web/inc/GroupBillingConfirmation.php@d03b3a8dfaad2642d06e6a77abd151a819c6714f` | `3205d13b32f506d9287e77dee1c4ee0464b5b7e6` |
| #1006 PACK | `web/inc/PackBillingConfirmation.php@ec9f0bc423625f903ef0a4f710206cf521b47183` | `29304c50724c9e4f4f047480ec13c6994a41ed12` |

**PACK només revoca el `confirmed` de `entries[idpag:<id>]` validat.** La sessió paral·lela PACK B no es modifica quan A falla. El format llegat d'una sola entrada també perd exclusivament el seu consentiment anterior. No es toca l'operació ni el snapshot SIF congelat; una intenció ja registrada requereix el seu tractament de replay/conciliació, no un UPDATE de `BILLING_*`.

**REGAL sense delta:** el confirmador d'UC-017 elimina `csrf` després de l'única confirmació reeixida; la mateixa sessió no pot executar una segona correcció CSRF autoritzada. Un nou `begin` substitueix l'entrada. S'ha inspeccionat el codi i no s'ha creat una implementació competidora.

## Regressions publicades i límits d'evidència

| Runner | Total previst del nou HEAD | Estatus |
| --- | ---: | --- |
| `web/tests/uc128_pay_session_smoke_no_db.php` #945 | **42** | **NO EXECUTAT** després del delta |
| `web/tests/uc014_group_billing_confirmation_test.php` #945 | **24** | **NO EXECUTAT** després del delta |
| `web/tests/uc015_pack_parallel_checkouts_test.php` #1006 | **57** | **NO EXECUTAT** després del delta |

Les regressions inclouen quatre etapes: CSRF forjat no revoca nonce antic; CSRF real amb província incorrecta invalida l'antic i no crea un altre; correcció bona obté nonce nou; el nonce antic continua invàlid. PACK afegeix persistència del consentiment d'un altre IDPAG, compatibilitat llegat i transició al mapa de sessions. No es modifica cap nom de pagador, documental ni règim fiscal.

**PASS revisió estàtica GitHub:** blobs finals de les tres classes i runners rellegits; en cada `confirm` la revocació està situada entre el guard de CSRF i la normalització fiscal; cap altre fitxer d'original o codi-drive canviat.

**CI remota:** al HEAD de #1006, workflow read-only `UC-015 PACK verified return` ha reportat `failure` amb **0 passos executats** (run `39083189503`), per tant cap FAIL ni PASS de PHP acreditat. #945 tampoc té un resultat executat del nou HEAD. Proves d'entorn HTTP/TLS/sessió real, MySQL8, Redsys, AEAT, PDF/QR, SMTP i DEV/PRE/PROD no executades, respectant el calendari diferit.

[Matriu SHA / PASS estàtic / NO EXECUTAT](../../05-proves-i-evidencies/UC-128/2026-10-18-revocacio-nonce-correcions-422.json).

## Dependències, estat i recuperació

La UI PAY pot tornar 422 amb els valors fiscals escapats i el mateix CSRF, però després d'aquest 422 cap nonce fiscal anterior és vàlid. El consentiment comercial UC-019 de CURS continua independent i vinculat a `REQUEST_ID` i import total. El posterior servei d'intenció signada SIF ha de tornar a validar `confirmed_billing` / pagador / snapshot; les operacions ja congelades no es modifiquen. Errors postemissió passen per UC-120/074/005.

el codi operador UC004-V2 de #1125 i el nucli fiscal UC087 de #1146 ja són a main; IDOtro continua OFF. #945 (PAY), #1006 (PACK) i #856 (sense executor multireceptor), #976 GRUP, #928 PDF i #1006 PACK conserven les seves dependències. **No s'ha fusionat** cap front ni activat cap flag o migració.

**Estat UC-128:** aquest defecte de revocació queda codificat i documentat en les PR propietàries; la funcionalitat global encara **PARCIAL / NO-GO** fins tests exactes, conciliació amb `main` i decisions fiscals no aprovades. Cap merge, rebase, FTP, desplegament, DDL ni secret.

## Addenda — revalidació de decisions canòniques i PHP (18/10/2026)

Amb `main@2d5d100555bb26e1e9e84a96ce5d5136bb31c919`, registre canònic `d410ade945ff17e9104e49f3a726efee37c55298`, el registre de #945 s'ha reconstruït additivament com a blob `5ccd8a906c28769e3af0e0d2fb26368cda1be564`, **1.347 línies substantives de main preservades** i una sola DEC128. La política fiscal internacional no es modifica.

**PASS executat, exclusivament de la primitiva PHP de sessió en dades sintètiques:** PHP CLI 8.4.24, `php -l` PASS, **7/7 PASS** per persistència de `unset` amb `session_write_close`, CSRF forjat sense revocació, revocació autenticada del slot A sense afectar B, generació d'un nou hash i format llegat. **No és un PASS de les classes exactes del repositori**; els tests natius continuen NO EXECUTAT als HEAD publicats. El rerun del job PACK `117545324471` també ha finalitzat failure amb `steps=[]`, de manera que no prova ni reprova el canvi. [Evidència JSON actualitzada](../../05-proves-i-evidencies/UC-128/2026-10-18-revocacio-nonce-correcions-422.json).
