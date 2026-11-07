# Diagnòstic de relacions WEB, cursos, packs i grups

Continuació de dades #1605 després del comptador HIGHWATER_VERIFIED.
Genera un fitxer nou, `comprova-relacions.php`, amb el mateix adaptador privat
de configuració/transport, pins del paquet i connexió exclusiva WEB ja utilitzat
per IDPAG. El comprovador IDPAG v2 lliurat i el seu rebut es conserven.

## Executar a Comvive

1. Pujar `comprova-relacions.php` a la carpeta privada `dades-dev`, al costat
   de `config-private.php` i `run.py`, amb permisos 600.
2. Mantenir la configuració actual. El llançador força només lectura i només
   transmet la ruta WEB; no executar alhora una migració de dades/estructura WEB.
3. Seleccionar `comprova-relacions.php` al mateix selector PHP CLI de Comvive.
4. Retornar `diagnosi-relacions.json` quan acabi. És el resultat complet,
   revisió 1; no confondre'l amb `diagnosi-idpag.json`.

No cal tornar a comprovar, inicialitzar o abaixar el comptador IDPAG.
No es canvien el paquet congelat, la configuració, plans, journals o marcadors.

## Abast exacte

Executa sense modificacions els 21 SELECT de
`scripts/migration/4bd-2026-10-29/web_dev/07_nonfiscal_integrity_prepostflight_readonly.sql`.
Font revisada a #1605 `f5ecf4c5f012683da52de849476d26cbba5ab5c0`,
blob Git `38eaa0b1a66d4c0aaa9b5809a26b18ca58f56541`, SHA-256
`b447f333574821e3d10a7866a6ed8e0833f1cd65ff4eb0bd01e05e0749b99625`.
La lectura d'aquest path a main ha retornat 404; no s'afirma integració a main.

- Recomptes de deu taules i IDPAG compartits, nuls, zero o negatius.
- Candidats de curs canònic i model administratiu, mantenint-los separats.
- Components PACK sense curs/capçalera i parelles repetides.
- Contactes de grup sense matrícula, repetits o absents/ambigus per a matrícules G.
- Referències a preus i matrícules de recent_titulat.
- Sentinelles de baixa, motiu absent i recompte de referències històriques de factura.

Els IDPAG compartits, sentinelles de data zero i simples totals són context.
Les anomalies restants són candidats a revisió, no errors de còpia demostrats:
cal contrastar l'històric abans de proposar una correcció.

**No** comprova la pertinença de cada matrícula a un PACK, ni la legalitat de
totes les agrupacions, l'ús runtime de l'assignador, imports o drets fiscals.
No compara el destí amb el dump original. Aquests límits consten al JSON amb
booleans explícits i la migració global continua incompleta.

## Lectura i resultats

Reutilitza el tokenizer i lector canònics, amb proxy SELECT-only. Comprova
UUID/BD abans de llegir taules; verifica taules/camps i conserva locks de
metadades fins al rollback. Usa transacció READ ONLY i snapshot repetible,
repeteix les 21 consultes i exigeix resultats iguals. No pren el lock
d'assignació IDPAG ni fa locks de files. Comparteix el lock de fitxer del paquet.
Límit de sessió de 15 segons per SELECT i 5 segons d'espera de metadades;
cap canvi global del servidor. Rollback/close també davant d'error.

| Estat | Interpretació |
| --- | --- |
| NO_ANOMALIES_IN_SELECTED_CHECKS | No s'han trobat anomalies en aquestes consultes; no és una certificació funcional completa |
| REVIEW_REQUIRED | Hi ha candidats a revisió o taules no transaccionals; consultar review_findings/review_codes |
| STRUCTURE_REVIEW_REQUIRED | Falten taules o camps; consultes de dades no executades i recomptes no inventats |
| BLOCKED | Lectura incompleta/no fiable; query_id i errno, quan disponibles, sense text privat de l'error |

Si hi ha MyISAM, dues lectures coincidents no acrediten un snapshot coherent;
es retorna REVIEW i consistent_snapshot_supported=false. Cap resultat autoritza
reparacions. Les sortides només admeten columnes agregades conegudes.

## Construcció, fonts i proves

`python build.py ARREL_FONTS_REVISADES comprova-relacions.php --kind relations`

`python -m unittest discover -s scripts/migration/data-panel/idpag-readonly -p 'test_*.py' -v`

28 proves locals passen: 15 regressions IDPAG i 13 de relacions. Les consultes
reals del SQL pinat s'executen contra fixtures SQLite; metadades i sessió
MySQL són simulades. Inclou taula/camp absent, MyISAM, canvi entre lectures,
servidor erroni, errors sanejats, rebuig de columnes personals i neteja.
La prova de l'adaptador complet amb el paquet privat original passa i només
obre WEB encara que la configuració contingui apply i altres BD.
Aquella prova s'omet en checkouts que no disposen del paquet privat.

No equival a MySQL real ni a prova PHP del fitxer nou. Validació al hosting
pendent. Cap SQL remot, SIF, INTRA, activació, desplegament o merge de l'agent.
`source_commit` conserva la procedència dels planificadors/lectors anteriors;
`adapter_source_commit` identifica l'adaptador ampliat; tots els fitxers
empaquetats tenen SHA individual i el ZIP intern es verifica en extreure'l.
Les vuit fonts IDPAG conserven els pins; el perfil de relacions afegeix el SQL
existent i el mòdul de lectura nou. Cap SQL corrector o segon migrador.

Decisions: DEC-MIGRACIO-4BD-LOT-REPRENIBLE-2026-10-29-01,
EXEC-MIGRACIO-GUARD-ORDINARI-I-POSTFLIGHT-PACK-2026-10-30-22 i
EXEC-MIGRACIO-COORDINACIO-C51-DADES-2026-11-06-03.
L'estructura SIF/C51 #1606, permisos INTRA i el front runtime IDPAG #1562
conserven els seus propietaris; aquesta eina no els modifica.
