# UC-006 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-006.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-006-devolucio-saldo-compensacio.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 6 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

Els coordinadors de baixa/canvi resolen estat i decisió; els executors econòmics invoquen devolució, saldo o compensació segons el pla i la procedència dels fons; la fase acadèmica requereix resultat autoritzat, no només pla PLANNED.

Hi ha 6 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [CourseChangeEconomicExecutionService::execute()](../../../sif/src/Service/CourseChangeEconomicExecutionService.php#L24). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### intranet/SifInternalApiClient.php

[Codi local](../../../intranet/SifInternalApiClient.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

Sense senyals de control d’accés extrets en aquest fitxer. Això no prova l’absència d’un control extern o delegat.

### intranet/ajax/alumnes/sifCobramentCompartit.php

[Codi local](../../../intranet/ajax/alumnes/sifCobramentCompartit.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [14](../../../intranet/ajax/alumnes/sifCobramentCompartit.php#L14) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [30](../../../intranet/ajax/alumnes/sifCobramentCompartit.php#L30) | `LegacyInvoiceMutationAuthorization::assertSameOrigin();` |
| [31](../../../intranet/ajax/alumnes/sifCobramentCompartit.php#L31) | `LegacyInvoiceMutationAuthorization::assertCanEdit(` |

### intranet/alumnes-pagaments-compartits.php

[Codi local](../../../intranet/alumnes-pagaments-compartits.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [15](../../../intranet/alumnes-pagaments-compartits.php#L15) | `LegacyInvoiceMutationAuthorization::assertCanEdit(` |
| [18](../../../intranet/alumnes-pagaments-compartits.php#L18) | `$csrf = IntranetMutationCsrf::token('shared_receipt');` |
| [49](../../../intranet/alumnes-pagaments-compartits.php#L49) | `<main id="shared-receipt-page" data-csrf="<?= htmlspecialchars($csrf, ENT_QUOTES &#124; ENT_SUBSTITUTE, 'UTF-8') ?>">` |

### intranet/js/alumnes-pagaments-compartits.js

[Codi local](../../../intranet/js/alumnes-pagaments-compartits.js) · `CLIENT_JS` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [57](../../../intranet/js/alumnes-pagaments-compartits.js#L57) | `'X-CSRF-Token': page.dataset.csrf` |

### sif/public/api/course-changes/manage.php

[Codi local](../../../sif/public/api/course-changes/manage.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [40](../../../sif/public/api/course-changes/manage.php#L40) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [62](../../../sif/public/api/course-changes/manage.php#L62) | `))->authenticate(` |
| [116](../../../sif/public/api/course-changes/manage.php#L116) | `(array) (($config['course_change'] ?? [])['write_roles'] ?? []),` |

### sif/public/api/enrollment-cancellations/manage.php

[Codi local](../../../sif/public/api/enrollment-cancellations/manage.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: manage_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [42](../../../sif/public/api/enrollment-cancellations/manage.php#L42) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [67](../../../sif/public/api/enrollment-cancellations/manage.php#L67) | `))->authenticate(` |
| [88](../../../sif/public/api/enrollment-cancellations/manage.php#L88) | `$cancellationConfig['manage_roles'] ?? []` |
| [106](../../../sif/public/api/enrollment-cancellations/manage.php#L106) | `assertCancellationRole(` |
| [136](../../../sif/public/api/enrollment-cancellations/manage.php#L136) | `assertCancellationRole($actor, $manageRoles, 'manage');` |
| [312](../../../sif/public/api/enrollment-cancellations/manage.php#L312) | `function assertCancellationRole(` |

### sif/public/api/payments/bank-receipt.php

[Codi local](../../../sif/public/api/payments/bank-receipt.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: reconcile_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [27](../../../sif/public/api/payments/bank-receipt.php#L27) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [49](../../../sif/public/api/payments/bank-receipt.php#L49) | `))->authenticate(` |
| [74](../../../sif/public/api/payments/bank-receipt.php#L74) | `(array) ($config['payments']['reconcile_roles'] ?? [])` |

### sif/public/api/payments/register.php

[Codi local](../../../sif/public/api/payments/register.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [29](../../../sif/public/api/payments/register.php#L29) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [53](../../../sif/public/api/payments/register.php#L53) | `))->authenticate(` |
| [93](../../../sif/public/api/payments/register.php#L93) | `(array) ($config['payments']['write_roles'] ?? [])` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [CourseChangeEconomicExecutionService](../../../sif/src/Service/CourseChangeEconomicExecutionService.php#L10) | [execute](../../../sif/src/Service/CourseChangeEconomicExecutionService.php#L24) | `c8d7efc3b8649ac4a9a791ace5353b4e98fa47f0f26276c0471d925b64a08f36` |
| [EnrollmentCancellationExecutionService](../../../sif/src/Service/EnrollmentCancellationExecutionService.php#L14) | [execute](../../../sif/src/Service/EnrollmentCancellationExecutionService.php#L32) | `c0961258979c681df21d2648cb95579371c017642e271a28475095c4683cf33f` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
