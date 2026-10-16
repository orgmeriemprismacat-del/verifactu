# UC-120 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-120.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-120-canvi-dades-personals-propagacio.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 0 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

proposeChange normalitza camps i autoritza, compara request existent i desa REQUESTED amb PROPAGATION_STATUS=PENDING; no aprova ni executa propagació, ni reescriu factures històriques.

proposeChange exigeix actor/request/correlation, view/canView i canChange, i compara subjecte/actor/canvis/correlació en replay. Desa REQUESTED amb propagació PENDING. No s’ha acreditat handler de propagació ni pantalla completa.

**Fragment PHP localitzat:** [StudentProfileService::proposeChange()](../../../sif/src/Service/StudentProfileService.php#L55). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

No hi ha una pàgina/handler propi acreditat en les fonts d’aquest contrast; revisar el canal abans de presentar el flux FINAL com a disponible.

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [StudentProfileService](../../../sif/src/Service/StudentProfileService.php#L10) | [view](../../../sif/src/Service/StudentProfileService.php#L34), [proposeChange](../../../sif/src/Service/StudentProfileService.php#L55) | `b6bbbf08a45cbd39f09bfd2c5732d93e3e64b7a0d80c01b53216cfaf7cb8e322` |
| [PersonalDataChangeRepository](../../../sif/src/Repository/PersonalDataChangeRepository.php#L7) | [findByRequestId](../../../sif/src/Repository/PersonalDataChangeRepository.php#L9), [create](../../../sif/src/Repository/PersonalDataChangeRepository.php#L44) | `924bbedec534cab54d6318b4fde5c5d51b4d6f77e7fe2c401f4929ca9b936df0` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
