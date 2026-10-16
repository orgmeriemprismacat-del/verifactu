# UC-118 · Fragments funcionals contrastats

**Gestionar un grup abans d'emetre o cobrar** · [Portada](README.md) · [UML](01-uml.md) · [Fitxa completa conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-118.md)

## Identificació i estat

**DESENVOLUPAT · fragment parcial · 16/10/2026 · `5693958af0e6f79311f35b75797d9f0b5db231cd`.** Contracte local traspassat des de la fitxa/revisió existent; no revalida íntegrament la UC.

DOCUMENTAT: fragment consolidat. IMPLEMENTAT: només les branques citades. PROVAT: cap prova de negoci reexecutada en aquest traspàs. VERIFICAT: fonts/hashes i consistència documental. DESPLEGAT: no acreditat.

## Fitxa funcional

**Flux contrastat:** El lector recupera membres/responsable del grup i el stager congela obligació; editar composició abans d'emetre requereix nova validació d'oferta; afegir/treure membre amb factura emesa són UC-016a/b.

**Límit de la lectura:** Preparar grup abans de pagar és diferent de modificar membres després d'emetre. El snapshot necessita participants, responsable, pagador, receptor i imports congelats.

### Afirmacions traspassades amb ID original

Es preserven els IDs i el text del fragment. Els identificadors SRC remeten a les fonts reproduïdes a continuació; la resta de la fitxa completa continua pendent en l’abast declarat.

- [UC118-FLOW-001] [CODI_PARCIAL] El lector recupera membres/responsable del grup i el stager congela obligació; editar composició abans d'emetre requereix nova validació d'oferta; afegir/treure membre amb factura emesa són UC-016a/b. | Fonts: SRC-901, SRC-902 | Bloqueja tancament complet: SÍ

### Fonts SRC conservades

- SRC-901 | sif/src/Repository/LegacyGroupSnapshotRepository.php | SHA-256-LF: 1fbb03faa4361cf5cd7984f367d8b4ce2768ce31c40ca98f5ed7c90ece35c200 | OBSERVADA_TALL_LOCAL_2026_10_16
- SRC-902 | sif/src/Service/GroupInvoiceCommercialStager.php | SHA-256-LF: 4ee5d7a7043cb5a56af9279f2b382760563fd6c1bebce58fda6ecd697c25d89f | OBSERVADA_TALL_LOCAL_2026_10_16

## UML

[Peces i antecedents UML existents](01-uml.md). El fragment textual no certifica tots els diagrames. Les vistes completes DESENVOLUPAT/FINAL i la revisió per pàgina/acció continuen amb els pendents del manifest.

## Traçabilitat, proves i evidències

[Origen funcional](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-118.md) · [Revisió prèvia i fonts](../../00-governanca-documental/revisio-funcional-139-uc-2026-10-16.json) · [Canvis previs per afirmació](../../00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json) · [Triatge de base](../../../00-control/04-auditories/triage-documentacio-pendent-142-uc-2026-10-16.json).

| Font de codi | SHA-256 del text normalitzat LF |
| --- | --- |
| [LegacyGroupSnapshotRepository.php](../../../sif/src/Repository/LegacyGroupSnapshotRepository.php#L7) | `1fbb03faa4361cf5cd7984f367d8b4ce2768ce31c40ca98f5ed7c90ece35c200` |
| [GroupInvoiceCommercialStager.php](../../../sif/src/Service/GroupInvoiceCommercialStager.php#L13) | `4ee5d7a7043cb5a56af9279f2b382760563fd6c1bebce58fda6ecd697c25d89f` |

Els tests de les revisions anteriors conserven el seu tall i abast; no es transformen en un PASS nou. Els fluxos que requereixen HTTP, MySQL, concurrència o serveis externs necessiten evidència específica.

## Pendents i criteri de tancament

### Definició i decisions

Les decisions específiques es conserven a la fitxa completa; abans de tornar a plantejar una pregunta antiga, reconciliar-la amb el registre i les PR de la UC. Les etiquetes antigues no acrediten una nova aprovació ni absència de codi.

### Implementació i verificació

**Criteri específic pendent:** Modificar composició abans de confirmar i comparar fingerprint i suma per membre, sense factura ni cobrament prematurs.

Completar inventari de caller/pàgina/acció, autorització efectiva, alternatives i recuperació fora del fragment. No confondre una decisió pendent amb feina de programació o proves d’una regla ja acordada.

## Documents conservats

[Fitxa completa i apartats no traspassats](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-118.md) · [Revisió funcional anterior, amb navegació actualitzada](revisio-funcional-2026-10-16.md) · [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md).

Aquest document és un extracte parcial amb fonts, no una segona fitxa completa. Els originals, les vistes històriques i la seva custòdia es conserven; els apartats no contrastats no s’eleven a vigents pel traspàs.
