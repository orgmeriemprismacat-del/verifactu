# UC-019 · Empremta de termes amb identitat decimal exacta

**Tall revisat:** main 23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c, 16/10/2026. **Abast:** UsocFinancingTermsStateHasher i prova pura. Sense merge, migracions, flags, secrets, enviaments o desplegament.

## Decisions i procedència

Revisats AGENTS.md, registre/protocol de decisions, README dels canals, DEC-USOC-JASOM-SALDOS-2026-10-15-01, DEC-UC019-DESCOMPTE-CONVENI-2026-10-16-01 i DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01. Els identificadors d'inscripció i de pagament, el curs, l'edició i els imports que defineixen un finançament són identitats server-side i no poden col·lisionar silenciosament.

Font #143 (38f82185bf5e673f8db4fbb0d85ac0c36c134b10): UsocFinancingTermsService/Repository i StateHasher amb float en la normalització de moneda. #632 MERGED va substituir el fingerprint monetari per decimals exactes. #818, #938 i #985 MERGED van consolidar serialització, classificació i contract quote immutables, però no han recuperat la taula/service històrics complets. Issue #708 continua oberta.

La font canònica de finançament vigent és el pressupost immutable a WEB i el lector UsocApprovedContractQuoteReader. UsocFinancingTermsRepository i UsocFinancingTermsService de #143 **no existeixen a main**: recuperar-los amb una nova taula usoc_financing_terms crearia una font de veritat econòmica paral·lela i requereix revalidar el contracte. Aquest canvi no restaura res d'això; endurix només un helper actual ja versionat.

## Defecte executat, RED

Main blob 033ca788268b95108e019062f6fa50d794091f01 transforma ID, IDPAG, ANY, TIPUS_DESC i VALID_DESC a enter amb un cast directe abans de construir l'JSON de hash. En PHP 64-bit els decimals fora de rang se saturen: la cadena 999999999999999999999999999999999999 acaba representada amb el mateix enter 9223372036854775807 que PHP_INT_MAX. Reproduït amb els fitxers PHP exactes de main: les empremtes amb ID o IDPAG diferents coincidien (YES BUG).

## Implementació en branca

Fitxer sif/src/Service/UsocFinancingTermsStateHasher.php, blob 345b01e9415b344663bd7c59f191412c2057e083. Ara valida abans del cast la sintaxi decimal no signada, el tipus PHP string/int i el límit PHP_INT_MAX. Normalitza zeros a l'esquerra sense perdre la identitat, exigeix ID/IDPAG/ANY positius i admet zero per als marcadors TIPUS_DESC/VALID_DESC pendents. Manté el mateix JSON, hash SHA-256 i normalització d'A_PAGAR dels casos vàlids, sense decisions fiscals noves. Un valor fora de rang, decimal, exponencial, negatiu o float retorna 422.

Prova nova sif/tests/run-uc019-financing-terms-identity-pure.php, blob b5f0ae2521aacddd831c21efe4373ef35c44ed23; cobreix idempotència/hashes històrics vàlids, equivalència d'enters i decimals exactes, diferents inscripcions/IDPAG, overflow dels cinc camps enters, signes, floats, exponent, zeros, absència de camp i canvis d'un cèntim.

## Resultats verificats i límits

PHP CLI 8.4.24. Autoload real blob 90a706911186688d3f4e81cdcd3ef137dddadbd8, SifException blob 666b776e462322f5112b52908a178e026cc979. Comparació exacta dels blobs locals amb GitHub: PASS.

- RED de main: dues col·lisions ID/IDPAG reproduïdes.
- php -l del hasher i del runner: PASS / PASS.
- php sif/tests/run-uc019-financing-terms-identity-pure.php: **50 PASS / 0 FAIL**.
- MySQL/InnoDB, concurrència real, HTTP/rol/HMAC/CSRF, SMTP, Redsys, PDF/QR/AEAT i DEV/PRE/PROD: **NO EXECUTAT**, expressament ajornat a proves d'entorn.

## Separació de fronts i estat

#1004 secretaria/avisos/enllaç, #991 UsocIntentSnapshotValidator, #867 factura entitat/precisió, #906/#907 reintents/lookup, #963/#996 denegació/documentació, #968 API genèrica i #1025 tarifes d'afiliació continuen independents. Aquest lot no modifica cap dels seus fitxers. #708 continua oberta per recollir i classificar individualment els deltes històrics, l'evidència d'afiliació i l'orquestració.

**SUPERADA PER la versió de main exacta de #632:** normalització amb float de #143. **ADAPTADA en aquesta branca:** conversió saturable dels enters de main. original/ i codi-drive/ romanen intactes; no es promou codi antic en bloc.

Estat del lot: IMPLEMENTAT EN BRANCA, PROVAT LOCALMENT, no integrat ni desplegat. **UC-019 global PARCIAL / NO-GO**; un hasher corregit no converteix secretaria o facturació en recorreguts E2E acreditats.
