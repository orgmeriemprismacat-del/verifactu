# UC-002 — Data inicial de cobrament segons zona horària del SIF

20/10/2026 · PR propietària #903 · base main 0e2d556e8c12c67d9f3e128f37069dbf1ea2de54 · HEAD origen 65c5e905a9df49b7be8cf7bc3e12e91c0c83ca6d. DRAFT, no integrat ni desplegat.

## Defecte i correcció

El formulari UC-002 proposava la data mitjançant Date.getFullYear/getMonth/getDate, referida al fus del navegador. Un operador en un altre fus, especialment prop de mitjanit, podia veure una data diferent de la data de negoci validada per SifPaymentWorkspace::movementDate, que usa SIF_BUSINESS_TIMEZONE o Europe/Madrid per defecte.

La pàgina Intranet valida la zona horària del servidor després d'autenticació i token CSRF, sense canviar la barrera 503 inicial. Si la configuració és invàlida retorna 503, sense exposar l'aplicació. Publica el nom del fus validat en un meta HTML escapant-ne els caràcters. El JS obté el calendari civil amb Intl.DateTimeFormat(...).formatToParts(new Date()), no amb el rellotge local del navegador. Si falta el meta, Intl o el fus és invàlid, retorna data buida; l'input required impedeix acceptació silenciosa. El backend continua sent l'autoritat de dates i cobrament.

## Abast i proves

Fitxers adaptats a #903: intranet/alumnes-pagaments.php, intranet/js/alumnes-pagaments.js, intranet/tests/run-uc002-tombstones.sh, documentacio/04-casos-us/UC-002/README.md. Fitxer nou: intranet/tests/uc002-business-date-zone.test.cjs i aquest dossier. No s'han tocat les PR #929/#1167/#1130/#969/#946 ni original/codi-drive.

PASS local Node.js 22: 6/6 proves pures de data amb fus Madrid i New York, DST estiu/hivern, fus absent/invàlid, i node --check sobre el helper i el test. Proves del checkout complet, PHP lint pàgina real, HTTP sessió/CSRF, MySQL, SMTP, AEAT, CI i PRE/PROD NO EXECUTAT.

Comandes: node intranet/tests/uc002-business-date-zone.test.cjs; php -l intranet/alumnes-pagaments.php; bash intranet/tests/run-uc002-tombstones.sh.

SUPERADA PARCIALMENT la derivació de data des del fus del client; resta intacte el NO-GO del flux UC-002, 503 predispatch, 410 legacy, decisions i drets fiscals. Cap migració, flag, CHARGE, correu, FTP o desplegament.
