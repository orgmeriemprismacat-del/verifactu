# INTRA DEV · regressió de rutes i dependències privades (25/12/2026)

Base auditada: `9f1cabcd284852a2ceaaa65b29127813aa0506ec`. Error comunicat per Meriem: `app/Intranet.php:3` resol `htdocs/IntranetProva.php`, absent en un desplegament amb `app/` canònic. La ruta pública de Gestió de devolucions existeix, però els menús no comparteixen totes les rutes i una fulla amb permisos pot quedar orfe.

## Correcció de codi (sense canvi de política)

- Els dos monòlits, els accessos de tractament/retorn, el lector històric i el consumidor d'incidències referencien les classes concretes dins d'`app/`. No copiar shims a l'arrel per corregir aquest error. Es preserven els shims versionats per altres consumidors fins a l'auditoria corresponent.
- `IntranetNavigationRoutes` comprova gateway i pàgina privada. El menú principal i AJAX comparteixen la ruta FAC044 i els accessos de Consulta alumne, Consulta factura i factura manual. Només s'eleven les fulles ja visibles i amb ruta coneguda quan el seu pare manca; no s'afegeixen permisos/rols ni s'exposa el pare.
- FAC044 conserva `INTRA_PENDING_REFUNDS_DEV` i el control de lectura independent de PAY `SIF_PENDING_REFUNDS_DEV`, ACL exacta `/gestio/devolucions/`, HMAC, drets per expedient i tots els gates d'escriptura. Si no hi ha alta a apartats, no apareix. Si hi ha alta i la lectura està OFF, només es mostra deshabilitat. No crear un rol fix ni activar un flag.
- Les pantalles fiscals amb gate de release propi, pins o 503 incondicional (p. ex. alumnes-pagaments) no es desbloquegen en aquest canvi. No es modifiquen els valors ni les aprovacions de hashes.

## Comprovar a intra_dev (només lectura)

```sql
SELECT ID, NOM, URL, NIVELL, ID_NIVELL_PARE, ROLS_VISUALITZAR, ROLS_EDITAR
FROM apartats
WHERE URL = '/gestio/devolucions/'
   OR URL LIKE '/comunicats/%'
   OR URL IN ('/alumnes/mostrar-alumne/', '/alumnes/factura/',
              '/facturacio/factures/crear-factura-manual/')
ORDER BY NIVELL, ORDRE, ID;

SELECT a.ID, a.NOM, a.URL, a.ID_NIVELL_PARE, p.ID AS PARE_TROBAT
FROM apartats a LEFT JOIN apartats p ON p.ID = a.ID_NIVELL_PARE
WHERE a.ID_NIVELL_PARE <> 0 AND p.ID IS NULL;
```

Si FAC044 no té exactament una fila, provisionar-la per la via autoritzada de Gestió d'accessos/BD, amb el pare i els permisos vigents aprovats; no inventar IDs ni permisos. Vegeu [dossier FAC044](INTRA-DEV-DEVOLUCIONS-PENDENTS-2178.md).

## FTP i QA

DocumentRoot `htdocs/public/`; pujar els fitxers modificats d'`intranet/app/` a `htdocs/app/` mantenint l'arbre. Verificar `private/config/parametres-connexio-web.php` (compte legacy propi, fora de DocumentRoot); si abans existia a l'arrel, traslladar la configuració privada real de forma controlada, no pujar secrets a Git. Verificar els proveïdors privats de Moodle, PHPMailer i Google API on correspongui.

Executar la regressió Node `node intranet/tests/private-runtime-navigation-no-db.cjs` i `php -l` dels PHP modificats en PHP 8.4. Després comprovar GET autenticat dels apartats comunicats i FAC044 amb l'ACL i flags previstos. Provar també un usuari sense READ i les rutes amb gates OFF. No inferir QA real del merge. Les probes de BD, HTTP, sessió i FTP són pendents. Cap canvi de fiscalitat, DDL, secrets, flags o mode transitori.
