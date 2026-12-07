# EXEC-UC035-DESENVOLUPAMENT-2026-10-28-02 · Completar la consulta fiscal

> **SUPERADA PARCIALMENT PER** [EXEC-03](EXEC-UC035-DESENVOLUPAMENT-2026-10-28-03.md) la limitació d'aquest increment al recorregut intern: també es desenvolupa la dependència UC045/059 dins de l'encàrrec. Es conserva aquesta fotografia de la primera ampliació. La certificació canònica exigeix main integrat; no hi ha autorització de merge.

**Origen i autorització expressa:** la responsable demana, en continuació del mateix encàrrec, «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET».

**ACORDAT:** completar el desenvolupament d'UC035 i les dependències necessàries dins del recorregut autoritzat, amb codi, documentació, proves i publicació a la mateixa PR #1394. No s'autoritza merge, desplegament, FTP, migracions de BD, grants, activació de flags ni proves reals expressament ajornades. No és una aprovació de nous criteris fiscals ni d'un nou format de lliurament oficial.

## Tall i procedència

- Main reconsultat: `ebc252d5fbe687741405b14262c1feddb821b272`.
- Primer lot publicat a #1394: codi `33586683f87909274945c70abdd9b36b75d4806b`; documentació/head de partida `03deeb92c473021d39c308dbf15e8e8676f65928`.
- El codi propi continua en branca; no es tracta com a integrat.
- AGENTS, protocol i registre de decisions, dossiers i fonts històriques revalidats. `original/` i `codi-drive/` continuen immutables; no s'hi desenvolupa.

## Concreció tècnica, sense nova política fiscal

La candidata amplia el mateix canal amb cerca per UUID/ID/número/període/estat AEAT, història paginada, detall tècnic sanejat, cues/intents paginats, verificació exhaustiva del snapshot global i exportació JSON auditada de la consulta seleccionada. Conserva el contracte v1 limitat per compatibilitat; la UI passa a v2. Hash local, Huella, transport, resposta AEAT i estats de factura/cobrament continuen separats.

Es reutilitza `InternalInvoiceScopeResolver` canònic i s'exigeix una llista explícita de rols **interns**, a més dels rols de lectura existents. No es converteix un grant de PDF UC080 en accés al registre fiscal. UC059 és DISSENY a main: l'accés temporal/restringit extern continua denegat i és una dependència de codi/decisió, no una prova de hosting pendent. Cap rol efectiu s'activa en aquesta tasca.

La verificació global utilitza lots interns de 200 files dins d'una única transacció, sense cursors entre peticions. La paginació de consulta sí utilitza continuacions autenticades vinculades a identitat/rol/entorn/abast/criteris i un límit superior de dades; els estats AEAT/transport són vius entre peticions. Només una verificació global exhaustiva i satisfactòria retorna `full_chain_verified=true`.

L'exportació és dels camps autoritzats i de la pàgina seleccionada, produïda pel servidor, amb responsable, motiu, criteris, identificadors exactes, tall, nom de fitxer, bytes i SHA256 registrats abans del lliurament. No es presenta com el paquet fiscal complet, la custòdia o el cicle de lliurament UC037/084.

## Concurrència i consolidació additiva

Les PR #1099/#1339/#1298 no aporten paths UC035 al manifest PAY. Es consolida només la unió de les 12 fonts pròpies, preservant les 1.291 entrades anteriors i tota la resta de metadades; no s'importa cap manifest de branca antic.

El fitxer `intranet/sif-registres-aeat.php` és idèntic a main i al head revisat de #995 (`ba3d92dca986b129b70c18ad0686f61e68f3addf`). S'afegeix exclusivament el punt de descoberta UC035, implementat en `SifFiscalAuditNavigation.php`: GET autoritzat, flag UC035 i DEV/TEST produeixen una pàgina d'enllaç. El gate i el runtime operatiu UC009 es conserven sense canvis. No es reimplementen el panell, les races del JS compartit, la remissió o el retry d'altres fronts.

## Alternatives descartades

- Reetiquetar l'informe anterior sense desenvolupar els buits funcionals.
- Reposar el panell de codi-drive o copiar branques concurrents en bloc.
- Mantenir els límits de la v1 com a únic accés a dades grans, o ocultar files truncades.
- Tractar pàgines obtingudes en transaccions diferents com un snapshot únic.
- Exportar el DOM del navegador, payload/XML cru o un fitxer abans de confirmar-ne l'auditoria.
- Inventar un servei de grants UC059 o ampliar l'abast dels grants UC080.

## Històric i estats

**SUPERADA PARCIALMENT PER aquest lot** la limitació del primer encàrrec quant a cerca, detall, paginació, cadena global, exportació de consulta, manifest i descoberta. L'[EXEC anterior](EXEC-UC035-AUDITORIA-2026-10-28-01.md), els seus resultats i el [contracte v1 històric](../../documentacio/04-casos-us/UC-035/00-contracte-v1-historic-2026-10-28.md) es conserven.

El [dossier vigent](../../documentacio/04-casos-us/UC-035/README.md) diferencia desenvolupament del canal intern, dependències d'altres UC, proves locals, CI remot, integració, validació d'entorn i desplegament. `DESENVOLUPAMENT COMPLET` del canal implementat no acredita concessió externa UC059, operació UC009, paquet UC037/084, integració a main ni hosting. Es conserva l'ajornament exprés de l'entorn: completar la compra, pujada del codi per la responsable i accés posterior.
