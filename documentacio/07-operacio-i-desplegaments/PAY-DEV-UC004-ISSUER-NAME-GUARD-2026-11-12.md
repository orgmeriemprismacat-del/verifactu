# UC004 — Identitat fiscal de l'emissor obligatòria a DEV/PRE/PROD

**Data:** 12/11/2026  
**Motiu:** La previsualització de la factura ja emesa `A2026/002922` mostrava
`Associacio PrisMa` mentre que la configuració actual
`SIF_ISSUER_NAME` correspon a una denominació fiscal diferent.

## Causa i punt de correcció

`FiscalSnapshotFactory::runtimeIdentity()` contenia el valor alternatiu
`Associacio PrisMa` quan el nom de l'emissor faltava al procés de congelació
fiscal en DEV. `config/sif.php` disposava d'un altre valor alternatiu,
`Associació per al Desenvolupament Infantil i Familiar PrisMa`, que feia
semblar configurat el sistema fins i tot si la variable real no havia carregat.

No s'ha de solucionar aquest problema en `PrismaBrandedTfpdfInvoiceLayout`
ni en `VerifactuFiscalPdfRenderer`: el PDF reflecteix
`fiscal_snapshot.issuer.name` de l'ALTA immutable, i el renderitzador en
comprova la paritat amb `aeat.record.NombreRazonEmisor`.

## Contracte nou de l'emissor

- En **DEV, DEVELOPMENT, PRE, PREPROD, PREPRODUCTION, PROD i PRODUCTION**
  (i qualsevol entorn que no sigui explícitament LOCAL/TEST),
  `SIF_ISSUER_NAME` és obligatori abans de congelar una ALTA.
- Si la variable no hi és o només conté espais, l'emissió es bloqueja amb
  l'error `Missing required AEAT runtime setting SIF_ISSUER_NAME`.
  No es genera cap ALTA amb el nom abreujat per defecte.
- El valor es pren **literalment de la configuració efectiva del procés**,
  eliminant únicament espais al principi i al final. El valor pot ser la
  denominació fiscal real configurada; no es reescriu des de la marca comercial.
- **LOCAL i TEST**, i només aquests entorns, poden utilitzar com a valor
  de prova `Associació per al Desenvolupament Infantil i Familiar PrisMa`
  sense la variable. No s'utilitza mai l'antic `Associacio PrisMa`.
- `config/sif.php` ja no comunica un nom fictici en entorns desplegats:
  sense variable, `issuer.name` queda buit i el preflight falla.
- `preflight-invoice-issue.php` comprova tant la presència real de
  `SIF_ISSUER_NAME` com la coincidència amb la configuració carregada,
  sense imprimir el nom, les credencials ni els secrets.

## Com verificar a PAY-DEV

1. Revisar la configuració privada utilitzada pel procés que emet factures,
   per exemple `htdocs/private/config/runtime-secrets.ini`, o la ubicació
   definida a `SIF_RUNTIME_SECRETS_FILE`. Ha de contenir el valor fiscal
   real i actual de `SIF_ISSUER_NAME`. No incloure la clau en logs públics.
2. Pujar des de `main` els tres fitxers actualitzats:
   `htdocs/src/Aeat/FiscalSnapshotFactory.php`,
   `htdocs/config/sif.php` i `htdocs/scripts/preflight-invoice-issue.php`.
   Fer-ne còpia de seguretat abans.
3. Des del CLI o el programador de tasques autoritzat de Comvive, executar
   `htdocs/scripts/preflight-invoice-issue.php` i comprovar
   `issuer_name_configured=true` i `issuer_name_matches_runtime=true`.
   El preflight també pot reportar altres errors no relacionats.
4. **Només quan la configuració estigui validada**, fer una emissió nova de
   prova en DEV i comprovar la coincidència entre emissor congelat,
   `NombreRazonEmisor` i la fitxa EMISSOR del PDF.

## Verificació històrica, només lectura

La factura `A2026/002922` pot continuar mostrant el nom abreujat perquè
el seu registre fiscal va quedar congelat en emetre-la. Per contrastar-ne
l'origen, fer una consulta read-only a la base SIF:

```sql
SELECT
    f.NUM_VISIBLE,
    JSON_UNQUOTE(JSON_EXTRACT(
      fr.PAYLOAD_JSON, '$.fiscal_snapshot.issuer.name'
    )) AS emissor_congelat,
    JSON_UNQUOTE(JSON_EXTRACT(
      fr.PAYLOAD_JSON, '$.aeat.record.NombreRazonEmisor'
    )) AS nom_registre_aeat
FROM factura AS f
JOIN factura_registres AS fr
  ON fr.UUID_FACTURA = f.UUID_FACTURA
WHERE f.NUM_VISIBLE = 'A2026/002922'
  AND fr.TIPUS_REGISTRE = 'ALTA'
ORDER BY fr.FISCAL_ORDER ASC
LIMIT 1;
```

**No** s'actualitzen `factura_registres.PAYLOAD_JSON`, els hashes, les
factures ja emeses, els documents `READY` ni la cua AEAT. Si una factura
real requerís rectificació d'identitat, s'hauria d'estudiar i tramitar
pel procediment fiscal corresponent, no sobreescrivint el PDF.

## Proves i abast

- Suite sense BD: `sif/tests/run-uc004-issuer-runtime-name-no-db.php`,
  amb entorns DEV/PRE/PROD, nom absent o en blanc, nom explícit i
  compatibilitat LOCAL/TEST. La prova restaura les variables anteriors.
- Test de configuració del PDF i contracte de preflight actualitzats.
- Cap canvi a Redsys, número i sèrie de factura, liquidació, AES/AEAT,
  custòdia documental, rectificatives, worker, web o intranet.
