# UC-030 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-030.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-030-anul-lar-registre-improcedent.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 0 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

FiscalRecordService carrega factura i últim registre amb lock, comprova cua anterior, construeix ANULACIO i clau/hash de petició; reutilitza si coincideix o valida transició i crea corrector, sense baixa acadèmica implícita.

No s’ha acreditat una frontera HTTP pròpia en les fonts d’aquest contrast. Els components i requisits no es converteixen en pantalla existent. No és prova d’absència a tot el repositori o al hosting.

**Fragment PHP localitzat:** [FiscalRecordService::createCancellationByUuid()](../../../sif/src/Service/FiscalRecordService.php#L20). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

No hi ha una pàgina/handler propi acreditat en les fonts d’aquest contrast; revisar el canal abans de presentar el flux FINAL com a disponible.

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [FiscalRecordService](../../../sif/src/Service/FiscalRecordService.php#L10) | [createCancellationByUuid](../../../sif/src/Service/FiscalRecordService.php#L20), [createCancellationByNumVisible](../../../sif/src/Service/FiscalRecordService.php#L25), [createSubsanationByUuid](../../../sif/src/Service/FiscalRecordService.php#L30), [createSubsanationByNumVisible](../../../sif/src/Service/FiscalRecordService.php#L35) | `95202b3a94c8de77287240e6ebb99f1aae5ef699a361e18f182cbe58ee1f24a4` |
| [FiscalRecordRepository](../../../sif/src/Repository/FiscalRecordRepository.php#L7) | [findQueuedResult](../../../sif/src/Repository/FiscalRecordRepository.php#L13), [latestForInvoice](../../../sif/src/Repository/FiscalRecordRepository.php#L52), [queueStateForRecord](../../../sif/src/Repository/FiscalRecordRepository.php#L66), [create](../../../sif/src/Repository/FiscalRecordRepository.php#L98), [previewPayload](../../../sif/src/Repository/FiscalRecordRepository.php#L134) | `e42729f0b21ec1a7ff370f8c56f055dde03bc13a51cfa63747b447f13a1df0c6` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
