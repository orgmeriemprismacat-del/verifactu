# DEC-INTRA-FAC044-MULTIORIGEN-LOTS-COMPARTITS-2026-12-27-01

Data 27/12/2026. Abast de l'encàrrec acordat per Meriem: acabar Gestió de diners de Consulta alumne, incloent traspassos històrics i multiorigen, només en mode transitori, integrant main i sense activar flags. Desenvolupament tècnic del mateix acord [DEC-INTRA-FAC044-MULTIORIGEN-USOC-2026-12-27-01](DEC-INTRA-FAC044-MULTIORIGEN-USOC-2026-12-27-01.md). **SUPERADA PARCIALMENT** la restricció anterior de disjunció absoluta d'arrels, famílies i factures: només en els supòsits acreditats següents. No es modifica el criteri fiscal ni es dóna per autoritzada cap nova emissió.

## Implementat

- El multiorigen FAC044 conserva un sol destí, 2–10 orígens, autorització privada V1/V2 per fill, bloqueig de totes les famílies i ascendents, savepoint i projecció WEB únics. Les porcions residuals d'una mateixa arrel lògica acreditada poden sortir de matrícules diferents quan els lots actuals són diferents. El propietari natiu verifica el graf, cobrament, identitat fiscal original, disponibilitat, protecció i consentiment actual. El pare comprova igualtat de la identitat d'arrel (pagament, factura, línia, matrícula originals), unicitat de lot i coincidència exacta entre abast i manifest; el replay comprova que cap lot es consumeixi en dos fills.
- Dos orígens PACK/GRUP amb mateix IDPAG només si el cens natiu de membres i edicions és exactament igual. El destí és extern a la família i conserva la seva autorització. La projecció admet múltiples files de dèbit del mateix IDPAG amb cens complet coincident, CAS individual de PAGAMENT i PREPARE/ACK conjunt. Cada germà no afectat té una dependència determinista sobre el primer membre afectat; no s'afegeixen dependències als membres que ja tenen PREPARE/ACK propi. Es manté el rebuig de coincidència de família en traspassos directes individuals, destí intern o devolució amb IDPAG duplicat.
- Una factura comuna d'origen només es pot compartir amb V1 lliure, lots directes de membres de la mateixa família i línies fiscals individuals diferents, acreditades pel propietari existent. No s'admet una mateixa línia de membre, factura rectificada, línia agrupada UC004 o compensació entrant compartint document d'origen entre fills. La proposta detecta la repetició de lot/document incompatible abans de demanar signatura.
- Els límits acumulats de factura de destí i obligació comercial no canvien. No es creen saldos, moneders, pagaments, ni documents fiscals nous. No es relaxen les guardes de transacció #2460 ni es modifica cap vista, ACL, configuració o flag.

Alternatives descartades: eliminar les guardes d'IDPAG o arrel sense comprovar cens, confondre porció amb cobrament complet, reassignar fons d'entitat USOC a l'alumne, reutilitzar una rectificativa en dos fills o emetre V3 dins del savepoint monetari. Els documents fiscals V2 han de seguir disjunts quan la mateixa factura necessita una rectificació o compensació coordinada.

## Provat localment (PHP WASM)

- student-wallet-multi-origin-no-db.php: 53 comprovacions (arrel comuna, lots repetits, identitat divergent, capacitats, família, línies independents, destí intern impedit, recuperació i dependències).
- student-wallet-direct-transfer-sqlite.php: 212 comprovacions, incloent el PREPARE/ACK de membres amb un mateix IDPAG i el bloqueig del germà no afectat fins a l'ACK complet.
- fac044-shared-family-projection-no-db.php, refund-projection-baseline-no-db.php (14), pending-refund-projection-handoff-no-db.php (17), fac044-wallet-native-fiscal-producer-no-db.php (42): PASS.
- Sintaxi PHP dels fitxers canviats i git diff --check.

Aquestes proves són de contractes i journal local, no moviments ni emissions fiscals reals. DEV (HTTP, MySQL SIF/WEB, ACL, regressió visual i concurrència real), PRE i PROD: NV. No desplegat.

## Pendents reals (NO GO funcional complet)

- Propietari monetari lliure d'entitat USOC (compte de factura, no atribució a saldo alumne), productor de nova F1 d'alumne sense rebut natiu preexistent i reassignació automàtica de quota d'entitat des de rectificativa. La F1 d'entitat UC086 ja està connectada en el supòsit existent; no representa aquests tres fluxos.
- Preparació fiscal V3 coordinada multiorigen, incloent documents d'origen compartits que requereixen rectificatives / compensacions o línies agrupades, sense doble emissió i amb recuperació del checkpoint fiscal independent. No activar ni substituir els propietaris actuals.
- Verificació física a DEV de tots els fluxos esmentats i de les guardes FAC044.
