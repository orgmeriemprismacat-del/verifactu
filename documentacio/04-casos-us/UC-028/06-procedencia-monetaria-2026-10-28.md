# UC-028 · Procedència monetària, recuperació i frontera compartida

**Data:** 28/10/2026. **Base revisada:** main
ebc252d5fbe687741405b14262c1feddb821b272. El codi UC028 d'aquest lot és
candidat de la PR #1390; no es considera integrat ni desplegat.
La revisió final del front ha contrastat també main
e81663f6bbb10e00414387eda3bda74c0c562bf8: els quatre commits posteriors de
UC128 no canvien les dependències de codi UC028. Les proves següents continuen
fixades al codi i als manifests indicats, sense atribuir-les a un desplegament.

## Regla existent i abast

Els diners mantenen la procedència quan passen a una altra inscripció o a saldo.
El document canònic [UC006/013 sobre la font de factura](../../06-compliment-aeat/uc006-usoc-refund-font-factura-2026-10-10.md)
reconeix devolucions legítimes després de traspassos A→B→C i aplicacions de crèdit.
La seva ruta genèrica les bloqueja fins acreditar titular, procedència i aprovació.
L'[UML històric UC028](../../../documentacio-pendent-validacio/07-uml-integrat/uc-028-registrar-devolucio.md)
§1.3 ja exigeix identificar la inscripció que conserva els fons després d'un canvi.

Es desenvolupa aquest contracte existent. No s'aprova una cessió nova, no es
converteix saldo promocional en diners i no es determina l'efecte fiscal d'un
retorn. La prova externa i la titularitat continuen sent les de l'atestació
independent autoritzada; una factura, un NIF fiscal o una fila de compensació
no substitueixen aquesta prova.

## Peces i variants

| Peça pròpia del lot | Funció comprovada al codi |
|---|---|
| [RefundRegistrationMonetaryLineage](../../../sif/src/Service/RefundRegistrationMonetaryLineage.php) | Llegeix i bloqueja el graf de fons, factures, cobraments, compensacions i crèdits; contrasta imports i procedència. |
| [RefundRegistrationSourceResolver](../../../sif/src/Service/RefundRegistrationSourceResolver.php) | Integra la comprovació al pla, previsualització i verificació dels efectes persistits. |
| [RefundRegistrationCreditConsumer](../../../sif/src/Service/RefundRegistrationCreditConsumer.php) | Consumeix un dret monetari disponible i en deixa prova immutable, sense tornar a debitar la inscripció que ja va finançar CREDIT_CREATE. |
| [RefundRegistrationFundWriter](../../../sif/src/Service/RefundRegistrationFundWriter.php) | Persisteix la sortida i les seves arestes dins la transacció UC028; exigeix també compatibilitat amb els consumidors compartits. |

| Variant | Comportament del lot sobre main revisat |
|---|---|
| Fons directes EXTERNAL_ALLOCATION, factura i inscripció acreditades | Registre REFUND i sortides quantitatives; manteniment del guard de factura/pagador. |
| Crèdit monetari disponible, amb backing directe | Consum del saldo disponible i REFUND, sense segon REFUND_EXIT sobre els diners ja retirats de la inscripció. |
| Crèdit disponible amb backing per traspassos amb scopes o compensacions de crèdit monetari | Traça recursiva fins als CHARGE acreditats; mateixa frontera de consum del crèdit, sense tornar a consumir ancestres. |
| Diners actualment atribuïts per INTERNAL_TRANSFER amb scopes | Procedència llegible i comprovable; el registre de REFUND_EXIT continua bloquejat mentre el repositori compartit rebutgi aquesta sortida autoritzada. |
| Diners actualment atribuïts per COMPENSATION_ALLOCATION monetària | Mateixa dependència de compatibilitat compartida del REFUND_EXIT indirecte. |
| Promoció, crèdit sense backing, transferència sense scopes acreditats, font revertida o titular no reconciliat | Conflicte; cap inferència, backfill, canvi de tipus ni nova sortida. |

La implementació pròpia de procedència no elimina la dependència de codi
explicada a continuació. **Aquest addendum no acredita la UC global completa.**

## Imports, arestes i conservació

La taula existent enrollment_fund_movement_provenance conté arestes CONSUMES
del consumidor a la seva font immediata. La suma de les arestes d'un consumidor
ha de ser exactament el seu import. La font ha de ser anterior en el ledger,
tenir la mateixa moneda, arribar a la inscripció consumidora i conservar
disponibilitat després dels altres consums actius. Una reversió invalida la font;
els consumidors revertits no gasten el romanent. Cicles, graf incomplet,
consum excessiu i profunditat excessiva bloquegen la confirmació.

Per a un traspàs, SOURCE_UUID_FACTURA delimita el que surt i
DESTINATION_UUID_FACTURA el que arriba. Per a una aplicació de saldo,
UUID_CREDIT i [CreditCompensationReceiptIdentity](../../../sif/src/Domain/CreditCompensationReceiptIdentity.php)
vinculen el COMPENSATION confirmat al crèdit: referència històrica igual al UUID
del crèdit o referència COMP derivada del crèdit i la K d'aplicació. El backing
CREDIT_CREATE ha de quadrar amb IMPORT_ORIGINAL i tenir procedència monetària.
Es contrasten també aplicacions confirmades, retorns de crèdit auditats i
disponible, per impedir que el mateix dret es gasti dues vegades.

La via UC028 exigeix CREDIT_COMPENSATION per a les assignacions de compensació,
i INVOICE_PAYMENT o INSTALLMENT_PAYMENT per als cobraments que financen el
retorn. És un filtre conservador d'aquesta via. El validador compartit accepta
altres strings de tipus i el builder de crèdit permet un valor explícit;
**aquesta llista no és un ENUM canònic general**. Les dades amb altres valors
requereixen conciliació explícita abans d'usar-les aquí, sense reescriptura ni
conversió automàtica.

La recursió prova la procedència; no debita de nou els ancestres. Exemple:
CHARGE 100 → traspàs 80 → traspàs 30 → devolució 10. Cada node conserva les seves
arestes de 80, 30 o 10; el nou consum és únicament 10 del lot actual. Si un lot
té diverses arrels, la prova del cas ha de cobrir el conjunt que el pot finançar.
No s'atribueix tot l'import al primer pagament de la llista.

També es concilien els REFUND previs de cada factura amb les seves sortides i
consums de crèdit. Un REFUND antic sense sortida, o amb REFUND_EXIT però arestes
absents/parcials, no pot deixar una disponibilitat fictícia per a un nou retorn.
Es rebutja la traça incompleta; no es reconstrueix dins de UC028.

## Dependència compartida demostrable

El repositori canònic
[EnrollmentFundMovementRepository](../../../sif/src/Repository/EnrollmentFundMovementRepository.php)
manté el guard EXTERNAL_ALLOCATION de la mateixa factura per a REFUND_EXIT.
ensureOriginConsumptionProvenance torna a validar també els consumidors
anteriors de la inscripció quan es crea un nou traspàs o crèdit.

Per tant, gravar una sortida indirecta saltant aquest guard deixaria una fila que
podria bloquejar una operació posterior legítima: traspàs 100 → retorn 10 →
crèdit de 90. El lot comprova la compatibilitat real amb el repositori compartit
després de registrar el journal COMPLETED i abans del terminal/COMMIT de la
mateixa transacció. Mentre el guard la rebutgi, el retorn indirecte acaba en
conflicte i es reverteixen els efectes econòmics; no es dona per confirmat.

**Owner identificat:** PR [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903),
oberta, head revisat 34b1f6907ce37698620e2a2b7a8b9590fe3537fe.
La incidència [#739](https://github.com/orgmeriemprismacat-del/verifactu/issues/739)
ja tracta aquesta frontera; no se n'obre una altra. No s'edita el repositori
compartit des d'aquest lot ni s'aprova una relaxació genèrica del guard.

La [proposta acotada per a l'owner](../../../tools/uc028/owner-handoff-903.patch)
és un adjunt documental **NO APLICAT**. Només reconeix una sortida ja existent
quan assertCompletedRefund valida el cas COMPLETED immutable, actor, entorn,
evidència, retorn confirmat, pla exacte i tota la procedència. Sense aquest cas
o amb PREVIEWED, conserva el rebuig. La proposta no habilita una nova assignació
indirecta des del writer genèric i necessita revisió/integració al front owner.
El blob compartit #903 revisat és dba44f416f728ae7948878738a4a38b66056f0d8;
la còpia temporal que incorpora només el hunk proposat és
f67067b419d7d3e52c92fa1db4ef21e0fc91d295. L'assaig d'aquesta còpia no modifica
la PR de l'owner ni el fitxer compartit del lot.

## Canvi de curs ordinari i dades que requereixen conciliació

El productor USOC actual aporta els dos scopes de factura. En canvi,
[CourseChangeEconomicExecutionService](../../../sif/src/Service/CourseChangeEconomicExecutionService.php)
de main crea el traspàs ordinari sense aquests scopes i el crèdit d'excés amb
HOLDER_TYPE=BILLING_PARTY. No es presenta això com un problema exclusivament
de dades antigues.

Hi ha correlació tècnica verificable: K UC071 amb UUID_EVENT, moviment econòmic
COMMITTED, DETAILS_JSON.execution amb UUID del moviment/crèdit, import,
inscripcions origen/destí i fase ECONOMIC completada. PREVIEW_JSON conserva la
factura única d'origen quan existeix; course_change_fiscal_effect VERIFIED pot
conservar factura original i reemesa amb evidència UC074/UC005.

Aquesta correlació acredita el productor i alguns vincles documentals. No és
un bridge general ja implementat de scopes, ni acredita el titular bancari:
preview.holder prové de l'input i billing_nif és receptor fiscal. No hi ha
ownership_basis, prova de titularitat o consentiment en la decisió del canvi
ordinari. No s'infereix una equivalència BILLING_PARTY/STUDENT → PERSON/ENTITY.

**Owner identificat de CommandService i EconomicExecutionService:** PR
[#927](https://github.com/orgmeriemprismacat-del/verifactu/pull/927), oberta,
head revisat 1753c435c067dd1785e5679d4e4717f8e1a0bbf1. Una eventual adaptació
del productor o un bridge amb evidència suficient s'ha de coordinar en aquest
front. L'absència de dades autoritatives es mostra com a conflicte, sense donar
per disponible un retorn que encara no té aquest vincle.

credit_balance.ESTAT és VARCHAR(20), no un ENUM SQL. Els writers revisats creen
ACTIVE i consumeixen a ACTIVE/USED. No s'ha trobat una definició canònica de
CANCELLED per a saldo monetari. La lectura d'un retorn ja provat conserva
l'estat actual separat i no torna a gastar-lo; una despesa nova exigeix ACTIVE.

## Procedència de dependències i verificació

Dependències materialitzades només per reproduir i revisar el checkout parcial;
no són fitxers nous del lot ni migracions executades:

| Font canònica | Blob a main revisat |
|---|---|
| CreditCompensationReceiptIdentity.php | d72e16f4393251667483a62d6a5dc1ddc104239b |
| CreditBalancePayloadBuilder.php | 5bcfdc83e797719b17fe415805673e92890b7926 |
| UsocCourseChangeFundTransferService.php | 25c76cb1ba3952289a03fe6ba82a63db6196d4a2 |
| EnrollmentFundTransferService.php | 61dc80d6c0f055235658a4e813d395c3a67b19fe |
| Core SQL 2026_06_02_000001 | 5576add8216fe877fd8f0b8e1500fea59c04aa6d |
| Provenance SQL 2026_10_08_000002 | e77140646599fa8dd66b52c4b02b3ec579505035 |
| Scope SQL 2026_10_26_000001 | a4a721582a0bc0f6545bbeee3048ac8bf466e80c |
| UC013, desbloqueig 26/10 | f5030bb0026ac03fb194b3e393f76a8f2bab5720 |
| UC029a, implementació 27/10 | db1b231262fc44948c25ecdc95fe9f40ca9a68fa |
| UC006/013, font de factura 10/10 | 29b3866b7d6d784c291b4dea2aaf4ef472c1dfd9 |

Fonts addicionals del productor ordinari revisades a la mateixa base:

| Font canònica | Blob a main revisat |
|---|---|
| CourseChangeCommandService.php | 731a89036109fe44f0b14239d4f5bf78ca2963e2 |
| CourseChangeEconomicExecutionService.php | 8ded7e14b245c5884da78066fe63e5d212caedc3 |
| CourseChangeRepository.php | dc9a86b321c8192997a2f17d1909c784507b8fbb |
| CourseChangePreviewService.php | dc152cf02c0b3d2718b699e7b8ba54a95036060e |
| CourseChangeTargetInvoiceBindingService.php | 0c42333abb3164221cb38aee957b09fa2c6aa617 |

**Revisió estàtica executada:** esquema, contractes, procedència, imports
parcials, frontera de replay compartit i possibles fonts CourseChange.

| Prova executada | Resultat i abast |
|---|---|
| [Workflow UC028](../../05-proves-i-evidencies/UC-028/2026-10-28-development/refund-workflow-no-db.txt) · [manifest](../../05-proves-i-evidencies/UC-028/2026-10-28-development/refund-workflow-manifest.json) | **44 PASS / 0 FAIL**. Classes reals de workflow, gateway, journal i procedència amb PDO simulat. Inclou dos traspassos parcials, diversos pagadors, crèdit transferit/aplicat, reversions, cicles, recuperació i rebuig del guard compartit amb rollback. Lint de les 11 peces del nucli: PASS. |
| [Reproductor de dependència compartida](../../../tools/uc028/tests/reproduce-shared-consumer-dependency.php) · [resultats](../../05-proves-i-evidencies/UC-028/2026-10-28-development/shared-consumer-dependency.json) | Control directe: **PASS**. Traspàs 100 → retorn 10 → crèdit 90: **FAIL reproduït, 409**, tant a main com al head #903. No hi ha COMMIT econòmic. La fixture històrica sense cas UC028 aprovat també continua rebutjada amb el candidat. |
| [Assaig del patch de l'owner](../../../tools/uc028/tests/test-owner-handoff-903.php) · [log](../../05-proves-i-evidencies/UC-028/2026-10-28-development/owner-handoff-903-no-db.txt) · [manifest](../../05-proves-i-evidencies/UC-028/2026-10-28-development/owner-handoff-903-manifest.json) | **52 PASS / 0 FAIL**, només a la còpia temporal identificada. Inclou el workflow real de retorn indirecte COMPLETED, crèdit posterior de 90 i replay; també retorn de crèdit aplicat i vuit rebutjos sense nou COMMIT per cas absent/PREVIEWED, hashes, pla, arestes, actor o rebut alterats. |

El primer assaig conserva dues expectatives de bloqueig compartit; el tercer
les substitueix per comprovacions explícites del comportament proposat. No se
sumen els recomptes com si fossin casos independents. La fixture positiva del
traspàs utilitza el verificador de signatura real amb una identitat efímera de
prova; ni aquesta identitat ni el PDO simulat acrediten l'autoritat d'un entorn
real. La revisió independent del hunk comprova que el retorn anticipat de les
arestes només es produeix després de verificar el cas i tots els efectes, i que
el guard existent es conserva quan falta aquesta prova.

**NO EXECUTAT en aquesta revisió:** MySQL amb dues connexions, locks i deadlocks
reals, migracions, dades del hosting, banc/TPV, SMTP, desplegament o flags.
Els registres fiscals i l'assessorament dels supòsits reals continuen pels seus
circuits independents.

**SUPERADA PER aquest addendum**, només en el lot propi: la limitació de lectura
de procedència UC028 a backing directe. Es conserva explícitament la dependència
del writer compartit i la manca de bridge de dades ordinàries descrites amunt.
