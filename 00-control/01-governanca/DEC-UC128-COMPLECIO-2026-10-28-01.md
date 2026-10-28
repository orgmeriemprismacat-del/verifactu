# DEC-UC128-COMPLECIO-2026-10-28-01 — Completar la implementació del recorregut fiscal auditat

**Data:** 28/10/2026 (Europe/Madrid). **Estat:** ACORDADA com a encàrrec de desenvolupament.  
**Responsable:** responsable del projecte PrisMa.  
**Aprovació expressa:** «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET», després de l'auditoria UC-128 i de la publicació de la PR #1387 i de la incidència #1386.

## Abast i límits conservats

Completar el codi i la documentació necessaris per a la fase mínima fiscal del recorregut UC-128 auditat: confirmació del receptor a CURS, GRUP, PACK, REGAL i checkout compartit per receptor; autenticació, revocació de consentiment, recuperació i consum pels serveis SIF existents. Inclou els defectes de correcció malformada GRUP/PACK de #1386 i les dependències de consentiment que el mateix recorregut consumeix, sense ampliar el producte.

S'apliquen [DEC-UC128-MINIM-2026-10-16-01](DEC-UC128-MINIM-2026-10-16-01.md), [DEC-UC087-DADES-FACTURACIO-2026-10-16-01](DEC-UC087-DADES-FACTURACIO-2026-10-16.md), [DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01](DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md) i [DEC-UC088-IMPLEMENTACIO-2026-10-27-01](DEC-UC088-IMPLEMENTACIO-2026-10-27-01.md). No s'aprova una nova regla fiscal, un normalitzador postal, una política internacional, un pagament amb receptors diferents ni una revisió manual addicional.

La instrucció original de no fer **merge, desplegament, FTP, migracions de BD ni activacions de flags sense autorització expressa** continua vigent. Les verificacions natives completes i d'entorn de [#1150](https://github.com/orgmeriemprismacat-del/verifactu/issues/1150) continuen ajornades. Les regressions es preparen i les comprovacions estàtiques s'identifiquen separadament.

## Aplicació tècnica i procedència

- Completar les correccions als fronts propietaris existents: #1370 per GRUP, #1006 per PACK, #945 per CURS i les seves proves; #1182 per la portada i el comprovador documental. No introduir confirmadors ni polítiques alternatives.
- Reunir selectivament els mateixos canvis revisats a la candidata #1387 basada en `main`, amb origen i SHA de cada front. Conservar les millores de `main` que no existeixen a les branques antigues. La promoció de fitxers no equival a fusionar aquelles PR en bloc.
- Una correcció amb sessió, token, abast i CSRF vàlids revoca el nonce anterior abans de rebutjar l'acció o les dades editables. Un CSRF fals o un abast aliè no pot revocar consentiment legítim. La recuperació de peticions compartides ja iniciades conserva la petició immutable.
- Mantenir separats pagador, receptor i participant; sessions per IDPAG; límits Unicode/XML; acceptació UC-019 quan pertoqui; snapshots fiscals i ordres de pagament immutables.
- Conservar l'històric documental amb `SUPERADA PARCIALMENT PER`; revalidar qualsevol document o prova promocionats. `original/` i `codi-drive/` continuen sense modificacions.

**Alternatives descartades:** donar per resolta la incidència amb un informe; implementar una segona solució fora dels fronts propietaris; copiar les PR antigues en bloc; eliminar guards per aconseguir un PASS; considerar una prova preparada com a executada.

## Criteri de finalització i estats

[DEC-GOV-UC-DEV-2026-10-16-01](DEC-GOV-UC-DEV-2026-10-16-01.md) exigeix codi i dependències integrats a un SHA fixat de `main` per certificar **DESENVOLUPAMENT ACABAT**. Aquesta instrucció no supera aquella norma ni autoritza implícitament el merge.

Quan tots els canvis estiguin publicats en la candidata i no s'identifiquin mancances de codi dins del perímetre, l'estat serà **IMPLEMENTACIÓ COMPLETADA EN CANDIDATA / INTEGRACIÓ PENDENT**. La certificació canònica requerirà autorització expressa d'integració i la relectura del SHA resultant de `main`; no requerirà confondre-la amb proves d'entorn o desplegament.

**DOCUMENTAT / IMPLEMENTAT / PROVAT:** estat exacte, blobs, fronts i ordres al [dossier de compleció](../../documentacio/04-casos-us/UC-128/2026-10-28-complecio-implementacio.md). **VERIFICAT AL HOSTING / DESPLEGAT:** no acreditats. Els PASS històrics continuen atribuïts als seus SHA originals.
