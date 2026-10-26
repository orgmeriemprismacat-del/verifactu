# Continuació: intents, callbacks i fixtures USOC

**26/10/2026 · EXEC-REGRESSIONS-EN-CURS-2026-10-26-05.**
La responsable indica «continua», mantenint la reparació a la mateixa
PR [#1338](https://github.com/orgmeriemprismacat-del/verifactu/pull/1338).

**26 fallades addicionals corregides; cap fallada nova.**
Suite global: **3.271 PASS / 93 FAIL**, exit 1.
La PR acumula **176 fallades resoltes**. Dels 270 casos inicials:
176 RESOLT / 93 PENDENT / 1 SENSIBLE_ENTORN. El cas sensible
a col·lació continua separat de reparacions de codi.

## Defecte de producció

L'únic fitxer de producció modificat és `GiftBillingConfirmationPolicy.php`.
MySQL reordena les claus JSON de `confirmed_gift_scope`; un reintent idèntic
era rebutjat com si hagués canviat el regal. Ara s'ordenen només les claus
locals dels dos objectes plans i es comparen estrictament claus, valors i
tipus. ID, import i SHA256 del codi continuen vinculants. No es modifica cap
snapshot, signatura, hash, import, journal ni dada persistent durant el replay.

La prova nova accepta claus en ordre invers i rebutja cinc variants: un altre
ID, ID numèric convertit a cadena, import diferent, hash diferent i clau extra.
Totes exigeixen el conflicte exacte de l'àmbit del regal. El reintent natiu
amb MySQL també torna a passar i reutilitza l'intent existent.

**Reproducció amb el codi anterior:** mateix fitxer de proves candidat, amb
la política de `e2b3938228a59ee8545bdbf8d6a7f8e4104f4f80` muntada de només
lectura: **14 PASS / 2 FAIL**. Amb la correcció: **16 PASS / 0 FAIL**.
Fallen el nou cas d'ordre/tipus i el reintent natiu existent. L'overlay no
modifica les fonts del workspace i és separat de la suite global.

- [Log anterior](policy-before.log) i [comparació específica](policy-regression-comparison.json).
- [Font anterior exacta](policy-before-source.php.txt), [muntatge](policy-before-run.sh.txt) i [selecció](policy-selected.json).

REGAL/AMICS **continuen aparcats** segons el registre. Aquesta correcció
local d'idempotència no n'activa el checkout, el worker, flags ni canals.

## Fixtures i assertions actualitzats

La resta de canvis són proves: un defecte de codi i 25 fallades de fixtures
o assertions desfasats expliquen els 26 casos recuperats.

**Dades fiscals.** Província i adreça completes només als arrays sintètics
directes dels builders i dels intents CURS/UC111. No s'ha modificat cap
SELECT legacy ni afegit a un doble PDO una província que la consulta no llegeix.
Es mantenen el validador, les negatives d'identitat/AEAT i les comprovacions
de callbacks tardans, fraccions, cèntims exactes i concessió/codi únics UC111.

**Avís de regal.** El fixture crea una factura i un pagament SIF sintètics
reals abans de provar l'outbox: la FK ja no apunta a UUID inexistents. Els
dos reintents reutilitzen els mateixos documents; el codi de regal continua
absent del payload de l'avís. La FK no es desactiva ni es canvia l'esquema.

**USOC.** S'aplica el contracte vigent
`DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01`: original100 − descompte65 =
contracte35 = alumne10 + entitat25. El fixture de checkout retorna files
separades per als SELECT reals de classificació, quote immutable i preu.
No infereix finançament del TIPUS_DESC i no afegeix aprovacions reals.
Comprova import, descompte, contracte, dos pagadors i reintent canònic.

El doble PDO de la prova d'emissió implementa `fetchAll`. L'absència de quote
produeix exactament `USOC contract quote missing or ambiguous`. Amb quote
explícita, import99 o moneda USD provoquen el conflicte exacte d'import/moneda
abans de persistir operació/factura. La creació d'intent ja rebutja USD: per
provar la defensa d'emissió, la corrupció es prepara només sobre la fila de
test després d'una creació EUR vàlida. No hi ha bypass al codi de producció.
La negativa d'import d'entitat manté el missatge vigent de cèntims exactes.

**Projeccions i preflights.** Marcador d'estat complet com a deduplicació del
regal; regex de la pàgina candidata amb l'escapat real de la cadena PHP.
Els tests CLI comproven el projector operatiu existent i el checkpoint
`VERIFIED/projection_key`, amb UPDATE REGAL sense FACT_REL; no prohibeixen
el nom de classe LegacySyncService. No s'executa cap CLI contra hosting.
El test UC111 comprova totes les taules i la construcció dinàmica dels noms
de check que utilitza el preflight, preservant els controls de només lectura.

**Alias UC002.** El retry corrupte ara porta `inscription_id=10`, necessari
per superar el validador sintàctic. Arriba al conflicte semàntic 409 exacte
per tipus d'assignació diferent i no reserva l'alias bancari nou. Només el
retry econòmicament equivalent pot reservar-lo. No s'ha relaxat cap guard.

## Evidència executada

| Comprovació | Resultat |
| --- | --- |
| Suite global anterior, log versionat e2b3938 | 3.244 PASS / 119 FAIL |
| Suite global final | **3.271 PASS / 93 FAIL** |
| Selecció inicial, 24 fitxers | 76 PASS / 42 FAIL |
| Selecció final, mateixos fitxers | **103 PASS / 16 FAIL** |
| Fallades noves globals / mètodes eliminats | **0 / 0** |
| Mètode nou de regressió | 1 PASS |
| Sintaxi PHP | 15 PASS |
| Fonts SIF/Intranet estables durant la suite | 2.801 hashes |

PHP8.4.27 / MySQL8.4.13, tres BDs sintètiques separades i servidor/esquemes
utf8mb4_unicode_ci. El log complet del pare e2b3938 es verifica byte a byte
contra Git i per SHA256; no es reexecuta la suite completa del pare.
No hi ha canvis de nom nous; els dos mapes dels increments anteriors romanen.

- [Comparació i estat dels 270 casos](comparison.json).
- [Suite final](full-final.log), [selecció inicial](before.log) i [selecció final](focused-final.log).
- [Fonts](source-manifest.json), [lint](lint.log), [MySQL](mysql-environment.log) i [imatges](runtime-images.log).
- [Ordres](commands.txt), [runner](run-selected.php.txt) i [comparador](compare.py.txt).

## Pendents i estat

Els 16 FAIL focals continuen visibles: lectures legacy amb dades fiscals
incompletes, E2E/contractes antics i documentació PACK absent o desfasada.
Completar províncies no consultades o donar per implementat un canal pendent
no seria una correcció de prova. La resta consta a la comparació acumulada.

No s'ha afegit aïlladament `findActiveCourseChange` al repositori USOC:
el registre del front #826/#827 manté pendents wiring, repositoris, locks i
reconciliació. Cap còpia de serveis arxivats ni activació parcial. Consultat
també l'owner #1317@2ea7c95b, sense importar-ne codi.

S'apliquen `DEC-PAY-BILLING-CONFIRM-2026-10-12-01` i el contracte USOC citat.
Descartats: igualtat JSON laxa, acceptar canvi de tipus/identitat, desactivar
FK, inventar dades postals o relaxar evidència financera. Cap criteri fiscal nou.

**DOCUMENTAT / IMPLEMENTAT EN CANDIDATA / PROVAT LOCALMENT.** Mateixa PR #1338,
dependent de #1337 i #1329. **VERIFICAT AL HOSTING: NO. DESPLEGAT: NO.**
Suite global encara FAIL; sense merge, activació, DDL operativa, SMTP, banc
o AEAT reals.
