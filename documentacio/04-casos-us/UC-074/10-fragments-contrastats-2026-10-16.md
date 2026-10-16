# UC-074 · Fragments funcionals contrastats

**Classificar una correcció fiscal** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-074.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** approveRectification exigeix configuració de font/política i actor, normalitza correcció i valida classificació; per RECIPIENT_CORRECTION exigeix R4/SUBSTITUCIO, canvi real de billing i preservació d'imports/règim. No és classificador automàtic universal.

**Límit de la lectura:** FiscalCorrectionClassifier ja existeix i approveRectification té polítiques i fonts explícites. Queda superada la negació de classe; el nom no acredita un classificador universal de qualsevol correcció.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC74-IN-001] [CODI_CONTRASTAT_ACOTAT] approveRectification rep actor resolt, UUID de factura, correcció, approval explícit i context. Exigeix sourceEnvironment i policyVersion configurats; approval admet reason_code, invoice_type i rectification_mode. | Fonts: SRC-901, SRC-902, SRC-903, SRC-904 | Bloqueja tancament complet: SÍ
- [UC74-RUL-001] [CODI_CONTRASTAT_ACOTAT] Per RECIPIENT_CORRECTION el codi exigeix R4 i SUBSTITUCIO, billing realment canviat i preservació dels imports fiscals i IVA_REGIM. És el contracte implementat, no una qualificació legal universal. | Fonts: SRC-901, SRC-902, SRC-903, SRC-904 | Bloqueja tancament complet: SÍ
- [UC74-OUT-001] [CODI_CONTRASTAT_ACOTAT] Retorna evidència de decisió rectificativa nova o equivalent amb traça; no emet factura ni executa devolució. Els executors UC-005 i els altres correctors són passos diferents. | Fonts: SRC-901, SRC-902, SRC-903, SRC-904 | Bloqueja tancament complet: SÍ
- [UC74-FLOW-001] [CODI_PARCIAL] approveRectification exigeix configuració de font/política i actor, normalitza correcció i valida classificació; per RECIPIENT_CORRECTION exigeix R4/SUBSTITUCIO, canvi real de billing i preservació d'imports/règim. No és classificador automàtic universal. | Fonts: SRC-901, SRC-902, SRC-903, SRC-904 | Bloqueja tancament complet: SÍ
- [UC74-ALT-001] [CODI_CONTRASTAT_ACOTAT] Es cerca decisió aprovada equivalent per fingerprints d’origen/correcció i política. Una font no apta, tipus incompatible o canvi d’import en correcció de receptor bloqueja abans de donar evidència executable. | Fonts: SRC-901, SRC-902, SRC-903, SRC-904 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/FiscalCorrectionClassifier.php | SHA-256-LF: b3093a4dbca0b05ac4d388e787b2d2100c105e5a6a27ee54fc128dd8fbb64143 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/FiscalCorrectionApprovalService.php | SHA-256-LF: 6a41569c9f934b83661001b8c0257cbcff2c28da7903dc3eea8516995dc9243f | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-903 | sif/src/Service/ManualRectificationPayloadBuilder.php | SHA-256-LF: 62abbbe4eb955dbd344e38e2269f62719efb425ebb722a5a4b5ad9e0aafa8243 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-904 | sif/src/Service/FiscalCorrectionDecisionGuard.php | SHA-256-LF: a32491c57f9776267b3fe66240151ba57fbdfc482d6e26d31856ff177d15c6e9 | OBSERVADA_TALL_LOCAL_2026_10_16

### TP-09 · Correcció fiscal específica i receptor estranger

**Comportament i límit:** Existeix approveRectification amb classificacions suportades i controls específics; no és absència universal de servei ni classificador fiscal universal. La revisió prèvia UC-087 identifica límits diferents entre checkout, validador i mapper.

**Aplicació al dossier:** Traspassar només el contracte tècnic de correccions suportades; conservar les limitacions d’UC-087 en la seva fitxa ja revisada.

## UML

Classes, seqüència i activitats del fragment DESENVOLUPAT es consulten en peces locals amb SVG i font editable: [classes](04-classes-fragment-desenvolupat.md), [seqüència](05-sequencia-fragment-desenvolupat.md) i [activitats](06-activitats-fragment-desenvolupat.md). FINAL i la resta de l’abast continuen pendents.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-074.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [FiscalCorrectionApprovalService.php](../../../sif/src/Service/FiscalCorrectionApprovalService.php#L15) | `6a41569c9f934b83661001b8c0257cbcff2c28da7903dc3eea8516995dc9243f` |
| [FiscalCorrectionClassifier.php](../../../sif/src/Service/FiscalCorrectionClassifier.php#L12) | `b3093a4dbca0b05ac4d388e787b2d2100c105e5a6a27ee54fc128dd8fbb64143` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

**PENDENT VALIDACIO FISCAL** · El fragment cobreix només classificacions explícitament suportades per approveRectification. Validar les altres tipologies i la seva correspondència fiscal amb el contracte i assessorament pendents; no deduir un classificador universal ni modificar documents emesos. Separar definició fiscal de proves del servei/caller.

- **TP-09 · VALIDACIO_FISCAL_PENDENT_EN_L_ABAST_IDENTIFICAT:** Contrastar cada tipus de correcció i mapper amb el seu contracte i assessorament pendent. No convertir els valors implementats en nova aprovació fiscal.

### Implementació i verificació

**Criteri específic pendent:** Presentar font o versió de política no acreditades i exigir bloqueig abans de persistir decisió executable.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-074.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
