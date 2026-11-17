# DEC-INTRA-PERFIL-ORIGINAL-2026-11-04-01 — Recuperar el perfil de la Intranet

- **Acord:** recuperar el disseny i l'enllaç de la fitxa original mostrats a les captures de la responsable.
- **Reconciliat i integrat el 05/11/2026:** la PR #1543, inicialment construïda abans de la migració, es va adaptar al main posterior a la PR #1554 i el codi va entrar a main al commit `b9854425560f65dff7f58099f892fbd15a457e6c`. No s'incorpora el controlador paral·lel ni les rutes PHP físiques obsoletes.
- **Compatibilitat aprovada el 07/11/2026 (candidata en branca):** una petició GET directa a `/?vista=perfil` o `/index.php?vista=perfil` redirigeix amb HTTP 302 cap a `/perfil/mostra-perfil/`. La reescriptura interna Apache d'aquesta ruta conserva el `REQUEST_URI` canònic i **no** ha de redirigir, evitant un bucle. POST i altres rutes no canvien.

## Contracte

1. La fotografia, el nom al menú lateral i el nom a la capçalera apunten a /perfil/mostra-perfil/. El rewrite explícit de public/.htaccess ja dirigeix el path a index.php?vista=perfil. L'entrada ?vista=perfil continua disponible només per compatibilitat.
2. La pantalla conserva el shell autenticat actual, menú i logout POST/CSRF. Recupera DADES DEL PERFIL, foto circular gran, DADES DE L'USUARI (NOM, COGNOMS, DEPARTAMENT) i ROLS amb pastilles de colors.
3. Les dades són de l'usuari autenticat i els noms dels rols es llegeixen de la taula rols.
4. Les fotografies ja presents a original/intranet/img/perfils/ es copien al directori privat intranet/private/media/assets/img/profiles/, fora del DocumentRoot. L'URL de IMG_PERFIL serveix únicament per identificar una entrada revisada, mai com a fetch remot. foto-perfil.php requereix sessió vàlida i verifica que el fitxer demanat coincideix amb l'IMG_PERFIL de l'usuari autenticat.
5. El botó històric CANVI DE CONTRASENYA es mostra desactivat. L'original transmetia contrasenyes per GET i no es pot reactivar. La futura implementació requerirà POST, CSRF, comprovació de credencial actual i writer autoritzat propi.
6. No es modifiquen la política DEV-only, el manifest privat, secrets, contrasenyes, esquema BD, RBAC fiscal ni endpoints UC-001/007.

## Estat
IMPLEMENTAT EN BRANCA / RECONCILIAT AMB MAIN. Les proves PHP estàtiques s'han de verificar i l'acceptació HTTP/MySQL al Comvive resta pendent. No equival a desplegament ni a GO de producció.
