# C51 — lliurament complet de materials i correccions d'execució

**Data:** 06/11/2026. **PR:** #1410. **Abast:** correcció del transport i del procediment; cap canvi de runtime, SQL, regles fiscals o ledger.

El lliurament privat únic reuneix el ZIP C51 immutable, els sis originals del tall, l'acord posterior aprovat, la guia derivada completa i el suplement canònic del propietari INTRA. Els enllaços locals facilitats al xat no permetien descarregar els fitxers i aquell intent no és un lliurament efectiu. Amb autorització posterior expressa de la responsable, els materials s'han pujat a Drive privat i se n'han comprovat noms, mides, carpeta i permisos de propietari. No es publiquen dades personals, dumps, credencials ni enllaços privats al repositori.

## Problemes detectats i correccions

1. El ZIP de 55 MB contenia el runtime i la preparació, però no els sis originals necessaris per a tots els controls i el postflight. Ara el transport els inclou. No són dumps per restaurar directament a DEV.
2. El pla UPDATE congelat mantenia rutes del lloc de preparació. La guia derivada genera un pla local extern amb el productor existent `prepare_private_authoritative_updates.py`, sense modificar la càpsula segellada.
3. L'ordre genèrica de regenerar la preparació exigia un checkout propietari UC011 innecessari per a aquesta aplicació. Es reutilitza la càpsula qualificada i es verifica amb el mode existent `verify-package`; es conserven les dependències de regeneració a la guia històrica.
4. El verificador fiscal offline rebutja extensions PDO/mysqli. La guia distingeix el prefix PHP offline del PHP operatiu; comprova els requisits i no pressuposa que `php -n` sigui suficient. La configuració del nou entorn continua pendent de comprovació.
5. El panell descrit per la responsable només selecciona un fitxer PHP i no mostra stdout. El paquet CLI no s'ha de descriure com a executable directament amb aquest selector. La responsable ha indicat que executarà aquest pas en un altre entorn. L'adaptador de panell no forma part del runtime qualificat ni d'aquest lliurament.

## Identitat del transport

- Runtime qualificat: `1ab5b6493a00a7bcecf24f4ee03998f1e399c534`.
- Aprovació general posterior al build: `1525a17e6c74f9d0d25be0b10bd12be7bb22335d`.
- ZIP intern immutable: `runtime-c51.zip`, 55.019.398 bytes, SHA-256 `76ecf74acb8bfee812ec9eea6135d30aeeac8c91bd34850776f0c465d21b3cde`.
- Transport complet: `Migracio-completa-C51-2026-11-06.zip`, 267.925.659 bytes, SHA-256 `0cd964755b69d5ffda930cd491f47d795cfa6cb1f0dce477eb0d0c36ba19f41e`.
- Guia privada derivada `GUIA-EXECUCIO-C51.md`: 98.525 bytes, SHA-256 `0813550b6e82f4c5a0c9b55a82278d048e606509a1300476ca9e61f262f92e6d`.
- El transport conté 27 fitxers a la capa exterior, inclòs l'arxiu intern; tots els bytes, mides, CRC i SHA-256 s'han verificat en lectura completa per streaming. El manifest intern evita cicles d'autohash. Els fitxers de dades tenen mode 0600.

La guia executable conserva les tretze fases de la [guia C51 congelada](GUIA-MIGRACIO-4BD-C51-APLICACIO-2026-11-06.md). És una guia externa al runtime: no s'editen els fitxers pinats per actualitzar l'estat d'aprovació o les rutes locals.

## Comprovacions executades ara

- Verificació de la càpsula amb l'eina existent: sortida 0; 861 fitxers, 292.060.709 bytes, sense llegir originals ni invocar el checkout UC011 i sense SQL.
- Generació del pla local amb cinc rutes noves: sortida 0, 75,689 segons, pic de memòria aproximat d'1,05 GiB.
- Comparació semàntica completa: 976 registres de 18 taules i 2.790 camps actualitzables. IDs, claus, ordre i valors abans/després idèntics; només canvia `source_paths`. Hashes i permisos dels originals preservats. No s'ha repetit una reconstrucció redundant del loader ni s'afirma una nova migració integral.
- Guia derivada: 32 blocs Bash amb `bash -n`, 15 heredocs Python amb AST i snippet PHP principal amb lint, tots amb sortida 0. Un PHP amb PDO estàtic s'ha rebutjat correctament per al pas offline; no s'ha presentat com a compatible.
- Les proves natives i de portabilitat C50/C51 anteriors conserven els contextos i els límits documentats al [dossier C51](../05-proves-i-evidencies/MIGRACIO-C51-APLICACIO-I-REPRODUCCIO-2026-11-06.md). Aquest transport no les reetiqueta ni les amplia.

## Contrast amb main i propietaris

S'han llegit completament els quatre directoris de migracions de main al commit `6d933351c8745f2979aef08ae95202b06d59f3d2`: 180 fitxers; 172 blobs coincideixen amb fonts incloses a C51. Dels vuit restants, un és obsolet i només conté comentaris, quatre tenen estructures representades al baseline INTRA, dos corresponen al gestor d'accessos i un és una normalització manual de fotografies posterior al desplegament. Aquest contrast no acredita tots els consumidors de main.

El suplement privat conserva literalment els dos SQL, la decisió aprovada i el diagnòstic SELECT-only del gestor d'accessos. Inclou provisionament de permisos; té propietari INTRA i aplicació separada. No s'aplica automàticament com a història, no manipula el ledger SIF i no activa serveis. Es conserva la coordinació amb el snapshot/backfill RBAC. No s'ha duplicat UC011 ni UC090.

## Aplicació i límits

Continuen sent passos d'aplicació: credencials i UUID reals, backups actuals, preflight de cada destí, revisió dels plans, permís físic SIF específic, coexistència històrica finita i comprovacions finals. L'acord general dels cinc triggers i dos CHECK ja està aprovat i no es torna a demanar.

Els destins poden contenir canvis parcials. Els guards de claus i continguts i els dry-runs continuen sent obligatoris; un tercer estat divergent es revisa. Els errors de phpMyAdmin no substitueixen el preflight/postflight.

Es mantenen les exclusions i proteccions: 121 SL només a GESTIO, sis vincles WEB individuals diferits, rols INTRA 10/11/12/72 en quarantena i divergències fiscals històriques protegides. Els recomptes adjunts són del tall aportat, no una lectura de les BD d'avui.

**Estat:** transport complet i comprovacions offline específiques documentades. `real_target_verified=false`, `all_target_data_migrated=false`, `ready_for_cutover=false`. Cap SQL real, activació, desplegament o merge executats.

## Transport privat final verificat

El connector de fitxers rebutja més de 104.857.600 bytes per fitxer abans d'invocar Drive. El ZIP de 267.925.659 bytes es lliura en tres parts (100.663.296 + 100.663.296 + 66.599.067 bytes), juntament amb el manifest, el reconstruïdor existent i les instruccions: sis fitxers en una carpeta privada dedicada. No s'ha publicat cap dump ni enllaç privat al repositori.

S'ha reutilitzat `reassemble_4bd_transport.py` sense canviar el codi, passant explícitament el SHA-256 del nou manifest `761a09983a52e3cd43bfc34b635e3ca2d53f182551fff53dbb5d8214fe0f9df9`. Prova real de reconstrucció: sortida 0; rehash independent dels 267.925.659 bytes amb el SHA-256 original `0cd964755b69d5ffda930cd491f47d795cfa6cb1f0dce477eb0d0c36ba19f41e`. Només s'ha retirat la còpia temporal de prova; el ZIP original i les parts es conserven.

La pujada dels sis fitxers i les seves metadades s'han verificat amb el connector. El connector no exposa SHA-256 remot: no s'afirma una comparació de hash remot. La reconstrucció comprovarà les parts descarregades. Això no executa SQL ni acredita el nou entorn o les BD reals.
