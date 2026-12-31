# UC071 · Auditoria integral 31/12/2026 — V9.33 DEV / V9.34 main

AL-010 i AL-011. Revisió només de lectura, sense canvis de criteri. Tall de codi `758cd220c305c0d0aceb524328ae6f276c9fa25a`, V9.34 (#3014). Base documental reconciliada `328162403a3aa78ddaabc3c179c172f73240903c`: incorpora AL-021 i AL-002 (#3021 / #3022), preservant els canvis concurrents. Sobre el main nou s'han contrastat els dos fitxers compartits de Consulta alumne a SHA exacte i s'han reexecutat `course-change-native-runtime-no-db.cjs`, `course-change-v9-read-review.cjs` i `refund-course-change-link-no-dom.cjs` amb PASS. La referència UC071 es manté V9.34. S'ha comprovat la identificació SHA dels blobs recuperats. No es pressuposa una instal·lació completa del repositori.

## Acords i límits

DEC-INTRA-CANVI-V9-PARITAT-2026-12-28-01, DEC-INTRA-UC071-WEB-REUSE-2026-12-30-01, DEC-INTRA-UC071-NOTICE-OWNER-2026-12-30-01, DEC-INTRA-TABLE-OWNERSHIP-2026-12-28-01 i DEC-FAC044-UC071-PREPARACIO-ACK-GRAF-2026-12-27-01. Mode transitori, cap saldo o moneder, IDPAG i ascendència dels diners, titular autoritzat, reserva pròpia de devolució V5, perfil WEB/INTRA existents, propietaris SIF/PAY/FAC044 i plantilles originals. Cap consentiment addicional fictici ni acreditació substitutiva.

## DEV real (lectura i revisió, no confirmació)

L'actiu referenciat és `alumnes-canvi-curs.js?ver=9.33-uc071-runtime`, NO V9.34. No acredita tot el PHP efectiu ni release PAY. Accés autenticada a Consulta alumne; no es publiquen dades d'identitat.

| Cas | Revisió observada |
|---|---|
| CNV març → MED febrer 2027, despeses | Origen 80 €, 0 € pagats, destí 80 € + 20 € gestió = 100 € pendents, 80/20 separats. Historial disponible, tarifa d'alumne, factura prèvia detectada i possible rectificació 80 € + nova 100 € només com a simulació. PAY 100 € previst, Moodle NV, correu previsualitzat. En revisió, **Confirma el canvi habilitat**; avisa que desa la sol·licitud i falten bloquejos independents PAY/SIF i cobertura fiscal. |
| MICRO febrer → MED febrer 2027, primer canvi | Origen 56 €, 10 € pagats WEB en fraccions, 46 € pendents; destí 72 €, 10 € de traspàs previst i 62 € pendents. Botó Continuar i revisió funcionen, confirmació **desactivada** per evidències econòmiques i de devolució no verificades. No es confon WEB amb cobrament acreditat SIF. |
| GUST gener → ALBUM febrer (revisió ja oberta, no reexecutada) | 72 € + 20 € = 92 € pendents; bloqueig d'evidències econòmiques i de devolució. |

Cap INSERT de sol·licitud, pagament, rectificativa/F1, baixa/alta, correu, efecte Moodle, migració o desplegament executat. Confirmació elegible no significa execució. No s'han vist els antics errors d'historial/avís en els dos casos reconsultats.

## Proves locals a main, amb fitxers obtinguts a SHA fix

8/10 suites UC071 dedicades PASS:
- `intranet/tests/course-change-native-runtime-no-db.cjs`
- `intranet/tests/course-change-reuse-web-scope.cjs` (11 DML WEB + 2 INTRA i lock del resguard).
- `intranet/tests/course-change-v9-partition.cjs` (particions, historial, ajust, despeses primer curs, treball fiscal staged, excés/reserva).
- `intranet/tests/course-change-v9-read-review.cjs` (fixtures controlador, revisió, historial, atribució econòmica, múltiples factures, Moodle, PDF i reintents).
- `sif/tests/course-change-invoice-draft-wiring-no-db.cjs`
- `sif/tests/course-change-native-preparation-no-db.cjs`
- `sif/tests/course-change-notice-release-no-db.cjs` (18 fitxers i guàrdia de sobreescriptura).
- `sif/tests/course-change-preparation-publisher-no-db.cjs`

`node --check intranet/public/js/alumnes-canvi-curs.js` PASS. Altres suites relacionades: `refund-course-change-link-no-dom.cjs` i `test-uc013-course-change-ui.cjs` (26 assercions) PASS. `test-uc013-course-change-fiscal-ui.cjs` FAIL ENOENT: ruta antiga `intranet/js/alumnes-usoc-canvi-curs-fiscal.js`; main només té `intranet/public/js/alumnes-usoc-canvi-curs-fiscal.js`. No equival a un error fiscal del runtime UC071.

Dues regressions UC071 no verdes, reproduïdes amb les dependències exactes:
1. `sif/tests/course-change-edition-fence-no-db.cjs`: espera `$sessionHeld=$held` (línia 27), però l'owner actual fa `$sessionHeld=array_merge($held,$borrowed)` (línia 97) perquè reconeix locks WEB ja adquirits per l'outer adapter. El codi manté la verificació dels locks de les edicions, lease i abans del CAS d'intent; cal actualitzar/validar l'ordre del test amb els camins normal i fiscal natiu i verificar concurrència MySQL. No es conclou que el lock estigui suprimit.
2. `sif/tests/course-change-qualified-writer-no-db.cjs`: assert d'igualtat byte a byte falla per `intranet/app/TransitionalDedicatedWebWriter.php` versus SIF. WEB/SIF/mirall checkout coincideixen entre ells, INTRA divergeix amb les decisions explícites de reutilització de WEB (UC071, certificats i administració d'alumnes). Cal reconciliar el contracte del test i protegir el comportament independent per propietari, sense restaurar el mirall a costa dels acords ni relaxar els grants.

Les proves són Node (algunes estàtiques, altres fixtures). No hi ha PHP CLI en l'entorn i no s'executen les proves PHP; MySQL, HMAC, SMTP, SIF fiscal, PAY callbacks i Moodle físics NO VERIFICATS.

## Matriu de cobertura del circuit esperat

| Etapa | Estat i condició de tancament |
|---|---|
| Selecció d'origen/any/mes/destí, tarifes, tipus de canvi, dades i previsualització | PASS parcial DEV; diferents imports, descomptes i despeses amb fixtures. Verificar inscripcions en grup/Pack, jornades, baixes i devolucions obertes amb casos admissibles reals. |
| Revisió immutable i confirmació | Codi i revisió server amb cas impagat elegible; desament/represa real NV. Mai avançar un canvi amb evidències incompletes. |
| Impagat sense factura ni despeses | **Bloqueig de codi**: `intranet/private/course-change-runtime.php` només retorna `prepare` i `dispatchSif`, no `unpaidFence` / `unpaidGuard`. `IntranetCourseChangeCommand::advance` retorna sense aplicar el canvi quan manquen. La preparació nativa `assertIntent` exigeix paid>0 o pla fiscal MANUAL_UNPAID_REPLACEMENT si fee=0; no cobreix zero amb NO_DOCUMENTS. Completar wrapper/fence real sense inventar flux monetari. |
| Impagat amb factura/despeses | V9.34 té via de preparació i canal final fiscal impagat. Requereix paquet PREPARE i final independent, custòdia real, documentació fiscal/rectificativa i F1 del propietari; UC004 segueix amb gates originals. Cas 80+20 arriba a confirmació V9.33, no executat. |
| Mateix import, superior, inferior/excés; pagat parcial/total, cobrament manual, fraccions, múltiples factures, factures històriques i imports ajustats | Codi/fixtures per particions i àmbits fiscals. Cal evidència per lots/IDPAG, procedència, pagador i import; confirmar traspàs real FAC044 amb locks, reserva pròpia íntegra V5 i devolució parcial/total, rectificatives quan pertoquen i conservació de factura quan correspon. Cap resultat monetari físic acreditat. |
| Preparació nova matrícula i bloqueig PAY origen | V9.34 unifica CLI i HMAC, reserva única, bloqueig natiu i `paid_stage` atòmic. Requereix acreditació FAC044 coherent amb la release, root privat INTRA llegible i evidències. Reconciliar si una petició queda a PAID_PREPARED/PAID_PAY_BLOCKED o staging antic sense marker; no duplicar IDPAG. |
| Alta destí, tancament origen, motiu i projecció | Propietaris i checkpoints versionats; canvi real end-to-end pendent. Verificar Consulta alumne, estat i històric d'ambdues matrícules. |
| PAY destí i cobrament posterior | Plans/cobertura versionats; verificar enllaç estable, invalidació d'origen, imports/deutes restants curs abans de despeses i callbacks tardans/duplicats. |
| Moodle i tutoria | Lectura, pla i ACK previstos; retirada/alta quan correspongui i recuperació físics NV. |
| Correus | Previsualització DEV disponible, release privada 18/18 coherent a main; delivery real, QA destinatari, alumne/tutor, idempotència i recuperació SMTP pendents. Preservar Template.php. |
| Anul·lacions massives, devolucions i recuperació | Integració d'elecció/reserves i fences existents inspeccionada, però prova concurrent CUR010/FAC044, V5 i recuperació de commits incerts pendents; una prova estàtica edition-fence falla. |
| Resultat terminal | No existeix evidència d'una operació actual verificada fins a COMPLETE amb tots els ACK. |

## Pla de tancament ordenat

1. Reconciliar suites i executar PHP sense BD; prova de lock/fences amb MySQL DEV i dades de prova autoritzades.
2. Completar i provar el circuit zero sense document ni gestió amb propietaris reals. No reobrir cap gate.
3. Promoció selectiva coordinada V9.34 WEB/INTRA/PAY i dependències privades; verificar hashes, HMAC, PREPARE/final vigents, acreditació FAC044 i els diaris propietaris. No crear comptes extra.
4. Operacions DEV d'un cas per cada branca econòmica i fiscal, incloses facturació prèvia, fraccions, pagador diferent, excés i devolució existent, canvi d'edició i jornades admeses. Autorització específica abans de confirmar amb efectes.
5. Contrastar cada resultat (origen/destí, IMPORT/IDPAG, SIF, PAY, Moodle, correus/diaris) i reintentar un cas de recuperació sense duplicar cap efecte; no marcar COMPLETE si manca un ACK.

**DOCUMENTAT:** aquesta auditoria i AL-010/AL-011. **IMPLEMENTAT:** main V9.34; sense codi nou aquí. **PROVAT:** deu PASS, tres FAIL comptant aquestes 13 suites relacionades + sintaxi JS PASS. **VERIFICAT:** DEV V9.33, només lectura/revisió. **DESPLEGAT:** V9.33 visible al navegador; ni còpia PHP/PAY completa ni V9.34 acreditades. PRE/PROD NV. **NO GO execució completa.**
