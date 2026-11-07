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

## Evidència i proper pas després d'executar la migració (07/11/2026)

L'operadora ha confirmat amb consultes SQL que `SUPERADMIN` és `rols.ID=78`,
que `usuaris.ID=1` i `ID=17` conserven els rols previs i incorporen
`78`, i que els **110 apartats** contenen `78` a
`ROLS_VISUALITZAR`. L'apartat protegit té `ID=125` i les tres ACL
exclusives `78`.

S'ha executat també `2026_11_07_000004_superadmin_audit_only_dev.sql`
i s'ha verificat `access_manager_audit` amb `SHOW COLUMNS`:
`id`, `actor`, `target_user`, `action_code`, `before_value`,
`after_value`, `created_at`. No repetir els scripts de rol o auditoria.

Per provar la pàgina **sense autoritzar escriptures**:

1. Actualitzar primer el codi de `main` al servidor DEV (FTP) després de
   confirmar que inclou els límits reals `VARCHAR(20)` i `VARCHAR(50)`
   i el flag `INTRANET_ACCESS_MANAGER_WRITE_ENABLED`.
2. Preparar les credencials de connexió a `intra_dev` a
   `private/config/runtime-secrets.ini`, mantenint els secrets fora
   de `public/` i de Git. Recomanat: un usuari de BD de lectura
   per a la primera prova; no copiar credencials al xat.
3. Habilitar únicament
   `INTRANET_ACCESS_MANAGER_ENABLED=1`,
   `INTRANET_ACCESS_MANAGER_WRITE_ENABLED=0`,
   `INTRANET_ACCESS_MANAGER_PASSWORD_RESET_ENABLED=0`.
   Les dues operacions POST queden denegades al servidor, i els
   botons de desament apareixen deshabilitats.
4. Entrar amb `meriem_developer` i comprovar la ruta
   `/gestionar-accessos.php`. Els usuaris no autoritzats no poden
   entrar, independentment del menú.
5. Activar WRITE només després d'una prova HTTP d'autorització,
   transacció, auditoria i rebuig de valors que superin els límits
   de columnes; mai activar el reset de contrasenya automàticament.

**Limitacions:** l'accés del compte `77922662` continua pendent
de contrasenya segura; la mera assignació de rol 78 no li permet
iniciar sessió. El canvi d'ACL no atribueix permisos fiscals.


## 07/11 · Aclariment tècnic de primera activació de consulta (proposta en branca)

**Aquesta secció supera el requisit de preparar credencials noves de base de dades per provar només la lectura del panell.** El codi candidat obre ConnexioIntranet, ja validada pel login de DEV, amb una sessió MySQL READ ONLY. Es continua comprovant la BD intra_dev i el server_uuid del manifest privat. Amb ENABLED=1, WRITE_ENABLED=0 i PASSWORD_RESET_ENABLED=0 no s'utilitzen INTRANET_ACCESS_MANAGER_DB_DSN/USER/PASSWORD. Aquestes credencials continuen obligatòries per habilitar escriptures en una fase posterior.

La dada de rol 78, els 110 apartats i la taula access_manager_audit ja estan confirmats. **No executar de nou cap migració**; per revalidar, fer servir el diagnòstic de només SELECT/SHOW:
intranet/database/diagnostics/2026_11_07_superadmin_readonly_activation_readonly.sql

La configuració privada, el fitxer PHP real desplegat i les proves HTTP/MySQL del hosting són necessaris abans d'activar el flag de consulta; això no autoritza activar WRITE ni restablir contrasenyes.
