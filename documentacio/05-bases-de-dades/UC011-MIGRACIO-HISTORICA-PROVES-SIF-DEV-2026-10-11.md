# UC-011 — migració de prova de factures històriques cap a `sif_dev`

**Estat (11/10/2026): eina incorporada a la PR #558, execució contra `sif_dev` real PENDENT.**  
**Objectiu:** poder provar factures històriques abans del traspàs definitiu de WEB/INTRANET. **No és un tall de producció.**

## 1. Què podem provar ara

La taula `sif_dev.factura` i les taules de línies, relacions i auditoria **ja estan creades**. NO executar el bootstrap de SIF ni SQLs DDL de creació sobre `sif_dev`.

La UC-011 actual disposa de `HistoricalInvoiceMigrationService`, `HistoricalInvoicePayloadBuilder` i `HistoricalInvoiceMigrationRepository`. El nou script `sif/scripts/uc011-historical-dev-trial.php` afegeix:

- lectura limitada i **només SELECT** de les fonts `factures` i `facts_rels` de l'esquema llegat;
- mostres de **1 a 10 factures** cada execució, seleccionades per ID i amb evidència revisada individual;
- previsualització (per defecte), sense cap INSERT ni emissió AEAT;
- importació opcional a **`sif_dev` exclusivament** amb confirmació explícita, idempotència UC-011 i postflight de la factura;
- registre de factura `HISTORICAL`, `NO_VERIFACTU`, `SOURCE_CHANNEL=MIGRACIO`; relacions `HISTORIC_WEB_FACTURES` i `INSCRIPCIO` només quan s'acreditin, amb `VISIBLE_ALUMNE=0` de partida;
- cap nova entrada a `factura_registres` o `fiscal_queue` per mera importació històrica i **cap** escriptura a `web.fact_rels` (sincronització posterior).

**No s'importen automàticament** factures `facts_rels.ESTAT=no_generada` o `verifactu`, rectificatives `R`, grups o números contradictoris, línies fiscals desconegudes, canvis de NIF sense revisió o factures sense evidència suficient.

## 2. Preparació segura de l'entorn

1. La versió de codi de la PR ha d'estar disponible a l'entorn DEV. No posar l'eina dins d'un directori accessible per HTTP: els scripts són només **CLI**.
2. Confirmar que es disposa de còpia de seguretat recent i que `sif_dev` no conté migracions parcials o incompatibles. No executar els runners destructius de test `TestDatabase::fresh()` contra `sif_dev`: els tests d'integració estan preparats per a BD local `sif_test*` i poden fer `TRUNCATE`.
3. Configurar secrets de servidor **fora de GitHub i del webroot**:
   - `SIF_ENV=dev` o `development`.
   - `SIF_DB_DSN=mysql:host=...;dbname=sif_dev;charset=utf8mb4`, usuari amb permisos limitats a `sif_dev`.
   - `SIF_LEGACY_DB_DSN=mysql:host=...;dbname=gestio;charset=utf8mb4` (o l'esquema antic equivalent que contingui **les dues taules** `factures` i `facts_rels`); **compte font amb permisos SELECT exclusivament**.
   - `SIF_DB_USER`, `SIF_DB_PASSWORD`, `SIF_LEGACY_DB_USER`, `SIF_LEGACY_DB_PASSWORD` des d'un emmagatzematge privat.
4. Si `factures` i `facts_rels` es troben realment en instàncies/esquemes diferents, aquesta eina **no les combinarà ni les suposarà accessibles**: preparar un extracte autoritzat i conciliar primer l'esquema/connector de lectura.
5. Una mostra amb dades reals és informació personal i fiscal. Usar-la només en un entorn DEV amb accés restringit i fonament de tractament adequat; preferir dades sintètiques o anonimitzades quan serveixin per provar el flux. Evitar incloure NIF, noms, PDFs o credencials a GitHub, logs, correus o captures.

## 3. Manifest privat d'una mostra petita

Partir del fitxer **fictici** [`sif/tests/fixtures/uc011-historical-dev-trial.example.json`](../../sif/tests/fixtures/uc011-historical-dev-trial.example.json). Guardar la còpia emplenada amb evidència real **fora del repo/webroot**. Exemple de la forma del manifest:

```json
{
  "items": [
    {
      "legacy_id": 123,
      "evidence": {
        "original_invoice_verified": true,
        "non_verifactu_verified": true,
        "fiscal_details_verified": true,
        "issuer_mapping_verified": true,
        "issuer_legacy_entity": "Asso",
        "reviewer_id": "responsable-revisio",
        "review_reference": "ref-arxiu-original-verificat",
        "emesa_abans_cobrament": 0,
        "fiscal_type": "F1",
        "issuer": {"nif": "NIF_VERIFICAT", "name": "EMISSOR_VERIFICAT"},
        "billing": {"nif": "NIF_VERIFICAT_CLIENT", "name": "DESTINATARI_VERIFICAT"},
        "totals": {"import_base": "100.00", "taxable_base": "100.00", "iva_regim": "EXEMPT", "iva_pct": "0.00", "iva_import": "0.00", "total": "100.00"},
        "lines": [{"concept": "CONCEPTE ORIGINAL VERIFICAT", "quantity": "1.00", "unit_price": "100.00", "base": "100.00", "taxable_base": "100.00", "iva_regim": "EXEMPT", "iva_pct": "0.00", "iva_import": "0.00", "total": "100.00"}]
      }
    }
  ]
}
```

**Tots els valors anteriors són esquemàtics, NO dades a copiar.** Comprovar que les línies, el règim/exempció i els imports provenen de l'original i encaixen amb la normativa. La columna llegada `E_FACT` indica factura electrònica i **no** prova que es va emetre abans de cobrar. El camp `emesa_abans_cobrament` és una declaració revisada independent. Tampoc `forma_pagament` o `data_pagament` acrediten per si sols una transacció; les importacions de prova queden en `ESTAT_COBRAMENT=UNKNOWN` per defecte.

## 4. Executar primer una previsualització (només lectura)

```bash
php sif/scripts/uc011-historical-dev-trial.php --manifest=/private/uc011-prova.json
```

La sortida indicaria `mode=DRY_RUN`, les identitats tècniques, la classificació i les possibles coincidències al SIF. **No és encara una prova exhaustiva de tots els controls del preflight transaccional.**

## 5. Importar la mostra a `sif_dev`, només després de la revisió

```bash
php sif/scripts/uc011-historical-dev-trial.php \
  --manifest=/private/uc011-prova.json \
  --execute-dev \
  --confirm=IMPORT_HISTORICAL_ONLY_TO_SIF_DEV
```

El script comprova `SIF_ENV=dev`/`development`, DSN explícit a `sif_dev`, nom físic de BD, origen separat, 1–10 IDs únics, integritat de la factura, estats i origen, i reutilitza **`HistoricalInvoiceMigrationService`**, inclosa la comprovació de seqüència/idempotència. Cada factura s'importa en una transacció del servei. Si apareix un error, la comanda s'atura; **les importacions anteriors del mateix lot poden haver quedat registrades**. Repetir sense canviar el contingut verificat ha de reutilitzar l'UUID per idempotència.

**Limitació de numeració:** `HistoricalInvoiceMigrationPreflight` bloqueja per disseny una factura d'un exercici actual sense un checkpoint de seqüència adequat, i també una factura amb número conflictiu. No manipular `fiscal_sequence` per forçar una prova. Triar una mostra de períodes històrics compatibles o revisar explícitament aquest contracte.

## 6. Verificar què ha passat

Després de l'execució, fer el [postflight de `sif_dev` només de lectura](../../sif/database/diagnostics/2026_10_11_uc011_dev_trial_postflight_readonly.sql):

- `sif.factura.ESTAT_FACTURA = HISTORICAL`
- `sif.factura.ESTAT_AEAT = NO_VERIFACTU`
- `sif.factura.SOURCE_CHANNEL = MIGRACIO`
- `sif.fact_rels` té origen `HISTORIC_WEB_FACTURES` i només matricules explícitament acreditades.
- **Zero** registres `factura_registres` i `fiscal_queue` corresponents a les factures històriques importades.
- Comparar totals/UUID i documentació original amb el llegat.
- Repetir el mateix manifest i verificar `idempotency_reused=true` i **cap nova factura duplicada**.

No fer `DELETE` sobre `sif_dev` com a manera informal de revertir proves: els registres de facturació i auditoria s'han de gestionar amb una política d'entorn/versionat clara. Si cal un assaig completament reversible o destructiu, fer-lo en una còpia aïllada `sif_test*`, no en un SIF amb altres dades.

## 7. Què NO fa aquest assaig

- No importa tota la història ni ha executat encara dades del servidor: **estat = EINA PREPARADA, NO EXECUTADA**.
- No rectifica factures antigues de sèrie R ni n'infereix modalitat o IVA.
- No reconstrueix automàticament els cobraments, devolucions o l'assignació monetària.
- No publica factures històriques a l'alumnat ni sincronitza `web.fact_rels`. La projecció WEB només s'omplirà després de confirmar l'UUID i la correspondència per grup.
- No posa en producció ni converteix aquestes factures històriques en registres VERI*FACTU.

**Seguiment:** PR #558 i issue #561. El traspàs definitiu es podrà planificar després dels assajos, sense tornar a inventar l'històric.
