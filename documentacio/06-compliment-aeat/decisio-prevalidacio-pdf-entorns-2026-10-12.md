# Decisió SIF — Prevalidació documental abans de l'ALTA en tots els entorns

**Data:** 2026-10-12  
**Estat:** implementada en branca; validació d'integració i promoció pendents.  
**Àmbit:** emissió central de factura (INTRANET, REDSYS, ECOMMERCE i altres canals), snapshot immutable i PDF VERI*FACTU.  

## Problema verificat a `main`

`FiscalSnapshotFactory::assertCompleteRecipientBeforeFreezing()` només comprovava l'adreça del destinatari en PRE/PROD. Igualment, `runtimeIdentity()` només exigia l'adreça fiscal completa de l'emissor en aquests entorns. A DEV/TEST podia congelar-se un registre fiscal amb informació insuficient per al `VerifactuFiscalPdfRenderer`. El mapper AEAT, a més, pot interpretar una quota d'IVA absent com a zero, mentre que el PDF exigeix la quota explícita.

## Contracte aprovat

1. **Factura completa** (F1, R1, R3, R4): `billing.name`, `billing.address`, `billing.cp`, `billing.city`, `billing.country` no poden ser buits. `billing.nif` continua validant-se pel validador fiscal central.
2. **Factura simplificada** (F2): no és obligatori forçar l'adreça postal completa del destinatari. No s'autoritza implícitament l'ús de F2 en circuits que exigeixen F1. R5 roman exclosa de l'abast del SIF.
3. **Emissor**, qualsevol tipus o entorn: `SIF_ISSUER_ADDRESS`, `SIF_ISSUER_POSTAL_CODE`, `SIF_ISSUER_CITY`, `SIF_ISSUER_COUNTRY` obligatoris, màxim 250 bytes cadascun; `SIF_ISSUER_PROVINCE` opcional, màxim 250 bytes. Congelar-los durant l'emissió. Cap PDF posterior pot agafar l'adreça actual en lloc de la fiscal congelada.
4. **Capçalera fiscal**: `totals.taxable_base` i `totals.iva_import` explícits i numèrics; `totals.iva_regim` no buit. No inferir `iva_import=0.00` ni el règim com a substitut d'un camp absent al document.
5. Les regles anteriors s'apliquen a **DEV, TEST, PRE i PROD**; el fet de tenir dades sintètiques no rebaixa la prevalidació.
6. **Fail closed abans de persistir**: `FiscalSnapshotFactory::freeze()` valida les dades dins la transacció d'emissió i abans de qualsevol `INSERT` de factura, registre i cua. En cas d'error, desfer la reserva de numeració de la transacció; no generar factura substitutiva ni un altre UUID per un error documental.
7. La validació d'entrada `InvoicePayloadValidator` rebutja també la quota i classificació IVA absents, abans d'iniciar la transacció.

## Fixtures i entorns

- En desenvolupament, configurar **expressament** els camps `SIF_ISSUER_*` del fitxer privat, partint de `sif/config/environments/development.runtime-secrets.example.ini`. El fitxer de mostra no desplega secrets ni modifica l'host.
- L'executor de proves declara adreces *sintètiques* explícites per als processos PHP de test; els casos negatius poden retirar temporalment cada camp. Les factures de `Fixtures::invoicePayload()` ja incorporen el destinatari postal complet.
- `preflight-invoice-issue.php` exposa només booleans de presència/longitud, mai valors personals o secrets.

## Factures DEV històriques

L'activació no reconstrueix ni modifica factures ja emeses. Si una factura DEV té un snapshot incomplet, registrar incidència i prendre una decisió separada de neteja/reinicialització **només per a dades aïllades de prova**, sota les proteccions de l'entorn. No reescriure `PAYLOAD_JSON` ni el hash fiscal, ni executar `UPDATE` sobre dades de PRE/PROD. Consulta de diagnòstic exclusivament de lectura: `sif/database/diagnostics/2026_10_12_dev_pdf_readiness_readonly.sql`.

## Evidències i criteris de GO

- Proves unitàries per als camps absents a DEV, TEST, PRE i PROD, per a F1 i rectificatives; F2 sense domicili postal admès; emissor sense domicili rebutjat per a qualsevol tipus.
- Proves de quota/règim IVA absents; límit de 250 bytes en dades de l'emissor.
- `php sif/tests/run-pdf-fiscal-unit.php` i les proves generals del validador.
- Preflight de l'host DEV/TEST amb configuració real, emissió transaccional negativa sense cap fila nova, emissió positiva i render del PDF final des de snapshot, comprovant QR amb un lector independent (validació QR completa en tasca separada).
- **NO-GO** per a desplegament mentre no s'hagin executat les proves d'integració a DEV/PRE i verificat les fixtures del servidor. Cap de les modificacions de branca s'ha desplegat automàticament.
