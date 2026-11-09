# UC-020b · Error PHP en registrar l'expedient documental (09/11/2026)

**Evidència d'entorn aportada:** WEB-DEV retorna `UC020B_EVIDENCE_NOT_CONFIRMED`, `phase=UC116_CASE`, `diagnostic=UC116_INTERNAL_REQUEST_REJECTED` amb referència `20cfaf3a7521bbdf`; al log privat PAY-DEV, `UC116_ENROLLMENT_FAILURE ref=297209e4597b4114 phase=UC020B_CASE_REGISTRATION reason=PHP_RUNTIME_FAILURE http=503` (09/11/2026 17:28:47). L'error anterior de JSON `UC116_ROLE_POLICY` s'ha superat.

## Interpretació segura
- La ruta PAY ja ha superat els trams `SIF_RUNTIME`, `UC116_ROLE_POLICY`, `UC116_AUTH_CONFIG`, `SIF_DATABASE`, `HMAC_AUTHENTICATION`, `ACTOR_AUTHORITY`, `PAYLOAD_VALIDATION`, `UC020B_FEATURE_GATES`, `UC020B_INTAKE_POLICY` i `WEB_READONLY_DATABASE`.
- `PHP_RUNTIME_FAILURE` és un `Error` de PHP **no classificat**, no una prova d'una classe concreta que falti. Podria ser `TypeError` (p. ex., política JSON tipada incorrectament), una classe/mètode absent al servidor FTP o un altre error de runtime; cal diagnòstic posterior per confirmar la causa.
- És possible que un reintent produís efectes parcials a `discount_validation` o a `discount_evidence_access_grant`. No es pot afirmar cap custòdia, ni executar POSTs nous amb nous tokens.

## Correccions de codi en aquest lot
1. `sif/config/uc020b-intake.php`: valida estructures JSON internes de `request_roles`, `pending_states`, `beneficiary_roles` i `rules[tipus].product_codes` **abans** d'entrar al servei. Els errors donen codis `UC020B_INTAKE_*_INVALID`, conservant política fail-closed; no infereix rols ni permet pagaments.
2. `sif/src/Service/Uc020bEnrollmentEvidenceBridge.php`: manté les mateixes barreres i valida arrays abans d'usar `in_array` o passar-los a un constructor amb paràmetre `array`. No crea cap expedient addicional ni relaxa la validació de curs.
3. `sif/src/Http/Uc116EnrollmentFailureDiagnostic.php`: classifica amb codis **constants** `PHP_TYPE_ERROR`, `PHP_CLASS_NOT_DEPLOYED`, `PHP_METHOD_NOT_FOUND`, `PHP_REQUIRED_FILE_MISSING`, `PHP_PARSE_ERROR` i els nous codis `UC020B_INTAKE_*_INVALID`. No escriu el missatge d'excepció, noms de classe, SQL, dades personals, payload ni HMAC en cap log o resposta.
4. `sif/config/pay-domain-deployment.json`: incorpora l'auxiliar `src/Http/Uc116EnrollmentFailureDiagnostic.php` al manifest de desplegament PAY; mancava en el manifest encara que existia a `main`.
5. Prova pura `sif/tests/run-uc020b-intake-policy-shapes-pure.php` sense BD/HTTP: política correcta, formes JSON incorrectes, classificació redactada, servei directe i manifest.

## Verificació i accions d'entorn
- **IMPLEMENTAT en branca:** codi de validació, registre i test; no activa secrets ni flags. **PROVAT LOCALMENT amb PHP 8.4.24:** `php -l` PASS a les còpies dels fitxers `sif/config/uc020b-intake.php` (Git blob `f00a1de384221029ba55753119af4f1c9e1042d2`) i `sif/src/Http/Uc116EnrollmentFailureDiagnostic.php` (Git blob `ce3e01091f07d91ea6445f3f05e4f8e18285e75f`), i **15/15** casos natius en un harness local sintètic (política bona/malformada, classificació segura). **PENDENT:** executar la suite completa versionada, lint del bridge i suite d'integració, HTTP, MySQL8 i release builder real. Aquestes proves no proven cap registre al hosting.
- **VERIFICAT AL HOSTING / DESPLEGAT:** no. La causa específica del `PHP_RUNTIME_FAILURE` anterior és encara indeterminada.
- Desplegar en bloc els fitxers de `main` afectats més els serveis PAY necessaris, amb arrel `pay-dev/htdocs/`; no copiar únicament `enrollment.php`.
- Abans de l'únic reintent controlat, consultar estat del mateix `ID_INSC` a `sif_dev.commercial_operation`, `discount_validation`, `discount_evidence` i grants; no crear ni modificar matrícules.
- Si el nou log dona `PHP_CLASS_NOT_DEPLOYED`, comprovar físicament per FTP `sif/src/Service/Uc020bEnrollmentEvidenceBridge.php`, `SensitiveDiscountPendingEnrollmentGuard.php`, `SensitiveDiscountCaseRegistrationService.php`, `SensitiveDiscountPendingReceiptIntegrity.php`, `SensitiveDiscountCommitAcknowledgement.php`, `SensitiveDiscountEconomicEffectGuard.php`, `src/autoload.php` i l'auxiliar `src/Http/Uc116EnrollmentFailureDiagnostic.php`.
- Si el log dona `UC020B_INTAKE_*_INVALID`, corregir només el **format** de la política aprovada. No substituir rols/beneficiaris ni regles comercials per exemples. Si dona `PHP_TYPE_ERROR` o un altre error, conservar el cas i investigar el punt concret abans de canviar cap dada.

**Decisions preservades:** `DEC-UC020B-PROVA-DOCUMENTAL-MATRICULA-2026-11-03-01`, `DEC-UC020B-CATALEG-UNIFICAT-CUSTODIA-2026-11-02-01`, `DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03`. Sense GO de custòdia, cobrament, facturació o producció.
