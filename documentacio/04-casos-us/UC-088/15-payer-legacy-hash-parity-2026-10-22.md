# UC-088/15 — Paritat del hash de PAYER històric amb el NIF congelat (22/10/2026)

**Decisió:** DEC-UC088 un receptor fiscal per pagament; el PAYER comercial antic no prova per si sol la titularitat fiscal. **Base:** `main@ed9a266157a084a8b5563c14ea0ff7058d5bf5eb`. **Origen:** front propietari #856. Integració selectiva, sense importar el writer bloquejat ni altres fitxers de #856.

## Defecte i correcció
`PackRecipientCommercialPartyReferenceGuard` verificava que la clau `legacy-nif-sha256:<64 hex>` tenia la forma correcta i que el document del PAYER no era buit. No verificava que **aquell hash correspongués realment al NIF_CIF congelat**. Un PAYER antic amb document canviat/spoofed podria superar l'auditoria d'una línia comercial, tot i que els receptors fiscals pròpiament dits eren comprovats amb el seu hash.

Ara s'aplica la **mateixa normalització ja existent al `PackPaymentCommercialStager::canonicalNif`**: trim, eliminació de blancs, punts i guions Unicode i `strtoupper` abans de calcular SHA-256. Exigeix `PARTY_KEY === 'legacy-nif-sha256:' . hash('sha256', $canonicalNif)`. Això accepta `12.345.678-Z` com el mateix identificador `12345678Z` i rebutja NIF substituït, UTF-8 invàlid, text buit i hash no coincident. No es transforma ni inventa el NIF fiscal, ni es canvia el PAYER o una factura.

Fitxers: guard actualitzat `sif/src/Service/PackRecipientCommercialPartyReferenceGuard.php@7b065410c6b0a1992a97b7b88f15dc50be2db5ad`; runner PHP de regressió `run-uc088-pack-party-reference-integrity-no-db.php@015a8a111ed0b34e78537cec6a8be7ef850cf21f`; test JS `run-uc088-party-reference-locked-static.cjs@1734015364dd199c605d44b38c8d0b07a2126c7f`.

## Evidència comprovada
- **30/30 PASS estàtic**: el runner JavaScript exacte executat en V8 aïllat contra 6 blobs GitHub del front, inclosos els tres modificats. Prova de fonts, no execució PHP.
- **PHP 8.4.24 natiu: 14/14 PASS aïllats**. S'ha reconstruït en un entorn temporal el **blob exacte de producció** des de GitHub (Git blob SHA-1 calculat per PHP/Python: `7b065410c6b0a1992a97b7b88f15dc50be2db5ad`, idèntic al remot). `php -l` **PASS**. Runner sintètic aïllat de 14 assercions: camí normal, permutació de files, PAYER NIF amb signes vàlids, NIF spoofed, bytes UTF-8 malformats, PAYER absent, receptor fiscal orfe, rol i UUID_OPERATION estrangers, NIF/hash del receptor i text Unicode invàlid. L'entorn temporal empra versions mínimes equivalents d'autoload, SifException i FiscalTextXmlGuard; **no és el runner complet del repositori ni el checkout de main**. No confondre amb un PHP/MySQL E2E.
- Runner PHP nou de GitHub amb 24 controls està publicat però encara **NO EXECUTAT** íntegrament en checkout complet. MySQL/locks, HTTP/Redsys, PDF/QR/AEAT, SMTP i DEV/PRE **NO EXECUTATS**.

Cap dada real, canvi de BD, flags, FTP, cobrament o desplegament. La vinculació comercial fiscal efectiva continua pendent d'un servei autoritatiu; el `PackRecipientCommercialPartyWriter` es manté només a #856 amb bloqueig 409 incondicional.
