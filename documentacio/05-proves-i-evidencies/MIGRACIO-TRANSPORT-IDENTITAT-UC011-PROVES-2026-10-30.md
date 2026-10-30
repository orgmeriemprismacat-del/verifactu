# Proves de transport i revisió d’identitat UC011 — C25, 30/10/2026

**PASS de transport i comprovacions locals; revisió d’identitat pendent. La migració completa no està declarada acabada.**

El preparador ja pot generar el manifest dels cinc CSV sense canviar les dades. C24 el retenia per cinc observacions no ASCII i una diferència de `trim`, tot i que el lector propietari retingut accepta aquestes files com a casos de revisió. C25 separa aquelles dues observacions dels bloquejos de transport. Els errors de schema, pins, claus, protocol, representació d’imports i publicació continuen bloquejant.

L’execució real del preparador acaba amb sortida **0** i `PREPARED_OWNER_SOURCE_INPUTS_DATA_REVIEW_REQUIRED`. Els cinc CSV contenen **284.036 files**; el fitxer privat de literals conserva **284.182 files originals**, incloses les 146 relacions excloses dels CSV. Els cinc CSV i els literals són idèntics byte a byte als de C24. No s’han netejat, omès o fusionat identitats.

| Comprovació executada | Resultat i abast |
| --- | --- |
| Suite del productor | 28 proves pures correctes, sobre el codi actual. |
| Classe `SourcePreflight` exacta i mètodes CSV purs extrets del lector retingut | 118.703 IDs únics, 42.099 grups contigus i **81 files d’identitat no qualificades pel format del lector**. Quatre casos negatius de font rebutjats. No són persones o documents validats. |
| Prefix exacte de validació de manifest del lector, línies 48–69 | Accepta el manifest nou i els cinc vincles de fitxers. |
| Preparació completa offline actual | 55 fonts de runtime, 37 contractes, 83 evidències de classificació i 15 referències; 3.075 files en 60 lots i 37 taules, amb bytes conservats. |
| Vinculació de fonts SIF | 51 proves de fonts, 443 pins estables; cap SQL executat. |

El productor no executa el lector. L’assaig independent executa la classe exacta i fragments purs delimitats, inclòs el prefix del manifest. No executa el CLI complet, constructor, `run`, HMAC, reconstructor financer o BD. Les execucions antigues i noves comparteixen la mateixa població d’origen: no se sumen les files ni les suites solapades per crear un total de proves.

Un reforç posterior només del test comprova explícitament que un codi DNI futur continua bloquejant i que només els dos noms qualificats són observacions. La suite actual torna a passar les 28 proves. Els rebuts de l’export i del lector conserven el pin del test anterior; el productor, el contracte i els fitxers exportats no han canviat. Aquest reforç no es presenta com una nova execució del CLI o del lector PHP.

El contrast de les sis observacions confirma que són sis files diferents, amb els bytes originals conservats també al WEB inicial per la mateixa clau. No s’infereix cap equivalència de persona, pagador o receptor fiscal, ni equivalència d’`UPPER/TRIM` o collations MySQL. Les 81 files continuen pendents de revisió propietària i no bloquegen per si soles el transport.

Es conserven el REVIEW/sortida 2 de C24 i el primer assaig fallit del nou manifest: una col·lisió de variable del wrapper privat, anterior al validador. L’assaig final R3 passa després de corregir només aquell wrapper, amb el prefix propietari, el productor i les dades sense canvis.

La revisió de snapshots de main i #870 manté el contracte de transport retingut a `a44e77e`; no adopta el nou HEAD propietari. Es conserven el perfil seleccionat 126b i els seus 32 pins, els 148 SQL, els plans88/89/90 i el runner/ledger existent.

Continuen sense resoldre **976 files divergents i 2.790 camps diferents**; les 411 equivalències declarades d’enter a text ja es tractaven separadament. No es qualifiquen com a simples diferències de format. També continuen les tres configuracions, les 65 absències/31 divergències de factura administrativa i la decisió de model UC125. No s’aprova sobreescriure o substituir dades.

La classificació conserva tres revisions: manca de DDL canònic del model `web_dev.subscriptors`; DDL opcional existent de `gestio_dev.legacy_facts_rels_snapshot`, amb taula i PK encara no acreditades al dump inicial; i migració canònica existent de `sif_dev.historical_invoice_legacy_coverage`, amb DML i gates propietaris pendents. Cap d’aquests dos darrers casos es descriu com a absència total de SQL.

`ready_for_import`, `eligible_for_import`, `application_allowed`, `command_enabled` i `invocation_allowed` continuen en `false`. No hi ha emissió, cobrament, activació fiscal, importació, validació funcional al hosting, desplegament o merge a main.

[Informe JSON de les comprovacions](migracions-4bd-2026-10-29/continuation-uc011-transport-identity-c25.json) · [Guia operativa i límits](../05-bases-de-dades/MIGRACIO-TRANSPORT-I-REVISIO-IDENTITAT-UC011-2026-10-30.md) · [Regla C25](../../00-control/01-governanca/EXEC-MIGRACIO-COMPATIBILITAT-TRANSPORT-UC011-2026-10-30-25.md).
