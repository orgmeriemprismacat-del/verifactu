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

**Aclariment del diagnòstic DEV (28/12/2026):** 13 de 15 selectors del cron
tenen abast fiscal i monetari complet però cap PAYER ni payment_link; 2 no
passen la verificació del CHARGE. El TPV directe de CURS no implica cap
invitació de pagament. FAC-044 individual DEV pot identificar l'operació a
partir de l'intent congelat, el CHARGE Redsys únic i la cobertura nativa
CURS/CURS_PAYMENT, només quan les dues col·leccions comercials són buides.
No s'aplica a línies contradictòries/parcials, rebuts compartits o USOC.
Això delimita l'abast, no acredita el titular: no crea part comercial,
enllaç, moviment, certificat ni expedient. UC-090 ordinari conserva el
requisit anterior; la petició i prova independents segueixen obligatòries.

**Complement aprovat per Meriem el 28/12/2026 · emissió dels documents i
peticions autoritzades**, en mode transitori, cap flag i cap simulació.
Resultat real de preparació de 15/15 cobraments, 903 EUR, 12 matrícules;
cap acreditació després del cron consumidor. El problema era l'absència
del productor en les fonts propietàries. L'emissor separat per REQUEST i
OWNERSHIP llegeix aprovacions explícites i els bytes originals en custòdia
pròpia autoritzada, comprova SHA-256, vigència, el CHARGE i la cobertura
sota FLOW, i firma només el seu document amb la clau ja pinada. Les
peticions directes es preparen i reprodueixen amb els lectors i signador
existents (reducció UC090 nativa quan hi ha aprovació real). No s'aprova la
titularitat a partir del CHARGE, ni es dedueix la causa de la devolució del
saldo; no es substitueixen baixes UC006/CUR010. La càrrega de configuració
FAC044_SOURCE_ISSUER és només local a l'autoritat (no obre la whitelist
de PAY). Emissors exclosos del manifest PAY; diagnostics privats de cada
cron, dossiers i transport FTP. Alternativa descartada: fer servir el
perfil de matrícula com a prova o signar amb dues claus a PAY. Cap clau,
grant, DDL, flag ni moviment produït. Fonts i proves reals, provisionament,
permisos i execució física de DEV no verificats.
