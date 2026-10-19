# UC-112 · Reconnexió de recuperació verificada a #852

Main revisat `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; head propietari abans del delta `44cb3587f1f4a549317f51611f82d0e535c4e0fe`. Motor, decisió i evidència canònics del delta a #1001, commit `1f995b6f321189390873ebb1ee5067b5b740403a`: [dossier 24](https://github.com/orgmeriemprismacat-del/verifactu/blob/1f995b6f321189390873ebb1ee5067b5b740403a/documentacio/04-casos-us/UC-112/24-recuperacio-grup-pack-2026-10-16.md).

Defecte comprovat estàticament: el lookup GRUP recuperava encara la fila CANCELLED sense callback després de retirar-la, bloquejant el nou checkout. Correcció en aquest front propietari, sense servei competidor a #1001. Un argument opt-in al lookup permet excloure únicament retirades durables amb prova bancària. Es preserven escola, consentiment, preflight fiscal, outbox vigent i UTC. #862 ha de conservar aquest hunk en reconciliar el seu mateix fitxer.

`RedsysPaymentIntentRepository.php` és **el mateix contingut exacte de #1001**: no és una segona implementació. L'exclusió requereix CANCELLED i ledger concordant en identitat/hash. Sense la taula de retirada, lookup conservador original; la correcció no activa ni aplica cap schema. Aquesta branca continua depenent del motor/CLI/migració preparada de #1001; afegir només el hook no proporciona recuperació operativa.

**PASS PHP 8.3.6** sobre aquest candidat complet: lint i 7 GRUP proves del mètode de reús en UTC/Europe-Madrid/Asia-Tokyo, dobles PDO/Reflection. Els tests no executen el checkout públic, l'assumpció escolar ni el guard escola ni MySQL. El motor/repositori #1001 passen 136 casos × 3 zones = 408 execucions offline; la connexió d'aquest hunk és revisió estàtica, no E2E.

**NO EXECUTAT:** DDL/MySQL, concurrrència amb callback, CLI --apply/banc real, nou checkout HTTP, worker/outbox/PDF/SMTP/AEAT i hosting. Proves d'entorn ajornades a final de desenvolupament. #962 continua propietària del contracte del bridge. Els NO-GO i dependències F-03/escola anteriors continuen vigents; no autoritzar-ne el runtime a partir d'UC-112.

DOCUMENTAT/IMPLEMENTAT en branca; no integrat a main. Cap merge, DDL, flags, FTP o desplegament. **SUPERADA PER** aquesta nota únicament la manca del hook de recuperació en aquest servei.


## Continuació UC-112 · creador genèric, NULL històric

Al mateix front #852 (cap quarta implementació): commit `3f238b0479b9bc11d02e2c8354c5f30d1daa6ada`, blob `RedsysPaymentIntentService.php@dc3de2f4a4bc32c457e48853860bb92fe2bcb3d5`. A la reutilització d'intent existent, la falta de columna, data explícita buida, padded, no textual o impossible retorna 409; `EXPIRES_AT === null` històric segueix acceptat. No es canvia `assertValidNewExpiry` ni s'imposa TTL comercial nou als callers interns: la creació amb `NULL` continua disponible sota la política existent.

S'ha publicat `sif/tests/run-uc112-generic-null-expiry-owner-no-db.php` (30 casos de reflexió, 3 zones) i workflow `.github/workflows/uc112-generic-null-expiry.yml` per a PHP8.2/8.4. **30/30 PASS** amb PHP8.4.24 local sobre els dos mètodes privats exactes extrets, més `php -l` PASS; no prova del constructor complet ni un test MySQL. CI [38972607081](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38972607081) sense passos/logs, **CI_BLOCKED**. No fusionar F-03/escola per aquest hunk; escola/fiscalitat i entorn continuen NO-GO.
