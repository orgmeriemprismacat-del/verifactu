# EXEC-UC035-AUDITORIA-2026-10-28-01 · Auditoria i consolidació de la consulta fiscal

> **SUPERADA PARCIALMENT PER** [EXEC-UC035-DESENVOLUPAMENT-2026-10-28-02](EXEC-UC035-DESENVOLUPAMENT-2026-10-28-02.md) quant a les limitacions del primer lot: cerca, detall, paginació, cadena global, exportació de consulta, consolidació additiva del manifest i descoberta. Aquest registre es conserva íntegre com a històric; no es mantenen aquelles mancances com a estat actual de v2.

**Data:** 28/10/2026, Europe/Madrid. **Origen:** encàrrec exprés de la responsable en el nou xat d'auditoria: «Auditar el UC-035 del recorregut i deixar resolta, quan sigui possible, la consolidació del codi i la documentació necessaris. No limitar-se a redactar un informe o un pla.»

## Autorització i estat de la decisió

**ACORDAT quant a l'encàrrec:** auditar main/decisions/dossiers/PR, comparar canònic–codi-drive–original, implementar els buits no coberts per altres fronts, documentar, executar proves disponibles i publicar PR/commits. **Prohibició expressa:** merge, desplegament, FTP, migracions de BD i activacions de flags sense autorització posterior.

És traçabilitat d'execució del contracte de consulta existent, no una aprovació fiscal nova. Les concrecions tècniques de la candidata queden sotmeses a revisió de la PR. No es pressuposa una auditoria anterior ni s'hereten PASS de revisions històriques.

## Problema i criteri aplicat

A main `ebc252d5fbe687741405b14262c1feddb821b272`, les integracions #1297 i #1340 ja aporten el read-model de cua i els controls UC009/054/077. El detall per queue_id no és la història fiscal d'una factura i no demostra verificació de cadena.

S'afegeix una consulta per UUID amb història completa dins de límits explícits, predecessor global, comprovacions locals/Huella separades, resposta AEAT individual, auditoria confirmada i subvista inactiva. Reutilitza les fronteres compartides i no canvia cap grant ni política de retry. Es preserva `SENT != ACCEPTED` i la política terminal UC077 integrada.

L'abast de verificació és `INVOICE_AND_GLOBAL_NEIGHBOURS`, sempre `full_chain_verified=false`. El lector no certifica recepció remota ni integritat de tota la cadena. La lectura només afegeix les traces de seguretat i accés; no modifica negoci ni genera notificacions.

## Alternatives descartades i dependències

- Copiar el panell de codi-drive per sobre de main: eliminaria adaptacions posteriors.
- Canviar el read-model/JS/bridge compartits que ja porten altres PR: implementació competidora no autoritzada per l'encàrrec.
- Tractar queue_id com tota la història o verificar només veïns de la mateixa factura: correlació incorrecta.
- Tornar a activar rutes retirades, donar permisos operatius a l'auditor o reemetre per recuperar una lectura: fora del contracte.
- Fer passar proves SQLite/DOM/loopback per MySQL, navegador real o hosting: evidència insuficient.

El manifest PAY compartit i l'enllaç des del panell existent es deixen com a dependències concretes dels seus fronts. La sonda reprodueix dos errors de respostes tardanes al JS compartit; es versiona la prova i no una implementació alternativa d'aquell panell.

Cerca global/exportació, verificació exhaustiva de cadena i eventual abast d'auditor extern continuen pendents de codi o definició. No s'afirma una aprovació implícita d'aquests objectius.

## Històric i verificacions ajornades

Les dues fonts UC035 de `documentacio-pendent-validacio/` es conserven; només s'hi afegeix **SUPERADA PARCIALMENT PER** el dossier revalidat quant a rutes, codi, noms de columna i proves. Els requisits no implementats continuen visibles.

Es preserva l'ordre de la responsable de 26/10 registrada al dossier UC077/08: completar compra, pujar ella el codi i facilitar accés posterior. No es tornen a demanar credencials ni s'executa l'entorn ajornat.

## Traçabilitat i estats separats

[Dossier UC035](../../documentacio/04-casos-us/UC-035/README.md), [auditoria/procedència](../../documentacio/04-casos-us/UC-035/01-auditoria-consolidacio-2026-10-28.md) i [proves/límits](../../documentacio/04-casos-us/UC-035/02-proves-configuracio-2026-10-28.md).

- DOCUMENTAT: aquest registre, dossier i manifests.
- IMPLEMENTAT: delta de candidata publicable; estat efectiu de branca/PR segons GitHub.
- PROVAT: només les execucions registrades amb hashes al manifest d'evidència.
- VERIFICAT AL HOSTING: no, ajornat expressament.
- DESPLEGAT: no. Flags/configuració operativa, permisos i dades no modificats.

La UC no es declara acabada per haver completat aquest encàrrec d'auditoria.
