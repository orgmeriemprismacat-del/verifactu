# INTRA-DEV: Gestionar accessos dins de Developer

## Estructura acordada

La fitxa **Perfil** continua obrint-se des de la fotografia i el nom;
**no és un apartat del menú**. «Developer» és un apartat existent.
«Gestionar accessos» passa a ser un fill de Developer, en lloc
d'una entrada principal «Superadministració».

- Ruta neta nova: `/developer/gestionar-accessos/`.
- Ruta antiga: `/superadministracio/gestionar-accessos/`, només redirecció
  GET a la nova ruta. `/gestionar-accessos.php` també redirigeix GET.
- L'accés continua reservat a SUPERADMIN, rol 78, amb controls de sessió
  i ACL de la fila real de `apartats`.
- `apartats.ID=125` es conserva, sense crear una altra fila.
- El controlador PHP és privat; `public/gestionar-accessos.php`
  continua sent un gateway fix rere la ruta neta.

## Ordre de desplegament

1. Actualitzar els fitxers de codi i `.htaccess` de `main` al servidor
   INTRANET-DEV, tant a `app/` com a `public/`.
2. Fer còpia de seguretat de la fila `apartats.ID=125` en `intra_dev`.
3. Executar **només** la migració
   `2026_11_07_000006_access_manager_under_developer_dev.sql`
   en un sol bloc a phpMyAdmin, amb `intra_dev` seleccionada.
   No executar la migració antiga `000005_superadmin_clean_route_dev.sql`
   després d'aquesta: correspondia a l'antic apartat principal.
4. Verificar `PRECHECK_SUBMENU=1`, `PARES_DEVELOPER=1`, l'ID real de
   Developer i la fila 125: `NOM='Gestionar accessos'`,
   `URL='/developer/gestionar-accessos/'`,
   `ID_NIVELL_PARE=ID_DEVELOPER`,
   `NIVELL=Developer.NIVELL+1` i les tres ACL `78`.
   **No suposar quin ID té Developer**: la migració el descobreix.
5. Després d'actualitzar FTP i la BD, tancar sessió i entrar com a
   `meriem_developer`. Cal veure el desplegable Developer amb
   «Gestionar accessos». Si Developer abans s'obria directament al
   calendari, ara hi ha un element «Calendari» dins el desplegable per
   preservar aquella navegació.
6. La pantalla continua desactivada si falta
   `INTRANET_ACCESS_MANAGER_ENABLED=1` al fitxer de secrets privat.
   Començar amb `INTRANET_ACCESS_MANAGER_WRITE_ENABLED=0` i
   `INTRANET_ACCESS_MANAGER_PASSWORD_RESET_ENABLED=0`.
   No copiar ni publicar secrets al repositori ni al xat.

### Si PRECHECK_SUBMENU surt 0

La migració no actualitza cap fila. No forçar `ID_NIVELL_PARE`
ni inventar l'ID de Developer. Consultar la BD per localitzar-lo:

```sql
SELECT ID, NOM, URL, NIVELL, ID_NIVELL_PARE
FROM apartats
WHERE LOWER(NOM) LIKE '%develop%'
   OR LOWER(NOM) LIKE '%devolp%'
   OR URL LIKE '%devolper%'
   OR URL LIKE '%developer%'
ORDER BY NIVELL, ID;
```

Si el menú Developer té una altra jerarquia real, reconciliar-la abans
de moure la fila 125.

## Estat de seguretat

Les migracions prèvies van crear `SUPERADMIN` 78 i la taula
`access_manager_audit`. Aquesta migració **no els torna a crear**
ni modifica usuaris, contrasenyes o cap columna de permisos.
Encara són pendents les proves HTTP reals del hosting i l'activació
supervisada de desament; la integració de codi no desplega FTP ni executa SQL.
