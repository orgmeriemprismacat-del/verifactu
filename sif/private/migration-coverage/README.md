# Cobertura integral de migració GESTIO → WEB / SIF

Encàrrec de Meriem 01/01/2027: **primer distingir les dades originals a migrar, després les dades que s'han de reconstruir; preparar progressivament la programació.** Observador separat dels lots actius; **NO GO**, cap aplicació, cap flag, cap alteració de journals, permisos, manifests, estats, factures, pagaments o cues.

## Fase 1 — inventari i cobertura de migració

- Catàleg observat de 221 fitxers SQL de migracions i candidates, ancorat al commit indicat a catalog.json: 104 noms WEB i 200 SIF declarats/documentats; **no** són recomptes físics acreditats. Les 62 rutes originals WEB del mapa canònic es preserven: només inscripcions és trajecte de còpia focalitzat; les altres es compten i no es reobren ni reimporten. GESTIO.factures és la font fiscal. No es mou calendaris ni INTRANET.
- Uneix el catàleg amb totes les taules físiques **visibles pel compte existent**, fins i tot les desconegudes. Distingim taula absent, vista, recompte exacte, recompte no disponible. Els resultats contenen noms/estructura agregada i recompte, no files de negoci, emails, DNI, imports particulars o identificadors d'alumnes. El cursor privat intern no és part de l'informe compartible.
- Compara GESTIO/WEB inscripcions en les dues direccions, per PK i tots els camps del mapa canònic, en sessió UTC. Detecta absents, extres, discrepàncies de contingut i, en PROD, claims de propietat exactes o en revisió. No compara camps derivats nous en aquesta fase. Divergència de tipus de columna es declara separadament; la coincidència observada no és prova d'adopció autoritzada.
- Compara les PK de GESTIO.factures amb claims històrics SIF i PENDING_ISSUE, després SIF factura en sentit invers. Un claim coincident no és certificació de totes les línies, ponts, fiscalitat o pagaments; no declara si una referència absent ja està seleccionada en un dels sis plans. Un PENDING_ISSUE no és factura emesa ni cobrament. El SIF DEV és comparació; mai exportació de dades de prova. No prova titularitat bancària, import pendent ni correspondència de fons: només registra recomptes i les fonts de contrast (GESTIO.cobraments/ dates_cobraments són indicis, no justificants).
- Un recompte igual tampoc prova cobertura de claus, propietat, contingut o operativa. Per a les 61 taules prèviament cartografiades no es duplica l'antic reconciliador: el lector no decideix ADOPT o INSERT. No fa plans executables, tampoc canvia cap pla.
- La preparació no és l'auditoria fiscal definitiva. El cron existent final-sif-audit comprova les cadenes segellades i les operacions (llegir PROD-FINAL-SIF-AUDIT.md). Amb escriptors actius els recomptes poden canviar; el lector informa una observació preliminar/deriva, no certifica una fotografia global.

## Fase 2 — backlog de reconstrucció, no aplicació

Només quan acaba la fase 1 es publica reconstruction-backlog.json amb taules derivades, casos vigents a revisar, inicialització de l'entorn i fonts observades. També indica els camps afegits d'inscripcions i la normalització final PACK ja acordada. Encara que un registre o taula tingui zero files, no es pressuposa quants registres ha de tenir ni que sigui reconstruïble. Un estat natiu no s'inventa; es conserva el que realment existeix. No es copia mai un UUID, dret, consentiment, seqüència, prova o journal DEV indiscriminadament.

Després de contrastar els informes DEV i PROD, qualificar cada cohort concreta amb el propietari de negoci i una prova original, reutilitzar els compiladors/canònics existents (camps documentals, PRICE, EVENT, ponts i fons) o dissenyar el suplement disjunt que realment falti. Cada executor d'aplicació, pla segellat i autorització es prepara per separat. No hi ha encara un executor nou de reconstrucció ni cap recalculat aplicat.

## Instal·lació futura per FileZilla

Crear **una carpeta nova i independent** htdocs/private/migration-coverage/ (fora de public i de private/migration). No substituir cap fitxer de la migració activa.

Copiar de la mateixa branca/versió (prefix sif/ → htdocs/):
- private/migration-coverage/catalog.json
- private/migration-coverage/coverage.php
- private/migration-coverage/audit-support.php
- private/migration-coverage/cron.php
- private/migration-coverage/coverage.local.example.php

Copiar la plantilla com a coverage.local.php, permisos 0600. A PAY DEV:
```php
'run'=>'coverage-dev-20270101-01',
'environment'=>'development',
'passes'=>1,
'budget_seconds'=>10,
'max_steps'=>24,
'ca'=>[],
```
A PAY PROD:
```php
'run'=>'coverage-prod-20270101-01',
'environment'=>'production',
'passes'=>1,
'budget_seconds'=>10,
'max_steps'=>24,
'ca'=>[],
```

Reutilitza els fitxers privats existents, sense duplicar credencials:
- PAY PROD: private/migration/produccio/config.php i runtime SIF, pins exactes GESTIO/web/factures, verificador de pins equivalent dins audit-support.php, TLS i transaccions READ ONLY.
- PAY DEV: private/migration/lots/analysis.local.php direct/direct-existing-account, guard DEV existent, web_dev/sif_dev i GESTIO originals. L'obertura canònica també qualifica gestio_dev, però aquest lector no l'inventaria. No importar el mode manifest; si no hi ha font directa, es bloqueja.
- s'utilitzen dependències lectores ja desplegades de private/migration/lots (analysis-core.php, analysis-db.php, initial-source.php; DEV també connection-check.php i incremental-dev/panell/web-scope.php), runtime i mapa canònic. No es requereixen final-sif-audit.php, preparation.php ni produccio/jobs.php. Si falta alguna, no actualitzar fitxers comuns amb el run actiu; aturar aquest lector i esperar al tancament.

Executar **només** htdocs/private/migration-coverage/cron.php per PHP CLI, sense arguments. Es pot programar cada minut i aturar en FINISHED/ERROR. No cal tocar la pantalla de migració. Els informes són a:
- htdocs/private/migration-coverage-data/boot-report.json (diagnòstic d'arrencada)
- htdocs/private/migration-coverage-data/<run>/report.json (inventari i estat)
- htdocs/private/migration-coverage-data/<run>/migration-report.json (fase 1 finalitzada, amb taules originals, fonts, recomptes/coverage i no classificades)
- htdocs/private/migration-coverage-data/<run>/reconstruction-backlog.json (fase 2, només cua de revisió)

No copiar state.json al xat, només els informes agregats. Un run finalitzat queda fixat: el cron no torna a consultar la BD; per repetir observació, canviar run. Un canvi d'estructura, pins, codi o catàleg bloqueja la represa i demana run nou; no tocar checkpoints. ERROR no representa una fila saltada. Un COUNT denegat/timeout és desconegut, no zero.

No sobrecarregar PROD: executar DEV primer i, si hi ha un lot actiu, esperar una finestra de poca càrrega abans d'arrencar el lector PROD; és observacional i no adquireix locks de negoci, però els SELECT i COUNT exactes consumeixen recursos. La configuració de dues passades només és per a observació estable posterior al tall. READ ONLY per tick no acredita congelació, coherència atòmica entre servidors ni GO.

## Estat
Catàleg contrastat contra les SHA dels 221 fitxers SQL del commit ancorat. Proves de contracte PHP sense BD a tests/contract.php; prova estàtica de catàleg/guard a tests/static_contract.py. Entorn de preparació sense binari PHP ni MySQL: no s'ha executat el runner PHP, lint PHP ni cron al hosting. No desplegat; NO GO. No afecta funcionalitats INTRANET ni codi runtime WEB/SIF.


## Seguiment 01/01/2027 · autorització de fusió i desplegament manual

Meriem autoritza integrar el lector amb `main` i demana els passos exactes per obtenir els dos informes. No és autorització de desplegar nosaltres ni d'executar cap cron real, escriptura de BD o flag. Primer executar DEV, comprovar boot-report/report FINISHED i recollir els dos informes; després repetir a PROD quan la càrrega sigui compatible. Si falta una dependència comuna a PROD, **no substituir-la durant el lot actiu**. No hi ha cap canvi en el fingerprint del migrador. Aturar cadascun dels crons quan FINISHED o ERROR. Les eventuals proves PHP/hosting i l'observació real es registren separadament.

Correcció de desplegament: el lector no depèn de l’auditor final instal·lat només en alguns entorns. Les primitives observacionals i el comparador decimal equivalents són a audit-support.php, fora del fingerprint del migrador. No instal·lar final-sif-audit.php ni cap fitxer de lots per aquest lector.
