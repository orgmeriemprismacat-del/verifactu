# UC004 — Bloc de factura centrat, amb badge ajustat al text

## Sol·licitud aprovada

L'usuària ha mostrat una referència amb `FACTURA` dins d'una pastilla curta, el número més gran i les dates centrades i més llegibles. Cal aplicar **només el bloc central** al PDF real, no tornar a modificar la corba, el logo, el QR, el cos fiscal ni el resum.

## Implementació al tFPDF real

- `PrismaBrandedTfpdfInvoiceLayout::header()` manté la columna existent (`x=81,5 mm`, amplada `62 mm`).
- Badge `FACTURA`: la seva amplada es calcula com `GetStringWidth($heading) + 8 mm` (4 mm de marge a cada banda) i la x es calcula per centrar-lo a la columna. Alçada 8,2 mm, color corporatiu suau conservat. No s'estén automàticament a tota la columna.
- Per a factures simplificades i rectificatives, el títol es manté íntegre: si ocupa més espai, es redueix la mida de lletra progressivament fins al límit llegible de 7 pt; si continua sense cabre, es bloqueja el PDF abans de dibuixar informació tallada. No s'abreuja cap tipus fiscal.
- Número: 15,4 pt per defecte, centrat en els 62 mm, amb reducció controlada fins a 9 pt per a identificacions llargues. No es modifica ni es trunca el número original.
- Dates: 9,4 pt per defecte, cada línia centrada independentment. Es redueix la mida només si no caben en 61 mm, amb límit 7,5 pt. Interlineat 4,8 mm i separació 0,6 mm; no se'n crea cap d'artificial.
- Alçada: el bloc té lloc per a fins a tres línies de data en una capçalera amb QR de 30 mm, i més espai amb QR de 35/40 mm. Les proves en limiten el desbordament.

## Conservació estricta

- La corba i la seva paleta continuen exactament com a la versió #1706 que es va recuperar mitjançant la PR #1708.
- El PNG privat original PrisMa sense subtítol no es modifica ni es recrea. No es dibuixa barra vertical extra.
- El QR continua sent el QR AEAT real en blau i amb mida 30–40 mm. Totes les dades provenen de la factura immutable; si `operation_date` no està disponible, el renderitzador no l'inventa.
- No es modifica el cos de la factura, la taula, els descomptes, el resum, el bloc de l'exempció E1, el footer, l'AEAT, Redsys, workers, SIF o cap PDF `READY`.

## Desplegament i rollback a PAY-DEV

1. Guardar còpia de `htdocs/src/Service/PrismaBrandedTfpdfInvoiceLayout.php`.
2. Pujar únicament `sif/src/Service/PrismaBrandedTfpdfInvoiceLayout.php` de la branca `main` a aquesta mateixa ruta de PAY-DEV.
3. No actualitzar `PrismaTfpdfCanvas.php`, el PNG, les fonts Roboto, la configuració ni els workers.
4. Executar sense arguments `htdocs/scripts/comvive-uc004-preview-a2026-002922.php`. Recuperar `htdocs/private/logs/uc004-fiscal-pdf-preview-last.json` i el PDF privat de `htdocs/private/previews/uc004/`.
5. Comparar l'aspecte del bloc FACTURA amb la captura aprovada, sense exigir una data d'operació que no existeix a l'ALTA congelada. Comprovar QR escanejable i cap text tallat.
6. Si no agrada o hi ha errors, restaurar el PHP original per FTP. Hi ha una branca backup de main anterior a aquesta PR.

## Proves

Prova no-DB específica `sif/tests/run-uc004-centered-header-no-db.php` i actualitzades les suites de maquetació. Comprovacions de geometria QR de 30/35/40 mm; resta pendent `php -l`, execució real del motor tFPDF a Comvive i revisió visual. El merge a main només prepara la prova, no declara definitivament acceptada la nova capçalera.