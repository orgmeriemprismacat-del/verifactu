# UC-099 · Fragments funcionals contrastats

**Limitar la intranet de tutors a un circuit no fiscal** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-099.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** Les fronteres internes d'emissió/pagament exigeixen autenticació i rol; el portal tutor no obté aquest dret per identitat compartida. Falta contrast de totes les rutes i proxys del portal abans d'afirmar perímetre complet.

**Límit de la lectura:** És obsolet afirmar que issue.php/register.php no comproven cap autenticació: les fronteres locals són signades i amb rols. Això no certifica totes les rutes ni permisos del portal de tutors.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC99-FLOW-001] [CODI_PARCIAL] Les fronteres internes d'emissió/pagament exigeixen autenticació i rol; el portal tutor no obté aquest dret per identitat compartida. Falta contrast de totes les rutes i proxys del portal abans d'afirmar perímetre complet. | Fonts: SRC-901, SRC-902, SRC-903, SRC-904 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/InvoiceService.php | SHA-256-LF: 65aa84ac7b7a6e09e67af17a4a3f0e85de7b46e31f46c6003d7dfc89173f7cdb | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/PaymentService.php | SHA-256-LF: 34377de4d7768fc6d9cc86ac7caf80bcbf7802bed3475a6bc1314cc81f529552 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-903 | sif/public/api/factures/issue.php | SHA-256-LF: 540c912e8152a2f8e4bfbe781984e710ca5559ba6fb1f78cc444f087190e2935 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-904 | sif/public/api/payments/register.php | SHA-256-LF: 4e2cf1c5af6673d94baa316fdd90975d71b4989419be5e6a4c5d5ea980b053f9 | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-099.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [InvoiceService.php](../../../sif/src/Service/InvoiceService.php#L27) | `65aa84ac7b7a6e09e67af17a4a3f0e85de7b46e31f46c6003d7dfc89173f7cdb` |
| [PaymentService.php](../../../sif/src/Service/PaymentService.php#L9) | `34377de4d7768fc6d9cc86ac7caf80bcbf7802bed3475a6bc1314cc81f529552` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Intentar ordre de venda amb actor tutor i comprovar denegació a servidor, inclosos proxys i rutes alternatives.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-099.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
