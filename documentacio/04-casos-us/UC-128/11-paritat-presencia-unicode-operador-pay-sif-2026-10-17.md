# UC-128 · Consolidació final del guard Unicode mínim amb criteri d'operador (17/10/2026)

> **VIGENT per al control de presència d'aquest increment de #945. SUPERADA PARCIALMENT** la formulació dels dossiers [09](09-reauditoria-presencia-unicode-i-fonts-2026-10-17.md) i [10](10-revalidacio-formularis-tipus-i-integracio-2026-10-17.md) que només es refereix a blancs i Unicode `Cf`. Es conserva tot l'històric i els resultats als seus SHAs; no es trasllada cap PASS a un blob posterior.

## Tall i decisió

- `main@04f2d65dadc08b91f0449bb32157fe5e251b5dd2`, encara sense l'increment UC-128. PR #945 propietària oberta/DRAFT, no fusionada i amb conflictes; SHA de branca abans d'aquesta evidència `dccc94ddda451f4c8f93869ec34bd69063e01e9b`.
- Decisions: `DEC-GOV-2026-10-11-01`, `DEC-PAY-BILLING-CONFIRM-2026-10-12-01` integrades a main; `DEC-UC128-MINIM-2026-10-16-01` documentada en #945. **No s'ha aprovat normalització postal avançada** ni habilitació internacional.
- Referència funcional de paritat: `sif/src/Service/InvoiceBeforePaymentFiscalConfirmation.php` de la [PR #944](https://github.com/orgmeriemprismacat-del/verifactu/pull/944), blob `688275023643acfe3f191aaae71b54af56bd22a3`, ja exigia presència real mitjançant `/[^\p{Z}\p{C}]/u`.

## Defecte reproduït i reparació

El control de #945 `/[^\s\p{Cf}]/u` ja denegava separadors Unicode i formats invisibles, però un camp fiscal fet només amb U+E000 (**private-use**, categoria Co) o U+0378 (**no assignat**, categoria Cn) encara era acceptat per la comprovació de visibilitat. El contrast a PHP 8.4.24 ha reproduït aquest comportament i ha demostrat que el criteri existent a #944 rebutja aquestes dues formes sense rebutjar `Àlaba / Araba`.

Sense introduir un servei geogràfic ni canviar el significat de les dades, les dues fronteres de #945 exigeixen **UTF-8 vàlid i almenys un caràcter fora de les categories Unicode Z (separadors) i C (control/format/ús privat/no assignat)**. També s'aplica a la província quan el país és ES. Les dades textuals visibles es mantenen tal com les declara el receptor; no hi ha normalització CP–població ni migració.

| Codi/prova de la mateixa PR #945 | SHA blob nou | Commit publicat |
| --- | --- | --- |
| `web/inc/CourseBillingConfirmation.php` | `0d1583c88542a43b3bdd053fdf92940f9bbb510f` | `6e139de04a5d130aabdfcfdd2a261a91bfd493db` |
| `sif/src/Service/CourseBillingConfirmationPolicy.php` | `54aa7831202ecae7cb45bd1eefbd03c6324bacb9` | `c9951b4c15351fb1ea87a36def306c1c8ee26596` |
| `web/tests/uc128_billing_minimum_test.php` | `0a8144f7fb5aaafcd78e9fba3636f614d9683deb` | `b155e4722728293bb47c4d3ba9a90ceaa43cd0fb` |
| `sif/tests/run-uc128-fiscal-address-pure.php` | `f7876ecb318d8ec651fb4d938f8446ec2dd7f741` | `8ea5f5dd86b964eb81440e29e54ceb2abccdb240` |
| `sif/tests/run-uc128-delegated-fiscal-address-pure.php` | `ba888b2c5c0af9d4c3c59ca362c3a909cbb50c97` | `4cd1a1a7f6930f0248f711d3ae89caaf154244ff` |
| `web/tests/uc128_form_recovery_test.py` | `69973a5120c6d4bc83a159d77aa2e6042045ba1f` | `dccc94ddda451f4c8f93869ec34bd69063e01e9b` |

Ara es preparen **43 PAY**, **45 SIF**, **123 delegats GRUP/PACK/REGAL** i **186 verificacions de render dels quatre formularis PHP reals**. S'hi inclouen els casos anteriors, blanc Unicode, U+200B/U+202E/U+FEFF, U+E000/U+0378, arrays als identificadors opcionals i els controls 422/409/nonce existents.

## Recorregut i dependències sense canvis de propietat

1. WEB origina matrícula i preomple dades acadèmiques; no equival a adreça fiscal verificada d'una empresa. Els candidats de `poblacions_validar` no són postalment certificats.
2. PAY CURS/GRUP/PACK/REGAL exigeix validació d'abast i sessió; dades de receptor fiscal editables, documents condicionals, control de presència Unicode, CSRF i nonce prepagament. Identificació fiscal amb tipus POST incorrecte: 409 sense editor. Dades textuals corregibles legítimes: 422 editable sense nonce.
3. PAY→SIF signat torna a validar receptor, pagador declarat i `confirmed_at`. `RedsysCoursePaymentIntentService` col·loca `confirmed_billing` al context i el conserva en el snapshot de la nova intenció. El worker utilitza el snapshot congelat; dades divergents requereixen conciliació, mai un UPDATE de `BILLING_*`.
4. L'emissor general, `InvoiceRepository`, PDF/QR, registre fiscal, cues AEAT i avisos són continuacions dependents. **No hi ha prova E2E del circuit en aquesta auditoria.**
5. El constructor `LegacyCourseInvoicePayloadBuilder` encara contempla fallback d'inscripció si no hi ha `confirmed_billing`; l'entrada de nova intenció CURS aporta confirmació, però la via pública legacy `RedsysCourseInvoiceService::issueFromValidatedNotification` encara obté un snapshot legacy directament. Cal inventariar els seus consumidors actuals i decisió de compatibilitat abans de canviar-la; no s'ha habilitat cap emissió directa nova.

**Bloqueig aliè encara vigent:** #1003 PACK està **tancada sense fusió**; main conserva `PackBillingConfirmation::confirm()` amb normalització prèvia al CSRF. La solució s'ha de recuperar sense competir amb la font #1003. Les PR #944/#852/#942/#856/#885 requereixen conciliació de versions i permisos, no són codi integrat simplement perquè siguin consultables.

## Proves i límits de tancament

- **PHP 8.4.24 executat local:** `php -l` + patró de presència Unicode aïllat, **15/15 PASS**, incloent el control negatiu antic que acceptava Unicode Co/Cn i el nou que el rebutja. `php -l` + contracte de forma POST opcional fiscal aïllat **12/12 PASS**. No són proves del checkout íntegre.
- **Revisió estàtica PASS:** sis blobs de codi i proves rellegits, dues ocurrències del patró Unicode general per cada validador, absència de l'antic, 43/45/123/186 preparats.
- **NO EXECUTAT sobre aquests SHAs:** els quatre runners complets, `php -l` de totes les classes/plantilles versionades, proves Node CSP, CI acreditada al HEAD nou, MySQL, concurrència, HMAC/HTTP/CSRF reals, Redsys/callback/worker, documents/AEAT, SMTP o hosting. Les proves d'entorn es mantenen ajornades fins a la fase autoritzada.
- [Evidència de proves del lot](../../05-proves-i-evidencies/UC-128/2026-10-17-unicode-categories-parity.json).

**Estat:** correcció executora i proves publicades a #945, sense desplegament ni integració a main. **UC-128 continua PARCIAL / NO-GO** pels propietaris externs, versions incompatibles, contractes fiscals/variacions encara no validats i proves exactes no executades. La fase postal avançada està **AJORNADA EXPRESSAMENT**, sense canviar-ne l'acord.
