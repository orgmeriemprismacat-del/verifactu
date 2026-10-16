# UC-011 · Custòdia privada de documents històrics

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-011.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-011/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-011/README.md).

HistoricalInvoiceMigrationService construeix payload i vincula origen legacy; dins transacció fa preflight, importa/reutilitza, reconcilia identitat i cobertura prèvia i registra auditoria; no passa per una emissió nova ordinària.

**Frontera funcional:** No s’ha acreditat una frontera HTTP pròpia en les fonts d’aquest contrast. Els components i requisits no es converteixen en pantalla existent. No és prova d’absència a tot el repositori o al hosting.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-011 classes · contrast parcial](../../documentacio/04-casos-us/UC-011/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-011/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-011/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-011 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-011/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-011/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-011/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-011 activitats · contrast parcial](../../documentacio/04-casos-us/UC-011/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-011/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-011/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

### Cobertura dels sis tipus

| Tipus | Contrast d’aquest lot |
| --- | --- |
| Classes | Signatures i dependències tipades dels components citats, no model complet de domini. |
| Seqüència | Contracte de fragment amb mètode/línia citats, no call graph exhaustiu. |
| Activitats | Síntesi del flux i frontera de permisos; branques/pàgines completes pendents. |
| Casos d’ús | Objectiu/actors de l’antecedent conservats; rols efectius només on hi ha evidència a la matriu. |
| Estats | Estats anteriors continuen com a antecedent o FINAL; no se certifica que tots tinguin writer/transició executables. |
| Components | Fonts PHP/HTTP concretes a la matriu; una dependència no acredita un adaptador de canal complet. |

<!-- /graphics-pages-129 -->

<details>
<summary>Antecedent íntegre anterior al contrast gràfic: consultar-ne el tall i els pendents</summary>

<!-- detailed-flow-139:2026-10-16 -->
## Contrast detallat del flux · DESENVOLUPAT / FINAL

**Tall:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** CODI_PARCIAL.

HistoricalInvoiceMigrationService construeix payload i vincula origen legacy; dins transacció fa preflight, importa/reutilitza, reconcilia identitat i cobertura prèvia i registra auditoria; no passa per una emissió nova ordinària.

**Correspondència amb la fitxa:** .

[Fitxa existent corregida](../06-fitxes-funcionals/uc-011.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

**Data:** 04/10/2026  
**Branca:** `audit/uc-011-2026-10-03`

## Objectiu

Incorporar els bytes d'un original històric a `SIF_DOCUMENT_ROOT` sense alterar la factura, la cadena fiscal ni la referència llegada original.

## Disseny implementat

`HistoricalInvoiceDocumentCustodyService`:

- només accepta factures `HISTORICAL/NO_VERIFACTU`;
- només accepta originals PDF/XML;
- calcula mida i SHA-256 directament del fitxer font;
- genera una referència opaca/determinista:
  `historical-invoices/<uuid>/<sha256>.<ext>`;
- crea directoris privats amb permisos restrictius;
- usa escriptura exclusiva i comprova de nou mida/hash;
- és idempotent per factura + tipus + hash;
- rebutja un segon original diferent del mateix tipus;
- preserva `PATH_FITXER` llegat;
- desa la còpia privada a `factura_documents.STORAGE_REF`;
- verifica la còpia amb `PrivateDocumentStore`;
- registra `operational_event` i `sif_audit_event`;
- si la transacció falla després de crear un objecte nou, intenta eliminar-lo.

## Integració documental

La consulta/descàrrega del SIF ha de preferir `STORAGE_REF` quan existeixi i conservar `PATH_FITXER` només com a referència històrica/fallback.

## Script

`sif/scripts/custody-historical-invoice-document.php`

Requereix:

- `--uuid=`
- `--type=PDF|XML`
- `--source-file=`
- `--actor-id=`
- `--correlation-id=` opcional

Refusa `SIF_ENV=production` fins que la via sigui validada a preproducció.

## Regles

- No crea `factura_registres`.
- No crea `fiscal_queue`.
- No modifica `fiscal_sequence`.
- No crea moviments de pagament.
- No substitueix un original per bytes diferents.
- No publica el path font local ni els bytes a la resposta.

## Pendent

La custòdia queda implementada tècnicament, però encara cal:

1. provar-la sobre `sif_pre` amb un original real controlat;
2. decidir el procediment d'obtenció/identificació dels originals en el servidor llegat;
3. conservar evidència de la prova i aprovar l'activació productiva.


</details>
