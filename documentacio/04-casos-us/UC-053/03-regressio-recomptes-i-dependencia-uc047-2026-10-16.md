# UC-053 — Revalidació dels recomptes i integració del resum UC-047

> **REVALIDACIÓ 18/10/2026:** defecte UC053-DETAIL-COUNT-01 **corregit en branca propietària #918** pels commits `68add59d199ac25a1f13921d97935956b1c48e29` (codi) i `3cc5db9a261bd50de21d6a2da4a9cc72f4d12900` (documentació). SUPERADA PER aquests commits només l'afirmació de manca de correcció de recomptes d'aquesta fotografia històrica. Aquesta PR auxiliar s'ha rebasat sobre el HEAD propietari conservant exactament els blobs de la prova i el dossier; **NO s'ha executat encara el runner contra el HEAD corregit**. L'adaptació al resum estructurat #946, l'evidència autenticada #918→#992/#1027, les proves MySQL/CI i la UC global continuen pendents.

**16/10/2026. ESTAT: PARCIAL / NO-GO.** Addenda nova d'auditoria i prova executable, pendent que els fronts propietaris resolguin les dependències. No acredita integració a main ni reparació de dades, ni autoritza merge, desplegament, FTP, migracions o flags.

## Fonts fixades i governança

- Main: d86dbe48e24dc3156296b071f99cc0354ad4f418.
- PR #918, UC-053: 83c09190fd998131f7d7dea368efbc1c64392b7c. L'inspector propietari és sif/src/Service/LegacyDivergenceSnapshotInspector.php, blob f9200dd3b362d171d632bfbe63a19298e44653a0.
- PR #992, UC-082: 4b7e247e631d60553028d61a434d094bf7e798d, productora dels lots i dels UUID_ITEM. La correcció del replay per ordre JSON hi és en branca, no a main.
- PR #946, UC-047: 1579155deca390e8cf64db44ef6db05648faa41a, projecció de resum versionada i estat WEB estructurat, migracions no aplicades. La DEC-UC047-STATE-2026-10-16-01 està acordada i documentada en aquesta branca, però no és encara una decisió integrada a main.
- PR #997: 49e38d1521d84c2ed9323e99760f66605958e68d, reporting del worker i acceptació d'inventari.
- PR #980: 3a36a882a924dfd9f4b029fc54b73cb12f0305c0, diagnòstic CSV RECTIFICATIVA.
- PR #838: fusió confirmada a main del writer WEB.fact_rels; l'entorn no està certificat.

Consultats AGENTS.md, README, documentacio/README.md, sif/README.md, protocol DEC-GOV-2026-10-11-01, registre de decisions, dossier UC-053 00/02, fitxa i UML històrics. Els originals i la seva classificació del dossier 00 es conserven. codi-drive/intranet-actual/facturacio-comprovar-idpags.php i original/intranet/facturacio-comprovar-idpags.php comparteixen blob 9a0a9f18b64cb6b74755f69ece102f19aa5a06a9; són codi antic de diagnòstic TPV i no s'han promocionat. Una diferència respecte de l'origen no demostra un error del codi canònic.

## Recorregut real i límits

La #992 crea l'ítem existent del lot completat. La #918 consulta l'evidència congelada, comprova la versió, rellegeix dues fonts SIF/WEB amb transaccions de només lectura, i permet RECHECK o RECOVER_SUMMARY estrictament delegada a #946. Un intent durable precedeix qualsevol recuperació; dues lectures i un event terminal a SIF precedeixen RESOLVED. Fallada de lock, versió, abast, recuperació, estat econòmic, servidor o doble lectura deixa PENDING o bloqueja l'acció. Un rebut idempotent antic no és una relectura nova. RESOLVED no tanca el lot UC-082 ni la incidència global, i no acredita drets acadèmics, transport AEAT, custòdia PDF ni liquidació bancària.

El resolutor no crea factures, càrrecs, devolucions, PDF/XML, correus ni registres AEAT. SIF continua sent l'autoritat fiscal/econòmica. Els casos compartits, canviats, rectificats o sense identitat no es poden reparar per inferència.

## Defecte de resum detallat: propietat #918

Amb detail_version=1, LegacyDivergenceSnapshotInspector::inspect() afegeix ítems per UUID de factura sol·licitat absent, ID d'inscripció sol·licitat absent i WEB.fact_rels amb factura SIF absent. Cada branca incrementa immediatament el comptador, i el bucle final torna a comptar tots els ítems. Això dona, per exemple, un ítem SIF_INVOICE_NOT_IN_SNAPSHOT però summary[SIF_INVOICE_NOT_IN_SNAPSHOT] igual a 2. És un defecte de recompte diagnòstic deduït estàticament dels bytes de la #918; no és evidència de cobrament o factura duplicats.

El fitxer nou sif/tests/Contract/uc053_detail_summary_contract.php estableix cinc casos sintètics: control FULL deslligat, factura sol·licitada absent, inscripció sol·licitada absent, enllaç WEB cap a factura absent i scope incomplet. Comprova que el resum sigui el recompte exacte dels codis d'ítems, que no muti l'entrada i que uc053_complete romangui false. Exit 0: criteri superat; exit 1: regressió; exit 77: inspector #918 no disponible, NO EXECUTAT.

**Propietari de la correcció:** #918. Recalcular el summary una única vegada després de completar els ítems, o retirar els increments anticipats, conservant els contractes i hashes FULL/RELATIONS_ONLY. Aquesta PR auxiliar no edita l'inspector ni replica un servei.

## Dependència de resum UC-047: divergència legítima

El PdoLegacyDivergenceSource de #918 extreu summary_markers del camp inscripcions.OBSERVACIONS; l'inspector espera exactament un marcador per UUID amb l'estat de cobrament vigent SIF. En canvi, #946 manté les notes com a històric i projecta l'estat actual a WEB.sif_legacy_summary_state, amb historial i revisió creixent. Una seqüència legítima PENDING, PARTIAL, PAID pot deixar diversos marcadors antics. El diagnòstic actual pot emetre falsament SUMMARY_MARKER_DUPLICATE o SUMMARY_STATE_CONFLICT malgrat la projecció estructurada correcta.

**Correcció dependent i no implementada aquí:** acordar al front #918, coordinat amb #946, la lectura autoritativa de l'estat WEB versionat; validar pertinença per UUID_FACTURA/SOURCE_TYPE/SOURCE_ID, revisió, historial i estat actual SIF; definir un fallback conservador quan encara no s'hagi migrat, sense tractar notes antigues com a estat corrent, sense esborrar-les i sense executar recuperacions redundants. La política econòmica de famílies compartides, rectificatives, múltiples factures i reemborsaments continua pendent; no inventar aprovació fiscal.

## Classificació del lot i documents

| Àmbit | Classificació |
| --- | --- |
| Nova prova Contract/uc053_detail_summary_contract.php i aquest dossier 03 | Additius en branca auxiliar, sense col·lisió amb paths de #918/#992/#946/#997/#980 |
| Inspector, servei, font PDO, store, CLI, dossiers 00 i 02 | Implementats a #918; pendents de promoció, no integrats |
| Batch UC-082, resum UC-047, worker WEB i diagnòstic CSV | En altres PR propietàries; pendents de promoció, no substituïts |
| LegacySyncService, LegacySyncRepository i reconcilador TPV a main | Ja consolidats per altres UC; no són el recorregut UC-053 complet |
| Fonts codi-drive i original | Referència històrica intacta; no promocionades |
| Atribució econòmica compartida, fonts sense identitat, tancament de lot | PENDENT de decisions, codi i proves al domini propietari |

**SUPERADA PER aquest complement, exclusivament pel que fa a la fotografia del codi:** l'afirmació històrica del dossier 00 que no hi ha cap servei UC-053 a cap branca. N'hi ha un de parcial a #918, sense integració a main. Es conserva íntegre el dossier històric i no se superen les seves restriccions operatives.

## Proves i gates

- PASS: sintaxi del nou PHP amb php -l al contenidor local.
- NO EXECUTAT (exit 77): execució del runner local sense checkout de #918; no s'ha verificat cap dels cinc casos contra aquell fitxer.
- Revisió ESTÀTICA: doble recompte i discrepància potencial amb resum versionat localitzats per lectura del codi SHA indicat. No s'ha fet passar això per un FAIL d'execució.
- NO EXECUTAT: MySQL/InnoDB, dues connexions reals, concurrència/locks, API/panell, autenticació i rols reals, CI global, DEV/PRE, dades reals, Redsys, SMTP, AEAT, PDF, migracions i desplegament.

Els resultats de proves ja escrits en les PR #918/#992/#946/#997/#980 no són una reexecució d'aquest nou lot. Abans de GO cal integrar els contractes per ordre autoritzat, corregir els dos defectes als fronts propietaris, executar el test exacte sobre #918 i tots els runners de compatibilitat i completar proves d'entorn. **UC-053 continua NO-GO.**
