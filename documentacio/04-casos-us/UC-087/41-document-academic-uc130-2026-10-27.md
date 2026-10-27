# UC087/41 · Document acadèmic complet al checkout UC130

27/10/2026. Continuació autoritzada a [EXEC-UC087-UC130-DOCUMENT-2026-10-27-01](../../../00-control/01-governanca/EXEC-UC087-UC130-DOCUMENT-2026-10-27-01.md). Base main `1597450897953a9b8f4252aebec943292a21376b`; #1307 ja fusionada a `9755203d58a6b87092844288e8d2b1c0d07a75b4`.

## Canvi implementat

UC130 ja tenia checkout/consentiment i consumidor integrats. El seu SELECT explícit de matrícula ometia tipus i país emissor. Ara inspecciona les dues columnes opcionals després de retenir la taula WEB dins de la transacció existent; les llegeix amb el número sota `FOR UPDATE` i conserva els valors exactes a `context.inscription`. El servei CURS existent copia aquest context al snapshot immutable de l'intent; no es crea cap escriptura econòmica alternativa.

Esquema sense columnes: lectura legacy. Dues columnes amb dos NULL: classificació històrica desconeguda. Una sola columna, estructura no suportada o projecció incompleta: rebuig abans de consumir cap línia. Les lectures de metadata, matrícula i intents anteriors comproven execute, SQLSTATE, error del driver, EOF i tancament; un prefix de resultats no acredita absència d'un intent.

El context UC130, el reús pendent del servei CURS i la recuperació d'una petició PROCESSING/CONFIRMED comparen número, tipus i país amb els valors congelats. Un canvi de qualsevol camp rebutja el reintent; no reclassifica ni reescriu el rebut anterior. Un snapshot antic sense columnes pot recuperar-se amb els mateixos número i dos NULL actuals. No pot recuperar-se si ara la matrícula està classificada. L'ordre de claus JSON no afecta la comparació.

La validació de la declaració comprova tipus conegut, país del mateix catàleg acadèmic ISO249 de WEB, ES per DNI/NIE i format ASCII/longitud del número tipat. No normalitza dades persistides ni acredita autenticitat; el validador inicial de WEB conserva la seva propietat del checksum DNI/NIE. Els números legacy no es reclassifiquen. El catàleg AEAT ja és una dependència declarada del paquet; no s'afegeixen fonts runtime ni es construeix un paquet.

## Compatibilitat i límits

La PR #1324, HEAD `1731c283bc2e9ff98e5abb119b28f1e2ccbd9e1c`, té un guard REVIEW al mateix context. El seu pedaç de context passa `git apply --check` sobre les fonts d'aquest increment: es preserva l'espai d'inserció del guard, sense importar, substituir o donar per integrada aquella PR. Això acredita aplicabilitat del pedaç, no execució funcional conjunta.

UC088 continua al seu front. La col·lisió de mateix número/tipus/país diferents té el bloqueig preventiu existent: no falta una identitat nova per implementar la regla vigent. #1314 és una decisió UC107 sobre permetre dues matrícules; aquesta feina no l'aprova. Perfil registra propostes i no modifica WEB; els editors antics d'Intranet no s'han reactivat ni s'han acreditat com a bloqueig operatiu. Aquest aclariment supera la lectura massa àmplia dels «altres contractes pendents» del dossier40; no esborra l'històric ni afirma que tots els editors estiguin modernitzats.

Consentiment, requestId, hash comercial, imports, preus WEB, IDPAG, locks, claus UC107, receptor fiscal i pagador conserven el contracte. No nova revisió de Secretaria ni còpies documentals. IDOtro OFF, pendent validació fiscal.

## Evidència i estat

[Evidència de fonts/models i hashes](../../05-proves-i-evidencies/UC-087/2026-10-27-uc130-academic-document-source-model.json): **60 tests Python PASS** en sis suites, nou UC130 i 51 regressions de servidor; set controls negatius del contracte de fonts. Deu hashes abans/després idèntics. És evidència de fonts/models, no PHP/MySQL executats.

Preparats, **NO EXECUTATS**: PHP pur de declaració/esquema/lectures fallides/replay; fixture MySQL de l'owner real amb número de 30, transport al snapshot, reintents idèntics i modificats, recuperació després de callback, compatibilitat amb dos NULL i esquema parcial. La fixture hereta el guard Docker sintètic i només conté DDL per a aquella futura execució aïllada.

**DOCUMENTAT i IMPLEMENTAT EN BRANCA. PROVAT només fonts/models. INTEGRACIÓ del nou increment:** pendent del resultat de la PR de continuació; la implementació base #1307 és a main. **VERIFICAT EN ENTORN / DESPLEGAT: NO.** PHP/Node natius, SQL/BD real, DDL operatiu, flags, banc, SMTP, AEAT i desplegament continuen ajornats. No s'hereta l'autorització de proves locals de la UC130 original.

## Reconciliació abans de fusionar

Main ha avançat a `48cd7d634a67a2279645f9f2f78b033a6ce5272c`, incorporant UC088/#1349 (`0250a89b0a23af2a9180bfdfd51030052afe4d4a`), UC081 i UC029/029a. **SUPERADA PER aquest tall** la menció d'UC088 encara en implementació: ja és integrada, amb el seu estat d'entorn separat. Els tres serveis d'aquest increment no tenen modificacions concurrents a main. Es conserven tots els 217 fitxers entrants i el manifest ampliat. Únic conflicte: apèndixs del registre de decisions, resolt conservant totes dues parts. Les sis suites de fonts/models es tornen a comprovar al conjunt reconciliat; no s'executen proves natives ni s'hereten les autoritzacions de les altres UCs. L'evidència registra la nova base i els hashes efectius.
