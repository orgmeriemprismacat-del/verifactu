# DEC-INTRA-ACCESS-MANAGER-2026-11-04-01 — Superadministració informàtica diferenciada d'ADMIN

**Data:** 2026-11-04  
**Estat de decisió:** ACORDADA expressament per la responsable.  
**Estat de lliurament:** DOCUMENTAT i IMPLEMENTAT EN BRANCA; PROVES / VERIFICACIÓ HOSTING / DESPLEGAMENT pendents.

## Decisió
Crear el rol `SUPERADMIN_INFORMATIC`, **diferent d'ADMIN**, per al panell de gestió
d'usuaris, rols assignables i restabliment de contrasenyes de la intranet.
L'únic parell d'identitats admissibles és `77922662l` i `meriem_developer`
(comparació sense distinció de majúscules/minúscules). Cal **alhora** la
identitat de sessió revalidada contra la BD i el rol vigent en la BD.

El rol no dóna drets fiscals, ni de SIF, ni administra directament el servidor
o la BD. Cap dels dos comptes titulars no es pot modificar des del panell.
No s'hi poden concedir `SUPERADMIN_INFORMATIC`, `ADMIN`, rols d'escalada
o cap rol que no figuri a l'allowlist d'entorn.

## Abast
- `intranet/gestionar-accessos.php`: DEV, sessió activa, CSRF, filtre de comptes,
  canvis de rols assignables, contrasenya temporal aleatòria i auditoria.
- `intranet/IntranetAccessManagerPolicy.php`: política central del rol i les
  dues identitats titulars.
- `intranet/database/2026_11_04_access_manager_dev.sql`: DDL additiu de l'auditoria
  i concessió transaccional del rol exclusivament als dos comptes existents.
- No modifica la contrasenya dels titulars ni els privilegis d'altres comptes.
- No crea credencials a la BD quan manqui algun dels dos comptes.

## Operació DEV (no executar automàticament)
1. Revisar l'estat real de `intra_dev.usuaris` i conservar una còpia de seguretat.
2. Executar l'SQL amb un compte autoritzat i verificar els dos titulars; no copiar
   l'SQL a PRE o PRODUCCIÓ.
3. Afegir a configuració privada `SIF_ENV=development`,
   `INTRANET_ACCESS_MANAGER_ENABLED=1`,
   `INTRANET_ACCESS_MANAGER_ALLOWED_ROLES` (llista explícita, sense ADMIN),
   `INTRANET_ACCESS_MANAGER_DB_DSN=mysql:host=...;port=3306;dbname=intra_dev;charset=utf8mb4`,
   `INTRANET_ACCESS_MANAGER_DB_USER` i `INTRANET_ACCESS_MANAGER_DB_PASSWORD`.
   El compte SQL escriptor ha de tenir SELECT/UPDATE restringits a les columnes
   necessàries d'usuaris i INSERT a access_manager_audit; mai permisos fiscals.
4. Verificar que `SIF_LEGACY_WEB_DB_*` manté accés de lectura a `params` per al
   mecanisme de contrasenya vigent; si no, deshabilitar la funcionalitat.
5. Publicar el nou endpoint només quan la validació de l'autenticació, el format
   de contrasenya i l'auditoria hagin passat proves reals al DEV.
6. Verificar accessos 401/403 per sessió absent, ADMIN sense rol i qualsevol altre
   compte amb SUPERADMIN_INFORMATIC; provar els dos titulars, CSRF i revocacions.

## Alternatives i riscos
Es rebutja reutilitzar ADMIN o confiar només en un rol de sessió. El format
històric de contrasenya (AES-128-CBC + HMAC del ciphertext) es conserva perquè
el login existent el pugui llegir, però ha de ser objecte de migració futura a
un verificador de contrasenyes modern; no es proclama segur ni homologat.
La falta de comprovació HTTP/MySQL al hosting impedeix afirmar que el panell
estigui operatiu. No hi ha canvi normatiu ni fiscal.

## Aclariment de rols aprovat el 2026-11-04
El nom de l'autorització tècnica és `SUPERADMIN_INFORMATIC`, reservada als dos comptes titulars. El rol `ADMIN` conserva la funció d'administrador de negoci que permet visualitzar els apartats ordinaris de la intranet, però no la superadministració informàtica ni les futures funcions explícitament reservades. La visibilitat del menú és només una capa d'interfície; tots els endpoints reservats han de validar al servidor tant el rol especial com la identitat permesa. Un usuari amb `ADMIN` no hereta `SUPERADMIN_INFORMATIC`.

## Aclariment de presentació (04/11/2026)
El codi de rol `SUPERADMIN_INFORMATIC` és estrictament intern i no ha de mostrar-se a altres usuaris, menús ni pàgines. L'apartat es presenta com a **Configuració del sistema**, visible només per les dues identitats autoritzades. `ADMIN` segueix essent l'administrador funcional de les seccions ordinàries, sense heretar aquest accés privat. Cap ocultació visual substitueix la comprovació de servidor.
