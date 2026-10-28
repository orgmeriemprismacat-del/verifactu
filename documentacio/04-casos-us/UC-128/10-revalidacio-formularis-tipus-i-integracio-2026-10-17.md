# UC-128 · Revalidació de formularis PAY, tipus d'identificació i integració (17/10/2026)

> **VIGENT PER AQUEST INCREMENT de #945. SUPERADA PARCIALMENT** la revisió 09 respecte de l'absència d'una defensa explícita als camps POST d'identificació fiscal opcionals; manté tota l'evidència històrica i la seva distinció de SHA. **NO declaració de UC acabada.**

## Tall, governança i propietat

- Repositori `orgmeriemprismacat-del/verifactu`. `main@04f2d65dadc08b91f0449bb32157fe5e251b5dd2`. PR #945 (DRAFT, amb conflictes, no fusionada), pre-dossier `f7a18f7fbb3b389f2ba42748d8de700f56986214`.
- Instruccions consultades: `AGENTS.md`, DEC-GOV-2026-10-11-01, DEC-PAY-BILLING-CONFIRM-2026-10-12-01 de main; DEC-UC128-MINIM-2026-10-16-01 és candidata en #945, **no registrada encara a main**.
- Els propietaris #944 i #852 continuen oberts per a operador/transport i emissor; #942 per a ID fiscal/IDOtro, #856 per a multireceptor i #885 per a compra CURS. **#1003 PACK està TANCADA SENSE MERGE**, el seu confirmador no està integrat. No s'ha incorporat cap delta rival de #1003 a #945.
- L'ajornament **expressament acordat** del catàleg/normalitzador CP–població, font versionada, propostes i propagació especialitzada es manté. No hi ha cap nova regla fiscal, cap accés extern ni cap escriptura a `original/`, `codi-drive/`, `BILLING_*` o esquema SQL.

## Defecte concret i correcció implementada

Els quatre formularis PHP de `web/pagina_confirmar_facturacio_{automatic,grup,pack,regal}.php` copiaven `billing_id_type` i `billing_id_country` de `$_POST` sense confirmar que fossin text. Amb una petició manipulada (`billing_id_country[]=FR`, per exemple) el normalitzador de receptor ja bloquejava l'emissió, però l'excepció podia classificar-se com a error fiscal **422 editable**. L'editor de recuperació reutilitzava la dada en forma d'array i podia causar avisos o representació enganyosa; la verificació fiscal correcta no justifica retornar dades de POST amb un tipus inesperat al formulari.

Ara les quatre rutes **rebutgen el tipus incorrecte abans de copiar-lo a `$input`/`$fields`**, amb una excepció no recuperable `BILLING_IDENTIFICATION_POST_MALFORMED`. La frontera externa respon **409** (sense pàgina editable ni nonce). Amb cadenes legítimes, el recorregut existent de confirmació, CSRF, 422 corregible, resum escapat, nonce i SIF és inalterat. Els casos de país estranger continuen subjectes al gate UC087/IDOtro; no s'ha activat cap flag.

| Fitxer en #945 | Blob SHA final revisat | Commit d'executable |
| --- | --- | --- |
| `web/pagina_confirmar_facturacio_automatic.php` | `d66bce31ffb94a5c61ebc5db0b432042ffd9466f` | `7a2975b38a3a38119243cd65eb3f42c5628f582b` |
| `web/pagina_confirmar_facturacio_grup.php` | `a63c4d047a856c371361296aaa54b3ef48bfb932` | `481404433d131f64ef3313737b55702e75e42039` |
| `web/pagina_confirmar_facturacio_pack.php` | `69362d46de9d14461e8945f8796f471625722b94` | `c4871525db0eede77258bcebd4290a77d9e18893` |
| `web/pagina_confirmar_facturacio_regal.php` | `0b9fa81bb4d0fdffd0900c366824b797b3b4461b` | `0a6c415927d01bb8ff306f83b97eb7b484d39e62` |
| `web/tests/uc128_form_recovery_test.py` | `41236d7e84db65674fe8d176c5011a5abd66ecf1` | `acf3d2be0a019bfe1428686eb1732e61549b0ec0`, `66aaa23fc82f68dffe4b109755b5f2f823918354`, `f7a18f7fbb3b389f2ba42748d8de700f56986214` |

La regressió Python existent prepara **8 controls nous** de POST-array (dos camps × quatre variants), més **28 controls nous** d'Unicode invisible als formularis reals (tres valors de província i quatre camps obligatoris per variant). Conserva les 110 assercions preparades prèviament: **146 comprovacions totals PREVISTES, NO EXECUTADES sobre l'HEAD nou**. El número de la sortida del runner és només l'expectativa codificada.

## Recorregut i recuperació encara vigents

1. Entrada WEB i lectors autoritatius: matrícula/inscripcions, pagador declarat i receptor fiscal diferenciat. `poblacions_validar` recull només dades candidates, no certificats postals.
2. PAY: cada pantalla accepta **POST** a host/flag autoritzat; token i abast, CSRF i sessió; captura de `billing_*` i tipat opcional d'identificació; normalització UTF-8/presència i confirmació humana. Només després, crea nonce per a l'operació comercial aprovada.
3. SIF: API signada i polítiques `CourseBillingConfirmationPolicy`/delegades; comparació del receptor/pagador, `confirmed_at`, abast i `confirmed_billing` congelats. Dades diferents davant un intent PENDING `DS_ORDER` → conflicte i reconciliació, no mutació.
4. Després del callback/worker: el constructor fiscal conserva `confirmed_billing` quan existeix, `InvoiceRepository` persisteix les dades `BILLING_*` immutables i alimenta registres/cua; notificació postcommit. Aquest lot no ha executat aquests serveis, ni documents/PDF/QR/XML/AEAT o SMTP.
5. Error corregible amb CSRF autoritzat → **422 editable**, mantenir dades escapades, sense nonce/càrrec/factura; token/scope/caducitat/CSRF fals → **409**; identificació amb tipus JSON/POST inesperat → **409**; dades fiscals invisibles Unicode → 422 **només amb CSRF vàlid** als tres confirmadors ja corregits.
6. **PACK és l'excepció pendent:** `web/inc/PackBillingConfirmation.php` de main i la candidata tancada #1003 encara fan `normalize()` **abans de** la comprovació CSRF, i poden retornar 422 davant CSRF fals amb dada corregible. #945 no modifica aquest fitxer; cal recuperar la correcció en el seu front abans de GO.
7. Intenció/ordre congelada o factura emesa: no canviar `DS_ORDER`, snapshot, `BILLING_*` ni PDF. UC-112 determina reús/caducitat; UC-120/074/005 classifiquen correccions posteriors. `LegacyCourseInvoicePayloadBuilder` manté un fallback a dades d'inscripció si manca confirmació: cal demostrar que l'entrada canònica amb intenció signada sempre la aporta abans d'afirmar cobertura universal.

## Matriu comparativa de procedència

Es manté la matriu exacta del [dossier 09](09-reauditoria-presencia-unicode-i-fonts-2026-10-17.md): `web/ajax/enviarInscripcio.php` ja consolidat i diferent legítimament de codi-drive/original; endpoint antic d'edició de factura INTRA substituït a main per `410` sense escriptura; confirmadors i 4 pàgines moderns absents de les rutes històriques; guard UC087 sincronitzat amb #942 per SHA. Les quatre pàgines d'aquest increment són **ADAPTADES EN BRANCA** i pendents de promoció; cap restauració indiscriminada ni promoció de document històric.

## Proves: separació obligatòria

- **PASS executat local aïllat:** PHP 8.4.24, `php -l` i programa de contracte Unicode: **13/13**; `php -l` i contracte d'entrada opcional fiscal tipada: **12/12** (arrays denegats i cadenes correctes acceptades). Són còpies mínimes dels fragments de guarda, **no** execució del codi complet del repositori.
- **PASS revisió estàtica GitHub:** 4/4 fitxers de pàgines recuperats pels SHA de la taula amb `is_string`, manteniment d'`htmlspecialchars(... ENT_QUOTES | ENT_SUBSTITUTE ...)` i `::confirm`; runner conté negatives dels dos POST opcionals, formats Unicode, l'antiga bateria i un total declarat 146.
- **NO EXECUTAT a l'HEAD actual:** `python3 web/tests/uc128_form_recovery_test.py` (**146 preparades**), runners PAY/SIF 33/35/93, PHP lint exacte de les pàgines completament renderitzades, regressions UC014/GRUP/PACK/REGAL, Node CSP complet i Actions acreditades. No heretar els resultats dels SHAs previs.
- **Proves d'entorn expressament ajornades:** MySQL/locks, HTTPS/TLS/sessió/CSRF/HMAC reals, Redsys/callback/worker, PDF/QR/XML/AEAT, SMTP, hosting i E2E. Mantenir-les fora de la qualificació del codi actual.

[**Evidència JSON: proves executades vs preparades**](../../05-proves-i-evidencies/UC-128/2026-10-17-post-shape-and-render.json).

**Estat:** increment funcional publicat en #945; conflictes d'integració amb main i defecte PACK no resolt, a més de cobertura fiscal transversal i proves pendents. La fase postal avançada segueix **AJORNADA**, no és una implementació autoritzada ara. **UC-128 PARCIAL / NO-GO**; cap merge, rebase, desplegament, FTP, SQL, dades reals, secrets o flags.
