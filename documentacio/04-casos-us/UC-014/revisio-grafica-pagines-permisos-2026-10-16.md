# UC-014 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-014.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-014-comprar-curs-redsys.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 9 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

El checkout de curs prepara operació i confirma dades; RedsysCoursePaymentIntentService crea intenció congelada; callback i worker processen l'ingrés validat; el handler de curs emet o assigna segons cobertura, amb projecció llegat posterior.

Hi ha 9 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [RedsysCoursePaymentIntentService::createForPayCheckout()](../../../sif/src/Service/RedsysCoursePaymentIntentService.php#L64). La seva signatura no acredita l’orquestració completa de la UC.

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

### sif/public/api/redsys/course-intent.php

[Codi local](../../../sif/public/api/redsys/course-intent.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Rol PAYMENT_CHANNEL explícit després de HMAC. Abast i coherència del recurs al servei invocat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [28](../../../sif/public/api/redsys/course-intent.php#L28) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [51](../../../sif/public/api/redsys/course-intent.php#L51) | `))->authenticate(` |

### sif/public/api/redsys/course-status.php

[Codi local](../../../sif/public/api/redsys/course-status.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Rol PAYMENT_CHANNEL explícit després de HMAC. Abast i coherència del recurs al servei invocat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [20](../../../sif/public/api/redsys/course-status.php#L20) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [42](../../../sif/public/api/redsys/course-status.php#L42) | `))->authenticate(` |

### web/CourseCheckoutPostGuard.php

[Codi local](../../../web/CourseCheckoutPostGuard.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

Sense senyals de control d’accés extrets en aquest fitxer. Això no prova l’absència d’un control extern o delegat.

### web/CourseCheckoutToken.php

[Codi local](../../../web/CourseCheckoutToken.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [49](../../../web/CourseCheckoutToken.php#L49) | `if (!hash_equals(self::signature($payload), $receivedMac)) {` |

### web/PagamentCursAutomatic.php

[Codi local](../../../web/PagamentCursAutomatic.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [495](../../../web/PagamentCursAutomatic.php#L495) | `&#124;&#124; !hash_equals($expectedHost, $actualHost)` |

### web/PagamentGrupAutomatic.php

[Codi local](../../../web/PagamentGrupAutomatic.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

Sense senyals de control d’accés extrets en aquest fitxer. Això no prova l’absència d’un control extern o delegat.

### web/PagamentRegalAutomatic.php

[Codi local](../../../web/PagamentRegalAutomatic.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

Sense senyals de control d’accés extrets en aquest fitxer. Això no prova l’absència d’un control extern o delegat.

### web/PagamentTallerAutomatic.php

[Codi local](../../../web/PagamentTallerAutomatic.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

Sense senyals de control d’accés extrets en aquest fitxer. Això no prova l’absència d’un control extern o delegat.

### web/SifRedsysCourseIntentClient.php

[Codi local](../../../web/SifRedsysCourseIntentClient.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [32](../../../web/SifRedsysCourseIntentClient.php#L32) | `&#124;&#124; $baseHost === '' &#124;&#124; !hash_equals($expectedHost, $baseHost)` |
| [120](../../../web/SifRedsysCourseIntentClient.php#L120) | `&#124;&#124; !hash_equals($requestedAmount, $responseAmount)` |
| [122](../../../web/SifRedsysCourseIntentClient.php#L122) | `&#124;&#124; !hash_equals((string) $idPag, (string) $responseIdpag)` |
| [123](../../../web/SifRedsysCourseIntentClient.php#L123) | `&#124;&#124; !is_string($responseTerminal) &#124;&#124; !hash_equals($terminal, $responseTerminal)` |

### web/inc/CourseBillingConfirmation.php

[Codi local](../../../web/inc/CourseBillingConfirmation.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [21](../../../web/inc/CourseBillingConfirmation.php#L21) | `$csrf = bin2hex(random_bytes(32));` |
| [24](../../../web/inc/CourseBillingConfirmation.php#L24) | `'csrf' => $csrf,` |
| [29](../../../web/inc/CourseBillingConfirmation.php#L29) | `return $csrf;` |
| [33](../../../web/inc/CourseBillingConfirmation.php#L33) | `public static function confirm(array $approved, string $checkoutToken, string $csrf, array $billing): array` |
| [41](../../../web/inc/CourseBillingConfirmation.php#L41) | `&#124;&#124; !hash_equals($entry['key'], self::key($approved, $checkoutToken))` |
| [42](../../../web/inc/CourseBillingConfirmation.php#L42) | `&#124;&#124; !is_string($entry['csrf'] ?? null)` |
| [43](../../../web/inc/CourseBillingConfirmation.php#L43) | `&#124;&#124; !hash_equals($entry['csrf'], $csrf)` |
| [72](../../../web/inc/CourseBillingConfirmation.php#L72) | `&& hash_equals($entry['key'], self::key($approved, $checkoutToken))` |
| [75](../../../web/inc/CourseBillingConfirmation.php#L75) | `&& hash_equals($confirmed['nonce_hash'], hash('sha256', $nonce));` |

### web/inc/JasomNovicePaymentGate.php

[Codi local](../../../web/inc/JasomNovicePaymentGate.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [15](../../../web/inc/JasomNovicePaymentGate.php#L15) | `public static function assertCanPrepare(mysqli $db, array $post): array` |

### web/pagina_confirmar_facturacio_automatic.php

[Codi local](../../../web/pagina_confirmar_facturacio_automatic.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [26](../../../web/pagina_confirmar_facturacio_automatic.php#L26) | `if (!hash_equals($expectedPayHost, $host)` |
| [27](../../../web/pagina_confirmar_facturacio_automatic.php#L27) | `&#124;&#124; ($origin !== '' && !hash_equals('https://' . $expectedPayHost, $origin))` |
| [29](../../../web/pagina_confirmar_facturacio_automatic.php#L29) | `&#124;&#124; !$enabled &#124;&#124; !$drain &#124;&#124; ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {` |
| [46](../../../web/pagina_confirmar_facturacio_automatic.php#L46) | `return JasomNovicePaymentGate::assertCanPrepare($conn->connexio, $values);` |
| [66](../../../web/pagina_confirmar_facturacio_automatic.php#L66) | `$approved, $checkoutToken, (string) ($posted['billing_csrf'] ?? ''), $input` |
| [91](../../../web/pagina_confirmar_facturacio_automatic.php#L91) | `$csrf = CourseBillingConfirmation::begin($approved, $checkoutToken, $payer);` |
| [152](../../../web/pagina_confirmar_facturacio_automatic.php#L152) | `<input type="hidden" name="billing_csrf" value="<?= billingEscape($csrf) ?>">` |

### web/pagina_confirmar_facturacio_grup.php

[Codi local](../../../web/pagina_confirmar_facturacio_grup.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [23](../../../web/pagina_confirmar_facturacio_grup.php#L23) | `&#124;&#124; ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'` |
| [24](../../../web/pagina_confirmar_facturacio_grup.php#L24) | `&#124;&#124; !hash_equals($expectedHost, $host)` |
| [25](../../../web/pagina_confirmar_facturacio_grup.php#L25) | `&#124;&#124; ($origin !== '' && !hash_equals('https://' . $expectedHost, $origin))` |
| [64](../../../web/pagina_confirmar_facturacio_grup.php#L64) | `$approved, $token, (string) ($_POST['billing_csrf'] ?? ''), $input,` |
| [78](../../../web/pagina_confirmar_facturacio_grup.php#L78) | `$csrf = GroupBillingConfirmation::begin($approved, $token, $payer);` |
| [123](../../../web/pagina_confirmar_facturacio_grup.php#L123) | `<input type="hidden" name="billing_csrf" value="<?= groupBillingEscape($csrf) ?>">` |

### web/pagina_efectuar_pagament_automatic.php

[Codi local](../../../web/pagina_efectuar_pagament_automatic.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [18](../../../web/pagina_efectuar_pagament_automatic.php#L18) | `http_response_code(503);` |
| [24](../../../web/pagina_efectuar_pagament_automatic.php#L24) | `http_response_code(503);` |
| [43](../../../web/pagina_efectuar_pagament_automatic.php#L43) | `http_response_code(503);` |
| [50](../../../web/pagina_efectuar_pagament_automatic.php#L50) | `if ($expectedPayHost === '' &#124;&#124; !hash_equals($actualPayHost, $expectedPayHost)) {` |
| [51](../../../web/pagina_efectuar_pagament_automatic.php#L51) | `http_response_code(503);` |
| [62](../../../web/pagina_efectuar_pagament_automatic.php#L62) | `http_response_code(503);` |
| [78](../../../web/pagina_efectuar_pagament_automatic.php#L78) | `(string) ($_SERVER['REQUEST_METHOD'] ?? ''),` |
| [84](../../../web/pagina_efectuar_pagament_automatic.php#L84) | `return JasomNovicePaymentGate::assertCanPrepare($database->connexio, $posted);` |
| [91](../../../web/pagina_efectuar_pagament_automatic.php#L91) | `if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {` |
| [97](../../../web/pagina_efectuar_pagament_automatic.php#L97) | `$validatedCheckout = JasomNovicePaymentGate::assertCanPrepare($paymentGateDb->connexio, $_POST);` |
| [172](../../../web/pagina_efectuar_pagament_automatic.php#L172) | `http_response_code(503);` |

### web/pagina_efectuar_pagament_grup_automatic.php

[Codi local](../../../web/pagina_efectuar_pagament_grup_automatic.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [27](../../../web/pagina_efectuar_pagament_grup_automatic.php#L27) | `if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {` |
| [29](../../../web/pagina_efectuar_pagament_grup_automatic.php#L29) | `http_response_code(503);` |
| [77](../../../web/pagina_efectuar_pagament_grup_automatic.php#L77) | `http_response_code(503);` |
| [93](../../../web/pagina_efectuar_pagament_grup_automatic.php#L93) | `$validatedPackCheckout = PackPaymentGate::assertCanPrepare(` |
| [336](../../../web/pagina_efectuar_pagament_grup_automatic.php#L336) | `http_response_code(503);` |

### web/pagina_efectuar_pagament_taller_automatic.php

[Codi local](../../../web/pagina_efectuar_pagament_taller_automatic.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [9](../../../web/pagina_efectuar_pagament_taller_automatic.php#L9) | `if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {` |
| [18](../../../web/pagina_efectuar_pagament_taller_automatic.php#L18) | `http_response_code(503);` |
| [102](../../../web/pagina_efectuar_pagament_taller_automatic.php#L102) | `http_response_code(503);` |
| [135](../../../web/pagina_efectuar_pagament_taller_automatic.php#L135) | `http_response_code(503);` |
| [156](../../../web/pagina_efectuar_pagament_taller_automatic.php#L156) | `http_response_code(503);` |

### web/ajax/enviarInscripcio.php

[Codi local](../../../web/ajax/enviarInscripcio.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [16](../../../web/ajax/enviarInscripcio.php#L16) | `if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {` |
| [228](../../../web/ajax/enviarInscripcio.php#L228) | `http_response_code(503);` |
| [240](../../../web/ajax/enviarInscripcio.php#L240) | `http_response_code(503);` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [RedsysCoursePaymentIntentService](../../../sif/src/Service/RedsysCoursePaymentIntentService.php#L15) | [createForPayCheckout](../../../sif/src/Service/RedsysCoursePaymentIntentService.php#L64), [create](../../../sif/src/Service/RedsysCoursePaymentIntentService.php#L161) | `d3266dce7a76376e84eae46229230b1333cecda228ec6ced2b32c365254119a1` |
| [CoursePaymentCommercialStager](../../../sif/src/Service/CoursePaymentCommercialStager.php#L11) | [stage](../../../sif/src/Service/CoursePaymentCommercialStager.php#L28), [attachIntent](../../../sif/src/Service/CoursePaymentCommercialStager.php#L167) | `e0dac9a7e4bfd9620560c282cbcc0018a9d23f86c11c96d0f8f5ea83b6fa6600` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
