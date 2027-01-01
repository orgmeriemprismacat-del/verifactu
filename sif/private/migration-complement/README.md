# Complement de migració WEB/SIF · decisions de 01/01/2027

[DEC-MIG-COMPLEMENT-WEB-SIF-2027-01-01-01](../../../00-control/01-governanca/DEC-MIG-COMPLEMENT-WEB-SIF-2027-01-01-01.md). **Preparació en lectura, NO GO.** Aquest lector privat és independent de migration-coverage, INITIAL_WEB, INITIAL_DOCUMENTS i dels set plans documentals. No es modifica l'empremta dels lots ni els checkpoints existents.

## Decisió i fases

- Importació per Meriem, fora d'aquest lector: `promocions`, `codis_errors_web`, `tramitsDep`. No preparar-ne una segona còpia.
- Exclusions: `provincies` i `keywords`.
- 10 taules: amigable, canonica, contingut, cursos, descomptes, festius_text, festius_dates, recent_titulat, reptes, inscripcions_reptes. Dues direccions per PK (cursos: id_Curs, ANY, MES, CURS); distingir absents, extres i diferents. Prioritzar depèndencies lògiques (reptes abans d'inscripcions_reptes, festius_text abans de festius_dates). No restaurar versions antigues ni sobreescriure files ja existents.
- REGAL: només observació de l'estat original USAT/FACT_REL i existència del vincle fiscal; una referència de factura no acredita cobrament, validesa ni dret vigent. No importar totes les 623 files, no activar REGAL. Els criteris exactes de selecció de regals encara requereixen prova i decisió.
- credit_balance: diferit, no cap backfill de saldos acreditats. Si existeix un saldo, no es modifica ni s'elimina. Això no anul·la la conciliació de rebuts/assignacions i moviments acreditats.
- Comparació d'inscripcions: mateix mapa i hash originals; report només de noms de camps divergents, diagnòstic de propietat per claim absent, múltiple, format invàlid o hash que coincideix amb font/destí/cap. Mostra acotada inicial sota rellotge de sessió per defecte amb restauració UTC per detectar si la discrepància sistemàtica podria ser de representació temporal. Una coincidència de mostra no autoritza reparar hashes; no es canvia cap claim.
- Factures: classificació observacional de totes les claus originals contra claims i, si existeix, taula de PENDING_ISSUE. Desglossament residual per tipus original, data de generació, E_FACT, referències familiars i indicis de pagament. Si la taula PENDING_ISSUE no existeix, s'indica no observable; no es dedueix que siguin totes per emetre. El fitxer privat serveix per contrastar amb els set manifests i l'auditoria final existent, no compila un vuitè pla ni crea factures. No inferir pagaments per data/forma/ordre.
- Cap executor nou de DML. Els registres natius i els 33 objectius de reconstrucció amb prova del backlog anterior mantenen els seus propietaris canònics. Vegeu [roadmap](ROADMAP.md).

## FTP i cron

Crear htdocs/private/migration-complement/ (0700), fora del DocRoot. Pujar NOMÉS:
- complement.php
- cron.php
- complement.local.example.php (copiar a complement.local.php, permisos 0600; la plantilla no conté secrets).

PAY PROD: valors de la plantilla. PAY DEV: `run='complement-dev-20270101-01'`, `environment='development'`, resta igual. Fer servir CA privada existent per PROD si és necessària; la configuració existent de l'entorn i els pins es reutilitzen en connexions noves, cap canvi de secrets. Requereix les dependències de cobertura ja desplegades (`private/migration-coverage/{coverage.php,audit-support.php}`), mapa i lectors originals `private/migration/lots/{analysis-db.php,analysis-core.php,initial-source.php}`, runtime i configuracions privades existents. No substituir fitxers compartits durant un lot actiu. Els crons de cobertura i d'aplicació no es modifiquen.

Executar **htdocs/private/migration-complement/cron.php** amb PHP CLI sense arguments cada minut (DEV primer). No cridar via HTTP. Limita la feina a 24 passos / 10 s més el cost de connexions/metadades/última consulta i es continua per PK a la invocació següent. Cap lock de negoci, SELECTs dins transaccions READ ONLY, temps màxim de consultes del lector canònic; la càrrega observacional pot competir amb una migració o WEB actius. Una vegada finalitzat, aturar el cron. Per repetir una observació canviar el run. Un canvi de codi, mapa, pin o esquema del perímetre genera error i requereix un nou run; no editar state.json.

## Sortides

A htdocs/private/migration-complement-data/<run>/:
- report.json: report agregat i compartible, sense claus de negoci. IN_PROGRESS, FINISHED, ERROR.
- missing-web-selects.sql: **quan manual_sql_ready=true**, no cal esperar l'escaneig fiscal. Són SELECT exactes per les claus que mancaven a WEB de l'entorn indicat en el moment de la lectura; executar a GESTIO PROD només per un resultat PROD. No són INSERT. Executar les mateixes consultes al WEB corresponent immediatament abans d'incorporar els originals per verificar que encara no existeixen. Exportar des de GESTIO sols originals que continuen absents, conservar PK, validar camps originals, dependències i motor, no sobreescriure ni eliminar. Utilitzar el procés manual autoritzat; conservar còpia i comprovar post-import. Un resultat DEV mai autoritza/certifica un import PROD. No hi ha JOIN entre servidors. `manual-key-queries.sql` és una alternativa per exportar les PK de cada servidor separadament (no és la llista real dels absents).
- web-manual-review.json: fitxer privat amb claus extres i divergents; no automatitzar-les.
- private-residual-review.json, residual-review-selects.sql: només en FINISHED, claus/indicis privats de REGAL, divergències documentals i fiscals; conservar a l'hosting. No compartir files personals, no pujar a GitHub.
- state.json: intern i privat, no compartir.
- boot-report.json: al directori complement-data (fora del run), enviar amb report.json si ERROR.

Si la comparació detecta una clau equivalent per col·lació però no exacta, es bloqueja: no es proposa copiar a cegues. Comptar diferències no prova cobertura simultània; els lectors fan transaccions read-only per tick i no bloquegen escriptors. Verificar de nou després dels lots, de les importacions manuals i abans de qualsevol DML.

## Estat

PHP 8.3 WASM: proves pures i lint; contracte estàtic. No verificat a MySQL, no desplegat, no executat a DEV/PROD. Sense impacte de runtime WEB/INTRANET, sense canvi funcional a pantalles. PENDENT VALIDACIÓ FISCAL abans de qualsevol aplicació.
