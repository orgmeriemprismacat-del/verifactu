# UC-112/36 · GRUP: reús de retirada bancària amb IDPAG i bloqueig de fila; paritat de release

> **SUPERADA PER UC-112/37 per a la paritat del paquet #976:** els 39 fitxers/declaracions que faltaven al main `e3d5c961` han estat conciliats amb blobs exactes (commit `8d603746d62ee4ea835a101c2a6b3a9d404673bc`), i la guia/build/config amb el commit `f774964ffa801b2a1c53cb2b1807102458fd8399`. La frontera genèrica `intents/create.php` també s'ha actualitzat (commit `5be2a546632f9d32c100054906df05c63f306953`). Vegeu [37-release-dependencies-main-byte-exact-2026-10-17.md](37-release-dependencies-main-byte-exact-2026-10-17.md) i [evidència JSON actualitzada](../../05-proves-i-evidencies/UC-112/2026-10-17-owner976-grup-locked-scope-manifest-parity.json). Aquest dossier 36 conserva el **diagnòstic històric** dels SHAs antics, no un blocatge actual de 39 rutes. El main posterior `317227afd4fd13697b0b879838a5ec6f98861fbf` té quatre PHP fiscals nous de UC-087 sense declaració al manifest; **release real segueix NO-GO**, ja detectat pel gate ampliat. Cap merge, DDL, flags o desplegament.

**Tall:** 17/10/2026. **Baseline comparativa `main@252cb7514c709f800c64b14638e5df1cfabff8e3`.** Candidata propietària [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), **DRAFT**. **No s'ha fet merge, desplegament, FTP, migració, activació de flags ni operació Redsys.**

## 1. Contracte vigent

La decisió [DEC-UC112-RENEWAL-2026-10-16-01](../../../00-control/01-governanca/DEC-UC112-RENEWAL-2026-10-16-01.md) obliga a comprovar al banc el **tancament definitiu sense càrrec** abans de retirar una ordre caducada. Silenci de callback, KO del navegador o fi del TTL no ho acrediten. La matrícula original es conserva (DEC-UC106); UC-115 PAUSADA, sense reserva universal de plaça. No es permet relaxar el receptor fiscal únic, els snapshots o les assignacions de fraccions. UC-016 i #856 mantenen les seves altres responsabilitats.

## 2. Canvi de producció exclusiu del front #976

**Servei:** `sif/src/Service/RedsysGroupPaymentIntentService.php`, blob anterior `6cf9ef904872ebe141eead5340bf7cbee13e54c0`, nou `269d74d84c1905b0766147683b64d92aa5e35a76`, commit `2ad79824060d2b73ac0666b5c1b414b1069a25b3`.

Dins la transacció que prepara l'operació comercial i la bloqueja per UUID, la cerca de reintent de GRUP ara és:

```php
$this->intentRecords->findUnnotifiedBySource(
    $sifDb,
    'GRUP',
    $eventSourceId,
    true,   // només CANCELLED amb retirada duradora verificada
    $idpag, // mateixa obligació del pagador
    true    // lectura de les files candidates FOR UPDATE
);
```

És la signatura existent del repositori canònic `RedsysPaymentIntentRepository.php@735edecb4cd2247693c1fd6e1a6786937d054204`, **idèntic a main**. No hi ha repo duplicat, cap canvi de DDL ni acceptació de `CANCELLED` sense evidència. En absència de la taula additiva, el repositori retorna conservadorament les files anteriors: **no** allibera cap reintent sense prova. Es preserven els controls de `DS_ORDER` bancari literal, `EXPIRES_AT` UTC i snapshots immutables que ja portava #976.

**Risc reservat a proves d'entorn:** l'eficàcia real del `FOR UPDATE`, deadlocks/retries amb callbacks simultanis i el seu ordre de bloquejos requereixen MySQL 8 de dues sessions. El canvi no és una prova d'aquesta concurrència, ni autoritza cap cobrament real.

## 3. Prova executable i cobertura

**Test nou:** `sif/tests/run-uc112-grup-retirement-locked-scope-no-db.php@56eb36e55ec3578206d21590c44f3929d65972ec`, afegit al workflow propietari `.github/workflows/uc016-grup-integracio-pura.yml`.

**Executat localment en PHP 8.4.24:** lint del test i del repositori **PASS**; bytes locals del test, `sif/src/autoload.php` i repositori verificats amb `git hash-object` contra els blobs publicats. Les **11 comprovacions de comportament del repositori han passat** amb PDO sintètic: paràmetres, `IDPAG`, `FOR UPDATE`, exclusió duradora, limitació 2 files, compatibilitat explícita, fallback sense migració i error SQL no relacionat propagat.

**Dos checks de connexió amb el servei:** sobre l'entorn local parcial, sense fitxer complet GRUP, van retornar `FAIL` perquè faltava el fitxer. La inspecció independent del blob **real** `269d74d84c1905b0766147683b64d92aa5e35a76` via GitHub mostra **2/2 PASS estàtics**: els sis arguments i l'ordre transacció → lock operació → lookup. **No s'atribueix un `13/13 PASS` de PHP natiu sobre checkout complet**, que continua NO EXECUTAT. El workflow està preparat per executar els 13 casos quan disposi de l'arbre complet.

## 4. Paritat PAY/WEB contra main — prohibició d'empaquetar una branca antiga

**Nou gate read-only** `sif/tests/run-pay-main-manifest-parity-no-db.cjs@e1a38f7f21d43ce54831d547901dd4da4c013dfb`: compara `sifFiles`, `webFiles` i `webRuntimeFiles` de la candidata amb el manifest `origin/main`, comprova la presència física dels fitxers declarats i retorna codi 1 si se n'omet algun. No escriu Git, BD, ni genera un paquet. Workflow independent `.github/workflows/uc112-pay-main-release-parity.yml`: checkout, `git fetch` **sense merge**, self-test i comprovació de paritat. **PASS executat:** `node --check` i 9/9 casos sintètics positius/negatius, fitxer exactament coincident amb el blob GitHub.

Comparació directa dels manifests reals fixats:

| Conjunt | main | #976 | Declarades a main però absents de #976 |
| --- | ---: | ---: | ---: |
| `sifFiles` | 899 | 879 | 20 |
| `webFiles` | 124 | 123 | 1 |
| `webRuntimeFiles` | 650 | 633 | 17 |
| **Total** | **1673** | **1635** | **38** |

D'aquestes 38 rutes, **36 no existeixen físicament** a #976. La ruta `sif/scripts/verify-redsys-callback-queue-health.php` hi és però amb blob antic `406dcb8356e207b9b6932a3b4ab6c8b5dfb6d6d1` (main `54eed805c12b96a0ea3f6350096c9a80ded28aee`). `web/inc/PrismaPayUrls.php` sí existeix amb el **mateix** blob `f430a9e5b4630ab2e2c471cad641d47792e8945e`, però no figura al manifest antic. Cap ruta exclusiva de la candidata que no sigui a main. **Resultat de paritat actual: FAIL de release esperat, no FAIL funcional demostrat de GRUP**.

No copiar el manifest `main@165f7532ee0279dd4070f1862379eb26c08f7cb4` en bloc sobre `#976@7834898f0cffdb6eb969fd3b375addb4180ac0e6`: els fitxers de GRUP-status, notificacions, UC-107 i UC-019 que encara falten tenen altres propietaris i dependències; cal reconciliar-los des dels blobs integrats a main sense substituir-los. Les vuit peces UC-112 de motor/CLI/DDL **sí** estan declarades i presents al main; aquesta és una altra qüestió.

## 5. Estat real i següents dependències

- **CODI EN BRANCA:** lectura GRUP d'IDPAG exacte i `FOR UPDATE`; guardes bancàries/TTL/replay de #976, pendent de promoció autoritzada a main.
- **ALTRES OWNERS:** #856, reús PACK i F-01; #852, genèric SQL NULL més validació literal; #1019, consulta CURS/USOC. No inventar-ne còpies aquí.
- **PROVAT:** 11 assertions PHP reals del repositori, 2 checks estàtics de servei, Node 9/9 sobre fixtures i comparació directa GitHub de manifests. Evidència: [JSON](../../05-proves-i-evidencies/UC-112/2026-10-17-owner976-grup-locked-scope-manifest-parity.json).
- **NO EXECUTAT:** checkout complet integrat, MySQL 8 i dues transaccions, els 13 casos del runner dins de l'arbre real, banc, HMAC/Redsys, worker i assignacions fiscals, email, PDF/AEAT, construcció física de paquet o DEV/PRE/PROD.
- **GO de release:** **NO**. Abans de fusionar cap front cal reconciliació selectiva de fonts i manifest contra main, sense esborrar la implementació d'altres UC. El gate afegit impedirà declarar paritat sense aquesta feina.

Conservar els dossiers antics i l'històric. **SUPERADA PER aquest tall** només l'afirmació que el lookup GRUP opt-in de retirada no disposava d'IDPAG/FOR UPDATE; el codi nou és a #976, no a main. No s'ha aplicat cap migració ni canvi d'entorn.

## 6. Revalidació de main després de la nova frontera genèrica (17/10/2026)

La branca `main` ha avançat de `252cb7514c709f800c64b14638e5df1cfabff8e3` a `e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`. Hi ha un nou [`RedsysGenericIntentSourceGuard.php`](https://github.com/orgmeriemprismacat-del/verifactu/blob/e3d5c96187f775ad2e154fab5a8975ff9ccbfcda/sif/src/Service/RedsysGenericIntentSourceGuard.php), blob `5094e460c066267700684370f57664d29baa756e`, consumit per `sif/public/api/redsys/intents/create.php@1b64fdab5f1cc029dc0626d135e8c196148c97c2`, que denega al generic les variants que han de passar per endpoints dedicats. **No reconstruir aquesta frontera genèrica des de #976 o #852.**

El manifest de main esdevé `2b5ebe6a6fb9496efa2a26e19d610f451a74eb59` (**900 SIF, 124 WEB, 650 WEB-runtime**), mentre #976 continua amb **879/123/633**: **39 rutes main absents del seu manifest**, **37** de les quals inexistents físicament a #976; una ja hi coincideix però no està declarada i una altra és una versió anterior. **SUPERADA PER aquesta nova comprovació** només la fotografia de 38 rutes de l'apartat anterior. El gate de paritat es manté preparat per fer aquesta relectura dinàmicament, amb `git fetch` sense merge, quan s'executi dins d'un checkout.

## 7. Proves natives reexecutades amb mode explícit de repositori (17/10/2026)

**SUPERADA PER aquesta execució** la referència anterior als dos `FAIL` del harness incomplet, que només es produïen perquè faltava físicament el servei GRUP de més de 600 línies. El test propietari `sif/tests/run-uc112-grup-retirement-locked-scope-no-db.php` s'ha ampliat amb `--repository-only` (commit `12ea10c71ff18302958250d9aad15ef131212f22`; **blob GitHub exacte** `702ae367ed33752d4ca3784421f804c2a5bc0bc0`). Les comprovacions de call-site queden explícitament **NO EXECUTAT** amb aquesta opció, no FAIL ni PASS ficticis. El workflow propietari continua executant el mode sense opció, amb **13** casos obligatoris quan disposi de l'arbre complet.

**EXECUTAT ara en PHP 8.4.24 (fitxers exactes verificats amb `git hash-object`):** `php -l` PASS i `php sif/tests/run-uc112-grup-retirement-locked-scope-no-db.php --repository-only`: **11 PASS / 0 FAIL**, sortida `exit 0`, 2 call-site **NO EXECUTAT**. El repositori PHP utilitzat és íntegrament el blob GitHub `735edecb4cd2247693c1fd6e1a6786937d054204`; autoload `90a706911186688d3f4e81cdcd3ef137dddadbd8`. Els dos predicats sobre el servei propietari `269d74d84c1905b0766147683b64d92aa5e35a76` s'han verificat **per lectura estàtica directa de GitHub**, però no s'han executat com a prova PHP en aquest mode. [JSON amb recompte i límits](../../05-proves-i-evidencies/UC-112/2026-10-17-owner976-grup-locked-scope-manifest-parity.json).
