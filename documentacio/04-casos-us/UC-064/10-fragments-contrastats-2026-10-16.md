# UC-064 · Fragments funcionals contrastats

**Reconciliar la candidata amb el codi actual** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-064.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** Inspeccionar manifest/runtime i esquema i contrastar evidències per candidata són controls locals; comparar amb hosting i seleccionar fitxers promocionables continua requerint un tall i verificació remota.

**Límit de la lectura:** Reconciliar candidata és comparar fitxers, configuració, migracions i proves amb un tall fixat. La branca local i les PR obertes no acrediten contingut desplegat.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC64-FLOW-001] [CODI_PARCIAL] Inspeccionar manifest/runtime i esquema i contrastar evidències per candidata són controls locals; comparar amb hosting i seleccionar fitxers promocionables continua requerint un tall i verificació remota. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/RuntimeVersionInspector.php | SHA-256-LF: daaf966283e75b8ee0bbf3bbe437500c2c7a6b917029615fb36774df29df89a9 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/SifVersionEvidenceVerifier.php | SHA-256-LF: 0ca9ebd2ee2727bd36f75414846c42d6941e95b382cdf4315c5d2c86b2484a59 | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-064.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [RuntimeVersionInspector.php](../../../sif/src/Service/RuntimeVersionInspector.php#L7) | `daaf966283e75b8ee0bbf3bbe437500c2c7a6b917029615fb36774df29df89a9` |
| [SifVersionEvidenceVerifier.php](../../../sif/src/Service/SifVersionEvidenceVerifier.php#L8) | `0ca9ebd2ee2727bd36f75414846c42d6941e95b382cdf4315c5d2c86b2484a59` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Comparar manifest i runtime i identificar divergència abans de promocionar, sense copiar carpetes senceres.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-064.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
