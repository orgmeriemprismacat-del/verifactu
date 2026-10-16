# UC-012 · Fragments funcionals contrastats

**Gestionar el cicle de morositat i reclamació** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-012.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** DebtClaimPolicy avalua la regla de reclamació; el productor específic prepara notificació quan correspon; ClaimPaymentService registra separadament un ingrés ja rebut contra factura existent. L'avís no és cobrament.

**Límit de la lectura:** Hi ha polítiques i notificació de reclamació a més del registre d'un ingrés rebut. L'antiga limitació del cas al builder de cobrament no descriu tot el codi local.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC12-FLOW-001] [CODI_PARCIAL] DebtClaimPolicy avalua la regla de reclamació; el productor específic prepara notificació quan correspon; ClaimPaymentService registra separadament un ingrés ja rebut contra factura existent. L'avís no és cobrament. | Fonts: SRC-901, SRC-902, SRC-903 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/DebtClaimPolicy.php | SHA-256-LF: a51bb9743663cb713b701d955b72a5537bed836988eaedf680e0e7e15829d8ca | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/DebtClaimNotificationService.php | SHA-256-LF: c9f5d7b084844694f2ccb7ff8b2316fa52126f81123b4334156330810b3a9ef1 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-903 | sif/src/Service/ClaimPaymentService.php | SHA-256-LF: 05665b7907081a4c9d75093b3382880bb9db3ab9482071cbf64363e80f7f1d24 | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-012.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [ClaimPaymentService.php](../../../sif/src/Service/ClaimPaymentService.php#L8) | `05665b7907081a4c9d75093b3382880bb9db3ab9482071cbf64363e80f7f1d24` |
| [DebtClaimNotificationService.php](../../../sif/src/Service/DebtClaimNotificationService.php#L10) | `c9f5d7b084844694f2ccb7ff8b2316fa52126f81123b4334156330810b3a9ef1` |
| [DebtClaimPolicy.php](../../../sif/src/Service/DebtClaimPolicy.php#L9) | `a51bb9743663cb713b701d955b72a5537bed836988eaedf680e0e7e15829d8ca` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Separar generació d'avís, deute conegut i pagament posterior; rebutjar saldo desconegut i evitar doble reclamació.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-012.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
