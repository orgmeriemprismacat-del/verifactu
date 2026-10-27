# UC-015 / UC-087 · Guard XML del pagador declarat PACK, propietat consolidada

**17/10/2026 · IMPLEMENTAT EN PR #1006 / NO-GO global.** Aquest dossier continua els punts 17–21. No és codi de #945, no altera l'executor F-01 ni autoritza cap merge, FTP, migració, desplegament o flag internacional.

## Propietat del canvi

La #1006 és el propietari exclusiu de `web/inc/PackBillingConfirmation.php` i de la sessió de confirmació PACK per IDPAG. La #945 és propietària de `CourseBillingConfirmation`, el checkout CURS/GRUP/REGAL, quatre pàgines i la política SIF compartida. Una correcció duplicada del PACK i de `web/tests/uc015_pack_billing_confirmation_test.php` havia estat publicada indegudament a #945 durant UC087; **reconciliada en aquesta sessió**: tots dos fitxers a #945 tornen a ser **byte-idèntics a main** (blobs `ef5c78eff7da1be465b5b87719a96388425f905a` i `b73313ae16c7c57262f6db4ca548b22b866f8320`), commits de reparació `c120bc1dac8ed8fedf39c39e47adfb3ab238b8f3` i `28c26b46b622617528664e427862153341fcf9f2`. No s'han perdut el CSRF-first, el tipat de pagador ni els checkouts paral·lels del propietari #1006.

## Defecte XML/Unicode i correcció pròpia

En el confirmador #1006 ja existien CSRF abans de validar camps i rebuig de pagador tipus array. Però `normalizePayer` podia admetre un nom **amb text visible més un caràcter `Cf` intern** o bé amb **U+FFFE/U+FFFF**: els controls de presència `[^\\p{Z}\\p{C}]` no detecten els caràcters prohibits incrustats dins de text visible. El guard no autoritza cap regla fiscal de país ni tipus; simplement evita congelar una identitat de pagador amb format invisible/malformat abans de confirmar.

S'ha modificat exclusivament `web/inc/PackBillingConfirmation.php` a #1006, conservant la sessió per IDPAG, prioritat CSRF, idempotència, nonce i tipat existents:
- Filtre `\\p{Cf}` de caràcters invisibles o de reordenació bidireccional dins d'un nom.
- Filtre tècnic de rang `Char` d'XML 1.0, amb accents i caràcters legítims preservats.
- Rebuig de forma `PACK_DECLARED_PAYER_INVALID` abans de crear un nonce.
- Commits `d6114e398814f83c669a31f3d8823e752759ff25` (XML), `76680b27fdc716be8504546166aeea2dc04b5caa` (Cf). Blob final de classe `99c7ccd40a98f1969f4e2a004df260c89d450476`.

## Proves i límits

- `web/tests/uc015_pack_parallel_checkouts_test.php`: +8 comprovacions negatives de pagador al nou lot (U+FFFE, U+FFFF, ZWSP i bidi, cadascun a begin/confirm), **41 controls preparats, NO EXECUTATS** a través del checkout complet. Blob `b1db0f8d06a24a124995cf1871cbed2ddabe503f`.
- `web/tests/uc087_pack_payer_xml_pure.php`: **12 casos**, invoca el mètode real per Reflection sobre la classe #1006 sense BD, HTTP ni Redsys; blob `733f6c2b080ce36de100536d0a8b50aea349d72f`, commit `6ca87b0de0021895ed2e3f817af9fe7e1e5cd088`.
- **EXECUTAT LOCALMENT:** PHP 8.4.24 `-n`, codi exacte de `normalizePayer` de #1006 reconstruït en classe mínima amb mètode de **1363 caràcters, FNV32 `94a84cf6`**, verificat contra el text de GitHub; `php -l` PASS, **12/12 PASS**. El control negatiu anterior detectava una acceptació de text amb U+200B incrustat i fallava; després del filtre `Cf`, passa. **No** és encara l'execució del runner complet del repositori ni la suite de 41.
- Workflow `.github/workflows/uc015-pack-billing-session-isolation.yml` actualitzat per executar el runner nou en PHP normal i `-n`, i el test existent de checkouts/sessió. Commit `4511532547aec64d13e208914cbd2400b1a82da3`; CI del nou HEAD no acreditada.

**Condicions pendents:** integració coordinada de #1006 amb #945, SIF/AEAT #942, rutes REDSYS/retorns #1002 i multi-receptor #856; env WEB/PAY, HMAC, MySQL, Redsys, PDF/QR, AEAT, SMTP ajornats. No s'ha fet merge o activació. La correcció de dades de receptor WEB/SIF pertany a #945 i no es copia a #1006.
