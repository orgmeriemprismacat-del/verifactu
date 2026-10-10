# UC-071 — projecció del motiu de canvi de curs a la INTRANET

Data: 11/10/2026. **Estat: CODI PREPARAT A BRANCA; NO DESPLEGAT NI VALIDAT AMB MYSQL.**

## Continuïtat de l'auditoria de `intra_dev`

- `model_calendaris`, `apartats_` i `calendari_moduls`: excloses del greenfield INTRA, no s'esborra cap taula en una instal·lació parcial ni en producció.
- `motiu_canvi`: mantenir els camps històrics; les sis columnes de correlació i l'índex UNIQUE nullable `SIF_UUID_EVENT` ja són al greenfield DEV/PRE i a la migració DEV `2026_10_11_000002`.
- Esquema de nova instal·lació: 15 taules (11 legacy + 4 noves); un DEV antic amb `model_calendaris` pot conservar-ne 16 sense ser automàticament incorrecte.
- **UC-071, no UC-004:** el canvi de curs ja lliura `reason` a `CourseChangeCommandService`, que el desa al SIF a `course_change_event.REASON`. Aquesta PR només completa el registre administratiu local, sense crear cap nou registre fiscal.

## Codi incorporat en staging

- `intranet/CourseChangeReasonProjector.php`: comprova estat `COMPLETED`, UUID SIF, inscripció origen i destinació, motiu, actor i correlació. Fa INSERT idempotent per UUID, bloqueig/consulta `FOR UPDATE` i compara el payload. Repetir exactament el mateix UUID i contingut reutilitza la fila; reutilitzar-lo amb contingut diferent retorna conflicte, no sobreescriu.
- `sif/src/Service/CourseChangeEconomicExecutionService.php`: en la resposta de reintent econòmic ja completat, inclou també origen, motiu i actor originals, per no perdre context en el camí `COMPLETED` del reintent d'execució econòmica.
- `sif/src/Service/CourseChangeCommandService.php`: les **respostes d'escriptura** retornen `administrative_reason_context.reason` i `initiator_actor_id` originals de `course_change_event`. La consulta genèrica `status()` no exposa el context privat. En un reintent per un altre operador, **no** s'atribueix el canvi al nou operador.
- `intranet/ajax/alumnes/realitzarCanviCurs_CanviCurs.php`: overlay de l'endpoint legacy, **no substitució desplegada**. Exigeix que el motiu rebut coincideixi amb el motiu original SIF i conserva l'actor iniciador; si el context privat falta o divergeix, falla tancat. Crida la projecció en els tres punts que reben `COMPLETED`: confirmació reutilitzada, resposta de fase econòmica completada i finalització acadèmica reconeguda pel SIF. Mai escriu `motiu_canvi` en `FISCAL_PENDING`, `ECONOMIC_PENDING` o `ACADEMIC_PENDING`.
- `codi-drive/intranet-actual/` i `original/` **intactes**; els altres includes legacy i connectors de l'endpoint staged s'han de desplegar coordinadament. La carpeta `intranet/` no és una aplicació autònoma.
- `intranet/tests/run-uc071-course-change-reason-projection.sh`: PHP lint, contracte unitari sense MySQL, comprovació estàtica de les tres sortides i guard d'esquemes.

### Semàntica de l'històric

| Font | Dada / responsabilitat |
| --- | --- |
| `sif.course_change_event` | Motiu canònic de canvi, UUID, estat, actor, cronologia i efectes monetaris/fiscals |
| `intranet.motiu_canvi` | Referència administrativa amb `DETAILS`, `ID_INSC`, `ID_INSC_DESTI`, `ACTOR_ID`, `CORRELATION_ID` i UUID SIF |
| `ANTIBUG` | Camp legacy `INT NOT NULL` sense taxonomia acreditada: per a **noves projeccions SIF** s'escriu explícitament `0` = «no informat per aquest projector». No és una data. No migrar ni reinterpretar l'històric. |
| `OCCURRED_AT` | `UTC_TIMESTAMP(6)` en inserir la projecció local **després** de COMPLETED. És moment de registre a INTRANET, **no** timestamp exacte del canvi acadèmic al SIF. L'hora fiscal/de fases segueix al SIF. |
| `REASON_CODE` | `NULL` si el SIF no proporciona una classificació coneguda; no inventar catàlegs a partir de `TYPE_CANVI` o `TYPE_CANVI2`. |

La integració no introdueix FK física a una BD/host diferent. El mapatge d'actor es conserva com a string; no es força cast a `usuaris.ID`. El motiu administratiu no activa devolucions ni rectificatives. Un canvi de curs no implica automàticament una rectificativa.

### Error després del commit SIF

Si SIF marca el canvi `COMPLETED` però `motiu_canvi` no es pot inserir, l'endpoint staged **no retorna OK**: propaga error i intenta obrir incidència SIF `COURSE_CHANGE_LEGACY_DIVERGENCE` amb motiu `POST_COMPLETION_INTRA_REASON_FAILURE` i UUID/correlació, sense dades personals. És una compensació operativa, **no** rollback transaccional SIF↔INTRA. Tornar a enviar la mateixa intenció amb mateix fingerprint/UUID ha de recuperar la projecció idempotent; si la incidència tampoc es pot informar, cal reconciliació de logs.

## Gates abans d'activar cap endpoint

1. **Només lectura**: executar primer `intranet/database/diagnostics/2026_10_11_intra_dev_course_change_schema_state_gate_readonly.sql` per classificar l'estat físic (sempre orientatiu), i després `intranet/database/diagnostics/2026_10_11_intra_dev_course_change_motiu_preflight_readonly.sql` i inventariar les taules/columnes/índexs físics. Si la BD és parcial, aturar i reconciliar; mai DROP o reimport complet sobre taules presents.
2. Sobre BD **realment buida**, fer greenfield de 15 taules sense executar migracions 000001/000002. Si ja es va importar una baseline anterior, validar estat exacte i aplicar **únicament** la migració additiva necessària i no aplicada. Un greenfield actual ja conté totes les columnes.
3. Executar `bash intranet/tests/run-uc071-course-change-reason-projection.sh` en un checkout complet. El test CLI **no** certifica MYSQL, HTTP, autorització ni concurrència.
4. A MYSQL 8 aïllat comprovar `SHOW CREATE TABLE motiu_canvi`, col·lació `utf8mb4`, UNIQUE `SIF_UUID_EVENT`, i fer proves reals INSERT/repetició/conflicte/rollback. Validar que `ANTIBUG=0` no interfereix amb cap consumidor històric abans d'activar-lo.
5. En WEB DEV + INTRA DEV + SIF DEV provar confirmació SIF, fase econòmica, finalització acadèmica i reintent; permisos/CSRF, parelles de cursos, dos actors diferents, canvis simultanis, efectes monetaris i incidències per fallada d'INTRA. Verificar que hi ha **una fila per UUID** i no hi ha factures ni moviments creats per l'històric.
6. Coordinar el cutover del fitxer AJAX staged amb la resta de dependències legacy i la configuració d'entorns. **No desplegar només aquest overlay** ni encendre el flag per les proves estàtiques.

**NO-GO actual:** cap prova real MySQL, PHP/HTTP remot, concurrència o efecte de l'endpoint desplegat; no hi ha evidència que les migracions estiguin aplicades al host. Aquest dossier registra codi i proves proposades, no un PASS d'operació en producció.

## Diagnòstic sense accés directe al servidor

S'ha incorporat el [gate read-only `intra_dev`](../../intranet/database/diagnostics/2026_10_11_intra_dev_course_change_schema_state_gate_readonly.sql), que retorna `diagnostic_state` i el recompte de taules, índexs i FK a partir d'`information_schema`. `CANDIDATE_*` **no és un GO** per aplicar una migració: confirmar la resta del preflight, les taules esperades, les definicions de camps i l'estat d'importació. `STOP_*` exigeix aturar qualsevol canvi. Aquest gate no es pot executar des de GitHub perquè no hi ha connexió autoritzada a MySQL del hosting.

## Revisió posterior amb export físic d'INTRA DEV (11/10/2026 01:13)

**Aquesta secció preval sobre el diagnòstic anterior de 13 taules.** L'usuària ha aportat l'export phpMyAdmin `intra_dev.sql` generat en MySQL 8.0.40:

- **15 `CREATE TABLE`** amb els 15 noms objectiu; `motiu_canvi` i `intra_apartat_permission` **ja existeixen** a l'export.
- **7 FK** al final del dump; **10 índexs addicionals** previstos per consultes legacy; **6 camps** de traçabilitat SIF i index únic `uq_motiu_canvi_sif_event`.
- **0 declaracions `CHECK`** al text, enfront de **3 CHECK previstos** pel greenfield. Confirmar físicament a `information_schema.CHECK_CONSTRAINTS` amb el [postflight específic](../../intranet/database/diagnostics/2026_10_11_intra_dev_export_15tables_postflight_readonly.sql); si realment falten **tots tres** i no hi ha files incompatibles, [migració additiva 000003](../../intranet/database/migrations/2026_10_11_000003_restore_missing_checks_intra_dev.sql).
- L'export no inclou `INSERT` (és una còpia **d'estructura**, no prova que les taules físiques no tinguin dades).
- Les definicions de `motiu_canvi`, `pendents` i `xarxes_dates` tenen col·lació per defecte `utf8mb4_0900_ai_ci`, diferent de `utf8mb4_unicode_ci` prevista però vàlida en MySQL 8. No fer un `CONVERT TO CHARACTER SET` massiu (preservar `SIF_UUID_EVENT ascii_bin`); revisar l'impacte abans d'homogeneïtzar.
- Les definicions exportades de `intra_apartat_permission`, `intra_role_permission` i `intra_sif_action_journal` ometen el `ENGINE` explícit: comprovar `ENGINE=InnoDB` real i col·lació a `information_schema`, no inferir-ho del format del dump.
- **NO aplicar `000001` ni `000002`, ni reimportar el greenfield.** Són canvis que el dump ja reflecteix. No editar `gestio`, `intranet_prisma` ni `factures`.
- La responsable confirma que `web_dev` **està buida**: si el diagnòstic en confirma zero taules, correspon un únic import de [greenfield WEB DEV](../../web/database/schema-next/web_dev_greenfield_2026-10-10.sql), 81 taules. `web_pre` no és `web_dev` i no s'ha de tocar en aquest pas.

## Resultat real de phpMyAdmin rebut l'11/10/2026

L'usuària ha executat el gate read-only a `intra_dev`, **MySQL 8.0.40**, i ha facilitat aquestes xifres:

| Mètrica | Valor |
| --- | ---: |
| `total_tables` | 13 |
| `motiu_exists` | 0 |
| `unused_model_calendaris_exists` | 0 |
| `apartat_permission_exists` | 0 |
| `non_innodb` / `non_utf8mb4` | 0 / 0 |
| `trace_columns` / `trace_indexes` | 0 / 0 |
| `query_indexes` | 0 |
| `application_fks` | 5 |
| `diagnostic_state` | `STOP_INCOMPATIBLE_SCHEMA` |

**Diagnòstic confirmat:** `motiu_canvi` no existeix; per tant la migració `000002` no és executable en aquest estat. Tampoc s'ha de repetir un greenfield complet sobre les 13 taules. El recompte de FK 5 i l'absència de `intra_apartat_permission` són compatibles amb una importació intermèdia, però no demostren que les altres 13 taules siguin exactament les esperades ni que totes les columnes / claus siguin correctes.

**Acció següent segura:** executar [inventari de 13 taules, només lectura](../../intranet/database/diagnostics/2026_10_11_intra_dev_13table_inventory_readonly.sql). Si, i només si, el resultat `missing_table` retorna exclusivament `motiu_canvi` i `intra_apartat_permission`, `unexpected_table` és buit i les dependències existeixen amb tipus compatibles, preparar una migració de recuperació **específica per a aquest estat**, sense tocar cap altra taula de negoci, i provar-la en còpia de DEV abans d'importar-la. No iniciar ara ni `000001` ni `000002`: les precondicions originals d'aquestes migracions no cobreixen l'estat físic reportat.

## Evidència de validació local (11/10/2026)

- `php -l intranet/CourseChangeReasonProjector.php`: **PASS** amb PHP 8.4.24, reproduint exactament el blob Git `8d3e99c84683b9606bf031b3524a89e7db81c081`.
- `php intranet/tests/test-uc071-course-change-reason-projector.php`: **PASS, 14 asserts**. Blob del test `ace6e1d20c5c3a860b40e589458c212d5e1cbfda`, idèntic al Git.
- Comprovador Python `scripts/check-greenfield-web-intra-sql.py`: `py_compile` **PASS** sobre el blob Git `08e8b6ce1989f50a25255a7a70396ba04813ffb5`. Validació de **4 fixtures sintètiques** (WEB/INTRA DEV/PRE) PASS; regressions detectades correctament per `model_calendaris` indegudament present i una clau forana absent.
- **Límit important:** aquestes són proves locals del projector, del Python i de fixtures; no s'ha pogut executar el runner complet del repositori privat, ni provar les sentències SQL greenfield reals amb MySQL o phpMyAdmin remot. **E2E, permisos, concurrència i migracions físiques pendents.**
