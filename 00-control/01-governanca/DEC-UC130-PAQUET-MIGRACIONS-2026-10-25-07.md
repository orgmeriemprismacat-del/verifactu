# DEC-UC130-PAQUET-MIGRACIONS-2026-10-25-07

Estat: reparació tècnica de l'encàrrec autoritzat, preparada per revisió; cap autorització de desplegament ni criteri fiscal nou.

Origen verificable: després de l'estat de #1315/#1318 amb dependències PAY absents i una migració incompatible, la responsable demana «Resol I si tens dubtes peeguntam» el 25/10/2026. L'encàrrec original autoritza implementar i publicar commits/PR acotades al repositori `orgmeriemprismacat-del/verifactu`; conserva la prohibició de merge, DDL operativa, flags i desplegament sense instrucció expressa.

## Reparació acordada dins l'abast

1. Reconciliar el paquet de l'owner #976 consumit per #1318 amb les fonts ja integrades a `main@175bb506144a2b13223f310a83e5a79e8eb4536f` i presents també a #1099. Promoció individual només de dependències absents, amb Git blob i SHA256 d'origen/destí; preservar els deltes existents de l'owner i els originals immutables.
2. Completar el tancament real de dependències PACK i el seu contracte de retorn PAY. Els handlers, contexts i scripts de retorn són privats del runtime PAY; no es converteixen en funcionalitat pública WEB pel fet d'estar declarats a un manifest compartit.
3. Resoldre el bootstrap de l'outbox WEB amb una migració nova que s'ordena abans del CREATE històric incompatible. Aquesta prepara les dues taules absents amb el charset/collation real de `factura.UUID_FACTURA`, validat al servidor. La migració històrica i els seus hashes registrats no es modifiquen. No es canvia la identitat de factures, les dades existents ni la col·lació de la taula fiscal pare.
4. El runner valida els prerequisits i les definicions existents abans de la nova preparació; un esquema incompatible no es reescriu ni es dóna per reparat. Es conserva el ledger de migracions, inclosa la comprovació dels hashes històrics.
5. Executar el builder/inspectors reals i el runner complet en MySQL sintètic, retirant l'exclusió antiga de la migració als tests UC130. Separar dependències de codi completes, migracions locals provades i validació real de hosting.

Alternatives descartades: copiar carpetes legacy en bloc; substituir fitxers modificats de l'owner per versions antigues; eliminar del manifest allò que falta; modificar silenciosament SQL històric o permetre hashes diferents; ometre indefinidament l'outbox a les fixtures; modificar `factura` o eliminar una FK per aconseguir un PASS.

## Traçabilitat i límits

[Dossier de reparació](../../documentacio/04-casos-us/UC-130/21-resolucio-dependencies-migracions-2026-10-25.md), inventari i proves a la mateixa PR acompanyant #1318. La validació tècnica i la revisió d'integració són independents de la validació fiscal i operativa. No s'ha autoritzat cap canvi a servidors, cap cobrament, correu o AEAT. El protocol global -05 i la fiscalitat postcobrament conserven els seus estats de revisió.
