# UC-042 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-042.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-042-consultar-modificar-alumne.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 1 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

StudentProfileService.view consulta inscripció i aplica canView; proposeChange normalitza camps i aplica canChange, compara request existent i retorna reús/conflicte o desa REQUESTED amb propagació PENDING; no aplica el canvi al llegat.

StudentProfileService::view i proposeChange apliquen canView/canChange, amb abast resolt per inscripció. No s’ha acreditat una pantalla o handler HTTP propi del canvi en aquest canal parcial.

**Fragment PHP localitzat:** [StudentProfileService::proposeChange()](../../../sif/src/Service/StudentProfileService.php#L55). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

### sif/public/api/students/economics.php

[Codi local](../../../sif/public/api/students/economics.php) · `HTTP` · `FRONTERA_LOCAL_CONDICIONAL`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** POST i HMAC intern amb timestamp, request UUID i anti-replay. Actor i rols formen part del missatge signat.

**Sessió/CSRF:** Frontera servidor-servidor HMAC. El CSRF/sessió del navegador pertany al proxy i s’ha de contrastar separadament.

**Abast/autorització:** Configuració de rols referenciada: full_read_roles, minimal_read_roles. HMAC no substitueix autorització sobre factura, inscripció, operació o ordre.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [25](../../../sif/public/api/students/economics.php#L25) | `if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {` |
| [54](../../../sif/public/api/students/economics.php#L54) | `$actor = $authenticator->authenticate(` |
| [80](../../../sif/public/api/students/economics.php#L80) | `(array) ($queryConfig['full_read_roles'] ?? []),` |
| [81](../../../sif/public/api/students/economics.php#L81) | `(array) ($queryConfig['minimal_read_roles'] ?? [])` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [StudentProfileService](../../../sif/src/Service/StudentProfileService.php#L10) | [view](../../../sif/src/Service/StudentProfileService.php#L34), [proposeChange](../../../sif/src/Service/StudentProfileService.php#L55) | `b6bbbf08a45cbd39f09bfd2c5732d93e3e64b7a0d80c01b53216cfaf7cb8e322` |
| [PersonalDataChangeRepository](../../../sif/src/Repository/PersonalDataChangeRepository.php#L7) | [findByRequestId](../../../sif/src/Repository/PersonalDataChangeRepository.php#L9), [create](../../../sif/src/Repository/PersonalDataChangeRepository.php#L44) | `924bbedec534cab54d6318b4fde5c5d51b4d6f77e7fe2c401f4929ca9b936df0` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
