# Tercer pla per lots de registres històrics pendents

El lector de relacions va finalitzar amb 75.091 unitats candidates (factures i ponts), 51.270 claus prèviament seleccionades excloses, 193 ponts i 716 factures encara en revisió. Aquest tercer pla reutilitza els dos manifestos segellats i torna a validar els 358 casos documentals originals i els 909 residuals del segon, sense repetir els candidats previs. No torna a incloure les 37 proves eliminades ni pretén traspassar pagaments/fons sense evidència.

Es conserva DESCRIPCIO_OPERACIO exacta si és representable (VARCHAR 500) i la rectificació amb model SIF DIFERENCIES/SUBSTITUCIO, MOTIU i DETAILS textual no referencial. El predecessor ha d'estar al primer o segon manifest amb la mateixa empremta GESTIO, titular/emissor i número/import, i ha d'existir a PROD al preflight. Sense referències DEV, estructures no interpretades o modes inventats. Si la rectificació depèn d'un original només seleccionat en aquest tercer pla, queda en revisió fins que aquell original s'hagi acreditat en un pla anterior. Divergències materials encara existents, números irregulars i famílies/ponts incompatibles s'enumeren, no es corregeixen a cegues.

## 1. Completar el segon compilador/coordinador sense canviar-ne el codi en curs
Seguir [SIF-DEV-RELATIONS-SUPPLEMENT.md](SIF-DEV-RELATIONS-SUPPLEMENT.md). Conservar el pla original i el SHA de `migration-data/document-coordination/status.json` (camp plan); conservar el nou SHA del segon pla a `migration-data/document-coordination/supplements/sif-registres-20261231-01-relacions-v1/status.json`. Calen els dos hashes més endavant. Els fitxers FTP del segon pla són independents.

## 2. Preparar el lector a PAY DEV quan hagi finalitzat el compilador/coordinador del segon pla i no hi hagi un lot DEV actiu
Fitxers de GitHub (prefix sif/) a htdocs/:
- private/migration/lots/document-plan.php
- private/migration/lots/sif-dev-transfer.php
- private/migration/lots/sif-dev-relations-transfer-cron.php
- private/migration/lots/sif-dev-remainder-transfer-cron.php
- private/migration/lots/sif-dev-transfer-compile.php
- private/migration/lots/document-coordinate-cron.php
- private/migration/produccio/jobs.php

Es reusen els fitxers de la PR #3076, incloent el builder i el diagnòstic. A analysis.local.php, conservar els camps sif_relations_source_run i sif_relations_run existents i afegir:
```php
'sif_remainder_run' => 'sif-registres-20261231-01-resta-v1',
```
Executar private/migration/lots/sif-dev-remainder-transfer-cron.php en CLI privat, sense arguments, fins FINISHED. No necessita modificar sif_transfer_run per a la lectura. Informe: htdocs/private/migration-data/sif-dev-remainder-transfer/report.json. El recompte target_status reconcilia les exclusions segellades; selected_kind diferencia factures i ponts. Els bloquejats es documenten a les pàgines privades del manifest de la nova execució amb IDs originals, discrepàncies numèriques/data/número i famílies i classificació de notes. No compartir les pàgines amb dades individuals; el report és agregat.

## 3. Compilar després de FINISHED
Amb els fitxers del lector segellats, posar a analysis.local.php:
- sif_transfer_run = sif-registres-20261231-01-resta-v1
- document_coordination_baseline = SHA del pla original
- document_coordination_previous_supplement = SHA del segon pla
- mantenir els identificadors de run sif_relations_* i sif_remainder_run, initial_run, document_snapshot i dev_completion_run.

Executar els mateixos sif-dev-transfer-compile.php i document-coordinate-cron.php. El compilador només selecciona CANDIDATE_REVIEW; si no n'hi ha cap, no genera un pla aplicable. La coordinació exigeix que ambdós plans previs estiguin segellats amb els índexos i fotografia correctes i prohibeix qualsevol clau coincident. Informes separats a document-coordination/supplements/sif-registres-20261231-01-resta-v1/status.json i ftp-files.json. Els hashes anteriors no s'alteren.

## 4. PROD només després d'acabar la migració activa i el segon pla
El tercer usa INITIAL_DOCUMENTS amb nou run, nou document_plan i llista exacta de manifests. Promocionar els runtime modificats (document-plan.php, produccio/jobs.php, incremental-dev/panell/sif.php, incremental-dev/panell/runner.php) juntament amb les dependències de la PR #3076 si no hi són. No copiar crons lectors de DEV a PROD ni canviar els PHP d'un lot en curs (canvia la versió). Verificar autorització, pins, previsualització, journal i conciliació de cada lot. El destí resol els UUID de l'original, comprova el seu import/número i valida mode/motiu/details després del commit i en la represa.

Proves locals PHP 8.3 WASM: 27 diagnosis, 95 contractes lector/executor, 30 coordinació i regressions PROD PASS. Parse i diff check PASS. Proves de l'entrada real de prodJob amb fixture PDO sense connexió i verificació de lectura; no s'ha executat MySQL ni el cron al hosting. Cap DML, pagament, flag ni alteració de numeració o cadena fiscal.

## 5. Diagnosi focalitzada després del tercer lector FINISHED

Informe real de 31/12/2026 19:29: 5 candidats (3 INVOICE, 2 BRIDGE). La resta de resultats: 724 TRANSFER_LINK_EXTRA, 293 TRANSFER_RECTIFICATION_METADATA, 194 TRANSFER_BRIDGE_REVIEW, 32 LEGACY_INVOICE i 22 TRANSFER_ORIGINAL_DIFFERS. Són unitats de resultat, no necessàriament factures úniques; un original pot generar un pont. Es detecten 438 observacions de DETAILS estructurat en l'informe, no 438 factures. No inferir el contingut a partir del recompte.

Mantenir el tercer manifest 818c3f11b6fbb20c9cb1f80c60d1118515c0ae4f473c7e7151d0ad4712403af4. Es pot compilar i coordinar la cohort de 5 amb els dos hashes anteriors. No canviar els plans ni intentar convertir la resta amb una regla genèrica.

**Nou fitxer únic per PAY DEV:** private/migration/lots/sif-dev-remainder-inspect-cron.php, penjat a htdocs/ en la mateixa ruta. CLI privat, sense arguments: utilitza sif_remainder_run ja declarat, independent i reprenable. No copiar a PROD ni canviar els fitxers d'execució actius. Pot coexistir amb la preparació/compilació del tercer manifest segellat (consultes limitades i només lectura; parar si hi ha càrrega excessiva). Informe: htdocs/private/migration-data/sif-dev-remainder-inspect/report.json.

El lector comprova la cadena dels tres manifestos i pins, revisa només pàgines rebutjades i retorna perfils agregats:
- modes i forma de DETAILS JSON (claus de metadades i tipus, UUID vinculats/altres, sense valors ni identificadors);
- família del vincle històric i correspondència real de la matrícula/IDPAG amb GESTIO/WEB DEV;
- mètode original disponible i existència de membres;
- causes concretes LEGACY_INVOICE i deriva de cobertura; concilia els recomptes del manifest segellat.

Aquesta és una diagnosi independent, no un quart pla ni autorització. Les regles d'interpretació de referències estructurades o divergents es decidiran amb l'evidència; cap DML, pagament, flag, PDF o canvi de numeració. 18 contractes propis i regressions locals PHP 8.3 WASM PASS, cap prova a MySQL/hosting.
