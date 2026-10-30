# Continuació21 — reconciliació del baseline i proves del90

**Estat: PROVAT LOCALMENT AMB BYTES FINALS.** Gates pendents: cap. Aquest informe i l'[agregat
verificable](migracions-4bd-2026-10-29/continuation-baseline90-reconciliation-lab.json)
completen la [guia principal](../05-bases-de-dades/MIGRACIO-SIF-BASELINE-ESTRUCTURA-I-DADES-2026-10-30.md).
No acrediten aplicació real, resolució material de tot l'històric o hosting.

## Contracte i estructura

Es conserven els147 SQL del tall C20 i s'afegeix una migració versionada: el90
reconcilia52 CHECK absents en19 grups atòmics. El mateix MigrationRunner, lock i
ledger passen de147 a148 registres. No es reescriuen els58 registres històrics ni
s'executen a cegues els seus fitxers per suplir les restriccions absents.

L'estructura final mesurada conserva169 taules,2.220 columnes,669 índexs diferents,
966 parts d'índex i215 FK. Els CHECK passen de140 a192. La CLI d'auditoria real
retorna0 després del90: els53 CHECK del model baseline són exactes i enforced,
amb zero absents, divergents o diferències inexplicades;850 SELECT, zero
escriptures i zero files de negoci llegides. S'han verificat154 pins de fonts i
helpers i sis regressions de CLI. Després de retirar una única línia buida final,
R4 ha repetit les sis regressions i el contrast192 amb els bytes actuals, AST
idèntic i cap canvi lògic; el receipt R3 es conserva per als seus bytes antics. El contrast inicial95 amb53 CHECK absents es
conserva com a REVIEW legítim. Una observació intermèdia durant els ADD no es
presenta com a postflight estable.

## Proves canòniques i CLI

| Via | Resultat i límit |
| --- | --- |
| Delimitada90 | Docker i collector amb sortida0;52 ADD en19 grups; interrupció després del primer grup i després de tot el DDL abans del registre; represa amb la mateixa revisió, sense DDL redundant; replay sense execucions ni INSERT preparats, dos plans globals i90 postflights |
| Ordinària90 | Docker i collector amb sortida0; mateix increment147→148; aturada expressa després del registre abans dels seeds. La segona crida acredita el postflight del90 registrat i torna a aturar-se abans de qualsevol SQL de seeds. No s'afirma migrate() ordinari complet amb retorn normal |
| CLI pública90 | Plan real amb sortida1 per contracte; replay executat amb sortida0 i zero registres nous; preservació de totes169 taules,148 registres/timestamps,192 CHECK i comptadors |

Les dues vies conserven totes les cel·les de les169 taules de les seves fixtures,
els147 registres previs/timestamps, les140 restriccions existents i la resta de
metadades/comptadors. Hi ha cinc límits negatius reals:91 i quatre destins
protegits; els controls eviten la connexió. La prova ordinària poblada conserva
separadament294.413 files originals acreditades, singleton/controls i63.977
claims tècnics. No s'han generat factures, cobraments, registres AEAT o hashes.

L'orquestrador del test R2 es va arxivar byte a byte abans de corregir un
comptador d'observació per R3. Els receipts bounded/CLI continuen vinculats a
aquell test original; no es reetiqueten com a execucions dels bytes publicats
posteriors. Runtime, SQL i tots els altres pins coincideixen. R3 acredita el test
final. Es conserven els errors inicials de context de capacitat i de l'observador.

## Focus actual i preservació poblada

El guard final té15 casos natius/113 assertions; les transicions compartides,
33 casos/79 assertions. Aquests tests de component usen fixtures i un doble de
ledger de lectura; la prova del ledger canònic és la de les vies anteriors.
La regressió final suma670 comprovacions pures en sis grups(315/209/96/14/15/21),
set lints i43 tests Python de preparació. No són un recorregut fiscal de negoci.

El manifest té53 CHECK sobre19 taules. El recompte independent del dump original
acredita dades només a dues:12.930 moviments de fons i923 registres de procedència.
Les altres17 són buides en aquella font. Per tant, la fixture cobreix totes les
13.853 files originals rellevants per a aquests CHECK. Afegeix118.484 files de
commercial_operation_party per preservar també la capacitat del NIF:132.337 en
total. Això no restaura les1.104.645 files de tot el SIF.

L'ADD52/19 original es va executar amb el guard antic eb8. Es conserva la seva
prova sense atribuir-la al normalitzador corregit. Amb el guard final7e34 s'han
repetit inspect/assertAfter i els53 predicats independents, tots a zero abans i
després:132.337 files amb totes les cel·les originals, comptadors i54 CHECK preservats,
zero DDL/DML/ledger/fiscalitat. El registre real amb el guard final s'acredita
separadament a les vies canòniques.

## Dades històriques i preparació

L'auditoria offline troba1.260 claims UC004 existents amb1260 claus i payloads
exactes, sense absents, divergents, duplicats o orfes acreditats en aquest abast.
Els claims no autoritzen cobrar les578 factures històriques afectades. El
singleton inactiu coincideix amb el contracte sense INSERT o activació. Un
predicat directe de visibilitat pot tenir zero candidats mentre el graf de
rectificacions manté145 relacions entre143 factures, amb dues multiplicitats.
No es fabriquen permisos, originals, modes, dates o imports.

La preparació offline final ha acabat amb sortida0 en548,006s:50 fonts de runtime,
33 contractes,79 evidències(77 de candidata i dues del propietari),15 referències,
148 SQL i32 fonts UC011 estables. Les3.075 candidates de60 lots/37 destinacions
són idèntiques als paquets assajats C12/C19/C20. La classificació inicial de les
81+14 taules i903 camps conserva zero bloquejos de classificació i tres
revisions; no es converteixen les divergències de dades en èxits.

## Vigència, errors i fronteres

Els primers receipts eb8, la CLI anterior i la preparació R1(490,067s) conserven
els seus bytes. No substitueixen els receipts finals de normalització/capacitat,
CLI192 i preparació R2. Els errors de fixture i el disc ple d'un intent anterior
es conserven amb els límits d'execució observats. No s'inventa PASS d'un intent
interromput o d'un collector encara incomplet.

Main f5a6 s'ha contrastat sense adoptar-lo. La coincidència de23 literals SQL no
implica igualtat de tot el SQL construït: V2 registra el nou FOR UPDATE opcional
al repositori de backups i la seva semàntica de bloqueig. No hi ha canvi de DDL
que substitueixi aquest paquet. La primera acta massa àmplia queda corregida.

UC011 continua amb el perfil126b seleccionat; HEADb739 s'ha revisat només en
lectura i conserva el defecte conegut de representació de candidats. No s'ha
executat o duplicat el seu writer. Revisions de dades divergents, permisos INTRA,
model UC125, custòdia, banc, graf financer global, cutover i validació funcional
al hosting continuen separats. **No es declara completa tota la migració ni
s'autoritza SQL a BD reals.**
