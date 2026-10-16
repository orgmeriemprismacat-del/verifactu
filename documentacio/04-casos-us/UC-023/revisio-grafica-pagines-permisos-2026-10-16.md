# UC-023 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-023.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-023-registrar-fraccio.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 3 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

La via manual registra una fracció contra factura existent; els allocators distribueixen descompte sense repetir-lo; la via d'emissió per rebut només crea cobertura per part cobrada encara no facturada, segons el contracte específic.

Hi ha 3 superfícies HTTP relacionades al tall local, amb 1 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [ManualInstallmentPaymentService::registerByUuid()](../../../sif/src/Service/ManualInstallmentPaymentService.php#L17). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### web/ajax/enviarInscripcio.php

[Codi local](../../../web/ajax/enviarInscripcio.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [16](../../../web/ajax/enviarInscripcio.php#L16) | `if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {` |
| [228](../../../web/ajax/enviarInscripcio.php#L228) | `http_response_code(503);` |
| [240](../../../web/ajax/enviarInscripcio.php#L240) | `http_response_code(503);` |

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

### intranet/ajax/alumnes/efectuarPagament.php

[Codi local](../../../intranet/ajax/alumnes/efectuarPagament.php) · `HTTP` · `BLOQUEJAT_503`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** No arriba a autenticació ni a mutació: resposta incondicional 503.

**Sessió/CSRF:** No aplicable al stub terminal; controls posteriors inabastables.

**Abast/autorització:** El codi posterior al retorn no acredita un circuit disponible.

| Línia | Evidència local (posterior al retorn inabastable quan pertoqui) |
| --- | --- |
| [6](../../../intranet/ajax/alumnes/efectuarPagament.php#L6) | `http_response_code(503);` |
| [19](../../../intranet/ajax/alumnes/efectuarPagament.php#L19) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [36](../../../intranet/ajax/alumnes/efectuarPagament.php#L36) | `LegacyInvoiceMutationAuthorization::assertSameOrigin();` |
| [37](../../../intranet/ajax/alumnes/efectuarPagament.php#L37) | `LegacyInvoiceMutationAuthorization::assertCanEdit(` |
| [43](../../../intranet/ajax/alumnes/efectuarPagament.php#L43) | `$csrfSession = trim((string) ($_SESSION['csrf_alumnes_pagaments'] ?? ''));` |
| [44](../../../intranet/ajax/alumnes/efectuarPagament.php#L44) | `$csrfReceived = trim((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));` |
| [45](../../../intranet/ajax/alumnes/efectuarPagament.php#L45) | `if ($csrfSession === ''` |
| [46](../../../intranet/ajax/alumnes/efectuarPagament.php#L46) | `&#124;&#124; $csrfReceived === ''` |
| [47](../../../intranet/ajax/alumnes/efectuarPagament.php#L47) | `&#124;&#124; !hash_equals($csrfSession, $csrfReceived)` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [ManualInstallmentPaymentService](../../../sif/src/Service/ManualInstallmentPaymentService.php#L8) | [registerByUuid](../../../sif/src/Service/ManualInstallmentPaymentService.php#L17), [registerByNumVisible](../../../sif/src/Service/ManualInstallmentPaymentService.php#L32) | `101adb49d23a7c629db9eafba272a697b33203cb701ba8871af391361eea5d00` |
| [CourseInstallmentDiscountAllocator](../../../sif/src/Service/CourseInstallmentDiscountAllocator.php#L19) | [allocate](../../../sif/src/Service/CourseInstallmentDiscountAllocator.php#L21) | `4eba51879197e3518a41e21cf2131e957e42f5240b6bbe2fe04ffe07861c5471` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
