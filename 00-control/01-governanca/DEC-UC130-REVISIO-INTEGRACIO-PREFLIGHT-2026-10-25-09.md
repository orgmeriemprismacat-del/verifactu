# DEC-UC130-REVISIO-INTEGRACIO-PREFLIGHT-2026-10-25-09

Estat: continuació tècnica de l’encàrrec autoritzat, preparada per revisió. No canvia cap criteri de negoci o fiscal i no aprova el protocol -05 per al hosting.

## Origen i límit

La responsable confirma que la llista d’espera queda ajornada i demana continuar amb la resta. Després de consultar l’estat actual de connexions de l’entorn —cap accés privat a hosting configurat—, respon expressament «Continua amb la preparació local; connectarem DEV després». L’abast executable és la revisió i reparació de codi, les proves locals i la preparació revisable de la integració i de l’acceptació posterior DEV. L’encàrrec original autoritza commits/PR acotades al repositori, sense merge ni actuacions operatives.

## Reparacions i assaig de revisió

- Acotar tant l’espera de locks de fila com la de metadades WEB/INTRA durant una confirmació que ja reté el mutex SIF, restaurant els valors de sessió. Un timeout/deadlock ha de fallar sense aplicar membres/preus, amb resposta de servei indisponible; no es canvia la regla del primer cobrament.
- El preflight de només lectura ha de contrastar el server_uuid real de lector SIF i owner, mantenir PDO i identitats separades i no avaluar mai el PHP privat per descobrir secrets. El runtime ja exigeix aquest servidor compartit; es corregeix una mancança del diagnòstic.
- Assajar la reconciliació del delta UC130 de #1318 amb la branca propietària #1099 en un arbre local aïllat. Preservar els contractes actuals GRUP de #1099 i els guards/imports estrictes necessaris del consumidor; registrar resolucions i provar-les. Cap retarget, merge de PR o reescriptura dels fronts propietaris per silenciar conflictes.
- Mesurar el cost del protocol global en un MySQL sintètic acotat, distingint correcció, contenció local i acceptació de càrrega real. Un benchmark local no aprova la càrrega del hosting.
- La revisió fiscal tècnica conserva les polítiques aprovades, els documents immutables i els owners. Els punts fiscals pendents es documenten amb exemples i no s’aproven per deducció.

Alternatives descartades: interpretar mergeable de #1318 sobre #976 com a compatibilitat global amb main/#1099; triar our/theirs en bloc; ampliar permisos del lector; confiar només en el nom sif_dev per identificar servidor; deixar una espera MDL sense límit; atribuir PASS a Actions que no han executat passos.

## Traçabilitat

Base main `175bb506144a2b13223f310a83e5a79e8eb4536f`, #1315 `8f7c49766acf0c1ea45522c6a5a39a377bcc7893`, #1318 `db2767a536730a82b06190e569e83c56f39a90d8`, #976 `cc78ab8038091a57aabd55bfd0ee62a2570aa3f6` i #1099 `701d17a22eb9cf5f3315e412dcbe052151b95132`, reconsultats. [Dossier23](../../documentacio/04-casos-us/UC-130/23-revisio-tecnica-integracio-local-2026-10-25.md) i [revisió fiscal tècnica24](../../documentacio/04-casos-us/UC-130/24-revisio-contracte-fiscal-2026-10-25.md) registraran els resultats i límits verificats.

No hi ha autorització de merge, DDL/grants al hosting, flags, FTP, correu, banc, AEAT o desplegament. La UC115 i les 17 proves UC107 ajornades mantenen el seu abast anterior.
