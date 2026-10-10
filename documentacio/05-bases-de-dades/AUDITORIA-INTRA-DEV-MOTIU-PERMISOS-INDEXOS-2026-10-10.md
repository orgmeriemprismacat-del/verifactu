# Auditoria de INTRA DEV: `motiu_canvi`, taules, claus i índexs

**SUPERADA PER UNA DECISIÓ POSTERIOR (11/10/2026):** la responsable confirma que `motiu_canvi` és per documentar el perquè d'un canvi de curs i **no s'ha d'eliminar**. També confirma que `model_calendaris` no s'utilitza; s'exclou de la futura baseline. La nova versió és de **15 taules (11 històriques + 4 noves)**; l'estat antic de 16 amb `model_calendaris` pot persistir en una DEV ja importada i s'ha d'inventariar abans de qualsevol neteja. [Informe canònic actual i preflight](AUDITORIA-INTRA-DEV-CURS-TRACABILITAT-I-NORMALITZACIO-2026-10-11.md). La resta d'aquest document és **evidència històrica del 10/10**, no recomanació vigent per eliminar `motiu_canvi`.


**10/10/2026. Estat: revisió de codi + disseny i DDL preparats. No execució MySQL, no esborrats.**

## Fonts revisades, abast real

- Esquema històric `intranet_prisma (2).sql` aportat per la responsable (14 taules MyISAM originals). Esquema DEV greenfield de `main` abans d'aquesta revisió: **15** taules InnoDB (12 legacy + 3 noves). Exclosos per indicació de l'equip `apartats_` i `calendari_moduls`.
- Classes de producció [`codi-drive/intranet-actual/Intranet.php`](../../codi-drive/intranet-actual/Intranet.php) (39.831 línies) i [`IntranetProva.php`](../../codi-drive/intranet-actual/IntranetProva.php) (38.950 línies), revisades directament a partir dels blobs GitHub (la consulta de contents pot tornar-les buides perquè superen 1 MB).
- [`realitzarCanviCurs_CanviCurs.php`](../../codi-drive/intranet-actual/ajax/alumnes/realitzarCanviCurs_CanviCurs.php), [`sifCanviCursPreview.php`](../../codi-drive/intranet-actual/ajax/alumnes/sifCanviCursPreview.php), [`confirmacioBaixaSif_DonarBaixa.php`](../../codi-drive/intranet-actual/ajax/alumnes/confirmacioBaixaSif_DonarBaixa.php), [`sifBaixa.php`](../../codi-drive/intranet-actual/ajax/alumnes/sifBaixa.php), [`iniciaSessio.php`](../../codi-drive/intranet-actual/ajax/iniciaSessio.php), [`mostrarSideBarMenu.php`](../../codi-drive/intranet-actual/ajax/mostrarSideBarMenu.php), [`Usuari.php`](../../intranet/Usuari.php) i [`SifAuthenticatedActor.php`](../../intranet/SifAuthenticatedActor.php).
- [`CourseChangeRepository.php`](../../sif/src/Repository/CourseChangeRepository.php) i [`CourseChangeCommandService.php`](../../sif/src/Service/CourseChangeCommandService.php) amb orquestració SIF i `REASON_CODE`.

**Límit honest:** no és un `grep` exhaustiu a tots els PHP/JS/SQL del repositori (>17.000 entrades), perquè l'API de cerca de codi retorna resultats incomplets. Per tant, `no trobat` **no és** una prova d'absència universal.

## 1. Decisió funcional sobre `motiu_canvi`

Model actual: `motiu_canvi(ID, ID_INSC, TYPE_CANVI, TYPE_CANVI2, DETAILS, ANTIBUG)`; `ANTIBUG INT NOT NULL` no és timestamp fiable; `TYPE_CANVI*` no té catàleg/codi documentat en aquest dump. Al DEV ja estava creada amb PK `ID` i índex `idx_motiu_canvi_insc(ID_INSC)`.

**Observació fonamentada:** no hi ha referències a `motiu_canvi` ni a `TYPE_CANVI` a les dues classes principals, ni als fluxos SIF revisats de canvi de curs/baixa. `realitzarCanviCurs_CanviCurs.php` passa pel comandament `confirmCourseChange` i la projecció acadèmica a WEB, amb el flag `SIF_COURSE_CHANGE_ORCHESTRATOR_ENABLED`; `sifBaixa.php` passa `reason_code='ADMIN_CANCELLATION'` al SIF. `CourseChangeCommandService` tracta `REASON_CODE` i efectes fiscals, no depèn d'aquesta taula legacy.

**Recomanació:** `motiu_canvi` no ha de ser font de veritat del motiu fiscal, moviment monetari, devolució ni rectificació. Aquests efectes pertanyen als events/drets econòmics/factures del SIF. Un motiu purament acadèmic pot viure en l'orquestració de canvi/baixa existent; si es vol una taxonomia de motius o una captura UI més rica, primer definir contractes, enums/codis i traçabilitat, no reutilitzar sense criteri `TYPE_CANVI`/ `TYPE_CANVI2`.

**Acció ara:** **mantenir com a taula legacy dormant** fins a completar cerca repo-wide i inspecció de dades productives/consumidors no localitzats. Cap `DROP TABLE`. El seu FK amb `gestio.inscripcions` **no** s'ha d'afegir: pertany a WEB i les BDs poden estar en hosts diferents.

## 2. Taules realment necessàries / pendents

| Grup | Evidència de codi | Estat recomanat |
| --- | --- | --- |
| `usuaris`, `rols`, `apartats`, `funcionalitats` | login, sidebar, permisos i consulta de rols | **Conservar**, i migrar ACL en fase separada |
| `params` | `Intranet.php` consulta per PARAM/TIPUS i vigència | **Conservar**; el login d'`iniciaSessio.php` llegeix un **altre `params` de WEB** amb `ConnexioWeb` |
| `entitats`, `entitats_resp` | join per `ID_RESP` i finestra de vigència | **Conservar**; són contactes versionats, no FK directa a ID_RESP |
| `pendents` | llistes per DOIT/QUI/DATE_ESTIMATE/PRIORITAT | **Conservar**; revisar `TIPUS TEXT` i `QUI` text després |
| `xarxes_dates` | `IntranetProva.php` consulta/actualitza per `DATA` | **Conservar**; índex DATA additiu |
| `model_calendaris` | no apareix a classes principals ni `Calendari.php` revisats | **Candidat a retirada**, només després de revisar la resta de consumidors |
| `motiu_canvi` | no referenciada en fluxos comprovats | **Candidat a retirada**, no ara |
| `codis_errors_intranet` | contracte de catàleg de codis al dump; no acreditat consum complet | Conservar provisionalment i inventariar |
| `intra_user_role`, `intra_role_permission` | taules creades, **encara no activades** pels accessors PHP legacy | Mantenir, amb migració gradual de permisos |
| `intra_sif_action_journal` | taula creada, no writers desplegats acreditats | Mantenir fins a disseny del contracte actor/SIF |
| **`intra_apartat_permission`** | `mostrarSideBarMenu.php:33-48` consumeix `apartats.ROLS_VISUALITZAR`; `Usuari.php:93-106` interpreta `|` | **NOVA**: permisos per `ROL_ID, APARTAT_ID, PERMISSION` (amb FK internes) |

**Nou total de disseny INTRA: 16 taules (12 legacy, 4 noves).** No s'han afegit taules de factures, cobraments, devolucions o inscripcions: aquestes ja pertanyen a WEB/PAY.

## 3. Índexs afegits, basats en consultes reals

S'han incorporat al **greenfield futur** `intra_dev` i `intra_pre`, i en una **migració DEV additiva separada** per no forçar reinicialitzacions sobre el `intra_dev` parcial que la responsable està importat:

| Índex | Taula i columnes | Justificació |
| --- | --- | --- |
| `idx_intra_apartats_menu` | `apartats(NIVELL, ID_NIVELL_PARE, ORDRE)` | Sidebar `WHERE NIVELL=? AND ID_NIVELL_PARE=? ORDER BY ORDRE` |
| `idx_intra_apartats_url` | `apartats(URL)` | Consulta `buscarApartat(URL LIKE ?)` |
| `idx_intra_params_key_window` | `params(PARAM,TIPUS,DATAI,DATAF)` | Parametria amb interval temporal |
| `idx_intra_params_type_window` | `params(TIPUS,DATAI,DATAF)` | Consultes per TIPUS (no confondre amb el params de WEB) |
| `idx_intra_ent_resp_window` | `entitats_resp(ID_RESP,DATAI,DATAF)` | JOIN de responsable amb històric actiu |
| `idx_intra_entitats_rao` | `entitats(RAO)` | Cerca i ordenació per raó social |
| `idx_intra_pendents_oberts` | `pendents(DOIT,PRIORITAT,DATE_ESTIMATE)` | Pendents no completats |
| `idx_intra_pendents_fets` | `pendents(DOIT,DATA_REALITZADA)` | Llista de completats |
| `idx_intra_pendents_usuari` | `pendents(QUI,DOIT,DATE_ESTIMATE)` | Filtratge per responsable |
| `idx_intra_xarxes_data` | `xarxes_dates(DATA)` | Consulta/actualització del calendari de publicacions |

**No s'han creat índexs únics** sobre `usuaris.USUARI`, `rols.ROL`, `apartats.URL`, `entitats.CIF`, ni FKs entre dades legacy: abans necessiten verificació de duplicats, de semàntica i de compatibilitat del PHP. Tampoc s'ha eliminat cap índex duplicat de l'export de producció; s'avaluarà amb inventari/EXPLAIN i dades reals.

## 4. FKs i normalització: què no podem declarar correcte encara

- `intra_user_role`: FK usuari i rol existents; `intra_role_permission`: FK rol i funcionalitat existents; `intra_sif_action_journal`: FK usuari existent. La nova `intra_apartat_permission` incorpora 2 FK més i un CHECK de permisos. **Total esperat al nou esquema: 7 FKs i 3 CHECK.**
- `apartats.ID_NIVELL_PARE` usa el sentinella **0**, per tant no és lícit declarar una FK autoreferenciada sense canviar model i dades.
- `entitats_resp.ID_RESP` representa un grup amb múltiples versions de dates, no PK única: no declarar la FK a aquest camp. Per normalitzar més endavant cal un identificador persistent d'entitat/responsable i una taula temporal de versions.
- `pendents.QUI` conté un nom de compte textual, no un `usuaris.ID`; no crear FK directa.
- `funcionalitats.APARTAT` i `ID_APARTAT_FUNCIO` poden ser referències lògiques però s'ha de verificar el domini dels IDs.
- **Contracte actor crític:** `SifAuthenticatedActor::fromUser` retorna `getUsuari()->get()`, que és una **cadena**; `intra_sif_action_journal.USUARI_ID` és `INT` amb FK a `usuaris.ID`. Un worker/writer futur haurà de resoldre l'ID intern i conservar el context d'autorització. **No activar journal només perquè la FK existeix.**
- **Permisos legacy:** `Usuari.php` interpreta rols amb separador `|`; `mostrarSideBarMenu.php` llegeix `apartats.ROLS_VISUALITZAR`. Crear `intra_apartat_permission` **no fa efectius els permisos nous**; abans cal backfill, tests de revocació, compatibilitat i un cutover controlat.
- **Seguretat del login pendent:** `ajax/iniciaSessio.php` llegeix `$_GET['password']` i compara contrasenya reversible amb `openssl_decrypt`. No és un problema solucionable amb índexs. Cal un pla de migració a POST autenticat, hashing `password_hash`/`password_verify`, tokens/CSRF i sessió, sense modificar credencials productives sense proves.

## 5. Instruccions quan `intra_dev` ja s'està omplint

**La responsable està important la BD. No tornar a carregar cap bootstrap complet.** Els SQL greenfield a GitHub passen a ser la versió de referència per a **noves instal·lacions buides**, ara de 16 taules.

- Executar només després d'acabar la importació de la baseline de 15 taules el [preflight read-only](../../intranet/database/diagnostics/2026_10_10_intra_dev_index_permission_preflight_readonly.sql).
- Si i només si mostra 15 taules previstes, `intra_apartat_permission` absent i cap dels 10 índexs de la millora present, es pot aplicar **una vegada** la [migració ADDITIVA DEV](../../intranet/database/migrations/2026_10_10_000001_add_apartat_permissions_and_query_indexes_dev.sql). Guardar SQL/commit i resultats.
- Repetir el [postflight](diagnostics/intra_dev_postflight_after_import_2026-10-10.sql), que ara espera 16 taules i 7 FK. Amb base parcial o índexs preexistents, **STOP** i reconciliació específica, no repetir a cegues ni fer DROP de taules.
- Cap SQL s'ha executat a MySQL des d'aquesta auditoria. El disseny d'índexs és fonamentat en la forma de consultes, **no** s'ha mesurat `EXPLAIN ANALYZE` amb volums reals.

## 6. Bloquejadors per declarar INTRA DEV funcional

1. Verificar les 16 taules, 7 FK, 3 CHECK, collations, claus i indexes contra MySQL 8.
2. Seeds sintètics de `rols`, `apartats`, `funcionalitats`, `usuaris`, `params` que respectin permisos reals sense dades personals.
3. Proves de navegació/login (cal corregir la contrasenya reversible), casos de canvi de curs i baixa amb WEB DEV i SIF DEV, i reintents idempotents.
4. Validar especialment `entitats_resp` (versions temporals), `motiu_canvi` (possible legacy), `model_calendaris` (possible legacy), unicitat de `USUARI` i ACL.
5. SIF i WEB conserven l'autoritat dels seus respectius dominis. **No duplicar factures/cobraments a INTRA.**
