# UC-087 · Contracte de representació del receptor NIF / IDOtro — 16/10/2026

**Estat:** desenvolupament parcial en branca, **NO-GO d'activació i d'ús real d'IDOtro**. No constitueix aprovació fiscal per a un país o document concret. Fitxa anterior: [auditoria i antecedents](00-auditoria-frontera-receptor-estranger-2026-10-16.md). Decisió funcional aprovada parcialment: [DEC-UC087-DADES-FACTURACIO-2026-10-16-01](../../../00-control/01-governanca/DEC-UC087-DADES-FACTURACIO-2026-10-16.md).

## Fonts i talls

- `main` inicial `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`; revisat posteriorment `ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1`; relectura posterior `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`. La branca de #942 manté base antiga i no és una versió de main.
- **Font normativa tècnica local real**: `sif/resources/aeat/SuministroInformacion.xsd`, Git blob `4f1dff055944561b500db64d4a31921ae15a31d4`. `PersonaFisicaJuridicaType` té `NombreRazon` i un `choice` **NIF o IDOtro**; `IDOtroType` conté `CodigoPais` (CountryType2), `IDType` (02/03/04/05/06/07) i `ID` (TextMax20Type). No s'ha d'inferir un tipus documental a partir del domicili.
- Referència AEAT: [identificació fiscal d'estrangers](https://sede.agenciatributaria.gob.es/Sede/impuestos-tasas/iva/iva-libros-registro-iva-traves-aeat/preguntas-tecnicas-frecuentes.html) i [FAQ registres de facturació](https://www3.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/registros-facturacion-alta.html). **PENDENT VALIDACIÓ FISCAL** del contracte aplicat als serveis formatius de PrisMa.

## Enduriment additiu de país contra l'XSD (revisió posterior)

El camp país del receptor fiscal conserva **ES com a default inicial** i el país documental és una dada diferent. S'ha detectat que el control pur anterior només validava dues lletres; el `CountryType2` del XSD oficial conté una enumeració tancada de **246 codis** (blob `4f1dff055944561b500db64d4a31921ae15a31d4`). Ara el guard consulta `sif/src/Aeat/AeatRecipientCountryCatalog.php`, amb un test de paritat de la mateixa enumeració a `sif/tests/run-uc087-country-xsd-no-db.php`. Per exemple `GB` és admès i `UK`/`ZZ` no; es rebutgen abans d'emetre un registre fiscal incompatible.

**Provat localment:** PHP 8.4.24 lint dels nous fitxers i 22/22 regressions del guard + 9/9 comprovacions del catàleg; tots els fitxers provats corresponen als blobs publicats. La paritat local és contra l'extracte fidel dels codis CountryType2 obtingut del XSD, **no** contra l'XSD complet; el runner remot fa la comprovació amb el fitxer íntegre quan s'executi. Veure [evidència separada](../../05-proves-i-evidencies/UC-087/2026-10-16-paritat-pais-xsd.md). No equival a test d'XML complet, emissió real o habilitació d'IDOtro.

## Regles que no canvien

La responsable ha concretat sis dades del receptor fiscal: identificació (etiquetada DNI al formulari), nom fiscal/raó social, direcció, població, província i país fiscal. **El país es preselecciona ES** i es pot canviar. Codi postal i correu consten en altres circuits i tenen dependències operatives; no es confirma aquí cap obligatorietat nova general. Participant, pagador i receptor fiscal poden ser diferents. L'emissor, impostos, imports i detalls de la factura els fixa el SIF, no el formulari.

**Distingir el domicili fiscal del tipus documental**: una persona amb domicili a França pot tenir un NIF espanyol. Una altra pot identificar-se amb un document francès. El país d'emissió del document no és necessàriament el del domicili.

## Contracte tècnic additiu proposat, amb fallada tancada

Es preserven `billing.name`, `billing.nif`, `billing.country`, `address`, `city`, `province`, `cp` i `email` existents. El nom `nif` és llegat i en la variant IDOtro només transporta el número de document; **no** autoritza etiquetar-lo com a NIF al registre AEAT. Dos camps **condicionals, interns i encara pendents de confirmació de captura**:
- `billing.id_type`: `NIF` (NIF espanyol) o codi AEAT `02` NIF-IVA, `03` passaport, `04` document d'identitat del país, `05` certificat de residència, `06` altra prova documental. `07` no censat exclòs d'aquest canvi perquè requereix política específica.
- `billing.id_country`: país del **document** quan `id_type` és 02–06. És explícit, no s'emplena automàticament amb `billing.country`.

| Entrada de receptor | Representació SIF / AEAT | Estat |
|---|---|---|
| `country=ES`, `nif=12345678Z` (sense tipus) | `NIF=12345678Z` | Compatible amb preselecció ES; la validesa real del NIF s'ha de verificar separadament |
| `country=FR`, `nif=12345678Z`, `id_type=NIF` | `NIF=12345678Z` | Es conserva el domicili estranger; no requereix habilitar IDOtro |
| `country=FR`, `nif=pA-1234/7`, `id_type=03`, `id_country=FR` | `IDOtro={CodigoPais:FR, IDType:03, ID:pA-1234/7}` | Mapatge pur implementat; **emissió bloquejada amb flag OFF** |
| `country=DE`, `id_type=02`, `id_country=FR` | `IDOtro` amb país FR | País documental independent del domicili; **emissió bloquejada amb flag OFF** |
| `country=FR` sense `id_type` | ERROR 422; cal classificació del document | No tornar silenciosament a ES |
| `id_type=07` o camp ambigu | ERROR 422 | Fora de l'abast d'UC-087 |
| `id_type=03` però flag OFF | ERROR 409 abans de la persistència fiscal | NO-GO, no alterar factura o cobrament previ |

**El contracte intern additiu no s'ha aprovat com a nova pantalla universal.** Cal coordinar l'entrada WEB/PAY en la PR #945 (UC-128), que ja té les modificacions de `web/inc/CourseBillingConfirmation.php` i `sif/src/Service/CourseBillingConfirmationPolicy.php`. La PR #942 **ha revertit els canvis competidors** d'aquests dos fitxers i ha publicat un comentari concret a #945. Tant la validació prèvia de Redsys com la preservació del tipus i el país documental en les confirmacions signades estan PENDENTS D'INTEGRACIÓ. Els confirmadors actuals també normalitzen `nif` amb uppercase i eliminació de separadors: això **no és segur per a tots els documents estrangers** i s'ha de corregir pel front titular abans d'activar IDOtro.

## Codi i dades, sense canvis de BD

- `sif/src/Service/FiscalRecipientIdentificationBoundary.php`: `toAeatIdentifier` és pur; `assertReadyToIssue` exigeix classificació i només permet IDOtro quan `SIF_UC087_IDOTRO_ISSUANCE_ENABLED=1`.
- **Flag nou desactivat per defecte** (`getenv(...) !== '1'`): no s'ha configurat ni activat en cap entorn. És un bloqueig d'implementació fins a proves/decisió, no permís d'ús.
- `sif/src/Service/InvoicePayloadValidator.php` per F1/R1/R3/R4, `sif/src/Aeat/FiscalSnapshotFactory.php`, `sif/src/Aeat/RegistrationSnapshot.php`: comprovació abans d'escriptura fiscal; F2 és política independent.
- `sif/src/Aeat/FiscalMapper.php`: converteix `billing` congelat en `Destinatarios.IDDestinatario.NIF` **o** `IDOtro`, sense tocar el càlcul monetari precís de main.
- **Esquema inspeccionat**: `sif/database/bootstrap/sif_dev_full_2026-10-11.sql` (blob `aa50acd6de91de4f9d66e9c2166c16cbff257e6c`) declara `BILLING_NIF_CIF VARCHAR(20)` i `BILLING_PAIS CHAR(2)`. Aquestes longituds admeten el número d'`IDOtro` fins a 20 caràcters **sense justificar una migració automàtica**, però no classifiquen el tipus. Cal inspecció real de l'esquema desplegat abans de fer GO. També hi ha `BILLING_CP VARCHAR(10)` i `BILLING_EMAIL VARCHAR(180)`, mentre alguns confirmadors accepten 20 i 190 caràcters respectivament; són discrepàncies d'integració a coordinar amb #945, no es resolen assumint truncament silenciós.
- `InvoiceRepository` continua desant `BILLING_NIF_CIF` (camp llegat numèric/text), `BILLING_PAIS` i el `fiscal_snapshot.invoice.billing` immutable en els registres. **El tipus d'identificador s'ha de consultar del snapshot immutable, no reconstruir-lo a partir del camp BILLING_NIF_CIF.** L'esquema de columna, els readers/consulta i la compatibilitat amb rectificatives s'han de verificar en dades reals abans d'habilitar la variant.
- PDF: `VerifactuFiscalPdfRenderer` mostra el text d'identificador del receptor sense reetiquetar-lo explícitament com a NIF al bloc de destinatari. La compatibilitat PDF/QR per IDOtro i comprovació de documents digitals continuen **NO EXECUTADES**.

## Proves i integració pendent

- **Executat localment amb PHP 8.4.24:** lint del guard nou, **22/22 vectors purs PASS**; fitxer local igual al Git blob publicat `1eb7752902be48d3add73c0e86db3c1e28c302d2`. El runner de 22 vectors `sif/tests/run-uc087-recipient-no-db.php` s'ha executat sobre classe/còpia sintètica local i coincideix exactament amb blob publicat `0a48820e5daf0d1a6c85420f0bb681ad39e18603`.
- **Sintaxi local PASS:** `sif/tests/run-uc087-aeat-mapper-no-db.php` (blob `a4ca409d58e03f506a0cb9c6dadc26f0f9f35b63`). **NO EXECUTAT** en checkout complet: comprova mapatges NIF, IDOtro, residència estrangera, imports i XML `XmlCodec/RecordFactory` contra XSD.
- **NO EXECUTAT:** PHP funcional integrat del SIF, MySQL, API, Redsys, AEAT real, PDF/QR, SMTP, concurrència, DEV/PRE/PROD.
- GitHub Actions ha registrat fallades sense passos executats en runs anteriors de #942; una fallada de runner sense steps no és un FAIL funcional.
- Dependències externes: [PR #945 UC-128](https://github.com/orgmeriemprismacat-del/verifactu/pull/945) (PAY/SIF confirmadors i província), [PR #944 UC-069](https://github.com/orgmeriemprismacat-del/verifactu/pull/944) (confirmació d'operador i perfils versionats), [PR #856 F-01](https://github.com/orgmeriemprismacat-del/verifactu/pull/856) (multi-receptor). No duplicar ni donar per integrades.
- Encara cal verificar admissibilitat fiscal de codis/tipus, prova de NIF espanyol de resident a l'estranger, controls de document 07/no censat per UC diferent, recepció/persistència en tots els canals i política de recuperació del pagament si la identitat és pendent.

**NO-GO:** cap merge, FTP, desplegament, migració, canvi d'esquema, prova amb diner real o activació de flag. L'objectiu final és **permetre** facturació a receptors estrangers correctament identificats, no vetar-los.
