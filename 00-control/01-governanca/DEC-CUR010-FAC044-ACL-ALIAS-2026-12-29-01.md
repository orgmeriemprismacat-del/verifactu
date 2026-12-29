# CUR010 / UC006 / FAC044 — lector comú de l'ACL real de devolucions

**ID de traçabilitat:** DEC-CUR010-FAC044-ACL-ALIAS-2026-12-29-01.  
**Data:** 29/12/2026. **Estat:** correcció tècnica sota la decisió ACORDADA
[DEC-INTRA-ACCESSIBILITAT-2026-12-25-01](registre-decisions.md) (mateixa única
fila real per a les dues adreces FAC044). No és una nova política d'autorització.
Mandat de Meriem: reparar l'anul·lació original i integrar amb main en mode
transitori sense activar flags. 

## Evidència i correcció

DEV informa `OWNER_RECONCILE_CHILD` / `apply_operator_course` HTTP 409,
matrícula 125457, `CUR010_UC006_ECONOMIC_REVIEW`,
`EnrollmentCancellationRouteAuthority.php:35`, diagnòstic
`f655fec48126c337`. La línia rebutja una consulta d'identitat o ACL amb
cardinalitat diferent d'una. Al codi, el lector de PAY només acceptava
`/gestio/devolucions/`, mentre que el contracte del 25/12 admet quatre
variants literals. És un defecte verificat al codi, no una confirmació de quina
fila física manca o està duplicada a DEV.

- A `EnrollmentCancellationRouteAuthority`, tant la selecció inicial dels
  editors FAC044 com la seva revalidació al pla signat recorren el mateix lector
  que accepta la fila única entre `/gestio/devolucions/`,
  `/gestio/devolucions`, `/facturacio/gestio-devolucions/` i
  `/facturacio/gestio-devolucions`.
- Comparació binària i LIMIT 2; cap preferència per la primera fila, unió de
  rols ni concessió implícita. Absència o duplicitat, inclosa la duplicitat
  idèntica, es denega. Els altres apartats mantenen la ruta exacta.
- Es conserven catàleg de rols, VIEW+EDIT, identitats, requeriment de
  l'editor FAC044 quan correspon, exclusió del servei, límit de grants,
  restriccions DEV, arrel/lease/HMAC, fiscalitat i proves de cobrament.
- `manage.php` comunica els errors fixos d'ACL del pas
  `apply_operator_course` com `CUR010_UC006_PAY_ACL` amb HTTP 409 i
  origen acotat, no com una revisió econòmica genèrica. La resta de revisions
  econòmiques i històriques conserven el seu significat.

Es descarta duplicar la fila, concedir accessos per conveniència, relaxar
l'ACL de l'acreditador o reiniciar el lot. No hi ha canvi de flags, DDL, cron,
moviments econòmics, Moodle, correus o dades físiques.

## Evidència local

PHP WASM: lint dels dos fitxers desplegables PASS; 34 comprovacions de
`sif/tests/cur010-refund-route-authority-no-db.php` PASS (fixture de lector
PDO, sense DB ni efectes). Proves de regressió PASS: `cur010-scoped-uc006-no-db`,
`cur010-hmac-economics-no-db`, `cur010-historical-receipts-no-db`,
`cur010-unpaid-fiscal-no-db`, `cur010-final-circuit-no-db`.
Aquestes proves són locals, no execució física ni conciliació de matrícules.

## FTP i represa DEV

Només a PAY-DEV, mantenint la configuració existent:
- `sif/src/Service/EnrollmentCancellationRouteAuthority.php` → `htdocs/src/Service/EnrollmentCancellationRouteAuthority.php`
- `sif/public/api/enrollment-cancellations/manage.php` → `htdocs/public/api/enrollment-cancellations/manage.php`

No cal executar SQL, cron o activar flags. Reprendre la referència original
reservada amb el mecanisme Developer, mai una nova anul·lació. Si persisteix
un error d'ACL, contrastar en només lectura la cardinalitat de les quatre
rutes a `intra_dev.apartats` i l'usuari, sense duplicar ni unir permisos.
No s'acredita aquí el desplegament, l'ACL física, el tancament del fill,
expedients, Moodle o avisos. Sense GO de funcionament físic.
