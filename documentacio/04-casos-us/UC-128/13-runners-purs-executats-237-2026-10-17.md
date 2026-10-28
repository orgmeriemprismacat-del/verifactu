# UC-128 · 237 verificacions PHP executades als runners purs reals (17/10/2026)

> **Darrer tall provat del lot #945. SUPERADA PARCIALMENT** la qualificació dels runners PAY/SIF/GRUP/PACK/REGAL dels dossiers [11](11-paritat-presencia-unicode-operador-pay-sif-2026-10-17.md) i [12](12-pagador-visible-recuperacio-pack-i-limits-2026-10-17.md) com a completament «NO EXECUTATS». Els tres runners executats aquí ja tenen sortides PASS, amb les dependències UC-087 explícitament doblades. **No queda SUPERADA** la manca de proves del render complet de quatre pàgines ni de l'HTTP/BD/E2E.

## Abast de la prova real

S'ha reconstruït localment un checkout **reduït i temporal**, a partir del text retornat per GitHub de la branca propietària `audit/uc-128-postal-boundary-20261016`. Per a cada fitxer de codi i runner sota prova, `git hash-object` de la còpia local coincideix **exactament amb el blob GitHub** de la taula. PHP CLI **8.4.24**; `php -l` dels fitxers PHP carregats: **PASS**. No s'ha muntat el repositori complet, ni es disposa de BD/HTTP/banc/hosting.

Les dependències de **normalització d'identificador fiscal UC-087**, així com l'autoload i excepció SIF del microcheckout, són **dobles declarats**: només deixen passar el NIF de les fixtures ES i normalitzen el país a majúscules, amb estats d'excepció 422/409. En el smoke PAY, també es dobla `CourseCheckoutToken::verify` amb token i expiració sintètics. **Això no valida els controls reals de UC-087, HMAC, sessió HTTP, AEAT o permisos**, però sí executa els cossos exactes dels confirmadors i les polítiques UC-128 i les seves regressions.

| Runner real | Executable real versionat | Resultat PHP8.4.24 |
| --- | --- | --- |
| `web/tests/uc128_billing_minimum_test.php` · `0a8144f7fb5aaafcd78e9fba3636f614d9683deb` | `web/inc/CourseBillingConfirmation.php` · `c91e490124bf0051c9eaaa41a951ab7ca28d73ec` | **43/43 PASS** |
| `sif/tests/run-uc128-fiscal-address-pure.php` · `996be42d87c3efd15b57a209286279f8266d0fbb` | `CourseBillingConfirmationPolicy.php` · `27795cd91ae785bb4b99997005a4603337db45bb` | **49/49 PASS** |
| `sif/tests/run-uc128-delegated-fiscal-address-pure.php` · `024ddf949ddb21496bd5b37f8a9fd397b7b3d460` | Polítiques exactes GRUP `4f72bc340213c59d8e30752d934011b76a203d53`, PACK `6dafe6755e24ff038c8bc0b8918f0033c7c91978` i REGAL `2aa8ed63877c8d355dd9ed0537ac7289833ef8ba`, delegant a `CourseBillingConfirmationPolicy` | **135/135 PASS** |
| `web/tests/uc128_pay_session_smoke_no_db.php` · `5c64e55980978f1491615f990ef07354da61d458` | `web/inc/CourseBillingConfirmation.php` exacte, token sintètic; nova regressió publicada a #945 | **10/10 PASS** |

**TOTAL:** **237/237 PASS executats** sobre PHP de l'UC-128 amb els dobles anteriors. No sumar aquests casos a les 15+12+8 proves de fragments regex/POST, perquè part del contracte es repeteix. Les proves negatives verificades inclouen dades visibles/Unicode (NBSP, bidi, private-use, no assignats), província ES obligatòria, noms de pagador només invisibles, coincidència del receptor/pagador/scope congelats i rebuig de reintents divergents. El nou smoke també fa exercicis reals de **sessió PHP, CSRF fals davant província incorrecta, 422 corregible amb CSRF legítim, nonce vàlid, recuperació congelada i nonce diferent denegat**, amb token de prova.

## Automatització preparada

El test nou `web/tests/uc128_pay_session_smoke_no_db.php` s'ha afegit a `.github/workflows/uc128-minimum-fiscal-address.yml` (blob `0b26b094e409f0d49015297df153ad2e8b3c8e20`) com a pas de sintaxi i execució en la matriu PHP 8.2/8.4. **CI GitHub Actions al nou HEAD: NO acreditada**, no s'ha inferit que el workflow hagi arribat a executar passos.

[Evidència JSON dels 237 PASS, fitxers i dobles](../../05-proves-i-evidencies/UC-128/2026-10-17-runners-php84-237-pass.json).

## Estat dels casos pendents

- `python3 web/tests/uc128_form_recovery_test.py`: **206 comprovacions preparades, NO EXECUTADES**, exigeixen la reconstrucció completa de les quatre plantilles, tokens/sessions reals, lectors i BD doblats, i la política de classificació fiscal completa UC-087.
- `web/tests/uc087_checkout_identity_test.php`, test Node CSP i els altres regressors existents: **NO EXECUTATS en aquest tall**, els PASS històrics només corresponen a SHAs anteriors.
- Connexió PHP/WEB/PAY real, TLS/CSRF/HMAC navegador, MySQL/locks i reintents, Redsys/callback/worker, PDF/QR/XML/AEAT, SMTP i hosting: **NO EXECUTAT**, proves d'entorn ajornades expressament.
- **Defecte PACK no resolt:** la PR #1003 tancada sense fusionar havia assumit `web/inc/PackBillingConfirmation.php`, que encara normalitza camps fiscals abans de verificar CSRF; #945 no duu cap còpia competidora d'aquest fitxer. Defecte, fitxer i criteris 409/422 comunicats al [comentari propietari](https://github.com/orgmeriemprismacat-del/verifactu/pull/1003#issuecomment-6226528600).
- Dependències fiscals i de transport no fusionades: #944/#852/#942/#856 (i cursos/altres circuits propis); `LegacyCourseInvoicePayloadBuilder` manté un fallback d'inscripció quan no hi ha `confirmed_billing` i exigeix auditoria de consumidors / regla de compatibilitat abans de tocar-lo.
- **Normalització postal avançada país–CP–població:** AJORNADA EXPRESSAMENT per decisió funcional; no s'ha creat ni activat un normalitzador/servei geogràfic.

**Consolidació publicada només a la PR #945, no a `main`. Estat de la fase mínima dins d'aquests guards: codi + proves pures executades parcialment i PASS. Estat GLOBAL UC-128: PARCIAL / NO-GO** per la resta de dependències i l'autorització d'integració/proves. Sense merge, rebase, FTP, desplegament, migracions de BD, dades productives, secrets ni flags.
