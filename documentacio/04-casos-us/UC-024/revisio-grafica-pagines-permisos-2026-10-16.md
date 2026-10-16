# UC-024 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-024.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-024-matriu-proves-evidencia.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 1 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

ClaimPaymentService resol factura i saldo amb guard específic, construeix el cobrament i el registra; el resultat s'ha de reconciliar amb el rebut i la reclamació originals; no es crea el deute en registrar l'ingrés.

ClaimPaymentService i guard de saldo no acrediten entrada activa: claim-payments/register.php retorna 503 abans de validar POST, HMAC o rol.

**Fragment PHP localitzat:** [ClaimPaymentService::registerByUuid()](../../../sif/src/Service/ClaimPaymentService.php#L17). La seva signatura no acredita l’orquestració completa de la UC.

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

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [ClaimPaymentService](../../../sif/src/Service/ClaimPaymentService.php#L8) | [registerByUuid](../../../sif/src/Service/ClaimPaymentService.php#L17), [registerByNumVisible](../../../sif/src/Service/ClaimPaymentService.php#L32), [registerByUuidInTransaction](../../../sif/src/Service/ClaimPaymentService.php#L47), [registerByNumVisibleInTransaction](../../../sif/src/Service/ClaimPaymentService.php#L66) | `05665b7907081a4c9d75093b3382880bb9db3ab9482071cbf64363e80f7f1d24` |
| [ClaimPaymentBalanceGuard](../../../sif/src/Service/ClaimPaymentBalanceGuard.php#L8) | [assertMayCharge](../../../sif/src/Service/ClaimPaymentBalanceGuard.php#L10), [outstandingBalance](../../../sif/src/Service/ClaimPaymentBalanceGuard.php#L32) | `fff34c210d7b49fe715d0759fbe4874b5150de4e00dbfe0ed0f4dfb8cb4b922a` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
