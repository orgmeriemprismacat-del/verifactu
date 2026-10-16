# UC-020a · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-020a.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-020a-validar-carnet-jove.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `DISSENY_PARCIAL`. Lectura estàtica parcial, 0 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

El dret Carnet Jove necessita entrada i resposta de verificació pròpies, classificació de fallada i oferta congelada abans d'intenció; el handler CURS només acredita una peça posterior, no la validació Carnet Jove.

No s’ha acreditat una frontera HTTP pròpia en les fonts d’aquest contrast. Els components i requisits no es converteixen en pantalla existent. No és prova d’absència a tot el repositori o al hosting.

**Fragment PHP localitzat:** [RedsysCourseInvoiceService::sourceType()](../../../sif/src/Service/RedsysCourseInvoiceService.php#L26). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `SUPORT_PHP_I_LIMITS_FINAL`.

## 3. Pàgines i permisos per frontera

No hi ha una pàgina/handler propi acreditat en les fonts d’aquest contrast; revisar el canal abans de presentar el flux FINAL com a disponible.

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [RedsysCourseInvoiceService](../../../sif/src/Service/RedsysCourseInvoiceService.php#L9) | [sourceType](../../../sif/src/Service/RedsysCourseInvoiceService.php#L26), [issueFromIntentSnapshot](../../../sif/src/Service/RedsysCourseInvoiceService.php#L31), [resumeReceiptSettlement](../../../sif/src/Service/RedsysCourseInvoiceService.php#L37), [issueReceiptSettlement](../../../sif/src/Service/RedsysCourseInvoiceService.php#L42), [issueFromValidatedNotification](../../../sif/src/Service/RedsysCourseInvoiceService.php#L93) | `d169278430536091ee7556ab6d51927e269269e40994608d4ebf462fc1742a69` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
