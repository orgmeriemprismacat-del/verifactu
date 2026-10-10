# Declaració interna d'abast de facturació — procediment F3 no ofert

> **Integració documental de la PR #484 (2026-10-10).** Informe basat en el tall històric indicat. Aquesta PR no integra ni executa la prova PHP F3 proposada a #484, no comprova BD i no habilita producció.\n\n**Identificador:** DEC-AEAT-F3-2026-10-04 · Annex declaratiu 2026-10-10  
**Sistema:** SIF PrisMa · versió candidata 1.0.0  
**Estat:** **ESBORRANY PER A VALIDACIÓ I SIGNATURA INTERNA**, no és una declaració responsable del SIF ni una certificació comptable independent.  
**Emissor previst:** Associació PrisMa, per mitjà d'una persona amb representació suficient.

## 1. Declaració de l'operativa coneguda

Associació PrisMa manifesta, sobre la base de la seva operativa de facturació coneguda i de la decisió funcional vigent:

1. Que no té implantat ni ofereix en els seus canals de venda, web/ecommerce, intranet, TPV, gestió administrativa o nucli SIF un procediment de **substitució o canje de factures simplificades ja expedides, facturades i declarades** que doni lloc a factures amb clau AEAT **F3**.
2. Que, a data de la declaració i segons la informació funcional disponible a l'entitat, **no li consta haver emès factures de tipus F3** ni haver tramitat operacions d'aquesta naturalesa.
3. Que aquest procediment queda **expressament exclòs de l'abast funcional declarat** de la candidata SIF PrisMa 1.0.0; en conseqüència, el validador central rebutja `type=F3`.
4. Que aquesta exclusió no significa que F3 no existeixi a les especificacions AEAT, ni que el sistema implementi íntegrament el catàleg d'operacions o tipus de factura.

Aquesta declaració documenta una decisió de producte i l'operativa coneguda. **No prova per si sola un recompte de zero factures F3 en totes les bases de dades històriques**, ni supleix el contrast fiscal de la documentació original. La prova de dades del SIF nou i la reconciliació de l'històric s'han d'annexar quan es disposi d'accés autoritzat.

## 2. Delimitacions normatives

- L'AEAT reserva F3 per al canvi o substitució de factures simplificades ja facturades i declarades. Vegeu la [FAQ oficial de procediments de facturació](https://sede.agenciatributaria.gob.es/Sede/ca_es/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html), revisió publicada el 21/07/2026.
- L'article 15.6 del [RD 1619/2012](https://www.boe.es/eli/es/rd/2012/11/30/1619/) diferencia el canje de simplificades de les rectificatives. **R5 no substitueix F3**, i regenerar una còpia de PDF no és un canje.
- Admetre el codi F2 al validador no equival a acreditar el procediment simplificat en producció. No convertir factures antigues en F1/F2/F3 basant-se únicament en una sèrie interna A/R.

## 3. Controls tècnics i abast comprovat

| Peça | Verificació de codi | Evidència pendent |
| --- | --- | --- |
| `sif/src/Service/InvoicePayloadValidator.php` | Rebuig explícit de F3 a `main` | Prova de la nova regressió al HEAD exacte |
| `sif/src/Service/InvoiceTypeCoverageAuditService.php` | Auditor read-only disponible | Executar a la BD fiscal autoritativa |
| `sif/scripts/preflight-aeat-worker.php` | Control F3 incorporat al preflight CLI | Revalidar contra l'entorn real |
| `sif/scripts/run-aeat-worker.php` | Gate schema/F3 encara absent a main | PR #313 DRAFT i proves |
| `sif/public/api/aeat/operations.php` | Gate schema/F3 encara absent al preflight API de main | PR #324 DRAFT i proves |
| `web/`, `intranet/`, `codi-drive/` | Revisió dirigida de l'operativa llegada documentada a l'expedient | No s'ha acreditat una auditoria exhaustiva de producció ni es justifica un trasllat de codi F3 |

L'estat del worker/API al tall de revisió 2026-10-10 **no autoritza cap declaració de GO a producció**. Aquests controls no substitueixen la validació de la versió instal·lada.

## 4. Procediment si apareix una petició de canje

El personal no pot emetre una factura amb una clau alternativa per eludir aquesta exclusió, ni reinterpretar de manera automàtica el canje com una rectificativa. Cal bloquejar el tràmit F3 en aquest SIF, registrar la incidència, verificar l'obligació fiscal amb el responsable de facturació i aprovar una solució conforme a la normativa abans de qualsevol emissió. Si es decideix incorporar la funcionalitat, cal nova versió, model i referències de les simplificades, mapper XML, proves i canvi de la decisió.

## 5. Evidències necessàries per tancar l'expedient

- Resultat signat o preservat amb hash de `sif/scripts/audit-f3-scope.php` o consulta SQL read-only sobre la BD SIF autoritativa, amb data, entorn, esquema i SHA de la versió desplegada, sense secrets ni dades personals.
- Contrast de l'històric comptable/legacy i confirmació responsable de l'operativa antiga, d'acord amb la possibilitat que les factures llegades no tinguin classificació AEAT de tipus.
- Registre de CI de la regressió F3 i validació del gate worker/API quan les PR #313 i #324 s'integrin.
- Vistiplau del responsable tècnic i del responsable fiscal/representant quan pertoqui.

Expedients relacionats: [decisió de cobertura](abast-tipus-factura-aeat.md) i [proves F3](../05-proves-i-evidencies/AEAT-F3/README.md).

## 6. Formalització de l'acord

L'entitat subscriu aquesta declaració **només respecte a l'abast de l'operativa que ha contrastat**. Si manca el contrast històric, la declaració d'absència de registres s'ha de mantenir com a afirmació d'operativa coneguda, no com a resultat d'auditoria total.

**Localitat i data:** __________________________  
**Representant d'Associació PrisMa:** __________________________  
**Càrrec i facultats:** __________________________  
**Signatura:** __________________________  
**Responsable tècnic (vistiplau, si escau):** __________________________  
**Evidència de BD annexa (referència/hash):** __________________________  
**Evidència històrica annexa (referència):** __________________________

**Advertiment final:** aquest annex no substitueix la declaració responsable de conformitat del SIF 1.0.0, que continua en esborrany i no s'ha de subscriure abans del tancament de versió i proves.
