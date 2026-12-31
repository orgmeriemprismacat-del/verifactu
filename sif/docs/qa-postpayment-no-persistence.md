# QA postpagament DEV sense persistència — R3

Executor manual i puntual, no és un worker ni un cron recurrent. No és una
confirmació bancària. Els tres fitxers `scripts/qa-*20261230.*` es despleguen
només a `htdocs/scripts/` de PAY-DEV (mai al DocumentRoot públic). Actualitzeu
també `src/Database/ConnectionFactory.php`.

1. Executeu `qa-postpayment-no-persist-20261230.php` una sola vegada per PHP
   CLI, sense arguments. La configuració de DEV existent ha de tenir SMTP
   autoritzat, una bústia QA vàlida, AEAT i QR explícitament a `0`. No canvieu
   cap flag per forçar la prova.
2. El resultat privat es desa a `private/qa-postpayment-20261230-r3/`:
   `resultat.json`, els tres PDFs marcats SENSE VALIDESA, HTML/text dels correus,
   i captura de confirmació local. Les revisions R1/R2 resten intactes. Si qualsevol revisió anterior té un
   intent SMTP ambigu, no executeu R3 abans de revisar la bústia i els diaris.
   Els informes R1 i R2 aportats van deixar els sis intents NOT_ATTEMPTED.
3. La R3 usa el perfil datat original de `WEB DEV.params` mitjançant una connexió
   independent no persistent, verificació de l'esquema i sessió de només lectura
   (mateixa frontera del cron de correu manual). L'entrada CLI es valida a partir
   del fitxer PHP que crida directament el lector (no del launcher Comvive). No obre cap PDO SIF, no altera
   dades a WEB, no crea outbox ni invoca Redsys/AEAT. No hi ha credencial de
   fallback ni salt de destinatari. El compte QA existent rep com a màxim sis
   correus amb prefix `[QA-POSTPAYMENT-20261230-R3]`: tres confirmacions i tres
   còpies QA de resguard, amb PDF adjunt. No hi ha BCC real.
4. Cada enviament queda anotat abans de començar i després de l'acceptació
   SMTP. No es pot reexecutar la mateixa revisió quan existeix el directori.
   No suprimiu els diaris per reintentar un lliurament incert. Un resultat
   `ACCEPTED_NOT_MAILBOX_PROOF` requereix comprovar la recepció a la bústia QA.
5. Retireu la tasca puntual. Poseu les evidències a disposició de la revisió
   privada; no pugeu PDF, correus, credencials o dades de DEV al repositori.

## Diagnòstics

Si no apareix `private/qa-postpayment-20261230-r3/`, la revisió
`R3-PREFLIGHT-20261231` guarda, només si pot verificar DEV i el directori
privat físic, `private/qa-postpayment-20261230-r3-preflight.json`. Els intents
posteriors tenen un sufix únic per no sobreescriure informes anteriors. Aquest
fitxer informa de l’etapa i el codi segur, no conté credencials. Si tampoc
apareix, consulteu la sortida del cron (`QA_PREFLIGHT_STDOUT_ONLY` o
`QA_PREFLIGHT_REPORT_NOT_SAVED`); reviseu si l'entrada és realment la revisió
R3 executada amb PHP CLI sense arguments. No es crea la carpeta d'enviaments
fins que es compleixen tots els controls; no suprimiu una carpeta R3 existent.


`QA_SMTP_WEB_READER_CONTEXT` (crida fora del fitxer QA),
`QA_SMTP_WEB_READER_CLI_REQUIRED`, `QA_SMTP_WEB_READER_ENVIRONMENT`,
`QA_SMTP_WEB_READER_MAIL_POLICY`, `QA_SMTP_WEB_READER_ROLE`,
`QA_SMTP_TRANSITIONAL_REQUIRED`,
`QA_SMTP_WEB_READER_CONFIG` (configuració o credencials incompletes),
`QA_SMTP_WEB_CONNECTION_FAILED` (connexió), `QA_SMTP_WEB_DATABASE_MISMATCH`
(esquema), `QA_SMTP_WEB_READ_ONLY_FAILED` (sessió no verificada),
`QA_SMTP_PROFILE_MISSING_OR_MULTIPLE` (registre datat absent o múltiple),
`QA_SMTP_PROFILE_FORMAT_INVALID`, `QA_SMTP_PROFILE_FIELDS_INVALID`,
`QA_SMTP_PROFILE_SOURCE_READ_FAILED`, `QA_SMTP_TRANSPORT_CONFIG_INVALID`,
`QA_SMTP_PHPMAILER_UNAVAILABLE` i `QA_SMTP_TLS_UNAVAILABLE` no inclouen
credencials ni detalls de la consulta. La prova s'atura abans de l'SMTP si
falla qualsevol precondició. No forceu la resolució de bloquejos.

## Regressions locals

Des de l'arrel del repositori:

- `php sif/tests/run-qa-postpayment-no-persistence.php`: planificació fiscal
  i HTML real, motor PDF de prova, les tres plantilles i límit de l'entrada QA.
- `php sif/tests/run-qa-postpayment-entrypoint-no-db.php`: prova del fitxer
  invocador canònic amb llançador extern; altres orígens es rebutgen abans
  d’obrir cap connexió.
- `node sif/tests/run-qa-postpayment-confirmation.mjs`: executa els quatre
  JavaScript reals amb DOM i respostes fictícies, sense peticions de xarxa.
  Per actualitzar la captura, reviseu els textos abans d'emprar `--update-fixture`.

No prova persistència, numeració/hash fiscals, commit, worker ni enviament
bancari. El PDF real i l'acceptació SMTP es validen únicament al servidor;
la recepció final es valida a la bústia de proves.
