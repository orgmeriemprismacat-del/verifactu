# UC-081 — Cicle intern d'incidències

**Implementació del nucli en candidata #920; UC global encara PARCIAL.** Base contrastada: `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. Ni aquesta candidata ni les dependències obertes equivalen a codi integrat o desplegat.

- [Contracte vigent i continuació de codi](2026-10-16-implementacio-recuperacio.md).
- [Auditoria, procedència i historial de revalidacions](2026-10-15-auditoria-lifecycle-consolidacio.md).
- [Fitxa històrica conservada](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-081.md).
- [Governança de decisions](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md).

UC-081 comparteix servei/repositoris amb UC-008. PAY gestiona les incidències; Intranet consulta i llança el panell. La reparació de factures, diners, documents, AEAT o matrícula correspon al seu UC i no es presumeix pel tancament de l'expedient.

| Peça | Estat de codi | Evidència |
| --- | --- | --- |
| API, panell i lifecycle base | Main | Revisió de fonts i proves locals acotades |
| Replay superat, criteri de tancament, journal automàtic AEAT | Candidata #920 | 14 escenaris locals amb model PDO; MySQL pendent |
| Gestió d'errors de UI | Candidata #864 | No integrada ni duplicada aquí |
| Feed/projectors i notificacions | Main parcial + seguiment #819 | CLI alternatiu en quarantena; sense activació |
| Configuració, permisos reals, menú i E2E | Pendent d'entorn | No acreditat |

No activar flags, executar migracions, desplegar o fer merge des d'aquesta fitxa.

### 18/10/2026 — addenda funcional del nucli (només #920)

[Continuació de codi, test i límits](2026-10-16-implementacio-recuperacio.md#addenda-18102026--replays-devidència-i-coherència-capçalerajournal): ADD_EVIDENCE antic després de REOPEN retorna 409 en lloc de fals replay; comprovacions de deriva entre capçalera i journal per ASSIGN/RESOLVE/DISMISS/REOPEN. Sis regressions noves preparades en la mateixa classe d'integració; prova estàtica 14/14 PASS sobre els fitxers exactes llegits. **No s'ha executat la suite PHP/MySQL del HEAD nou**; CI del nou HEAD retorna failure sense passos. Les proves locals antigues 14/14 no cobreixen els nous deltes. Estat: implementat en branca, no integrat a main, UC encara PARCIAL/NO-GO. #864 i #819 continuen amb propietat separada.


### 18/10/2026 — Atomicitat de l'OPEN amb caller extern i savepoints AEAT

La mateixa #920 incorpora dues proteccions de recuperació addicionals: (a) `openDetailedWithJournal` fa un SAVEPOINT únic quan el caller ja té transacció, amb rollback només de l'incident nou si falla OPEN; (b) la reconciliació AEAT fa servir un SAVEPOINT aleatori propi per no destruir el del caller. [Detall, procedència i proves preparades](2026-10-16-implementacio-recuperacio.md#addenda-18102026--atomicitat-dopen-sota-transacció-externa-i-propietat-dels-savepoints).

Quatre nous tests d'integració preparats; **PHP i MySQL del HEAD actual NO EXECUTATS** en aquesta auditoria. Els scripts/actions configuren execució però no són evidència de PASS. Estat: implementació **en branca**, cap merge ni desplegament. La UC global continua PARCIAL / NO-GO; #864 UI, #819 notificacions, #1023 diagnòstic de menú i #733 continuen amb seguiment independent.


### 18/10/2026 — Compatibilitat del hash històric amb evidència d'aspecte V2

[Addenda de correcció i proves](2026-10-16-implementacio-recuperacio.md): `IncidentActionRepository` reconeix el V2 per **embolcall més hash congelat**, no només per una clau de l'evidència aportada. Conserva replays legacy compatibles, amb ordre i criteri actual sota lock, i rebutja canvis de payload amb 409. Dos tests nous de col·lisió; 26 escenaris en el runner preparats.

**Provat en aquesta continuació:** comprovació estàtica GitHub 11/11 PASS i harness PHP aïllat 8/8 PASS (`php -l` PASS); **NO executada** la classe/runner complet de #920 ni MySQL, CI funcional o E2E. Estat encara **OPEN/DRAFT en #920**, no `main`, no desplegat. El tancament del UC global segueix NO-GO fins resoldre proves i dependències, sense substituir decisions fiscals ni obrir un segon front.


### 19/10/2026 — replay complet de capçalera en ASSIGN i REOPEN

[Implementació i quatre regressions noves](2026-10-16-implementacio-recuperacio.md#addenda-19102026--coherència-material-de-replay-assignreopen): la candidata #920 rebutja un replay que conservi `ESTAT` correcte però mostri gravetat divergent, responsable indegut o camps de resolució encara emplenats sense journal. El replay equivalent només es valida contra la capçalera vigent sota lock. El nucli continua en **branca**, no integrat a `main`.

Classe `IncidentLifecycleRecoveryTest`: **30 escenaris preparats** (26 anteriors + 4). **Executat ara:** 15/15 invariants estàtiques sobre blobs GitHub i 13/13 comprovacions PHP 8.4.24 de predicats aïllats, amb `php -l` del harness PASS; el predicat antic deixava passar vuit estats incoherents. **No executat:** runner de 30 escenaris complet, lints del HEAD complet, MySQL, dues connexions, HTTP/sessió/CSRF, navegació, SMTP, AEAT real i E2E. Sense nova regla fiscal, migració, flags, FTP ni desplegament. #864, #819, #1023 i #733 mantenen responsabilitats separades. UC global PARCIAL / NO-GO.


### 20/10/2026 — predicat de tipus AEAT exacte

[Addenda funcional i evidència](2026-10-16-implementacio-recuperacio.md#addenda-20102026--filtre-aeat-literal-i-prevenció-de-tancaments-aliens): el tancament automàtic d'incidències per evidència terminal de la cua AEAT ja no utilitza `LIKE 'AEAT_%'` (on `_` és comodí), sinó un prefix literal `AEAT_`. La candidata #920 corregeix el repositori, fa que el model de test reprodueixi la semàntica SQL anterior i incorpora el test d'exclusió de `AEATX_REVIEW` / `AEAT-REVIEW` / `AEATX` sense alterar la resta dels predicats de la cua ni de la decisió del caller.

La prova SQL local (SQLite, cinc registres sintètics) mostra **4 coincidències abans contra 1 després**. El nou escenari d'integració és **preparat, NO EXECUTAT en PHP/MySQL**; la classe ja té **31 tests preparats**. Cap acceptació de PRE, reenviament AEAT, DDL, flags o deploy. No confondre implementació en branca amb integració a `main` ni declarar UC-081 acabada.


### 20/10/2026 — conciliació AEAT amb coherència capçalera/journal i rollback

La candidata de nucli **#920** comprova, sota el lock de la capçalera, que `NEW_STATUS` de l'última acció coincideix amb `ESTAT` abans de registrar automàticament un `RESOLVE SYSTEM`. En una inconsistència fa **409 i rollback** sense inventar una nova acció. Els registres històrics sense cap acció `OPEN` no reben una obertura retrospectiva. El filtre literal de `AEAT_` i les comprovacions d'evidència terminal del caller es mantenen.

**Implementació en branca:** tres regressions de coherència i històric, dues de lot i transacció del caller, model de consulta ampliat, contracte estàtic i [dossier de recuperació i proves](2026-10-16-implementacio-recuperacio.md). El conjunt de `IncidentLifecycleRecoveryTest` suma ara **36 mètodes preparats**, no 36 PASS.

**Proves executades en aquesta continuació:** 15/15 invariants sobre blobs GitHub publicats PASS; PHP 8.4.24 `php -l` PASS i **8/8 escenaris PASS** d'una extracció exacta del mètode de reconciliació amb dobles PDO. Control negatiu del mètode precedent: **3 PASS / 5 FAIL**; això demostra el defecte que resol el guard. No s'ha executat el runner complet de 36 casos ni MySQL 8/concurrència, HTTP, AEAT real, SMTP o E2E.

**Límit:** perímetre del codi de nucli desenvolupat en #920; cal revisió i verificació d'integració abans de declarar-lo provat. #864 és propietària de la UI, #819 de notificacions, #1023 del preflight, #733 de deltes transversals. No fusionat a `main`, no desplegat, sense flags, DDL, FTP o reenviaments. **UC global PARCIAL / NO-GO**.
