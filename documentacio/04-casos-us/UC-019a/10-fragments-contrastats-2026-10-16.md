# UC-019a · Fragments funcionals contrastats

**Facturar part de l'alumne USOC** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-019a.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** El handler USOC_ALUMNE rep notificació/snapshot validats, construeix emissió de la part alumne i relaciona l'expedient; l'import de l'entitat no es converteix en cobrament de l'alumne.

**Límit de la lectura:** La part de l'alumne té obligació i traça pròpies. La regla comercial de 10 EUR no prova per si sola receptor fiscal, tractament ni factura de l'altra part.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC19A-FLOW-001] [CODI_PARCIAL] El handler USOC_ALUMNE rep notificació/snapshot validats, construeix emissió de la part alumne i relaciona l'expedient; l'import de l'entitat no es converteix en cobrament de l'alumne. | Fonts: SRC-901 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/RedsysUsocInvoiceService.php | SHA-256-LF: becfb40044b3dbdcc11aceff98c198218b8c71315b7390be29dd21782fbb7165 | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-019a.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [RedsysUsocInvoiceService.php](../../../sif/src/Service/RedsysUsocInvoiceService.php#L12) | `becfb40044b3dbdcc11aceff98c198218b8c71315b7390be29dd21782fbb7165` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Registrar part alumne i reintentar el mateix rebut, comprovant que el saldo USOC no s'imputa com a pagament de l'alumne.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-019a.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
