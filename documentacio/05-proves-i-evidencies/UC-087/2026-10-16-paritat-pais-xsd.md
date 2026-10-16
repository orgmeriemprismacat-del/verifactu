# UC-087 · Paritat de països amb XSD AEAT — 2026-10-16

**Estat:** contracte XSD de codis de país implementat **només a la PR #942**; no és homologació fiscal de documents estrangers, ni desplegament.

## Causa, fonts i criteri

La versió inicial de `FiscalRecipientIdentificationBoundary::country()` acceptava qualsevol combinació de dues lletres majúscules, incloses `ZZ` o `UK`. Però el tipus `CountryType2` del fitxer local i versionat `sif/resources/aeat/SuministroInformacion.xsd` és una **enumeració tancada de 246 codis**, no un patró de dues lletres. Això podia deixar passar dades que el validador XML/XSD rebutjaria més endavant.

- XSD inspeccionat: Git blob `4f1dff055944561b500db64d4a31921ae15a31d4`; enumeració `CountryType2` amb 246 codis diferents. Inclou `FR`, `ES`, `GB` i `QU`, però **no** `ZZ` ni `UK`.
- `sif/src/Aeat/AeatRecipientCountryCatalog.php` **nou**: llista invariable generada exactament d'aquella enumeració. Git blob `9a52221e441f0cf5f36d7eec1af5ab4cbb5a2180`.
- `sif/src/Service/FiscalRecipientIdentificationBoundary.php` **adaptat**: ara utilitza el catàleg per validar `billing.country` i `billing.id_country`, sense deduir el tipus de document pel país ni tocar el valor ES per defecte. Blob `ae6dfc74f81880e7cdc706b60637555e69d6e57e`.
- `sif/tests/run-uc087-country-xsd-no-db.php` **nou**: compara la llista amb `CountryType2` del XSD i prova països admesos/no admesos i un NIF espanyol amb domicili francès. Blob `3254b704caab01814673ac1e3bcecde4ae25e0f8`.
- `.github/workflows/uc087-recipient-no-db.yml`: afegeix lint i execució del nou runner a la suite pura, sense MySQL, xarxa, credencials ni efectes fiscals.

## Proves executades localment

Entorn: PHP **8.4.24** CLI, carpeta temporal de proves `/mnt/data/uc087-local`. Els fitxers PHP del catàleg, guard i runner local han passat comprovació **byte a byte via Git blob SHA** amb els tres fitxers realment publicats a la PR.

| Prova | Resultat | Abast |
|---|---|---|
| `php -l sif/src/Aeat/AeatRecipientCountryCatalog.php` | **PASS** | Sintaxi classe catàleg |
| `php -l sif/src/Service/FiscalRecipientIdentificationBoundary.php` | **PASS** | Sintaxi guard actual |
| `php -l sif/tests/run-uc087-country-xsd-no-db.php` | **PASS** | Sintaxi del runner |
| `php sif/tests/run-uc087-recipient-no-db.php` | **22/22 PASS** | Guard pur existent sobre la nova classe de catàleg |
| `php sif/tests/run-uc087-country-xsd-no-db.php` | **9/9 PASS** | Paritat i codis, executat localment contra **extracte fidel de les 246 enumeracions consultades**, no el fitxer XSD íntegre |
| Test complet `run-uc087-aeat-mapper-no-db.php` amb XML oficial | **NO EXECUTAT** | El checkout local no conté encara mapper, record factory ni tots els XSD |
| MySQL, Redsys, PDF/QR, AEAT real, HTTP, entorns | **NO EXECUTAT** | Dependències posteriors i proves d'entorn ajornades |

**Qualificació important:** la paritat local es prova contra una còpia sintètica que conté **només** la subsecció `CountryType2` extreta del XSD oficial verificat a GitHub. El workflow versionat prova la paritat sobre el XSD íntegre quan el runner remot executi passos. No equiparar això a prova de validació completa de XML ni a legalitat fiscal.

**Verificació CI posterior al commit de documentació:** run `38838981028`, job `116774438494`: `conclusion=failure`, `steps=[]`; **FAIL d'infraestructura, NO EXECUTAT** el runner remot. El PASS local de 22/22 i 9/9 és separat i no substitueix cap evidència de CI, MySQL ni hosting.

## Riscos que es mantenen

Aquest control només impedeix codis país que el XSD no reconeix. **No verifica el DNI/NIF de manera semàntica**, ni aprova els codis de tipus `02..06` per a l'operació comercial, ni resol la captura condicional de `id_type` i `id_country` reservada a UC-128/#945. El país de residència i país del document continuen independents. El flag `SIF_UC087_IDOTRO_ISSUANCE_ENABLED` segueix **OFF**, no s'ha activat.

**PR:** https://github.com/orgmeriemprismacat-del/verifactu/pull/942 — cap merge, FTP, migració, desplegament o canvi d'entorn.
