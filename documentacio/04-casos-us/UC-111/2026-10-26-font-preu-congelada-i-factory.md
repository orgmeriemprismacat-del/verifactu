# UC-111 #1109 — font de preu congelada i factory implementades

**SUPERAT PARCIALMENT:** la dada d'exempció JASOM ja està confirmada, registrada
i implementada. [Factory amb regla real i proves](2026-10-26-exempcio-confirmada-i-factory-real.md).
El registre buit i l'autoritat fiscal sintètica de sota corresponen al tall històric.

**Tall posterior:** implementació `995193977`, reconciliada amb
`main@1cd9bfc12` a `28ae8bf1e` i reprovada.
[SHA, controls entrants i evidència del resultat combinat](2026-10-26-reconciliacio-main-i-lliurament-font-preu.md).

Continuació expressa «fes». HEAD inicial del lot `b97c6ae80ff0172eebac68282fcbc8e62c9fc569`,
main de partida `46da43261aa29de0360ac4d99bf7830c6a7c5e6a`.
[Encàrrec i contracte](../../../00-control/01-governanca/DEC-UC111-FONT-PREU-2026-10-26-02.md).
No canvia les regles comercials aprovades ni el criteri DNI/NIE complet.

## Font existent reutilitzada i persistència

`CourseRegistrationPriceGuard` ja calcula el preu del curs a partir de
`preu/descomptes/promocions`, verifica elegibilitat i compara l'oferta mostrada
pel navegador. Ara torna també la procedència de la tarifa i els imports/tipus
efectivament validats. Bind/execute/store/fetch de tarifa, descompte i comprovació
històrica fallen explícitament davant errors tècnics: no emeten una prova vàlida.

`Uc111JasomCommercialPriceSnapshot` congela aquest resultat: matrícula/IDPAG,
curs/edició/any, brut/descompte/net en cèntims exactes, tipus i procedència de
la tarifa, prova de promoció quan existeix i regla fiscal acreditada si existeix.
No desa DNI, correu ni codis promocionals reutilitzables. No genera fiscalitat
a partir del net, del nom del curs o d'un hash tècnic. Alterar import/tipus sense
la prova del càlcul també es rebutja.

El productor JASOM passa els bytes canònics a `Uc111JasomStageOutbox::enqueue()`
dins de la mateixa transacció WEB. Es requereix el gate de pricing autoritatiu
existent; no s'activa. L'absència del gate falla abans d'IDPAG/SMTP. Els lectors
de snapshot no recalculen amb la tarifa d'avui. Les proteccions transaccionals
existents de promocions/temporals continuen sent les propietàries dels seus claims.

S'afegeix `SOURCE_SNAPSHOT_JSON` a la cua genèrica existent mitjançant
`web/database/migrations/2026_10_26_uc111_outbox_commercial_snapshot.sql`:
**només fitxer preparat, cap DDL executat**. LONGTEXT conserva bytes exactes per
a SHA2/CAS i CHECK JSON_VALID valida format. El preflight del productor exigeix
la columna abans de crear matrícula. No hi ha taula ni cua paral·lela. Els
esquemes baseline no es reescriuen i la migració històrica no es modifica.

No hi ha UPDATE del snapshot als serveis; es compara hash a les lectures i al
CAS final. No s'ha qualificat encara permisos/immutabilitat física a MySQL.
Les files antigues amb snapshot NULL no es reparen amb tarifes actuals: fallen
abans de claim/PAY i requereixen evidència original, sense backfill automàtic.

## Lector, factory i dada fiscal encara no confirmada

`Uc111JasomEnrollmentPriceSource` llegeix només matrícula i outbox, exigeix origen,
IDPAG, net, tipus, any i edició concordants, cardinalitat exacta i InnoDB. Retorna
la referència `WEB:JASOM:<ID>:<SHA256 dels bytes persistits>`. No consulta el
catàleg de tarifes. Errors, dades alterades o snapshot absent donen 503 genèric.

`Uc111JasomApprovedSourceFactory` **ja existeix i està implementada**. Compon el
lector real de persona amb el lector real de preu. `Uc111JasomPersistedContextSource`
lliga la connexió dedicada, regla fiscal congelada, procedència, segell i el
contracte exacte de `Uc111JasomStageTrustedContext` consumit pel coordinador.

`Uc111JasomFiscalPolicy` és el punt d'entrada de dades fiscals versionades i
expressament autoritzades. **El registre real és buit** mentre no s'ha confirmat
la dada d'IVA/exempció. L'oferta pot quedar congelada amb regla fiscal NULL, però
la factory no la pot enviar a PAY. Una etiqueta/hash o un builder legacy E1 no
constitueixen una aprovació nova. La pregunta a la responsable és sobre el
tractament que figura a les factures JASOM, no sobre decidir de nou el saldo.

La CLI comprova `isAvailable()` abans de carregar configuració o obrir MySQL.
Encara que s'aportés el client #1018, sense regla fiscal acreditada segueix
fallant tancada abans de BD. Una regla aprovada futura no backfilleja silenciosament
les ofertes originals sense regla: cada resolve valida la regla que es va congelar.
La implementació inicial del validador de regles només admet EXEMPT/0% amb causa
AEAT explícita acreditada; no hi ha una regla efectiva definida ni IVA suposat.

## ACK i compatibilitat #1018

El coordinador extreu l'empremta del preu de la referència verificada i la passa
al CAS de l'ACK. A més d'intent/token/estat, s'exigeix
`SHA2(SOURCE_SNAPSHOT_JSON,256)=?`. Un canvi del preu després de la darrera lectura
no pot ser ACK. L'error posterior no envia un segon POST PAY.

El payload de preu manté els vuit camps que espera #1018; no s'ha copiat cap
client/API seu. S'ha reexecutat la composició amb el client HMAC del checkout
separat `81dfe148ca6dd8d9f1e0a207184c3ac1a47a1560`, blob
`db91b5a17196239670b53f40d73ed09f0285af14`. No és HTTP/TLS d'entorn ni PAY real.

## Proves executades

[Sortides i blobs exactes](../../05-proves-i-evidencies/UC-111/2026-10-26-price-factory-offline.txt).
PHP 8.4.24 CLI aïllat, sense xarxa, amb fonts/runtime/dependència només lectura:

- 44 lints i 21 runners WEB UC111 PASS.
- Càlcul servidor → snapshot → outbox → lector: 94 PASS.
- Factory/lectors/validador reals amb autoritat fiscal **sintètica explícita**:
  12 PASS. Això no acredita cap regla fiscal productiva.
- Registre fiscal real buit i preflight sense BD: 9 PASS; demostra denegació,
  no una exempció aprovada.
- Composició HMAC i CAS de preu: 50 PASS; transicions de delivery: 95 PASS més
  comprovacions d'outbox compartides. No sumar duplicats com a cobertura independent.
- Regressions PHP del pricing compartit: 33 + 19 + 10 + 21 PASS.
- Contractes Node: 39 + 27 PASS estructurals. Corregits dos detectors antics:
  SQL multiline del claim i límit real de la branca PHP (el text de comentari
  havia canviat). Es mantenen ID, USED=0 i ACUM al control, sense afeblir el CAS.

Una oferta legítima de curs subvencionat amb net zero es pot conservar com a
dada comercial; això no obre PAY: el context pagable continua exigint net positiu.
La prohibició existent del cupó de 0 EUR al flux no qualificat continua al guard.

No s'han executat MySQL/Performance Schema/dues sessions, migracions, HTTP/TLS,
E2E, correus, Redsys, factures ni operacions fiscals reals. CI separada dels PASS
locals. Cap flag s'ha activat, cap merge a main ni desplegament.

**IMPLEMENTAT:** font de preu persistent, factory i controls. **DADA PENDENT:**
IVA/exempció JASOM acreditada; registre fiscal buit a propòsit. **DEPENDÈNCIES:**
esquema aplicat només sota autorització futura, #1018 canònic i qualificació real
de BD/transport; Secretaria/custòdia/grant conserven els seus fronts propietaris.
