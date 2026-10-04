# Matriu d'integració fiscal AEAT — mapper central, documents i entorns

**Data:** 2026-10-04  
**Branca de treball:** `fix/aeat-compliance-mapper-documents-2026-10-04`  
**Abast:** tancar els bloquejos detectats en la comparació de `main` amb les especificacions SIF/VERI*FACTU de l'AEAT.

## 1. Decisió d'arquitectura

Cap canal comercial pot construir ni imposar directament el registre oficial AEAT en preproducció o producció.

El flux queda definit així:

1. el canal (curs, pack, regal, grup, USOC, Redsys, intranet o factura abans de cobrar) aporta dades comercials;
2. `InvoiceService` valida i persisteix la factura, línies i relacions dins la transacció;
3. `AeatInvoiceRecordMapper` torna a llegir aquestes files persistides;
4. només a partir d'aquest snapshot persistent es construeixen `IDFactura`, destinatari, tipus, desglossament, totals i `SistemaInformatico`;
5. `RecordFactory` congela el registre oficial, calcula encadenament i huella;
6. el mateix snapshot queda a `factura_registres.PAYLOAD_JSON` i s'encua per remissió AEAT;
7. quan existeix snapshot AEAT oficial, es creen també jobs idempotents de `PDF`, `QR` i `XML`.

En PREPROD/PROD una petició que intenti enviar `aeat_fields` des del canal es rebutja. En entorns de desenvolupament es conserva únicament per vectors/proves del protocol.

## 2. Desglossament fiscal i exempcions

`InvoicePayloadValidator` normalitza i congela la classificació fiscal abans de persistir.

Per a línies amb `iva_regim=EXEMPT`:

- s'ha d'informar `exemption_reason`, o
- s'ha de configurar `SIF_AEAT_DEFAULT_EXEMPTION_REASON`.

En preproducció/producció una exempció sense causa AEAT falla tancada.

El mapper agrupa les línies persistides en `Desglose/DetalleDesglose`:

- exemptes: `Impuesto=01`, `ClaveRegimen=01`, `OperacionExenta=E1..E6`;
- subjectes ordinàries: `CalificacionOperacion=S1`, tipus, base i quota.

Altres règims no es dedueixen automàticament: si apareixen, el mapper els rebutja fins que existeixi una regla fiscal explícita.

## 3. Rectificatives i subsanacions

### Rectificatives

Les rectificatives han de portar metadada immutable abans de congelar el registre:

- factura original,
- motiu,
- mode `DIFERENCIES` o `SUBSTITUCIO`.

`InvoiceRepository` persisteix el vincle a `factura_rectificacio` abans que el mapper generi el registre AEAT.

El mapper deriva:

- `TipoRectificativa=I` per diferències;
- `TipoRectificativa=S` per substitució;
- `FacturasRectificadas` des de la factura original;
- `ImporteRectificacion` quan correspon substitució.

### Subsanació/anul·lació de registre

No són una edició de la factura ni del registre original. Es mantenen als fluxos de `FiscalRecordService`/UC-074/UC-077 amb nous registres encadenats.

## 4. F3

**Decisió funcional PrisMa:** no s'ofereix el procediment F3 (factura emesa en substitució de factures simplificades facturades i declarades).

Per tant:

- `InvoicePayloadValidator` continua admetent F1/F2 i R1..R5;
- F3 es rebutja explícitament amb missatge de fora d'abast funcional;
- no s'ha d'afegir cap botó o selector F3 a intranet;
- la declaració responsable ha de descriure aquest límit funcional.

## 5. Documents fiscals

Quan existeix registre AEAT oficial, la mateixa transacció crea jobs idempotents:

- PDF,
- QR,
- XML.

`NativeFiscalDocumentRenderer`:

- construeix la URL VERI*FACTU amb els quatre paràmetres oficials;
- usa URL encoding RFC3986/UTF-8;
- obliga nivell M;
- imposa mida configurada entre 30 i 40 mm;
- mostra `QR tributario:`;
- mostra `VERI*FACTU`;
- genera el QR localment amb `qrencode`;
- verifica el PNG tornant-lo a decodificar amb `zbarimg`;
- dibuixa al PDF la mateixa matriu QR verificada;
- genera l'XML des del snapshot AEAT congelat;
- escriu a storage privat amb relectura i comprovació SHA-256.

Dependències de runtime:

- `qrencode`;
- `zbarimg`;
- `proc_open` habilitat;
- `SIF_DOCUMENT_ROOT` fora de webroot i escrivible.

Worker:

`php sif/scripts/run-document-worker.php --limit=N`

Només s'executa en preproducció o producció.

## 6. Entorns AEAT

- PREPROD només pot usar `SoapTransport::TEST_ENDPOINT`.
- PROD només pot usar `SoapTransport::PRODUCTION_ENDPOINT`.
- El worker exigeix flags explícits:
  - preproducció: `--send-test`;
  - producció: `--send-production` + `SIF_AEAT_PRODUCTION_RELEASE_APPROVED=1`.

No es permet barrejar endpoint de proves amb producció ni a l'inrevés.

## 7. Sistema informàtic

`IdSistemaInformatico` ha de tenir exactament dues posicions i només `[A-Z0-9]`.

El preflight rebutja:

- un sol caràcter;
- minúscules;
- endpoint incompatible amb l'entorn;
- certificat/evidències no preparats.

## 8. Casos d'ús afectats

| UC | Impacte |
| --- | --- |
| UC-001 | Emissió comuna: snapshot persistent → mapper AEAT → cua/documents |
| UC-003/014 | Redsys: el callback no genera camps AEAT; només dades comercials |
| UC-004 | Factura abans de cobrar: mateix mapper i mateix pipeline documental |
| UC-005 | Rectificativa: metadada original/mode abans del freeze fiscal |
| UC-009/077 | Remissió AEAT: endpoint lligat a entorn + porta de producció |
| UC-013/019a/019b | USOC: cada factura passa pel mapper central |
| UC-015 | Pack: desglossament fiscal des de línies persistides |
| UC-016 | Grup/empresa: destinatari i línies persistides governen el registre |
| UC-017 | Regal: factura comercial passa pel mateix mapper |
| UC-036/055/078 | PDF/QR/XML, custòdia, retry i verificació |
| UC-074 | Classificació entre rectificativa/subsanació/anul·lació |
| UC-083/046 | Declaració responsable i activació de versió |

## 9. Canvis necessaris a intranet

Els apartats SIF/AEAT han de diferenciar clarament:

- factura rectificativa (nova factura R);
- subsanació de registre;
- anul·lació de registre;
- rebuig/acceptat amb errors;
- resultat incert pendent de conciliació;
- estat dels documents PDF/QR/XML.

No s'ha d'oferir “editar factura emesa”.

Accions recomanades per detall de factura/registre:

1. **Rectificar factura** → UC-005;
2. **Subsanar registre** → UC-074 quan l'error no exigeix rectificativa;
3. **Anul·lar registre** → només quan la classificació fiscal ho permet;
4. **Veure evidència AEAT** → només lectura;
5. **Veure estat documents** → PDF/QR/XML i incidència de job;
6. **Conciliar resultat incert** → sense reenviament cec.

## 10. Estat abans de signar la declaració responsable

La declaració continua en **BORRADOR / NO SIGNAR** fins que existeixin evidències de:

- mapper central executat en preproducció;
- desglossament/exempcions validats amb casos PrisMa;
- PDF/QR/XML generats i recuperables;
- QR decodificat contra la URL esperada;
- certificat real provat contra AEAT;
- request/response/CSV conservats;
- bateria normal/rectificativa/anul·lació/rebuig/acceptat amb errors/timeout/duplicat/recuperació;
- porta de producció validada sense habilitar-la prematurament.
