# UC-011 · Dossier 47 — integració selectiva del read-model econòmic a C26

**Data:** 30/10/2026. **Estat:** codi preparat a PR DRAFT #1440; 27 proves PHP sintètiques executades en dues classes originals; **migració i desplegament NO-GO**.

## Arquitectura de les PR sense duplicació d'autoritat

- **#1410** és l'únic propietari del DDL, `MigrationRunner`, ledger, migracions generals i preparació C26 dels cinc CSV.
- **#1432**, basada en #1410, és la integració del preflight estricte de les identitats fiscals UC-011.
- **#1440**, basada en #1432, incorpora el motor de consulta econòmica privat en estat DRAFT, amb 20 fitxers de diff respecte al seu pare.
- **#870** segueix sent la font funcional propietària del codi d'històric econòmic, rectificatives i decisions; els fitxers importats a #1440 són **els seus blobs Git immutables**, sense una segona implementació.

**No fusionar #1440 directament a main, ni adoptar tot #870 per força.** Cal resoldre el stack des dels propietaris i amb proves per capa.

## Completitud de dependències

El contracte C26 `UC011-HISTORY-EXPORTS-V1` fixa nou fitxers propietaris de la reconstrucció; es mantenen **9/9 SHA exactes** amb #870, però el conjunt no tancava totes les referències de runtime. `HistoricalStudentPrivateBatchPairPublisher` invoca `HistoricalStudentPrivateAtomicPublisher::publish()`, que **no constava als nou pins**. La PR #1440 incorpora aquesta classe, SHA `e54f0f20f60943f54a7be8461fae0f904aefffa3`, sense alterar el contracte C26.

La revisió de les quatre classes bàsiques i el runner CLI no ha identificat més classes `HistoricalStudent*` pendents de promoció. La PR #1440 inclou cinc PHP funcionals, dos diagnòstics SQL SELECT-only, la decisió/dossier original, nou runners owner i una prova nova sobre identitat, més la guia de composició. Cap factura ni `payment_transaction` nou és creat per aquesta vista.

## Proves noves efectivament executades

S'han reconstruït **byte a byte** des de GitHub dos dels fitxers integrats i s'han validat els seus hash Git al runtime PHP 8.4.24:

- `HistoricalStudentHistorySourcePreflight.php` SHA `9e4a0b9cd2cb136bdca6784432dc10acf4565112`: **16/16 PASS**, amb referències òrfenes, ID duplicat, ordre de grups, DNI no ASCII i tabuladors, identificadors curts i font buida.
- `HistoricalStudentPrivateAtomicPublisher.php` SHA `e54f0f20f60943f54a7be8461fae0f904aefffa3`: **11/11 PASS**, amb publicació en `0600`, preservació de bytes, prohibició de sobreescriptura, ruta simbòlica preexistent, destí absent, neteja de temporals i fitxer de més d'1 MiB.

**27/27 PASS** amb dades sintètiques i un directori temporal privat de prova. La nova suite de 16 casos d'identitat es troba a #1440 amb SHA idèntic al test local `e4b8b41fea4f0ce08c90c01870b3837d94fbe6b2`. L'execució de l'atomic publisher és una prova local complementària, no una execució dels nou runners importats. Els 207/207 PASS anteriors de #1432 cobreixen el preflight fiscal/recuperació i no s'han sumat als 27 com si fossin una mateixa suite.

**Evidència:** [Rebut sanititzat de PR #1440](https://github.com/orgmeriemprismacat-del/verifactu/blob/integration/uc011-student-readmodel-c26-20261030/documentacio/05-proves-i-evidencies/UC-011/2026-10-30-readmodel-c26-selective-27-php.json). El ZIP lliurat en conversa conté logs i tests i no dades d'alumnes.

## Dependències i bloquejos

Queda pendent executar sobre un checkout complet els **nou runners read-model de #1440**, el reconstructor econòmic, la publicació conjunta de lots/replay i els preflights de fonts. Mantenir el HMAC secret només al runtime autoritzat i les sortides fora del DocumentRoot. El productor C26 és preparació de fonts, no permís de reconstrucció ni importació fiscal.

Segueixen en revisió material les 81 identitats no qualificades del lector (diferents de les 81 factures A no-SL), les 293 R rectificatives, 49 pagaments no atribuïts amb prova externa, cinc dates i originals immutables; 121 A-SL excloses. Proves MySQL 8 en laboratori, reconciliació i destí actual no certificats.

**Zero DDL/DML real, cap factura/CHARGE nou, cap ledger, AEAT, FTP o deploy; cap PR fusionada a main.**
