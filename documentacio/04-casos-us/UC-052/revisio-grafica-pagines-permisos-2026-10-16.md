# UC-052 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-052.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-052-operar-cua-redsys.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 3 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

El worker recupera locks, reclama job i assertClaimOwned; executa processor i exigeix resultat complet abans de marcar PROCESSED; errors permanents o intents esgotats passen a incidència, la resta a RETRY.

Hi ha 3 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [RedsysCallbackWorker::runOne()](../../../sif/src/Service/RedsysCallbackWorker.php#L23). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### sif/public/api/redsys/callback.php

[Codi local](../../../sif/public/api/redsys/callback.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i RedsysSignatureValidator::decodeAndVerify. Signatura del proveïdor, no sessió d’usuari ni HMAC de l’API interna.

**Sessió/CSRF:** Callback de proveïdor: integritat de notificació signada, sense sessió/CSRF de navegador.

**Abast/autorització:** Coherència amb intenció i DS_ORDER al servei, evidència i serialització separades del worker. Retorn de navegador no prova cobrament.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [4](../../../sif/public/api/redsys/callback.php#L4) | `if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {` |
| [46](../../../sif/public/api/redsys/callback.php#L46) | `$payload = $validator->decodeAndVerify($_POST);` |
| [62](../../../sif/public/api/redsys/callback.php#L62) | `->decodeAndVerify($_POST);` |

### sif/public/api/redsys/course-status.php

[Codi local](../../../sif/public/api/redsys/course-status.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Rol PAYMENT_CHANNEL explícit després de HMAC. Abast i coherència del recurs al servei invocat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [20](../../../sif/public/api/redsys/course-status.php#L20) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [42](../../../sif/public/api/redsys/course-status.php#L42) | `))->authenticate(` |

### sif/public/api/redsys/gift-status.php

[Codi local](../../../sif/public/api/redsys/gift-status.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Rol PAYMENT_CHANNEL explícit després de HMAC. Abast i coherència del recurs al servei invocat.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [20](../../../sif/public/api/redsys/gift-status.php#L20) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [42](../../../sif/public/api/redsys/gift-status.php#L42) | `))->authenticate(` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [RedsysCallbackWorker](../../../sif/src/Service/RedsysCallbackWorker.php#L11) | [runOne](../../../sif/src/Service/RedsysCallbackWorker.php#L23), [runOneForDsOrder](../../../sif/src/Service/RedsysCallbackWorker.php#L35) | `ec445377b87d2d93bf2cc4291d3208313fbeb159ec3fd0f91ac3b7dd25eeec07` |
| [RedsysCallbackQueueRepository](../../../sif/src/Repository/RedsysCallbackQueueRepository.php#L10) | [enqueue](../../../sif/src/Repository/RedsysCallbackQueueRepository.php#L16), [findByNotificationId](../../../sif/src/Repository/RedsysCallbackQueueRepository.php#L43), [claimNext](../../../sif/src/Repository/RedsysCallbackQueueRepository.php#L52), [claimByDsOrder](../../../sif/src/Repository/RedsysCallbackQueueRepository.php#L109), [assertClaimOwned](../../../sif/src/Repository/RedsysCallbackQueueRepository.php#L162), [markProcessed](../../../sif/src/Repository/RedsysCallbackQueueRepository.php#L186), [markRetry](../../../sif/src/Repository/RedsysCallbackQueueRepository.php#L224), [markIncident](../../../sif/src/Repository/RedsysCallbackQueueRepository.php#L245), [recoverStaleLockByDsOrder](../../../sif/src/Repository/RedsysCallbackQueueRepository.php#L260), [recoverStaleLocks](../../../sif/src/Repository/RedsysCallbackQueueRepository.php#L304) | `90241f62cf3384b1d95fc92cf7d4b3c59ca67a43c1ef52672cf083d0a8d78699` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
