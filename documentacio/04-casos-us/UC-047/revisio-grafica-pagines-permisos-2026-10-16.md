# UC-047 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-047.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-047-sincronitzar-estat-cap-llegat.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 0 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

El caller completa efecte SIF i després invoca projecció; LegacySyncService disposa de projeccions específiques de grup/pack i resum; una fallada en l'altra connexió no forma rollback distribuït del commit fiscal.

No s’ha acreditat una frontera HTTP pròpia en les fonts d’aquest contrast. Els components i requisits no es converteixen en pantalla existent. No és prova d’absència a tot el repositori o al hosting.

**Fragment PHP localitzat:** [LegacySyncService::syncAfterSifSuccess()](../../../sif/src/Service/LegacySyncService.php#L199). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

No hi ha una pàgina/handler propi acreditat en les fonts d’aquest contrast; revisar el canal abans de presentar el flux FINAL com a disponible.

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [LegacySyncService](../../../sif/src/Service/LegacySyncService.php#L8) | [syncGroupPaymentProjection](../../../sif/src/Service/LegacySyncService.php#L20), [syncPackFullPayment](../../../sif/src/Service/LegacySyncService.php#L121), [syncAfterSifSuccess](../../../sif/src/Service/LegacySyncService.php#L199) | `9366283528f5aa01976c7c2d3d775003a6b7d8322ec84a51f8229b859494001e` |
| [LegacySyncRepository](../../../sif/src/Repository/LegacySyncRepository.php#L5) | [syncInscripcioSummary](../../../sif/src/Repository/LegacySyncRepository.php#L7), [syncGiftSummary](../../../sif/src/Repository/LegacySyncRepository.php#L33), [groupPaymentState](../../../sif/src/Repository/LegacySyncRepository.php#L56), [syncGroupPaymentTarget](../../../sif/src/Repository/LegacySyncRepository.php#L70), [activatePaidGroupMorosos](../../../sif/src/Repository/LegacySyncRepository.php#L94), [packPaymentState](../../../sif/src/Repository/LegacySyncRepository.php#L106), [syncVerifiedPackTarget](../../../sif/src/Repository/LegacySyncRepository.php#L121), [syncPackFullPayment](../../../sif/src/Repository/LegacySyncRepository.php#L144) | `f3e601a4854ad4fa0758d7654ca96716896bab710d5fa7faad6ce7349e882cb2` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
