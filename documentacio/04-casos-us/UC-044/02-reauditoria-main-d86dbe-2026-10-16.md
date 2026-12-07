# UC-044 · Reauditoria independent i consolidació incremental — 16/10/2026

> **Vigència:** aquesta addenda complementa [el dossier històric](00-auditoria-consolidacio-2026-10-15.md) i [el contracte implementat en branca](01-manteniment-mapping-web-2026-10-16.md). **SUPERADA PER aquest tall:** la fotografia de `main@ac7ca979` com a últim main revisat; els SHAs anteriors continuen sent evidència històrica, no estat actual. **Cap prova local antiga acredita automàticament aquest nou HEAD.**

## 1. Identitat, decisions i límits

- Repositori `orgmeriemprismacat-del/verifactu`; **main revisat** `d86dbe48e24dc3156296b071f99cc0354ad4f418`. Merge base de #930: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; abans del present lot #930 tenia head `d4b311af4a512af45450d71039631c2ef715cf5d`, **3 commits ahead / 102 behind** respecte de main. Això no prova conflictes de fitxer ni que s'hagin integrat els canvis nous.
- `AGENTS.md` blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`; registre de decisions blob `384772e83d6d31df6d1cf3aa6fd5d7869bb4df0f`; `PROTOCOL-DECISIONS-2026-10-11.md` blob `cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`. La decisió **DEC-GOV-2026-10-11-01** consta com a **entrada del registre**; no es pressuposa cap fitxer autònom amb aquest nom.
- [Contracte grup↔document](../../05-bases-de-dades/CONTRACTE-WEB-FACT-RELS-GRUP-FACTURA-SIF-2026-10-11.md) blob `70acd2c83f01c71502e7bf79c6e4b9082e73fef8`; l'estat del DDL de WEB de l'11/10 està **SUPERAT PER** l'avís del 14/10 i [la matriu P1](../../../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md): la responsable comunica migració inicial efectuada, però no s'han llegit físicament files, índexs ni dades. **No repetir el bootstrap**. Les dues migracions UC-044 de manteniment continuen només preparades, no executades.
- Contracte vigent: `WEB.fact_rels` vincula grup `FACTURA_RELACIONADA` ↔ document SIF confirmat; `SIF.fact_rels` conserva inscripció/línia/origen. No inferir autorització de PDF ni atribució fiscal individual del grup. No crear un segon writer/outbox ni restaurar escriptures legacy.

## 2. Recorregut executable contrastat, no només classes

1. Emissió integrada: `InvoiceService` → `InvoiceRepository` (blob `5b988e6b8e0ff79b30ffc26389d732c21689f100`) → factura, línies, fact_rels, registre/cua fiscal. La línia unívoca es vincula si existeix; absència/ambigüitat no s'inventa. Consulta directa i resolta a `InvoiceReadRepository` (blob `f6760847ad4fbcb918afe56bae35c1cf2f7c91e1`), rectificacions sense duplicar orígens.
2. Escriptor posterior al commit `WebInvoiceRelationWriter` (blob `a4ab7ac4f00ad2caf1fa4a15f59306298d207fbf`) i `sync-web-invoice-relations.php` (blob `0f439056fd5691c8b6dba5119ada4f8af6291a10`) **integrats per #838**, però dades/flags, procés executat i recuperació real no verificats aquí. #997 té correccions candidates al worker **en branca**, no assimilables a main.
3. Candidat manual de #930: `intranet/facturacio-relacions.php` GET amb sessió/ACL; JavaScript → `intranet/ajax/sif/sifFactRelations.php` POST amb Same Origin, CSRF i actor refrescat → HMAC signat → `sif/public/api/fact-relations/manage.php` amb rol i flag independent. `FactRelationMaintenanceService` exposa `view/preview/confirm/history`; política `MARK_REVIEW/VERIFY_LINK/REPAIR_GROUP`. Es compara SIF contra grup, ANY/ENTITAT, línia i document; no s'autoritza mutació fiscal o econòmica.
4. Confirmació: ordre `PREPARED`, hash material i auditories al SIF; bloqueig de comanda, lectura/revalidació sota locks, actualització CAS **només** de `WEB.fact_rels.FACTURA_RELACIONADA/SYNC_STATE`, relectura de postcondició i event WEB immutable en el mateix commit. Posteriorment es finalitza SIF. No hi ha atomicitat distribuïda.
5. Error o interrupció: conflicte conegut → cap modificació WEB i resultat SIF `REVIEW_REQUIRED`; error de xarxa/commit ambigu → reintentar **la mateixa** clau. Rebut WEB d'operació ja aplicada → recuperació sense segon UPDATE, retorn marcat històric. La consulta posterior és necessària per acreditar el mapping actual. Cap SMTP ni notificació externa automàtica forma part d'aquesta UC.

## 3. Procedència per fitxer i titularitat

| Peça | Classificació al tall |
|---|---|
| `sif/src/Repository/InvoiceRepository.php`; `InvoiceReadRepository.php` | **JA CONSOLIDATS A MAIN**. |
| `sif/src/Service/WebInvoiceRelationWriter.php`; `WebSifInvoiceBridgePlanner.php`; `sif/scripts/sync-web-invoice-relations.php` | **JA CONSOLIDATS** per #838, subjectes als gates i proves d'entorn. No s'han editat. |
| `sif/src/Service/LegacySyncService.php` (`3e01a882...`), `sif/src/Repository/LegacySyncRepository.php` (`050ebcdc...`) | **PARCIAL / MAIN**; resum llegat i verificador posterior són propietat de #946 (OPEN/DRAFT, head `1579155deca390e8cf64db44ef6db05648faa41a`). |
| Política, contracte, store PDO, endpoint, pàgina, proxy, JS, dues migracions, tests i dossier `UC-044` de #930 | **ADAPTATS/NOVES EN BRANCA; PENDENTS DE PROMOCIÓ A MAIN**, no desplegats ni migrats. La present continuació modifica només el diagnòstic DEV, les regressions específiques i la documentació de #930; no edita els escriptors d'altres fronts. |
| `sif/scripts/inspect-fact-relations-uc044.php` i el seu runner CLI | **ADAPTAT EN LA MATEIXA PR #930**: lectura select-only DEV, UUID mixt `ascii_bin` normalitzat amb `LOWER` per concordar amb el writer/mantenidor; regressió nova, no executada encara sobre PHP. No altera dades ni permisos. |
| `intranet/alumnes-factura.php` a main (`97ce48992fe4a09a783cab3248e2b7ba24ef2ab2`) | **JA CONSOLIDAT**; `codi-drive/intranet-actual/alumnes-factura.php` (`46c272b09ac4a0cd288e5c31d1dcf4ae208fa4cc`) **SUBSTITUÏT** perquè no incorpora les portes actuals. |
| `original/intranet/alumnes-factura.php` (`ce505f9bf1e61ae46cac804a5a69fdbe8d18e5c9`) | **ORIGINAL IMMUTABLE**, referència històrica, mai restaurar escriptura fiscal. |
| Fitxa `documentacio-pendent-validacio/06-fitxes-funcionals/uc-044.md` (`287570db17b8c99ea87e711857b2eb7470f0868a`) i UML antic | **PENDENT DE REVALIDACIÓ**; es conserven i no es promocionen com a executable. La pretensió antiga que `ID_FACTURA_LINIA` mai s'emplena és **SUPERADA PER** `InvoiceRepository` actual. |
| Correcció d'origen fiscal, reconciliació històrica, origen econòmic, notificació i permisos individuals de document | **FORA DEL WRITER MANUAL UC-044**: UC-074, UC-011/053/082, UC-002/056, UC-058 i UC-055/080. No declarar implementació fictícia. |

Comparació de rutes canviades: intersecció **buida** de #930 amb les PR actives #946, #997, #918, #992, #876 i #926, així com amb #838. Això no descarta incompatibilitats semàntiques, però evita duplicar fitxers propietat d'altres fronts. Les dependències canòniques compartides `WebSifInvoiceBridgePlanner`, `WebInvoiceRelationWriter`, `InvoiceReadRepository`, `SifDatabaseCredentialBoundary` i `SifInternalIncidentClient` conserven els mateixos blobs entre `ac7ca979` i `d86dbe48`.

## 4. Proves i evidència diferenciades

| Comprovació | Resultat de **la present reauditoria** |
|---|---|
| Revisió estàtica de main, política, servei, store, migracions, ACL, proxy, JS i contracte | **REVISAT** als blobs identificats; no equival a PASS E2E. |
| 7 regressions JS del fitxer real `intranet/js/facturacio-relacions.js`, blob `33053208757154387112602eea23053732c4e1d5`, executat en V8 amb DOM/fetch/sessionStorage simulats | **7 PASS / 0 FAIL**. No navegador, HTTP, CSRF o MySQL reals. |
| 3 regressions noves al runner `sif/tests/run-uc044-maintenance-no-db.php`: orígens SIF contradictoris, replay històric després d'un canvi WEB, clau idempotent reutilitzada per una altra factura | **CODI PUBLICAT** al commit `69993156a0052619ceff52c07328692268c06810`; **PHP NO EXECUTAT** en aquesta reauditoria. El log local anterior no les cobreix. |
| PHP local, lint i V8 registrats anteriorment al fitxer `2026-10-16-maintenance-local.log` | **EVIDÈNCIA HISTÒRICA DE LA BRANCA**, no s'ha reproduït tota la suite amb el nou runner. |
| CI del head `d4b311af...` | **15 workflows failure**; job UC-044 `116959347978` **0 steps**. Reintent explícit del mateix job `117021046453`: **failure, 0 steps**. No atribuir a un error PHP sense logs/pasos executats. |
| CI del head posterior `69993156...` | **FAIL a nivell de workflows** a consulta immediata; contrastar passos i execució després dels canvis documentals. |
| PDO MySQL real/índexs/privilegis, concurrència amb #838/#997, migracions, browser, HTTP HMAC i parelles DEV/PRE | **NO EXECUTAT**. |
| FTP, PRE/PROD, factures/emissió fiscal, AEAT, pagaments, SMTP, flags i permisos reals | **NO EXECUTAT**, intencionadament. |

**Risc de consulta per índex:** el mantenidor i el writer #838 empren `LOWER(SIF_UUID_FACTURA)=?` mentre l'índex WEB definit és per `SIF_UUID_FACTURA` en `ascii_bin`. Cal verificar amb `EXPLAIN` i dades representatives si la lectura/bloqueig provoca full scan o contenció; **no s'ha reproduït ni es qualifica com a defecte confirmat**. Un canvi unilateral a igualtat binària podria perdre la tolerància a UUID legacy amb majúscules; revisar coordinadament el contracte i el writer propietari, no crear un escriptor competidor.

## 5. Pendents separats de l'aprovació operativa

**Codi i dependències:** #930 encara no està a main; falta evidència PHP del nou runner, CI amb passos reals, revisió de compatibilitat amb #946/#997 i política per grups/referències legacy que no tenen evidència fiscal suficient. La pantalla existeix com a URL directa, no està acreditada la seva descoberta des del menú general.

**Decisions:** no convertir una consulta documental en reparació d'origen fiscal o autorització de PDF. L'abast extra del disseny UC-044 històric requereix classificador i decisions del seu front. La futura BD WEB PROD `web` després del cutover requerirà revisió del parell exacte del mantenidor; avui es limita a `factures/gestio`.

**Configuració/dades:** flags UC-044 a OFF, rols separats, HMAC, URLs same-environment, compte WEB dedicat, permisos per columna, triggers d'historial, InnoDB, volum i duplicats reals, àmbit ANY/ENTITAT, backfill i estat efectiu del pont. Dues migracions noves de manteniment **no aplicades**. Verificar primer a DEV amb autorització per a proves; les verificacions diferides de PRE/PROD es respecten.

**Decisió de release:** DOCUMENTAT i IMPLEMENTAT **a #930**, JS provat amb dobles; PHP nou, MySQL/E2E, CI útil i publicació a main **no acreditats**. **UC-044 GLOBAL NO ACABADA / NO-GO**. Cap merge, FTP, DDL, dades, desplegament o flag efectuat per aquesta reauditoria.

## 6. Control de concurrència de main posterior al primer tall

La branca `main` ha avançat posteriorment a `d457be972dbef5c3a3f210e652a7c494d8e2f3ca` (**12 commits nous** des de `d86dbe48`). La comparació de GitHub retorna **8 rutes afectades**, totes a `UC-107` o fitxers `web/inc/Uc107*` / proves UC-107; **cap coincideix** amb les rutes de #930 ni amb les dependències UC-044 compartides identificades. No s'audita UC-107 en aquest lot, només s'ha comprovat la no-interferència de rutes. El tall de codi UC-044 continua essent el mateix; el main nou substitueix el SHA de referència per a comprovacions futures.

Abans de l'última addenda documental, #930 era `96e25e704b2a0e6ce74646504b624ca430090b24`, **6 ahead / 114 behind** de `main@d457be97` amb merge base `ac7ca979`. La comparació indica divergència, **no una fusió ni un conflicte confirmat**.

El CI UC-044 d'aquest head (`workflow_run 38915899325`, job `117023162311`) torna a donar `failure` amb **zero steps**, sense execució PHP constatada. Els tests nous continuen pendents d'un runner funcional o d'una execució local real. No repetir noms de tests com a PASS sense evidència.

## 7. Defecte d'inspecció detectat i correcció pròpia (sense duplicar fronts)

A l'inspector `sif/scripts/inspect-fact-relations-uc044.php` s'ha detectat una divergència del predicat: feia `WHERE SIF_UUID_FACTURA = ?` sobre una columna WEB `CHAR(36) CHARACTER SET ascii COLLATE ascii_bin`, mentre que el writer #838 i el mantenidor de #930 llegeixen `WHERE LOWER(SIF_UUID_FACTURA)=?`. Per tant, un enllaç legacy amb UUID en majúscules **podia no aparèixer al diagnòstic** encara que existís; no es pot afirmar que cap fila de producció estigui afectada sense consultar dades reals.

**Correcció de codi:** commit `d63f9937e81f9e5bcfdc9730bde84076acbf4c04`, mateix inspector CLI, predicat `LOWER(SIF_UUID_FACTURA)=?`; continua `DEV_ONLY`, amb compte `SELECT` segregat, límits i sortida redaccionada, sense escriptura. **Regressió:** commit `a95f1d23bebe5dacdb471c0c8f2aebf8e284e14d`, `sif/tests/run-uc044-cli-no-db.php`, fixture amb `SIF_UUID_FACTURA` en majúscules que exigeix el predicat normalitzat. El runner inclou ara **10 casos CLI**; manteniment simulat inclou **32 casos** (tres afegits). Tots els casos PHP afegits continuen **NO EXECUTATS** en aquesta reauditoria: GitHub Actions no ha arribat a iniciar cap pas i no hi ha còpia local verificable del repositori complet.

**SUPERADA PER aquesta correcció:** l'afirmació històrica del dossier `01-manteniment-mapping-web-2026-10-16.md` que tots els PHP de diagnòstic de #930 resten *byte a byte* sense canvis. Es preserva l'històric; ara l'inspector està adaptat per un defecte propi reproduïble per inspecció de SQL i collation. El cost d'índex/rendiment de `LOWER` encara requereix `EXPLAIN` real, sense modificar el writer #838 des d'aquest front.

## 8. Revisió final de decisions posteriors a `main@d457be97`

`main` ha avançat després del segon tall a `b3673d625adf2ded061e26f5eda278ae0b26a674` (10 commits addicionals). La comparació indica canvis en UC-020/UC-020a i UC-107 i al registre de decisions, **sense cap canvi en els fitxers UC-044 ni dependències compartides**. El registre actual és blob `a05cf00d086e419a6ecb6e266c0079b4042ae762`; la seva diferència incorpora una nova decisió de fallback acadèmic i actualitza DEC-UC107, **no canvia el contracte UC-044**. Aquest control es limita a compatibilitat, sense entrar als fronts aliens. L'avanç de main no autoritza merge de #930 ni prova cap desplegament.
