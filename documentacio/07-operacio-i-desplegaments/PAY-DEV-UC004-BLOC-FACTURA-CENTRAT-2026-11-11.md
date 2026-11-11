# UC004 — Capçalera plana i bloc FACTURA més gran (11/11/2026)

## Decisió de disseny
La combinació de colors a l'antic accent vectorial de Bézier es percebia
com un degradat irregular; l'usuària ha autoritzat millorar-lo o retirar-lo.
S'ha optat per **retirar-lo**: una única superfície `RGB(248,250,253)`,
amb la línia corporativa blava original de 0,30 mm al peu de la capçalera.
No es canvia `PrismaTfpdfCanvas::fillCurvedHeaderAccent()`; simplement
**no es crida** des de la factura. Això evita tocar altres consumidors.

## Bloc d'identificació fiscal
`sif/src/Service/PrismaBrandedTfpdfInvoiceLayout.php`:

- Columna central de 72 mm (`x=76,5 mm`, límit dret `148,5 mm`).
  El logotip continua acabant com a màxim a `70,5 mm`; el marc del QR
  de 40 mm comença a `152 mm`. Sense solapaments laterals.
- Pastilla FACTURA: `y=11,6 mm`, alçada `10,6 mm`, amplada mesurada
  amb `GetStringWidth($heading) + 9 mm` (4,5 mm per costat), centrada;
  no és una banda que ocupi tota la columna. Lletra F1 13,2 pt;
  altres tipus 10,2 pt, reducció progressiva si és necessari.
- Número fiscal: `y=24,3 mm`, `18 pt`, cel·la de `8,4 mm`,
  centrat i amb reducció segura de mida fins a 9 pt per a sèries llargues.
- Dates: `10,2 pt`, cel·les de 5 mm, 0,4 mm entre línies,
  cada valor centrat i reducció fins a 7,5 pt en textos llargs.
  Només apareixen dates presents en la factura fiscal congelada.
- Fins a tres línies de data: última cel·la acaba a `49,9 mm`;
  amb QR mínim de 30 mm, la capçalera acaba a `54,5 mm` i es respecta
  el marge de seguretat de 4 mm. Mateixa comprovació per a QR 35/40 mm.
  Si un text fiscal excepcional no cap ni a la mida mínima, es conserva
  l'error explícit en lloc d'imprimir-lo tallat.

## Què no es toca
- Logotip transparent de PrisMa, font Roboto, canvas i QR AEAT.
- Contingut fiscal immutable, tipus F1/F2/R1–R5, imports, exenció,
  emissor/destinatari, taula, resum sense ressalt, peu i signatures.
- Escriptura/custòdia, estat READY, enviament de correu, AEAT, worker,
  Redsys, cobraments o numeració.

## Desplegament i prova segura
1. Fer còpia del PHP actual a PAY-DEV:
   `htdocs/src/Service/PrismaBrandedTfpdfInvoiceLayout.php`.
2. Pujar aquest únic PHP de la branca `main` un cop integrada la PR
   a la mateixa ruta. **No** pujar `PrismaTfpdfCanvas.php`, fonts ni PNG.
3. Fer servir l'adaptador CLI de Comvive
   `htdocs/scripts/comvive-uc004-preview-a2026-002922.php`
   (sense arguments, no s'executa obrint-lo amb el navegador).
   Obtenir `htdocs/private/logs/uc004-fiscal-pdf-preview-last.json`
   i `htdocs/private/previews/uc004/preview-A2026-002922-*.pdf`.
4. Verificar QR escanejable, FACTURA/rectificativa, número i dates,
   absència de corba, cap text tallat i cos de la factura intacte.
   Aquesta previsualització no emet una factura, no escriu READY
   ni acredita que el worker de documents automàtic estigui funcionant.
5. Si hi ha cap regressió, restaurar el PHP de la còpia local.

## Proves i límits d'evidència
- Suites no-DB de maquetació actualitzades, amb checks del fons pla i
  geometria per QR de 30, 35 i 40 mm, amb fins a tres dates.
- Comparació de les dues revisions: només canvia `header()`;
  tot el codi anterior i posterior roman idèntic.
- Pendent a Comvive: execució PHP/tFPDF real i aprovació visual.
  Una PR integrada no equival a PDF real validat.
