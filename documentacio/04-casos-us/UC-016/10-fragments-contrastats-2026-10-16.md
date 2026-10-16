# UC-016 · Fragments funcionals contrastats

**Facturar grup** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-016.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** GroupInvoiceCommercialStager prepara obligació, participants i receptor; el servei d'intenció conserva el snapshot de grup; el rebut confirmat es distribueix segons cobertura i fons; el suport a receptors plurals continua separat de monoreceptor.

**Límit de la lectura:** Grup, pagador, responsable i receptor fiscal són identitats diferents. El suport monoreceptor local no acredita un executor de diverses factures noves per receptors diferents.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC16-FLOW-001] [CODI_PARCIAL] GroupInvoiceCommercialStager prepara obligació, participants i receptor; el servei d'intenció conserva el snapshot de grup; el rebut confirmat es distribueix segons cobertura i fons; el suport a receptors plurals continua separat de monoreceptor. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/GroupInvoiceCommercialStager.php | SHA-256-LF: 4ee5d7a7043cb5a56af9279f2b382760563fd6c1bebce58fda6ecd697c25d89f | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/RedsysGroupPaymentIntentService.php | SHA-256-LF: 7f29c040b1e48741a2f4dda4162f5ef3b2fe79909c0514be1efc8d06c05ea16f | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-016.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [GroupInvoiceCommercialStager.php](../../../sif/src/Service/GroupInvoiceCommercialStager.php#L13) | `4ee5d7a7043cb5a56af9279f2b382760563fd6c1bebce58fda6ecd697c25d89f` |
| [RedsysGroupPaymentIntentService.php](../../../sif/src/Service/RedsysGroupPaymentIntentService.php#L11) | `7f29c040b1e48741a2f4dda4162f5ef3b2fe79909c0514be1efc8d06c05ea16f` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Provar dues fraccions, factura prèvia i pagador diferent; rebutjar multireceptor no suportat abans del CHARGE.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-016.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
