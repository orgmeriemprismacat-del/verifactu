**ADDENDUM de codi 11/10/2026 (encara NO-GO):** s'ha preparat un projector idempotent i un overlay de l'endpoint UC-071 a `intranet/` en una branca de treball; [vegeu dossier del projector](UC071-PROJECCIO-MOTIU-CANVI-INTRANET-2026-10-11.md). Això actualitza el punt «writer pendent» dels apartats 2 i 6: el writer ja té una proposta de codi, **però no s'ha verificat ni activat en el flux desplegat**. `codi-drive/` i `original/` continuen intactes.

# Auditoria de BD INTRANET — motiu de canvi, neteja de taules i contractes de claus (11/10/2026)

**Estat:** auditat sobre els SQL i el codi versionat a GitHub; **model corregit / migració preparada**, no aplicada a cap MySQL. La responsable està creant les taules d'INTRA DEV, de manera que qualsevol ALTER només es planteja després d'inspeccionar l'estat físic.

## 1. Fonts de veritat revisades

- Export real de `intranet_prisma` del 10/10/2026 (14 taules MyISAM, sense dades): `motiu_canvi(ID, ID_INSC, TYPE_CANVI, TYPE_CANVI2, DETAILS, ANTIBUG)`.
- `intranet/database/schema-next/intra_dev_greenfield_2026-10-10.sql` i `intra_pre_greenfield_2026-10-10.sql`; SQL d'índexs i permisos `intranet/database/migrations/2026_10_10_000001_add_apartat_permissions_and_query_indexes_dev.sql`.
- `codi-drive/intranet-actual/ajax/alumnes/realitzarCanviCurs_CanviCurs.php`: llegeix el camp POST `motiu`, el declara obligatori, construeix `reason => $motiuCanvi`, executa `SifInternalApiClient::confirmCourseChange`, passa el motiu a la projecció acadèmica legacy amb UUID d'esdeveniment SIF i completa fases acadèmiques.
- `sif/src/Service/CourseChangeCommandService.php` (requereix `reason` fins a 500 caràcters), `sif/src/Repository/CourseChangeRepository.php` (persisteix motiu + actor + correlació) i `sif/database/migrations/2026_10_04_000035_add_course_change_orchestration.sql` (`course_change_event`, estats, fases i moviments).
- Auditoria anterior [`AUDITORIA-INTRA-DEV-MOTIU-PERMISOS-INDEXOS-2026-10-10.md`](AUDITORIA-INTRA-DEV-MOTIU-PERMISOS-INDEXOS-2026-10-10.md), d'on es conserva la revisió de 10 índexs, `intra_apartat_permission` i les mancances de login.

**Abast i limitació:** l'auditoria de `Intranet.php` havia detectat que el canvi de curs no feia servir `motiu_canvi`; no s'ha tornat a acreditar una cerca binària exhaustiva de tots els >17.000 fitxers en aquesta revisió. La declaració de no ús de `model_calendaris` és de la responsable del sistema. Els resultats d'importació real, `SHOW CREATE TABLE`, cardinalitats i `EXPLAIN` a MySQL DEV no estan disponibles.

## 2. Decisió explícita sobre `motiu_canvi`

**MANTENIR.** La responsable confirma que va crear aquesta taula per deixar constància del **perquè** es canviava un alumne de curs. Aquesta dada és rellevant per al negoci i l'auditoria. La decisió anterior de tractar-la com a candidata a retirada queda REVOCADA.

**Fonts diferents, sense duplicar autoritat:**
- **SIF/PAY (canònic):** `course_change_event.REASON`, `ACTOR_ID`, `CORRELATION_ID`, `CONFIRMED_AT`, `ACADEMIC_COMPLETED_AT`, `STATUS` i `UUID_EVENT`. Les decisions econòmiques, fiscalitat, devolucions i rectificatives són al SIF.
- **INTRANET (històric administratiu):** `motiu_canvi.DETAILS` / `TYPE_CANVI*`, referència a `ID_INSC` de WEB i, per a entrades futures, referència **unívoca** `SIF_UUID_EVENT` a l'esdeveniment SIF, `ID_INSC_DESTI`, `ACTOR_ID`, `CORRELATION_ID`, `REASON_CODE` opcional i `OCCURRED_AT` opcional.
- **Històric antic:** `ANTIBUG INT NOT NULL` **no és una data**; no s'han inventat timestamps per a les files anteriors. `TYPE_CANVI` i `TYPE_CANVI2` no disposen de catàleg contrastat: ni ENUM, ni FK, ni codis arbitraris.
- **Integració**: `SIF_UUID_EVENT` és `CHAR(36) ASCII BIN NULL` amb UNIQUE. `NULL` és legítim per a entrades anteriors sense esdeveniment. El writer futur ha d'homogeneïtzar els UUID i aplicar idempotència (mateix UUID, mateix motiu, mai substituir dades d'un esdeveniment diferent).
- **Actor:** l'API SIF utilitza `ACTOR_ID` de tipus cadena; no es pot posar FK directa a `usuaris.ID INT` fins que hi hagi una correspondència validada. El `intra_sif_action_journal.USUARI_ID INT` és una representació diferent. Cal resolver el mapping al writer, no forçar `CAST` implícit.
- **Temps:** `OCCURRED_AT` és opcional perquè les dades antigues no tenen temps confiable. Per a esdeveniments nous definir i documentar si es registra el moment de **finalització acadèmica** (recomanat per `motiu_canvi`) o el de confirmació SIF. Les fases intermèdies resten en `course_change_phase_event`.
- **Escriptura pendent:** ni afegir les columnes ni la taula fa que els motius es guardin automàticament a INTRA. Cal implementar persistència autoritzada i idempotent en el flux UC‑071 després de l'ACK/completament SIF, amb reintent o conciliació si el SIF confirma però la BD Intranet falla; no es poden garantir transaccions ACID entre MySQL de WEB/INTRANET/SIF.

## 3. Taules necessàries i redundància

**Model objectiu per a una instal·lació nova i buida:** **15 taules, 11 legacy + 4 noves**.

| Grup / taules | Tractament |
| --- | --- |
| `apartats`, `funcionalitats`, `rols`, `usuaris` | Mantenir. Login, menú i permisos llegats; RBAC normalitzat futur. |
| `params` | Mantenir; paràmetres de la INTRANET, diferents dels de WEB. |
| `entitats`, `entitats_resp` | Mantenir; responsable versionat, no associació 1:1 acreditada. |
| `pendents` | Mantenir; tasques i gestió, normalització de `QUI`/`TIPUS` després. |
| `xarxes_dates` | Mantenir; calendari de publicacions en codi legacy. |
| `codis_errors_intranet` | Conservar provisionalment; cal acreditar consumidors/valors de catàleg. |
| **`motiu_canvi`** | **Mantenir i ampliar** (auditoria administrativa de UC-071, sense dades fiscals pròpies). |
| **`model_calendaris`** | **Exclosa del greenfield futur** per confirmació de no ús. Si ja existeix a `intra_dev`, NO DROP automàtic. |
| `apartats_`, `calendari_moduls` | Ja excloses de greenfield per indicació anterior. |
| `intra_user_role`, `intra_role_permission`, `intra_apartat_permission` | **Tres taules noves de relacions d'autorització**, sense activar la lectura nova fins al cutover. |
| `intra_sif_action_journal` | **Quarta taula nova** d'intencions/ACK SIF, sense repetir dades fiscals. |

**No afegir, només per omplir l'inventari, altres taules de matrícula, factura, cobraments o devolucions**: WEB/PAY són les autoritats d'aquests objectes. No hi ha prou evidència per obrir una taula de catàleg `motiu_canvi_tipus` amb valors encara desconeguts, ni una auditoria global de totes les accions sense definir drets i writers. L'absència d'una taula no prova l'absència d'un requisit: cal completar l'auditoria dels UC específics abans de congelar l'esquema final.

## 4. Índexs i FKs

**Reutilitzar, no duplicar:** els 10 índexs additius preparats el 10/10 per menú (2), paràmetres (2), responsables (1), entitats (1), pendents (3) i xarxes (1). El greenfield futur ja els inclou i també `intra_apartat_permission` (2 FK i CHECK). La migració històrica `2026_10_10_000001` queda INALTERADA perquè podria haver-se executat.

**`motiu_canvi`:** conserva `idx_motiu_canvi_insc(ID_INSC)`; afegir `uq_motiu_canvi_sif_event(SIF_UUID_EVENT)` nullable i `idx_motiu_canvi_insc_occurred(ID_INSC,OCCURRED_AT)` per la consulta futura de l'històric. Aquest darrer índex se solapa parcialment amb el simple: no retirar l'antic abans de mesurar `EXPLAIN` i comprovar dependències.

**FK internes reals:** `intra_user_role` (2), `intra_role_permission` (2), `intra_sif_action_journal` (1), `intra_apartat_permission` (2) = **7 FK**. `motiu_canvi.ID_INSC` i `SIF_UUID_EVENT` apunten a altres BDs / possiblement altres hosts: **no FK física**. `entitats.ID_RESP` és un grup històric versionat: no FK a un camp no únic. `apartats.ID_NIVELL_PARE=0` requereix tractament de sentinella abans d'autoreferenciar FK.

**Unicitats pendents de dades reals:** `usuaris.USUARI`, `rols.ROL`, `apartats.URL`, `entitats.CIF`; no imposar UNIQUE sense comptar duplicats/aliases i contrastar lògica. `funcionalitats.APARTAT/ID_APARTAT_FUNCIO` necessiten mapatge abans de FK. `pendents.QUI` és text, no `usuaris.ID`. `entitats_resp.ID_RESP` és de versions temporals, no únic.

**Normalitzacions que requereixen codi:** migració d'ACL serialitzades `usuaris.ROLS` i `apartats.ROLS_*` a les 3 taules RBAC, migració dels codis/tipus de motiu coneguts només quan existeixi la taxonomia real, identitat estable d'entitats/responsables històrics, `pendents.TIPUS` i `pendents.QUI`; no fer-les ara sense contractes UI/PHP i backfill verificat.

## 5. Dos estats físics diferents: no confondre'ls

1. **BD nova buida**: utilitzar directament el [greenfield actualitzat](../../intranet/database/schema-next/intra_dev_greenfield_2026-10-10.sql) que crea **15 taules amb tot incorporat**. **No aplicar després `000001` ni `000002`** (es repetirien taula/columnes/índexs).
2. **BD on ja s'ha començat a importar la versió anterior**: aturar qualsevol nou import; executar [preflight read-only](../../intranet/database/diagnostics/2026_10_11_intra_dev_course_change_motiu_preflight_readonly.sql) i completar inventari. Si hi ha l'anterior baseline de **15 taules amb `model_calendaris` però sense `intra_apartat_permission`**, `000001` és una migració additiva preparada que pot completar la part de permisos/índexs **un cop validada** i la base completa passa a 16 (inclosa la taula obsoleta). Després `000002` pot completar `motiu_canvi` només quan els sis camps i dos índexs nous estan absents; **mai aplicar-la sense gate satisfet**. Si ja hi ha 16 taules amb permisos, avaluar només `000002`. Cap DROP automàtic de `model_calendaris`.
3. Una BD amb recompte diferent, FK/index parcials o camps nous només en part exigeix reconciliació de statements, no importar de nou a cegues. La diferència 15 (objectiu greenfield) versus 16 (instal·lació històrica amb taula sense ús) és **esperada** fins que es faci una neteja específica acreditada, no motiu per esborrar.
4. El postflight estàndard de la [versió greenfield actual](diagnostics/intra_dev_postflight_after_import_2026-10-10.sql) comprova **15 taules, 7 FK i 3 CHECK**, més els sis camps de motiu; una instal·lació històrica de 16 ha d'informar del seu desviament i documentar-lo fins a una neteja posterior.

## 6. NO-GO de desplegament funcional

- No hi ha evidència de crides MySQL reals ni de `SHOW CREATE TABLE` després d'aplicar els SQL.
- No existeix encara el writer d'Intranet que persisteixi `motiu_canvi` amb `SIF_UUID_EVENT` de forma idempotent. El fet que el SIF guardi el `REASON` **sí** acredita la font canònica però **no** la projecció INTRA.
- L'esquema encara necessita seeds sintètics de rols, menús, funcionalitats i usuaris, i proves amb WEB/SIF DEV.
- El login legacy encara requereix enduriment, per exemple evitar contrasenyes via GET/reversibles, a més de no habilitar RBAC nou sense backfill i tests de revocació.
- Falta comprovació de collations reals, índexs i cardinalitats amb `EXPLAIN`, així com estratègia de migracions amb registre d'aplicació per a Intranet si esdevé un servei gestionat contínuament.

**Conclusió:** l'estructura nova és més coherents ara i `motiu_canvi` té un propòsit clar; però **estructura preparada** no és el mateix que **traça funcional registrada i E2E verificada**.
