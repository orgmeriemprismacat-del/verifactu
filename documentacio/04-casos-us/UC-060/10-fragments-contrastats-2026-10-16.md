# UC-060 · Fragments funcionals contrastats

**Monitorar salut, cues, documents, backups i versió activa** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-060.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** El resum local agrega fonts disponibles i l'inspector llegeix runtime; salut de fitxers, restauracions o proveïdors externs requereix sondes/evidències específiques; una font absent no equival a zero errors.

**Límit de la lectura:** Hi ha resum de factures, pagaments i cues, a més d'inspecció runtime. Aquestes fonts no certifiquen restauració, SMTP, bytes documentals o dependències remotes.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC60-FLOW-001] [CODI_PARCIAL] El resum local agrega fonts disponibles i l'inspector llegeix runtime; salut de fitxers, restauracions o proveïdors externs requereix sondes/evidències específiques; una font absent no equival a zero errors. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Repository/DashboardMetricsRepository.php | SHA-256-LF: 1aa549a7d3b3fcb895b4d7c9507bc5a791b5c12c79e2445e0dbbbf7d906cc756 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/RuntimeVersionInspector.php | SHA-256-LF: daaf966283e75b8ee0bbf3bbe437500c2c7a6b917029615fb36774df29df89a9 | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-060.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [DashboardMetricsRepository.php](../../../sif/src/Repository/DashboardMetricsRepository.php#L5) | `1aa549a7d3b3fcb895b4d7c9507bc5a791b5c12c79e2445e0dbbbf7d906cc756` |
| [RuntimeVersionInspector.php](../../../sif/src/Service/RuntimeVersionInspector.php#L7) | `daaf966283e75b8ee0bbf3bbe437500c2c7a6b917029615fb36774df29df89a9` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Mostrar dada absent o font caiguda com desconeguda/incidència, sense convertir-la en salut correcta.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-060.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
