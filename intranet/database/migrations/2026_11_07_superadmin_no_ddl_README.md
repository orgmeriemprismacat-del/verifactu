# SUPERADMIN a INTRA-DEV sense ALTER ni information_schema

**Aquesta és la variant recomanada per a la situació real comprovada a phpMyAdmin el 07/11/2026.** Els scripts de 2026_11_04 amb `CREATE PROCEDURE` i els scripts `2026_11_07_000001/000002` (DDL/information_schema) **NO** s'han d'executar en aquest recorregut.

## Evidència aportada

- `intra_env_dev@localhost` té `ALL PRIVILEGES ON intra_dev.*`, però l'ALTER anterior ha fallat amb `#1044 information_schema`.
- `SHOW COLUMNS`: `usuaris.ROLS VARCHAR(50)`; `apartats.ROLS_VISUALITZAR`, `ROLS_EDITAR`, `ROLS_ENVIAR_MSG` són `VARCHAR(20)`.
- `rols`, `usuaris` i `apartats` són InnoDB (confirmat per l'operadora).
- 109 apartats; `MAX(CHAR_LENGTH(ROLS_VISUALITZAR))=15`; `MAX(rols.ID)=77`. L'ID nou NO es pressuposa.
- `usuaris.ID=1` / `USUARI=77922662` / `ROLS=6|7|70|71|77|0` sense contrasenya.
- `usuaris.ID=17` / `USUARI=meriem_developer` / `ROLS=1|8` amb contrasenya.

## Execució manual

1. Fer una **còpia de seguretat** de les taules `rols`, `usuaris` i `apartats`; no tocar PRE ni PROD.
2. Obrir phpMyAdmin, seleccionar **`intra_dev`** i enganxar **tot el fitxer**
   `2026_11_07_000003_superadmin_no_alter_dev.sql` a la pestanya SQL.
   Executar-lo **en una sola petició** perquè conserva les variables `@sa_...` dins la mateixa sessió SQL.
3. La consulta de control, després dels `UPDATE` però abans del `COMMIT`, ha de mostrar:
   - `PRECHECK=1` i `SAFE_TO_WRITE=1`;
   - `SUPERADMIN_ROLE_ID` numèric (MySQL el decideix; no fixar 78);
   - `OWNERS_WITH_ROLE=2`;
   - `PROTECTED_MENU_ROWS=1`;
   - `TOTAL_APARTATS=AMB_SUPERADMIN`, probablement 110 (109 originals + menú nou);
   - `LONGITUD_ACL_DESPRES <= 20` i `LONGITUD_USUARIS_DESPRES <= 50`.
4. Comprovar la sortida de les consultes finals. `usuaris.ROLS` de cadascun ha de conservar tots els tokens existents, **incloent el `0`**, més el nou ID al final. El nou `apartats` ha de tenir **només l'ID SUPERADMIN** a les tres columnes ACL. Els altres apartats només augmenten `ROLS_VISUALITZAR`.
5. Si `PRECHECK=0` o `SAFE_TO_WRITE=0`, **no afirmar que s'ha assignat el rol**. No executar a continuació els scripts antics. Reportar els valors exactes per diagnosticar el bloqueig. Si la creació del rol ha prosperat però la longitud no és admissible, pot quedar un rol sense assignacions; el script és idempotent i no modifica ACLs quan és insegur.

## Després dels permisos

Tancar i tornar a obrir la sessió com a `meriem_developer` per recarregar `usuaris.ROLS`; hauria d'aparèixer el rol a la fitxa i l'apartat en el menú. **La pantalla continua denegant l'entrada amb 503 mentre `INTRANET_ACCESS_MANAGER_ENABLED` sigui 0/absent.**

Aquesta variant **NO** crea la taula `access_manager_audit`, no eixampla cap columna, no activa el panell i no crea contrasenyes. Aquests passos del panell s'han de preparar més endavant, separats de la necessitat immediata d'assignar el rol. El compte `77922662` continuarà sense poder iniciar sessió fins a una alta segura de la contrasenya.
