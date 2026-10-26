# Regressions de les UC implementades — 26/10/2026

**Traçabilitat:** EXEC-UC-IMPLEMENTADES-2026-10-26-01.

La responsable demana: «mira de solucionar la fallada del uc-001 / uc-069 ja que
aquests casos d'us estan implementats. El de la uc-014/uc-063/uc-112 també. El de
UC-020 / UC-116 també. La resta diria que encara estem treballant».

L'increment resol **119 fallades existents, sense cap fallada nova**. La suite
global passa de **2.963 PASS / 389 FAIL** a **3.085 PASS / 270 FAIL**; hi ha tres
proves noves superades i cap nom de cas eliminat. **La suite global continua
retornant exit 1.** No es declara complet el conjunt de productors llegats.

## Canvis

| Àmbit de la regressió | Correcció |
| --- | --- |
| UC-001 / UC-069 | Fixtures positives amb adreça fiscal completa. El snapshot congelat de l'intent usa el receptor confirmat; la lectura legacy sense província continua essent insuficient per emetre. |
| UC-014 / UC-063 / UC-112 | Dobles PDO compatibles amb transaccions, lectura bloquejada, identitat bancària literal i les cinc fonts canòniques d'evidència. Els fixtures GRUP conserven IDPAG original. |
| UC-020 / UC-116 | Esquemes sintètics amb tipus/validació de descompte i model comercial; ordres vàlides Redsys. Descompte temporal amb tipus 11, percentatge enter i contracte congelat coherent. |
| Saldo i fraccionament compartits | El pagat anterior de les proves té cobrament, fons, factura i assignació fiscal sintètics coherents; els rebuts posteriors tenen també notificació validada. |

El canvi de producció és acotat a
`sif/src/Service/RedsysCoursePaymentIntentService.php`: els dos productors públics
validen un `ds_order` explícit abans d'entrar al guard UC130 que consulta i
bloqueja la font. Un format invàlid retorna 422 abans de qualsevol SQL. Es manté
el contracte existent de 4–12 caràcters alfanumèrics començant per quatre dígits;
null/buit continua permetent generació al servidor. No es retira el guard de
propietat UC130 ni es canvia el criteri de caducitat o reutilització.

La resta són dades i infraestructura de proves. Les assercions negatives
fiscals, de saldo, descompte, identificació, idempotència i custòdia bancària es
conserven. Les dues noves proves de replay exigeixen bloqueig davant evidència
en cadascuna de les cinc fonts i error 503 amb rollback quan no es pot llegir
l'evidència. La tercera prova nova comprova formats invàlids als dos productors,
sense SQL.

La prova integrada Alumne PrisMa utilitza `createForPayCheckout` amb confirmació
fiscal explícita abans de congelar el snapshot i emetre. La taula d'inscripcions
del fixture és real i descartable: MySQL no pot reobrir una mateixa taula
TEMPORARY en el `NOT EXISTS` que executa la consulta de producció. No s'ha
modificat aquesta consulta per acomodar el fixture.

## Resultats executats

| Comprovació | Abans | Després |
| --- | --- | --- |
| Suite global SIF | 2.963 PASS / 389 FAIL | 3.085 PASS / 270 FAIL |
| Selecció de 16 fitxers afectats | 78 PASS / 126 FAIL | 200 PASS / 7 FAIL |
| 7 runners específics UC069 / UC116 / UC112 | — | 329 comprovacions PASS, tots exit 0 |
| Sintaxi dels 16 PHP modificats | — | PASS |

PHP **8.4.27**, MySQL **8.4.13**, contenidor MySQL local descartable amb tres
bases sintètiques separades SIF/WEB/GESTIO. La suite global executa el runner
aïllat de #1329, amb el mateix lock i els mateixos guards.

La comparació reutilitza el log global versionat de la candidata pare
`75b89d23d81886e301f5793a71d0bd14c64bf62f`; no s'ha tornat a executar el pare
en aquest increment. El dossier UC044 ja compara aquest pare amb main
`c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45` instrumentat amb el mateix runner.
Els [noms exactes, missatges, recomptes i hashes](comparison.json) acrediten
119 casos abans FAIL ara PASS, zero nous FAIL i zero casos eliminats.

Evidència:

- [Selecció abans](before.log), [selecció final](final-selected.log) i [fitxers seleccionats](selected.json).
- [Suite global final completa](full-after.log).
- [Guards específics](guards.log) i [sintaxi](lint.log).
- [Ordres](commands.txt), [helper de selecció executat](run-selected.php.txt) i [hashes de fonts modificades](source-manifest.json).
- [Comparació precedent amb main](../UC-044/2026-10-26-full-suite-comparison.json).

## Set fallades encara visibles dins la selecció

**Cinc vies d'emissió directa legacy:** dos casos de
`ManualCourseInvoiceServiceTest` i tres de `RedsysCourseInvoiceServiceTest`
arriben sense `billing.province`. La consulta legacy real no retorna aquesta
dada ni acredita una confirmació UC069. S'han preservat aquests FAIL: afegir una
columna fictícia al doble, inferir la província o acceptar una factura
incompleta amagaria el pendent d'integració del productor. El flux canònic PAY
amb confirmació i el consumidor de snapshot congelat sí estan provats.
La resolució d'aquests productors requereix traslladar-hi la confirmació fiscal
autoritzada abans de l'emissió; no és una relaxació del validador UC001.

**Dos casos USOC:** congelació alumne/entitat i retry del checkout validat
fallen perquè el model comercial WEB és absent o ambigu. Es deixa el front
USOC en curs, segons l'abast indicat per la responsable.

Els set noms i errors apareixen a `selected_remaining` de
[comparison.json](comparison.json). Les altres 263 fallades globals també
hi consten; no se'n dedueix automàticament un owner ni una autorització per
reescriure aquests fronts.

## Contractes, procedència i estat

S'apliquen els contractes existents de
[confirmació UC069](../../../00-control/01-governanca/DEC-UC069-CONFIRM-2026-10-16-01.md),
[nou intent verificat UC112](../../../00-control/01-governanca/DEC-UC112-RENEWAL-2026-10-16-01.md),
[UC020c](../../../00-control/01-governanca/DEC-UC020C-2026-10-17-02.md) i les
fronteres de cobrament/consulta UC116. No es modifica cap regla fiscal aprovada.
Es contrasta també la PR oberta [#1096](https://github.com/orgmeriemprismacat-del/verifactu/pull/1096),
head `bb888f1ad602427516e4ec8df9f362eab66903e2`: el seu servei parteix d'una
base anterior als wrappers UC130 de main. No se'n substitueixen els serveis
actuals per còpies antigues ni es declara integrada aquesta PR.

Branca `fix/implemented-uc-regressions-20261026`, basada en la candidata
UC044 `75b89d2`, publicada a la PR esborrany
[#1337](https://github.com/orgmeriemprismacat-del/verifactu/pull/1337), acompanyant sobre
[UC044 #1329](https://github.com/orgmeriemprismacat-del/verifactu/pull/1329).
La dependència del runner i el codi UC044 no es tornen a presentar com a part
pròpia del delta de regressions.

**DOCUMENTAT / IMPLEMENTAT EN CANDIDATA / PROVAT LOCALMENT.**
**VERIFICAT AL HOSTING: NO. DESPLEGAT: NO.**
No s'ha fet merge, activació, DDL operativa ni contacte amb banc/AEAT/SMTP reals.
No s'ha modificat `original/`, `codi-drive/` ni el worktree de feina UC074.
GitHub Actions no és l'evidència d'aquesta execució local ni s'afirma CI verda.
