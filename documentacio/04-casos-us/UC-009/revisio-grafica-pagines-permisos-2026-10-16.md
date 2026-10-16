# UC-009 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-009.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-009-remetre-registre-aeat.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 1 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

SerialWorker consumeix feina fiscal amb controls de flux i evidència; la persistència d'intents conserva inici/resultat/incertesa; cap resultat local SENT equival per si sol a acceptació remota ni autoritza retransmetre un resultat incert.

Hi ha 1 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

**Fragment PHP localitzat:** [SerialWorker::runOnce()](../../../sif/src/Aeat/SerialWorker.php#L35). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### sif/public/api/aeat/operations.php

[Codi local](../../../sif/public/api/aeat/operations.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: read_roles, reconcile_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [23](../../../sif/public/api/aeat/operations.php#L23) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [45](../../../sif/public/api/aeat/operations.php#L45) | `))->authenticate(` |
| [63](../../../sif/public/api/aeat/operations.php#L63) | `(array) ($config['aeat']['read_roles'] ?? [])` |
| [67](../../../sif/public/api/aeat/operations.php#L67) | `(array) ($config['aeat']['reconcile_roles'] ?? [])` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [SerialWorker](../../../sif/src/Aeat/SerialWorker.php#L11) | [runOnce](../../../sif/src/Aeat/SerialWorker.php#L35) | `a543692a64db6570e46a08a11c9fc1844a5a2caacbd40451e534ad20f5d70ba6` |
| [AeatSubmissionAttemptRepository](../../../sif/src/Repository/AeatSubmissionAttemptRepository.php#L7) | [begin](../../../sif/src/Repository/AeatSubmissionAttemptRepository.php#L38), [complete](../../../sif/src/Repository/AeatSubmissionAttemptRepository.php#L86), [fail](../../../sif/src/Repository/AeatSubmissionAttemptRepository.php#L136), [anchorEvidenceResponse](../../../sif/src/Repository/AeatSubmissionAttemptRepository.php#L168), [markStartedUncertain](../../../sif/src/Repository/AeatSubmissionAttemptRepository.php#L241), [completeUncertainFromEvidence](../../../sif/src/Repository/AeatSubmissionAttemptRepository.php#L259) | `0aa47e0bbfa3d48cf3c9cc05355c1742053fe8d41cc366349bdbaa3a3d20a365` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
