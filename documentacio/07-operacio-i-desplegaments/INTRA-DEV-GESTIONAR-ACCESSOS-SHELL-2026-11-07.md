# INTRA-DEV · Gestionar accessos integrat al shell de PrisMa (07/11/2026)

## Decisió UX

L'apartat **Developer → Gestionar accessos** té el mateix context visual
que la resta de la nova intranet: barra lateral i perfil, capçalera,
estils de PrisMa, targetes `card card-blau`, camps i botons del portal.

La URL pública canònica és `/developer/gestionar-accessos/`.
No apareix cap pàgina de gestió separada amb HTML, fonts o estil propis.
El fitxer PHP `public/gestionar-accessos.php` es conserva com a **gateway
tècnic** fix per mantenir una frontera d'autenticació segura.

## Fitxers integrats

- `intranet/app/IntranetDevAccess.php`: reutilitza el document comú
  (CSS/JS de la intranet, perfil, fonts i CSP de recursos locals).
- `intranet/app/IntranetDevHome.php`: admet el contingut de l'apartat
  protegit després d'autenticar, amb el mateix arbre de menú i capçalera.
  Rebutja l'opció si no existeix un únic apartat protegit accessible al rol.
- `intranet/app/pages/gestionar-accessos.php`: manté la sessió,
  rol SUPERADMIN, ACL, validació de la connexió, CSRF, transaccions
  i registre d'auditoria. La interfície ara s'emet dins de les
  targetes del shell.
- `intranet/public/css/gestionar-accessos.css`: estils encapsulats a
  `#content-page .prisma-access-manager`, sense afectar altres pàgines.
- `intranet/public/js/gestionar-accessos.js`: sincronització de
  les caselles amb els rols/permisos de les dades ja carregades. No
  fa peticions ni escriu a BD; el backend continua sent l'autoritat.

## Desplegament prudent

1. Actualitzar **els cinc fitxers anteriors** al servidor INTRANET-DEV,
   respectant `intranet/public` com a DocumentRoot. Els dos assets
   CSS/JS són **nous**, no oblidar-los.
2. Verificar que la migració anterior de menú
   `2026_11_07_000006_access_manager_under_developer_dev.sql` es va
   aplicar correctament, amb `apartats.ID=125` com a fill del
   Developer existent, les tres ACL reservades a rol 78 i la URL
   `/developer/gestionar-accessos/`. Si encara no s'ha executat,
   consultar-ne la guia i fer còpia de seguretat abans de migrar.
   **Aquesta integració visual no requereix cap SQL nou.**
3. En `private/config/runtime-secrets.ini` mantenir:
   ```ini
   INTRANET_ACCESS_MANAGER_ENABLED=1
   INTRANET_ACCESS_MANAGER_WRITE_ENABLED=0
   INTRANET_ACCESS_MANAGER_PASSWORD_RESET_ENABLED=0
   ```
   Conservar els secrets existents sense duplicar claus. En mode consulta
   es reutilitza la connexió de lectura `SIF_LEGACY_INTRANET_DB_*` i es
   valida el `server_uuid` contra el manifest privat V2.
4. Tancar la sessió i entrar com a `meriem_developer`. Obrir
   Developer → Gestionar accessos i comprovar:
   - es manté el menú lateral, fotografia i nom del perfil, botó de
     sortir i capçalera;
   - hi ha targetes de **Rols d'usuari**, **Permisos dels apartats**
     i **Contrasenyes**;
   - el selector d'usuari/carpetes reflecteix els permisos reals;
   - els botons de **Desar** i **Restablir contrasenya** queden
     deshabilitats i POST és denegat pel servidor.
5. Test negatiu amb usuari no titular i sense rol 78: ha de denegar
   accés encara que conegui la ruta. Validar també 401/403, CSP,
   configuració de secrets i l'absència d'injecció HTML.
6. **No activar WRITE ni PASSWORD_RESET** fins a validar per HTTP
   la transacció d'escriptura, els límits de longitud de la BD,
   el token CSRF i l'auditoria completa.

## Estat verificat

Revisat a codi (proves de contracte estàtiques). NO s'han executat
proves HTTP amb sessió ni MySQL del hosting. Integrar codi a `main`
no desplega automàticament FTP i tampoc modifica la configuració privada.
