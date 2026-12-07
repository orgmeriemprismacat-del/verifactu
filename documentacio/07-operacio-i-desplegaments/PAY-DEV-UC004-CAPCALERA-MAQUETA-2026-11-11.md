# UC004 · Capçalera fiscal de PrisMa fidel a la maqueta aprovada

## Abast

S'ha comparat el PDF real de PAY-DEV `A2026/002922` amb la maqueta original `prisma_factura_automatica_disseny.png`. El canvi es limita **exclusivament** a `header()` i `qr()` de `sif/src/Service/PrismaBrandedTfpdfInvoiceLayout.php`.

La resta del PDF (fitxes d'emissor/destinatari, conceptes/descomptes, resums, IVA, peu de pàgina, paginació) i tota la lògica d'emissió SIF romanen sense tocar.

## Geometria A4 en mil·límetres

- Capçalera de fons gris pàl·lid: 0–61 mm, línia inferior a 60,5 mm; les fitxes comencen a y=65 mm, igual que abans.
- Barra lateral esquerra: `x=14, y=11,5, amplada=1,15, alçada=38` mm, visualment més esvelta i llarga com la maqueta.
- Logotip: **l'asset transparent que ha penjat PrisMa**, `resources/branding/logo_prisma_sense_subtitol.png`; proporció natural inalterada. Amplada màxima de **52 mm** (abans 62 mm), x=18 mm, centrat verticalment dins de la franja original de 24,8 mm. Cap logotip recreat, retallat o substituït.
- Bloc central d'identitat: x=89 mm, amplada=62 mm; FACTURA blau a 11,4 pt (títols llargs amb reducció controlada), número 11,2 pt a y=24 mm i dates de l'ALTA a partir de y=33,2 mm.
- QR fiscal: mateix PNG que es genera a partir de l'URL AEAT congelada, mateix color blau fosc verificable, mateixa mida configurada entre 30 i 40 mm. Etiquetes QR TRIBUTARI i VERI*FACTU. Requadre de traç fi i altura calculada segons la mida real del QR; no envaeix la línia a 60,5 mm, fins i tot a 40 mm.

## Fidelitat vs. contingut fiscal

El QR fictici de la maqueta no es reprodueix: el PDF real ha de contenir el QR AEAT autèntic i escanejable. No es reprodueixen els textos «MOSTRA», «No escanejable» ni «MODEL AUTOMÀTIC DE CURS» de la maqueta de disseny. Les dates només apareixen si són acreditades pel snapshot fiscal; no s'inventa una data d'operació absent del document congelat.

## Desplegament i prova

1. Guardar còpia del fitxer existent `htdocs/src/Service/PrismaBrandedTfpdfInvoiceLayout.php`.
2. Pujar **només** `sif/src/Service/PrismaBrandedTfpdfInvoiceLayout.php` de `main` al destí `htdocs/src/Service/PrismaBrandedTfpdfInvoiceLayout.php` de PAY-DEV.
3. Conservar les fonts Roboto, el PNG original de l'usuària, l'script de preview i la configuració existents. No cal re-pujar ni fonts ni logotips.
4. Mantenir el worker documental ordinari desactivat mentre revisem la vista prèvia.
5. Executar sense arguments `htdocs/scripts/comvive-uc004-preview-a2026-002922.php` des de Comvive; llegir `htdocs/private/logs/uc004-fiscal-pdf-preview-last.json` i descarregar el PDF privat indicat.
6. Revisar visualment la capçalera, comprovar que no s'encavalquen les columnes i llegir òpticament el QR imprès. Validar que el total sigui 180,00 €, que la factura sigui A2026/002922 i que no s'hagi tocat el READY original.

Si falla, restaurar per FTP el PHP anterior. Hi ha una branca de recuperació de GitHub amb el commit de main previ. No es reemet cap factura ni es modifica la base de dades.

## Validació automatitzada

La suite `sif/tests/run-uc004-approved-print-layout-no-db.php` ara verifica les coordenades de les tres columnes, el PNG de l'usuària, la barra lateral, la jerarquia del bloc de factura i que el QR de 40 mm no superi el divisor. També preserva les comprovacions del cos i de l'exempció. Les proves PHP reals i la inspecció del PDF de Comvive s'han de completar a PAY-DEV després de la pujada.

## Data d'operació a A2026/002922

La previsualització adjuntada conté «Data d'emissió: 10/11/2026» però no una data d'operació. El generador només presenta `payload.fiscal_snapshot.invoice.operation_date` si la dada existeix i és vàlida. Encara que sigui el mateix dia, es presenta quan consta al snapshot. No es pot duplicar automàticament la data d'emissió ni alterar una factura emesa per assemblar-se a una maqueta sintètica. Per diagnosticar el cas, cal comprovar les dades fiscals congelades del registre ALTA a `factura_registres.PAYLOAD_JSON` amb eines autoritzades de lectura (mai editar-lo a mà). Per a factures futures, la data real de l'operació s'ha de consignar en l'emissió, si és aplicable.

Aquesta PR només redueix el logotip. No modifica les dates, els imports, la cua de documents, el QR ni el registre fiscal.
