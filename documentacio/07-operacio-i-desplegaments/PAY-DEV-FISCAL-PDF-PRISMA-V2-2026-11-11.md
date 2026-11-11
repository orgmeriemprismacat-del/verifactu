# PAY-DEV · factura fiscal PrisMa v2 i custòdia — 11/11/2026

## Origen del problema
El PDF A2026/002922 es va generar amb el motor tFPDF simplificat i una clau física sota factures/. El contracte de custòdia acordat és private/documents/invoices/ (F1/F2) i private/documents/rectifications/ (R1–R5). El motor tFPDF no aplica CSS HTML com un navegador.

## Implementació
- FiscalDocumentJobProcessor tria la carpeta a partir de invoice.type dins del snapshot ALTA immutable verificat, no d'un camp editable de WEB.
- Si hi ha bytes del mateix job publicats sota factures/, els recupera a la mateixa ruta, verificant-los; si n'hi ha també a la nova ruta, bloqueja per revisió.
- Els documents COMPLETED existents no es mouen ni es regeneren i no es modifica factura_documents. Un trasllat històric requereix procediment separat auditat.
- VerifactuFiscalPdfRenderer manté identitats, dades d'emissió/operació, línies/descomptes, informació de rectificació, desglossament fiscal i total del payload original.
- PrismaBrandedTfpdfInvoiceLayout genera una factura A4 corporativa amb dues fitxes, taula, total i QR VERI*FACTU de 30–40 mm al començament de la primera pàgina.
- Els HTML antics sense data-prisma-fiscal=v2 continuen amb el motor antic.
- El logo corporatiu original de PrisMa està duplicat per SHA Git en `sif/resources/branding/logo_factura.png` i declarat al manifest PAY; es desplega automàticament a `htdocs/resources/branding/logo_factura.png`, fora de `public/`. No cal copiar-lo manualment ni es permet un substitut tipogràfic silenciós.
- SIF_DOCUMENT_ROOT ha de ser la carpeta mare htdocs/private/documents, mai un subdirectori factures o invoices.

## Validació abans del primer PDF nou
1. Executar php -l als fitxers PHP modificats i php sif/tests/run-uc004-branded-fiscal-pdf-no-db.php.
2. Validar els casos F1/R1 i textos llargs amb el generador sintètic de PAY-DEV, incloent multipàgina, caràcters UTF-8 i logotip.
3. Llegir òpticament el QR al PDF final. Un PNG generat no acredita readback del QR.
4. Fins que les proves siguin correctes, mantenir SIF_POSTPAYMENT_PDF_DEV_ENABLED=0.
5. Després de l'aprovació visual, executar el cron documental puntual i comparar PATH_FITXER, HASH_FITXER i estat READY, sense tocar A2026/002922.

## Límits
Cap reemissió de factura, cap canvi en hashes fiscals, AEAT, Redsys, correus o outbox. Codi candidat pendent de proves PHP natives / Comvive / verificació òptica i revisió visual.
## Regeneració visual de la mateixa factura de proves (sense reemetre F1)
Després de desplegar la branca de la PR, s'ha afegit un executor privat Comvive:
- `sif/scripts/comvive-uc004-fiscal-pdf-preview.php` -> `htdocs/scripts/comvive-uc004-fiscal-pdf-preview.php`.
- Requereix a `htdocs/private/config/runtime-secrets.ini` de PAY-DEV:

```ini
SIF_UC004_DEV_PDF_PREVIEW_ENABLED="1"
SIF_UC004_DEV_PDF_PREVIEW_INVOICE="A2026/002922"
```

Executar **una vegada, sense arguments** amb «Ejecutar un archivo PHP». El resultat queda a `htdocs/private/logs/uc004-fiscal-pdf-preview-last.json` i indica el fitxer PDF exacte en `htdocs/private/previews/uc004/preview-*.pdf` per recuperar-lo amb FTP. Després retornar `SIF_UC004_DEV_PDF_PREVIEW_ENABLED=0`.

El preview consulta únicament `sif_dev.factura` i l'ALTA fiscal immutable verificada, dibuixa la plantilla actual i desa bytes només a `private/previews/`. **No toca la BD**, ni factura_documents, ni document_job, ni el PDF original ni els enviaments. És una nova renderització de la factura existent, **no una substitució de la versió READY**.

Per substituir formalment el PDF READY de la factura de proves, preparar una operació DEV de supersessió versionada, amb auditoria del document antic i nou, una única fila READY i verificació de custòdia. No sobreescriure el fitxer ni canviar-ne la ruta manualment.

El preview només és possible amb l'asset/logotip i el motor tFPDF v2 realment desplegats. La maqueta local adjuntada al xat no prova el resultat de Comvive.


## Identitat corporativa, fonts i exempció educativa (revisió 11/11)

- **Blau corporatiu:** `--blauPrisma: #496BAA` de `original/intranet/css/variables.css`. Seccions, detalls i franja de total en blau; cap accent taronja.
- **Logo real:** el mateix blob que `original/intranet/img/logo_factura.png` s'ha incorporat a `sif/resources/branding/logo_factura.png` (custòdia privada d'aplicació a `htdocs/resources/branding/logo_factura.png`, fora de `public/`). Es conserva la proporció i el subtítol «Formació Psicopedagògica». Sense el PNG real desplegat, el PDF fiscal v2 falla explícitament.
- **Roboto:** el motor tFPDF només admet fonts Unicode **TTF**. Fer disponibles els fitxers legítims Roboto Regular i Bold a `htdocs/private/assets/fonts/Roboto-Regular.ttf` i `Roboto-Bold.ttf`; no són WOFF2 i no es descarreguen de Google Fonts en temps d'execució. La intranet disposa d'un WOFF2 regular que NO serveix directament per a tFPDF. No s'ha afegit cap binari de font a GitHub. Si falta algun TTF, el motor falla i la vista prèvia informa `brand_assets`.
- **Text legal petit i condicional:** el peu mostra exactament «Factura exempta d'IVA d'acord amb l'article 20.1.9 de la Llei 37/1992, de 28 de desembre, de l'Impost sobre el Valor Afegit (formació i reciclatge professionals realitzats per entitats privades autoritzades per a l'exercici de les activitats).» només quan l'ALTA immutable acredita règim EXEMPT, quota zero i tots els detalls AEAT E1. Factures mixtes o E2/E3 no porten una afirmació genèrica E1.
- **Conceptes llargs:** l'HTML conserva els salts de línia procedents del concepte fiscal congelat, i el motor tFPDF els dibuixa dins la taula. La modalitat manual de dues columnes «CONCEPTE | IMPORT», els camps escolars i el formulari de la intranet es treballaran en una fase posterior, sense inventar dades ni canviar l'ALTA.
- **Sense reemissió:** no es toquen la factura de proves ja emesa, les files documentals READY, els cobraments ni el hash fiscal. El preview de `A2026/002922` continua sent una **còpia privada de revisió**, no un nou PDF READY.

### Seqüència d'operació a PAY-DEV

1. Desplegar tots els PHP modificats, el manifest i el PNG original empaquetat a `resources/branding/` sobre PAY-DEV. Pujar només els dos Roboto TTF a la zona privada `htdocs/private/assets/fonts/`.
2. Confirmar `brand_assets.logo_prisma_png_ready`, `roboto_regular_ttf_ready` i `roboto_bold_ttf_ready` al JSON `uc004-fiscal-pdf-preview-last.json` (les tres han de ser `true`).
3. Executar una vegada el previsualitzador CLI, amb `SIF_UC004_DEV_PDF_PREVIEW_ENABLED=1` i `SIF_UC004_DEV_PDF_PREVIEW_INVOICE=A2026/002922`; recuperar el PDF real de `private/previews/uc004/` per FTP.
4. Verificar visualment logo, Roboto, desglossament, text legal, total i lectura òptica independent del QR del PDF final; provar factures E1, gravades, mixtes i rectificatives amb dades sintètiques.
5. Desactivar el preview. No activar encara el worker ordinari ni substituir documents READY fins a les proves i l'acceptació visual.

### Proves versionades

- `php sif/tests/run-uc004-branded-fiscal-pdf-no-db.php` (contractes de custòdia, assets, color i HTML).
- `php sif/tests/run-uc004-prisma-exemption-law-no-db.php` (llei exacta, E1, no-E1, mixtes i decimals).
- `php -l` als PHP modificats. La prova E2E amb tFPDF, dades reals i QR final segueix pendent del hosting.

**No autoritzar merge a producció** únicament per l'existència dels fitxers: cal acceptació del PDF renderitzat amb els assets efectivament desplegats.

## Prova real amb el disseny original aprovat (novembre 2026)

La maqueta aprovada és `prisma_factura_automatica_disseny.png` (caixes EMISSOR/DESTINATARI, capçalera pàl·lida, taula de quatre columnes, resum dret i nota legal inferior). El motor tFPDF ha estat ajustat per dibuixar aquesta composició, amb les dades congelades de la factura existent A2026/002922. No utilitzar imatges generades com a PDF fiscal.

### Un sol script Comvive, sense editar INI

1. Desplegar la branca PR #1689 a PAY-DEV (tots els PHP del manifest, incloent `PrismaBrandedTfpdfInvoiceLayout.php`, `VerifactuFiscalPdfRenderer.php`, `TfpdfPdfEngine.php`, `PrismaInvoiceExemptionLegalNotice.php`, PNG privat del logo i script de previsualització).
2. Tenir Roboto Regular/Bold en format TTF sota `htdocs/private/assets/fonts/Roboto-Regular.ttf` i `Roboto-Bold.ttf`. No compartir ni publicar aquests fitxers; el motor impedeix generacions v2 sense les fonts requerides. TTF no és WOFF2.
3. Des del panell Comvive «Ejecutar un archivo PHP», executar **sense arguments** `htdocs/scripts/comvive-uc004-preview-a2026-002922.php`.
4. Recuperar via FTP `htdocs/private/logs/uc004-fiscal-pdf-preview-last.json`, amb `pdf_relative_path`. El PDF és `htdocs/private/previews/uc004/preview-A2026-002922-*.pdf` i només es pot recuperar des de la zona privada.
5. Revisar el PDF real amb un lector PDF, comparar-lo amb la imatge aprovada i fer una prova òptica del QR. Comprovar que els imports, descomptes, emissor, destinatari i dates segueixen sent els de l'ALTA immutable.

El wrapper força el target a A2026/002922, requereix DEV + AEAT TEST + `sif_dev` i escriu només un fitxer de preview i un report. No executa processadors de cues, no reemeteix la factura, no registra document READY, no modifica SHA256, no envia AEAT ni correus.

### Control de validació

`php -l` i proves PHP reals (tFPDF/DOM/mbstring), revisió visual i readback QR pendents de Comvive. Si falta el logo o Roboto, es generarà un JSON amb `brand_assets` (no s'ha d'improvisar una font alternativa). No integrar a MAIN ni canviar la factura READY fins revisar la previsualització.
