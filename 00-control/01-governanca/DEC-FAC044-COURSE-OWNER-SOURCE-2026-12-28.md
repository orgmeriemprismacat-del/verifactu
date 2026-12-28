# FAC-044 · Font privada de titularitat i incorporació dels expedients (28/12/2026)

**Decisió:** connectar el productor privat DEV a les dues autoritats independents ja
configurables a FAC-044. L'autoritat de petició acredita el permís concret de
certificar (actor, acció, rebut i matrícula); la de titularitat acredita la prova
real del proveïdor o la comptabilitat autoritzada. La confirmació Redsys, l'OTP,
la matrícula, el DNI o la factura no certifiquen el titular. No inferir el motiu
de retorn d'un cobrament disponible.

El certificat es crea amb el mateix FLOW, abast fiscal complet, transacció
SIF, journal, immutabilitat i gate existents. Les signatures són de domini
separat; no s'interpreten signatures DIRECT/1 com una nova autorització.
Les certificacions vinculades a la nova font fallen tancades si la font
desapareix, canvia, revoca o caduca. L'autorització d'ISSUE dura com a màxim
15 minuts; la vida del certificat és la vida de la prova signada i journal·lada,
no una renovació implícita de l'operació. No es reemplaça una acreditació antiga
ni es converteix un expedient fictici. REVOKE no retorna diners ni allibera lots.

**Desplegament:** fitxers PAY i cron privats, sense programació ni canvis de
flags, esquemes, secrets o dades. Els expedients directes signats segueixen
el publicador FAC-044, els permisos HMAC/Apartats i rols, les concessions
vigents, els propietaris natius i les reserves. La titularitat no autoritza la
baixa ni el retorn. Els rebuts compartits/especialistes i bancaris no passen
pel productor individual Redsys CURS; mantenen els propietaris existents.

[Contracte privat i operació DEV](../../documentacio/07-operacio-i-desplegaments/FAC044-DEV-TITULARITAT-OPERATIVA-2026-12-28.md).
Estat: codi candidat; proves estàtiques, pendent d'acreditacions independents,
desplegament i proves reals a DEV.

**Seguiment operatiu:** el cron Comvive de preparació conserva un estat privat d’execució independent del resultat, també davant errors de bootstrap, configuració, custòdia o BD. No canvia cap decisió de negoci ni el resultat del productor; pendent comprovació al hosting.
