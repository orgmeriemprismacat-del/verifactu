# UC-081 — Cicle intern d'incidències

> **Candidata conjunta UC-081/UC-008 — 18/10/2026, només en branca.** La composició de #920 amb el JS UC-008 #864, bridge #1159 i diagnòstic de menú #1023 és a `integration/uc008-uc081-selective-20261018`. No és un merge a main ni certifica el replay MySQL. Vegeu [dossier d'integració](../UC-008/16-integracio-selectiva-uc008-uc081-2026-10-18.md). Estat NO-GO; la resta del README conserva la traçabilitat històrica de #920.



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


### 20/10/2026 — conciliació final selectiva amb #920 (integradora #1176)

La integradora [#1176](https://github.com/orgmeriemprismacat-del/verifactu/pull/1176) conserva el `IncidentLifecycleService` ja idèntic a la #920, i ha incorporat els últims canvis AEAT del repositori: prefix **literal** `AEAT_`, comparació `ESTAT`/últim `NEW_STATUS` sota lock i rollback de lots davant divergències. La lectura de claus idempotents de `IncidentRepository` manté el `hash_equals` byte-exacte propi de #1176; `IncidentActionRepository` manté el mateix guard integrador. **No s'ha sobreescrit ni afeblit aquest control**.

El model PDO, la classe de recuperació i el contracte estàtic són els blobs exactes de la font #920, amb **36 regressions preparades**. [Dossier #920 concatenat sense perdre històric i addenda d'integració](2026-10-16-implementacio-recuperacio.md). Els PASS PHP aïllats de la font no equivalen a una prova MySQL/HTTP de #1176.

El panell de #1176 fa custòdia de marques pre-POST i exigeix confirmació de journal per recuperar accions incertes. No s'ha copiat el retry manual en memòria de la #864, que seria menys restrictiu en sessions/recàrregues. Encara resten el ledger durable pre-submit interdispositiu, el menú/lector PRE aprovat i el projector de #819; no existeix decisió per activar-los. **Implementat en candidata conjunta, NO integrat a `main`, NO-GO d'activació.**


### 21/10/2026 — notificacions integrades en codi i sota lock canònic

La PR conjunta **#1176** ha incorporat sis peces verificades des de la font **#1193**: el helper read-only d'identitats, el callback opcional després de `GET_LOCK` del runner canònic, la connexió a `SifIncidentSyncApplication` (encara `intra_dev` i flag desactivada), dos tests de regressió i el [dossier amb traça](2026-10-20-notificacions-origen-preflight-no-go.md). També s'ha inclòs `php -n` dels tests al workflow offline. El writer alternatiu segueix bloquejat. S'han comprovat 20/20 invariants estàtiques de les fonts publicades, però no s'ha executat el test natiu del HEAD nou ni MySQL.

**No significa que les notificacions estiguin habilitades o que #819 estigui resolta.** Falta decidir la relació UUID/`INCIDENT:<ID>`, dades històriques, destinataris i SMTP; el guard només impedeix projectar sobre un origen incompatible. Rols, SLA i menú PRE també tenen decisions i verificacions pendents. **IMPLEMENTAT en candidata, NO PROVAT end-to-end, NO-GO/NO DESPLEGAT.**


### 22/10/2026 — inventari CLI read-only de notificacions i execució PHP nativa

La #1176 incorpora ara també el CLI `intranet/scripts/uc081-notification-origin-preflight.php` i el seu runner offline, provinents byte-idèntics de #1193. La consulta només llegeix `intra_dev`, exigeix `SIF_ENV=development` i retorna exclusivament comptadors/codis redaccionats. Ni activa el feed ni reconcilia la identitat UUID/`INCIDENT:<ID>`. `SifIncidentSyncApplication` rebutja ports explícits i manté host/HTTPS/path abans de consultar rols o executar el sync. `SifIncidentSyncRunner` executa el guard sota el lock, sense crear un segon writer.

**Verificació real local PHP 8.4.24:** set fitxers de runtime/runner/test recuperats de GitHub amb SHA exacte, 7 lints PASS, `46 + 28 + 39 = 113` assertions natives PASS i control negatiu del port reproduït (blob antic exit 255; nou 28/28 PASS). [Evidència amb limitacions dels dobles](../../05-proves-i-evidencies/UC-081/2026-10-22-notification-native-underlock-cli.json). El workflow de #1176 inclou el nou test i les denegacions de production. **No** s'ha executat cap connexió MySQL, SMTP, HTTP, entorn PRE o PROD. La proposta de ledger durable UC008 i la migració d'orígens #819 continuen PENDENTS DE DECISIÓ; no es pot declarar UC081 completada operativament.


### 22/10/2026 — Bloqueig de paquet PAY de la candidata

La revisió del manifest `sif/config/pay-domain-deployment.json` de `main` ha confirmat **0/3** rutes necessàries del codi UC-008/081 de #1176: `IncidentDurableRequestGuard.php`, `IncidentCommandPreparation.php` i `IncidentOperationRecovery.php`. Encara que el mode durable sigui OFF, el nou `actions.php` fa servir classes d'aquestes rutes. Per evitar una publicació parcial s'ha escrit `sif/tests/run-uc008-pay-manifest-gate.cjs`, amb preflight read-only i `--require-ready` bloquejant, i s'ha registrat la [issue #1226](https://github.com/orgmeriemprismacat-del/verifactu/issues/1226) per al propietari del manifest compartit.

**Node 22.16.0:** prova nativa de 6 fixtures PASS, manifest sintètic sense tres rutes exit 2, manifest complet exit 0, sintaxi PASS. **No s'ha executat el builder PAY real, ni s'ha afegit una versió competidora del manifest.** Perímetre del codi UC-081 encara en candidata #1176; NO-GO de release fins a reconciliació additiva del manifest, decisions #819 i durable, proves MySQL/HTTP/menú PRE/E2E.
