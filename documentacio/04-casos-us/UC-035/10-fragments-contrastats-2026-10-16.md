# UC-035 · Fragments funcionals contrastats

**Consultar registre, cadena i estat AEAT** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-035.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** Els repositoris permeten consultar registre, cua i intents; una consulta ha de separar aquests estats i l'abast de l'actor. No s'acredita amb aquesta lectura tota la interfície d'auditor ni una resposta de producció.

**Límit de la lectura:** Registre, cadena, cua i resposta externa són fonts diferents. Tenir repositoris consultables no certifica tota la interfície d'auditor ni la resposta remota de producció.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC35-FLOW-001] [CODI_PARCIAL] Els repositoris permeten consultar registre, cua i intents; una consulta ha de separar aquests estats i l'abast de l'actor. No s'acredita amb aquesta lectura tota la interfície d'auditor ni una resposta de producció. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Repository/FiscalRecordRepository.php | SHA-256-LF: e42729f0b21ec1a7ff370f8c56f055dde03bc13a51cfa63747b447f13a1df0c6 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Repository/AeatSubmissionAttemptRepository.php | SHA-256-LF: 0aa47e0bbfa3d48cf3c9cc05355c1742053fe8d41cc366349bdbaa3a3d20a365 | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-035.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [AeatSubmissionAttemptRepository.php](../../../sif/src/Repository/AeatSubmissionAttemptRepository.php#L7) | `0aa47e0bbfa3d48cf3c9cc05355c1742053fe8d41cc366349bdbaa3a3d20a365` |
| [FiscalRecordRepository.php](../../../sif/src/Repository/FiscalRecordRepository.php#L7) | `e42729f0b21ec1a7ff370f8c56f055dde03bc13a51cfa63747b447f13a1df0c6` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Consultar registre pendent i acceptat amb els intents corresponents, evitant equiparar estat local i acceptació externa.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-035.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
