# UC-047 — Auditoria documental, traçabilitat i pendents (29/10/2026)

**Identificador:** UC-047, projecció de resum de cobrament SIF → WEB/llegat després de COMMIT. **Baseline auditat de main:** [6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7](https://github.com/orgmeriemprismacat-del/verifactu/commit/6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7). **Abast de l'auditoria:** arbre Git recursiu complet, documentació UC047, decisions, serveis PHP rellevants, migracions, lector WEB, runners i workflow; comparació d'estats de PRs. No s'han executat PHP/MySQL/HTTP, ni inspeccionat el hosting: evidències d'execució històriques es tracten com a tals.

## Fonts de veritat i PR verificades

| Font | Fet verificat a GitHub | Estat al tall |
| --- | --- | --- |
| [AGENTS.md](../../../AGENTS.md) i [README projecte](../../../README.md) | Dossiers UC a documentacio/04-casos-us; decisions a 00-control; mai barrejar documentat, implementat, provat i desplegat | COMPLET I ACTUALITZAT (governança base) |
| [PR #946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946) | **merged=true**, 26/10/2026, merge SHA `bf529eff422da73372b4441a9e2944f9456cd4b8` | Integrada a main |
| [PR #1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331) | **merged=true**, 27/10/2026, merge SHA `076bb4347e4a77bbe6ba485d1979fa9b9b08c9e5` | Integrada a main |
| [PR #1227](https://github.com/orgmeriemprismacat-del/verifactu/pull/1227) | **open, draft, merged=false**; composició històrica de #946 + #976 | NOMÉS EN PR; no és prova de bloqueig de tot #946 després del merge |
| [PR #1169](https://github.com/orgmeriemprismacat-del/verifactu/pull/1169) | **open, draft, merged=false**, apilada sobre branca antiga; el test `uc047-web-orphan-history-no-db.php` i lector corregit ja apareixen a main per altres integracions | PR històrica/apilada; NO afirmar que el codi falta a main |
| [PR #976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) | **open, draft, merged=false**; front GRUP/UC-016 i composició de release | Dependència oberta, no equival a absència de tot UC-047 |
| [PR #1285](https://github.com/orgmeriemprismacat-del/verifactu/pull/1285) | **open, draft, merged=false**; UML PlantUML transversal UC-023 | NOMÉS EN PR; no substituir automàticament UML actual |
| [PR #1350](https://github.com/orgmeriemprismacat-del/verifactu/pull/1350) | **open, draft, merged=false**, reconciliació UC-016 | Front separat, pendent de validació conjunta |
| [Issue #1142](https://github.com/orgmeriemprismacat-del/verifactu/issues/1142) | Validació release, MySQL i recuperació postcommit encara identificada com a NO-GO entorn | Seguiment pendent; revalidar checklist després de mergers |
| [Decisió UC-047](../../../00-control/01-governanca/DEC-UC047-STATE-2026-10-16-01.md) | Darrer estat confirmat SIF; revisió monotònica per factura; no utilitzar PAID llegat com a autoritat | Regla vigent integrada en codi |
| [Decisió d'integració PACK](../../../00-control/01-governanca/DEC-UC015-UC047-INTEGRACIO-2026-10-26-01.md) | Registra merges #946/#1311 i límits d'acceptació | COMPLET I ACTUALITZAT |

**Incoherència principal confirmada:** el [README anterior UC-047](README.md) i el [dossier 03](03-estat-vigent-versionat-2026-10-16.md) encara descriuen «implementat només en branca #946»; és una **fotografia del 16/10**, superada per la fusió efectiva del 26/10. El [dossier 26](26-main-reconciliat-checkout-complet-2026-10-26.md) és pre-merge i la seva frase «no integrat» també és històrica. No esborrem l'històric: la fitxa viva preval sobre el resum cronològic.

## Inventari de cobertura documental i accions

Estats aplicats segons les definicions de l'auditoria. «NO VERIFICABLE» no s'interpreta com «ABSENT» si no s'ha inspeccionat l'entorn.

| Àrea | Element | Estat a main abans del canvi | Fitxer/evidència | Acció |
| --- | --- | --- | --- | --- |
| Identitat i abast | Objectiu, actors, fonts | COMPLET I ACTUALITZAT | [03](03-estat-vigent-versionat-2026-10-16.md), [DEC](../../../00-control/01-governanca/DEC-UC047-STATE-2026-10-16-01.md) | Consolidar al document viu |
| Funcional | Precondicions, flux, excepcions | COMPLET I ACTUALITZAT | [03](03-estat-vigent-versionat-2026-10-16.md) + [04](04-sequencia-postcommit-i-errors-2026-10-18.md) | Vincular signatures i gates actuals |
| Regles | Revisió monotònica, última font SIF | COMPLET I ACTUALITZAT | DEC + `LegacySummaryRevisionRepository.php` | Reutilitzar |
| Funcional | Criteris d'acceptació enumerats i criteri de GO d'entorn | PARCIAL | Múltiples tests i [#1142](https://github.com/orgmeriemprismacat-del/verifactu/issues/1142) | Matriu A01-A09 a [fitxa viva](27-fitxa-funcional-tecnica-vigent-2026-10-29.md) |
| Funcional | Matriu prova→requisit→resultat | PARCIAL | 03, 17-26, evidències JSON disperses | Centralitzar i mantenir traça de SHA |
| Estat | Estat de merge real actual al README | DESACTUALITZAT | README i 03/26 vs PR #946 merged=true | Corregir índex sense esborrar històric |
| Tècnic | Projector, journal, verificador, lector | COMPLET I ACTUALITZAT | `sif/src/Service/LegacySummaryRecoveryService.php`, `sif/src/Repository/LegacySummaryProjectionJournal.php`, `web/inc/SifLegacySummaryReader.php` | Incorporar mapa components |
| Tècnic | CLI, callback/worker i flags | PARCIAL | `sif/scripts/recover-legacy-summary.php`, `sif/src/Service/RedsysLegacySyncingProcessor.php`, UC023/002 | Documentar camins i diferenciar gates |
| Persistència | Migracions SIF/WEB i relacions | COMPLET I ACTUALITZAT (fitxers) | SQL 000047/000048 SIF; SQL WEB 000047 | Verificació física separada; cap SQL executat |
| Persistència | Aplicació migracions i dades reals | NO VERIFICABLE | Cap resultat MySQL d'aquest tall | Read-only preflight i execució controlada futura |
| UML | Seqüència | DESACTUALITZAT (estat del document; flux encara reutilitzable) | [04](04-sequencia-postcommit-i-errors-2026-10-18.md) | Publicar seqüència actual dins [28](28-uml-operatiu-vigent-2026-10-29.md) |
| UML | Casos d'ús / activitat / estats / components / ER actuals | PARCIAL | [UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-047-sincronitzar-estat-cap-llegat.md) no inclou tota la versió/journal | [28](28-uml-operatiu-vigent-2026-10-29.md) |
| UML | Desplegament propi | NO APLICABLE | [ENVIRONMENTS](../../../sif/config/ENVIRONMENTS.md) | Reutilitzar diagrama/topologia compartida |
| Proves | Runners de contracte i CI | COMPLET I ACTUALITZAT (codi versionat) | `sif/tests/run-uc047-offline.php`, `.github/workflows/uc047-offline.yml` | Verificar resultats frescos contra SHA final |
| Proves | 247 PASS de contractes i runner offline | PARCIAL (evidència històrica) | [JSON 26/10](../../05-proves-i-evidencies/UC-047/2026-10-26-main-reconciled-offline.json) | No atribuir a aquesta auditoria una nova execució |
| Proves | MySQL8, locks reals, Redsys, HTTP, dues sessions, hosting | NO VERIFICABLE | No hi ha evidència física aportada/verificada en aquest tall | #1142; no donar GO |
| Seguretat | Writer WEB de privilegis mínims | PARCIAL (contracte versionat, configuració no verificada) | `sif/src/Database/Uc047LegacyWebWriterConnection.php` | Provar permisos en DEV/PRE |
| Operació | Cua recuperació/observabilitat, reintents | PARCIAL | `LegacySummaryProjectionJournal`, CLI, UC-053, UC-058 | Acreditar casos d'interrupció reals |
| SIF global | Declaració responsable, versió global, registres fiscals/AEAT | NO VERIFICABLE per aquesta UC; impacte indirecte | arquitectura SIF i normativa BOE/AEAT | Enllaç al control global, no una declaració per UC |
| Documents | PDF/QR específics UC-047 | NO APLICABLE | UC-047 no emet documents fiscals | Reutilitzar productor SIF |
| Infraestructura | Package builder i migració autoritzada | PARCIAL | `sif/config/pay-domain-deployment.json`, [ENVIRONMENTS](../../../sif/config/ENVIRONMENTS.md) | Verificar paquet complet i mapping de SQL WEB |
| Històric | Dossier, UML i snapshots antics | DESACTUALITZAT com a veredicte actual | 00-26, `documentacio-pendent-validacio` | Conservar amb indicació «superat per fotografia 29/10» |

**Comprovació del manifest a main:** el blob actual de `sif/config/pay-domain-deployment.json` és `34d61d581f9551cfc0fb0440ea9690e6b069e158`; hi consten la classe writer WEB en `sifFiles` i el lector a `webFiles`. Que el SQL WEB `2026_10_16_000047_add_sif_summary_state.sql` no aparegui literalment en aquest manifest **no demostra** absència del fitxer SQL: existeix al repositori `web/database/migrations/`. Cal comprovar si el desplegador gestiona migracions WEB per una via separada; no afegir-lo cegament com a runtime PHP.

## Cobertura funcional obligatòria: criteri reproduïble

Denominador **15 elements funcionals** requerits al prompt, sense inferir que documentació verda equival a prova real. Un element és complet si hi ha informació suficient i contrast amb fonts de codi main; un element és parcial si existeix informació però fragmentada o amb conclusions d'estat obsoletes.

| # | Element | Estat main abans d'aquesta PR |
| --- | --- | --- |
| 1 | Identificador, nom, objectiu, abast | COMPLET I ACTUALITZAT |
| 2 | Actors i sistemes | COMPLET I ACTUALITZAT |
| 3 | Pre/postcondicions | COMPLET I ACTUALITZAT |
| 4 | Flux principal | COMPLET I ACTUALITZAT |
| 5 | Alternatives | COMPLET I ACTUALITZAT |
| 6 | Errors | COMPLET I ACTUALITZAT |
| 7 | Regles de negoci | COMPLET I ACTUALITZAT |
| 8 | Entrades i sortides | COMPLET I ACTUALITZAT |
| 9 | Estats i transicions | COMPLET I ACTUALITZAT |
| 10 | Dependències UC | COMPLET I ACTUALITZAT |
| 11 | Criteris d'acceptació consolidats | PARCIAL |
| 12 | Casos límit | COMPLET I ACTUALITZAT |
| 13 | Matriu de proves completa i navegable | PARCIAL |
| 14 | Estat real integració/validació actual | PARCIAL / DESACTUALITZAT al README |
| 15 | Fitxers d'implementació referenciats | COMPLET I ACTUALITZAT |

**Cobertura funcional documental de main en el moment de la fotografia = 12/15 = 80,0 %.** No es puntuen elements parcials. La PR documental crea els punts d'entrada per als tres dèficits, però el càlcul de `main` no canvia fins a fusió; i la verificació de proves físiques segueix pendent. Aquest és un indicador de **contingut documental**, no de percentatge de codi desenvolupat ni de compliment fiscal.

## Cobertura UML

Per la concurrència, persistència i recuperació postcommit calen **6 tipus**: casos d'ús, activitat, seqüència, estats, components i dades ER; desplegament separat **NO APLICABLE**. Abans d'aquesta PR, un diagrama de seqüència i una activitat de recuperació eren reutilitzables però amb estats texturals de candidata antics; els altres diagrames històrics no representen les classes/versionat actuals. **0/6 tipus estaven inequívocament complets i actualitzats com a dossier vigent de main** (2 parcialment reutilitzables). El fitxer nou [28](28-uml-operatiu-vigent-2026-10-29.md) prepara **6/6 fonts Mermaid** a la branca documental; parser local 6/6 superat i noms de components rellevants confrontats; visualització SVG i fusió pendents, així que **no** es computen encara com a cobertura de main.

## Veri*Factu / SIF: impacte i límit d'exigibilitat

**Classificació:** impacte **fiscal indirecte** per coherència de consultes; UC-047 **no** genera ni anul·la registres fiscals, ni numera, ni escriu el hash encadenat del SIF, ni crea factura, PDF/QR, remesa AEAT o rectificativa.

| Requisit | Naturalesa | Evidència UC-047 | Estat |
| --- | --- | --- | --- |
| Integritat i inalterabilitat dels **registres de facturació** | Obligació del SIF global (RD 1007/2023) | Fora del productor UC-047; la projecció no escriu factura | Depèn de documentació/proves SIF globals |
| Últim estat confirmat, revisions i historial de projecció | **Decisió d'enginyeria** DEC-UC047 | Repository revisions, journal, state/history WEB, contractes offline | Codi main; prova MySQL pendent |
| Cua AEAT/alta/anul·lació, reintents fiscals | Obligació segons modalitat SIF i normativa | UC-047 no fa remeses ni crea registres | NO APLICABLE directament; document compartit |
| Firma i registre d'esdeveniments reglamentaris de NO VERI*FACTU | Obligatori **si s'opera** en modalitat no verificable segons regles aplicables; no indiscriminat a VERI*FACTU | Journal UC-047 és **auditoria operativa**, no substitueix registre reglamentari | Separació documentada; implementació global NO VERIFICABLE aquí |
| Declaració responsable per sistema i versió | Obligació del productor de SIF, no per UC | Cap declaració independent exigida a UC-047 | Comprovar traça en el sistema global |
| QR/PDF/documents fiscals | Obligacions de l'emissor/SIF i documentació de factura | UC-047 no els produeix | NO APLICABLE directament |

**Fonts oficials consultades en el tall 29/10/2026** (RD 1007/2023, **art. 13**; Ordre HAC/1177/2024, **art. 15**, per a declaració responsable de sistema/versió): [BOE RD 1007/2023 consolidat](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840), [Ordre HAC/1177/2024](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138), [AEAT modalitats](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/modalidades-cumplimiento-obligaciones.html), [AEAT certificació/declaració](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/certificacion-sistemas-informaticos_.html). Les dates d'obligació d'entrada en servei i les versions tècniques d'AEAT són control normatiu transversal; no s'ha fet inferència nova sobre ajornaments a partir de la UC.

## Matriu requisit → documentació → diagrama → codi → prova → estat

| Requisit | Documentació | Diagrama | Codi a main | Prova / evidència | Estat |
| --- | --- | --- | --- | --- | --- |
| R01 Commit SIF abans de resum | 27, 03, 26 | 28 seqüència | `RedsysLegacySyncingProcessor`, `Uc047PostcommitInvoiceSummaryRuntime` | `uc047-worker-writer-preflight-no-db.php` | Codi main; entorn pendent |
| R02 Revisió monotònica | DEC UC047, 27 | 28 estats/ER | `LegacySummaryRevisionRepository` | `run-uc047-versioned-no-db.php` | Codi main; MySQL pendent |
| R03 Escrivim estat/història WEB transaccionals | 03, 27 | 28 components/ER | `LegacySyncPostCommitVerifier`, `VersionedLegacySummaryRepository` | `run-uc047-postcommit-no-db.php` | Codi main; MySQL pendent |
| R04 Journal + checkpoints amb identitat/estats | 21-24, 27 | 28 estats | `LegacySummaryProjectionJournal` | `uc047-journal-*no-db.php` | Codi main; fallada real pendent |
| R05 Recuperació idempotent sense nou F1/CHARGE | 02, 03, 27 | 28 activitat/seqüència | `LegacySummaryRecoveryService`, CLI recovery | `run-uc047-recovery-no-db.php` | Codi main; E2E pendent |
| R06 WEB no confon historial orfe com PAID | 06-08, 27 | 28 components | `web/inc/SifLegacySummaryReader.php` | `uc047-web-orphan-history-no-db.php` | Codi main; HTTP pendent |
| R07 OFF/ON i writer independent | 25, 26, 27 | 28 activitat | `Uc047LegacyWebWriterConnection`, worker | `uc047-pack-cutover-legacy-summary-no-db.php` | Codi main; hosting pendent |
| R08 Migracions sense backfill fiscal | 03, 27 | 28 ER | SQL SIF 000047/000048 + WEB 000047 | DDL real no executat en aquest tall | Versionades; aplicació NO VERIFICABLE |
| R09 Contracte amb UC-002/023/058 | 27, UC-023 i UC-058 compartits | 28 casos/seqüència | `Uc047PostcommitInvoiceSummaryRuntime`, `Uc023FamilyPostcommitRecovery` | Tests offline de cada UC | Integració main; E2E conjunt pendent |
| R10 Requisits reglamentaris de factura | documentació general SIF, 27 | UML fiscal compartit | productor fiscal SIF fora UC047 | proves transversals SIF/AEAT | NO APLICABLE directament / global NO VERIFICABLE |

### Localització precisa de la declaració responsable compartida

**Excepció normativa a la regla «no una declaració per UC»:** l'Ordre HAC/1177/2024, art. 15.4, exigeix declaracions de components/ampliacions de productors diferents quan es doni el supòsit. Això pertany a l'inventari global de productors i components de la versió SIF; no existeix evidència de què UC-047 sigui un component de productor diferent ni autoritza declarar el SIF complet.

La [declaració responsable del SIF PrisMa](../../../documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md) **sí existeix a GitHub**, però a `documentacio-pendent-validacio/01-compliment-aeat/` i declara explícitament **«BORRADOR DE LA VERSIÓN CANDIDATA 1.0.0 — NO SUSCRIBIR»**. En conseqüència, l'estat no és «absent»: **DOCUMENTACIÓ HISTÒRICA/PENDENT DE VALIDACIÓ**, sense equivalència amb declaració signada i vinculada a la versió instal·lada. Verificar el tancament global del SIF i els seus components abans d'una declaració definitiva; no elaborar-ne una per UC-047.

Els contractes detallats, la preparació de migracions/recuperació i la matriu d'acceptació s'han concentrat a [30](30-contractes-interns-cli-i-errors-2026-10-29.md), [31](31-runbook-migracions-i-recuperacio-2026-10-29.md) i [32](32-matriu-proves-i-evidencies-2026-10-29.md), respectivament. Són documents preparats a la PR, **no** pas proves de validació física.

## Incoherències, pendents i tancament

1. **Estatus falsament premerge:** README, dossier 03, 26 i paràgrafs de DEC UC047 mantenen frases antigues de branca. Conservar annexos com a històric, corregir l'índex viu i afegir referència al SHA real.
2. **UML històric insuficient:** la classe antiga `LegacySyncService::syncAfterSifSuccess` no descriu el circuit de revisió/journal/lector estructurat. Publicar fitxer 28 i verificar el render.
3. **Proves sense equivalent d'entorn:** els 247 PASS del 26/10 i evidències més antigues són locals i **no** substitueixen l'execució nativa de l'actual checkout, MySQL8 ni dues sessions reals.
4. **Manifest vs migració:** components SIF/lector estan declarats; comprovar instal·lació/migració WEB sense exigir erròniament que tot SQL sigui `webFiles`.
5. **Dependències conjuntes:** #1142, UC-002/023/058, UC-015/016 i release PAY són fronts d'acceptació; les PR obertes no cancel·len els merges ja verificats.
6. **Declaració SIF global:** existeix un **esborrany** històric al repositori (enllaçat abans); cal confirmar versió real instal·lada, tancament, signatura i proves del SIF global. No és una declaració per UC.

**Criteris per declarar DOCUMENTACIÓ COMPLETA:** aquesta fitxa, UML i matriu integrats a main, índex sense afirmacions obsoletes, enllaços i render GitHub validades, reconciliació amb el SHA actual de codi i localització de requisits SIF compartits. **No** exigir que MySQL/DEV/PROD siguin PASS per dir «documentat»: documentar explícitament les proves pendents és correcte. Aquestes proves sí són necessàries per a **validació funcional/GO**, una dimensió diferent.

**Veredicte del tall main auditat abans d'aquesta PR: DOCUMENTACIÓ PARCIAL (80 % funcional; UML vigent incomplet; README contradictori).** Amb els fitxers vius 27–32 i correcció d'índex, documentació **PREPARADA A REVISIÓ EN BRANCA**, no integrada. No es canvia codi funcional, SQL ni cap flag i no es demana merge automàtic.


### Precisió sobre garanties del consumidor WEB

El lector `web/inc/SifLegacySummaryReader.php` **no** valida la presència de l'historial predecesssor ni el cursor/journal SIF quan existeix una fila estructurada actual vàlida. El control fail-closed de l'historial orfe s'activa quan la fila `state` **no existeix**. La validació per comparar `state`, `history`, cursor i checkpoint de petició pertany a `VersionedLegacySummaryRepository` en escriptura i al lector de conciliació `LegacyReconciliationSummaryReader` (UC-053/082). No presentar el resultat del lector de WEB com una prova completa de conciliació econòmica SIF. Contracte i prova diferenciada a [30](30-contractes-interns-cli-i-errors-2026-10-29.md) i [32](32-matriu-proves-i-evidencies-2026-10-29.md).

## Control de qualitat documental addicional — 29/10/2026

Auditoria **estàtica realitzada** a la branca de la PR #1419, amb base fixa `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. El GET recursiu de l'arbre Git de `main` retorna **26.186 entrades, `truncated=false`**. S'han contrastat les rutes del delta documental amb aquest arbre i els nous fitxers de la branca.

| Control | Resultat comprovat | Limitació |
| --- | --- | --- |
| Àmbit del diff PR | **7/7 fitxers Markdown** sota `documentacio/04-casos-us/UC-047/`; cap PHP/SQL/config/manifest alterat | No implica execució del codi |
| Enllaços Markdown relatius dels set fitxers | **0 destinacions inexistents** contra `main` + rutes noves de la branca | No s'ha comprovat HTTP/ancoratges externs |
| Diagrames Mermaid actuals | **6/6 PASS** de sintaxi amb parser local i comparació de longitud/FNV amb el blob Git; [evidència parser Mermaid 6/6](../../05-proves-i-evidencies/UC-047/2026-10-29-mermaid-syntax-parser.json) | El DOM/sanitizer del harness es va simular; **no** és una validació SVG/render ni visual |
| Referències de proves de la fitxa/matrius 27/29/32 | **0 rutes de tests inexistents**; es resolen els basenames tant a `sif/tests/` com a `sif/tests/Contract/` | El fet que la ruta existeixi **no acredita PASS** |
| Correspondència dels components UML amb l'arbre | `VersionedLegacySummaryRepository`, `LegacySyncRepository` i factory del writer viuen a `sif/`, i el lector en `web/inc/`; diagrama 28 corregit | Revisió visual pendent |
| Semàntica d'estats UML | `inspect()` no canvia estat; `SUPERSEDED` no s'elimina; tres observacions sense convergir no impliquen un RETRY durable | Criteris E2E i semàntica SQL real encara no verificats |

Aquest control és una **verificació documental estructural**, no una suite funcional ni una certificació de normativa. Les evidències noves de MySQL, HTTP, Redsys i validació operativa s'han de registrar **només quan realment s'executin**.
