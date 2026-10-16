# UC-018 · Fragments funcionals contrastats

**Bescanviar regal** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-018.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** GiftRedemptionOrchestrator resol context, prepara destí i invoca redeem; redeem bloqueja el dret, comprova titular/caducitat/origen pagat/destí, reserva, atribueix fons i consumeix; després l'orquestrador reconcilia l'ús a la BD legacy.

**Límit de la lectura:** L'orquestrador resol context fiable, prepara destí, consumeix el dret i reconcilia l'ús llegat. Aquestes crides entre dues connexions no acrediten atomicitat distribuïda.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC18-FLOW-001] [CODI_PARCIAL] GiftRedemptionOrchestrator resol context, prepara destí i invoca redeem; redeem bloqueja el dret, comprova titular/caducitat/origen pagat/destí, reserva, atribueix fons i consumeix; després l'orquestrador reconcilia l'ús a la BD legacy. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/GiftRedemptionOrchestrator.php | SHA-256-LF: ad9d3bbad474ef39f0eb826b5c6ca2c37c53a7f493912007dec1b2b11e324143 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/GiftRedemptionService.php | SHA-256-LF: c87ced3128b47466befda670c94d3b78cb2062c07458ae992f8cbe33e132ead9 | OBSERVADA_TALL_LOCAL_2026_10_16

### TP-05 · Autenticació de la intenció no acredita totes les regles comercials

**Comportament i límit:** create.php autentica POST/HMAC i rol configurat, fixa created_by i només bifurca explícitament PACK cap al wrapper propi; els altres source_type entren al servei genèric.

**Aplicació al dossier:** Documentar aquesta bifurcació i els guards efectius; mantenir contractes CURS/PACK/USOC/REGAL diferenciats.

### TP-11 · Bescanvi i reconciliació no són una única transacció distribuïda

**Comportament i límit:** GiftRedemptionOrchestrator separa context/bescanvi SIF i reconciliació llegada; hi ha connexions/fronteres diferents.

**Aplicació al dossier:** Conservar seqüència amb commit SIF i reconciliació posterior; no copiar una garantia d’atomicitat entre sistemes.

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-018.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [create.php](../../../sif/public/api/redsys/intents/create.php#L19) | `451e9b8d67d169e0a9a4bf742673721f114e9e736855ed2c5e04d5eb7b1cb66e` |
| [GiftRedemptionOrchestrator.php](../../../sif/src/Service/GiftRedemptionOrchestrator.php#L7) | `ad9d3bbad474ef39f0eb826b5c6ca2c37c53a7f493912007dec1b2b11e324143` |
| [GiftRedemptionService.php](../../../sif/src/Service/GiftRedemptionService.php#L11) | `c87ced3128b47466befda670c94d3b78cb2062c07458ae992f8cbe33e132ead9` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

- **TP-05 · CONTRAST_DE_CALLERS_I_DEPENDENCIES:** Traçar callers i wrappers per producte amb context congelat, preu, titular, flags i recuperació. Reconciliar les PR obertes abans de promoure el checkout complet.
- **TP-11 · PROVES_DE_RECUPERACIO:** Provar fallada després de commit, recuperació i resultat coherent a canal; identificar consumidor i evidència de cada etapa.

### Implementació i verificació

**Criteri específic pendent:** Interrompre després del consum SIF i abans de reconciliar el llegat; recuperar sense tornar a consumir ni cobrar.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-018.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
