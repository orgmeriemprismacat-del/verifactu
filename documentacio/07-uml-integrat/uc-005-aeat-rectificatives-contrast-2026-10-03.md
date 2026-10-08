# UC-005 · Contrast AEAT de factures rectificatives

**Data de contrast:** 2026-10-03  
**Àmbit:** VERI*FACTU / registre de facturació d'alta de factures rectificatives  
**Estat:** **DOCUMENT DE CONTRAST HISTÒRIC (2026-10-03)**. Les regles AEAT contrastades continuen sent referència, però l'arquitectura executable del mapper va ser reconciliada el 2026-10-08. Per a l'estat de codi actual prevalen la fitxa UC-005 v1.4 i els diagrames ACTUAL/FINAL.

## 1. Fonts oficials consultades

1. AEAT · Informació tècnica SIF / VERI*FACTU  
   https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/informacion-tecnica.html
2. AEAT · XSD `SuministroInformacion.xsd` publicat al portal de desenvolupadors  
   https://prewww2.aeat.es/static_files/common/internet/dep/aplicaciones/es/aeat/tikeV1.0/cont/ws/SuministroInformacion.xsd
3. AEAT · Documento de validaciones y errores VERI*FACTU, versió 1.2.2  
   https://www.agenciatributaria.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/Validaciones_Errores_Veri-Factu.pdf

## 2. Contracte AEAT confirmat

Per a `TipoFactura = R1|R2|R3|R4|R5`:

- `TipoRectificativa` és obligatori.
- `TipoRectificativa = S` identifica rectificativa **sustitutiva**.
- `TipoRectificativa = I` identifica rectificativa **incremental / per diferències**.
- `FacturasRectificadas` només és admissible per R1-R5 i permet identificar la factura original amb:
  - `IDEmisorFactura`
  - `NumSerieFactura`
  - `FechaExpedicionFactura`
- `ImporteRectificacion`:
  - només s'ha d'incloure quan `TipoRectificativa = S`;
  - és obligatori quan `TipoRectificativa = S`;
  - conté `BaseRectificada`, `CuotaRectificada` i, si aplica, `CuotaRecargoRectificado`.
- El registre d'alta continua exigint `Desglose`, `CuotaTotal`, `ImporteTotal`, encadenament, informació del SIF, timestamp i huella.

## 3. Mapeig UC-005 → AEAT que sí és determinista

| UC-005 | AEAT |
|---|---|
| `mode=DIFERENCIES` | `TipoRectificativa=I` |
| `mode=SUBSTITUCIO` | `TipoRectificativa=S` |
| factura original congelada | `FacturasRectificadas.IDFacturaRectificada` |
| SUBSTITUCIO | requereix `ImporteRectificacion` amb imports substituïts originals |
| R1..R5 | `TipoRectificativa` obligatori |

## 4. Què NO es pot inferir només de `amount`

UC-005 no pot fabricar de forma segura un `Desglose` AEAT a partir d'un únic import quan:

- l'original té més d'un tipus d'IVA;
- hi ha diversos règims;
- hi ha inversió del subjecte passiu;
- hi ha recàrrec d'equivalència;
- hi ha operacions exemptes/no subjectes amb causes diferents;
- el tipus de rectificativa R1/R2/R3/R4/R5 requereix criteri fiscal específic.

Per tant, el sistema ha de fallar tancat si no disposa d'un snapshot fiscal prou complet.

## 5. Estat del codi de la branca

### Ja disponible

- `RecordFactory::ALTA` admet:
  - `TipoRectificativa`
  - `FacturasRectificadas`
  - `FacturasSustituidas`
  - `ImporteRectificacion`
- `RecordFactory::checkAlta()` exigeix `TipoRectificativa S|I` quan `TipoFactura` comença per `R`.
- `RegistrationSnapshot` incorpora qualsevol `aeat_fields` validat al snapshot congelat.
- `ManualRectificationPayloadBuilder` ja impedeix interpretar `amount` com base+total en factures subjectes a IVA sense bloc fiscal explícit.

### Arquitectura executable revalidada 2026-10-08

El mapping de la rectificativa no té una autoritat separada específica d'UC-005. La ruta executable és:

`InvoiceRepository -> FiscalSnapshotFactory -> Aeat\\FiscalMapper -> RegistrationSnapshot -> RecordFactory`.

Sobre aquesta ruta:

- `TipoRectificativa` deriva de `DIFERENCIES → I` i `SUBSTITUCIO → S`;
- `FacturasRectificadas` usa la identitat congelada del snapshot original;
- `ImporteRectificacion` de `SUBSTITUCIO` conserva els imports originals exigibles;
- R1/R2/R3/R4/R5 prové de la decisió UC-74 i el caller no és autoritat;
- `SistemaInformatico` i emissor són server-owned;
- el `confirm` rellegeix original/snapshot sota lock i recalcula el fingerprint;
- `RecordFactory` i `XmlCodec` continuen sent portes de consistència del registre/XML;
- `AeatRectificationMapper` queda com a peça legacy/històrica, no com a autoritat del FINAL UC-005.

### Encara pendent

- múltiples `DetalleDesglose` o diversos tipus/règims dins la mateixa factura;
- recàrrec d'equivalència;
- canvi de tipus impositiu o de perfil fiscal respecte l'original;
- ISP, no-subjecció i altres variants que necessiten regles fiscals específiques;
- classificador UC-74 genèric multi-via amb criteris aprovats; el productor RECTIFICATION d'aprovació humana ja existeix;
- conclusió CI de les noves proves de mapping i revalidació;
- prova d'enviament en entorn extern/preproducció i conservació d'evidència.

## 6. Decisió tècnica

**No activar l'emissió AEAT rectificativa de UC-005 només perquè el payload local SIF sigui correcte.** El mapper simple està implementat, però l'activació productiva continua condicionada als perfils fiscals suportats, CI/preproducció i configuració/certificat AEAT.

El backend local pot preparar i validar una rectificació, però l'alta VERI*FACTU no s'ha de considerar preparada fins que el mapper AEAT tingui:

1. tipus fiscal R1-R5 classificat;
2. `TipoRectificativa` S/I;
3. identitat congelada de la factura rectificada;
4. `ImporteRectificacion` quan sigui S;
5. desglose complet;
6. validació XSD i proves oficials.
