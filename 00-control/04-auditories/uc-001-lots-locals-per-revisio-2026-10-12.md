# UC-001 · Lots locals preparats per revisar i publicar manualment

12/10/2026. Branca `local/uc001-pantalla-autenticacio`, base `b70bad733553e75cd5426c71c8853b09d164412d`. **Cap commit/push ni PR nova**. La responsable controla la publicació; no confondre aquesta proposta amb una PR oberta o una aprovació de release.

## Lot 1 proposat: sessió i canal de lectura

**Títol de PR preparat:** UC-001: preparar sessió i consulta/descàrrega en DEV i test

La consulta/descàrrega encara depenia d'un objecte Intranet legacy absent. Aquest diferencial prepara proxies POST que revaliden la sessió i els rols actuals, fan peticions HMAC sense redireccions i lliuren projeccions/documents segons el permís SIF. Incorpora els recursos de pantalla revisats per fitxer i manté la pàgina bloquejada si falta algun prerequisit.

Validació local: 48 comprovacions MySQL/HTTP, 349 assertions de regressió intranet, 9 camins CLI, context/revocació UC-007 8/12 i fixtures legacy 10; 28 PHP canviats amb sintaxi vàlida en el conjunt dels lots. Runtime PHP sense cURL: el fallback HTTP s'ha provat, la branca cURL queda pendent. No hi ha hosting ni navegador complet qualificats.

Abast: tots els deltes d'`intranet/` del [manifest](../../documentacio/04-casos-us/UC-001/27-manifest-canal-local-2026-10-12.json), dossier i evidències de canal. No copiar writers, `Intranet.php` ni `general.js` per completar el paquet. No establir pins/flags operatius per la sola presència del codi.

## Lot 2 proposat: classificació explícita i descoberta de traça

**Títol de PR preparat:** UC-001: exigir classificació d'exempció explícita i preparar traça readonly

L'emissió acceptava EXEMPT sense causa i el builder manual completava E1 implícitament. Es prepara una validació de capçalera/línies amb règim explícit i causa E1–E8/tributació zero quan és EXEMPT; el constructor conserva la classificació aportada. El rebuig es verifica abans de numeració o writes. L'extractor CLI limitat recupera metadades redactades amb una transacció de només lectura.

Validació local: 61 unit/contracte i 60 MySQL/HTTP, incloent emissió/replay/contenció, PDF jobs, serveis manual/curs/prepagament i quatre casos de l'extractor. Una expectativa de test legacy s'ajusta al guard ja existent a main; no es modifica el servei de negoci per fer-la passar.

Abast: deltes de `sif/` del manifest. **PENDENT VALIDACIÓ FISCAL:** coherència estructural no qualifica l'operació; revisar callers i auto-E1 restants abans d'activació. SIF service/fraccions/cobertura/PDF conservats. No executar l'extractor a hosting ni desplegar-lo per inferència.

## Controls de la publicació manual

- Contrastar de nou main i les PR #645/#501/#696/#703; els heads del manifest són una fotografia datada.
- Consultar plantilla de PR i decisions; adjuntar fitxers/hashes, resultats i límits. L'aprovació dels pins i de la fiscalitat no està implícita.
- Reproduir els tests amb BDs sintètiques independents; el runner MySQL i el test de canal poden reinicialitzar **només** els seus fixtures localhost protegits. No executar-los al hosting.
- CI del diferencial local: **NO EXECUTADA**; cap nou resultat remot declarat. #770 és un lot anterior ja fusionat, no l'enllaç d'aquests deltes.
- DOCUMENTAT/IMPLEMENTAT/PROVAT locals, verificació limitada, DESPLEGAT no acreditat i pendents separats al dossier. **UC-001 continua oberta.**
