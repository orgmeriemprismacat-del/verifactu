# UC-092 · Fragments funcionals contrastats

**Registrar venda manual des d'intranet o telèfon** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-092.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** La via manual de curs consulta origen per IDPAG i prepara emissió; la factura abans de cobrament és una altra via; el caller ha d'acreditar oferta, receptor i ingrés real abans d'afegir payment al payload.

**Límit de la lectura:** Venda telefònica o manual requereix oferta acceptada i estat real d'ingrés; una trucada no és CHARGE. Existeixen serveis d'emissió, però no acrediten totes les pantalles de venda.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC92-FLOW-001] [CODI_PARCIAL] La via manual de curs consulta origen per IDPAG i prepara emissió; la factura abans de cobrament és una altra via; el caller ha d'acreditar oferta, receptor i ingrés real abans d'afegir payment al payload. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/ManualCourseInvoiceService.php | SHA-256-LF: 9d062688d062522a17bc3ae1783ac183e5d56dd65390d86b0735bfc9016c0e80 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/InvoiceBeforePaymentService.php | SHA-256-LF: 60515b7db931becd2b3e2a929c2fd244ce2c93e501255e12360f97d3fe53741a | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-092.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [InvoiceBeforePaymentService.php](../../../sif/src/Service/InvoiceBeforePaymentService.php#L7) | `60515b7db931becd2b3e2a929c2fd244ce2c93e501255e12360f97d3fe53741a` |
| [ManualCourseInvoiceService.php](../../../sif/src/Service/ManualCourseInvoiceService.php#L8) | `9d062688d062522a17bc3ae1783ac183e5d56dd65390d86b0735bfc9016c0e80` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Fer venda sense ingrés, amb factura prèvia i amb cobrament acreditat; distingir les tres sortides.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-092.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
