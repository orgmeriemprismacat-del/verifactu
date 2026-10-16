# UC-087 · Prova PHP pura de presència fiscal Unicode (16/10/2026)

**Entorn efectiu:** PHP CLI 8.4.24 en contenidor local Linux; no hosting, no BD i sense secrets. **Reproducció executada:** php /tmp/uc087-presence-check.php; després php -l /tmp/uc087-presence-check.php i reexecució. Els 736 bytes de la font executada s'han publicat sense cap canvi a sif/tests/run-uc087-unicode-presence-pure.php.

**Blob Git de la font executada i publicada:** cef9148edb9821cc39610981b4c07e5024b50856 (validat amb git hash-object local i SHA GitHub coincident). Commit de publicació 00d75d870897a56118569080d78a199e6ba36c96.

| Prova real amb preg_match('/\\S/u', value) | Esperat | Resultat |
| --- | --- | --- |
| Nom ordinari, nom accentuat, ciutat accentuada, CP, frase amb blancs al voltant | contenidor real | 5 PASS |
| Buit, blancs ASCII, NBSP, EM SPACE, NARROW NBSP, UTF-8 invàlid | rebutjat | 6 PASS |
| **Total** | **11** | **11 PASS / 0 FAIL** |

**Lint PHP:** PASS (No syntax errors detected). El test aïllat no inclou InvoicePayloadValidator/FiscalSnapshotFactory complets ni substitueix el runner de repositori. S'han afegit **31 comprovacions noves** al runner sif/tests/run-uc087-issuance-boundaries-no-db.php, però **NO EXECUTAT** en aquesta sessió per manca de checkout privat complet en el contenidor. La CI del commit final s'ha de verificar separadament; cap resultat anterior es transfereix.

**Diagnòstic negatiu separat:** en la forma actual de FiscalRecipientIdentificationBoundary::toAeatIdentifier, un valor IDOtro de només U+00A0 supera trim ASCII, el filtre XML i la longitud; reproduït en PHP CLI amb les mateixes expressions. És una comprovació de la branca de validació de forma, **no una emissió real**; el flag internacional segueix OFF. Incidència i propietaris: dossier 06 d'UC-087.

**NO EXECUTAT:** test íntegre amb autoload del repositori, SQL/PDO real, HTTP/HMAC/TLS, Redsys, XML/AEAT, PDF/QR, SMTP i proves DEV/PRE/PROD.
