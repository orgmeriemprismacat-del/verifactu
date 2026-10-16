# UC-012 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-012.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-012-morositat-reclamacio.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 2 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

DebtClaimPolicy avalua la regla de reclamació; el productor específic prepara notificació quan correspon; ClaimPaymentService registra separadament un ingrés ja rebut contra factura existent. L'avís no és cobrament.

DebtClaimPolicy i serveis existeixen. debt-claims/manage.php i claim-payments/register.php retornen 503 incondicional; HMAC i rols del cos posterior són inabastables.

**Fragment PHP localitzat:** [DebtClaimPolicy::evaluate()](../../../sif/src/Service/DebtClaimPolicy.php#L43). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### intranet/ClaimLegacyMutationGuard.php

[Codi local](../../../intranet/ClaimLegacyMutationGuard.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [26](../../../intranet/ClaimLegacyMutationGuard.php#L26) | `public static function assertAllowed($user, $intranet, string $stage): void` |
| [28](../../../intranet/ClaimLegacyMutationGuard.php#L28) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [38](../../../intranet/ClaimLegacyMutationGuard.php#L38) | `LegacyInvoiceMutationAuthorization::assertSameOrigin();` |
| [40](../../../intranet/ClaimLegacyMutationGuard.php#L40) | `LegacyInvoiceMutationAuthorization::assertCanEdit(` |

### intranet/IntranetMutationCsrf.php

[Codi local](../../../intranet/IntranetMutationCsrf.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [12](../../../intranet/IntranetMutationCsrf.php#L12) | `private const SESSION_KEY = '_sif_intranet_mutation_csrf';` |
| [37](../../../intranet/IntranetMutationCsrf.php#L37) | `if (strtoupper((string) ($server['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [46](../../../intranet/IntranetMutationCsrf.php#L46) | `&#124;&#124; !hash_equals($entry['token'], $header)) {` |

### intranet/LegacyInvoiceMutationAuthorization.php

[Codi local](../../../intranet/LegacyInvoiceMutationAuthorization.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [5](../../../intranet/LegacyInvoiceMutationAuthorization.php#L5) | `public static function assertCanEdit($user, $intranet, string $page = '/alumnes/factura/'): void` |
| [20](../../../intranet/LegacyInvoiceMutationAuthorization.php#L20) | `public static function assertSameOrigin(): void` |

### intranet/js/uc012-claim-batch-result.js

[Codi local](../../../intranet/js/uc012-claim-batch-result.js) · `CLIENT_JS` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

Sense senyals de control d’accés extrets en aquest fitxer. Això no prova l’absència d’un control extern o delegat.

### intranet/js/uc012-claim-http-contract.js

[Codi local](../../../intranet/js/uc012-claim-http-contract.js) · `CLIENT_JS` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

Sense senyals de control d’accés extrets en aquest fitxer. Això no prova l’absència d’un control extern o delegat.

### sif/public/api/claim-payments/register.php

[Codi local](../../../sif/public/api/claim-payments/register.php) · `HTTP` · `BLOQUEJAT_503`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No arriba a autenticació ni a mutació: resposta incondicional 503.

**Sessió/CSRF:** No aplicable al stub terminal; controls posteriors inabastables.

**Abast/autorització:** El codi posterior al retorn no acredita un circuit disponible.

| Línia | Evidència local (posterior al retorn inabastable quan pertoqui) |
| --- | --- |
| [6](../../../sif/public/api/claim-payments/register.php#L6) | `http_response_code(503);` |
| [43](../../../sif/public/api/claim-payments/register.php#L43) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [65](../../../sif/public/api/claim-payments/register.php#L65) | `))->authenticate(` |
| [78](../../../sif/public/api/claim-payments/register.php#L78) | `$manageRoles = (array) ($claimConfig['manage_roles'] ?? []);` |
| [308](../../../sif/public/api/claim-payments/register.php#L308) | `(array) ($debtClaimConfig['manage_roles'] ?? [])` |

### sif/public/api/debt-claims/manage.php

[Codi local](../../../sif/public/api/debt-claims/manage.php) · `HTTP` · `BLOQUEJAT_503`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No arriba a autenticació ni a mutació: resposta incondicional 503.

**Sessió/CSRF:** No aplicable al stub terminal; controls posteriors inabastables.

**Abast/autorització:** El codi posterior al retorn no acredita un circuit disponible.

| Línia | Evidència local (posterior al retorn inabastable quan pertoqui) |
| --- | --- |
| [7](../../../sif/public/api/debt-claims/manage.php#L7) | `http_response_code(503);` |
| [33](../../../sif/public/api/debt-claims/manage.php#L33) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [55](../../../sif/public/api/debt-claims/manage.php#L55) | `))->authenticate(` |
| [90](../../../sif/public/api/debt-claims/manage.php#L90) | `(array) ($claimConfig['manage_roles'] ?? []),` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [DebtClaimPolicy](../../../sif/src/Service/DebtClaimPolicy.php#L9) | [version](../../../sif/src/Service/DebtClaimPolicy.php#L27), [evaluate](../../../sif/src/Service/DebtClaimPolicy.php#L43) | `a51bb9743663cb713b701d955b72a5537bed836988eaedf680e0e7e15829d8ca` |
| [DebtClaimNotificationService](../../../sif/src/Service/DebtClaimNotificationService.php#L10) | [enqueue](../../../sif/src/Service/DebtClaimNotificationService.php#L17) | `c9f5d7b084844694f2ccb7ff8b2316fa52126f81123b4334156330810b3a9ef1` |
| [ClaimPaymentService](../../../sif/src/Service/ClaimPaymentService.php#L8) | [registerByUuid](../../../sif/src/Service/ClaimPaymentService.php#L17), [registerByNumVisible](../../../sif/src/Service/ClaimPaymentService.php#L32), [registerByUuidInTransaction](../../../sif/src/Service/ClaimPaymentService.php#L47), [registerByNumVisibleInTransaction](../../../sif/src/Service/ClaimPaymentService.php#L66) | `05665b7907081a4c9d75093b3382880bb9db3ab9482071cbf64363e80f7f1d24` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
