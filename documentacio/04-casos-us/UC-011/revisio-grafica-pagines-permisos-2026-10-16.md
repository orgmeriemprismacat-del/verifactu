# UC-011 · Contrast gràfic, pàgines i permisos

[Portada comuna](README.md) · [Fitxa funcional existent](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-011.md) · [UML integrat](../../../documentacio-pendent-validacio/07-uml-integrat/uc-011-custodia-documents-originals.md)

## 1. Abast i tall

`5693958af0e6f79311f35b75797d9f0b5db231cd` amb hashes LF de les fonts. `CODI_PARCIAL`. Lectura estàtica parcial, 0 superfícies HTTP relacionades. Cap evidència de desplegament. Les associacions per símbol compartit no identifiquen necessàriament la pàgina pròpia de la UC.

## 2. Correspondència funcional i UML

HistoricalInvoiceMigrationService construeix payload i vincula origen legacy; dins transacció fa preflight, importa/reutilitza, reconcilia identitat i cobertura prèvia i registra auditoria; no passa per una emissió nova ordinària.

No s’ha acreditat una frontera HTTP pròpia en les fonts d’aquest contrast. Els components i requisits no es converteixen en pantalla existent. No és prova d’absència a tot el repositori o al hosting.

**Fragment PHP localitzat:** [HistoricalInvoiceMigrationService::importHistoricalInvoice()](../../../sif/src/Service/HistoricalInvoiceMigrationService.php#L39). La seva signatura no acredita l’orquestració completa de la UC.

- classes: [SVG](uml/04-classes-contrast-grafic-2026-10-16.svg) · [font editable](uml/04-classes-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- sequencia: [SVG](uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [font editable](uml/05-sequencia-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.
- activitats: [SVG](uml/06-activitats-contrast-grafic-2026-10-16.svg) · [font editable](uml/06-activitats-contrast-grafic-2026-10-16.mmd) · `FRAGMENT_PARCIAL`.

## 3. Pàgines i permisos per frontera

No hi ha una pàgina/handler propi acreditat en les fonts d’aquest contrast; revisar el canal abans de presentar el flux FINAL com a disponible.

### intranet/SifLegacyInvoiceMutationGuard.php

[Codi local](../../../intranet/SifLegacyInvoiceMutationGuard.php) · `HELPER` · `NO_ES_FRONTERA_HTTP`.

**Associació:** Referència documental explícita, que pot correspondre a dependència compartida.

**Autenticació:** No determinada en aquesta extracció; revisar bootstrap i delegacions.

**Sessió/CSRF:** No acreditat per la simple presència de POST.

**Abast/autorització:** Cal comprovar abast del recurs al servei/policy i tots els callers.

| Línia | Evidència local (presència, no prova de totes les branques) |
| --- | --- |
| [23](../../../intranet/SifLegacyInvoiceMutationGuard.php#L23) | `[$actorId, $roles] = $this->actor($user);` |
| [61](../../../intranet/SifLegacyInvoiceMutationGuard.php#L61) | `[$actorId, $roles] = $this->actor($user);` |
| [99](../../../intranet/SifLegacyInvoiceMutationGuard.php#L99) | `[$actorId, $roles] = $this->actor($user);` |

## 4. Components i traça de signatures

| Font | Declaracions públiques localitzades | SHA-256-LF |
| --- | --- | --- |
| [HistoricalInvoiceMigrationService](../../../sif/src/Service/HistoricalInvoiceMigrationService.php#L13) | [importHistoricalInvoice](../../../sif/src/Service/HistoricalInvoiceMigrationService.php#L39) | `7f7b975cbd1481495a2942072b3e289b18070da4da95412b195d045cc1283855` |
| [HistoricalInvoiceMigrationRepository](../../../sif/src/Repository/HistoricalInvoiceMigrationRepository.php#L9) | [importHistoricalInvoice](../../../sif/src/Repository/HistoricalInvoiceMigrationRepository.php#L20), [findByIdempotencyKey](../../../sif/src/Repository/HistoricalInvoiceMigrationRepository.php#L50) | `ea2b37621d27814b695347897e222d5f9b55ee52372913d76c8eaf5b829c4d69` |

## 5. Proves i evidències

Tres SVG renderitzats amb l’estil compartit, fonts editables i hashes al manifest de fragments. Les proves de permisos i dels stubs terminals són acotades i es detallen al [registre global](../../00-governanca-documental/contrast-grafic-pagines-permisos-129-uc-2026-10-16.json). No es declaren executades totes les acceptacions del cas.

## 6. Pendents i criteri de tancament

Contrastar les branques i els callers restants, configurar i provar permisos positius/negatius per recurs, comprovar les dependències de sessió del canal, i validar el recorregut d’entorn abans de tancar. Els diagrames de casos d’ús, estats i components antics continuen amb el seu tall i límits: els tres fragments nous no equivalen a sis peces íntegrament revalidades. No hi ha regles de negoci noves ni canvis de codi en aquest lot.
