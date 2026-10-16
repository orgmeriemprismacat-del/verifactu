# UC-025 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-025.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-025-analitzar-fitxer-tpv.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 1 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

reconcile valida hash, clau, actor i correlació; bloqueja/reutilitza lot pel hash, normalitza cada fila i compara evidències; persisteix items i resum; retorna creates_payments=false i creates_invoices=false.

Hi ha 1 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [TpvReconciliationService::reconcile()](../../../sif/src/Service/TpvReconciliationService.php#L17). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### sif/public/api/payments/reconcile.php

[Codi local](../../../sif/public/api/payments/reconcile.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** referencia a component compartit; no atribueix propietat de la pagina

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: reconcile_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [19](../../../sif/public/api/payments/reconcile.php#L19) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [41](../../../sif/public/api/payments/reconcile.php#L41) | `))->authenticate(` |
| [53](../../../sif/public/api/payments/reconcile.php#L53) | `(array) (($config['payments']['reconcile_roles'] ?? []))` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [TpvReconciliationService](../../../sif/src/Service/TpvReconciliationService.php#L9) | [reconcile](../../../sif/src/Service/TpvReconciliationService.php#L17) | `53c4c40301179ca2bd74a324fabd42a69c655b1def1996ebea1ef76ad1886454` |
| [TpvReconciliationRepository](../../../sif/src/Repository/TpvReconciliationRepository.php#L7) | [findRunByIdempotencyKey](../../../sif/src/Repository/TpvReconciliationRepository.php#L13), [createRun](../../../sif/src/Repository/TpvReconciliationRepository.php#L30), [finishRun](../../../sif/src/Repository/TpvReconciliationRepository.php#L58), [findRedsysNotificationByOrder](../../../sif/src/Repository/TpvReconciliationRepository.php#L72), [findSignedEvidenceByOrder](../../../sif/src/Repository/TpvReconciliationRepository.php#L94), [findPaymentsByOrder](../../../sif/src/Repository/TpvReconciliationRepository.php#L107), [findAllocationsForPayment](../../../sif/src/Repository/TpvReconciliationRepository.php#L122), [appendItem](../../../sif/src/Repository/TpvReconciliationRepository.php#L140), [findItems](../../../sif/src/Repository/TpvReconciliationRepository.php#L176) | `acc39f60f2d170f4048d0304d70f411e5f04f6400896f4199ae13cc499f4a8a9` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
