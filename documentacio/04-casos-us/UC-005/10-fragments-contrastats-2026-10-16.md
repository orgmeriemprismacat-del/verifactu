# UC-005 · Fragments funcionals contrastats

**Crear rectificativa** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-005.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** RectificationCommandService separa preview i confirmació amb evidència; ManualRectificationService consulta l'original, construeix un payload nou i el passa al nucli; factura rectificativa i devolució monetària continuen essent execucions diferents.

**Límit de la lectura:** La rectificativa és un document nou amb vincle a l'original; el payload i l'evidència de classificació s'han de validar abans d'executar. No confondre-la amb un REFUND.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC05-FLOW-001] [CODI_PARCIAL] RectificationCommandService separa preview i confirmació amb evidència; ManualRectificationService consulta l'original, construeix un payload nou i el passa al nucli; factura rectificativa i devolució monetària continuen essent execucions diferents. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/RectificationCommandService.php | SHA-256-LF: 9ed20aebe72a538e9303ae73fa008bb6131a2cd7de6c7d1f1036a4649910a003 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/ManualRectificationService.php | SHA-256-LF: 182233be4575174e2a87f21203ddf20f98f81fc4a3df5888868ce4e907f9ae1d | OBSERVADA_TALL_LOCAL_2026_10_16

### TP-09 · Correcció fiscal específica i receptor estranger

**Comportament i límit:** Existeix approveRectification amb classificacions suportades i controls específics; no és absència universal de servei ni classificador fiscal universal. La revisió prèvia UC-087 identifica límits diferents entre checkout, validador i mapper.

**Aplicació al dossier:** Traspassar només el contracte tècnic de correccions suportades; conservar les limitacions d’UC-087 en la seva fitxa ja revisada.

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-005.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [FiscalCorrectionClassifier.php](../../../sif/src/Service/FiscalCorrectionClassifier.php#L58) | `b3093a4dbca0b05ac4d388e787b2d2100c105e5a6a27ee54fc128dd8fbb64143` |
| [ManualRectificationService.php](../../../sif/src/Service/ManualRectificationService.php#L9) | `182233be4575174e2a87f21203ddf20f98f81fc4a3df5888868ce4e907f9ae1d` |
| [RectificationCommandService.php](../../../sif/src/Service/RectificationCommandService.php#L11) | `9ed20aebe72a538e9303ae73fa008bb6131a2cd7de6c7d1f1036a4649910a003` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

- **TP-09 · VALIDACIO_FISCAL_PENDENT_EN_L_ABAST_IDENTIFICAT:** Contrastar cada tipus de correcció i mapper amb el seu contracte i assessorament pendent. No convertir els valors implementats en nova aprovació fiscal.

### Implementació i verificació

**Criteri específic pendent:** Comprovar diferències i substitució, receptor corregit, manca d'evidència fiscal i reintent sense duplicar documents.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-005.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
