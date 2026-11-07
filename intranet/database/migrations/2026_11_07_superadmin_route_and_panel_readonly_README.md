> **Nova decisió 07/11/2026:** «Gestionar accessos» va **dins de Developer**, no com a apartat principal `/superadministracio`. El procediment vigent és [2026_11_07_superadmin_developer_submenu_README.md](2026_11_07_superadmin_developer_submenu_README.md), amb l'SQL **000006**. No executar l'SQL **000005** després del 000006. Aquesta guia queda com a històric.

# INTRA-DEV — SUPERADMIN, perfil i ruta neta (07/11/2026)

## Estat confirmat

- MySQL `intra_dev`: `SUPERADMIN` ID 78; `meriem_developer` ID17
  té `1|8|78`, `77922662` ID1 té `6|7|70|71|77|0|78`.
- 110/110 `apartats` amb rol 78 de visualització.
- Apartat `ID=125`, actualment `URL='/gestionar-accessos.php'`,
  té les 3 ACL reservades només a `78`.
- `access_manager_audit` creada i validada amb les set columnes.
- El CSS del perfil només tenia colors de rols 1..8: SUPERADMIN 78
  apareixia gris. Ara `public/css/perfil-info.css` inclou `.rol-78`.

## Desplegament, en aquest ordre

1. Actualitzar al servidor **INTRANET-DEV** els fitxers afectats per aquesta PR
   (el DocumentRoot continua a `intranet/public`, la resta fora de `public`).
   `public/.htaccess` fa reescriptura de
   **`/superadministracio/gestionar-accessos/`** cap al gateway fix
   `public/gestionar-accessos.php`. La ruta antiga PHP fa un redirect GET
   a la ruta neta, no exposa la implementació privada.
2. Per provar la pantalla en mode consulta, posar només aquestes tres flags al
   fitxer **privat** `intranet/private/config/runtime-secrets.ini` (conservant
   la resta de claus existents, sense duplicar-les):
   ```ini
   INTRANET_ACCESS_MANAGER_ENABLED=1
   INTRANET_ACCESS_MANAGER_WRITE_ENABLED=0
   INTRANET_ACCESS_MANAGER_PASSWORD_RESET_ENABLED=0
   ```
   El mode consulta reutilitza la connexió
   `SIF_LEGACY_INTRANET_DB_*` i comprova `intra_dev` i el
   `server_uuid` contra `private/config/intra-dev-access.json`.
   Els `INTRANET_ACCESS_MANAGER_DB_*` són necessaris **només per
   l'activació posterior del mode escriptura**, que encara NO autoritzem.
   No compartir secrets ni manifests en incidències.
3. Tancar sessió i entrar de nou com a `meriem_developer`.
   Veure la pastilla `SUPERADMIN` amb color verd menta suau;
   clicar «Superadministració»: navegador a
   `/superadministracio/gestionar-accessos/`, amb llegir usuaris/rols/apartats,
   botons **Desar** i **Reset** deshabilitats.
4. **Opcional però recomanat**: fer còpia de la fila 125 de `apartats`
   i executar a phpMyAdmin `intra_dev`:
   `2026_11_07_000005_superadmin_clean_route_dev.sql`.
   Aquesta migració canvia NOMÉS l'URL de la fila 125 a la ruta neta, comprova
   que cap altra fila tingui la ruta i preserva les 3 ACL 78.
   Fins i tot sense executar-la, el codi nou reconeix la ruta de DB antiga,
   però mostra sempre la URL neta al menú.
5. No modificar `ROLS`, `ROLS_VISUALITZAR`, `ROLS_EDITAR`,
   `ROLS_ENVIAR_MSG` ni `PASSWORD`: els permisos SQL ja estan fets.

## Diagnòstic d'accés

- `503`: codi no desplegat, bandera `ENABLED` absent/0, private config,
  identitat de BD no coincident o dependència no disponible. El text públic
  no diferencia causes intencionadament; revisar només classe d'error al log,
  sense contrasenyes.
- `401`: sessió absent, expirada o no verificable; fer logout/login.
- `403`: rol, titular o ACL no autoritzats; no canviar les ACL a cegues.
- `404`: rewrite Apache o gateway no desplegats correctament.

**Seguretat:** amb `WRITE_ENABLED=0` el backend denega POST i fixa la
sessió SQL en només lectura. No habilitar WRITE ni reset fins a proves reals.
La migració de URL no executa cap alta de rol ni modifica cap contrasenya.
