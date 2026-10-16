# UC-068 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-068.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-068-retirar-callbacks-escriptures-fiscals-llegades.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `DISSENY_PARCIAL`. Lectura estàtica parcial, 1 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

Inventariar callbacks/writers actius, comparar substitut, executar proves i aplicar gate de retirada són fases de cutover; l'existència de callback SIF i projecció llegat no desactiva totes les vies productives.

Hi ha 1 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [RedsysCallbackService::receiveCallback()](../../../sif/src/Service/RedsysCallbackService.php#L21). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.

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

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [RedsysCallbackService](../../../sif/src/Service/RedsysCallbackService.php#L11) | [receiveCallback](../../../sif/src/Service/RedsysCallbackService.php#L21), [receiveAuthorizedCallback](../../../sif/src/Service/RedsysCallbackService.php#L30) | `407c4a79973a258078fdf2fc6913b6016415424d02218ce528c2fbea2910e003` |
| [LegacySyncService](../../../sif/src/Service/LegacySyncService.php#L8) | [syncGroupPaymentProjection](../../../sif/src/Service/LegacySyncService.php#L20), [syncPackFullPayment](../../../sif/src/Service/LegacySyncService.php#L121), [syncAfterSifSuccess](../../../sif/src/Service/LegacySyncService.php#L199) | `9366283528f5aa01976c7c2d3d775003a6b7d8322ec84a51f8229b859494001e` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
