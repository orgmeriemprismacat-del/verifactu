# UC-075 · Fragments funcionals contrastats

**Crear un registre d'anul·lació** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-075.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** L'executor ANULACIO exigeix factura apta, registre anterior, estat de cua i transició vàlida; construeix/reutilitza corrector amb hash de petició. La procedència fiscal s'ha d'acreditar abans d'invocar-lo.

**Límit de la lectura:** L'executor d'anul·lació fiscal és diferent del classificador i de la baixa. La presència d'un executor no valida jurídicament tots els escenaris que l'UML pot proposar.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC75-FLOW-001] [CODI_PARCIAL] L'executor ANULACIO exigeix factura apta, registre anterior, estat de cua i transició vàlida; construeix/reutilitza corrector amb hash de petició. La procedència fiscal s'ha d'acreditar abans d'invocar-lo. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/FiscalRecordService.php | SHA-256-LF: 95202b3a94c8de77287240e6ebb99f1aae5ef699a361e18f182cbe58ee1f24a4 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Repository/FiscalCorrectionDecisionRepository.php | SHA-256-LF: 1774b5c6d663833b9d1b4c31c689462242365e90920518e65c12c53344c7a853 | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-075.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [FiscalCorrectionDecisionRepository.php](../../../sif/src/Repository/FiscalCorrectionDecisionRepository.php#L7) | `1774b5c6d663833b9d1b4c31c689462242365e90920518e65c12c53344c7a853` |
| [FiscalRecordService.php](../../../sif/src/Service/FiscalRecordService.php#L10) | `95202b3a94c8de77287240e6ebb99f1aae5ef699a361e18f182cbe58ee1f24a4` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Crear corrector autoritzat i comprovar vincle, ordre de cadena i absència de baixa o REFUND implícits.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-075.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
