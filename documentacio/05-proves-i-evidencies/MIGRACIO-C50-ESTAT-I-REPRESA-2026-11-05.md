# C50 — estat verificat i represa després de la indisponibilitat de l'entorn

**Data:** 05/11/2026. **Estat:** BLOQUEJAT PER EXECUCIÓ INDISPONIBLE; preparació C50 encara no tancada. Aquest commit només conserva el checkpoint documental. No publica el runtime C50 ni acredita que el suplement final estigui lliurat.

La base pública de treball és la PR #1410, commit `8391bfd5bbe073ddfb5491f8fda15093635bf5b5`, sobre `main` `bab4d32ce6c2b456a4b81d20dc187c78ccd8f320`. Es conserva el tall C46–C49 i la seva guia. Les PR propietàries #870 i #1515 continuen separades; no s'han fusionat. Les decisions C50 i el codi estan en la candidata local, encara pendents de publicació i revisió. No s'han de considerar integrats a main.

## Resultats reals abans de la desconnexió

| Àmbit | Resultat acreditat |
| --- | --- |
| Fixture completa | Restauració de 1.914.344 files en 290 taules de les quatre BD; zero orfes físics. |
| Lot anterior 335 | 335 imports i 335 replays canònics, 335 vincles WEB, lectura final dels cinc plans i preservació completa. Sortida 0. |
| Residuals 39 | 7 + 24 + 8 imports i els mateixos replays, amb preservació de les quatre BD. Els vuit permisos finits no creen cobertura operativa UC004. Sortides 0. |
| Duplicitats històriques | Nou anotacions i nou replays, quatre grups; lectures FULL/MINIMAL i preservació completa. Sortida 0, sense moviments de diners. |
| Intent de llinatge 3 | Error de comparació de snapshots JSON; transacció revertida. Cap anotació de llinatge creada. |
| Estat després del rollback | 1.918.654 files en 291 taules, comparades sense exclusions contra l'estat anterior a l'intent; intactes, incloses les nou anotacions vàlides. Stored programs idèntics. |
| Contrast inicial addicional | 63.977 factures antigues contrastades offline en els camps acreditables: 29 identitats amb diferències o dades no verificables, totes dins dels 17 àlies D i 12 dels 14 casos protegits. Zero casos nous fora dels conjunts coneguts. No és un PASS universal del material fiscal. |

Els 148 predecessors del ledger es restauraren amb la fixture completa; no es presenten com a noves execucions. La fase 149 es va registrar i repetir amb el MigrationRunner canònic. Cap seed, registre manual de migració o canvi dels comptadors/cadena fiscals.

Els 374 imports i 374 replays corresponen a execucions reals, amb els seus contextos originals: 335 i 7 amb C46 congelat; 24 i 8 amb R3. Les nou anotacions corresponen a R4. No s'han reetiquetat ni repetit per aparentar execucions d'un altre context.

## Correccions i límits de la candidata

El primer intent 7 es va aturar abans d'importar per una fixture incompleta: faltava una línia antiga. Es va recuperar del dump segellat i completar la comparació de les cinc taules; el retry va passar amb el mateix helper i codi de negoci.

L'intent inicial 9 va detectar una clausura incompleta del paquet selectiu: `DecimalAmount` i set dependències canòniques existien al repositori complet però faltaven al context. R4 les incorpora amb els bytes públics verificats; es conserven les APIs i el test originals. L'alternativa de substituir la utilitat decimal no s'ha adoptat. Les dades varen quedar intactes després de l'error.

L'intent 3 ha reproduït un defecte real d'ordre de claus JSON: MySQL reordena els objectes i la comprovació de snapshots en depenia. R5 reutilitza el còdec canònic existent tant en els dos publishers com en el lector. No canvia els repositoris genèrics, els permisos, els artefactes aprovats, els imports, les arestes crues o els hashes fiscals. El mateix test de regressió falla sobre R4 amb el defecte concret.

R5 conté 950 fonts i només cinc canvis respecte de R4: dos PHP de llinatge, el test i les metadades de builder/perfil. Qualificació real sense PDO/SQL: 157 proves de font/comparador, 96 regressions de llinatge i tres lints PASS. També s'han verificat tres controls JSON amb MySQL real i el codec/repositoris canònics, sense consultar ni escriure files de negoci. Això encara no acredita l'aplicació nativa de les tres anotacions.

## Compromisos dels rebuts privats

Els rebuts complets, logs, perfils físics, casos i dumps continuen sent privats. Els hashes següents identifiquen els fitxers ja produïts; no substitueixen la seva recuperació i verificació.

| Rebut | SHA-256 |
| --- | --- |
| Restauració completa | `d4241aac023e847ce5933556a1950dd0d2c018660d1775de5d23f773edd0ed35` |
| Natiu 335 | `101df899d2e1ba2a0a71a78daca99cf597fd9e99fb4a9e16928373c5ad5189d5` |
| Natiu 7 | `10512e7ef2079ff359c8feb4d34eb6e696886de6fe3eabb7df48ec99d64f9fdc` |
| Natiu 24 | `ad7597891fd876ef9310b827d3dce6512259411cffa23dfa7e936fcb609a5c67` |
| Natiu 8 | `1be323e2fa51492ffa2f496143b69dfff4a0b5d0cd6a2286c5bc06bbd8e94420` |
| Natiu 9 R4 | `81c422a9fb18a684fe2f27271e6af2660d7f3c4bb1f491c41a43684b04fd013b` |
| Preservació després del rollback 3 | `1139e5fbed1d181514e1dbe392e23091755089aec1b80af83af992c9d57292d7` |
| Manifest de les 950 fonts R5 | `38661f266d22e58271f2724afe4f978c476d5868a9bb5bcd6cbf8f7d943b8fa2` |
| Perfil C50 candidat R5 | `1dc9d45507712fb01729fc98a399a119ce511575b1e29b63c7dfbcdedb4e457d` |
| Qualificació de fonts R5 | `52b12bc6fb54c79959cad641e43c59ee76681a1cc2fe7f2a3da746299e02c08e` |
| Control JSON natiu R5 | `b5de732cd81fe0f19fbb17169fea9ae42220139bbcb0af98049fd112117865df` |
| Contrast inicial 63.977 | `21b9b4ee30cd8e273c8bb635d2b9c9ea49dd568f8256e44f198e2dc70470d56e` |

## Bloqueig i ordre de represa

L'executor ha retornat `exec-server transport disconnected`, `unknown session id` i `No usable execution environment is available`. L'upload d'un fitxer local també ha estat rebutjat perquè no hi ha entorn primari de torn disponible. El control del proveïdor encara informa la instància en marxa i connectada; això no acredita que l'execució sigui usable, ni que els fitxers hagin desaparegut. No se n'atribueix una causa no demostrada.

Les connexions SQL dels assaigs estaven tancades. La desconnexió s'ha produït mentre es preparaven metadades: no ha interromput cap write nostre. No existeix encara el manifest final de 20 pins del retry 3 ni el descriptor final 3→33→GLOBAL. No calcular-ne ni publicar-ne hashes de memòria.

1. Recuperar l'accés a l'entorn existent abans d'esborrar o recrear-ne els volums. Comprovar els fitxers i rebuts amb els hashes registrats; no pressupossar que continuen disponibles.
2. Requalificar procés propi, PID/start ticks, socket, UUID, perfil dels quatre esquemes LAB i estat complet posterior al rollback abans de qualsevol PDO. Si ha canviat, aturar-se i reconstruir una còpia descartable amb fonts autenticades; mai tocar BD reals.
3. Generar el manifest 3 amb el còdec addicional explícit, el helper amb control positiu canònic i negatius causals, el contracte 33 acotat als hashes canviats i el descriptor nou. No repetir els 374 imports ni les nou anotacions per forçar un test de primera execució.
4. Executar 3 apply/replay → pont 33 → GLOBAL. Aturar-se al primer error, conservar-lo i no sobreescriure divergències. Mantenir els contextos C46/R3/R4/R5 dels rebuts anteriors.
5. Completar la preservació combinada de les quatre BD i els exports nous, amb les fases i els inputs exactament vinculats. No presentar la cobertura parcial GLOBAL com a verificació universal.
6. Després d'aturar només el servidor propi i custodiar-ne una còpia byte-verificada, executar fullprepare/verify/comparació i postflight R5. C43 és l'àncora canònica de comparació; contrastar C46/C50 mitjançant les dues proves ancorades al mateix C43. Conservar REVIEW i exclusions justificades.
7. Segellar i provar el suplement privat portable, actualitzar guia/report/inventari i publicar tot el codi C50 a la mateixa PR amb lease sobre el head fresc. La publicació final haurà de preservar aquest checkpoint i distingir-lo dels resultats posteriors.

Es mantenen les exclusions aprovades: 121 factures SL només a GESTIO, sis vincles WEB individuals ajornats, rols INTRA absents 10/11/12/72 en quarantena i factures existents protegides. No omplir taules operatives inventant cobraments, drets, consentiments o devolucions.

**No s'ha executat SQL sobre DEV real o producció, cap activació, desplegament o merge. El paquet final C50, el codi resultant publicat i el traspàs real continuen pendents. No falta cap nou arxiu ni decisió fiscal de la responsable per resoldre aquest bloqueig d'infraestructura.**
