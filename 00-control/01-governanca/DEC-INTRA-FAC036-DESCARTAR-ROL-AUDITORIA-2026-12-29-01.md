# DEC-INTRA-FAC036-DESCARTAR-ROL-AUDITORIA-2026-12-29-01

**29/12/2026 — correcció tècnica del mandat acordat per Meriem** a [DEC-INTRA-FAC036-DESCARTAR-OPERACIO-2026-12-29-01](DEC-INTRA-FAC036-DESCARTAR-OPERACIO-2026-12-29-01.md), PR #2773 integrada. Abast: FAC-010/011/036, mode transitori, cap flag activat. No canvia cap decisió fiscal ni s'autoritza cap tancament nou.

## Incidència acreditada

Meriem ha aportat els logs INTRA i PAY DEV del mateix intent. INTRA registra `CLOSE_ISSUE http=422` de PAY i el transforma en 503 a `facturaManual.php:1528`. PAY registra `SIF_MANUAL_WORKSPACE_FAILURE action=CLOSE_ISSUE phase=DISPATCH http=422 mysql_errno=0 origin=PaymentAuditContextFactory.php:47`. Aquesta línia correspon a Invalid payment audit effective role: el resolutor havia conservat els rols en claus numèriques d'un array PHP i `array_keys` els retorna enters, incompatibles amb la validació textual estricta. A més, el filtre per truthiness descartava la cadena "0", rol numèric real de l'ACL.

## Correcció i límits

- `InternalInvoiceIssueScopeResolver` conserva els identificadors de rol normalitzats com a cadenes, també els numèrics. La intersecció de rols assignats i configurats, la prioritat, l'actor i els gates no canvien.
- `PaymentAuditContextFactory` elimina únicament els rols buits i conserva "0"; continua requerint `effective_role` textual i pertinença estricta al conjunt de rols de l'actor. No accepta un rol no concedit ni habilita escriptures. El tancament manté exactament el mutex, l'auditoria actor-bound i totes les comprovacions originals.
- `facturaManual.php` conserva HTTP 401/403/404/409/422 del rebuig de CLOSE_ISSUE, mostra missatges controlats i referències opaques PAY/INTRA validades. Un error de tancament manté l'estat econòmic/fiscal incert: mai indica que no hi ha emissió/cobrament, ni permet repetir ISSUE només a partir d'un error. El journal només passa a CLOSED amb la prova acreditada vigent.
- Alternatives descartades: lluitar contra el 422 amb un rol inventat, desactivar l'ACL o l'auditoria, descartar directament la sessió, forçar un tancament o canviar flags.

## Lliurament i proves

**DOCUMENTAT/IMPLEMENTAT:** correcció candidata. **PROVAT:** 7 suites Node focals sense BD (pending-navigation, startup, final-review amb contracte de rol i 422, parity, V10, demo-final, essential-demo). Nova regressió PHP `sif/tests/manual-independent-issue-closure-roles-no-db.php` preparada per executar el mateix ACL/resolutor/auditoria amb rols 0, 1, 78 enters/cadenes i alfanumèrics, i negatives 403/422; **NO EXECUTADA** perquè l'executor no disposa de PHP CLI/WASM. Lint PHP i MySQL/HTTP/FTP DEV NV; no s'ha alterat ni accedit a cap registre de hosting. Cap activació ni GO operatiu.

**FTP:**
- PAY: `src/Service/InternalInvoiceIssueScopeResolver.php`, `src/Service/PaymentAuditContextFactory.php`.
- INTRA: `app/ajax/facturacio/facturaManual.php`.

El següent pas és desplegar aquests tres fitxers juntament amb la PR #2773 ja penjada i repetir només el descart de la mateixa comanda original. Comprovar ACK ISSUE_CLOSED sense efectes o recuperació F1/TPV si ja existia, i confirmar que no es perd el bloqueig si PAY denega l'acció.

## Revalidació posterior a la fusió de #2774 (29/12/2026)

Sobre main `7a1c07c764b8b77dbdb0ae734cb7128e33727c81`: PHP WASM ha executat `manual-independent-issue-closure-roles-no-db.php` PASS i l'ampliació de `manual-independent-issue-closure-no-db.php` amb el servei, resolutor, fàbrica i repositori real sobre fixture PDO sense BD. La nova regressió verifica rols 0, 2 (entrada entera/textual) i FINANCE, mutex de la comanda original, verificació de les sis fonts d'evidència, INSERT d'auditoria i COMMIT, ACK exacte, reconsulta idempotent sense duplicar registre, negatives i rollback quan falla l'auditoria. Manté la validació textual estricta del rol efectiu. UC002 context d'auditoria 9/9 PASS, journal sessió INTRA PASS i cinc lints PHP PASS (dos serveis, AJAX, dos tests). Regressió anterior reproduïda amb el resolutor anterior a #2774.

No és una execució sobre MySQL DEV: desplegament FTP, tancament real del UUID original, permisos físics i emissió fiscal continuen pendents. No es modifica el runtime, la BD, cap flag ni el contracte del tancament en aquesta revisió de proves.
