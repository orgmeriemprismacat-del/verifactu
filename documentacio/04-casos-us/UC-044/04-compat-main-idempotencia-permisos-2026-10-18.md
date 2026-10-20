# UC-044 · Compatibilitat amb `main` i idempotència amb privilegis mínims

**Data:** 18/10/2026. **Abast:** exclusivament consulta i manteniment auditat del vincle `WEB.fact_rels` ↔ SIF de UC-044 i dependències directes; no emissió, pagament, PDF, AEAT o mutació d'origen fiscal.

> **VISTA VIGENT DEL PRESENT LOT. SUPERADA PER aquesta addenda**, per a la preparació estructural i el contracte de privilegis, la fotografia anterior que només confrontava `#930@98b11dbc` amb `main` antic. Es conserven els dossiers 00–03 i els seus SHA històrics; els canvis actuals continuen només en branca i no equivalen a integració.

## 1. SHA, font i composició sense merge

- PR propietària: [#930](https://github.com/orgmeriemprismacat-del/verifactu/pull/930), HEAD de partida `98b11dbc8c5e594dc495861dc31f20f5e0b22567`, base/merge-base històric `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.
- `main` capturat per a la composició: `ae658a01e82964281ab362dd01c89dd441b589c4` (tree `b92484bb39768911e9cd8f47665add766537923d`).
- **Branca de contrast, no PR competidora ni merge:** `audit/uc044-main-compat-20261018-ae658a01e`, commit inicial `f34d060a71920201f1216a910ffd45491ca209da`. Un únic commit amb els 29 blobs exactes de #930 sobre aquell `main`. Comparació comprovada: **ahead 1 / behind 0 i 29 fitxers afegits**, cap ruta preexistent a main sobreescrita. La PR #930 original no s'ha reescrit ni fusionat.
- No s'han fet rebase, merge, FTP, migracions, configuracions de hosting, dades reals o flags. Aquesta compatibilitat és **de composició de fitxers**, no prova d'execució.

**Dependències:** `WebSifInvoiceBridgePlanner`, `WebInvoiceRelationWriter`, `InvoiceReadRepository`, `SifDatabaseCredentialBoundary`, `SifAuditEventRepository`, `OperationalEventRepository`, `SifInternalIncidentClient` i ACL intranet mantenen els mateixos blobs entre la base de #930 i `main@ae658a01`. Les dependències `InvoiceRepository` (`00638065ba0d4d29d428172a344ccf1dbe3d0232`) i `InternalApiAuthenticator` (`23b43d847d8781e746d6571bc7c6f7dc31424ada`) **han avançat a main** i es conserven de main en la branca de contrast; no s'han restaurat còpies antigues. `AGENTS.md` actual `8ece6077a291e927a528219a3fc70a4564fadaef`.

## 2. Defecte de contracte d'accés MySQL corregit

La taula SIF `fact_relation_maintenance_command` defineix `KEY_HASH` com a identitat immutable de la petició idempotent. La migració de #930 restringeix el compte d'aplicació a `SELECT/INSERT` i `UPDATE (STATUS,RESULT_JSON,FINISHED_AT)`, **sense UPDATE de KEY_HASH**.

**Abans, codi de #930:** `prepare()` feia un `INSERT ... ON DUPLICATE KEY UPDATE KEY_HASH=KEY_HASH`. Malgrat ser un no-op funcional, en la branca de duplicat demana permís UPDATE per una columna deliberadament immutable. Per tant era incompatible amb el GRANT per columna documentat, especialment en el replay posterior a una resposta HTTP perduda.

**Ara:** el mateix `INSERT ... ON DUPLICATE KEY UPDATE STATUS=STATUS` fa el no-op sobre una columna expressament autoritzada, i el `SELECT ... FOR UPDATE` posterior segueix comparant `INPUT_HASH`, retornant la comanda anterior o `UC044_IDEMPOTENCY_CONFLICT`. **No es modifica ni es deixa mutable el hash**: la columna `KEY_HASH` continua sense UPDATE per l'usuari d'aplicació. No s'ha alterat el DDL ni s'han concedit privilegis.

- Codi: commit `aea6fb7b23a77875215cfd03466dcd432c8d8b3a`, `sif/src/Repository/PdoFactRelationMaintenanceStore.php`.
- Regressió: commit `d639b95c428d60111fcaee74d0334500dd8688e1`, `sif/tests/run-uc044-maintenance-no-db.php`: el runner conté **41 casos** i prova que el replay utilitza només `STATUS=STATUS`, conserva una sola comanda i un sol rebut WEB.
- Font semàntica: [MySQL 8.4, `INSERT ... ON DUPLICATE KEY UPDATE`](https://dev.mysql.com/doc/refman/8.4/en/insert-on-duplicate.html), [`UPDATE` i privilegis de columna](https://dev.mysql.com/doc/refman/8.4/en/update.html), [`GRANT` per columna](https://dev.mysql.com/doc/refman/8.4/en/grant.html).

**Verificació efectuada en aquesta continuació:** lectura i comparació estàtica del SQL real, la migració i el test publicat. **PHP natiu / test del GRANT amb MySQL real: NO EXECUTATS**. No qualificar-ho de PASS de MySQL sense executar-lo amb un usuari amb els permisos finals.

## 3. Recorregut i recuperació que resten delimitats

1. Pantalla intranet autenticada, ACL i CSRF → proxy amb HMAC → API PAY amb rols UC-044.
2. `view/preview` llegeix SIF i WEB; confirmació exigeix `reason`, fingerprint i clau idempotent.
3. `prepare()`: intent immutable `PREPARED`, idempotència i audit a SIF; el reintent no ha de modificar la columna immutable.
4. `execute()`: locks/revalidació de pertinença SIF, UPDATE CAS únicament de `WEB.fact_rels.FACTURA_RELACIONADA/SYNC_STATE`, rebut WEB immutable en el mateix commit; finalització SIF.
5. En commit ambigu, recuperar el rebut només si coincideixen UUID_RUN, UUID_ITEM, UUID_FACTURA, INPUT_HASH i el resultat interior. Conflictualitat fiscal/històrica o manca de grup: blocar reparació i derivar a UC propietària. `MARK_REVIEW` no implica permís fiscal ni atribució individual del PDF.
6. Cap correu, PDF/QR, cobrament, registre AEAT o canvi d'origen fiscal és executat pel mantenidor.

## 4. Proves i límits

**Evidència estàtica nova:** [10 comprovacions PASS sobre els blobs Git exactes de #930 i la branca de contrast](../../05-proves-i-evidencies/UC-044/2026-10-18-grant-main-compat-static.json). Comprova SQL d'upsert, GRANT documentat, revalidació del hash material, absència de solapaments de rutes i blobs iguals del store/runner. **No és un PASS PHP/MySQL**. El runner incorpora 41 casos, però l'execució nativa segueix pendent.



| Comprovació | Estat |
|---|---|
| Comparació de trees i 29 paths, SHA de composició | **PASS, verificació estructural Git** |
| Regressió `duplicate_key_upsert_uses_only_mutable_columns` | **AFEGIDA AL RUNNER; NO EXECUTADA** |
| Runner complet `sif/tests/run-uc044-maintenance-no-db.php` (41 casos) | **NO EXECUTAT en aquesta continuació** |
| Proves 8/8 PHP de política del 18/10 | Evidència històrica a HEAD anterior, **no extrapolable** al nou HEAD |
| GitHub Actions de #930, PHP/unit/intranet | **FAIL de CI sense steps**; no consta una fallada PHP executada |
| MySQL DDL, privilegis/GRANT per columna, concurrència, caigudes entre commits | **NO EXECUTAT**; demana entorn real i autorització |
| PRE/PROD, navegador HTTP/CSRF/HMAC, FTP, AEAT, PDF, SMTP, flags | **NO EXECUTAT** |

**Pendent abans de proposar integració:** executar les 41 proves PHP i la resta dels runners en una instal·lació PHP disponible, amb els seus SHA; resoldre la manca de runner Actions; revalidar el `main` que segueix avançant; provar `GRANT UPDATE(STATUS,RESULT_JSON,FINISHED_AT)` en un esquema de proves segregat, dues connexions MySQL i commits amb fallada; validar dades/índexs/ANY/ENTITAT i dependències amb #946/#997/#918/#992. Només després discutir GO de codi i, de manera independent, GO d'entorn.

**Conclusió:** composició de fitxers preparada, conflicte de GRANT de replay corregit i regressió publicada a **la PR propietària**. **UC-044 NO ACABADA / NO-GO**. Cap merge, desplegament, migració, FTP ni activació de flags.

## 5. Intent de reproducció nativa i bloqueig independent de codi

L'entorn d'aquesta continuació disposa de **PHP CLI 8.4.24 i Node 22.16.0**, però no té una còpia de treball del repositori muntada; l'intent `git ls-remote https://github.com/orgmeriemprismacat-del/verifactu.git HEAD` ha fallat per resolució DNS del host GitHub. La consulta i els canvis al repositori s'han efectuat amb el connector GitHub. **No s'ha executat falsament el runner de 41 casos fent servir fragments o fixtures que no siguin els fitxers exactes de la PR.**

CI propi del HEAD `7703e899dff0a462d1aeb80b3502123e0fc204df`: workflow `39151524838`, job `117745983375`, `failure` amb **zero passos** i cap execució PHP acreditada; el backend de logs no proporciona un resultat de proves. S'han executat **10 comprovacions estàtiques** sobre blobs Git i arbres (fitxer JSON enllaçat més amunt), no tests PHP ni MySQL. **Pendent real:** obtenir runner GitHub funcional o worktree local amb els SHA exactes per executar la suite i el lint; posteriorment proves MySQL, permisos i E2E amb autorització.

La revalidació de dependències del 18/10 confirma `#838` MERGED; `#946/#997/#918/#992/#876` continuen OPEN/DRAFT. No s'han utilitzat fitxers d'aquestes PR com si fossin a `main`.

## 6. Addenda 20/10/2026 — integritat del replay terminal

**Tall consultat:** `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`, PR #930 anterior `473c0fc6cbb44265cca0e72afed1524365b31f73`. La branca de #930 continua sent la propietària del mantenidor; els avanços aliens de main no són una autorització de merge.

**Defecte estàtic corregit:** `PdoFactRelationMaintenanceStore::execute()` acceptava `RESULT_JSON` d'una comanda SIF terminal només perquè `STATUS != PREPARED`, sense revalidar que el JSON representés el mateix `UUID_ITEM`, `UUID_RUN`, estat i resultat. La recuperació del rebut WEB ja estava protegida, però aquest camí de replay terminal no ho estava. Amb un resultat persistent inconsistent podria retornar una afirmació històrica errònia.

**Canvi:** commit `b970ba8c236f7b81f923fd29ecc66cf56a1fa067`. El replay terminal exigeix `STATUS` a `APPLIED|NO_CHANGE|REVIEW_REQUIRED`, resultat objecte, mateixa identitat `uuid_item`/`uuid_run`, estat exacte i coherència `ok` amb `STATUS`. En contradicció retorna `UC044_STORED_RESULT_CONFLICT` i no executa cap escriptura WEB. El camí `PREPARED` i recuperació WEB no canvien.

**Regressió:** commit `f315acabe47f086da07d5ccfae0baa0192c5dbb2`, `terminal_replay_rejects_inconsistent_stored_result`; ara **42 casos** al runner `sif/tests/run-uc044-maintenance-no-db.php`.

**Verificació:** lectura estàtica i blobs de Git comprovats; **PHP 42 casos NO EXECUTAT en aquesta addenda** (no hi ha worktree muntat amb els fitxers complets; la connexió GitHub per `git` no té resolució DNS). CI i proves MySQL/HTTP pendents; no és un PASS d'execució. **SUPERADA PER aquesta addenda** la suposició que el replay d'una ordre ja terminal era segur només perquè existia `RESULT_JSON`. #930 continua DRAFT / NO-GO, sense merge, SQL executat, FTP, secrets, flags o desplegament.
