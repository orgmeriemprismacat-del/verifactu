# DEC-INTRA-PERFIL-ORIGINAL-2026-11-04-01 — Recuperar perfil d'usuari de la intranet

- **Data i aprovació:** 04/11/2026, responsable del projecte: «INTRANET-DEV ... això no era així abans. Revisa l'original», després «fes però pel que veig tampoc tenim preparada aquesta implementació ara».
- **Estat de decisió:** ACORDADA per recuperar el comportament original de la foto de perfil.
- **Estat de lliurament:** DOCUMENTAT / IMPLEMENTAT EN BRANCA; proves locals preparades però NO EXECUTADES; NO VERIFICAT A DEV; NO DESPLEGAT.

## Decisió

1. Tant la fotografia com les dades de l'usuari del menú lateral han d'obrir **/perfil/mostra-perfil/** (l'enllaç històric), no **/?vista=perfil**. L'alias històric **/perfil/meu-perfil/** mostra la mateixa fitxa personal.
2. El perfil ha de consultar l'usuari autenticat i les dades de **usuaris / rols** de la base INTRANET, sense paràmetres que permetin triar un altre usuari. Es preserven el títol «DADES DEL PERFIL», la fotografia, el nom, els cognoms, el departament i les etiquetes dels rols de l'original.
3. No es reutilitza el controlador **intranet/ajax/mostrarMain.php**: a main és una frontera específica per a UC-001/007 de consulta fiscal. Tampoc es promociona el monòlit original Intranet.php.
4. El canvi de contrasenya original és insegur: enviava la contrasenya actual i la nova per GET; posteriorment el writer validava només el valor nou. **No s'activa ni es copia aquest flux.** L'acció queda clarament deshabilitada fins a disposar de POST, CSRF, verificació de la contrasenya actual en la mateixa operació, credencials d'escriptura pròpies, control de concurrència i regeneració/invalidation de sessió.
5. La primera implementació és de **lectura DEV/TEST**. PRE/PROD rebutgen per defecte; no es canvien flags, rols, permisos, credencials, SQL fiscal ni dades existents.

## Alternativa descartada

Canviar únicament l'href a la URL original sense garantir la pantalla: l'arbre canònic de main no contenia la ruta desplegable, el controlador general ni el JavaScript de perfil. Tampoc s'autoritza copiar en bloc original/ o codi-drive/ ni sobreescriure el shell d'INTRANET-DEV sense inspeccionar-ne la versió desplegada.

## Traçabilitat

- Original: original/intranet/js/general_v5.js (click foto i nom), original/intranet/.htaccess (rewrite), original/intranet/perfil-info.php, original/intranet/Intranet.php (metodes de perfil), original/intranet/js/perfil-info.js.
- Implementació candidata: intranet/IntranetProfileReadPage.php, intranet/ProfileSelfController.php, intranet/public/perfil-info.php, intranet/public/perfil/mostra-perfil/index.php, intranet/public/perfil/meu-perfil/index.php, intranet/public/css/perfil-info.css, intranet/public/js/profile-sidebar-navigation.js.
- Prova offline: intranet/tests/intranet-profile-original-route.php.
- Desplegament i verificacions pendents: documentacio/07-operacio-i-desplegaments/intranet-perfil-original-dev-2026-11-04.md.

**Pendent de la integració al servidor:** conciliar el front controller/header actual de htdocs/public (que genera ?vista=perfil), substituir-hi l'enllaç o incloure l'adaptador, i comprovar autenticació, CSS, fotografia i rutes amb usuari real a DEV. Sense proves HTTP/MySQL, no declarar el canvi desplegat.
