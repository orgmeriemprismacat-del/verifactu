# Política fiscal canònica — cursos PrisMa exempts d'IVA (E1)

**Data de consolidació:** 10/10/2026  
**Estat:** CONFIRMAT / ACREDITAT PER PRISMA  
**Abast:** cursos i serveis de formació de PrisMa coberts pel criteri fiscal acreditat; fluxos de curs, pack, grup, regal vinculat a formació, USOC i factura abans de cobrament quan materialitzen aquests serveis.

## 1. Decisió fiscal

PrisMa ha acreditat que els cursos inclosos en aquest abast tenen el tractament fiscal d'operació exempta d'IVA emparada per l'article 20.1.9 de la Llei 37/1992.

La classificació funcional i fiscal del SIF és, per tant:

- `iva_regim = EXEMPT`;
- `exemption_reason = E1`;
- `iva_pct = 0.00` com a dada interna de càlcul;
- `iva_import = 0.00` com a dada interna de càlcul;
- no es pot substituir `E1` per una inferència posterior a partir d'un `EXEMPT` genèric.

Aquesta decisió és una política fiscal acreditada del producte, no una heurística del mapper.

## 2. Representació AEAT / VERI*FACTU

El mapper fiscal central és l'única autoritat que transforma el snapshot fiscal immutable en camps natius AEAT.

Per una línia PrisMa `EXEMPT + E1`, el `DetalleDesglose` actual queda construït amb:

- `Impuesto = 01`;
- `ClaveRegimen = 01` en el mapping tècnic actual;
- `OperacionExenta = E1`;
- `BaseImponibleOimporteNoSujeto = <base de la línia/grup>`;
- sense `CalificacionOperacion`;
- sense `TipoImpositivo`;
- sense `CuotaRepercutida`;
- sense tipus ni quota de recàrrec d'equivalència.

Els valors interns `iva_pct=0.00` i `iva_import=0.00` no impliquen que aquests camps s'hagin d'emetre a l'XML AEAT.

## 3. Font de veritat i immutabilitat

La cadena tècnica canònica és:

`dada comercial/fiscal aprovada -> snapshot immutable -> FiscalMapper -> Desglose AEAT -> registre fiscal immutable`.

Components actuals:

- `FiscalSnapshotFactory` congela les dades d'emissió abans de generar camps AEAT;
- `Prisma\Sif\Aeat\FiscalMapper` construeix el `Desglose` i rebutja una línia exempta sense causa AEAT explícita;
- `RegistrationSnapshot` només accepta el resultat del mapper central;
- `commercial_operation.TAX_SNAPSHOT_JSON` és l'espai previst per conservar la classificació fiscal comercial prèvia al TPV. La política E1 és confirmada encara que la cobertura completa del writer/orquestració de tots els canals continuï sent una tasca separada d'UC-112/UC-069.

Cap capa de persistència pot convertir l'absència de règim fiscal en `EXEMPT`.

## 4. Contracte dels builders

Els builders que materialitzen formació PrisMa han de portar explícitament `EXEMPT + E1` tant a `totals` com a cada línia fiscal.

No és acceptable:

```text
iva_regim = EXEMPT
exemption_reason = <absent>
```

Tampoc és acceptable completar `E1` silenciosament en una capa posterior. Si un flux exempt arriba sense la causa fiscal aprovada, el sistema ha de fallar abans d'emetre.

## 5. Rectificatives

Una rectificativa no recalcula ni reinventa la classificació fiscal. Ha de conservar la classificació del document/origen fiscal que rectifica o rebre un bloc fiscal explícit i validat quan el cas funcional exigeixi una altra qualificació.

Per una rectificativa d'un curs PrisMa sota aquesta política, `EXEMPT + E1` es conserva en el nou snapshot fiscal; l'original roman immutable.

## 6. Validacions mínimes

Per qualsevol bloc `EXEMPT`:

1. `iva_regim` ha d'estar informat;
2. `exemption_reason` és obligatori;
3. la causa ha de pertànyer al catàleg AEAT admès;
4. per la política de cursos PrisMa, la causa és `E1`;
5. el tipus i la quota interna d'IVA han de ser zero;
6. el mapper no emet `TipoImpositivo` ni `CuotaRepercutida` en el `Desglose`;
7. la persistència no aplica cap fallback a `EXEMPT`.

## 7. Traçabilitat

Codi principal:

- `sif/src/Service/InvoicePayloadValidator.php`;
- `sif/src/Aeat/FiscalSnapshotFactory.php`;
- `sif/src/Aeat/FiscalMapper.php`;
- `sif/src/Aeat/RegistrationSnapshot.php`;
- builders `Legacy*InvoicePayloadBuilder`, `ManualInvoicePayloadBuilder`, `InvoiceBeforePaymentPayloadBuilder`;
- `sif/src/Repository/InvoiceRepository.php`.

Documentació relacionada:

- `documentacio-sif-aeat.md`;
- UC-069 · confirmar/congelar dades fiscals;
- UC-112 · congelar preu, descompte, places i classificació fiscal abans del TPV;
- fluxos de facturació;
- diccionari de camps i valors.
