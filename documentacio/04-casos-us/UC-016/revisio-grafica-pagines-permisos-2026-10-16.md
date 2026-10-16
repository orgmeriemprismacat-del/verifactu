# UC-016 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-016.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-016-f118-group-commercial-staging-2026-10-08.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 4 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

GroupInvoiceCommercialStager prepara obligació, participants i receptor; el servei d'intenció conserva el snapshot de grup; el rebut confirmat es distribueix segons cobertura i fons; el suport a receptors plurals continua separat de monoreceptor.

Hi ha 4 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [GroupInvoiceCommercialStager::stageAndEnrich()](../../../sif/src/Service/GroupInvoiceCommercialStager.php#L38). La seva signatura no acredita l’orquestració completa de la UC.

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

### sif/public/api/redsys/group-intent.php

[Codi local](../../../sif/public/api/redsys/group-intent.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Rol PAYMENT_CHANNEL explícit després de HMAC. Abast i coherència del recurs al servei invocat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [23](../../../sif/public/api/redsys/group-intent.php#L23) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [46](../../../sif/public/api/redsys/group-intent.php#L46) | `))->authenticate(` |

### intranet/alumnes-pagaments-compartits.php

[Codi local](../../../intranet/alumnes-pagaments-compartits.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [15](../../../intranet/alumnes-pagaments-compartits.php#L15) | `LegacyInvoiceMutationAuthorization::assertCanEdit(` |
| [18](../../../intranet/alumnes-pagaments-compartits.php#L18) | `$csrf = IntranetMutationCsrf::token('shared_receipt');` |
| [49](../../../intranet/alumnes-pagaments-compartits.php#L49) | `<main id="shared-receipt-page" data-csrf="<?= htmlspecialchars($csrf, ENT_QUOTES &#124; ENT_SUBSTITUTE, 'UTF-8') ?>">` |

### intranet/ajax/alumnes/sifCobramentCompartit.php

[Codi local](../../../intranet/ajax/alumnes/sifCobramentCompartit.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Superfície relacionada revisada en aquest lot; la cobertura efectiva es delimita al seu estat i permisos.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [14](../../../intranet/ajax/alumnes/sifCobramentCompartit.php#L14) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [30](../../../intranet/ajax/alumnes/sifCobramentCompartit.php#L30) | `LegacyInvoiceMutationAuthorization::assertSameOrigin();` |
| [31](../../../intranet/ajax/alumnes/sifCobramentCompartit.php#L31) | `LegacyInvoiceMutationAuthorization::assertCanEdit(` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [GroupInvoiceCommercialStager](../../../sif/src/Service/GroupInvoiceCommercialStager.php#L13) | [stageAndEnrich](../../../sif/src/Service/GroupInvoiceCommercialStager.php#L38) | `4ee5d7a7043cb5a56af9279f2b382760563fd6c1bebce58fda6ecd697c25d89f` |
| [RedsysGroupPaymentIntentService](../../../sif/src/Service/RedsysGroupPaymentIntentService.php#L11) | [create](../../../sif/src/Service/RedsysGroupPaymentIntentService.php#L32) | `7f29c040b1e48741a2f4dda4162f5ef3b2fe79909c0514be1efc8d06c05ea16f` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
