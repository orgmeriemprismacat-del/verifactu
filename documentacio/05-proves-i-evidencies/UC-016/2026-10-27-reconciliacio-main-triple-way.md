# UC-016 · Reconciliació a tres vies de main i candidata #1334 (27/10/2026)

**Estat:** candidat de codi integrat en branca i PR; NO merge a main, NO desplegat, NO validació MySQL/Redsys/FTP. Aquest document registra reconciliació tècnica d'una implementació ja versionada, **sense crear nova decisió fiscal**.

## Fonts i governança

- Ancestre comú Git verificat per `compare`: `175bb506144a2b13223f310a83e5a79e8eb4536f`; arbre `10fcc44473bfe47e3d2f9372844b4515fa9b2c31`.
- `main@1597450897953a9b8f4252aebec943292a21376b`; arbre `01e64ef31efd1502309afa16c0ffc26ae6cef2ee`.
- Integradora #1099 `701d17a22eb9cf5f3315e412dcbe052151b95132` i candidata composta #1334 `67e54f9ab7a23ea007887d7dd35f87b84ec939b0`, arbre `8d01867a239b71cba923a2a53ef2254f4d81ca79`.
- Decision vigent: `DEC-FRAC-2026-10-11-01..06`, pagament conjunt amb una sola titularitat fiscal per CHARGE; UC-088 multireceptor continua denegada, no se n'habilita cap executor.
- Fonts revisades: `AGENTS.md`, registre canònic de decisions, protocol 11/10, README del repositori/SIF, PR #1099/#1334. `original/` i `codi-drive/` no s'han utilitzat com a origen.

## Contrast Git immutable

Lectura de tres arbres recursius sense truncament: 20.418 blobs a la base, 22.544 a main, 20.588 a la candidata. Comparació SHA exacta: 19.912 idèntics, 2.471 canviats només a main, 335 canviats només a candidata, 30 canviats en ambdós amb el mateix SHA, **20 rutes amb divergència real**.

**Conservació:** l'arbre nou parteix literalment de `main` i afegeix 266 modificacions/addicions positives exclusives de la candidata; **no aplica les 69 supressions candidates** (principalment suites UC-002/023/047/058 i SQL de WEB). Tampoc elimina els 8 tests amb versions més recents a main. Contrast final d'arbres no truncats: zero fitxers de main eliminats, zero fitxers nous de candidata absents.

### 20 divergències, criteri de resolució verificable

| Rutes | Resolució | Per què |
|---|---|---|
| `sif/config/pay-domain-deployment.json` | Unió additiva a partir de main | Preserva 1.201 SIF, 131 WEB i 700 WEB-runtime, totes les entrades exclusives, sense repetits |
| `sif/config/pay-web-dependencies.json` | Unió additiva a partir de main | Preserva els sis helpers UC-087 de main i el `GroupBillingHandoffPolicy` candidat; 90/90 dependències PAY amb origen de còpia |
| `sif/src/Service/GroupInvoiceCommercialStager.php` | Composició puntual de canvis no solapats | Guarda capacitat documental UC-087 de main i imports/IDs estrictes de #1334 |
| `sif/src/Service/NotificationMailComposer.php` | Composició puntual no solapada | Manté l'avís de canvi de curs USOC de main i `GroupReceiptMailPolicy` abans d'SMTP de #1334 |
| `sif/src/Service/RedsysGroupPaymentIntentService.php` | Blob candidat verificat | Conté el guard exterior UC-130 ja present a main, més el guard UC-088 i validacions de cèntims/IDPAG |
| `sif/src/Service/RedsysPackEvidenceVerifier.php` | Main | La versió de main ja conserva els cèntims exactes candidats i reforça la prova de valor present `legacyAmountsMatch` |
| `web/PagamentGrupAutomatic.php` | Candidata + guard de SUM NULL de main | Conserva la vista robusta de GRUP/PACK i no interpreta totals parcials amb `A_PAGAR` NULL com a preu verificat |
| `web/ajax/enviarInscripcioPack.php` | Main | Conté millores candidats de cèntims/RID/postcommit, més les verificacions de document UC-087 i replays actuals |
| `web/pagina_efectuar_pagament_grup_automatic.php` | Candidata | Preserva confirmació fiscal PACK obligatòria i comprovació tipada de l'eco d'intent, amb origen i estat SIF-only |
| `documentacio/04-casos-us/UC-015/README.md` | Main | Estat documental canònic vigent; els antecedents segueixen consultables a PR #1099 |
| Vuit tests UC-002/023/047 editats a main i esborrats a candidata | Main | No esborrar cobertura actual d'altres fronts |
| Dos tests creats independentment en ambdós: `run-uc015-pack-evidence-decimals-no-db.php` i `uc015_pack_enrollment_writer_contract.cjs` | Main | Conservar variants més recents del front propietari |

Blobs revisats abans de crear l'arbre final: manifest `88f687fa194da17b62ec08fe8e55953bbee233d8`, deps `9a049870c18165abe747d341c5015ba06eacba39`, stager `677088b0c41849bdbd510d610af94ab41f4fb0e6`, compositor `8080222205d97cc5ac52f8261383d639b137a558`, vista GRUP/PACK `36e3da58a49c55293f3cc420b753773fb46b5a8f`. L'arbre tècnic abans d'afegir aquest dossier és `7e339ee9acea8ad751d27227ca4bbe7ffcbd2e66`.

## Release / comprovacions

Inspecció Git recursiva completa del tree reconciliat: **0** rutes declarades inexistents (`sifFiles`, `webFiles`, `webRuntimeFiles`); **0** PHP/SQL de servei SIF `src/`, `public/api/`, `database/migrations/` sense declarar. Manifest sense duplicats interns ni destins PAY duplicats. L'overlay builder de main `9551ab2cc46385187a23d47cbd8d04af6bc20ca2` aporta camins de retorn explícits CURS/GRUP/PACK per a les **90** dependències privades PAY.

**No inferir proves de runtime:** 79/79 proves PHP offline sobre blobs anteriors de la candidata #1334 i 35/35 Node en fixture sintètica consten als seus JSON d'evidència; encara no equivalen a reexecutar el HEAD de reconciliació amb checkout complet. Després cal lint/release estricte `--require-complete` (PHP inspectors), comprovació dels guards SIF/WEB, i després FTP DEV i MySQL8/Redsys TEST amb dates i SHA desplegat.

**Govern:** la PR de reconciliació és per revisió de propietaris UC-015/016/023/047/087/088/130, no autoritza merge ni activació. No sobreescriure `main`, no reactivar multireceptor, no executar DDL ni enviar correus o banc.

## Addenda de tall — 27/10, UC-081 entrant a main

Abans de publicar la candidata, `main` ha avançat de `1597450897953a9b8f4252aebec943292a21376b` a `4bf225b1eb70abbe2de52aef6d44050dcdab1028` (cinc commits). S'ha tornat a comparar el nou arbre `d227ca6b656fdb054a76c8f941624b8917ed561b` amb l'arbre de conciliació inicial: **39 blobs modificats/afegits**, tots en fitxers que la reconciliació havia deixat literalment iguals a main (zero solapaments). S'han superposat aquests 39 blobs nous, preservant íntegrament les correccions i evidències UC-081 (inclòs el registre canònic). Cap retall de fitxers, ni nova resolució fiscal. Arbre reconciliat abans d'aquesta addenda: `fe42386c5da2da95395a7918c6091bcd4a940b30`.

**Base final del commit de merge:** `main@4bf225b1eb70abbe2de52aef6d44050dcdab1028`; segon pare `#1334@67e54f9ab7a23ea007887d7dd35f87b84ec939b0`. La PR que emet aquest arbre continua DRAFT i no substitueix cap desplegament o validació funcional.


## Addenda 27/10 — nova integració UC-088 sobre main (tall de 3 commits)

Mentre es creava la PR #1350, `main` ha passat de `4bf225b1eb70abbe2de52aef6d44050dcdab1028` a `0250a89b0a23af2a9180bfdfd51030052afe4d4a`. Els **105 blobs modificats o afegits** (nova UC-088, decisions autoritzades, SQL i rutes PAY) inclouen 95 canvis independents i 10 fitxers solapats amb la reconciliació precedent. Aquesta addenda s'ha incorporat **sense descartar la implementació UC-088 de main** i sense fusionar la PR a main.

### Resolució de 10 solapaments amb UC-088

| Fitxer | Resolució material |
|---|---|
| `sif/config/pay-domain-deployment.json` | Unió additiva des de main **1.223 SIF / 135 WEB / 706 WEB-runtime**, fonts #1334 conservades, cap duplicat o dependència absent prevista |
| `sif/src/Repository/LegacyGroupSnapshotRepository.php` | Preflight estricte de fins a 2.000 membres/respGrups de #1334 i nou `loadCommercialByIdpag()` de main per seleccionar receptor UC-088 sense afirmar pagament |
| `sif/src/Service/NotificationMailComposer.php` | Conserva USOC/main, GRUP ledger #1334 i avís independent `RECIPIENT_SCOPED_RECEIPT_CONFIRMED` UC-088 |
| `sif/src/Service/RedsysGroupInvoiceService.php` | Despatx de `RecipientScopedReceiptWorkerBridge` només per protocol UC-088 congelat; manté preflight de cobrament GRUP ordinari |
| `sif/src/Service/RedsysGroupPaymentIntentService.php` | Nou `createRecipientScoped()` de main i `createInternal()` ordinari protegit per UC-130 i UC-088; no barreja un receptor per pagament amb el PAYER històric |
| `sif/src/Service/SharedReceiptLegacyProjectionService.php` | Conserva identitats fiscals literals/canòniques UC-016 i incorpora `recipient_scoped_protocol`, prova de petició SETTLED i projecció només dels `selected_inscription_ids` verificats |
| `sif/tests/run-uc088-pack-party-reference-integrity-no-db.php` | Conserva el test més recent del propietari a main |
| `web/PagamentGrupAutomatic.php` | Mantenen preflight fiscal GRUP/PACK #1334 i el nou flag autoritzat però desactivat `RecipientScopedCheckout::enabled()` de main |
| `web/pagina_confirmar_facturacio_grup.php` | Composició: quan UC-088 està activada, la confirmació va al flux receptor específic; altrament continua UC-016 |
| `web/pagina_efectuar_pagament_grup_automatic.php` | Quan UC-088 està activada, la ruta legacy respon 409 sense Redsys; la ruta SIF-only UC-016 funciona només amb el seu opt-in previ |

El runner `sif/tests/run-uc016-shared-projection-caller-no-db.php` s'ajusta al nou contracte de resposta `projection_scope='COMMERCIAL_FAMILY'` quan no hi ha selector UC-088. **Aquesta versió actualitzada del runner, com els blocs de codi compostos, necessita execució PHP completa sobre el HEAD reconciliat abans de donar PASS**; els 18/18 PASS de la candidata antiga no proven el nou contracte.

Les decisions aprovades `DEC-UC088-IMPLEMENTACIO-2026-10-27-01` i `DEC-UC088-FUSIO-2026-10-27-02` són ja a main, amb `SIF_UC088_RECIPIENT_PAYMENTS_ENABLED` **OFF**. La nova revisió de la branca de UC-016 **no** altera aquestes decisions, no aprova una nova regla fiscal i no activa res. Cal revisar i provar amb els responsables UC-088 la composició de reintents, factures, transaccions i projector.

### Criteris de verificació postcomposició

- Els 105 blobs recents de main es preserven excepte els 10 fitxers mixtos documentats; cap endpoint nou de receptor es pot perdre.
- Cap fitxer de main es perd ni esborra; les proves i migracions d'UC-002/023/047/081/088 continuen a main.
- El manifest declara totes les fonts físicament existents del release; **90 dependències privades PAY** tenen destí previsible amb el builder de main.
- Sense executar encara `--require-complete` ni E2E/MySQL/Redsys al HEAD reconciliat. PR #1350 DRAFT, sense merge, desplegament, DDL o flags.
