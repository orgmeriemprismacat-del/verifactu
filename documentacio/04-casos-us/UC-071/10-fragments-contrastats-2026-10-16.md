# UC-071 · Fragments funcionals contrastats

**Registrar un canvi de curs complet** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-071.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** El command compara fingerprint i procedència de fons, bloqueja factura múltiple/estat ambigu i coordina phases; els executors econòmics i el binding al destí han de completar-se abans de declarar el canvi íntegre.

**Límit de la lectura:** El text que nega coordinador complet queda parcialment superat: hi ha preview, confirmació i executor econòmic amb bloqueig de context ambigu. L'abast d'execució acadèmica continua pendent d'entorn.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC71-FLOW-001] [CODI_PARCIAL] El command compara fingerprint i procedència de fons, bloqueja factura múltiple/estat ambigu i coordina phases; els executors econòmics i el binding al destí han de completar-se abans de declarar el canvi íntegre. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/CourseChangeCommandService.php | SHA-256-LF: 7f33351cf26a384b0a69808a0b02a418ac7943e0cacc1788e122c926c0ce6f3f | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/CourseChangeEconomicExecutionService.php | SHA-256-LF: c8d7efc3b8649ac4a9a791ace5353b4e98fa47f0f26276c0471d925b64a08f36 | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-071.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [CourseChangeCommandService.php](../../../sif/src/Service/CourseChangeCommandService.php#L9) | `7f33351cf26a384b0a69808a0b02a418ac7943e0cacc1788e122c926c0ce6f3f` |
| [CourseChangeEconomicExecutionService.php](../../../sif/src/Service/CourseChangeEconomicExecutionService.php#L10) | `c8d7efc3b8649ac4a9a791ace5353b4e98fa47f0f26276c0471d925b64a08f36` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Provar factura compartida i fons amb procedència ambigua, bloquejant confirmació abans de qualsevol canvi acadèmic.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-071.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
