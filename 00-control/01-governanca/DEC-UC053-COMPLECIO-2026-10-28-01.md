# DEC-UC053-COMPLECIO-2026-10-28-01 · Completar el desenvolupament d'UC-053

**SUPERADA PARCIALMENT PER [DEC-UC053-INTEGRACIO-2026-10-28-01](DEC-UC053-INTEGRACIO-2026-10-28-01.md):**
la responsable autoritza integrar UC-053 a main si el desenvolupament és complet.
Aquesta superació afecta només la prohibició de merge; la resta de límits i
el tall històric d'aquesta decisió es conserven.

**Data:** 28/10/2026. **Estat de la instrucció:** ACORDADA expressament per la responsable.
**Font d'aprovació:** continuació de l'encàrrec d'auditoria i consolidació del mateix fil:
«completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET».
**Publicació:** [PR #1393](https://github.com/orgmeriemprismacat-del/verifactu/pull/1393), candidata de desenvolupament.

## Context i abast autoritzat

L'auditoria inicial va publicar `e4acc336c2cbd0e20800b57f22cd224b51ecba80` i
l'addendum `d64c3d53523eb74f05f19a2d58a314bee588acd2`, amb una correcció focal
del consumidor canònic i pendents de desenvolupament identificats. La nova
instrucció demana resoldre també aquests pendents dins el recorregut UC-053 i
les seves dependències necessàries. No autoritza limitar el lliurament a un informe.

Continuen vigents les prohibicions expresses de l'encàrrec: **sense merge,
desplegament, FTP, migracions de BD ni activacions de flags**. La implementació
es publica a la mateixa candidata; no es dona per integrada a `main`.
El SHA de `main` revisat és `ebc252d5fbe687741405b14262c1feddb821b272`.
La reconsulta abans de publicar observa `673c94ab332e6495ce823fa0c101b76b0896b46b`,
amb la integració independent d'UC-128. La candidata es compon sobre aquest nou
SHA, preservant-ne els canvis i afegint la secció UC-053 al registre actual.
Cap autorització específica de merge d'UC-128 s'estén a aquest lliurament.

## Regles vigents aplicades

1. DEC-UC082-IMPLEMENTACIO-2026-10-27-01 i DEC-UC082-INTEGRACIO-MAIN-2026-10-27-02:
   un sol ledger canònic `SIF_LEGACY / WEB / LEGACY_ENROLLMENT`. L'ampliació
   `UC082-ENROLLMENT-3` conserva la lectura, els hashes i els replays de V2;
   no migra ni confon el ledger històric `LEGACY_IDENTITY` de #918/#992.
2. DEC-UC047-STATE-2026-10-16-01: el resum vigent es prova amb estat, historial,
   revisions i journal/checkpoints; les notes no acrediten l'estat actual.
   Esquema absent, parcial o prova ambigua manté la causa pendent.
3. La reparació executada des d'UC-053 continua limitada al resum elegible d'UC-047.
   Les discrepàncies d'origen, fiscals o econòmiques es diagnostiquen i deriven
   a les UC propietàries, amb incident UC-081 i prova immutable. Una referència
   introduïda per l'operador no acredita que la correcció s'hagi executat.
4. S'amplien la lectura i la investigació sobre el comparador existent, sense
   recrear factures, càrrecs, devolucions, documents, comunicacions o altes acadèmiques.
   No s'aprova cap regla fiscal nova. La validació fiscal dels casos reals continua
   on l'exigeixen les UC propietàries.
5. Es composen els blobs publicats necessaris dels fronts #918, #980 i #997,
   amb procedència i proves; no es creen versions competidores de les seves correccions.
   `original/` i `codi-drive/` es conserven sense canvis.

## Alternatives i criteri de lliurament

Es descarten copiar les branques antigues en bloc, validar el resum a partir de
notes i reconstruir l'atribució dels pagaments compartits sense prova. Per a
històries econòmiques complexes, una causa de revisió amb servei propietari
és el resultat correcte; no s'inventa un `MATCH` ni un `RESOLVED`.

El dossier [UC-053/08](../../documentacio/04-casos-us/UC-053/08-desenvolupament-complet-candidata-2026-10-28.md)
vincula els criteris revalidats al codi, proves i límits. **DESENVOLUPAMENT COMPLET
EN CANDIDATA** identifica el perímetre implementat i publicat. D'acord amb
DEC-GOV-UC-DEV-2026-10-16-01, la certificació del codi integrat s'haurà de referir
al SHA de `main` que eventualment incorpori aquesta candidata, després d'una
autorització de merge separada. Les proves d'entorn ajornades no es converteixen
en codi absent ni en proves executades.

**SUPERADA PER aquesta continuació**, només per al delta desenvolupat i publicat:
la qualificació de pendent de desenvolupament dels gaps de resum versionat,
pont WEB/detall econòmic, investigació/derivació i declaració de runtime del tall
UC-053/06. Es conserva íntegre aquell tall, incloent els seus SHA, resultats i
límits. No se superen els pendents d'integració, configuració, dades, entorn o
validació fiscal de les UC correctives.

## Estats independents

| Dimensió | Significat en aquest lliurament |
| --- | --- |
| DOCUMENTAT | Dossier, matriu, procedència, rutes, dependències i proves versionats amb el codi. |
| IMPLEMENTAT | Delta complet del recorregut en la candidata #1393, codi `8c615767c5bd233db3850072ac8f6c1d7de2e90f`; el `main` observat és `673c94ab332e6495ce823fa0c101b76b0896b46b` i UC-053 encara no hi està integrada. |
| PROVAT | Només les execucions locals i límits consignats a l'evidència final. |
| VERIFICAT EN ENTORN | NO EXECUTAT: SSO/HTTP real, MySQL, grants, fixtures d'entorn i recuperació entre servidors. |
| DESPLEGAT | NO. Cap autorització de desplegament o activació es deriva d'aquesta instrucció. |
