# UC004 · Raó social completa i població + província a la mateixa línia

## Decisió visual de l'usuària

- **Emissor**: la raó social correcta és **Associació per al Desenvolupament Infantil i Familiar PrisMa**, amb la mateixa ortografia i accents.
- **Destinatari**: conservar el nom fiscal congelat en negreta, el NIF en la seva línia, el carrer en una línia i **CP + població (província)** en una única línia: `17486 Castelló d'Empúries (Girona)`.
- No afegir parèntesis redundants quan població i província coincideixen, per exemple `17003 Girona` (no `17003 Girona (Girona)`).
- Si no hi ha població, no perdre la província; preservar l'adreça disponible. Si el destinatari té un país diferent d'Espanya, es continua imprimint a part.
- No retocar el disseny de les targetes, el QR, els imports, els totals, la fiscalitat o les fonts.

## Canvis de codi

- `sif/src/Service/VerifactuFiscalPdfRenderer.php`: **només representació** de l'adreça de destinatari. Els camps de `billing` i el seu `fiscal_snapshot` no es modifiquen, i la verificació amb `aeat.record.Destinatarios` continua vigent. Es mantenen salts de línia independents per al carrer i el CP+població+província.
- `sif/config/sif.php`: el nom **per defecte** de l'emissor passa de `Associacio PrisMa` a `Associació per al Desenvolupament Infantil i Familiar PrisMa`, per a noves emissions que no tenen un valor explícit configurat.
- Es reforcen proves no-DB i test unitari per Girona/Castelló d'Empúries, evitant província duplicada i verificant que l'emissor de factures emeses es manté congelat.

## Important: variable d'entorn

`SIF_ISSUER_NAME` **té prioritat** sobre el valor per defecte. Comprovar al PAY-DEV privat `htdocs/private/config/runtime-secrets.ini` el valor:

```ini
SIF_ISSUER_NAME="Associació per al Desenvolupament Infantil i Familiar PrisMa"
```

No incloure aquest fitxer privat ni altres secrets dins de Git. Si ja existeix amb el nom abreujat, substituir-ne **només** el valor d'aquesta variable després de confirmar la denominació legal; no canviar el NIF, les credencials AEAT, les sèries ni els imports. Cal revisar igualment la configuració de PRE/PROD per a factures **futures**, no copiar-los secrets entre entorns.

## Factura A2026/002922: no alterar l'ALTA

Aquesta factura existent conté al `fiscal_snapshot.issuer.name` el valor abreujat `Associacio PrisMa`. Canviar un fallback o l'entorn **no reescriu** la identificació congelada, el QR, l'XML fiscal, el hash ni el document READY. El PDF de previsualització fidel continuarà imprimint el nom congelat. Si aquesta dada era fiscalment incorrecta, revisar el procediment de correcció autoritzat segons l'estat de la factura i de l'AEAT, sense editar-la a mà i sense crear duplicats.

## Desplegament amb FTP (quan es vulguin provar tots els canvis)

1. Guardar còpia de `htdocs/src/Service/VerifactuFiscalPdfRenderer.php` i `htdocs/config/sif.php`.
2. Pujar aquests dos fitxers nous des de `main/sif/` a les mateixes rutes de PAY-DEV.
3. Revisar `SIF_ISSUER_NAME` en el fitxer privat; no generar una nova factura fins haver comprovat el valor real.
4. La prova no mutadora `htdocs/scripts/comvive-uc004-preview-a2026-002922.php` pot confirmar **només el format** de destinatari: no permet provar un altre nom d'emissor en una factura ja congelada. La prova de nova emissió requereix un cas separat autoritzat en DEV.
5. No reprocessar ni substituir PDFs READY, no enviar AEAT ni canviar el worker per aquests ajustos.

**Pendent:** validar sintaxi PHP i proves en l'entorn real, ja que CI GitHub no acredita execució nativa.
