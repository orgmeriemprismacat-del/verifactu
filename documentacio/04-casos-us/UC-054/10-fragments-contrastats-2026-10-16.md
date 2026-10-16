# UC-054 · Fragments funcionals contrastats

**Operar la cua fiscal i tractar la resposta AEAT** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-054.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** La cua reclama registre immutable, conserva intent i resposta i distingeix estats terminals, reintent i revisió; l'operació del conjunt necessita mètriques i revisió de feines incertes, sense reclassificar-les com acceptades.

**Límit de la lectura:** El nucli fiscal conserva cua i intents; les negacions antigues d'aquesta persistència s'han de llegir amb el seu tall. Retry, REVIEW i DEAD_LETTER no són acceptació externa.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC54-FLOW-001] [CODI_PARCIAL] La cua reclama registre immutable, conserva intent i resposta i distingeix estats terminals, reintent i revisió; l'operació del conjunt necessita mètriques i revisió de feines incertes, sense reclassificar-les com acceptades. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Repository/FiscalQueueRepository.php | SHA-256-LF: fecd2537536e958fe346f0e21f82c0a48a12a55af3e80864a379498fddaf107e | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Repository/AeatSubmissionAttemptRepository.php | SHA-256-LF: 0aa47e0bbfa3d48cf3c9cc05355c1742053fe8d41cc366349bdbaa3a3d20a365 | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-054.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [AeatSubmissionAttemptRepository.php](../../../sif/src/Repository/AeatSubmissionAttemptRepository.php#L7) | `0aa47e0bbfa3d48cf3c9cc05355c1742053fe8d41cc366349bdbaa3a3d20a365` |
| [FiscalQueueRepository.php](../../../sif/src/Repository/FiscalQueueRepository.php#L9) | `fecd2537536e958fe346f0e21f82c0a48a12a55af3e80864a379498fddaf107e` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Comprovar que REVIEW apareix com a feina pendent i no entra a reenviament cec per una recuperació de lock.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-054.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
