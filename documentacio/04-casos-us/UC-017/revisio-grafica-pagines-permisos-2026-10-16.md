# UC-017 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-017.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-017-comprar-regal.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 4 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

El servei d'intenció REGAL congela compra i receptor; el handler de factura i GiftEntitlementIssuerService materialitzen compra/dret sota els seus contractes; bescanviar i matricular són UC-018, no una conseqüència implícita d'obrir la compra.

Hi ha 4 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [RedsysGiftPaymentIntentService::create()](../../../sif/src/Service/RedsysGiftPaymentIntentService.php#L27). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### sif/public/api/redsys/callback.php

[Codi local](../../../sif/public/api/redsys/callback.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i RedsysSignatureValidator::decodeAndVerify. Signatura del proveïdor, no sessió d’usuari ni HMAC de l’API interna.

**Sessió/CSRF:** Callback de proveïdor: integritat de notificació signada, sense sessió/CSRF de navegador.

**Abast/autorització:** Coherència amb intenció i DS_ORDER al servei, evidència i serialització separades del worker. Retorn de navegador no prova cobrament.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [4](../../../sif/public/api/redsys/callback.php#L4) | `if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {` |
| [46](../../../sif/public/api/redsys/callback.php#L46) | `$payload = $validator->decodeAndVerify($_POST);` |
| [62](../../../sif/public/api/redsys/callback.php#L62) | `->decodeAndVerify($_POST);` |

### sif/public/api/redsys/gift-intent.php

[Codi local](../../../sif/public/api/redsys/gift-intent.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Rol PAYMENT_CHANNEL explícit després de HMAC. Abast i coherència del recurs al servei invocat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [21](../../../sif/public/api/redsys/gift-intent.php#L21) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [44](../../../sif/public/api/redsys/gift-intent.php#L44) | `))->authenticate(` |

### web/pagina_regal.php

[Codi local](../../../web/pagina_regal.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [14](../../../web/pagina_regal.php#L14) | `if (!isset($_SESSION['uc017_gift_csrf']) &#124;&#124; !is_string($_SESSION['uc017_gift_csrf'])) {` |
| [15](../../../web/pagina_regal.php#L15) | `$_SESSION['uc017_gift_csrf'] = bin2hex(random_bytes(32));` |
| [17](../../../web/pagina_regal.php#L17) | `$uc017GiftCsrf = htmlspecialchars($_SESSION['uc017_gift_csrf'], ENT_QUOTES, 'UTF-8');` |
| [78](../../../web/pagina_regal.php#L78) | `<meta name="uc017-gift-csrf" content="<?php echo $uc017GiftCsrf; ?>">` |

### web/ajax/enviarInscripcioRegal.php

[Codi local](../../../web/ajax/enviarInscripcioRegal.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [31](../../../web/ajax/enviarInscripcioRegal.php#L31) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [43](../../../web/ajax/enviarInscripcioRegal.php#L43) | `&#124;&#124; !isset($preview['csrf'], $preview['code'], $preview['course'], $preview['issued_at'])` |
| [45](../../../web/ajax/enviarInscripcioRegal.php#L45) | `&#124;&#124; !hash_equals((string) $preview['csrf'], $previewToken)` |
| [46](../../../web/ajax/enviarInscripcioRegal.php#L46) | `&#124;&#124; !hash_equals((string) $preview['course'], $codiCurs)` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [RedsysGiftPaymentIntentService](../../../sif/src/Service/RedsysGiftPaymentIntentService.php#L10) | [create](../../../sif/src/Service/RedsysGiftPaymentIntentService.php#L27) | `81192fafde2b022aba5186fa6ebe653bbb4145cae21b08370416a5132ba05601` |
| [GiftEntitlementIssuerService](../../../sif/src/Service/GiftEntitlementIssuerService.php#L17) | [issue](../../../sif/src/Service/GiftEntitlementIssuerService.php#L27) | `2a7ad08c4e81508f667e091966f876ac304935cbabd505deca0d3952064db267` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
