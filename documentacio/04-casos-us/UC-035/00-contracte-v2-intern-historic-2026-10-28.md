> **HISTÒRIC v2 · SUPERADA PARCIALMENT PER** [la compleció amb accés temporal](07-acces-auditor-i-complecio-2026-10-28.md). Aquesta fotografia correspon al commit `9fd69e3260cf097bd7bc4fd3d909aff67f48db13` i a les seves 827 proves; no és l'estat final del nou increment.

# UC-035 · Consultar registre fiscal, cadena i estat AEAT

**Estat del recorregut intern UC035 v2: DESENVOLUPAMENT COMPLET en la candidata de la PR #1394, amb proves locals.** Integració a main, qualificació d'entorn i desplegament són estats diferents. **L'accés temporal/restringit d'auditors externs continua bloquejat per codi absent d'UC045/059**; no és una simple configuració o prova de hosting pendent. No s'afirma que tota UC035 per a tots els actors només tingui pendent l'entorn.

**Tall:** 28/10/2026, Europe/Madrid. **Main revisat:** `ebc252d5fbe687741405b14262c1feddb821b272`. **PR:** [#1394](https://github.com/orgmeriemprismacat-del/verifactu/pull/1394), branca `audit/uc035-consulta-fiscal-20261028`; sense merge. [Publicació actual, commits i CI](05-publicacio-desenvolupament-2026-10-28.md).

## Dossier vigent i històric

- [Desenvolupament v2: requisits, recorreguts, rutes, dependències i límits](04-desenvolupament-canal-intern-2026-10-28.md).
- [Proves v2, hashes, resultats i configuració posterior](06-proves-desenvolupament-2026-10-28.md).
- [Execució autoritzada i alternatives descartades](../../../00-control/01-governanca/EXEC-UC035-DESENVOLUPAMENT-2026-10-28-02.md).
- [Primer contracte v1, conservat com a històric](00-contracte-v1-historic-2026-10-28.md).
- [Auditoria inicial de procedència i PR](01-auditoria-consolidacio-2026-10-28.md), [primeres proves](02-proves-configuracio-2026-10-28.md) i [primera publicació](03-publicacio-i-ci-2026-10-28.md).
- [Evidència executable v2](../../05-proves-i-evidencies/UC-035/2026-10-28-v2-resultats.json).
- [Classificació de 53 fitxers, procedència i SHA](../../05-proves-i-evidencies/UC-035/2026-10-28-v2-consolidacio.json).

**SUPERADA PARCIALMENT PER la versió v2** la fotografia del primer lot que deixava cerca, detall, paginació, exportació de consulta, verificació global, manifest i descoberta pendents. Els documents/resultats antics mantenen els seus SHA i no es presenten com a proves automàtiques del nou codi.

## Què queda implementat

| Capacitat | Resultat |
| --- | --- |
| Cerca | UUID de factura, ID de registre, número exacte, període inclusiu i estat AEAT del registre; criteris combinables i validats al servidor |
| Història | Tots els registres, ordenats fiscalment, amb continuacions; no queda limitada als topalls de la v1 |
| Detall tècnic | Identitat, quatre comprovacions d'integritat, resposta individual, camps congelats autoritzats i evidència de bytes JSON/XML persistits |
| Cues i intents | Pàgines independents; vinculació `BOUND/OTHER_RECORD/INVALID`; anomalies visibles sense atribuir-les a un registre aliè |
| Cadena global | Scan per lots de 200 dins d'un snapshot únic; recompte, ordre, identitat, digest, predecessor, Huella disponible i cap |
| Exportació | JSON de la consulta/pàgina seleccionada, produït pel servidor i auditat abans de lliurar-lo; motiu, responsable, criteris, selecció, bytes i SHA256 |
| Seguretat | Sessió/menú/rol existents, allowlist interna explícita, CSRF/origen, HMAC, antireplay durable, auditoria i commit confirmats |
| Recuperació | Nova consulta amb requestId nou; cursors vinculats i amb caducitat; ancoratge canviat o resposta obsoleta no produeixen fals resultat |
| Descoberta | Landing autoritzada des de l'entrada del menú existent; accés a UC035 sense executar el panell operatiu UC009 |
| Consolidació | 12 fonts UC035 afegides al manifest PAY, preservant 1.291 entrades prèvies i metadades; dependències canòniques verificades |

La UI v2 ofereix tots aquests recorreguts. L'API v1 per UUID i el JS antic es conserven com a compatibilitat/regressió; la pàgina actual no carrega aquell JS ni depèn del topall 1.000/2.000/5.000 de la v1.

## Regla de lectura i abast

Factura, cobrament, transport i resultat AEAT són dominis diferents. `SENT` no equival a `ACCEPTED`; un rebuig històric `SENT + REJECTED` segueix sent rebuig, i `DEAD_LETTER + REJECTED` conserva la política UC077. `HASH_FACT/HASH_FACT_ANT` són digests locals; la Huella es recalcula amb el servei AEAT canònic quan existeix el snapshot. L'XML guardat o un hash correcte no acrediten recepció remota.

La consulta no emet, rectifica, anul·la, subsana, reintenta ni concilia. Només s'afegeixen el claim de seguretat i l'event d'accés/exportació. No s'escriuen dades fiscals/econòmiques, no es creen incidents i no es generen notificacions.

Una pàgina no és tota la cadena. `full_chain_verified=true` queda reservat a un scan global exhaustiu i satisfactori; un scan complet amb corrupció és FAIL, i un scan incomplet mai és PASS. La paginació entre peticions conserva el límit superior fiscal però declara els estats AEAT/transport com a vius. Cada petició té el seu propi snapshot i instant.

## Recorregut efectiu

1. `GET /sif-registres-aeat.php` pot mostrar la landing UC035 quan el seu flag i entorn ho permetin, després d'autoritzar el menú/sessió/rol. El runtime UC009 continua tancat.
2. `GET /sif-registre-fiscal.php` presenta el workspace v2 i el token CSRF propi.
3. El navegador envia una de cinc operacions (`search/history/record/chain/export`) a `POST /ajax/sif/sifFiscalAudit.php`. No pot aportar actor, rols, grant, URL o ruta signada.
4. El client canònic signa `POST /api/fiscal-records/query.php`. PAY comprova gate, HMAC i claim durable; cada consulta legítima utilitza un requestId nou.
5. El servei exigeix intersecció entre `SIF_AEAT_READ_ROLES` i `SIF_UC035_INTERNAL_READ_ROLES`, resol el scope intern canònic i obre la seva transacció. Llistes buides deneguen.
6. El lector fa SELECT i projecta camps limitats. El servei afegeix l'event, rellegeix atribució/metadades i confirma el commit abans de retornar dades o bytes de fitxer.
7. La UI valida versió, identitats exactes, abast, continuació i export; cancel·la o ignora respostes antigues.

Es llegeixen `factura`, `factura_registres` (inclòs `XML_PAYLOAD` només al detall), `fiscal_queue`, `aeat_submission_attempt` i `fiscal_chain_state`. Només `internal_api_request` i `sif_audit_event` reben INSERT de traça. No hi ha migració nova.

## Pendents que no s'oculten sota l'etiqueta de desenvolupament

| Pendent | Naturalesa i tractament |
| --- | --- |
| Auditor temporal/restringit | **Dependència de codi/decisió UC045/059 absent a main.** No s'amplia l'allowlist interna per simular-la; accés denegat |
| Export complet per període, custòdia i paquet fiscal | UC037/084; la descàrrega UC035 declara expressament `SELECTED_QUERY_PAGE` |
| Dos errors del JS operatiu compartit | Reproduccions del primer lot i fronts #975/#995; no es declaren corregits i aquell JS no intervé en el workspace nou |
| Integració | El codi continua en #1394; la publicació no és merge |
| CI remota | Estat verificat separat dels PASS locals; un job sense passos/logs no acredita execució funcional |
| Configuració i dades reals | Secrets privats, rol intern explícit, menú/grant existent, permisos de journals i esquema existent a revisar després |
| Proves d'entorn | MySQL real, identitat real, navegador amb motor gràfic, Apache/TLS/hosting, AEAT/SMTP: NO EXECUTAT o ajornat segons dossier |
| Desplegament/activació | No executats ni autoritzats per aquest canvi; exemple OFF, sense FTP ni DDL operativa |

Es respecta la verificació d'entorn expressament ajornada: la responsable completa la compra, puja el codi i facilita accés posterior. Aquest lot no torna a demanar credencials ni intenta aquell entorn.
