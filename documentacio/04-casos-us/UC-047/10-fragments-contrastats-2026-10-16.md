# UC-047 · Fragments funcionals contrastats

**Sincronitzar l'estat mínim cap al llegat després del commit SIF** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-047.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** El caller completa efecte SIF i després invoca projecció; LegacySyncService disposa de projeccions específiques de grup/pack i resum; una fallada en l'altra connexió no forma rollback distribuït del commit fiscal.

**Límit de la lectura:** El resum llegat és posterior al resultat SIF i no forma una transacció distribuïda. Una fallada de projecció no ha de desfer ni repetir l'efecte fiscal confirmat.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC47-FLOW-001] [CODI_PARCIAL] El caller completa efecte SIF i després invoca projecció; LegacySyncService disposa de projeccions específiques de grup/pack i resum; una fallada en l'altra connexió no forma rollback distribuït del commit fiscal. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/LegacySyncService.php | SHA-256-LF: 9366283528f5aa01976c7c2d3d775003a6b7d8322ec84a51f8229b859494001e | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Repository/LegacySyncRepository.php | SHA-256-LF: f3e601a4854ad4fa0758d7654ca96716896bab710d5fa7faad6ce7349e882cb2 | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-047.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [LegacySyncRepository.php](../../../sif/src/Repository/LegacySyncRepository.php#L5) | `f3e601a4854ad4fa0758d7654ca96716896bab710d5fa7faad6ce7349e882cb2` |
| [LegacySyncService.php](../../../sif/src/Service/LegacySyncService.php#L8) | `9366283528f5aa01976c7c2d3d775003a6b7d8322ec84a51f8229b859494001e` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Interrompre la projecció després del commit i recuperar amb la mateixa identitat, comprovant un sol efecte SIF.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-047.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
