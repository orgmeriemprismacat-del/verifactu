# PAY-DEV — Ajustos de fidelitat a la maqueta de factura PrisMa

## Origen i límits

Aplicats sobre el PDF real `A2026/002922` i la maqueta aprovada original. Aquesta PR és **exclusivament de presentació tFPDF**: no altera `issueInvoice`, factures emeses, registre AEAT, Redsys, IVA, imports, QR fiscal ni la custòdia `READY`. Els imports `200,00 €`, `-20,00 €` i `180,00 €` continuen llegint-se de l'ALTA congelada.

## Diferències corregides

- **Logotip**: el PNG `resources/branding/logo_prisma_sense_subtitol.png` és ara **aportat per l'usuària**, en substitució de l'asset anterior rebutjat. PNG original de 1983 × 793 píxels, RGBA, transparent, sense subtítol; no es retalla ni es torna a generar. El fitxer es provisiona al servidor per FTP i no es publica a l'artefacte de GitHub. `logo_factura.png` es conserva intacte. La capçalera el dibuixa a proporció natural.
- **Capçalera**: títol FACTURA en blau, número de factura a mida més discreta i dates en blau apagat, amb alineació i espais com a la maqueta. Mai no s'inventa una data d'operació absent de l'ALTA original.
- **QR**: se'n conserva la mateixa matriu fiscal d'alta, mida 30–40 mm, blanc/blau fosc i llegenda VERI*FACTU. L'etiqueta superior de presentació s'unifica a `QR TRIBUTARI`. No s'imprimeixen «MOSTRA» ni «No escanejable» perquè el QR real sí que és llegible.
- **Emissor/destinatari**: nom fiscal immutable de cadascun en **negreta** i color fosc, línies NIF/carrer/CP+ciutat en blau apagat; targetes de fons blanc, vores fines, radius i padding de la maqueta.
- **Concepte**: augment del padding esquerre a 5 mm i vertical fins a 4 mm, amb separadors més clars; imports i descomptes sense canvis.
- **Resum fiscal**: targeta més compacta (34,5 mm d'altura en lloc de 39), menys padding vertical per base imposable/IVA/total; no canvia la lògica de desglossament E1/mixta.

## Arxius per desplegar manualment per FTP (origen sota `sif/`, destí sota `htdocs/` a PAY-DEV)

1. `src/Service/PrismaBrandedTfpdfInvoiceLayout.php` **substituir** (còpia de seguretat prèvia).
2. `scripts/comvive-uc004-fiscal-pdf-preview.php` **substituir** (còpia de seguretat prèvia).
3. `resources/branding/logo_prisma_sense_subtitol.png` **substituir al servidor per FTP amb el PNG exactament aportat per l'usuària** (RGBA, 1983 × 793, 671.697 bytes, SHA-256 `d439346a8f6b8b75e296dce9be90e0bc03ab91af007e33bdc2d12ff4705e3ea2`). El fitxer no s'inclou al manifest PAY perquè mai més no es reinstal·li el PNG que l'usuària ha rebutjat.

El manifest `config/pay-domain-deployment.json` s'ha actualitzat per **excloure** aquest fitxer de la còpia automàtica. El PNG de l'usuària és un fitxer privat de desplegament, preservat al servidor, i s'ha de pujar una vegada per FTP; el codi PHP continua utilitzant la mateixa ruta. **No** es modifica el worker PDF ni les fonts Roboto, ni es toca el logotip original `logo_factura.png`.

## Prova i rollback

- No activar el worker documental ordinari durant aquesta prova.
- Executar `htdocs/scripts/comvive-uc004-preview-a2026-002922.php`, ja existent a PAY-DEV, sense arguments.
- Recuperar per FTP `htdocs/private/logs/uc004-fiscal-pdf-preview-last.json` i el PDF que indica a `private/previews/uc004/`. Comparar amb la maqueta i comprovar lectura del QR.
- `php sif/tests/run-uc004-approved-print-layout-no-db.php` és una prova de contracte PHP independent de BD/AEAT; cal lint i execució al servidor amb el codi complet.
- Si falla, restaurar per FTP les dues còpies de seguretat del renderitzador i del preflight, i retirar el nou PNG si es desitja. La factura A2026/002922 i el PDF original READY no han canviat.
- També es conserva la branca de codi anterior al merge, per revertir de forma auditable un commit a GitHub si cal.

## Particularitat de la factura original

El nom d'emissor `Associacio PrisMa` és el que conté l'ALTA congelada i no es substitueix silenciosament per un altre al bloc fiscal. La denominació institucional completa del peu es manté com a element corporatiu. Cal corregir les dades d'emissió en el flux autoritzat de futures factures, no la maqueta d'aquesta factura emesa.

## Estat de validació

Asset PNG de l'usuària comprovat visualment i detectat com a RGBA (sense manipulacions). Revisió estàtica de contracte preparada. **La validació òptica i el renderitzat real posterior al canvi de PHP segueixen pendents de PAY-DEV/Comvive**; no afirmar que aquest nou resultat ja s'hagi generat ni llegit a Comvive.