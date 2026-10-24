# Portal de tutors/col·laboradors · incorporació selectiva (24/10/2026)

Aquesta carpeta és el destí canònic `intranet-tutor/` (també anomenat *intranet-col·laboradors*). La font de comparació prioritària és `codi-drive/intranet-collaboradors/`; `original/intranet-tutor/` és només una altra referència. Commit origen del delta: [bbe3a010](https://github.com/orgmeriemprismacat-del/verifactu/commit/bbe3a01055aeff07df8d5fa8b1a5268e2a178647).

## Recuperats com a codi candidat **NO OPERATIU**
- `IntranetTutor.php`: recuperat de codi-drive, preservant la gestió de coordinació i la destinatària `facturacio@prisma.cat`. El constructor públic rebutja l'ús; el constructor antic queda com a mètode privat no cridat, sense activar consultes/SMTP.
- `cobraments/gestio-cobraments.php` i `cobraments/inc/cobraments.php`: recuperats de codi-drive, on les quatre adreces de facturació per fitxer ja són `facturacio@prisma.cat`. Es bloquegen amb HTTP 503 abans de qualsevol `require`, `INSERT`, pujada de documents o correu.
- No copiar els PDFs de `codi-drive/intranet-collaboradors/cobraments/factures/`: dades històriques potencialment personals, fora de la release i del DocumentRoot.

## Dependències no promocionades ni activades
El codi original depèn de l'entorn Moodle (`../../config.php`), `ConnexioIntranet.php`, `ConnexioIntranetTutor.php`, `ConnexioWeb.php`, `ConnexioMoodle.php`, les classes de missatgeria i permisos del portal, així com de taules històriques de cobraments. Hi ha còpies d'aquestes dependències a codi-drive, però **no** se n'ha verificat l'adaptació a SIF/WEB/INTRANET, ni la seva configuració de secrets ni l'ACL per tutor. No restaurar automàticament un writer, factura, PDF o email per aquest motiu.

## Condicions abans de fer el cutover
Auditar permisos tutor/rol, identitat, segregació del DocumentRoot, consulta de dades amb principals autoritzats, factures i comprovants privats, SMTP i cobrament SIF; substituir els camins monetaris legacy per APIs idempotents; fer proves PHP/DB/HTTP en DEV i revisar hosting. No fer merge ni FTP d'aquests fitxers com a portal funcional sense aquests passos.

**Estat:** font revisada a nivell de procedència, codi recuperat i BLOQUEJAT. No és un portal executable complet; no provat amb PHP natiu, MySQL ni hosting i no desplegat.
