# UC-107 — Auditoria de frontera i consolidació documental (16/10/2026)

> **RECTIFICACIÓ FUNCIONAL 16/10 — SUPERADA PER** [DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01](../../../00-control/01-governanca/DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01.md): el criteri de duplicat **ja existia al codi original** i és **DNI + CURS + ANY + MES amb `INSC CURS` 0/1** (pagament pendent inclòs). Les mencions antigues «decisió de clau/estats pendent» descriuen un tall obsolet, **no** la situació funcional vigent. Queden pendents el control transaccional dins dels escriptors, la recuperació i la privacitat. **Proves d'entorn, concurrència i E2E: [PENDENTS AL FINAL DE TOT EL DESENVOLUPAMENT](../../05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md), sense executar ara**. Els PASS locals citats són històrics i NO acrediten el nou HEAD.



> **REVALIDACIÓ 16/10 — SUPERADA PARCIALMENT PER [02](02-precheck-web-privadesa-2026-10-16.md):** la comparació inicial WEB/codi-drive descriu el blob previ; el precheck PHP ja està adaptat en #937 (sense exposar ID_INSC). El mutex i la recuperació d'error BES CANVIA existeixen en branca, no a main; el circuit complet continua NO-GO.

**Estat: PARCIAL · NO-GO · NO VERIFICAT.** Aquesta és una auditoria inicial revalidada contra `main@e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`, no una declaració d'execució completa del recorregut, ni una aprovació de política d'identitat. No s'ha fet merge, desplegament, migració ni activació de flags.

## Fonts i jerarquia

- `AGENTS.md` blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`; `00-control/01-governanca/registre-decisions.md`; `PROTOCOL-DECISIONS-2026-10-11.md`.
- Fitxa històrica `documentacio-pendent-validacio/06-fitxes-funcionals/uc-107.md`, blob `db9fc1ab54ce5fe85c0f83a9a61a61735b289b90`.
- UML històric `documentacio-pendent-validacio/07-uml-integrat/uc-107-detectar-inscripcio-duplicada.md`, blob `1d36394b010fa9193a1ccac7e1498f4821123ebf`.
- `web/ajax/inscripcioDuplicada.php`, blob `b023109f45ee7306273371e72f4312716e768fbd`, exactament igual al blob de `codi-drive/web-actual/ajax/inscripcioDuplicada.php`.
- `web/ajax/enviarInscripcio.php`, blob `e07c92e348e414e16296e76194e1a8450722facd`.
- `web/ConnexioBBDD_PreparedStatment.php`, blob `42776e8d4d7967203fdb254c3fdbac3ec254749d`.
- `web/InscripcioCurs.php`, blob `934c1a2519255e454e3fc452279817e98f2f4ac1`.
- PR relacionades #933 (UC-106, en branca), #886 (IDPAG, integrada segons registre de decisions), #888 (preu, integrada segons registre), #935 (UC-112 en branca), #874 (UC-014, en branca). Cal reconciliar-ne els heads i diffs abans de tocar fitxers compartits.

## Regla vigent i decisió absent

Objectiu funcional documentat: una mateixa persona/producte/edició no ha de provocar una alta i un efecte econòmic doble per reintent equivalent. **PENDENT DE DECISIÓ FUNCIONAL:** document/correu/identitat vinculant i estats acadèmics que permeten reobertura o una altra alta. No deduir identitat personal d'una coincidència de correu ni deduplicar per `IDPAG` (compartible per GRUP). La reserva persistent d'un **número IDPAG** (DEC-IDPAG-RESERVA-PERSISTENT) no és una reserva de plaça ni garanteix unicitat persona/edició. La fitxa/UML antics són antecedents amb revalidació parcial, **SUPERADA PER aquesta fotografia només la interpretació que el comparador AJAX ja equival a deduplicació transaccional**; no se superen regles funcionals.

## Traça comprovada i límits

1. `web/InscripcioCurs.php` ofereix modal de confirmació d'inscripció duplicada, però és UI, no guarda transaccional.
2. `web/ajax/inscripcioDuplicada.php` accepta GET o POST, consulta `inscripcions` amb `DNI/CURS/ANY/MES` i `INSC CURS` igual a `0` o `1`, i retorna el primer `ID` o cadena buida. És consulta sense lock de negoci, sense escriptura i sense correlació d'operació, intenció o cobrament. També pot revelar un identificador a un sol·licitant; permisos/privacitat HTTP pendents de prova.
3. `web/ajax/enviarInscripcio.php` conté un camí d'alta diferent: es comprova configuració DEV, s'invoca `reserveIdPag()` abans de preparar comunicació, i més endavant es fa `INSERT` a `inscripcions`. L'anàlisi del fitxer no ha acreditat una garantia comuna de lock/unicitat persona+producte+edició abans de l'alta. La reserva d'IDPAG és durable i separada de l'INSERT; si falla un pas posterior, el número reservat pot quedar consumit segons la decisió aprovada.
4. `web/ConnexioBBDD_PreparedStatment.php` implementa `reserveIdPag()` mitjançant `idpag_sequence` i named lock; el lock cobreix l'assignació numèrica, **no** la deduplicació acadèmica.
5. Els sistemes posteriors de Redsys (`DS_ORDER`) i factura/pagament tenen idempotències pròpies, però una alta amb `ID_INSC` o ordre diferent no queda protegida per aquestes claus per definició. Els errors de callback, cobrament efectiu, factura, outbox i recuperació E2E **no han estat executats ni acreditats en aquesta auditoria parcial**.

## Matriu de consolidació

| Fitxer | Estat | Motiu |
|---|---|---|
| `web/ajax/inscripcioDuplicada.php` | Ja consolidat byte a byte des de codi-drive; funcionalitat parcial | Igual blob; consulta sense lock, no executor UC-107 |
| `web/ajax/enviarInscripcio.php` | Adaptat respecte al llegat; no promotable en bloc | Ja conté IDPAG persistent i guardes DEV; falta verificar de manera completa tots els punts d'alta i reintents |
| `web/ConnexioBBDD_PreparedStatment.php` | Ja adaptat per reserva IDPAG, no resol UC-107 | Named lock només numèric; no ampliar-lo a una política acadèmica sense decisió |
| `web/InscripcioCurs.php` | Pendent de determinar per al flux sencer | Modal existent; cal seguir JS/callback real |
| Fitxa i UML històrics UC-107 | Preservats, no promocionats a cegues | Política de duplicats pendent i afirmacions de disseny que no són proves runtime |
| Detector transaccional de duplicats per persona/producte/edició | Funcionalitat no acreditada; implementació pendent de decisió | Definir estats, clau i concurrència abans de crear-lo |

## Proves i regressions pendents

**Revisió estàtica:** PASS d'identitat blob de l'endpoint `inscripcioDuplicada.php` entre WEB i codi-drive, i de lectura dels punts d'alta/assignació IDPAG esmentats. **Proves PHP/SQL/HTTP executades:** NO EXECUTAT. **MySQL concurrència, Redsys sandbox, SMTP, entorn DEV/PRE i E2E:** NO EXECUTAT. **GO:** NO-GO.

Casos a implementar/provar quan es determini la política i es reconciliïn fronts: mateix document+curs+edició amb dos clics i ordres diferents; mateixa edició amb identitats legítimament diferents però correu compartit; altra edició; cancel·lada/caducada; una alta i un cobrament; dues altes i un cobrament; dues altes i dos cobraments; retry després d'error de SMTP/INSERT; importacions i intranet; no duplicar notificacions; no reparar automàticament fets bancaris ni factures emeses. Els IDs de prova històrics DU-107-01..06 continuen com a disseny no executat.

## Dependències

UC-106 i UC-115 (reserva/aforament), UC-014 i UC-112 (alta, checkout, intenció/caducitat), UC-053/105 (conciliació) i DEC-IDPAG; no replicar cap canvi en fitxers propietat de #933, #935 o altres PR. Per tancar UC-107 cal inspeccionar el JS consumidor, tots els escriptors WEB/INTRANET/importacions, els headers HTTP/permís i les proves reals. Aquesta PR documental **no corregeix encara la cursa transaccional**, expressament bloquejada per la decisió funcional i la necessitat de coordinació amb els fronts d'alta.


## Ampliació de traça estàtica — consumidor JS i escriptors WEB

- `web/js1619773569/mostrarInscripcions.min.js`, blob `62beec20edb7009eecb86b5b1288e2287a032c94`: emet `GET ajax/inscripcioDuplicada.php` amb `dni/any/edicio/codiCurs`; quan la resposta HTML és buida, inicia una petició diferent a `ajax/enviarInscripcio.php`. La comprovació i l'escriptura no són una única operació transaccional acreditada. El modal `confirmInsc` té una protecció de handler `off('click.uc020')`, que no garanteix exclusió entre sessions.
- `web/ajax/enviarInscripcio.php`, blob `e07c92e348e414e16296e76194e1a8450722facd`: conté `INSERT INTO inscripcions` i `reserveIdPag()`, però cap invocació textual a `inscripcioDuplicada` ni `GET_LOCK` dins d'aquest fitxer. Existeixen controls de preu/promoció i lectures d'històric específiques, que **no s'han d'equiparar** a unicitat d'alta. Cal cercar proteccions indirectes o constraints SQL abans d'afirmar un doble INSERT real.
- `web/ajax/enviarInscripcioAfiliat.php`, blob `14f43fa54a7b107539d11f125a587fa777592b9a`: `reserveIdPag()` i `INSERT INTO inscripcions`; cap invocació textual a `inscripcioDuplicada` o `GET_LOCK`. Revisió específica de precondicions i guarda acadèmica encara pendent.
- `web/ajax/enviarInscripcioPack.php`, blob `c01bf78c3c6fbf4e6fe3609220ab888b60bce050`: `reserveIdPag()` i inserts d'inscripció dins d'una transacció PACK; la transacció de lot no equival a lock global persona/edició. Preservar IDPAG compartit entre participants legítims.
- `web/ajax/enviarInscripcioTaller.php`, blob `d0ed15ac52ee8da53a12b3f1c941c07f3d16f29b`: `reserveIdPag()` i `INSERT INTO inscripcions`; la consulta d'històric trobada no és un detector universal.
- Matriu de resultat: els cinc fitxers runtime anteriors són **existents i adaptats parcialment**, però queda **pendent de determinar** si els constraints de MySQL o les dependències invocades bloquegen la cursa real. No s'han alterat perquè són escriptors compartits amb UC-014/015/106 i manca política aprovada sobre reingrés, edició i identitat.

**Defecte a demostrar:** TOCTOU (time-of-check-to-time-of-use) entre la consulta AJAX i l'INSERT, en dues sessions amb dues peticions equivalents. **Prova reproduïble pendent (DU-107-07):** dues sessions MySQL 8 amb barrera, el mateix subjecte/curs/edició i dos IDPAG; verificar una única alta autoritzada o conflicte determinista, sense segon correu, segon cobrament ni factura. Abans de modificar cap writer, inspeccionar DDL/índexs i les branques de les PR propietàries. L'absència textual de `GET_LOCK` no prova per si sola absència de locks indirectes o d'índexs únics.

**Proves d'aquesta ampliació:** lectura de blobs i cerca estàtica de callsites: PASS; execució PHP, SQL, dos navegadors, SMTP, Redsys, worker i E2E: NO EXECUTAT. **GO:** NO-GO.


## Diagnòstic d'esquema i inventari de dades (segon increment)

- L'esquema **candidat**, no equiparable a esquema físic verificat, `web/database/schema-candidates/web_dev_separated_candidate_2026-10-11.sql` declara `inscripcions` InnoDB; la definició `CREATE TABLE` no imposa una unicitat `DNI+CURS+ANY+MES`. Cal verificar índexs posteriors i constraints de BD desplegada; no es dedueix que una migració candidata estigui activa.
- `web/database/migrations/2026_10_14_group_enrollment_idempotency.sql` defineix `group_enrollment_attempts.REQUEST_KEY` únic i `IDPAG` únic **en la taula d'intents de GRUP**, no en `inscripcions`. És idempotència d'un intent de grup i no una política universal d'alumne/edició.
- L'alta ordinària `web/ajax/enviarInscripcio.php` inicia una transacció local per reclamar promocions si `$hasPromotion`; la via sense promoció no evidencia cap transacció conjunta de control duplicat + alta. L'efecte promocional és diferent de l'exclusió de dues matrícules.
- S'afegeix `web/database/diagnostics/UC107_POSSIBLE_DUPLICATE_ENROLLMENTS_READ_ONLY.sql`, **només SELECT**, que retorna nombres agregats per coincidència de `DNI,CURS,ANY,MES` en estats `0/1`, sense revelar identitats o decidir si les files són il·legítimes. Un duplicat candidat pot correspondre a un reingrés o canvi vàlid, a comprovar amb l'expedient.
- **Prova diagnòstica:** SQL revisat estàticament, **NO EXECUTAT en MySQL**; cap dada real llegida, cap migració aplicada, cap activació. La consulta no és una prova de concurrència; continua pendent DU-107-07 i decisió funcional sobre estats/reingressos.

**Classificació de nou artefacte:** diagnòstic creat i versionat; no modifica escriptors, no altera les fonts històriques i no interfereix amb els treballs de GRUP/UC-014.


## Increment de codi aïllat — classificació conservadora (16/10/2026)

- Creat `web/inc/Uc107DuplicateCandidateClassifier.php`, classificador pur sense connexió BD ni efectes. Només compara documents normalitzats textualment amb CURS, ANY i MES exactes; no utilitza correu ni IDPAG com a identitat. Qualsevol coincidència exigeix `REVIEW_REQUIRED`; cap coincidència només dona `NO_MATCH_OBSERVED`, **mai autorització d'alta**. Tots els resultats declaren fals `enrollment_authorized`, `payment_authorized` i `invoice_authorized`.
- Creat `web/tests/uc107_duplicate_candidate_classifier_test.php`: casos sense coincidència, doble candidat, edició diferent, correu compartit, IDPAG indiferent i dades invàlides.
- **PASS local:** `php -l` per dos fitxers i runner PHP CLI amb 9 assercions, sobre contingut preparat i publicat de manera equivalent a la branca. **NO EXECUTAT:** prova contra MySQL, HTTP, concurrència, integració als writers i DEV/PRE; no significa una UC implementada.
- El classificador **no està connectat** als endpoints compartits, no decideix reingrés/baixa/canvis i no és un lock ni una garantia de concurrència. És una peça preparatòria segura per al front que integri una decisió funcional aprovada. No s'ha tocat `original/`, `codi-drive/`, ni cap escriptor de l'alta.
- Main ha evolucionat fins `ec5b776ce2a7c9146a2577744c2adc0c705aa092` en aquest tall; cal tornar a comparar immediatament abans d'integrar la PR. **GO continua NO-GO.**


## Revalidació d'evidència de proves — 16/10/2026, continuació

S'han executat `php -l` dels dos PHP i `php web/tests/uc107_duplicate_candidate_classifier_test.php` sobre còpies locals a `/mnt/data/uc107`: **PASS de sintaxi 2/2 i 9 assercions**. Tanmateix, la verificació Git blob amb `git hash-object` ha identificat SHA locals `0386eb7cbcb3745a3332334521b3605d80c249d3` i `8690e0614f32d172e1156dc04fcfab57eb6eafb1`, diferents dels blobs de la PR `23b67759e22ec4d8f670e5b177b8c9e0c4d2cfdf` i `400451417c2bf7af5830d395c35c9b9c61b172f5`. Així, les proves **NO acrediten execució byte a byte del codi publicat**; mantenir com a **NO VERIFICAT sobre head PR** fins a materialització/comparació exacta. No presentar aquest PASS local com CI ni com prova de la versió publicada. Sense canvi en el runtime ni en el gate NO-GO.

El `main` observat en aquesta represa és `94c00768ee1e04074305431adf3d19035f5b4e6d`, mentre que la PR #937 encara basa en `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`. Reconciliar i revisar els canvis sobre main abans de qualsevol integració; no fer merge automàtic.
