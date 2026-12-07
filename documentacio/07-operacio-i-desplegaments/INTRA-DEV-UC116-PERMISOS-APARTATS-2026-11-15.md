# INTRA DEV — justificants UC116/UC020b: permisos únics d'apartats
**15/11/2026 · canvi de codi candidat (no és una prova HTTP ni un desplegament)**

## Decisió funcional
L'accés del personal a justificants de descomptes sensibles 5–8 es deriva de
`intra_dev.usuaris.ROLS` i de la fila exacta
`intra_dev.apartats.URL='/alumnes/validar-descomptes/'`.
`ROLS_VISUALITZAR` permet obrir el document, `ROLS_EDITAR` permet registrar
la decisió i continuar el circuit autoritzat. No existeix una segona concessió
individual de 96 hores per als expedients documentals WEB accessibles des
d'aquest apartat. Les revocacions de rol es tornen a comprovar en cada POST.

## Com s'assegura
- INTRA comprova sessió, rol viu, ruta exacta i CSRF abans de signar l'acció.
- PAY valida l'HMAC, identifica l'actor signat i **torna a consultar**
  `intra_dev.usuaris` i `apartats` mitjançant la connexió restringida.
- L'autorització de la secció viatja com a objecte privat verificat; els
  marcadors de rols d'una petició per si sols mai concedeixen res.
- El SIF comprova també l'UUID, operació i beneficiari del document; per a
  `INSCRIPCIO` exigeix canal WEB i la procedència UC020b pendent, i per als
  antics `UC116_DOC` exigeix `document_only`, `NON_BILLABLE` i la seva
  procedència documental. Es conserva custòdia privada, verificació de hash,
  CSRF, idempotència i traça de la decisió.
- Els clients WEB/altres API no reben aquest objecte i conserven les seves
  concessions, inclòs `SUBMIT_EVIDENCE` i les operacions de purga.
- La projecció de preus revalida el rol viu en cada fase, conserva les
  comprovacions de procedència, estat resolt, request-id i protecció econòmica.
  No és cap autorització fiscal ni un bypass de l'adaptador de preus.

## Runtime
INTRA DEV — conservar els flags i la parella HMAC ordinària que ja funcionen:
```ini
SIF_ENV="development"
SIF_UC116_SECRETARY_DEV_ENABLED="1"
SIF_UC020B_SECRETARIA_DEV_ENABLED="1"
SIF_UC020B_SECRETARIA_PROJECTION_DEV_ENABLED="1"
SIF_UC020B_INTAKE_DEV_ENABLED="0"
SIF_UC020B_GRANT_ADMIN_WEB_DEV_ENABLED="0"
SIF_UC116_GRANT_ADMIN_ENABLED="0"
```
No definir `SIF_UC116_GRANT_ADMIN_ACTOR`,
`SIF_UC020B_GRANT_ADMIN_ROLE`, `SIF_UC020B_GRANT_ADMIN_KEY_ID` ni
`SIF_UC020B_GRANT_ADMIN_SECRET` per a aquest circuit normal.
Aquestes claus corresponen a un administrador antic i no substitueixen
`apartats`. No deixar valors de prova a l'INI. No tocar les claus WEB/PAY.

PAY DEV — mantenir `SIF_UC020B_INTAKE_DEV_ENABLED="1"` si WEB crea nous
expedients documentals i mantenir les polítiques de custòdia, HMAC, WEB write
i projecte de preus que ja existeixin. No cal clau HMAC administrativa nova.
La porta comercial encara requereix el proveïdor privat validat del SIF; la
lectura de documents ja no necessita cridar la projecció.

## Casos per validar al servidor DEV
1. Usuari amb `ROLS_VISUALITZAR`, sense `ROLS_EDITAR`: veu i obre
   justificant amb SHA-256 correcte, no pot decidir ni projectar el preu.
2. Usuari amb ambdós permisos: obre i valida un cas pendent sense veure
   «Habilita l'accés a aquest expedient».
3. Revocar `ROLS_VISUALITZAR` mentre hi ha sessió: la següent consulta
   ha de donar 403; el navegador elimina el blob privat.
4. Revocar `ROLS_EDITAR`: no pot aprovar/denegar ni completar projecció,
   malgrat tenir un justificant ja obert.
5. UUID aliè/inexistent, associació incorrecta, document modificat i estat
   duplicat: cap byte privat ni mutació.
6. Actor WEB `WEB_SUBMIT`: continua subjecte a la seva concessió per
   `SUBMIT_EVIDENCE`, sense poder fer `READ_EVIDENCE` ni `DECIDE_DISCOUNT`.
7. Prova de recuperació de petició amb el mateix `request_id`; un 503 de
   projecció no ha d'impedir el GET de lectura, però sí impedir reportar
   el preu com a aplicat.
8. Documents històrics `UC116_DOC`: consulta per UUID i per vinculació
   única a matrícula; no es confonen amb `INSCRIPCIO` ni es projecten
   com a preu UC020b automàticament.

No hi ha hagut accés a MySQL, FTP, HTTP real, repositori local complet ni SMTP.
Aquest canvi requereix instal·lar de forma coherent INTRA i PAY des del
mateix commit, executar les proves del repositori i fer verificació al hosting
abans de declarar el circuit operatiu. Cap canvi a PRE/PROD.
