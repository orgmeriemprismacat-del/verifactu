# Proves de l’adaptador de panell C51 — 06/11/2026

Aquesta evidència correspon al complement d’invocació; no requalifica com a hosting ni com a migració real les proves anteriors de C51.

- Set proves sintètiques executades: PASS, 64,179 s. 374 invocacions d’import i 374 replays amb un CLI simulat comproven l’ordre i flags de només 65 permisos de coexistència i vuit finits; pausa/represa, fracàs sense avançar, rebut alterat, sis cohorts documentals amb worker simulat i pla alterat. Engine: seqüència, gates BD/escriptura, context alterat, execució incerta, duplicat i pauses. Extracció: repetició idèntica i conflicte sense sobreescriure.
- El primer intent de la prova completa esperava una sola invocació: el worker retornà correctament 75 en arribar al límit. Es corregí el harness per reprendre; el log fallit es conserva localment. No era una importació real i no es reetiqueta l’intent com a PASS.
- PHP 8.4.27: lint de tots els 51 PHP distribuïts; Bash: sintaxi de les 38 fases. Els canvis finals de selecció d’intèrpret/engine es verifiquen amb les tres proves específiques d’engine, totes PASS.
- MySQL 8.0.40 real, només esquema sintètic migration_lab_c51_panel_rbac, socket privat i xarxa desactivada: el generador RBAC existent emet SQL; el nou pont PDO executa ROLLBACK + COMMIT, es comproven recomptes 2/4/1, i replay sense duplicats. Rebutja UUID incorrecte, engine MyISAM i trigger visible. Procés propi aturat després de la prova; cap DROP/TRUNCATE ni connexió DEV.
- CLI de producció existent postflight-uc011-historical-source-closure.php, sense --inspect, amb PHP operatiu que carrega PDO: SOURCE_BINDINGS_VERIFIED_ONLY, 64.472 fonts, 121 exclusions, 64.351 IDs esperats i 374 materials comprovats; database_connections=0. readSources existent comprova els 33 casos documentals sense BD.
- Perfils de destí amb credencials sintètiques: el helper nou passa assertHistoricalTargetPair, readTargetProfile i withTargetProfile canònics; zero connexions.
- Bootstrap real local: PHP 8.4.27, Bash/utilitats i PyMySQL 1.1.2, resultat JSON privat CAPABILITIES_CHECKED_NO_DATABASE_CONNECTION. Python local és 3.12.14; import independent també comprovat amb 3.13.5. El Python 3.11.2 pertany al diagnòstic del hosting, no a una prova local inventada.

No executat: seqüència completa d’aplicació sobre els quatre destins, connexions al hosting, permisos reals, mode de sessió real, els límits de temps del panell ni postflight dels exports actuals. El dossier no afirma totes les dades migrades ni ready_for_cutover. S’han afegit eines per executar i observar aquestes comprovacions amb el panell disponible.

Decisió: DEC-MIGRACIO-C51-EXECUCIO-PANELL-2026-11-06-01. Guia: ../07-operacio-i-desplegaments/GUIA-MIGRACIO-C51-PANELL-2026-11-06.md.
