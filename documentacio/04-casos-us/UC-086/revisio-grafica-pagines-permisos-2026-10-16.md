# UC-086 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-086.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-086-auditar-accio-pagament.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 6 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

PaymentActionGateway desa REQUESTED, executa operació i terminal dins transacció i intenta FAILED en error; si falla aquesta última auditoria conserva l'error original, sense garantir event FAILED o incidència sempre presents.

Hi ha 6 superfícies HTTP relacionades al tall local, amb 1 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [PaymentActionGateway::run()](../../../sif/src/Service/PaymentActionGateway.php#L17). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### sif/public/api/claim-payments/register.php

[Codi local](../../../sif/public/api/claim-payments/register.php) · `HTTP` · `BLOQUEJAT_503`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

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

### sif/public/api/credits/apply.php

[Codi local](../../../sif/public/api/credits/apply.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [28](../../../sif/public/api/credits/apply.php#L28) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [50](../../../sif/public/api/credits/apply.php#L50) | `))->authenticate(` |
| [62](../../../sif/public/api/credits/apply.php#L62) | `(array) (($config['payments']['write_roles'] ?? []))` |

### sif/public/api/payments/bank-receipt.php

[Codi local](../../../sif/public/api/payments/bank-receipt.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: reconcile_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [27](../../../sif/public/api/payments/bank-receipt.php#L27) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [49](../../../sif/public/api/payments/bank-receipt.php#L49) | `))->authenticate(` |
| [74](../../../sif/public/api/payments/bank-receipt.php#L74) | `(array) ($config['payments']['reconcile_roles'] ?? [])` |

### sif/public/api/payments/installment.php

[Codi local](../../../sif/public/api/payments/installment.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [29](../../../sif/public/api/payments/installment.php#L29) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [53](../../../sif/public/api/payments/installment.php#L53) | `$actor = $authenticator->authenticate(` |
| [87](../../../sif/public/api/payments/installment.php#L87) | `(array) (($config['installment_payment'] ?? [])['write_roles'] ?? []),` |

### sif/public/api/payments/register.php

[Codi local](../../../sif/public/api/payments/register.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [29](../../../sif/public/api/payments/register.php#L29) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [53](../../../sif/public/api/payments/register.php#L53) | `))->authenticate(` |
| [93](../../../sif/public/api/payments/register.php#L93) | `(array) ($config['payments']['write_roles'] ?? [])` |

### sif/public/api/students/economics.php

[Codi local](../../../sif/public/api/students/economics.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: full_read_roles, minimal_read_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [25](../../../sif/public/api/students/economics.php#L25) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [54](../../../sif/public/api/students/economics.php#L54) | `$actor = $authenticator->authenticate(` |
| [80](../../../sif/public/api/students/economics.php#L80) | `(array) ($queryConfig['full_read_roles'] ?? []),` |
| [81](../../../sif/public/api/students/economics.php#L81) | `(array) ($queryConfig['minimal_read_roles'] ?? [])` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [PaymentActionGateway](../../../sif/src/Service/PaymentActionGateway.php#L8) | [run](../../../sif/src/Service/PaymentActionGateway.php#L17) | `c57e4869a7ba1b8c5b5fdfcbba952c5d2507b93977be7cf5bc2d87beeb5556f4` |
| [PaymentActionEventRepository](../../../sif/src/Repository/PaymentActionEventRepository.php#L8) | [append](../../../sif/src/Repository/PaymentActionEventRepository.php#L88) | `b68fde38b26ddc86de562f3a25cc0929ab00635910effe968dcc95b3d8285da2` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
