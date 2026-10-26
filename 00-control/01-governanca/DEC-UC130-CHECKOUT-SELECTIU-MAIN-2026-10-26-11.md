# DEC-UC130-CHECKOUT-SELECTIU-MAIN-2026-10-26-11

26/10/2026. Continuació de l’encàrrec UC130: preparar el checkout necessari per a l’apartat, amb proves locals i integració de codi de desenvolupament inactiu. Cap política fiscal nova ni autorització d’activació o desplegament.

## Origen i abast interpretat

La responsable havia demanat «podem fusionar doncs la branca amb main?». Després de fusionar només la Intranet #1315 i d’explicar que el checkout #1319 continuava damunt de #1099, precisa «però aquest sí l’hauriem de tenir preparat toncs». El checkout és part del resultat demanat, no una ampliació a totes les funcionalitats GRUP/PACK de la branca propietària.

Es continua aquella petició preparant el delta econòmic UC130 **directament sobre main actual**, sense fusionar #1099 ni #1319. La integració eventual es limita al codi selectiu provat, inactiu, pel mecanisme normal de PR i amb SHA esperat; no és una autorització genèrica d’ometre proves o proteccions ni d’acceptar els pendents fiscals dels owners. L’autorització operativa de DEV continua explícitament ajornada.

## Criteri de selecció

1. Base `main@0c7449ca7bbe28617bc52069cd2c8d7279f95809`, que ja conté la Intranet de #1315. Font revisada de checkout: #1319 `6754dd011a5c4377037b9143e09cdeddebd4e9ba`, amb procedència #1318/#976 preservada. Reaplicar només els canvis necessaris del checkout UC130 respecte de la base propietària #1099 `701d17a22eb9cf5f3315e412dcbe052151b95132`.
2. Preservar el codi actual de main. Els set serveis CURS/confirmació/saldo/status/projecció ja tenen el mateix contingut previ a UC130 a main i #1099; no cal integrar tot aquell front per aplicar-hi el delta. Els interiors GRUP i els seus contractes de retorn de main es conserven; només s’hi afegeix el guard de propietat necessari per impedir cobrament UC130 pel preu legacy.
3. Consentiment, prova immutable, fraccions, replay de la petició original i enllaç/formulari PAY es mantenen en els serveis canònics. Cap UPDATE de preus WEB històrics, IDPAG, factura o CHARGE per la mera preparació comercial.
4. Tancar les dependències del paquet real conservant totes les entrades de main. Promocions individualitzades només quan una dependència sigui absent i necessària, amb blob/SHA/font i proves. Cap carpeta copiada en bloc, stub o gate relaxat.
5. Repetir el consumidor/worker, fraccions, consentiment, guard legacy, límits d’espera, formulari HTTP PAY, bridge amb Intranet i builder estricte sobre aquest port, sense reutilitzar com a PASS del nou arbre els resultats de #1319.
6. Mantenir UC130 desactivat i publicar la preparació com a codi de desenvolupament. Cap canvi efectiu de servidor, configuració privada, migracions, grants, flags, FTP, banc, SMTP o AEAT. La llista d’espera UC115 i les17proves UC107 ajornades conserven el seu abast.

## Diferència respecte de la decisió -10

La limitació de -10 de no fusionar #1099/#1319 continua vigent. **SUPERADA PARCIALMENT PER aquest aclariment** la interpretació que el checkout UC130 havia de quedar necessàriament fora de main fins a integrar tot #1099. Es prepara una PR selectiva que no incorpora aquella branca en bloc i preserva les seves funcionalitats pendents darrere dels guards existents.

La CI remota continua sense execució acreditada per la incidència235. L’eventual integració de desenvolupament es basa en l’evidència local exacta i els límits de -10, no en checks verds ficticis ni en una excepció general per altres integracions; qualsevol rebuig o protecció de GitHub es respecta.

## Traçabilitat i lliurament

La nova PR i el [dossier25](../../documentacio/04-casos-us/UC-130/25-checkout-selectiu-main-2026-10-26.md) registren fitxers seleccionats, preservació de main i resultats executats: consumidor15, fraccions5, consentiment41, guard24, esperes185, runner132/109SQL, HTTP PAY41 i bridge58per variant; builder estricte2.685còpies verificades. DOCUMENTAT, IMPLEMENTAT i PROVAT localment; VERIFICAT independentment en aquest abast. La integració de desenvolupament segueix el mecanisme normal amb SHA esperat; el SHA final s’ha de contrastar abans de declarar el codi a main. DESPLEGAT: no. El protocol -05, DEV i la fiscalitat postcobrament continuen amb les seves validacions pròpies pendents.
