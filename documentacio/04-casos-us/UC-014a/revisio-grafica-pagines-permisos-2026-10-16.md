# UC-014a · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-014a.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-014a-comprar-taller.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `DISSENY_PARCIAL`. Lectura estàtica parcial, 3 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

Per a taller cal resoldre producte/edició, confirmar oferta i receptor, crear intenció i processar ingrés amb traça a inscripció. El handler CURS localitzat no acredita aquest recorregut específic ni els seus casos límit.

Hi ha 3 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [RedsysCourseInvoiceService::sourceType()](../../../sif/src/Service/RedsysCourseInvoiceService.php#L26). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.

## 3. Pàgines i permisos per frontera

### web/pagina_inscripcio_taller.php

[Codi local](../../../web/pagina_inscripcio_taller.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

Sense senyals de control d’accés extrets en aquest fitxer. Això no prova l’absència d’un control extern o delegat.

### web/ajax/enviarInscripcioTaller.php

[Codi local](../../../web/ajax/enviarInscripcioTaller.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** Canal WEB: cal distingir entrada pública, token de checkout i gates d’entorn. No s’infereix un rol d’intranet.

**Sessió/CSRF:** Comprovacions específiques del handler/confirmació citades a sota; no es generalitzen a totes les pàgines WEB.

**Abast/autorització:** Les superfícies públiques i components compartits no acrediten que la variant comercial tingui un camí complet habilitat.

Sense senyals de control d’accés extrets en aquest fitxer. Això no prova l’absència d’un control extern o delegat.

### web/pagina_efectuar_pagament_taller_automatic.php

[Codi local](../../../web/pagina_efectuar_pagament_taller_automatic.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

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

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [RedsysCourseInvoiceService](../../../sif/src/Service/RedsysCourseInvoiceService.php#L9) | [sourceType](../../../sif/src/Service/RedsysCourseInvoiceService.php#L26), [issueFromIntentSnapshot](../../../sif/src/Service/RedsysCourseInvoiceService.php#L31), [resumeReceiptSettlement](../../../sif/src/Service/RedsysCourseInvoiceService.php#L37), [issueReceiptSettlement](../../../sif/src/Service/RedsysCourseInvoiceService.php#L42), [issueFromValidatedNotification](../../../sif/src/Service/RedsysCourseInvoiceService.php#L93) | `d169278430536091ee7556ab6d51927e269269e40994608d4ebf462fc1742a69` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
