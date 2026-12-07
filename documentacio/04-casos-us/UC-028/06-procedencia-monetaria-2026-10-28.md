# UC-028 · Procedència monetària, recuperació i frontera compartida

**VIGÈNCIA — SUPERADA PER [dossier 07](07-tancament-desenvolupament-2026-10-28.md):** la proposta de 14 línies «NO APLICADA» d'aquest text ara és codi publicat al front #903 i extret selectivament a #1390. La incidència independent de CREDIT_CREATE d'UC071 sense scopes continua a #739/#927; no s'ha relaxat.

**Data:** 28/10/2026. **Base revisada:** main
ebc252d5fbe687741405b14262c1feddb821b272. El codi UC028 d'aquest lot és
candidat de la PR #1390; no es considera integrat ni desplegat.
La revisió final del front ha contrastat també main
e81663f6bbb10e00414387eda3bda74c0c562bf8: els quatre commits posteriors de
UC128 no canvien les dependències de codi UC028. Les proves següents continuen
fixades al codi i als manifests indicats, sense atribuir-les a un desplegament.
La continuació de productors ha revalidat després main
94a80d08f6ea42491c2eeb2452df22e2c1f03a6f: el
[registre del contrast](../../05-proves-i-evidencies/UC-028/2026-10-28-development/main-refresh-producer-bindings.json)
comprova 82 rutes de dependències sense canvis respecte del tall contrastat.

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
| [RefundRegistrationCourseChangeBinding](../../../sif/src/Service/RefundRegistrationCourseChangeBinding.php) | Corrobora en lectura el productor UC071, deriva scopes virtuals de factura i identifica crèdits BILLING_PARTY concrets; la titularitat econòmica necessita la prova signada independent. |
| [RefundRegistrationCancellationBinding](../../../sif/src/Service/RefundRegistrationCancellationBinding.php) | Corrobora el cas ordinari UC027/072, la seva última revisió aprovada i els efectes físics; identifica crèdits CANCELLATION i traspassos COMPENSATE sense editar els productors. |

| Variant | Comportament del lot sobre main revisat |
|---|---|
| Fons directes EXTERNAL_ALLOCATION, factura i inscripció acreditades | Registre REFUND i sortides quantitatives; manteniment del guard de factura/pagador. |
| Crèdit monetari disponible, amb backing directe | Consum del saldo disponible i REFUND, sense segon REFUND_EXIT sobre els diners ja retirats de la inscripció. |
| Crèdit disponible amb backing per traspassos amb scopes o compensacions de crèdit monetari | Traça recursiva fins als CHARGE acreditats; mateixa frontera de consum del crèdit, sense tornar a consumir ancestres. |
| Diners actualment atribuïts per INTERNAL_TRANSFER amb scopes | Procedència llegible i comprovable; el registre de REFUND_EXIT continua bloquejat mentre el repositori compartit rebutgi aquesta sortida autoritzada. |
| Diners actualment atribuïts per COMPENSATION_ALLOCATION monetària | Mateixa dependència de compatibilitat compartida del REFUND_EXIT indirecte. |
| Traspàs ordinari UC071 sense columnes de scope, amb productor i efecte fiscal corroborats | El lector propi deriva els scopes sense canviar el ledger; persisteix el bloqueig compartit #903 de qualsevol REFUND_EXIT indirecte. |
| Crèdit BILLING_PARTY creat per UC071, disponible o intermedi d'una compensació | El lector corrobora el crèdit exacte i exigeix un dret signat sobre el seu UUID. La coincidència de NIF fiscal no autoritza el retorn. |
| Crèdit BILLING_PARTY creat per CANCELLATION, disponible o intermedi d'una compensació | Mateixa exigència de dret signat sobre el UUID exacte, amb cas, revisió, decisió, esdeveniments i sortida CREDIT_CREATE corroborats. Un saldo disponible es consumeix sense repetir la sortida de fons. |
| Traspàs CANCEL\|…\|COMPENSATE sense scopes | El lector només deriva el destí si hi ha una factura normal emesa amb vinculació canònica inequívoca a la inscripció de destí, resolta sense usar la factura demanada. El REFUND_EXIT indirecte conserva el bloqueig #903. |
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

La continuació aporta també una
[proposta contra el main revisat](../../../tools/uc028/owner-handoff-903-main.patch),
igualment **NO APLICADA**. Conserva les millores de scopes de main i afegeix
només el reconeixement del cas complet ja provat. El blob compartit de base és
2f11eb5ad5c4a9cbc4e9aa67749afb0614e7a3d5; la còpia temporal amb aquest hunk
és 20ba6e18edf8d7678cae4e45aa379731df1dba90. No s'intercanvien aquests dos
assaigs ni es presenta el candidat temporal com a codi integrat.

El control final sobre main preserva també un límit anterior: crear crèdit a
partir d'un traspàs UC071 físicament sense scopes ja es rebutja amb 409 pel
filtre scopedCredit, **abans que existeixi cap REFUND**. És una frontera dels
consumidors/productor #739/#927, separada del reconeixement de sortides UC028.
La proposta de 14 línies no modifica aquest filtre. El positiu
traspàs 100 → retorn 10 → crèdit 90 correspon a un traspàs amb scopes; no
demostra el mateix resultat per a un traspàs ordinari sense scopes.

## Continuació additiva: productor ordinari UC071

El productor USOC actual aporta els dos scopes de factura. En canvi,
[CourseChangeEconomicExecutionService](../../../sif/src/Service/CourseChangeEconomicExecutionService.php)
de main crea el traspàs ordinari sense aquests scopes i el crèdit d'excés amb
HOLDER_TYPE=BILLING_PARTY. El tall inicial de 44/52 proves identificava aquest
productor com una dependència encara no resolta. **Aquesta limitació de lectura
és SUPERADA PER la continuació UC071 d'aquest addendum**, en els supòsits amb
prova suficient descrits a continuació. Els productors compartits no s'editen.

Hi ha correlació tècnica verificable: K UC071 amb UUID_EVENT, moviment econòmic
COMMITTED, DETAILS_JSON.execution amb UUID del moviment/crèdit, import,
inscripcions origen/destí i fase ECONOMIC completada. PREVIEW_JSON conserva la
factura única d'origen quan existeix; course_change_fiscal_effect VERIFIED pot
conservar factura original i reemesa amb evidència UC074/UC005.

El lector propi exigeix que concordin cas, preview, decisió, pla complet,
moviments COMMITTED, fase ECONOMIC COMPLETED, execució del ledger i esdeveniment
operacional referenciat. Comprova K, UUID, inscripcions, imports, correlació,
factura original i cardinalitat; rebutja duplicitats, contradiccions, fonts
revertides i història incompleta. La progressió acadèmica posterior no reescriu
la prova econòmica. Les lectures utilitzen la transacció i els errors SQL
comprovats de UC028.

Els scopes de traspàs deriven dels registres, sense usar la factura sol·licitada
com a font d'autoritat:

| Efecte UC071 conservat | Scope virtual de destí |
|---|---|
| RECTIFY_AND_REISSUE | Factura reemesa exacta del fiscal_effect VERIFIED, concordant amb fase FISCAL, decisió UC074, terminal UC005 i factura emesa normal de l'import confirmat. |
| NONE / SAME_SERVICE_AND_AMOUNT | Factura original, després de reexecutar el classificador canònic amb les dades congelades: mateix servei, factura emesa, delta zero i NO_EFFECT auditat. No exigeix fabricar una relació de factura que el productor no crea. |
| RECTIFY_DIFFERENCE / AMOUNT_CHANGED | Factura original, amb el mateix servei, delta no nul revalidat pel classificador i rectificació VERIFIED vinculada als terminals UC074/UC005 exactes. |
| Snapshot fiscal incomplet, canvi de servei contradictori, relacions existents ambigües o imports incoherents | Conflicte; no es deriva un scope per semblança de NIF o import. |

Les relacions de destí que ja existeixen també es contrasten; no poden salvar
una decisió fiscal contradictòria. Revalidar el classificador és lectura d'una
decisió existent, no emissió ni nova aprovació fiscal. No s'equipara el TOTAL
facial d'una rectificativa amb el delta: el càlcul canònic distingeix els modes
DIFERENCIES i SUBSTITUCIO.

La identitat BILLING_PARTY es contrasta amb el snapshot i la K del crèdit creat
per UC071, inclosa la sortida CREDIT_CREATE exacta. Aquest contrast només
corrobora el registre legacy. preview.holder prové de l'input i billing_nif
és receptor fiscal; cap dels dos acredita el dret de retorn. No s'infereix una
equivalència BILLING_PARTY/STUDENT → PERSON/ENTITY.

Per al saldo retornat directament, l'assignació signada identifica
uuid_credit, titular econòmic, prova de dret i consentiment quan correspon.
Per a un crèdit intermedi d'una compensació, el camp signat opcional
credit_ownership_bindings identifica cada UUID de crèdit concret amb el mateix
titular de la part i la seva pròpia prova de dret/consentiment. Un comprovant de
devolució bancària no substitueix la prova del dret sobre el crèdit. Els documents
anteriors sense aquest camp es verifiquen sense afegir-hi defaults ni canviar-ne
la identitat. Es mantenen els límits de 50 bindings per part i 100 per document.

Un lot íntegrament aliè conserva la integritat econòmica comprovada i no es
consumeix. No s'exigeix al nou pagador un dret sobre aquell crèdit aliè: primer
s'exclouen les arrels totalment alienes i després s'exigeix l'autorització dels
crèdits que financen el retorn. Un lot mixt continua requerint totes les arrels
acreditades.

### JSON, hashes i límit de la prova

L'esquema canònic desa els snapshots operacionals en columnes JSON. MySQL
[normalitza espais i ordenació de claus](https://dev.mysql.com/doc/refman/8.0/en/json.html#json-normalization),
mentre que el hash legacy del productor es va calcular abans de desar-los.
El lector no afirma reconstruir aquells bytes: conserva el hash legacy com a
metadada, corrobora semànticament els registres persistits i congela el contingut
rellegit amb hashes canònics propis. La prova publicada no duplica noms fiscals
ni snapshots complets. No s'afirma protecció davant una reescriptura coordinada
de totes les fonts i auditories per un administrador de la BD.

**Owner identificat de CommandService i EconomicExecutionService:** PR
[#927](https://github.com/orgmeriemprismacat-del/verifactu/pull/927), oberta,
head revisat 1753c435c067dd1785e5679d4e4717f8e1a0bbf1. El lector additiu UC028
no modifica aquests fitxers ni dona per integrada feina d'aquesta PR.
L'absència de dades autoritatives es mostra com a conflicte, sense donar per
disponible un retorn que encara no té aquest vincle.

La revisió posterior dels productors ha identificat també CANCELLATION:
EnrollmentCancellationExecutionService crea crèdits BILLING_PARTY i traspassos
CANCEL|…|COMPENSATE. El tall UC071 els havia identificat com a pendent de codi
específic. **Aquesta absència de lector és SUPERADA PER la continuació
CANCELLATION descrita a continuació**; no s'havia classificat com a mera dada
antiga ni com a part del bloqueig #903.

credit_balance.ESTAT és VARCHAR(20), no un ENUM SQL. Els writers revisats creen
ACTIVE i consumeixen a ACTIVE/USED. No s'ha trobat una definició canònica de
CANCELLED per a saldo monetari. La lectura d'un retorn ja provat conserva
l'estat actual separat i no torna a gastar-lo; una despesa nova exigeix ACTIVE.

## Continuació additiva: baixa ordinària UC027/072

El lector CANCELLATION és una peça UC028 de lectura amb transacció activa i
consultes bloquejades comprovades. No crea ni modifica un cas de baixa, una
factura, una relació o un crèdit. Les K exactes CANCEL|requestId|CREDIT i
CANCEL|requestId|COMPENSATE lliguen el registre al REQUEST_ID de
enrollment_cancellation_case. El seu UUID_CASE, inscripció, actor, motiu i
correlació CANCELLATION|requestId han de concordar amb els altres registres.

S'exigeix un estat posterior a la resolució econòmica/fiscal, una única última
revisió aprovada i la identitat de totes les revisions anteriors. Es torna a
executar EnrollmentCancellationDecisionValidator sobre el snapshot congelat,
es compara tot el resultat normalitzat i es recalcula el DECISION_HASH amb la
serialització del productor. La decisió normalitzada és plana; un camp complex
corromput es rebutja abans dels casts del validador legacy. REQUEST_HASH i
SNAPSHOT_HASH continuen com a metadades del productor: no s'afirma recuperar els
bytes previs a la normalització MySQL. El contingut canònic queda congelat.

La factura d'origen deriva de l'única arrel fiscal del snapshot. El lector
contrasta la factura emesa, les còpies de snapshot/decisió/resultat a l'operació
ENROLLMENT_CANCELLATION, el resultat de la revisió aprovada i
enrollment_cancellation_event. No accepta una operació amb un altre actor,
factura, inscripció, correlació, decisió o UUID de crèdit/devolució.

Per a una decisió parcial es valida cada import positiu amb el seu efecte
físic, no només el crèdit que es vol retornar: crèdit i CREDIT_CREATE;
INTERNAL_TRANSFER de compensació; REFUND confirmat, assignació exacta i
REFUND_EXIT; o NON_RETURN_EXIT. L'import de cada part ha de coincidir amb la
decisió, la K i la inscripció d'origen. No s'atribueix al crèdit parcial tot el
saldo inicial. Es rebutgen contraparts absents, canviades, duplicades o
revertides. Un pagament parcial reconciliat amb un rebut preexistent pot
conservar la K original del pagament; la K de la decisió, el rebut i la sortida
canònica han de continuar concordant.

HOLDER_TYPE=BILLING_PARTY continua sent una etiqueta del productor. El nom i
NIF es comparen amb el snapshot per detectar substitucions; no autoritzen el
retorn. Aquest productor exigeix nom per crear crèdit però admet NIF buit: es
conserva l'equivalència exacta entre el string buit del snapshot i el NULL
canònic de factura/crèdit. La persona o entitat econòmica prové exclusivament del
dret signat sobre el UUID del crèdit, directament a la part o a
credit_ownership_bindings. No hi ha un àlies global BILLING_PARTY, OTHER o
STUDENT. La integritat del lot aliè es comprova abans d'excloure'l; l'actor del
retorn no ha d'aportar drets sobre crèdits íntegrament aliens que no consumeix.

### Destí d'una compensació

El productor de baixa no conserva una factura de destí dins la decisió.
Per això el lector consulta la inscripció de destí **sense rebre la factura
sol·licitada com a criteri**. Es requereix una única factura normal emesa
(número, data i estat ISSUED/RECTIFIED), vinculada per línia INSCRIPCIO o per
fact_rels amb ID_FACTURA_LINIA real de la mateixa factura. Diverses línies de la
mateixa factura conserven un únic scope. Dues factures candidates, una relació
òrfena/contradictòria o l'absència de vinculació acaben en conflicte.

No es dedueix la factura a partir del NIF, l'import, la proximitat temporal o la
factura d'origen. Si falta el vincle, cal la dada o decisió autoritativa pel seu
circuit; el lector no el fabrica ni escriu fact_rels. Aquest límit de dades
segueix separat del bloqueig de codi #903 dels consumidors compartits.

### Frontera fiscal del productor

El lector executa els guards canònics CancellationNoFiscalEffectEvidenceGuard i
CancellationRectificationEvidenceGuard. RECTIFICATION_COMPLETED necessita
classificació UC074 de la factura original, relació exacta amb la rectificativa
emesa i coincidència de tipus R1/R3/R4, sèrie R i mode DIFERENCIES/SUBSTITUCIO.
No es compara el TOTAL facial de la rectificativa amb l'import retornat ni es
reinterpreta la decisió fiscal per concedir drets econòmics.

Els positius del productor de baixa en aquesta continuació utilitzen
RECTIFICATION_COMPLETED i una rectificativa SUBSTITUCIO amb TOTAL positiu,
segons les formes que el codi canònic admet. L'emissió fiscal UC005 no s'executa
en aquestes proves. **NO_FISCAL_EFFECT no es dona per produït**: el guard vigent
exigeix una classificació distinta i lligada a la font; una aprovació de
RECTIFICATION no la substitueix. La suite manté aquesta contradicció com a
rebuig i no fabrica una aprovació fiscal per fer passar el recorregut.

La lectura del productor ha detectat una altra limitació actual:
EnrollmentCancellationSnapshotService analitza els TOTAL de la família fiscal
amb un parser no negatiu. Una rectificativa negativa pot impedir produir un
snapshot nou. ManualRectificationPayloadBuilder també rebutja TOTAL zero; no
s'utilitza un zero fictici per salvar aquesta frontera. El lector UC028 pot
consumir un cas ja vàlid que conservi una rectificativa negativa, però aquesta
prova de lectura **no acredita que el productor actual pugui generar-lo**.
No es modifica fiscalitat ni el productor per tancar l'etiqueta de UC028.

La [cerca acotada de propietat del SnapshotService](../../05-proves-i-evidencies/UC-028/2026-10-28-development/cancellation-snapshot-owner-review.json)
no ha localitzat el fitxer a #905, #908, #1337, #1338, #1313 ni #1296; no és una
nova revisió exhaustiva de totes les PR. #905 sí porta ExecutionService i el
guard de devolucions Redsys, amb head revisat
35a2034ca0f7aedef40b892c0a2b28eb3ed9e9b0. No s'atribueix a #905 la propietat
del SnapshotService per associació; resta pendent de determinar globalment.

## Recuperació i prova immutable després del COMMIT

El snapshot de previsualització conté disponibilitat mutable i no es reutilitza
com a hash global després de consumir diners. La verificació dels efectes
registrats calcula source_binding_hashes només per als vincles de productor que
financen cada part del retorn. El journal COMPLETED conserva aquest mapa abans
de la comprovació compartida i del COMMIT. En replay, compositor i helper del
patch compartit, el mapa rellegit ha de coincidir amb l'immutable del cas.

Això detecta també una alteració coherent del productor entre diverses còpies
persistides després del retorn: no n'hi ha prou que les còpies noves concordin
entre si. La progressió acadèmica/comunicació i el saldo o estat actual del
crèdit queden separats; no poden concedir una nova sortida ni invalidar per si
mateixos el consum monetari ja provat. Els vincles d'antics retorns aliens no
s'afegeixen al mapa del cas nou. El límit davant una reescriptura coordinada de
totes les fonts **i del mateix journal UC028** per un administrador continua
declarat; no es presenta el hash com una signatura independent de la BD.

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
| CourseChangeImpactClassifier.php | e52114a6c64b20e34d8bcff033cd03654785bcd2 |
| RectificationFiscalEffectCalculator.php | 98ae518156c4bb218db976765c436c391ec5767e |
| Audit SQL 2026_09_15_000003 | 7853919c63bbe39d712ffb715c89f1283badbdd9 |
| EnrollmentCancellationExecutionService.php | d3fb92509ec6df3568895dea9317480e558b7fff |
| EnrollmentCancellationCaseRepository.php | c2d29732256289ceb5cb19b7d2a0fa6e62a5919d |
| EnrollmentCancellationEventRepository.php | 43c1f0690ed7b42422d800a892b701cc5fafd0a0 |
| EnrollmentCancellationSnapshotService.php | 0f7e4bc4d1dac89eb49b478a2039da8260f68293 |
| EnrollmentCancellationFundReconciliationService.php | bacd9494d958535c09d72118bff9b29d4f20d8d4 |
| EnrollmentCancellationDecisionValidator.php | b01c79beee50f56b9ecc347253a5c6a76e990a9d |
| CancellationNoFiscalEffectEvidenceGuard.php | 3e5dadf4fe423c83144ac937e61478dffe765913 |
| CancellationRectificationEvidenceGuard.php | 7515820aa03d9f11b883606b58aadce3880e2a33 |
| ManualRectificationPayloadBuilder.php | 4d362803e3a07c6bf4c96b3bea9215f755df5d9b |

**Revisió estàtica executada:** esquema, contractes, procedència, imports
parcials, frontera de replay compartit i productors CourseChange/Cancellation.

### Tall inicial, preservat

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

### Continuació UC071, amb evidències noves

| Prova executada | Resultat i abast |
|---|---|
| [Binding UC071](../../05-proves-i-evidencies/UC-028/2026-10-28-development/refund-binding-course-change-no-db.txt) · [manifest](../../05-proves-i-evidencies/UC-028/2026-10-28-development/refund-binding-course-change-manifest.json) | **42 PASS / 0 FAIL** i lint 5/5. Lector productiu, classificador i planner canònics; persistència UC071 sintètica amb PDO simulat. Reemissió, factura conservada amb o sense delta, tuples contradictoris, JSON normalitzat i titular independent del receptor fiscal. |
| [Workflow amb UC071](../../05-proves-i-evidencies/UC-028/2026-10-28-development/refund-workflow-course-change-no-db.txt) · [manifest](../../05-proves-i-evidencies/UC-028/2026-10-28-development/refund-workflow-course-change-manifest.json) | **52 PASS / 0 FAIL** i lint 13/13. Inclou les 44 proves inicials i vuit noves. Invoca executeTransfer/executeCredit reals i els repositoris monetaris; simula la persistència fiscal/acadèmica. Inclou dret sobre crèdit intermedi amb Sodium real, lot aliè intacte, drift, replay i rollback per #903. |

El lector UC071 d'aquest tall és el blob
a2297a43bbc4611c038b8fdcfff46e222cfa98f5. Les proves no executen una petició
UC071 completa ni els executors fiscals UC074/UC005. El recompte nou de 52
workflow no s'afegeix als 44 anteriors. Tampoc és el recompte de 52 de l'assaig
inicial del patch #903: són talls i recorreguts diferents, conservats en fitxers
separats. Aquest tall és intermedi; la continuació següent fixa la recuperació
davant drift coherent dels bindings després del COMMIT i el lector CANCELLATION.

### Recuperació i lector CANCELLATION

| Prova executada | Resultat i abast |
|---|---|
| [Workflow UC071 amb replay immutable](../../05-proves-i-evidencies/UC-028/2026-10-28-development/refund-workflow-course-change-replay-no-db.txt) · [manifest](../../05-proves-i-evidencies/UC-028/2026-10-28-development/refund-workflow-course-change-replay-manifest.json) | **54 PASS / 0 FAIL** i lint 13/13. Conserva el tall 52 i afegeix comprovacions de drift coherent després del COMMIT i independència del mapa respecte dels retorns aliens. La verificació central s'utilitza també pel consumidor de notificacions i el helper del patch compartit. |
| [Binding CANCELLATION](../../05-proves-i-evidencies/UC-028/2026-10-28-development/refund-binding-cancellation-no-db.txt) · [manifest](../../05-proves-i-evidencies/UC-028/2026-10-28-development/refund-binding-cancellation-manifest.json) | **41 PASS / 0 FAIL** i lint 5/5. Lector productiu amb DecisionValidator i guards fiscals exactes de main, PDO i persistència sintètics. Crèdit parcial, quatre efectes físics, dret signat sobre UUID, NIF nul, JSON normalitzat, revisió aprovada, target inequívoc i rebutjos de dades contradictòries. No executa el productor fiscal ni una petició UC027 completa. |
| [Workflow amb els dos productors](../../05-proves-i-evidencies/UC-028/2026-10-28-development/refund-workflow-producer-bindings-no-db.txt) · [manifest](../../05-proves-i-evidencies/UC-028/2026-10-28-development/refund-workflow-producer-bindings-manifest.json) · [lint](../../05-proves-i-evidencies/UC-028/2026-10-28-development/refund-workflow-producer-bindings-lint.txt) | **61 PASS / 0 FAIL**, lint 15/15. Conserva 54 proves i afegeix sis integracions CANCELLATION i una regressió del helper sobre claims de rebut. Executa begin/attachSnapshot/recordDecision, SnapshotService.resolve, executeInTransaction i repositoris monetaris/operatius reals amb PDO simulat. Crèdit disponible i replay sense segon fund exit, barreja de crèdit i diners directes amb un REFUND i rollback conjunt, compensació, drets intermedis, lot aliè intacte i bloqueig #903. |
| [Assaig final MAIN + hunk documental](../../05-proves-i-evidencies/UC-028/2026-10-28-development/owner-handoff-903-main-producer-bindings-no-db.txt) · [manifest](../../05-proves-i-evidencies/UC-028/2026-10-28-development/owner-handoff-903-main-producer-bindings-manifest.json) | **72 PASS / 0 FAIL**, còpia temporal 20ba6e18… i nucli 61 congelat. Inclou traspàs amb scopes → retorn → crèdit 90; confirmació, replay i helper de traspassos/crèdits aplicats UC071 i CANCELLATION amb signatura real efímera. Sis expectatives de bloqueig del nucli es substitueixen per comprovacions del candidat. No s'ha aplicat el hunk al repositori ni a la PR de l'owner. |
| [Control anterior al REFUND sobre main](../../05-proves-i-evidencies/UC-028/2026-10-28-development/unscoped-course-credit-producer-bindings-no-db.txt) · [manifest](../../05-proves-i-evidencies/UC-028/2026-10-28-development/unscoped-course-credit-producer-bindings-manifest.json) | **1 PASS / 0 FAIL del control**, amb **409 esperat**: main scopedCredit rebutja crear crèdit des d'un traspàs UC071 físicament sense scopes, sense cap REFUND previ. No hi ha COMMIT addicional; el rollback conserva l'estat. Aquesta limitació preexistent queda preservada pel candidat MAIN. |

La revisió independent del lector CANCELLATION i de les seves proves no ha
trobat un bypass material després de corregir l'etiqueta fiscal nullable, la
moneda llegida al ledger (payment_transaction no té MONEDA), la precisió de la
data i el rebuig de decisions corrompudes abans dels casts legacy. Les revisions
estàtiques no se sumen als PASS del runner. El detall de classes, blobs,
dependències i límits de cada tall és als manifests corresponents.

La [regressió del helper abans de corregir-lo](../../05-proves-i-evidencies/UC-028/2026-10-28-development/refund-workflow-claim-helper-baseline.txt)
conserva el FAIL reproduït: el helper podia donar per aprovat un cas complet
sense el claim del rebut. La delegació final a verifyCompletedResult comprova
també claims de proveïdor i banc; absència o propietari aliè es rebutgen sense
escriure diners. La revisió independent del nucli final confirma que aquest
camí és de lectura i no entra recursivament al writer compartit.

En les sis integracions CANCELLATION, els registres fiscals
RECTIFICATION_COMPLETED/SUBSTITUCIO 50.00 són dades de prova. L'aplicació d'un
crèdit a una tercera factura també es representa com a persistència existent;
el productor executat és el que crea el crèdit i el seu cas de baixa. No es diu
que s'hagin executat UC005, UC074, acadèmia, la UI/API completa de baixa o el
writer d'aquella aplicació de crèdit. Els recomptes 44, 52, 54, 61 i 72 són
talls solapats, no es sumen com a proves independents.

**NO EXECUTAT en aquesta revisió:** MySQL amb dues connexions, locks i deadlocks
reals, migracions, dades del hosting, banc/TPV, SMTP, desplegament o flags.
Els registres fiscals i l'assessorament dels supòsits reals continuen pels seus
circuits independents.

**SUPERADA PER aquest addendum**, només en el lot propi: la limitació de lectura
de procedència UC028 a backing directe i, per la continuació UC071, l'absència
del seu lector corroborat. Es conserven la dependència del writer compartit,
els supòsits sense prova suficient i els límits fiscals del productor
CANCELLATION indicats. La incorporació del seu lector no reclassifica aquests
límits com a verificacions d'entorn ni acredita l'emissió fiscal d'una baixa.
