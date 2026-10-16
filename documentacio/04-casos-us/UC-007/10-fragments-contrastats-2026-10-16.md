# UC-007 · Fragments funcionals contrastats

**Consultar factura, estat i document** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-007.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** InvoiceQueryService valida criteris, consulta factura i relacions resoltes, aplica canView i project; search filtra cada candidat; els bytes d'un document es demanen separadament a InvoiceDocumentAccessService.

**Límit de la lectura:** Consulta de dades i lliurament de bytes són permisos i operacions diferents. Una relació fact_rels no concedeix automàticament accés a tots els participants d'una factura compartida.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC07-FLOW-001] [CODI_PARCIAL] InvoiceQueryService valida criteris, consulta factura i relacions resoltes, aplica canView i project; search filtra cada candidat; els bytes d'un document es demanen separadament a InvoiceDocumentAccessService. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Service/InvoiceQueryService.php | SHA-256-LF: 7eac96427a735ba34b679ccc3d71a0260d4486b1c03e038e91ebcfeb14ee7822 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/InvoiceDocumentAccessService.php | SHA-256-LF: 6106e38b51b93d4b4c8d56693726ae18e61e6a53b92677e996f7916d29e6f026 | OBSERVADA_TALL_LOCAL_2026_10_16

### TP-03 · Permís de consulta i auditor temporal

**Comportament i límit:** query.php exigeix POST/HMAC i resol full_read_roles/minimal_read_roles; InvoiceQueryService aplica canView i project. Aquesta ruta no demostra per si sola concessió/caducitat/revocació d’un auditor temporal. Els noms personals de la taula antiga són responsabilitats, no permisos executables.

**Aplicació al dossier:** Traspassar com a fragment el contracte de consulta autenticada i projecció; mantenir auditor temporal com a abast separat.

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-007.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [query.php](../../../sif/public/api/factures/query.php#L20) | `ad75e2db8f55f7cdb79b5e4433c85e61f0393c494453e0185ae710a60b32be53` |
| [InvoiceDocumentAccessService.php](../../../sif/src/Service/InvoiceDocumentAccessService.php#L11) | `6106e38b51b93d4b4c8d56693726ae18e61e6a53b92677e996f7916d29e6f026` |
| [InvoiceQueryService.php](../../../sif/src/Service/InvoiceQueryService.php#L9) | `7eac96427a735ba34b679ccc3d71a0260d4486b1c03e038e91ebcfeb14ee7822` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

- **TP-03 · ESPECIFICACIO_I_VERIFICACIO_DE_PERMISOS:** Completar la matriu acció/recurs/camp/canal i acreditar configuració efectiva. Per auditor temporal: concretar concessor, durada, abast/exportació i revocació si no hi ha decisió específica més recent.

### Implementació i verificació

**Criteri específic pendent:** Consultar la mateixa factura com operador i com participant; verificar projecció mínima i denegació de documents aliens.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-007.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
