# DEC-UC007-INTEGRACIO-MAIN-2026-10-28-01 — integració del desenvolupament complet

**Estat de la decisió:** ACORDADA EXPRESSAMENT.  
**Data:** 28/10/2026.  
**Aprovació:** Meriem, responsable del projecte, en aquest mateix encàrrec d'auditoria i compleció UC-007.  
**Font literal:** «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET. SI JA ESTA COMPLET INTEGRA'L AMB EL MAIN».  
**Relació:** DEC-GOV-2026-10-11-01, DEC-GOV-UC-DEV-2026-10-16-01 i els encàrrecs EXEC-UC007 del 28/10/2026.

## Problema, condició i regla aprovada

La implementació completa del recorregut UC-007 s'ha publicat a la [PR #1395](https://github.com/orgmeriemprismacat-del/verifactu/pull/1395), però l'encàrrec anterior prohibia fer merge sense autorització expressa. La instrucció posterior autoritza ara la integració si la revisió del codi i les dependències confirma que no hi ha manca essencial dins del perímetre declarat.

S'autoritza la fusió normal de la candidata UC-007 reconciliada, després de reconsultar `main` i el HEAD exacte de la PR, conservar les aportacions dels altres fronts i comprovar la completitud del recorregut. Després de la fusió cal verificar els blobs i les dependències sobre el SHA real de `main` i versionar el tancament documental amb aquest SHA. La integració i aquest tancament documental formen part del mateix encàrrec; cap estat de GitHub ni una PR oberta substitueixen la comprovació.

**SUPERADA PARCIALMENT PER aquesta decisió**, exclusivament per a la integració UC-007 i la seva certificació documental, la restricció de merge i permanència en candidata dels [EXEC inicial](EXEC-UC007-AUDITORIA-CONSOLIDACIO-2026-10-28-01.md) i [EXEC de compleció](EXEC-UC007-COMPLECIO-DESENVOLUPAMENT-2026-10-28-02.md), i de les seves fotografies documentals. Es conserva l'històric. No se substitueix el criteri de [DEC-GOV-UC-DEV](DEC-GOV-UC-DEV-2026-10-16-01.md): només es certifica el desenvolupament canònic després de verificar-ne la integració efectiva.

## Abast funcional i dependències

Recorregut **intern UC-007 F01–F07 i entrada AL16–AL18**, en el destí DEV establert a AGENTS.md i amb fixtures TEST aïllades: cerca i consulta, resolució per matrícula, selecció, detall FULL/MINIMAL, família fiscal, metadades històriques i consum de la descàrrega autoritzada UC-080. El [dossier de compleció](../../documentacio/04-casos-us/UC-007/2026-10-28-desenvolupament-complet.md) fixa els consumidors, rutes, persistència de lectura/seguretat, errors i recuperació.

No amplia el desenvolupament a Consulta alumne general UC-002/042, altres funcions UC-005/049, grants externs UC-102/126, retenció/cleanup de nonces de #715 ni el mapatge GESTIO HISTORY PRE/PROD. Aquesta darrera via té una limitació de codi/contracte explícita fora del perímetre DEV/TEST certificat; no es disfressa de prova pendent.

Es preserven la procedència i els ports selectius dels fronts propietaris #945 i #1363; **no s'autoritza fusionar aquestes branques senceres**, ni #219, ni restaurar escriptures fiscals o generadors PDF retirats. `original/` i `codi-drive/` es mantenen immutables en aquest lot. No s'aproven regles fiscals, permisos o política de retenció nous.

## Talls revisats abans de la integració

| Referència | SHA i evidència |
|---|---|
| Main inicial de l'auditoria | `ebc252d5fbe687741405b14262c1feddb821b272` |
| Main reconsultat després d'UC128 | `673c94ab332e6495ce823fa0c101b76b0896b46b`; sis commits/28 paths aliens al runtime UC007 |
| Main reconsultat després d'UC031 | `ef345ce3bc0a1d329a9bc6b85d808d1dcbf14bcc`; cinc commits/105 paths des del tall anterior; intersecció del lliurament: només registre de decisions |
| Main reconsultat després del tancament documental UC031 | `e1a7f3bd9f0777b942e5a7e2bafba02af0bb6c6b`; dos commits/14 paths exclusivament documentals; cap canvi runtime UC007; nota de tancament del registre també preservada |
| Main reconsultat després d'UC053 | `3fc0d618dd8d553dda7252dadea29c2206c19373`; quatre commits/123 paths; cap intersecció amb les 119 entrades UC007, només registre compartit entre els 69 paths del lliurament |
| Candidata funcional revisada #1395 | `3e6faa2ccf82a7c4f35837086bf82478921c42e2`; 19/19 blobs de compleció i 119/119 entrades del manifest contrastats estàticament |
| Propietari #945 | `75444187aecc57b5bd457f2aad7965d3fb16ddb2`; ports selectius amb composició actual de main preservada |
| Propietari #1363 | `fc04443264992d7aaaec2e2e81d02dee2edc1d90`; controller i proves compartits |

Aquest registre s'afegeix abans de fusionar. El seu commit només reconcilia documentació; els SHA efectius de fusió i la certificació posterior s'han de comprovar en el tancament, sense predir-los. El registre canònic incorpora les decisions noves d'UC031 i conserva UC128; no es copien els seus canvis de codi al diff UC007.

La integració concurrent UC053 ha avançat main després de publicar l'autorització i ha produït un nou conflicte al registre. Es reconcilia el main actual dins la candidata amb un commit de dos pares: el HEAD UC007 publicat `5a366239f3bfa06236e3963d2078b38835dec529` i el main `3fc0d618dd8d553dda7252dadea29c2206c19373`. L'arbre parteix d'aquest main i hi aplica exclusivament els 69 paths UC007 revisats, amb registre additiu i aquesta nota documental. Es comprova que el diff respecte de main continua acotat a aquests paths; els altres fitxers UC128/UC031/UC053 es conserven. Aquesta reconciliació d'ascendència no fusiona cap branca propietària antiga ni altera els blobs de runtime UC007.

## Proves, operació i alternatives

La revisió d'integració és **estàtica**. Els resultats existents conserven el seu abast i els seus blobs: 208 casos nous PASS/0 FAIL en la compleció, 81 casos del primer lot i les comprovacions de sintaxi consignades a les evidències. No s'atribueix una nova execució a la fusió. #444, #1376 i #696 continuen **NO EXECUTAT / AJORNAT**; també el lint/regressions documentals expressament ajornats. Els commits d'aquest lliurament conserven `[skip ci]` per no executar indirectament aquestes suites.

**No autoritzat:** desplegament, FTP, migracions/DDL, canvis de dades, activació de flags/pins d'entorn, SMTP/AEAT/Redsys reals ni GO operatiu. Les plantilles i rutes de referència continuen sense instal·lar. No hi ha validació d'entorn per inferència ni derogació de proteccions de branca.

**Alternatives descartades:** deixar una implementació completa només en informe/PR malgrat l'ordre expressa d'integrar; fusionar fronts antics sencers; sobreescriure aportacions concurrents; exigir executar les proves ajornades per certificar desenvolupament; certificar abans de comprovar `main`.

**Estats independents en publicar aquesta decisió:** DOCUMENTAT (aquest acord), IMPLEMENTAT (candidata citada), PROVAT (resultats previs en els seus blobs), VERIFICAT (revisió estàtica prèvia; main resultant encara pendent), DESPLEGAT (NO). El tancament posterior n'acreditarà només els estats realment assolits.

## Execució verificada de l'acord

La PR #1395 està **MERGED** a main `94a80d08f6ea42491c2eeb2452df22e2c1f03a6f`, amb pares `3fc0d618dd8d553dda7252dadea29c2206c19373` i `d527b1eae5c989a73ba259620a096620024ae342`. Arbre `78f83eec8d2440f425e95cf14d1cb2ea16024484`, idèntic a la candidata final reconciliada. Ref de main reconsultada després del merge: el mateix SHA.

**DESENVOLUPAMENT COMPLET A MAIN** del recorregut intern F01–F07/AL16–AL18 DEV/TEST: 19/19 blobs de compleció, 119/119 entrades i 8/8 auxiliars comprovats estàticament; 69 paths exactes i tots els altres fitxers de main preservats. [Certificació i límits](../../documentacio/04-casos-us/UC-007/2026-10-28-integracio-main.md) i [evidència postmerge](../../documentacio/05-proves-i-evidencies/UC-007/2026-10-28-integracio-main/README.md).

DOCUMENTAT / IMPLEMENTAT A MAIN / VERIFICAT estàticament. PROVAT conserva només les evidències locals prèvies i els seus blobs; cap nova execució en la integració. ENTORN pendent i DESPLEGAT: NO. Es manté la resta de límits de la decisió. Aquesta addenda supera la fotografia de verificació de main encara pendent de la publicació inicial, preservada més amunt.
