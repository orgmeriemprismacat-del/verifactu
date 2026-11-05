# Continuació 23 — lectures qualificades i dashboard

**Estat: PROVAT LOCALMENT AMB BYTES FINALS.** L'[agregat verificable](migracions-4bd-2026-10-29/continuation-qualified-reads-dashboard-c23-lab.json) complementa la [guia d'aplicació](../05-bases-de-dades/MIGRACIO-LECTURES-QUALIFICADES-I-REPRESA-DASHBOARD-2026-10-30.md). Es conserven els 148 SQL, els plans 88/89/90, el manifest dels 53 CHECK i les proves C22; no s'ha afegit cap migrador o ledger alternatiu.

## Lectures i dumps

La validació compartida dels exports comprova taules i camps declarats abans de filtrar les files i acredita la cobertura de cada projecció. Un INSERT no declarat, un camp absent o una consulta fallida no es converteixen en falsa absència. El parser de fragments conserva el seu contracte. Els dumps no s'executen.

MigrationReadOnlyPdo reutilitza CommercialPdoBoundary, carregat explícitament, i qualifica prepare, execute, SQLSTATE i el resultat. Un COUNT desconegut bloqueja; només un recompte vàlid acredita zero. No s'instancia cap repositori, servei comercial o writer. Les proves són 208 casos purs (56/56/78/11/7), 15 lints i 17 casos natius de SELECT amb 41 lectures i zero escriptures o fixtures noves.

L'assaig offline real compara 85 taules copiables: 497.727 files d'origen, 494.652 de destinació, 493.676 iguals, 3.075 absents i 976 divergents. Els 30 deltes i els paquets de cohorts coincideixen amb C22; no s'han aplicat. RBAC conserva els valors desconeguts, comprova la projecció i no genera grants. Són els exports inicials pinats: no es certifica frescor, identitat del servidor o cutover.

## Dashboard i orfes

El mateix guard qualifica els passos ordinaris 25/88 abans del DDL, del no-op, del registre i del salt registrat. Columnes, defaults, options i comments han de correspondre a perfils tancats de la font i l'oracle original MySQL 8.0.40. Les FK de deute es complementen amb dos recomptes d'orfes abans d'adoptar i al postflight; no es reparen files ni es relaxen FK al migrador. El nou SQL de diagnòstic conté dos SELECT, sense acreditar-ne una execució separada al hosting.

Els components natius sumen 38 casos del dashboard, 185 d'additius —5 d'orfes— i 24 de dashboard ordinari; additius té 3.701 assertions. Els 24 ordinaris fan 1.192 SELECT i 62 lectures d'un doble de ledger, zero escriptures. **Aquest doble no acredita el registre canònic real.** Catorze probes PHP, sense BD, mostren set situacions abans acceptades que ara queden en REVIEW.

La fixture legacy nova restaura els 58 registres autèntics i el control inactiu. R1 crea naturalment 82 registres; el 25 adopta les cinc taules existents amb zero CREATE. Arriba a 145 i fa un ADD del 88, però acaba amb sortida 255 per una expectativa incorrecta del comptador de metadades del test. Es conserva com a FAIL, amb aquell CHECK exacte i els 145 registres intactes. La represa R2 qualifica el mateix esquema i les dades existents, executa només els set ADD restants i registra 146; després arriba a 148 i repeteix el 90 sense execucions, INSERT preparats o registres nous, amb dos plans globals i 90 postflights. No hi ha reset o ledger fabricat.

Les dues correccions són només de QA i la seva inversa reconstrueix exactament R1: el comptador s'acota al context88; capacity_file completa el contracte d'entrada de l'observador. Aquesta segona omissió es va detectar preventivament abans del89, no és una segona fallada nativa observada. Runtime i148 SQL es conserven.

Una fixture fresh nova amb el test actual arriba de 58 a 82; el 25 s'interromp després del primer CREATE i reprèn només els quatre restants, acabant amb 83 registres. Les fallades de metadades, clàusula, enforcement o recompte injectades s'identifiquen com a simulacions; no són deriva real aplicada a les taules.

Docker i collectors de la represa R2 i fresh actual acaben amb 0 i 1213/1212 pins estables; R1 continua amb la seva sortida 255. Legacy acaba amb 169 taules, 2.220 columnes, 669 índexs, 966 parts, 215 FK i 192 CHECK; 149 files totals són 148 de ledger i un control. Fresh té 84 files totals. No són fixtures de totes les dades originals. Les vies ordinàries s'aturen abans dels seeds; no s'afirma retorn normal de migrate() complet.

La CLI pública actual es prova sobre el mateix cas legacy nou: plan amb sortida 1 pel seu contracte, replay amb 0 i zero registres nous. Conserva totes les cel·les de les 169 taules, els 148 registres i timestamps, els 192 CHECK i els comptadors; 1215 pins actuals estables.

## Preparació, responsabilitats i límits

La preparació completa ha acabat amb 0 en 411.341s: 55 fonts de runtime, 35 contractes, 79 evidències, 15 referències, 148 SQL i 32 fonts del propietari UC011 estables. Els 60 lots amb 3.075 candidates i 37 destinacions són idèntics a C12/C19/C20/C21/C22. Hi ha 659 comprovacions pures finals (315/209/121/14), quatre lints i 127 proves Python correctes amb una omesa; la passada Python fixa 1290 dependències i no executa SQL o Docker.

La [matriu C23](../05-bases-de-dades/MIGRACIO-SIF-EFECTES-90-C23-2026-10-30.md) distingeix 86 rutes de domini i quatre responsabilitats tècniques compartides (25/32/43/88), amb zero casos sense revisar i zero aprovacions funcionals noves. El 6 té el domini UC012 actual; el 10 és outbox compartida UC058 amb consumidors UC012/UC049. Els quatre casos tècnics no es converteixen en propietaris funcionals exclusius.

El pas 8 és identitat tècnica, separat del writer UC011 i dels tres predicats materials de la seva branca. L'assaig literal d'aquells predicats dóna 0/0/0 sobre 63.977 línies, 143 factures rectificatives i 145 vincles; a la mateixa font falten 63.977 claims tècnics. Aquests resultats no adopten el HEAD propietari, autoritzen imports o certifiquen admissibilitat fiscal. La revisió explícita de main conserva f5a; la base 6a92 és un ancestre, no un HEAD nou.

Es conserva el batch natiu R1 amb sortida global 1: només les seves etapes natives i probes amb sortida 0 s'acrediten; les 12 expectatives antigues es corregeixen i els 659 casos purs es repeteixen. Es conserven també l'error de mock R4 de PDO, el primer routing bloquejat i els intents previs de verificació Python; cap es reetiqueta com a resultat final.

Cap SQL a BD reals, ledger manual, grant, seed, factura reemesa, cobrament, AEAT, hash fiscal, SMTP, activació, desplegament o merge. Revisions de dades, permisos INTRA, UC125, UC011, custòdia, banc, cutover i hosting mantenen els seus propietaris i gates. **Aquest informe no declara completa tota la migració ni certifica tot el graf original d'orfes.**
