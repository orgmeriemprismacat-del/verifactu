# UC-044 — Auditoria i consolidació selectiva de fact_rels / origen legacy

> **NOTA DE VIGÈNCIA (29/10/2026): aquest és un dossier HISTÒRIC del 15–16/10, no la vista vigent del cas.** Les frases internes «vista vigent», «#838 oberta», «implementació en branca/no integrada» i els recomptes de proves descriuen exclusivament els SHA i dates anteriors. **SUPERADES per la integració de codi [#1329](https://github.com/orgmeriemprismacat-del/verifactu/pull/1329), merge [76261957de7c](https://github.com/orgmeriemprismacat-del/verifactu/commit/76261957de7c39f780273b360e017fcf69965779)**, confirmada a `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. L'estat actual (codi integrat, hosting i activació no acreditats) és a [README](README.md), [auditoria 12](12-auditoria-documental-i-matriu-2026-10-29.md), [proves 15](15-matriu-proves-release-i-recovery-2026-10-29.md). Es conserva íntegre el relat antic per procedència i sense reescriure resultats de tests.

> **Vista vigent:** reauditoria independent del 16/10/2026 al final d'aquest dossier. Les seccions anteriors es conserven com a històric per SHA.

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

## Reauditoria independent 16/10/2026 — tall actual i prova executable

**Font actual d'aquesta reauditoria:** `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4` (arbre `4acbe126b9719c44bcd8c030f28129cff73d4df5`).
No es dona per feta l'auditoria anterior: s'han rellegit AGENTS, README arrel/documentació/SIF, registre i protocol, fitxa/UML històrics, contracte WEB.fact_rels, codi canònic i les dues còpies de pantalla.
La base de treball de #930 abans d'aquest lot és `799be23c245d9f3ee7b6f82c3791bf0b36848958`; es continua la mateixa PR, sense branca competidora ni fusió de main.

**SUPERADA PER aquesta secció:** qualsevol recompte o estat de dependència anterior s'interpreta com a fotografia històrica del seu SHA. El 12/12 inicial i la falta de proves de les addendes anteriors no descriuen aquest lot.

### Estat integrat / branca / absent

| Peça | Estat comprovat en aquest tall |
|---|---|
| Emissió, relacions i línia unívoca | Integrat. InvoiceRepository blob `5b988e6b8e0ff79b30ffc26389d732c21689f100`; conserva el NULL quan la línia és ambigua. |
| Lectura directa i resolta | Integrada. InvoiceReadRepository blob `f6760847ad4fbcb918afe56bae35c1cf2f7c91e1`. No copia relacions de l'original a la rectificativa. |
| Writer WEB–SIF #838 | MERGED; commit `9539fa74eddb3e400434df3e6d68ed56f3698fe5` és avantpassat de main (compare: 0 behind). Integrat no equival a activat, migrat o provat a MySQL. |
| Diagnòstic UC-044 #930 | OPEN/DRAFT, només en branca. Política blob revisat `4dfa01ad9004e9f40adb028b6ec87ec9379eb388`, runner pur `2ae74806b94e2e5b9a7e206c0b50806c871595f5`. |
| Lector UC-007 #876 | OPEN/DRAFT, head `e5e60fccc4840f25534ad1611792f58926ed67d7`. No assimilar-lo al lector integrat. |
| Resum llegat UC-047 #946 | OPEN/DRAFT, head `fd058ee01f7279bb1d7ba51ba54f81b7560c2b69`; propietària de LegacySyncService/RedsysLegacySyncingProcessor i del verificador postcommit. No duplicats aquí. |
| Diagnòstic UC-053 #918 | OPEN/DRAFT, head `cc978ddd4b160e174550ae29a6935f50f4d6ab03`; inspector offline diferenciat, sense reparació. |
| Manteniment manual UC-044 | No s'ha localitzat un recorregut complet executable amb autorització, confirmació, historial immutable abans/després, idempotència, relectura i recuperació per item. Continua pendent. |

### Recorregut revalidat i recuperació

- **Entrada fiscal:** InvoiceService → InvoiceRepository → factura/línies/registres/cua/relacions SIF. Si `SIF_WEB_FACT_RELS_OUTBOX_ENABLED=1`, s'encua el mateix UUID dins la transacció fiscal; WEB no és contactada en aquest commit.
- **Projecció documental ja integrada:** `sif/scripts/sync-web-invoice-relations.php` exigeix flags outbox+worker i parella de BD/entorn. Reclama una lease, WebInvoiceRelationWriter llegeix l'origen fiscal i bloqueja matrícules/grups/vincles WEB en transacció WEB; revalida ANY/ENTITAT i relacions/línies. Una font de grup no dona permís personal.
- **Errors/reintents:** conflicte de domini → REVIEW_REQUIRED; cap origen explícit → SKIPPED; error SQL/xarxa → RETRY amb backoff; correcte → DONE. finish comprova token+lease i registra `web_invoice_relation_projection_event`. Lease perduda no confirma una execució pròpia. Reintenta el mateix UUID; no torna a emetre ni crea un altre pagament. Verificació estàtica i PDO simulat, no recuperació distribuïda real acreditada.
- **Consulta:** pàgina canònica `intranet/alumnes-factura.php` amb gate UC-001 i identitat/ACL, API de consulta i InvoiceReadRepository; drets documentals UC-080 independents. El CLI UC-044 és una entrada local d'operador, sense endpoint públic i sense autorització de reparació.
- **Diagnòstic d'aquest lot:** UUID validat → entorn DEV → connexions de lectura independents → SELECT DATABASE de sif_dev/web_dev → factura única → relacions directes/resoltes → matrícules explícites → vincles pel UUID → FactRelationAuditPolicy. Errors de prerequisit/lectura retornen exit 2 i JSON genèric amb tots els permisos false.
- **Documents/notificacions:** es consulten vincles, no es genera ni s'entrega PDF/XML, correu o event AEAT des del diagnòstic. Una reparació futura haurà de concretar auditoria/avisos; no s'han connectat productors nous.

### Correcció reproduïda i consolidació del lot

El CLI anterior (blob `03f57f777c3cbdfa12ea725c3e309b09f0ad0e5b`) carregava `config/sif.php`.
Des de l'enduriment integrat de credencials, aquest fitxer exigeix credencials generals SIF completes en DEV, abans d'arribar als comptes dedicats de lectura del CLI.
**Defecte:** amb comptes UC044_SIF_READ_* i WEB_BRIDGE_DEV_* vàlids, però sense les credencials fiscals generals, el preview es bloquejava.

**ADAPTAT** `sif/scripts/inspect-fact-relations-uc044.php`: carrega el loader privat existent i comprova SIF_ENV directament; no necessita ni obre la connexió fiscal general. Conserva validació de UUID, parella literal de BD, límits, SELECT-only i resposta fail-closed. Cap relaxació de la frontera global `SifDatabaseCredentialBoundary`, cap canvi del loader compartit o dels escriptors.

**NOU** `sif/tests/run-uc044-cli-no-db.php`: executa el CLI real en subprocessos PHP -n amb PDO simulat i el repositori/loader canònics de main. Entorn substituït íntegrament, ruta privada INI inexistent explícita, dades sintètiques i SQL per llista permesa; mai xarxa/BD. Prova comptes només de lectura sense credencials fiscals, arguments invàlids, PROD denegat, manca d'usuari sense fallback, BD SIF/WEB incorrectes i error de lectura sense filtrar secrets/SQL/UUID. No certifica GRANT ni autenticació del sistema operatiu.

**Procedència / promoció selectiva:**

| Fitxer o família | Classificació vigent |
|---|---|
| InvoiceRepository/InvoiceReadRepository, writer/outbox/worker | JA CONSOLIDATS a main, llegits i conservats. |
| LegacySyncService/LegacySyncRepository | JA CONSOLIDATS parcialment; verificació i propagació d'errors dependents de #946, cap implementació competidora. |
| Política i runner pur UC-044 | PENDENTS DE PROMOCIÓ des de #930; reprovats en aquest lot. |
| CLI UC-044 | ADAPTAT a la mateixa #930; no és una promoció de legacy. |
| Runner CLI nou i aquesta secció | NOUS, en #930. |
| Pantalla intranet canònica | JA CONSOLIDADA, blob `97ce48992fe4a09a783cab3248e2b7ba24ef2ab2`; conservats gate, ACL i mode de consulta. |
| codi-drive/intranet-actual/alumnes-factura.php | SUBSTITUÏT per la canònica, blob `46c272b09ac4a0cd288e5c31d1dcf4ae208fa4cc`; no reintroduir el muntatge antic de sessió/rectificació sense els gates nous. |
| original/intranet/alumnes-factura.php | SUBSTITUÏT com a implementació, conservat IMMUTABLE com a font, blob `ce505f9bf1e61ae46cac804a5a69fdbe8d18e5c9`. |
| Servei de reparació + pantalla de manteniment | PENDENT D'IMPLEMENTACIÓ i de concretar les polítiques d'aprovació/àmbit. |

Els mòduls SIF de diagnòstic/outbox no tenen un equivalent promogible a aquestes pantalles legacy; la diferència és una adaptació arquitectònica, no evidència d'error. No s'ha desenvolupat a original/codi-drive.
El contracte WEB de blob `70acd2c83f01c71502e7bf79c6e4b9082e73fef8` continua vigent quant a grup↔document; la seva advertència SUPERADA PER del 14/10 es conserva. Dump WEB poblat del 13/10 i projecció de noves dades són assumptes diferents.

### Evidència executada en aquesta reauditoria

PHP **8.3.6 CLI**, entorn local, sense credencials reals:

| Comanda/control | Resultat |
|---|---|
| Runner CLI nou contra el CLI anterior exacte | **8 PASS / 1 FAIL**, exit 1; falla només dedicated_read_accounts_without_fiscal_credentials. Control negatiu esperat. |
| `php sif/tests/run-uc044-cli-no-db.php` després de la correcció | **9 PASS / 0 FAIL**, exit 0, PDO simulat. |
| `php sif/tests/run-uc044-fact-rels-no-db.php` | **13 PASS / 0 FAIL**, exit 0. |
| `php sif/tests/run-web-invoice-relation-writer-no-db.php` de main congelat | **4 mètodes PASS**, exit 0; fixtures PDO, inclou replay, fallada WEB, rectificativa i conflictes. No és MySQL. |
| `php -l` política, CLI i dos runners UC-044 | **PASS**, 4/4. |
| Checkout/suite completa, GRANT/motors/locks MySQL, HTTP/ACL/HMAC, PDO real | **NO EXECUTAT**. |
| SMTP/PDF/AEAT, hosting, migracions, FTP, flags, PRE/PROD | **NO EXECUTAT**, sense autorització d'activació. |

**Pendents de codi/decisió:** comandament autoritzat de reparació, historial immutable separat, run/item i correlació, control de concurrència/relectura de versió i resultat per destinació; política de canvi de grup i distinció UC-074; integració de #930/#876/#946 quan correspongui. La prova de recuperació de l'outbox no substitueix aquests components.

**Configuració/dades/proves posteriors:** provisionar i verificar comptes SELECT-only separats SIF/WEB, variables UC044_SIF_READ_* i WEB_BRIDGE_DEV_* en l'entorn del procés (el loader INI existent només importa claus SIF_*); no copiar secrets. Validar parella de BD real, esquema/índexs/files i grups reutilitzats ANY/ENTITAT, límits i divergència temporal. MySQL i E2E de writer/consulta/reparació es mantenen per al seu moment autoritzat; no s'han anticipat ni donat per PASS.

**Estat:** DOCUMENTAT i CODIFICAT només a #930; proves locals acotades PASS, control negatiu acreditat; ENTORN NO VERIFICAT, DESPLEGAT NO. **UC-044 PARCIAL / NO-GO de tancament i manteniment actiu.**

## Continuació d'implementació 16/10/2026 — mapping auditat executable

**SUPERADA PER [la implementació actual en branca](01-manteniment-mapping-web-2026-10-16.md):** els pendents anteriors de servei, API, pantalla, historial, run/item i recuperació del **mapping documental WEB** tenen ara codi canònic a #930. No es converteixen en codi integrat a main. La correcció d'origen fiscal i la conciliació de lots continuen als seus fronts i no s'han substituït per una actualització genèrica.

S'han afegit consulta, historial paginat amb actor/motiu/abans/després, MARK_REVIEW, VERIFY_LINK i REPAIR_GROUP amb preview, confirmació booleana, fingerprint, ACL/CSRF/HMAC i rols independents. Intent durable al SIF, rebut immutable juntament amb l'UPDATE WEB, relectura de postcondicions i recuperació davant fallada de commit/HTTP. El mateix item no duplica el mapping, i un resultat històric no acredita l'estat actual.

**Main de composició revisat:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; head previ preservat `348e8fbd243fe9251ed0652663bd8abfb3e000d3`, ref `archive/uc044-before-maintenance-20261016-348e8fbd`. Mateixa candidata #930 reconciliada sobre aquest main, sense merge a main; es conserven els cinc paths previs i la seva procedència.

**PASS local PHP 8.3.6 / Node 24.19.0:** 29 escenaris del servei i adapter PDO reals amb PDO simulat, 11 d'accés intranet, 4 gates executats en PHP CLI, 7 del JS real amb DOM/fetch simulats; regressions existents 13 política + 9 CLI + 4 writer de main. **77 casos PASS, 0 FAIL; 16 lint PHP i 2 checks de sintaxi JS/CJS PASS.** [Log d'ordres, versions, exit codes i hashes](../../05-proves-i-evidencies/UC-044/2026-10-16-maintenance-local.log).

Les dues migracions noves de manteniment, els comptes/grants i els flags només estan preparats/documentats: **NO EXECUTATS**. El runtime falla tancat sense flags/rols, parella de BD vàlida i taules InnoDB. GRANT/triggers reals, concurrència MySQL, HTTP i navegador/hosting **NO VERIFICATS**. #946 i #997 conserven les seves modificacions; no se'n toca cap fitxer.

**Estat:** circuit de manteniment documental suportat CODIFICAT EN BRANCA i PROVAT localment amb simulació; pendent d'integració i verificació real. UC-044 **no declarada acabada globalment**, sense deploy, DDL, FTP, activació o merge.
