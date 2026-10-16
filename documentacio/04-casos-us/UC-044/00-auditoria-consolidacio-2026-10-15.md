# UC-044 — Auditoria i consolidació selectiva de fact_rels / origen legacy

**Data:** 15/10/2026. **Main revisat:** 6f72def5b5b638e0582733a174190da7717bd9c6. **AGENTS.md:** c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3. **Estat:** PARCIAL / NO-GO manteniment. Sense merge, DDL, dades, FTP, desplegament, flags o activació fiscal.

## Governança i procedència

- Registre vigent de decisions: blob 088fe59cccbf3d1bdc1db92927956c9ff2f41dad; protocol 11/10: blob cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da. Una proposta no és aprovació. No modificar vies fiscals antigues ni confondre DOCUMENTAT, IMPLEMENTAT, PROVAT i DESPLEGAT.
- Fitxa històrica documentacio-pendent-validacio/06-fitxes-funcionals/uc-044.md (blob 287570db17b8c99ea87e711857b2eb7470f0868a) i UML històric uc-044-consultar-mantenir-fact-rels-origen-legacy.md: disseny estructurat, **no prova d'execució**. Es conserven com a antecedents, no promoció directa.
- El contracte documentacio/05-bases-de-dades/CONTRACTE-WEB-FACT-RELS-GRUP-FACTURA-SIF-2026-10-11.md (blob 70acd2c83f01c71502e7bf79c6e4b9082e73fef8) incorpora avís **SUPERADA PER matriu P1 14/10** pel que fa a l'afirmació antiga «migració WEB encara no feta». Segons la responsable, el dump del 13/10 ja és poblat. Sense lectura d'aquestes files no s'acredita conciliació ni writer nou.
- [#190](https://github.com/orgmeriemprismacat-del/verifactu/pull/190) i [#191](https://github.com/orgmeriemprismacat-del/verifactu/pull/191): MERGED (família de rectificatives, lectura, visibilitat). [#838](https://github.com/orgmeriemprismacat-del/verifactu/pull/838): OPEN/DRAFT, head a34ace7af463409bf9fb43616672c80bd8edb37b; **writer/outbox WEB–SIF no integrats**, no duplicar-los. [#876](https://github.com/orgmeriemprismacat-del/verifactu/pull/876): OPEN/DRAFT, head 6548c44983e7bc920a0082c4233a1e3da2f8b3fc, lector UC-007 no duplicat.

## Recorregut real contrastat

1. **Emissió SIF:** InvoiceService.issueInvoice -> InvoiceRepository.createInvoiceGraph -> factura, factura_linia, factura_registres, fiscal_queue i sif.fact_rels. InvoiceRepository.insertRelations (blob a376bde31c6cbc6075d25fbfd3fd0ece0fcf828a) **sí assigna ID_FACTURA_LINIA** quan hi ha una única línia de la mateixa clau SOURCE_TYPE/SOURCE_ID. Si manca o és ambigu queda NULL. L'afirmació general de l'UML antic «mai l'omple» queda **SUPERADA PER** el codi de main.
2. **Consulta:** InvoiceReadRepository.findRelations/findResolvedRelations (blob f6760847ad4fbcb918afe56bae35c1cf2f7c91e1) consulta les relacions directes i hereta el context històric d'origen de la factura rectificada **sense inserir noves relacions**. InvoiceQueryService/UC-007 i document UC-080 tenen política d'autorització per objecte. RECTIFIES i VISIBLE_ALUMNE no són permisos; un grup de factura tampoc certifica propietat individual o dret al PDF.
3. **Sincronització posterior SIF→llegat:** LegacySyncService.syncAfterSifSuccess (blob 3e01a8825cdf8a112e970a2f8e08b65e86dfcd07) filtra INSCRIPCIO/REGAL. LegacySyncRepository.syncInscripcioSummary (blob 050ebcdca74bce47325087e8c79c947176bea3ed) conserva FACTURA_RELACIONADA prèvia amb COALESCE i només concatena nota SIF si LOCATE(UUID,OBSERVACIONS)=0. **Correcció de la documentació històrica:** repetir exactament el mateix UUID normalment NO duplica la nota. Encara no verifica rowCount ni repara valor previ contradictori amb prova/auditoria, i no s'ha d'utilitzar una actualització cega com a reparació. Les projeccions de pagament GRUP/PACK tenen altres locks/guards i queden intactes.
4. **Pont de grup WEB:** web.inscripcions.FACTURA_RELACIONADA agrupa inscripcions; web.fact_rels vincula grup↔UUID document; sif.fact_rels representa origen/matrícula/línia fiscal. No són esquemes intercanviables ni justifiquen INSERT SELECT * o UNIQUE(FacturaRelacionada) indiscriminat. WebSifInvoiceBridgeReadService/Planner són preview històric DEV UC-011, no el writer de factures noves. #838 proposa outbox postcommit, reintents i worker: no afirmar VERIFICAT ni duplicar una emissió fiscal si fallava la projecció WEB.
5. **Divergència / error:** si una font falta, el seu estat és incert o els valors són contradictoris, retornar REVIEW_REQUIRED sense cap UPDATE a factura, registres, hash chain, pagament, AEAT o inscripcions. Manteniment UC-044 i reconciliació UC-082/053 necessiten encara actor, autorització, motiu, snapshot i comparabilitat temporal, pre/post, event append-only, idempotència, lock, relectura i incidència. No s'ha identificat una orquestració executable completa que ho compleixi. UC-074 classifica afectació fiscal real; UC-002/056 diners; UC-055/080 documents; UC-058 notificacions i outbox. Aquest lot no envia correus.

## Promoció i classificació per fitxer

| Ruta/element | Estat contrastat |
|---|---|
| sif/src/Repository/InvoiceRepository.php | JA CONSOLIDAT; #838 el toca en draft. No modificar. |
| sif/src/Repository/InvoiceReadRepository.php | JA CONSOLIDAT; lectura directa i rectificada. |
| sif/src/Service/LegacySyncService.php i Repository/LegacySyncRepository.php | CONSOLIDACIÓ PARCIAL existent; no és un mantenidor UC-044 aprovat. No restaurar legacy. |
| sif/src/Service/WebSifInvoiceBridgeReadService.php i WebSifInvoiceBridgePlanner.php | CONSOLIDAT com a preview UC-011; planner també en #838. |
| sif/src/Service/FactRelationAuditPolicy.php | **NOU:** diagnòstic pur conservador, no dóna permisos ni autoritza reparació. |
| sif/scripts/inspect-fact-relations-uc044.php | **NOU:** CLI restringida a DEV, SELECT SIF/WEB i sortida només amb codis i recomptes. |
| sif/tests/run-uc044-fact-rels-no-db.php | **NOU:** regressions unitàries offline. |
| intranet/alumnes-factura.php | JA CONSOLIDAT amb gates; blob 97ce48992fe4a09a783cab3248e2b7ba24ef2ab2. |
| codi-drive/intranet-actual/alumnes-factura.php | SUBSTITUÏT: blob 46c272b09ac4a0cd288e5c31d1dcf4ae208fa4cc, menys gates que main. |
| original/intranet/alumnes-factura.php | IMMUTABLE: blob ce505f9bf1e61ae46cac804a5a69fdbe8d18e5c9, no promocionar escriptures velles. |
| Writer/outbox/worker WEB–SIF #838 | PENDENT D'INTEGRACIÓ al seu front; cap competidor aquí. |
| Servei de reparació amb aprovació + reconciliation_run/item | PENDENT D'IMPLEMENTACIÓ I DE DECISIÓ sobre polítiques, no inferir completitud d'una taula o classe. |

## Contracte del diagnòstic nou

**Entrada CLI:** UUID de factura, connexions SIF i WEB separades i de només lectura. L'operador ha d'executar-la amb credencials SELECT-only en DEV (mai cap usuari públic). Comprova l'entorn i DATABASE(): literalment sif_dev + web_dev, i límits de volum. Utilitza el repositori existent per obtenir relacions directes i resoltes, WEB.inscripcions per les matrícules explícites i WEB.fact_rels pel UUID documental. No fa inferència d'una matrícula a partir només del grup.

**Sortida:** REVIEW_REQUIRED sempre, ready_for_write=false, payment_authorized=false, fiscal_mutation_authorized=false, individual_invoice_access_authorized=false i cross_database_atomic_snapshot=false. Empara fonts faltes, conflictes SIF/WEB, línia directa no determinada, links duplicats/no verificats i projecció pendent. NO_CONFLICT_IN_PROVIDED_SNAPSHOTS indica només que la mostra no té aquests conflictes; **mai certificació**. Si falla un SELECT, la BD, l'esquema o qualsevol prerequisit: resposta genèrica UC044_READ_PREVIEW_UNAVAILABLE, exit 2, sense mostrar identitats, SQL ni secrets.

**Límits explícits:** no captura un snapshot distribuït atòmic, no detecta tots els grups reutilitzats entre ANY/ENTITAT, ni l'autenticitat fiscal d'un document, ni aconsegueix autorització per objecte, ni escriu reconciliation_item, ni comprova recuperació de #838. Pot llegir diverses files abans de detectar límit; exigir entorn acotat i avaluar paginació/temps. El resultat és només triatge operatiu, no reparació.

## Proves / acceptació

| Comprovació | Estat |
|---|---|
| php -l dels 3 PHP nous | **PASS** (PHP 8.4.24 local) |
| php sif/tests/run-uc044-fact-rels-no-db.php | **12 PASS / 0 FAIL** local |
| Variants pures: dues matrícules/una factura, agrupador conflictiu, WEB absent, pont pendent, línia NULL, original/rectificativa, duplicats, snapshot incomplet, IDs invàlids, UUID aliè, resultat determinista, múltiples DS_ORDER | **PASS** |
| CLI amb MySQL real, permisos SELECT-only i parella de BD DEV | **NO EXECUTAT** |
| HTTP/autenticació externa i autorització de PDF | **NO EXECUTAT** |
| #838 concurrent, writer idempotent, migracions i dades reals | **NO EXECUTAT / PR DRAFT** |
| AEAT, FTP, SMTP, PRE/PROD, activació de flags | **NO EXECUTAT** |

**Config/dades posteriors:** revisar esquemes reals i permisos dels usuaris separats; mostrar només recomptes/redacció segura; comparar grups entre ANY/ENTITAT i fonts de la migració 13/10; provar falta de connexió WEB, rectificatives múltiples i divergències temporals; validar exactament la càrrega de web.fact_rels amb el writer #838 sense crear una segona factura; completar run/item i política d'aprovació de reparació abans de cap manteniment actiu.

**Estat final:** DOCUMENTAT al dossier; IMPLEMENTAT en branca un diagnòstic additiu read-only; PROVAT local amb proves pures i lint; E2E/ENTORN NO VERIFICAT; DESPLEGAT NO. **UC-044 NO ACABADA.**

## GitHub Actions del head publicat — evidència posterior

A la publicació inicial del head a57f8a20c8ca62c40ea068b0e67b6f10aa688dc2 es detecten **9 workflows amb conclusion=failure** (i 10 jobs fallits). Es consulten **els 10 jobs** amb l'API de passos: **cap exposa steps**. Això és un **FAIL de CI real, però NO prova d'un error de PHP o MySQL reproduït**, perquè no consta cap pas que s'hagi executat. La causa precisa (assignació de runner, infraestructura, configuració o un altre motiu) és **PENDENT DE DETERMINAR**. No marcar checks verds ni utilitzar aquests workflows com a proves de codi. Els 12 PASS locals de PHP i tres lint PASS són una evidència independent, d'abast pur/offline. Després d'aquest annex cal tornar a comprovar el CI del head final, sense pressuposar que el canvi documental resol el problema.


## Addenda de reconciliació 16/10/2026 — sense fusió ni activació

- Nou tall de comparació: `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`; #930 partia de `6f72def5b5b638e0582733a174190da7717bd9c6`. Comparació prèvia al canvi: branca UC-044 **5 ahead / 12 behind**. Els quatre fitxers exclusius de #930 no solapen directament amb els fitxers de #838; aquesta dada no constitueix una rebase ni certificació de mergeability.
- **SUPERADA PER aquesta addenda:** l'afirmació anterior que #838 encara és OPEN/DRAFT o no integrada. #838 és **MERGED**, commit `9539fa74eddb3e400434df3e6d68ed56f3698fe5`, el 15/10/2026 23:26:27 UTC. Writer/outbox/worker integrats a main, però desplegament, migració i execució amb MySQL real **no acreditats**. No confondre dump històric poblat del 13/10 amb projecció postcommit de dades noves.
- **Correcció diagnòstica de la present PR:** `FactRelationAuditPolicy` ara assenyala `MIXED_SIF_GROUP_EVIDENCE` quan un mateix SOURCE_ID apareix amb grup NULL i grup conegut, independentment de l'ordre. Només classifica evidència; `REVIEW_REQUIRED`, prohibició d'escriptura fiscal/pagaments i restriccions d'accés es mantenen. Test pur afegit sobre ambdós ordres. Aquesta correcció **no** implementa reparació automàtica.
- Estat: codi de diagnòstic i proves **EN BRANCA**, sense promoció a main; manteniment auditat i autoritzat amb run/item, relectura i recuperació **pendent**. No executar DDL, FTP, workers, flags ni afectar original/codi-drive. Contrastar CI i tests de l'HEAD final, no reutilitzar PASS del tall anterior.


### Addenda de frontera de permisos — 16/10/2026
L'inspector CLI no utilitza més `ConnectionFactory::make($config)`, perquè les credencials generals `SIF_DB_*` poden disposar d'escriptura. Exigeix ara les variables privades independents `UC044_SIF_READ_DSN`, `UC044_SIF_READ_USER`, `UC044_SIF_READ_PASSWORD` apuntant a `sif_dev`, a més del lector `WEB_BRIDGE_DEV_*` apuntant a `web_dev`. Sense aquests valors falla tancat amb `UC044_READ_PREVIEW_UNAVAILABLE`, exit 2; no hi ha fallback a usuari fiscal. Ambdues connexions comproven `DATABASE()`.
**Limitació:** el codi no pot certificar els GRANT reals de MySQL; operacions ha de crear i verificar comptes exclusivament SELECT. No executar amb comptes d'escriptura, no publicar credencials al repositori ni activar res. Regressions PHP i MySQL sobre aquest nou HEAD encara pendents.


### Addenda de sortida fail-closed — 16/10/2026
El camí d'error del CLI retorna explícitament els mateixos booleans negatius de permisos que el camí nominal (`payment_authorized`, `fiscal_mutation_authorized`, `individual_invoice_access_authorized`, `ready_for_write`). Un error de configuració, connexió o lectura no ha de deixar camps d'autorització omesos i interpretables com a desconeguts pel consumidor. Continua retornant únicament `UC044_READ_PREVIEW_UNAVAILABLE` i exit 2. **Revisió estàtica**; no hi ha prova d'execució actual acreditada. El model complet de reparació continua pendent de decisió i desenvolupament.
