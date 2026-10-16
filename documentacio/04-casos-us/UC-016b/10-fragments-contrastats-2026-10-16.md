# UC-016b · Fragments funcionals contrastats

**Treure participant després d'emetre** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-016b.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** El servei de retirada calcula un pla a partir de participant, imports atribuïts i política explícita; el pont canònic prepara decisió compatible; la retirada acadèmica, el corrector i el retorn requereixen executors i evidències separats.

**Límit de la lectura:** Hi ha planificador i pont canònic de retirada. La baixa d'un membre no concedeix per si sola devolució de tota la factura ni autoritza a refer el preu dels altres.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC16B-FLOW-001] [CODI_PARCIAL] El servei de retirada calcula un pla a partir de participant, imports atribuïts i política explícita; el pont canònic prepara decisió compatible; la retirada acadèmica, el corrector i el retorn requereixen executors i evidències separats. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/GroupParticipantRemovalDecisionService.php | SHA-256-LF: 6de16f490bec6aca5829ba7670691e78ffa3f94f8a7205b533732066bf5cd068 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/GroupParticipantRemovalCanonicalBridge.php | SHA-256-LF: bdaff143df760def291a7eaff7a57efea366816f9545dcf214450461b84ab5cd | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-016b.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [GroupParticipantRemovalCanonicalBridge.php](../../../sif/src/Service/GroupParticipantRemovalCanonicalBridge.php#L8) | `bdaff143df760def291a7eaff7a57efea366816f9545dcf214450461b84ab5cd` |
| [GroupParticipantRemovalDecisionService.php](../../../sif/src/Service/GroupParticipantRemovalDecisionService.php#L7) | `6de16f490bec6aca5829ba7670691e78ffa3f94f8a7205b533732066bf5cd068` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Retirar un membre d'una factura compartida i comprovar import atribuït, política de repreu i preservació dels altres membres.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-016b.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
