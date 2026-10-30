# Continuació 22 — via ordinària 89, PACK i proves locals

**Estat: PROVAT LOCALMENT AMB BYTES FINALS.** L'[agregat verificable](migracions-4bd-2026-10-29/continuation-ordinary89-pack-c22-lab.json) recull les proves d'aquest tall; complementa la [guia principal](../05-bases-de-dades/MIGRACIO-SIF-BASELINE-ESTRUCTURA-I-DADES-2026-10-30.md) i conserva les evidències de C21. No acredita migració integral o validació al hosting.

## Guard ordinari 89 i registre canònic

El mateix MigrationRunner qualifica ara la capacitat UC090 abans del DDL, del no-op i del salt d'un 89 registrat. El predecessor exacte de 30 caràcters passa a 64; el successor exacte de 64 no repeteix ALTER. Fonts, dades o metadades divergents queden en revisió. El manifest compartit del baseline es carrega des d'una única classe reutilitzada; no hi ha un segon catàleg o ledger. Els 148 SQL, el manifest dels 53 CHECK i els plans 88/89/90 són els mateixos que a C21.

La nova fixture restaura els 58 registres originals i el control inactiu; el prefix 88 crea 146 registres de manera natural. Després, migrate() executa el 89: una interrupció real després de l'ALTER i abans del registre deixa 146 registres i la columna de 64 caràcters. La represa registra 147 sense repetir DDL i preserva totes les cel·les i timestamps previs. El 89 registrat torna a comprovar l'estat físic. El cas de 128 caràcters d'aquest recorregut és una fallada de metadades injectada expressament; no s'ha alterat realment la columna a 128.

La via delimitada afegeix després els 52 CHECK del 90 en 19 grups i registra 148. El replay té zero execucions o INSERT preparats i zero registres nous, 2 plans globals i 90 postflights físics. Docker i collector han acabat amb 0; 1210 pins romanen estables. El final mesurat és 169 taules, 2.220 columnes, 669 índexs, 966 parts, 215 FK i 192 CHECK. La fixture té 149 files totals: 148 de ledger i un control; no restaura les dades de negoci de tot el dump. La via ordinària s'atura expressament abans de qualsevol SQL de seeds; no s'afirma retorn normal de migrate() complet.

La CLI pública actual s'ha executat després sobre aquest mateix laboratori canònic nou: plan amb sortida 1 pel seu contracte i replay amb sortida 0, zero registres nous i 1212 pins estables. Conserva totes les cel·les de les 169 taules, els 148 registres i timestamps, els 192 CHECK i els comptadors. No s'atribueix a aquest runtime la prova CLI antiga de C21.

## PACK i export WEB

La mateixa eina comercial comprova cada matrícula contra els candidats literals de la parella PACK/curs; un nom semblant o el lineage general no substitueixen aquella prova. Es conserven els identificadors i els VARCHAR originals. Absència, ambigüitat o repetició queden en revisió, sense deduplicar, reassignar o reconstruir imports.

| Candidats PACK | Origen | Export WEB inicial |
| --- | ---: | ---: |
| Matrícules PACK | 679 | 661 |
| Component absent | 6 | 6 |
| Absents actius | 3 | 3 |
| Parella repetida | 141 | 130 |
| Repetides actives | 99 | 92 |

El mode d'export WEB amb SHA extern s'ha executat amb els bytes del dump WEB inicial i produeix el mateix paquet privat que el mode pinat. **No és un export nou del hosting ni un postflight després de copiar dades.** Les 3.037 revisions d'origen i 3.014 de WEB continuen sense autoritzar ús operatiu, elegibilitat, cobrament o reconstrucció de snapshots.

## Cobertura i preservació

Les proves de component sumen 49 casos natius de CHECK/capacitat i 15 del baseline, 113 assertions a cada grup; CHECK/capacitat usa un doble de ledger de lectura i el baseline taules clonades amb CREATE LIKE, sense els FK dels pares. Hi ha 116 comprovacions pures en quatre grups (15/36/21/44) i 12 lints. La regressió final afegeix 634 comprovacions pures (315/209/96/14), 27 pins estables i 57 tests Python (19 cohorts/19 pipeline/19 classificació). La prova del runner i ledger real és la seqüència 58→146→147→148 descrita abans.

El guard actual ha repetit inspect/assertAfter sobre la fixture poblada conservada: 178 pins, 132.337 files amb totes les cel·les originals, comptadors, metadades i 54 CHECK preservats; els 53 predicats independents donen zero abans i després. Zero DDL, DML, ledger o fiscalitat. Cobreix totes les 13.853 files originals de les 19 taules afectades pel baseline; 17 eren buides. Les 118.484 files de participants són preservació addicional de capacitat. Això no certifica tot el graf de 1.104.645 files ni les FK originals amb pares no restaurats.

La preparació offline ha acabat amb 0 en 443.169s: 51 fonts de runtime, 34 contractes i 148 SQL estables. Els 60 lots no fiscals (3075 candidates/37 destinacions) són idèntics als de C12/C19/C20/C21; aquesta comparació no inclou els nous camps de diagnòstic comercial PACK. Una classificació preparada no resol automàticament les divergències de dades.

## Decisions, errors i límits

La [matriu C22](../05-bases-de-dades/MIGRACIO-SIF-EFECTES-90-C22-2026-10-30.md) acredita 59 rutes addicionals en 28 dominis: UNKNOWN 65→6, amb 27 tests de fonts correctes. Una ruta documental acredita procedència i propietat; semantic_effects_approved, application_allowed i ledger_adoption_allowed continuen false. No s'ha substituït cap decisió funcional o fiscal.

Els 33 UNKNOWN que quedaven després del primer tall s'han revisat individualment: 27 tenen ara ruta acreditada i 6 conserven UNKNOWN funcional amb evidència i propietari tècnic separat. Els passos 6/10 no acrediten una resolució arquitectònica UC012 única i el 6 conserva dos esquemes incompatibles; 25/88 tenen cobertura tècnica del panell sense propietat funcional acreditada; 43 és un preludi dinàmic que no equival al contracte estàtic UC013; 32 és un mutex compartit sense propietari funcional exclusiu. UNKNOWN no es converteix en absència d'implementació ni en autorització d'execució.

Es conserva l'intent opcional que va heretar el context de runtime C21: el seu exit 0 no s'atribueix a C22. La repetició actual fixa explícitament l'arbre 22 i el SHA del guard. Els intents inicials de preparació i de regressió pura afectats pel disc ple no es declaren PASS. Tampoc s'atribueix l'ADD 52 antic al guard nou. Els errors i rebuts previs mantenen els seus bytes.

UC011, permisos INTRA, model UC125, revisions materials, conflictes copiables, custòdia, banc, cutover i hosting continuen amb els seus propietaris i gates. Cap SQL a BD reals, canvi manual del ledger, seed, cobrament, reemissió, AEAT, hash fiscal, SMTP, activació, desplegament o merge. **No es declara completa tota la migració.**
