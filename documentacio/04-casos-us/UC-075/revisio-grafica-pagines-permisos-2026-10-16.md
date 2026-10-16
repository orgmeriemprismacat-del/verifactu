# UC-075 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-075.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-075-crear-registre-anullacio.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 3 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

L'executor ANULACIO exigeix factura apta, registre anterior, estat de cua i transició vàlida; construeix/reutilitza corrector amb hash de petició. La procedència fiscal s'ha d'acreditar abans d'invocar-lo.

Hi ha 3 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [FiscalRecordService::createCancellationByUuid()](../../../sif/src/Service/FiscalRecordService.php#L20). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### sif/public/api/enrollment-cancellations/manage.php

[Codi local](../../../sif/public/api/enrollment-cancellations/manage.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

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

### sif/public/api/factures/classify-correction.php

[Codi local](../../../sif/public/api/factures/classify-correction.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [25](../../../sif/public/api/factures/classify-correction.php#L25) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [53](../../../sif/public/api/factures/classify-correction.php#L53) | `))->authenticate(` |
| [64](../../../sif/public/api/factures/classify-correction.php#L64) | `(array) ($classificationConfig['write_roles'] ?? [])` |

### sif/public/api/factures/rectify.php

[Codi local](../../../sif/public/api/factures/rectify.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [42](../../../sif/public/api/factures/rectify.php#L42) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [67](../../../sif/public/api/factures/rectify.php#L67) | `))->authenticate(` |
| [89](../../../sif/public/api/factures/rectify.php#L89) | `(array) ($fiscalConfig['write_roles'] ?? [])` |
| [124](../../../sif/public/api/factures/rectify.php#L124) | `(array) ($rectificationConfig['write_roles'] ?? [])` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [FiscalRecordService](../../../sif/src/Service/FiscalRecordService.php#L10) | [createCancellationByUuid](../../../sif/src/Service/FiscalRecordService.php#L20), [createCancellationByNumVisible](../../../sif/src/Service/FiscalRecordService.php#L25), [createSubsanationByUuid](../../../sif/src/Service/FiscalRecordService.php#L30), [createSubsanationByNumVisible](../../../sif/src/Service/FiscalRecordService.php#L35) | `95202b3a94c8de77287240e6ebb99f1aae5ef699a361e18f182cbe58ee1f24a4` |
| [FiscalCorrectionDecisionRepository](../../../sif/src/Repository/FiscalCorrectionDecisionRepository.php#L7) | [findEquivalentApproved](../../../sif/src/Repository/FiscalCorrectionDecisionRepository.php#L9), [findApprovedByUuid](../../../sif/src/Repository/FiscalCorrectionDecisionRepository.php#L54) | `1774b5c6d663833b9d1b4c31c689462242365e90920518e65c12c53344c7a853` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
