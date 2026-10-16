# UC-119 · Fragments funcionals contrastats

**Gestionar el cicle complet d'un regal o codi de bescanvi** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-119.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** La compra emet dret amb origen pagat; el bescanvi resol context/destí i consumeix amb fons dins SIF; la reconciliació d'USAT al llegat és posterior i no transacció distribuïda. El cicle complet continua limitat pels canals.

**Límit de la lectura:** L'afirmació antiga que no hi ha writer de drets ni orquestrador de bescanvi queda superada en aquests components. El cicle complet i la reconciliació entre BDs continuen parcials.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC119-OUT-001] [CODI_CONTRASTAT_ACOTAT] En el fragment de bescanvi execute retorna stage, redemption i legacy_reconciliation. Si falla reconcile després del consum, el commit SIF pot existir encara que el caller rebi error; cal recuperar, no recomençar la compra. | Fonts: SRC-901, SRC-902, SRC-903, SRC-904, SRC-905 | Bloqueja tancament complet: SÍ
- [UC119-FLOW-001] [CODI_PARCIAL] La compra emet dret amb origen pagat; el bescanvi resol context/destí i consumeix amb fons dins SIF; la reconciliació d'USAT al llegat és posterior i no transacció distribuïda. El cicle complet continua limitat pels canals. | Fonts: SRC-901, SRC-902, SRC-903, SRC-904, SRC-905 | Bloqueja tancament complet: SÍ
- [UC119-ALT-001] [CODI_CONTRASTAT_ACOTAT] redeem recupera CONSUMED només per destí coherent, valida origen pagat i titular i rebutja codi no disponible/caducat. La fallada de projecció legacy requereix reprendre aquesta fase sense segon consum. | Fonts: SRC-901, SRC-902, SRC-903, SRC-904, SRC-905 | Bloqueja tancament complet: SÍ
- [UC119-AUD-001] [CODI_CONTRASTAT_ACOTAT] La reserva/consum i atribució de fons SIF són una fase transaccional; l’ús legacy es reconcilia després amb una altra connexió. No s’afirma transacció distribuïda ni auditoria universal de tots els canals. | Fonts: SRC-901, SRC-902, SRC-903, SRC-904, SRC-905 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/GiftEntitlementIssuerService.php | SHA-256-LF: 2a7ad08c4e81508f667e091966f876ac304935cbabd505deca0d3952064db267 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/GiftRedemptionOrchestrator.php | SHA-256-LF: ad9d3bbad474ef39f0eb826b5c6ca2c37c53a7f493912007dec1b2b11e324143 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-903 | sif/src/Service/GiftRedemptionService.php | SHA-256-LF: c87ced3128b47466befda670c94d3b78cb2062c07458ae992f8cbe33e132ead9 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-904 | sif/src/Repository/CommercialEntitlementRepository.php | SHA-256-LF: 0df84618254365426073f0e11cfa1973a604d36e4ad3bce8285dd2291a942388 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-905 | sif/src/Service/LegacyGiftUsageReconciler.php | SHA-256-LF: 089c8acd763d292eceecd0f19ac09c455d6c81162326197f3ab2e694fbc1129f | OBSERVADA_TALL_LOCAL_2026_10_16

### TP-11 · Bescanvi i reconciliació no són una única transacció distribuïda

**Comportament i límit:** GiftRedemptionOrchestrator separa context/bescanvi SIF i reconciliació llegada; hi ha connexions/fronteres diferents.

**Aplicació al dossier:** Conservar seqüència amb commit SIF i reconciliació posterior; no copiar una garantia d’atomicitat entre sistemes.

## UML

Classes, seqüència i activitats del fragment DESENVOLUPAT es consulten en peces locals amb SVG i font editable: [classes](04-classes-fragment-desenvolupat.md), [seqüència](05-sequencia-fragment-desenvolupat.md) i [activitats](06-activitats-fragment-desenvolupat.md). FINAL i la resta de l’abast continuen pendents.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-119.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [GiftEntitlementIssuerService.php](../../../sif/src/Service/GiftEntitlementIssuerService.php#L17) | `2a7ad08c4e81508f667e091966f876ac304935cbabd505deca0d3952064db267` |
| [GiftRedemptionOrchestrator.php](../../../sif/src/Service/GiftRedemptionOrchestrator.php#L7) | `ad9d3bbad474ef39f0eb826b5c6ca2c37c53a7f493912007dec1b2b11e324143` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

- **TP-11 · PROVES_DE_RECUPERACIO:** Provar fallada després de commit, recuperació i resultat coherent a canal; identificar consumidor i evidència de cada etapa.

### Implementació i verificació

**Criteri específic pendent:** Seguir compra, dret, bescanvi i recuperació d'error llegat amb una sola procedència de fons.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-119.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
