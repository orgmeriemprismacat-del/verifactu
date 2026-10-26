# Continuació: aprovacions i confirmació de rectificatives

**26/10/2026 · EXEC-REGRESSIONS-EN-CURS-2026-10-26-04.**
La responsable indica «continua», mantenint l'encàrrec de reparació a la
PR [#1338](https://github.com/orgmeriemprismacat-del/verifactu/pull/1338).

**25 fallades addicionals corregides; cap fallada nova.**
Suite global: **3.244 PASS / 119 FAIL**, exit 1.
La PR acumula **150 fallades resoltes**. Els 270 casos inicials
queden en 150 RESOLT / 119 PENDENT / 1 SENSIBLE_ENTORN;
aquest últim continua separat de les reparacions de codi.

## Correccions de producció

**Reintents d'aprovació UC-074.** MySQL reordena les claus del JSON. La
comparació estricta de l'array de classificació rebutjava una aprovació
idèntica. Ara s'ordenen les claus de les dues classificacions planes abans
de comparar-les amb igualtat estricta. Tipus, política, valors, actor, factura,
justificació i les empremtes continuen vinculants. La prova existent afegeix
negatives amb tipus R1 i política diferents sota la mateixa clau d'aprovació;
les negatives de payload, font, factura i concurrència es mantenen.
No es reescriu cap aprovació, hash ni journal.

**Empremta original fins al commit UC-005.** El resolver retornava
`source_fingerprint`, però `FiscalCorrectionDecisionGuard` l'eliminava durant
la preparació. Amb empremta obligatòria, una aprovació vàlida no es podia
executar; amb la configuració antiga opcional, la comprovació de vinculació
es podia saltar. El guard conserva l'empremta hexadecimal validada i la
confirmació la torna a comparar amb la font original bloquejada dins de la
mateixa transacció. Empremtes absents mantenen el contracte del caller;
empremtes presents malformades o divergents no s'ignoren.

Dos mètodes nous comproven la conservació i set valors malformats, i el
rebuig d'una empremta incorrecta amb `requireSourceFingerprint=false`.
Aquest últim exigeix el conflicte exacte dins la confirmació, zero factura R,
zero relació de rectificació, un sol registre original i transacció tancada.

**CLI de rectificació.** Preview i processament carreguen els secrets privats
i executen `RectificationCliExecutionPolicy` abans de la configuració completa
i les credencials. Es conserva el parseig numèric inicial, el bloqueig fora
LOCAL/DEV/TEST, l'opt-in separat per emetre i els límits R1/R3/R4. La prova de
denegació CLI ara cobreix 13 entrades, **52 execucions**: tres variants de
production i production declarat a l'INI privat tot i rebre TEST del procés.
DSN invàlid, sense execució posterior ni errors de credencials exposats.

## Reproducció del defecte d'empremta

Els mateixos dos fitxers de prova candidats s'han executat amb el guard de
`9cac467c4f8870a6edc2a873eda30baf77c8bbbb`, muntat de només lectura en un
contenidor separat. **11 PASS / 2 FAIL**: el guard perdia l'empremta i la
confirmació arribava a emetre sense rebutjar la discrepància. Les dues
proves passen amb la correcció, com la resta dels 13 casos d'aquests fitxers.
L'overlay no modifica els fitxers del workspace. És una reproducció específica,
separada de la suite global candidata.

- [Log amb guard anterior](guard-before.log) i [comparació dels dos mètodes](guard-regression-comparison.json).
- [Font anterior exacta](guard-before-source.php.txt), [muntatge](guard-before-run.sh.txt) i [selecció](guard-selected.json).

## Proves actualitzades

- Jobs PDF/QR/XML comptats per versió del productor de prova. Els PDF originals
  i els que genera el nucli amb una altra versió es conserven. Replays i
  fallades prèvies continuen comprovant zero efectes nous de la rectificació.
- La bateria d'enviament passa per preview/confirm canònics abans de processar
  la cua. El camí directe antic no produïa l'evidència exigida i quedava en
  REVIEW; no s'ha relaxat el guard d'AEAT ni modificat el transport sintètic.
- Classificació R5 rebutjada amb 422 segons l'abast vigent; F2/R1 continua
  rebutjat amb 409. Assert de JSON de correcció independent de l'ordre de
  claus, mantenint valors i tipus exactes.
- Cerca de família fiscal amb accés MINIMAL a la rectificativa, sense copiar
  relacions de participants ni exposar totals/receptor. Identitat original
  comprovada als camps actuals i any antic forçat rebutjat.
- Import històric del test d'auditoria amb `legacy_id` i la relació única
  `HISTORIC_WEB_FACTURES/HISTORIC_LINK` concordants. No habilita emissió F3.
- Checks d'endpoint aplicats a l'execució UC-005: la branca separada d'aprovació
  humana UC-074 legítimament rep una classificació. L'execució només pot
  consumir el resolver de l'evidència registrada. Flag UI comprovat al gate
  canònic i a la branca `rectification_enabled` de la pàgina.
- Projecció GRUP amb SIF real, WEB sintètic i UUID de factura. Saldo SIF80 amb
  transport200 projecta80; després d'un altre cobrament120, transport80
  projecta200. Replay sense noves escriptures; WEB90 amb SIF80 provoca rollback.
- Sincronització legacy comprova deduplicació amb el marcador complet,
  tractament de FACTURA_RELACIONADA nul/zero i UPDATE REGAL sense FACT_REL.
  Reserva de devolució nova consultada amb `BANK_REFERENCE`.
- Fixture mixt ordenat amb 20 previs a la inscripció501: rebut100 assigna80
  a501 i20 a502. Les negatives de salt d'ordre no canvien.

## Evidència executada

| Comprovació | Resultat |
| --- | --- |
| Suite global anterior, log versionat 9cac467 | 3.217 PASS / 144 FAIL |
| Suite global final | **3.244 PASS / 119 FAIL** |
| Selecció inicial, 20 fitxers | 103 PASS / 33 FAIL |
| Selecció final, 22 fitxers | **138 PASS / 8 FAIL** |
| Fallades noves globals / casos eliminats | **0 / 0** |
| Mètodes nous | 2 PASS |
| Sintaxi PHP | 22 PASS |
| Empremtes de fonts SIF/Intranet estables durant la suite | 2.801 |

La selecció final afegeix el fitxer de contracte del guard i el de denegacions
CLI, amb vuit casos anteriors i els dos mètodes nous. No s'ha canviat cap nom
de mètode; es mantenen els dos mapes explícits dels increments anteriors.

PHP8.4.27 / MySQL8.4.13, tres BDs sintètiques separades i servidor/esquemes
utf8mb4_unicode_ci. Es reutilitza el log complet de `9cac467`, verificat byte
a byte contra Git i amb SHA256; no es reexecuta la suite completa del pare.

- [Comparació i estat dels 270 casos](comparison.json).
- [Suite final](full-final.log), [selecció inicial](before.log), [selecció final](focused-final.log).
- [Fonts](source-manifest.json), [lint](lint.log), [MySQL](mysql-environment.log), [imatges](runtime-images.log).
- [Ordres](commands.txt), [runner de selecció](run-selected.php.txt) i [comparador](compare.py.txt).

## Contractes, alternatives i estat

S'apliquen les regles vigents UC-074/005 i `DEC-UC005-2026-10-12-01`, i
`DEC-MANUAL-SHARED-ORDER-2026-10-12-01`. No hi ha decisió fiscal nova.
Descartats: eliminar l'exigència d'empremta, acceptar classificacions divergents,
reescriure aprovacions, saltar confirmació abans d'AEAT, restaurar el repartiment
proporcional o confiar en totals de transport antics.

Els vuit FAIL focals es mantenen: BANK→CLAIM(1), replay manual amb canal/mètode
canviat(2), rebuts CURS mixtos rebutjats pel guard d'una assignació UC002(4)
i fixture PACK sense identitat/ledger SIF del pagament(1). La revisió confirma
que no es poden resoldre relaxant el validador genèric. Les assignacions de
fracció també activen guards de família fiscal i saldo; la ruta dedicada mixta
s'ha de reconciliar conjuntament amb l'owner, mantenint-los.

Owners consultats: #1331@89e62c69, #1333@c98f7388 i #1316@95cbe982 (runtime
congelat 2ee89260). No se n'importen serveis ni s'afirma que estiguin integrats.
Mateixa PR #1338, dependent de #1337 i #1329; les altres UC en curs continuen
amb els seus pendents.

**DOCUMENTAT / IMPLEMENTAT EN CANDIDATA / PROVAT LOCALMENT.**
**VERIFICAT AL HOSTING: NO. DESPLEGAT: NO.** Suite global encara FAIL.
Sense merge, activació, DDL operativa, correu, banc o AEAT reals.
