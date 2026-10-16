# UC-022 · Fragments funcionals contrastats

**Registrar transferència** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-022.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** ManualPaymentService consulta factura per UUID o número i construeix pagament d'ingrés acreditat; PaymentService valida data/import/assignacions i compara reús; la consulta bancària externa no la fa el builder.

**Límit de la lectura:** Registrar transferència és declarar i atribuir un ingrés ja acreditat. El builder no consulta el banc; el nucli sí valida import, data i conservació de les assignacions.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC22-FLOW-001] [CODI_PARCIAL] ManualPaymentService consulta factura per UUID o número i construeix pagament d'ingrés acreditat; PaymentService valida data/import/assignacions i compara reús; la consulta bancària externa no la fa el builder. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/ManualPaymentService.php | SHA-256-LF: 4615f3db46fad6e3c2d8d79db6c8d5b6e4c13a06e5c78b483b206774907cd040 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/PaymentPayloadValidator.php | SHA-256-LF: 70048e5599834e264060511b718d7e3b7f052bd5f330053158ed73677a55caf7 | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-022.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [ManualPaymentService.php](../../../sif/src/Service/ManualPaymentService.php#L8) | `4615f3db46fad6e3c2d8d79db6c8d5b6e4c13a06e5c78b483b206774907cd040` |
| [PaymentPayloadValidator.php](../../../sif/src/Service/PaymentPayloadValidator.php#L7) | `70048e5599834e264060511b718d7e3b7f052bd5f330053158ed73677a55caf7` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Presentar referència bancària repetida amb mateix i diferent import; comprovar reús o conflicte sense doble cobrament.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-022.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
