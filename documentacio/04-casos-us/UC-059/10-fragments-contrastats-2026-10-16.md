# UC-059 · Fragments funcionals contrastats

**Concedir, caducar i revocar accés auditor** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-059.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Només dependències/limitacions observades; el flux propi d’aquest cas continua en disseny parcial.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

### TP-03 · Permís de consulta i auditor temporal

**Comportament i límit:** query.php exigeix POST/HMAC i resol full_read_roles/minimal_read_roles; InvoiceQueryService aplica canView i project. Aquesta ruta no demostra per si sola concessió/caducitat/revocació d’un auditor temporal. Els noms personals de la taula antiga són responsabilitats, no permisos executables.

**Aplicació al dossier:** Traspassar com a fragment el contracte de consulta autenticada i projecció; mantenir auditor temporal com a abast separat.

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-059.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [query.php](../../../sif/public/api/factures/query.php#L20) | `ad75e2db8f55f7cdb79b5e4433c85e61f0393c494453e0185ae710a60b32be53` |
| [FiscalDocumentAccessRepository.php](../../../sif/src/Repository/FiscalDocumentAccessRepository.php#L7) | `1a844f11068b19622bf0e85665053378d734fdb1f9b3737c490cfc47ea6ac88d` |
| [InvoiceQueryService.php](../../../sif/src/Service/InvoiceQueryService.php#L20) | `7eac96427a735ba34b679ccc3d71a0260d4486b1c03e038e91ebcfeb14ee7822` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

- **TP-03 · ESPECIFICACIO_I_VERIFICACIO_DE_PERMISOS:** Completar la matriu acció/recurs/camp/canal i acreditar configuració efectiva. Per auditor temporal: concretar concessor, durada, abast/exportació i revocació si no hi ha decisió específica més recent.

### Implementació i verificació

**Criteri específic pendent:** Revocar una concessió amb sessió oberta i comprovar que la petició següent no conserva permisos antics.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-059.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
