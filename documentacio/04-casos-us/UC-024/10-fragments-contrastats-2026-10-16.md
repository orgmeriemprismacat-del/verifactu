# UC-024 · Fragments funcionals contrastats

**Registrar cobrament de reclamació** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-024.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** ClaimPaymentService resol factura i saldo amb guard específic, construeix el cobrament i el registra; el resultat s'ha de reconciliar amb el rebut i la reclamació originals; no es crea el deute en registrar l'ingrés.

**Límit de la lectura:** Cobrar una reclamació no és crear el deute ni una nova factura. L'import ha de correspondre a saldo conegut i a rebut acreditat, conservant el vincle a la factura original.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC24-FLOW-001] [CODI_PARCIAL] ClaimPaymentService resol factura i saldo amb guard específic, construeix el cobrament i el registra; el resultat s'ha de reconciliar amb el rebut i la reclamació originals; no es crea el deute en registrar l'ingrés. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/ClaimPaymentService.php | SHA-256-LF: 05665b7907081a4c9d75093b3382880bb9db3ab9482071cbf64363e80f7f1d24 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/ClaimPaymentBalanceGuard.php | SHA-256-LF: fff34c210d7b49fe715d0759fbe4874b5150de4e00dbfe0ed0f4dfb8cb4b922a | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-024.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [ClaimPaymentBalanceGuard.php](../../../sif/src/Service/ClaimPaymentBalanceGuard.php#L8) | `fff34c210d7b49fe715d0759fbe4874b5150de4e00dbfe0ed0f4dfb8cb4b922a` |
| [ClaimPaymentService.php](../../../sif/src/Service/ClaimPaymentService.php#L8) | `05665b7907081a4c9d75093b3382880bb9db3ab9482071cbf64363e80f7f1d24` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Registrar import superior al pendent, saldo desconegut i mateix rebut dues vegades; comprovar bloqueig o reús coherent.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-024.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
