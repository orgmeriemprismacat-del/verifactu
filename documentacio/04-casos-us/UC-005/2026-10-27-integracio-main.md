# UC005 — integració autoritzada a main

La responsable ordena «integra en el main». DEC-UC005-INTEGRACIO-MAIN-2026-10-27-02 supera només el límit de merge anterior. Base 0d5b08197dd7e6683f7cd8f1ba5e721f71e2190f; es preserven els nous fronts UC006/029/081/082/088.

Composició selectiva dels 36 paths de l'evidència main159; les fonts publicades són #880@08862d60f, #1296@a24b5ab08, #1322@813bdf01c i #1333@4acf0f56b. Únic solapament nou: factura-tractament.php, conciliat amb three-way sense conflicte per preservar el canvi de main. No importació en bloc ni executor competidor.

Es repeteixen els 43 runners locals sobre aquesta candidata; resultats i fonts a l'evidència 2026-10-27-main-integration. SQL modelat/SQLite, transports i identitat sintètics. No MySQL/hosting/AEAT/PDF final/QR/banc/SMTP; no TestDatabase::fresh, migracions o flags/pins. Les PR font es conserven com a procedència, no es fusionen separadament.

SUPERADA PER aquesta integració autoritzada la restricció històrica de no-merge; el resultat efectiu s'acredita amb la PR i el SHA remot, no per aquest text preparatori.

Validació de la candidata completa: **43/43 runners PASS**, 27 PHP lint i 4 JS syntax PASS. Resultats nous, no heretats del tall main159. Fonts fixades a selected-sources.json; no canvis als executables per fer passar les proves.

## Addenda de verificació posterior al merge (29/10/2026)

**Fusió remota efectiva:** [PR #1358](https://github.com/orgmeriemprismacat-del/verifactu/pull/1358) consta `MERGED`; commit de merge **`a1479e8ff1f309ab423f37f13edd19d4c4a82b05`**, ancestre de `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. La candidatura original no és només «pendent de certificar»: el perímetre seleccionat de codi **sí que va entrar a main**; #880/#1296/#1322/#1333 continuen com a fonts DRAFT sense absorció en bloc.

**Evidència vinculada al tall integrat:** [README.txt](../../05-proves-i-evidencies/UC-005/2026-10-27-main-integration/README.txt), [results.json](../../05-proves-i-evidencies/UC-005/2026-10-27-main-integration/results.json) i [selected-sources.json](../../05-proves-i-evidencies/UC-005/2026-10-27-main-integration/selected-sources.json). La lectura del JSON confirma **43/43 registres amb `exit=0`** (31 PHP, 8 CJS, 4 Python). No s'han tornat a executar proves runtime sobre el SHA 29/10. El log de confirmació registra 183 PASS amb SQL modelat/SQLite; **no** és un PASS MySQL, AEAT real, PDF/QR final o de concurrència física.

**Canvi posterior al merge:** en comparar els **36 blobs** del manifest amb `main@6a92f061`, **35/36** continuen exactes. `sif/src/Service/FiscalCorrectionCaseSource.php` ha passat de `3bf0b6ddc73e58d792ca929a63e88b7def5c7bbb` a `c792227dd2688ef5881c936403c216b4853925fd` per un ajust compartit d'UC076 a la derivació de la subsanació. Aquest delta no acredita una regressió UC005, però tampoc no està validat amb una nova suite d'aquesta auditoria.

**Fonts de l'estat documental i UML actual:** [auditoria 29/10](2026-10-29-auditoria-documental-main.md) i [UML runtime 29/10](2026-10-29-uml-runtime-main.md), **només a la PR documental #1416 fins a la seva eventual integració**. L'estat global de documentació continua **PARCIAL**; els casos fiscals reals romanen **PENDENT VALIDACIÓ FISCAL** i no hi ha cap desplegament acreditat per aquesta addenda. No implica FTP, DDL, flags, activació ni merge funcional nou.
