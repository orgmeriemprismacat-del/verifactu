# Estat real del paquet i correcció d'abast — 29/10/2026

**Actualització posterior a l'auditoria:** [procediment consolidat08 i evidències](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). Es manté la manca de certificació global. Les limitacions R/payment_date atribuïdes a e5de27f5 més avall queden **SUPERADES per a la ref propietària revisada335c85c7**, que ja les implementa; no equival a integració a main, importació autoritzada o prova material. Les xifres de còpia següents són del tall anterior i la seva política de dates; no substituir-les per recomptes d'una altra política sense indicar-ho.

**No està certificat com a paquet global complet ni lliure d'errors.** Les proves
acrediten els casos executats; la classificació de totes les columnes no acredita
conciliació material ni absència d'errors. Aquest estat preval sobre una lectura
de «tot implementat i sense omissions» dels resums anteriors de #1410.

## La intranet antiga queda fora

`gestio.intranet` pertany a una intranet antiga que no forma part d'aquest circuit.
No té relació amb `intranet_prisma` ni `intra_dev`. La seva inclusió com còpia amb
password inert al tall7bdf8cbc era un error d'abast. Ara queda EXCLUDE, sense cap
destí de dades: el productor no l'accepta ni amb mapes de PK antics i el runner
refusa paquets que la incloguin abans de connectar. No s'esborra una taula antiga
preexistent. Les fonts i derivacions INTRA correctes es mantenen independents.

La matriu conserva 95 taules/903 camps inventariats: 82 COPY, 3 COPY_AND_DERIVE
(les tres fonts ACL d'INTRA), 1 OWNER_HANDOFF, 2 REVIEW i 7 EXCLUDE.
Les 44 divergències artificials de credencials d'aquella taula desapareixen:
queden **979 divergències actives**, amb les mateixes 3.059 candidates de dades.

## Factures: preparació i conciliació no equivalen a importador complet

Implementat i assajat:

- Conciliació tècnica dels identificadors originals amb els documents i relacions
  SIF existents, mitjançant el codi propietari de #870.
- Paquet privat amb els 24 camps originals, les relacions disponibles i els arguments
  exactes de l'adaptador existent, sense construir un segon importador.
- Preservació de totes les factures actuals; cap emissió/importació fiscal executada.

Pendents concrets al codi propietari revisat a e5de27f5:

- **Sèrie R històrica:** `HistoricalInvoiceLegacyPayloadAdapter.php:138-144` bloqueja
  la importació perquè no es reconstrueix l'enllaç/mode de `factura_rectificacio`.
  La font aportada conté **436 factures R** i 64.036 A. Aquest és un límit funcional
  que no es resol només omplint un flag d'aprovació.
- **data_pagament:** l'adaptador construeix l'array a :195-215 sense passar aquest
  camp a `payment_date`; el builder l'admet (:83-86) i el repositori pot persistir-lo
  (:72,105). El paquet original el conserva, però la propagació a SIF resta pendent
  de resolució/validació al propietari. No implica crear cap cobrament.
- Falta evidència independent d'emissor, destinatari, imports/línies i document.
  `facts_rels` original és buit; no s'infereixen drets de totes les matrícules d'un grup.
- Les 64.472 entrades continuen no elegibles. El reconciliador tècnic conserva
  `eligible_for_import=false`, `ready_for_import=false` i `fully_reconciled=false`.

El pipeline #1410 exporta/valida material; no invoca el servei d'importació. El
propietari #870 continua independent i aquí no se substitueix amb un writer nou.

La PR propietària ha avançat a `2b9c47a6` amb una auditoria documental nova;
comparada amb e5de27f5, no canvia el codi de l'adaptador. Hi confirma 17 numeracions
D d'arxiu aprovades. Una discrepància numèrica no prova absència: la conciliació ha
de prioritzar l'ID d'origen i UUID i revisar les aliases, sense reimportar-les.
L'informe propietari compta 495 files sense vincle SIF; les antigues 499/494
responen a altres comparadors i no s'han de presentar com factures noves a crear.

## Què s'ha provat i què no

S'han reconstruït estructures i provat còpia, divergències, represa, readback i
preparadors complexos en esquemes locals. La prova incremental publicada utilitza
**81 files preexistents de mostra**, no tots els registres del destí. Només aplica
les taules sense conflictes i manté la resta en revisió.

Continuen pendents la resolució dels registres divergents, nou camps ACL anòmals,
la prova comercial de PACK/USOC/història temporal, els consumidors amb connexió
WEB/GESTIO incorrecta i els gates SIF. No es presenten com errors descartats pel
nombre de proves. Els snapshots que prohibeixen backfill històric queden protegits;
això és una regla de preservació, no una autorització per inventar història.

Els reports del pipeline inclouen `full_package_certified_complete=false` i els
límits UC011 vinculats al SHA de l'adaptador revisat. **Cap SQL a DEV/PROD, ledger
manual, cobrament, factura/hashes fiscals nous, desplegament o merge executats.**

[Matriu actual](MIGRACIO-MATRIU-TAULES-CAMPS-2026-10-29.md) ·
[Procediment i scripts](MIGRACIO-CLASSIFICACIO-I-PROCEDIMENT-2026-10-29.md) ·
[Reafirmació d'abast](../../00-control/01-governanca/EXEC-MIGRACIO-INTRANET-ANTIGA-FORA-CIRCUIT-2026-10-29-04.md).
