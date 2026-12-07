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
3. En `private/config/runtime-secrets.ini`, la lectura GET s'autoritza
   per la fila real d'`apartats`, la sessió DEV vigent, el compte titular
   i el rol SUPERADMIN; **no** requereix el flag addicional ENABLED.
   Els flags d'escriptura continuen desactivats:
   ```ini
   INTRANET_ACCESS_MANAGER_ENABLED=0
   INTRANET_ACCESS_MANAGER_WRITE_ENABLED=0
   INTRANET_ACCESS_MANAGER_PASSWORD_RESET_ENABLED=0
   ```
   Si l'operador ja tenia `INTRANET_ACCESS_MANAGER_ENABLED=1`, també
   funciona la consulta. Aquest flag és ara un requisit addicional
   **només per a les escriptures**, que necessiten també
   `INTRANET_ACCESS_MANAGER_WRITE_ENABLED=1`; el restabliment de
   contrasenyes requereix, a més, el seu tercer flag. No modificar-los
   ni activar-los amb aquesta correcció. Conservar els secrets existents
   sense duplicar claus. En mode consulta es reutilitza la connexió
   `SIF_LEGACY_INTRANET_DB_*` i es valida el `server_uuid` contra el
   manifest privat V2.

   Si la pantalla continua denegada, revisar el codi HTTP (401 sessió,
   403 titular/rol/ACL, 503 entorn o BD), i els identificadors
   `INTRA_ACCESS_MANAGER_RUNTIME_FAILED`,
   `INTRA_ACCESS_MANAGER_ENV_NOT_DEV`,
   `INTRA_ACCESS_MANAGER_SESSION_NOT_VALID` i
   `INTRA_ACCESS_MANAGER_OWNER_DENIED` del log PHP, sense registrar
   credencials ni valors privats.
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

## Paritat visual amb el codi original (revisió posterior, 07/11/2026)

Després de veure la pantalla HTTP real i consultar el monòlit original a
`codi-drive/intranet-actual/Intranet.php`, es constata que la primera
iteració de la PR #1616 només imitava els colors i la capçalera del shell.
L'aspecte dels formularis era diferent perquè mantenia tres targetes i
una quadrícula pròpia de caselles.

La revisió de paritat visual passa a **una targeta `card-blau`**
amb seccions internes `apartat` i títols `titol-apartat`. Les
seleccions segueixen l'HTML segur de
`__mostrarInput()/mostrarSelect()`:
`form-group field-wrap position-relative mb-0 p-1 w-100` i
`form-control`. Els rols i permisos reutilitzen les etiquetes
`label lightBlue/lightGreen/lightOrange` i les accions
`boto-blau`. `forms.min.css` es carrega específicament al gestor;
el CSS addicional és de suport i està delimitat per
`#content-page .prisma-access-manager`.

**No hi ha un canvi de backend ni de SQL.** Les tres operacions POST,
les claus `csrf`, els noms d'inputs, el flag d'escriptura, els límits
de VARCHAR(20/50), l'ACL, la sessió i l'auditoria es conserven.

El codi antic complet es troba a `intranet/app/Intranet.php` i
`intranet/app/IntranetProva.php` (no són fitxers buits), mentre que
el navegador de DEV actual arrenca per
`public/index.php → app/IntranetDevAccess.php → app/IntranetDevHome.php`.
Aquests monòlits no s'han d'executar automàticament des de
`gestionar-accessos.php` sense separar i validar prèviament la lògica
de negoci.

**Abans de provar:** publicar la nova versió de
`app/pages/gestionar-accessos.php`,
`app/IntranetDevAccess.php` i
`public/css/gestionar-accessos.css`. `public/css/forms.min.css`
ja existeix a `main` i al desplegament esperat de la intranet;
comprovar-lo en FTP. `public/js/gestionar-accessos.js` no es modifica.
Mantenir `INTRANET_ACCESS_MANAGER_WRITE_ENABLED=0` i
`INTRANET_ACCESS_MANAGER_PASSWORD_RESET_ENABLED=0` fins que els
tests funcionals siguin acceptats.
