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


## Ajust de llegibilitat i alineació (11/11/2026)
- El grup FACTURA, número i dates baixa fins a **4,5 mm** amb `headerVerticalOffset()`, sense moure la línia blava, el QR ni el logotip.
- El desplaçament s'adapta a les dates reals i el QR: amb 30 mm i tres dates queda en 0,4 mm, amb una o dues dates és 4,5 mm. Amb QR 35/40 mm i tres dates també baixa 4,5 mm.
- EMISSOR/DESTINATARI: títols **9,3 pt** (abans 8,5), nom principal **10,1 pt** (abans 9,2), NIF i adreça **9,0 pt** (abans 8,5). Interlineat 5,6 mm i caixa mínima 44 mm; alçada més gran automàticament si es parteix un nom o una línia postal.
- Les dades fiscals congelades es mostren sense modificar; si el nom d'emissor antic requereix revisió, es fa en un flux separat, no canviant silenciosament el PDF.
- Només canvien les funcions de maquetació `header()`, `headerVerticalOffset()`, `cardHeight()` i `card()`. No canvien el QR, imports, descomptes, totals, peu, AEAT, SMTP, Redsys, workers o custòdia.
- Proves sense BD: combinacions 30/35/40 mm × 1/2/3 dates. Desplegar el PHP per FTP amb backup i validar el PDF tFPDF real a Comvive.


## Ajusts de llegibilitat i peu final (12/11/2026)
- El QR i la targeta es desplacen cap al marge superior: `frameY=4,8 mm`,
  `qrY=11,5 mm`, títol `y=5,3 mm`; queda 2 mm entre etiqueta i bitmap QR.
  S'estalvia espai vertical de capçalera sense canviar la mida de 30–40 mm,
  la matriu fiscal, el nivell de correcció o la URL AEAT.
- Nou divisor: `max(qrSize + 21,5 mm, 54,1 mm)`; QR 30, 35 i 40 mm
  produeixen capçaleres de 54,1, 56,5 i 61,5 mm. El marge mínim conserva
  les tres possibles dates fiscals congelades, i el desplaçament vertical
  de FACTURA s'adapta a l'espai, sense generar cap data artificial.
- EMISSOR/DESTINATARI: títols 9,6 pt, noms 10,6 pt, dades 9,5 pt;
  nom situat a y+13 mm en lloc de y+15 mm; caixa mínima 42 mm i creixement
  calculat per a dades multilineals, amb espai inferior >=5 mm.
- Lletra general més gran: seccions 11,4 pt, capçalera de taula 9,3 pt,
  conceptes/imports 9,7 pt i interlineat 5,3 mm. S'han conservat el
  padding lateral de conceptes de 5 mm, el superior de 4 mm i la seva
  alçada mínima de 15 mm.
- Resum: base i IVA 9,4 pt; TOTAL FACTURA 12 pt en negreta blava,
  amb reducció de mida **només si el valor excedeix el seu requadre**.
  Es conserva el fons clar, la ratlla fina i l'absència d'un ressalt blau.
- Nota d'exempció E1: títol 9,7 pt, text 9 pt i alçada automàtica segons
  els salts de línia.
- Peu minimalista escollit: `Associació PrisMa — Formació psicopedagògica`
  a l'esquerra; `www.prisma.cat | Pàg. N de M` a la dreta en una sola
  línia. El total M és real: `AliasNbPages()` és compatible amb el
  tFPDF Unicode inclòs; no s'imprimeix per duplicat l'adreça fiscal.
  **No es modifica l'emissor congelat al registre fiscal**, visible
  a la targeta EMISSOR del cos del PDF.
- Proposta de colors posposada: QR `#7B8FB6` i llegendes `#8C9BB3`.
  Contrast teòric sobre blanc de 3,26:1 i 2,82:1, respectivament. El
  QR conserva l'original `#22488C` (8,85:1) i les llegendes
  originals fins a una prova real d'impressió/escaneig.
- Aquesta PR només canvia `PrismaBrandedTfpdfInvoiceLayout.php`,
  proves i documentació. No canvia workers, cobraments, mails, AEAT,
  dades, documents READY ni esquema.
- PAY-DEV: fer backup i actualitzar el PHP per FTP.
  Generar una previsualització amb l'script CLI de la factura fiscal
  congelada A2026/002922. Revisar visualment **la versió real de tFPDF**.
  Les comprovacions estàtiques no substitueixen una prova de renderitzat.


## Ajust addicional del 12/11/2026 — proporcions, colors i IVA
- Marca de PrisMa: el logo transparent es dibuixa a x=15,5 mm en lloc de x=18,5 mm, mantenint l'amplada màxima de 52 mm i el PNG original.
- Capçalera amb QR: marc y=5,8 mm; etiqueta `QR TRIBUTARI` a y=7,6 mm, altura 4,2 mm; codi a y=13,6 mm. Queden **1,8 mm** entre marc i etiqueta, **1,8 mm** entre etiqueta i QR, i **1,8 mm** sota la llegenda final. La llegenda sota el QR comença 0,4 mm després de la matriu; es manté l'espai de silenci blanc original.
- El divisor de capçalera es calcula `max(qrSize + 24,0, 54,5)`. Proves de QR 30/35/40 mm i fins a tres dates, conservant almenys 4 mm fins al divisor. No es retallen camps ni es redueix la matriu fiscal.
- QR per a factura digital: modules `#7B8FB6` i llegendes `QR TRIBUTARI` / `VERI*FACTU` `#8C9BB3` (mides 8,0/8,1 pt). `PrismaFiscalBlueQrPng::fromGrayscale()` conserva el blau fosc antic per a consumidors genèrics i ofereix un opt-in a `DIGITAL_INVOICE_RGB` només en factures PrisMa. No es modifica l'URL, el patró ni la zona blanca.
- Comprovació digital prèvia sobre el QR extret de la factura de prova: dos lectors han descodificat el color suau a 130 píxels; a 120 píxels, un lector ho ha aconseguit i l'altre ha fallat. No es tracta d'una garantia universal i queda pendent validar la renderització tFPDF final.
- Pastilla `FACTURA`: text verticalment centrat amb marge teòric de 1,9 mm a cada banda; lletra F1 13,8 pt i títols especials 10,6 pt amb ajust automàtic. Número 19,2 pt i dates 10,8 pt, mantenint les comprovacions anti-desbordament.
- Targetes fiscal emissor/destinatari: el canal horitzontal disminueix de 6 a 4 mm, targetes de 89 mm cadascuna (x=14 i 107), títols 10 pt, noms 11 pt, adreces/NIF 10 pt. Dades a y+12 mm (abans 13 mm), interlineat 5,9 mm i alçada calculada amb els mateixos amplades interiors de 79 mm.
- Peu escollit: `Associació PrisMa` va seguit immediatament per `— Formació psicopedagògica` amb només 1,2 mm de marge després de l'amplada real calculada de l'etiqueta. No es modifica la paginació ni el text de la dreta.
- La fila impresa **IVA** substitueix el text visible anterior `Quota IVA`. En cas d'exempció conserva `IVA (exempt E1)` o l'exempció congelada. La lectura del `Quota IVA:` fiscal congelat i els imports es mantenen sense modificacions.
- Desplegament a PAY-DEV: fer backup i pujar **dos** fitxers de `sif/src/Service/`: `PrismaBrandedTfpdfInvoiceLayout.php` i `PrismaFiscalBlueQrPng.php`. No tocar canvas, fonts, logotip, workers ni base de dades.
- Regressió: prova estàtica de proporcions i prova de paritat de mòduls de QR en els colors antic i nou; execució PHP/tFPDF i revisió visual a Comvive pendents.


## Retoc final del peu (12/11/2026): línia contínua sense separació artificial
- La vista real encara mostrava un buit excessiu entre «Associació PrisMa» i «— Formació psicopedagògica» malgrat l'amplada de cel·la calculada. El motiu és l'espai intern `cMargin` propi de `tFPDF::Cell()`, que no representa una separació directa entre glifs.
- La capçalera del peu conserva la línia de separació i el lloc, però es dibuixen **dos trams de `Text()`** sobre la mateixa línia base `y=286,5 mm`. El primer és en negreta (Roboto 8,6 pt), i el segon regular (Roboto 8,3 pt), respectant els colors originals.
- El segon tram comença exactament a `x=14 mm + GetStringWidth('Associació PrisMa') + 0,8 mm` sense el padding que afegeixen les cel·les. Hi ha un límit de seguretat a x=131 mm per evitar envair la columna dreta.
- Cap canvi a l'IVA, les fonts instal·lades, el QR fiscal, el peu dret i la paginació, ni a l'emissió, l'AEAT, Redsys, SMTP, workers o custòdia. Només cal actualitzar per FTP `htdocs/src/Service/PrismaBrandedTfpdfInvoiceLayout.php`, guardant-ne còpia prèvia.
- Pendent de validar el resultat gràfic del PDF real a PAY-DEV; els tests de codi verifiquen que el posicionament no torna a `Cell()`.


## Alineació addicional del logotip (12/11/2026)

- Després de la PR #1716, el logotip original s'alinea a x=14,0 mm (abans 15,5 mm), el mateix marge esquerre que les targetes EMISSOR i DESTINATARI.
- Es manté intacte el fitxer PNG privat, les proporcions, la mida màxima de 52 mm, la coordenada vertical, la capçalera, el QR, les fonts i les dades fiscals congelades.
- L'únic canvi de producció és una coordenada a `PrismaBrandedTfpdfInvoiceLayout.php`; cap canvi d'emissió, custòdia, AEAT, treballadors ni emails.
- Per PAY-DEV, fer una còpia de seguretat i substituir només `htdocs/src/Service/PrismaBrandedTfpdfInvoiceLayout.php` per FTP, i comprovar la nova previsualització real.
