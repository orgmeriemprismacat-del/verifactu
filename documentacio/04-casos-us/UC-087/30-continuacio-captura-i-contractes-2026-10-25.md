# UC-087/30 · Continuació implementada i límits de la PR #1307

> **ESTAT POSTERIOR · DOSSIER 33:** [continuació de preus/capacitat/runtime](33-continuacio-preus-capacitat-i-runtime-2026-10-25.md) corregeix el bind double/desbordament tardà i omissions de manifest, entre altres defectes. Aquest dossier30 conserva el tall històric 1fe083ff…; els límits d’identitat UC106 i els propietaris fiscals no es declaren resolts.
**25/10/2026.** Baseline de la PR: fb2a293e789b2b2041f7ead283f67c95a5e62d89.
Main consultat de nou abans de publicar: 175bb506144a2b13223f310a83e5a79e8eb4536f.
Tall final de codi d'aquesta continuació: **1fe083ff87c59cec505f60251b1ff755a73b1eaf**.
Branca existent: docs/uc087-no-manual-document-review-20261024.
PR existent: [#1307](https://github.com/orgmeriemprismacat-del/verifactu/pull/1307).
Aquest dossier actualitza l'estat dels dossiers anteriors; conserva les fotografies històriques.

## Defectes corregits realment

| Problema comprovat | Canvi implementat |
| --- | --- |
| El navegador admetia qualsevol codi de dues lletres, inclosos XX/ZZ i pseudopaïsos AEAT | Les pantalles i els JS comparteixen la llista acadèmica del validador PHP; metadades absents fallen tancades |
| El catàleg fiscal ometia vuit territoris ISO vàlids com a emissors acadèmics | Suplement acadèmic AX/BL/EH/GF/GP/MF/MQ/SJ; llista efectiva ISO-3166-1 de 249 codis. Catàlegs AEAT/SIF intactes |
| Scripts nous amb URLs de caché antigues | Versions renovades a CURS/USOC/PACK/TALLER/GRUP i consulta Intranet |
| TALLER i GRUP actius no capturaven tipus/país | Cinc tipus i país emissor, validació de navegador i servidor, comprovació d'esquema, persistència amb DNI dins de les transaccions originals |
| GRUP utilitza un document diferent per participant | Metadades afegides als índexs 11/12; índexs 0–10, contacte fiscal i hash del replay antic preservats. Mapa tipat per número sota el mateix store/connexió/lock UC107 |
| El canvi de captura impedia recuperar peticions originals sense els dos camps nous | Camí exclusiu de recuperació: únicament quan ambdós camps són absents; exigeix el rebut privat o RID/RH1 original. Sense replay comprovat, 422 abans de cap alta/claim/journal/IDPAG/SMTP. Una petició tipada mai baixa a hash antic |
| Error de preflight PACK podia acabar en HTTP 200 i enviar correu de suport | Resposta 503 pròpia, neteja de connexió, cap renderitzador SMTP llegat; conserva el request ID del navegador |
| Correcció fiscal CURS amb array/camp absent deixava vigent el nonce anterior | La sessió autentica CSRF, abast i caducitat, revoca el nonce i després valida dades. Només cadenes es poden tornar a mostrar en un 422 editable |
| Missatge fiscal IDOtro OFF demanava revisió de Secretaria | Explica el bloqueig de facturació i permet corregir el receptor; cap revisió rutinària d'autenticitat |
| Pagador acadèmic amb document curt o amb barra no entrava a confirmació | Format 3–30 amb barra coherent entre PAY i el contracte signat SIF; no modifica la identificació fiscal NIF/IDOtro |
| Consulta administrativa rebutjava documents de 3–5/21–30 o amb separadors | Validació compartida Intranet, cerca exacta parametritzada, permisos/CSRF/límit i resposta sense document preservats |
| UC116 rebutjava documents acadèmics vàlids al crear el dossier específic | Unió amb el format acadèmic, conservant l'acceptació històrica, hash i tots els guards documentals/econòmics |
| La migració fixava una collation nova i podia reduir amplades superiors a 30 | DDL preparat a partir de metadades: conserva charset/collation/default/comment i max(amplada existent,30); únic ALTER InnoDB, rerun compatible sense canvis, parcial incompatible avorta abans del DDL |
| Columnes generades podien passar el preflight encara que no fossin escrivibles | Metadada EXTRA i rebuig abans de reservar IDPAG |
| Càrrega simultània del catàleg canònic SIF i la còpia WEB podia redeclarar la classe | Inclusió condicionada amb class_exists, seguint el patró existent |

La regla de duplicat continua sent **DNI + CURS + ANY + MES, INSC CURS en 0/1**.
No hi ha nova clau acadèmica composta ni excepció de cobrament; mateixa connexió,
locks, comprovants, replays i guards. Mateix número amb classificació incompatible
falla tancat; dos NULL històrics conserven el duplicat llegat. No s'han recodificat dades.

## Estat independent

| Dimensió | Estat d'aquest lot |
| --- | --- |
| Documentat | Sí: aquest dossier, annexos, registre de decisions, inventaris, procediment i evidències |
| Implementat en branca | Sí, captures CURS/USOC/PACK/TALLER/GRUP i correccions descrites, a la mateixa PR #1307 |
| Integrat a main | **No** per al nou lot ni la captura tipada de #1307 |
| Ja integrat a main abans d'aquest lot | Nucli UC107 i els cinc writers/locks/rebuts; frontera fiscal UC087, confirmació PAY i controls SIF previs ja existents. Veure dossiers UC107/26 i UC087 previs |
| Provat | Només comprovacions de fonts i funcions JS aïllades detallades a sota |
| Verificat en entorn | **No**: cap MySQL/HTTP/navegador/hosting/SMTP/Redsys/AEAT |
| Desplegat | **No**; cap DDL, FTP, merge o activació de configuració |

Una captura acadèmica implementada no certifica la representació d'USUARI, la
disponibilitat del portal, la facturació de tots els receptors ni un cobrament.
**El suport complet de qualsevol document vàlid de 30 caràcters encara té una
dependència real d'USUARI/UC106; no és només un pendent de prova.**

## Proves executades i proves preparades

[Evidència final amb blobs exactes](../../05-proves-i-evidencies/UC-087/2026-10-25-completion-source-v8.json):

| Execució real | Resultat | Límit |
| --- | --- | --- |
| V8 aïllat, funcions reals DNI/NIE i documents estrangers CURS/USOC/PACK | 114/114 | Sense navegador ni PHP |
| V8 aïllat, contracte estàtic de col·lisió/esquema/PAY | 34/34 | Invariants textuals, no SQL |
| V8 aïllat, captura TALLER | 54/54 | Fonts i funcions JS, no alta real |
| V8 aïllat, document del participant GRUP | 20/20 | Funcions JS pures |
| V8 aïllat, contracte de consulta Intranet | 31/31 | Fonts |
| V8 aïllat, recuperació històrica | 27 invariants + 11 mutacions rebutjades | No executa comprovants PHP/MySQL |
| V8 aïllat, error d'esquema PACK | 16 invariants + 8 mutacions rebutjades | No executa la ruta PHP/SMTP |
| Python, fonts de migració/diagnòstics | 12/12 | No analitza ni executa MySQL |
| Python, contractes PAY/CURS | 40/40 | Fonts i comparació de format, no sessió PHP |
| Python, compatibilitat de consumidors | 11/11 | Fonts |
| Comparació de catàleg acadèmic amb ISO local | 249/249 | Catàleg, no autenticitat de documents |
| Revisions Git de cada lot i diff final | PASS | Integritat de fonts i espais, no prova funcional |

No sumar aquests recomptes com si fossin una suite funcional única.
Els 34/34 i 60/60 històrics de la petició es van contrastar; els nous 114/114
substitueixen el recompte JS del tall més recent.

**Preparats, no executats:** runners PHP de document, col·lisió, esquema,
recuperació legacy, fallada de preflight PACK, correcció fiscal/sessió/pagador,
participant GRUP, cerca administrativa i dossier UC116; suite UC107 original
i runners Node versionats. No s'ha executat PHP CLI/lint, Node CLI, tests
natius, MySQL8, DDL, HTTP, navegador, SMTP, Redsys, AEAT, PDF o CI.
L'ajornament exprés de les proves natives i d'entorn continua vigent.

Quan s'autoritzi l'execució, començar pels runners purs corresponents a cada
fitxer modificat i les suites UC107; després MySQL8 sintètic amb dues connexions,
replay original, reintents, pèrdua de lock, rollback/commit incert, fallada de
migració i absència d'efectes econòmics dobles. Els fixtures natius nous fan servir
dades sintètiques i configuració només del futur procés aïllat.

**Només es poden verificar després de la migració i publicació autoritzades a DEV/PRE:**
esquema/grants/índexs efectius, conjunt de fitxers publicats i caché, cookies i
sessions entre WEB/PAY, captures/recuperacions reals, correu, receptor diferent
de l'alumne/pagador, correcció i nonce caducat/obsolet, dades congelades, factures
prèvies/fraccions, bloqueig anterior a Redsys i IDOtro OFF en la configuració real.
Això no substitueix els pendents de codi/política següents.

## Implementació pendent, propietaris i decisions

| Pendent real | Propietari/traça i límit |
| --- | --- |
| USUARI numèric derivat dels dígits i bind d, columna històrica INT | **UC106**, DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02. Documents només amb lletres donen buit/0; dígits fora d'INT poden fallar/truncar i double pot perdre precisió. No inventar username, assignar una altra persona, ampliar propietat del portal ni crear una vinculació manual. Cal contracte explícit per a documents no representables i col·lisions |
| Mateix número, país/tipus diferents com a dues identitats acadèmiques | **Decisió funcional pendent [#1314](https://github.com/orgmeriemprismacat-del/verifactu/issues/1314)**. Manté bloqueig preventiu actual; no exigeix còpia física |
| Lectura tipada acadèmica i proposta fiscal PAY/PACK; formats de pagador i revocació de nonce malformat PACK | **#1006 / UC015**, HEAD 216f17599a2671ea12de5660270723475bafe95d, amb frontera #856. No duplicar el checkout/retorn ni restaurar versions antigues |
| Revocació de nonce malformat i format del pagador GRUP; fraccions i destinataris independents | **UC016 / #856**, HEAD 724f0f3c309756a14766cc084fdffc1be5190ce6. La captura acadèmica GRUP nova no certifica aquest front fiscal |
| Edició Intranet del DNI i còpia de matrícula en canvi de curs | **Propietaris d'Intranet/UC006**: revalidar i transportar tipus+país atòmicament; no promoure monòlits antics ni alterar snapshots fiscals |
| REGAL/BESCANVI i AMICS | Circuits aparcats/UC017–018 i propietaris. Cap reactivació. El circuit TASTET utilitza inscripcions_reptes, amb contracte UC108 propi |
| IDOtro internacional i emissió fiscal | **Pendent aprovació fiscal expressa**. SIF_UC087_IDOTRO_ISSUANCE_ENABLED continua sense activar; NIF és la via DNI/NIE |
| Migració física, índexs/FKs reals, PHP/Node/MySQL/HTTP/E2E i desplegament | Verificació autoritzada futura; [procediment específic](../../07-operacio-i-desplegaments/UC087-MIGRACIO-DOCUMENTS-WEB-2026-10-25.md) |

Els fronts #1006 i #856 continuen DRAFT i amb conflictes respecte del main consultat.
No s'ha absorbit cap d'aquestes branques ni s'han publicat comentaris als propietaris.
El contracte fiscal UC088 d'un destinatari per cobrament queda intacte.

## Fitxers, procedència i commits

[Manifest de fitxers i blobs](../../05-proves-i-evidencies/UC-087/2026-10-25-completion-manifest.json)
inclou totes les rutes modificades en aquesta continuació, versions a main/baseline,
blobs finals i contraparts original/codi-drive quan existeixen.
[Inventari de consumidors](31-inventari-consumidors-documents-2026-10-25.md) i
[revisió PAY i contractes dels propietaris](32-pay-receptor-nonce-i-dependencies-2026-10-25.md)
detallen les fonts, 74 candidats i els 10 INSERT / 4 UPDATE extrets de SQL literal.
No es presenta aquesta cerca estàtica com a prova de completesa de SQL dinàmic.

| Commit exacte | Lot |
| --- | --- |
| 7f9ccabc2580a69dc8fa84588bcc7e6d6aa61c7e | País emissor compartit i caché |
| 3f71ecf83b2286ddc67c800acee91ac8d8d87191 | Migració compatible i preflight |
| 2405c6ba5d0e76491e0a953272aac8700f0f98b5 | Captura TALLER |
| 099afe678ddf17ca2fb387d84ac7c0d36f71e6b1 | Intranet i dossier UC116 |
| 6f0f0ab943a1efd35457f03f18ac557321299895 | Nonce CURS i pagador PAY/SIF |
| 9077136814a08366504055969df20140635b1da8 | Catàleg acadèmic ISO complet i càrrega de classe |
| 2965de8ab3f25c92f6df484cdaf53e0f788b6896 | Replays originals i error PACK sense SMTP |
| 1fe083ff87c59cec505f60251b1ff755a73b1eaf | Captura GRUP i mapa sota locks antics |

El commit documental posterior conserva aquest tall de codi i afegeix traçabilitat,
sense autoatribuir-se el seu propi SHA abans de crear-se.

## Criteri de revisió i futura integració

**Preparada per a revisió tècnica del codi de captura acadèmica i aquests fixes.**
La PR continua **DRAFT**. **No es pot considerar la UC087 global acabada ni
preparada per a integració/activació funcional completa**: resten la dependència
USUARI/UC106, les polítiques #1314/IDOtro i els fronts fiscals propietaris, a més
de les proves natives i d'entorn ajornades. Qualsevol futura integració ha de
revisar aquests límits i conservar els guards. Cap merge o desplegament autoritzat.
