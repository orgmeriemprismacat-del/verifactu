# UC-013 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-013.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-013-orquestrar-doble-facturacio-usoc.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 1 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

La factura de l'alumne crea la traça de finançament; UsocEntityInvoiceService exigeix expedient per emetre la part entitat; UsocEntityPaymentService tracta el cobrament posterior de l'entitat com a operació separada.

Hi ha 1 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [UsocEntityInvoiceService::issueEntityFromExplicitInput()](../../../sif/src/Service/UsocEntityInvoiceService.php#L29). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### sif/public/api/usoc/manage.php

[Codi local](../../../sif/public/api/usoc/manage.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: manage_roles, read_roles, write_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [59](../../../sif/public/api/usoc/manage.php#L59) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [81](../../../sif/public/api/usoc/manage.php#L81) | `))->authenticate(` |
| [95](../../../sif/public/api/usoc/manage.php#L95) | `$readRoles = (array) ($usocConfig['read_roles'] ?? []);` |
| [96](../../../sif/public/api/usoc/manage.php#L96) | `$manageRoles = (array) ($usocConfig['manage_roles'] ?? []);` |
| [253](../../../sif/public/api/usoc/manage.php#L253) | `(new UsocCancellationExecutionScopeGuard())->assertAllowed(` |
| [281](../../../sif/public/api/usoc/manage.php#L281) | `(array) ($fiscalConfig['write_roles'] ?? [])` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [UsocEntityInvoiceService](../../../sif/src/Service/UsocEntityInvoiceService.php#L11) | [issueEntityFromExplicitInput](../../../sif/src/Service/UsocEntityInvoiceService.php#L29) | `bf0d2c507066788ad7a24f903fc9b56196b6dd69ecaab47439e643eb093b5261` |
| [UsocEntityPaymentService](../../../sif/src/Service/UsocEntityPaymentService.php#L8) | [registerByEntityInvoiceUuid](../../../sif/src/Service/UsocEntityPaymentService.php#L17) | `f5f158c360564d86d8fbdb504d46408558542511b20f1c1d5af4e176606fbc1f` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
