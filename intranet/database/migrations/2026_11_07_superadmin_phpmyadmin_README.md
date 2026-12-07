> **ACTUALITZACIÓ 07/11/2026:** en l'entorn real `intra_dev`, phpMyAdmin ha rebut `#1044` relacionat amb `information_schema` i les columnes conserven VARCHAR(20/50). La comprovació dels 109 apartats dona longitud màxima 15 i `MAX(rols.ID)=77`. Per assignar ara el rol sense DDL, **utilitza exclusivament** [2026_11_07_000003_superadmin_no_alter_dev.sql](2026_11_07_000003_superadmin_no_alter_dev.sql) amb la [guia específica](2026_11_07_superadmin_no_ddl_README.md), en lloc de les fases 000001/000002. No s'ha d'executar cap dels dos recorreguts alhora. L'auditoria i l'activació del panell queden pendents.

# SUPERADMIN · Activació manual amb phpMyAdmin, sense procediments (DEV)

**Destí exclusiu:** `intra_dev`. No executar a `intra_pre` ni `intranet_prisma`.
**Codis:** La integració ja existeix a `main` per les PR #1584 i #1599.
**Límit:** aquests scripts NO configuren contrasenyes, no despleguen PHP i no activen flags.

## Dades confirmades per la responsable

- `usuaris.ID=1`, `USUARI='77922662'`, `ROLS='6|7|70|71|77|0'`, sense contrasenya.
- `usuaris.ID=17`, `USUARI='meriem_developer'`, `ROLS='1|8'`, amb contrasenya.
- Rol `SUPERADMIN` i apartat `/gestionar-accessos.php` absents a les consultes.
- `rols`, `usuaris` i `apartats` són **InnoDB**.

## Instruccions

1. Fes còpia de seguretat de `rols`, `usuaris`, `apartats` i, si ja existeix, `access_manager_audit`.
2. A phpMyAdmin, selecciona `intra_dev`. Executa **primer**
   `2026_11_07_000001_superadmin_phpmyadmin_schema_dev.sql`. Aquest SQL requereix `ALTER` i `CREATE TABLE` però **cap `CREATE PROCEDURE` ni `CREATE TRIGGER`**. Fa DDL amb commits implícits.
3. Comprova el resultat de la consulta final de la fase 1: les tres ACL i `usuaris.ROLS` tenen amplada **255**, i l'auditoria conté `before_value` i `after_value`.
4. Executa **després**
   `2026_11_07_000002_superadmin_phpmyadmin_grants_dev.sql`.
   Aquest SQL executa DML dins `START TRANSACTION` / `COMMIT`.
   **Si `PRECHECK` o `SAFE_TO_WRITE` no valen 1, no donis l'alta per completada.** La guarda impedeix les escriptures de permisos.
5. Comprova el postflight: un únic ID nou per `SUPERADMIN` (assignat automàticament); `77922662` té els rols previs més aquest ID, inclòs `0`; `meriem_developer` conserva `1|8` més el nou ID; l'apartat exclusiu té les tres ACL amb només aquest ID; `TOTAL_APARTATS=AMB_SUPERADMIN`.
6. Revalida sessió a `intranet-dev`. Si només falten els permisos, el rol serà visible al perfil i l'enllaç al menú hauria d'aparèixer. **El panell encara respon 503 mentre `INTRANET_ACCESS_MANAGER_ENABLED` no sigui `1`.**
7. Abans d'activar el panell, comprova les credencials mínimes del writer, la BD i el `server_uuid`, les proves HTTP de 401/403, CSRF, auditoria i rollback. Mantén `INTRANET_ACCESS_MANAGER_PASSWORD_RESET_ENABLED=0`.
8. El compte `77922662` (ID 1) encara no pot iniciar sessió fins a completar l'alta segura d'una contrasenya; aquesta operació queda **fora** d'aquests scripts. No substituir-la per una contrasenya SQL plana.

## Per què existeix aquesta alternativa?

La migració inicial `2026_11_04_access_manager_dev.sql` feia `CREATE PROCEDURE` i no és executable per tots els usuaris phpMyAdmin del hosting. **Per a una base encara no migrada, utilitza aquests dos nous scripts en lloc dels fitxers antics**, no tots quatre seguits.

No hi ha scripts de reversió automàtica perquè les alteracions DDL no queden cobertes per un `ROLLBACK`; la restauració necessita una còpia de seguretat.
