# SIF de main ja pujat a PAY-DEV — conciliació abans de WEB/INTRA

**Data:** 30/10/2026. **Estat:** notificació de l'operadora: «he penjat ja el sif del main». **Acreditació de servidor:** PENDENT. **Abast:** codi SIF a PAY-DEV; no és un informe de funcionalitat o de migracions aplicades.

## Efecte immediat sobre la PR #1426

- **No tornar a pujar tot `sif/` ni fer sync destructiu.** La candidata de tres ZIP és una eina de comparació/preparació, no un permís per sobreescriure la instal·lació existent.
- La UC-090 és a `main`; la nova candidata #1426 l'inclou també als manifestos. La seva presència física **no significa** que les taules/columnes, permisos, flags, factures o operacions de la UC estiguin preparats.
- El `main` consultat és `25d45eeb2ac412a3871e9df3c0c547c65ac31360`. No es pot assumir que aquesta sigui la versió exacta enviada al hosting: cal comparar fitxers abans de substituir res.
- La comparació GitHub de #1426 amb aquest `main` identifica **una sola font del SIF directament executable modificada** entre `sif/public/`, `sif/src/` i `sif/vendor/`: `sif/public/pay-web.php`. La resta de diferències SIF d'aquesta PR són principalment empaquetadors, proves o inventaris; no requereixen instal·lació al hosting només per existir.

## Diferència de seguretat a revisar — callbacks V1

La candidata #1426 introdueix a `sif/public/pay-web.php` un **bloqueig PAY-DEV 503** abans de resoldre les fonts privades de les rutes antigues `realitzaPagamentAutomatic.php` (CURS) i `realitzaPagamentRegalAutomatic.php` (REGAL). El `main` consultat no incorpora aquesta comprovació específica.

**No s'ha demostrat que aquests callbacks estiguin accessibles al hosting.** Depèn del router, de la configuració `SIF_PAY_WEB_ROOT` i de les fonts WEB privades realment presents. La diferència, però, **s'ha de revisar abans d'activar pagaments o exposar el checkout privat**. No fer proves de callback POST amb dades bancàries ni simular cobraments.

La correcció publicada a #1426 és candidata per a **delta d'un únic fitxer**, però s'ha de revisar el byte remot actual, prendre'n còpia de seguretat i confirmar el DocumentRoot real abans de copiar-la. No aplicar-la cegament si el fitxer remot ja conté una altra protecció o modificacions posteriors.

## Comprovacions sense PHP/Python/SSH al PC o al hosting

1. Al panell Comvive/FileZilla, verificar que el DocumentRoot de PAY-DEV correspon a `htdocs/public/` i que `src/`, `config/`, `database/`, `vendor/` i `private/` són germanes de `public/`, no accessibles per HTTP. Preservar `private/config/runtime-secrets.ini`, certificats i custòdia.
2. Verificar que el procés PHP de PAY-DEV té `SIF_ENV=development`, que la connexió autoritzada apunta a `sif_dev` i que cap flag de Redsys/AEAT/UC-090 està activat prematurament. **No compartir secrets ni contrasenyes al xat.**
3. Contrastar la llista de fitxers realment pujats amb el `main` que l'operadora va seleccionar, sense assumir que el commit de l'últim `main` sigui el mateix. Si cal comparar hashes locals al Windows, `Get-FileHash -Algorithm SHA256` ja ve amb PowerShell: no requereix instal·lar PHP/Python.
4. Fer només comprovacions HTTP de **lectura o denegació**, com el bloqueig de recursos interns `/src/`, `/config/` i `/database/`; qualsevol fitxer privat accessible és bloqueig immediat. Una resposta 404/403 o 405 no acredita per si sola la BD, les claus ni la capacitat de facturar.
5. No aplicar SQL per via del paquet de codi. Qualsevol DDL de SIF/UC-090 segueix el pla propietari de #1410 amb ledger i postflight; els casos UC-011 conserven l'autoritat pròpia.
6. Per a la primera prova integral, conciliar **WEB-DEV i Intranet** amb el SIF real ja pujat, fer desplegament controlat amb flags OFF, i activar només les proves sintètiques autoritzades quan hagi passat el preflight de cada servei.

## Criteris de continuació

**Codi de SIF informat com a pujat:** SÍ, segons l'operadora. **Commit remot, estructura real, permisos, BD, secret i HTTP comprovats:** NO. **SIF funcionant i capacitat de cobraments/factures provada:** NO. **Repujada de tot el SIF necessària:** NO acreditada. **FTP/SQL/activació autoritzada per aquest document:** NO.

Aquest document no transforma una pujada de fitxers en un desplegament verificat. Quan existeixi evidència de la instal·lació, el següent pas és un **delta mínim contrastat**, no una segona migració del SIF complet.


## Revisió després del merge #1430 a main (30/10)

El `main` actualitzat és `f5a6c36573026dafb2991957c5b0c7aef90c75f9`. La PR #1430 afegeix el contracte canònic d'Intranet compartida `intranet-pre.prisma.cat/intranet-dev/` i modifica **dues fonts SIF operatives**:
- `sif/config/sif.php`: configura l'URL base de retorn cap a l'Intranet correcta.
- `sif/src/Http/IncidentIntranetUrl.php`: valida host, scheme i subpath d'entorn exactes.

En paral·lel, #1426 continua proposant el bloqueig DEV de callbacks V1 a `sif/public/pay-web.php`. Com que l'operadora ha pujat un `main` de SHA no acreditat, aquests **tres fitxers són candidats de comparació**, no una ordre de transferència. Abans de desplegar res: identificar el SHA/bytes del SIF real a PAY-DEV i comparar amb `main` actual, mantenir `SIF_ENV=development`, `sif_dev`, HMAC i flags controlats. Cap migració es dedueix d'aquest canvi de rutes.

El pagament no s'activa fins que el SIF real i els consumidors WEB/Intranet utilitzin els contractes correctes, i s'hagin verificat sessions/cookies separades a `/intranet-dev/` i `/intranet-pre/`. Documentació/inspecció de codi no són validació al hosting.


## Nova topologia de dominis 30/10 — reparació amb delta, no repujada integral

La responsable comunica que ha **separat** DEV `intranet-dev.prisma.cat/` de PRE `intranet-pre.prisma.cat/`. La decisió antiga del host únic queda superada. El SIF de `main` que ja es va pujar a PAY-DEV podria contenir el resolutor de retorn antic amb `/intranet-dev/`; no se n'ha comprovat el SHA remot. La PR específica [#1431](https://github.com/orgmeriemprismacat-del/verifactu/pull/1431) actualitza `sif/config/sif.php` i `sif/src/Http/IncidentIntranetUrl.php` per validar host + arrel URL. La PR #1426 té, a més, un delta possible `sif/public/pay-web.php` de bloqueig V1 DEV.

**Frontera:** no copiar ni alterar tot `sif/`. Comparar els **tres** fitxers candidats amb els bytes del hosting i amb els commits aprovats, revisar `SIF_INTRANET_BASE_URL` del privat (si té el valor antic, el validador el rebutjarà), fer backup, confirmar DocumentRoot i aplicar només el delta tècnic quan hi hagi autorització. Aquesta acta no modifica cap secret ni acredita que PAY/HTTP ja funcionin.
