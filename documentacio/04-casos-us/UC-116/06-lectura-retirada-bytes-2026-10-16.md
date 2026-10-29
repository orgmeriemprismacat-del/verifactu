# UC-116 · Lectura privada i retirada física de bytes

**Continuació per encàrrec de Meriem, 16/10/2026.** Propietària: #958.
Pare revisat `b75a44579111ea669ce3c7466a9ca40c4b1107d6`; main contrastat `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.
Cap merge, desplegament, FTP, DDL executat ni flag activat.

## Implementació

`DiscountEvidencePrivateStorage` incorpora `readVerified` i `eraseVerified`.
El caller és un servei intern autoritzat, mai un path o URL enviat pel navegador.
Es valida referència UUID opaca, mida, permisos, fitxer regular, inode/dispositiu
del descriptor contra el nom, MIME real i SHA-256 dels bytes oberts.
READ usa lock compartit; retirada, lock exclusiu. No es lliura cap path.

La retirada exigeix que el caller hagi persistit abans un journal de supressió.
Només amb aquest journal el coordinador pot habilitar `allowMissing` per recuperar
una fallada després d'unlink i abans del commit de metadades. Absència sense journal
és corrupció, no una supressió satisfeta. Symlinks, paths variables, digest/mida
diferents o canvi d'inode impedeixen la lectura/retirada.

Aquesta API de storage **no concedeix permisos ni decideix terminis**.
La PR #972 en connecta el consumidor autoritzat, la decisió i la purga.
La prova hash del journal acredita la declaració d'absència observada pel servei;
no és una certificació d'esborrat de backups, discs, cachés o còpies externes.

## Proves executades

PHP 8.3.6, dades sintètiques i directori temporal propi:
- runner existent storage: **25 PASS / 0 FAIL**;
- runner existent submission: **20 PASS / 0 FAIL**;
- nou `php sif/tests/run-uc116-content-removal-pure.php`: **10 PASS / 0 FAIL**.
Cobreix bytes exactes, permisos, digest erroni, no sobreescriptura, traversal,
symlink, preservació de font, retirada real d'un fitxer sintètic, absència i recuperació.
Aquests controls no llegeixen ni esborren documents personals.

**NO EXECUTAT:** HTTP, MySQL, filesystem del hosting, accessos concurrents reals,
backups i E2E. Campanya d'entorn ajornada fins al final del desenvolupament.

**UC-116 continua parcial.** Els handlers WEB antics no es reactiven; no s'atorguen
grants, no es configura root privat ni es planifica cap cron des d'aquesta PR.

