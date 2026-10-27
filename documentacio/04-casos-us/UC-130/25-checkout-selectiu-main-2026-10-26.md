# UC130 — Checkout selectiu preparat sobre main

26/10/2026. Base `main@0c7449ca7bbe28617bc52069cd2c8d7279f95809`, que ja incorpora la Intranet de #1315. Font del consumidor revisat: #1319 `6754dd011a5c4377037b9143e09cdeddebd4e9ba`; es reaplica només el seu delta UC130 respecte de #1099. [Decisió -11](../../../00-control/01-governanca/DEC-UC130-CHECKOUT-SELECTIU-MAIN-2026-10-26-11.md). La petició de tenir també preparat el checkout completa el mateix apartat; no és una integració de tot el front GRUP/PACK ni una activació al hosting.

## Recorregut preparat

«Preparar pagament» comprova la versió comercial, el subconjunt de matrícules, imports i consentiment fiscal immutable, i deriva al creador CURS existent. El consumidor conserva requestId, saldo/fraccions i ordre originals. Un pacte75,01€ amb WEB80 crea/reutilitza el cobrament canònic de75,01€ sense reescriure A_PAGAR ni IDPAG. El launch produeix capacitat curta i formulari PAY/SDK Redsys. Cap intent, formulari o retorn del navegador equival per si sol a cobrament confirmat.

La Intranet i el consumidor ara es preparen dins **el mateix arbre de fonts de main**. Ja no cal fusionar #1099 ni #1319 per disposar del checkout CURS UC130 seleccionat. Aquelles branques continuen com a procedència i com a fronts propietaris dels seus altres treballs, sense importar-ne en bloc les funcionalitats pendents.

## Selecció i preservació de main

- Set fonts econòmiques CURS/confirmació/saldo/status/worker/projecció i MigrationRunner ja coincidien entre main i la base #1099; els deltes UC130 s’hi han aplicat directament.
- `RedsysGroupInvoiceService` i els contractes de retorn/status/producer GRUP es conserven byte a byte de main. En el creador d’intents GRUP només s’afegeix el wrapper d’ownership UC130: retirar-lo reprodueix la classe original sencera. No es porten els sis components UUID GRUP de #1099, el seu testUUID ni el seu parser privat/test30 específic, perquè no corresponen al contracte de main.
- Es mantenen guardes documentals i monetàries de main; les línies gratuïtes, descomptes especialitzats, reversions i famílies alienes conserven el seu owner o revisió. No s’amplia la política fiscal per aquest port.
- Les set classes UC130, ruta PAY, SQL candidat de consentiment i reparació de bootstrap provenen del consumidor ja revisat. Els límits d’espera SQL/MDL es mantenen en els tres PDO:8s per adquisició, configurables1–30, no com a termini total distribuït. Setup i restauració tracten també exec(false), sense substituir resultats coneguts.
- Els formularis de llista d’espera UC115 es mantenen ajornats amb avís sense captació/AJAX. Es conserva contacte NoRec/news. La correcció d’un assert de versió dels tests frontend segueix els tres bundles UC107 que main ja servia amb pay-5; no es canvia el seu codi productiu per satisfer el test.

## Dependències i paquets

El manifest conserva **totes** les entrades prèvies de main. S’hi afegeixen10paths directes UC130/bootstrap i es declara també el `Uc130ReceiptFence` ja existent a main per completar la composició privada canònica. El gate real d’inventari detecta18fonts runtime de main no declarades; es declaren amb blob/SHA verificat de main, sense promocionar cap comportament de #1099. WEB128 entrades es manté i dues helpers PACK completen WEB-runtime676→678.

El builder no elimina absències ni relaxa el gate. Repeteix una còpia només de manera idempotent quan font/destí són exactament iguals, rebutjant col·lisions diferents; els imports fiscals fixos s’expressen literalment amb el mateix class_exists/require_once. Els retorns PACK i tokens/retorns GRUP segueixen al runtime privat PAY. La declaració WEB prèvia del helper pur de font GRUP es conserva, sense exposar una sessió nova.

**Builder estricte sobre aquest port: PASS**,2.685còpies/font SHA coincidents, SIF913PHP, WEB600PHP i1.151includes de389fonts, cap absència ni include dinàmic pendent. Revisió independent:2.685destins únics contrastats amb fonts actuals. `readyToActivate=false`; SQL candidat exclòs del runtime.

El paquet de revisió Intranet inclou ara també la candidata de consentiment SIF i aquesta traça. Ordre de revisió: quatre candidates INTRA, consentiment SIF05 i protocol mutex/triggers SIF06. És una disposició de revisió, no un instal·lador ni una ordre d’execució; no s’ha aplicat SQL al hosting.

## Proves sobre el port actual

- Consumidor/worker canònic15casos PASS; fraccions5, consentiment41 i guard legacy24 PASS en MySQL sintètic. S’ha repetit sobre l’arbre actual, no atribuït del companion anterior.
- Límits d’espera185PASS: blockers reals, admissió ocupada, tres PDO, setup/restauració parcial i resultats coneguts preservats.
- Runner complet132comprovacions/109SQL+seeds PASS, sense exclusions ni canvi d’hash històric de l’outbox.
- Launch SDK20, projecció fiscal18 i rutes/selectors25PASS. Renderers PHP reals6casos/24checks, frontend106recuperacions/18peticionscontacte/4fragments/18cridesllistabloquejades i domini PASS.
- Les fonts i fixtures Intranet són byteiguals a la base main que va passar43comprovacions navegador/PHP/MySQL. Aquest resultat és històric contrastat i no s’ha comptat com una nova execució. L’HTTP PAY actual passa **41 comprovacions HTTPS/navegador locals**, amb PHP/MySQL/SDK reals, cookies Secure, CSRF i303; el proxy només tradueix localhost als headers DEV. **El bridge independent passa58comprovacions per cadascuna de dues variants**, completa/fraccionada, usant aquest mateix candidat com a Intranet i owner. Zero operacions de banc/correu i42hashes de fonts estables abans/després.

[Resultats i procedència del nou arbre](../../05-proves-i-evidencies/UC-130/2026-10-26-selective-checkout-main-results.json). Les fixtures i dades són sintètiques, amb PHP8.4/MySQL8.4 i navegador local. Cap HTTP de hosting, SMTP, AEAT o cobrament bancari real. Els fitxers de main no alterats i els seus hashes queden a l’auditoria de selecció.

## Estat i límits

Codi preparat, provat localment i revisat independentment; publicació/integració es registra a la PR selectiva normal contra main. Aquesta preparació dona continuïtat a la petició de fusionar l’apartat i a l’aclariment que el checkout també en forma part, mantenint-lo inactiu. No s’ha fusionat #1099 ni #1319. Es manté la petició expressa de deixar DEV per després i els criteris d’integració de codi inactiu de -10/-11, amb GitHub normal i SHA esperat; la CI remota no es dona per superada per proves locals.

No hi ha configuració privada efectiva ni flags modificats. L’acceptació real de càrrega/permisos del protocol -05, la fiscalitat postcobrament i les17proves UC107 ajornades conserven els seus estats. No es declara suport global de tots els circuits fiscals ni una garantia acadèmica de places. **Sense desplegament, DDL/grants operatius, FTP, banc, correu o AEAT.**

## Continuació documental UC087 · 27/10/2026

El [dossier UC087/41](../UC-087/41-document-academic-uc130-2026-10-27.md) completa a la branca de continuació el transport de tipus i país emissor al snapshot i la comparació dels tres valors en reintents. No duplica aquest checkout ni canvia consentiment, imports o guards REVIEW. Fonts/models PASS; proves natives preparades, no executades en aquest encàrrec. Estat d’integració separat de #1307 i del port UC130 original.
