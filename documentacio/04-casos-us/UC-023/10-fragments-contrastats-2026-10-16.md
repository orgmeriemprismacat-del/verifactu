# UC-023 · Fragments funcionals contrastats

**Registrar fracció** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-023.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** La via manual registra una fracció contra factura existent; els allocators distribueixen descompte sense repetir-lo; la via d'emissió per rebut només crea cobertura per part cobrada encara no facturada, segons el contracte específic.

**Límit de la lectura:** La definició antiga limitada sempre a factura existent és incompleta: les decisions de fraccionament admeten nova cobertura només sobre part cobrada no facturada. Via manual existent i emissió per fracció tenen contractes separats.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC23-FLOW-001] [CODI_PARCIAL] La via manual registra una fracció contra factura existent; els allocators distribueixen descompte sense repetir-lo; la via d'emissió per rebut només crea cobertura per part cobrada encara no facturada, segons el contracte específic. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/ManualInstallmentPaymentService.php | SHA-256-LF: 101adb49d23a7c629db9eafba272a697b33203cb701ba8871af391361eea5d00 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/CourseInstallmentDiscountAllocator.php | SHA-256-LF: 4eba51879197e3518a41e21cf2131e957e42f5240b6bbe2fe04ffe07861c5471 | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-023.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [CourseInstallmentDiscountAllocator.php](../../../sif/src/Service/CourseInstallmentDiscountAllocator.php#L19) | `4eba51879197e3518a41e21cf2131e957e42f5240b6bbe2fe04ffe07861c5471` |
| [ManualInstallmentPaymentService.php](../../../sif/src/Service/ManualInstallmentPaymentService.php#L8) | `101adb49d23a7c629db9eafba272a697b33203cb701ba8871af391361eea5d00` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Provar factura prèvia total, cobertura parcial i dues fraccions, sense repetir descompte ni perdre cèntims.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-023.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
