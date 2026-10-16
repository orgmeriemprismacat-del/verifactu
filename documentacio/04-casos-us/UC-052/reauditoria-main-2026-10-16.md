# UC-052 — reauditoria independent del 16/10/2026

## Tall i estat real
Encàrrec nou d'auditoria i consolidació, sense presumir vàlides les auditories anteriors.
**main revisat:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. **Candidata preexistent #919:** `28b2087bebbb1fdf6fcbfce132d128a05522f8bb`, OPEN/DRAFT, no fusionada. Comparació: 14 commits ahead, 259 behind, 7 paths propis; cap merge/rebase en aquest lot. El lliurament afegeix aquesta revisió i una regressió executable a la mateixa candidata; no crea una implementació runtime paral·lela.

**DESENVOLUPAMENT PENDENT**: correcció i integració del diagnòstic, incidències operatives amb contracte de replay encara pendent i defectes indicats més avall. Les proves d'entorn pendents són una dimensió separada. **NO-GO operatiu**; no és una certificació d'acabament.

Consultats AGENTS, README arrel/documentació/SIF, registre canònic, protocol DEC-GOV-2026-10-11-01, decisions DEC-FRAC, ENVIRONMENTS, plantilla PR, dossier UC-003 i dossier UC-052 en branca. Regla asíncrona del registre de 19/06: callback curt amb custòdia/intenció/notificació/queue; efectes fiscals al worker sobre snapshot. Les millores posteriors integrades prevalen sobre les descripcions històriques comprovades.
DEC-GOV-UC-DEV-2026-10-16-01 s'ha llegit a #966, head `ae913b93b98c28476c595889f4d951b75115c60d`: encara en branca, no autoritat integrada; aquest encàrrec sí que demana expressament proves disponibles. No s'executen verificacions d'entorn ajornades.

## Traça revalidada (estàtica, no hosting)
1. POST `sif/public/api/redsys/callback.php`: validació de signatura/comerç, lock DS_ORDER, custòdia independent del rebut signat. Clau retirada/contradicció/ordre aliena deriven a REVIEW i conciliació.
2. `RedsysCallbackService`: transacció amb intenció bloquejada, identitat literal d'ordre/import/divisa/terminal, notificació i enqueue únic. Primera autorització expirada/non-PENDING passa a REVIEW. Replay consulta el job existent; no recrea un job perdut.
3. CLI `sif/scripts/process-redsys-callback-queue.php`: worker identificat, límit, ordre opcional i guard productiu; injecta handlers CURS/PACK/GRUP/REGAL/USOC i deute de baixa segons flag. La presència del wiring no certifica cada variant.
4. `RedsysCallbackQueueRepository`: claim FOR UPDATE; PROCESSING + ATTEMPTS; reaper >15 minuts sota lock d'ordre, no roba sessió viva. `assertClaimOwned` precedeix el processador; CAS terminal per STATUS/LOCKED_BY/ATTEMPTS.
5. `RedsysCallbackWorker`: valida custòdia abans d'efectes, dispatcher valida tipus/snapshot; resultat complet exigeix ok=true i UUID factura/payment. PROCESSED conserva RESULT_JSON; 409/422 → INCIDENT + journal OPEN atòmic; tècnic → RETRY 1/5/15/60 min, màxim 5 al CLI.
6. `RedsysLegacySyncingProcessor`: projeccions WEB després de settlement SIF, diferenciades per variant; CURS pot crear outbox. Una fallada postcommit exigeix replay idempotent/conciliació; no segon CHARGE/F1.
7. Health agregat i inspecció per ordre són lectura. `/api/incidents/manage.php` autentica API interna i delega rols/journal; assignar/resoldre incidència no reencua jobs. PDF, AEAT i lliurament SMTP tenen processos i evidència independents.

**Límits:** no s'han recorregut ni certificat tots els handlers comercials, els documents fiscals, tots els consumers SMTP o els hosts. PROCESSED no demostra AEAT acceptat/PDF READY/correu lliurat ni alta acadèmica efectiva. La inspecció per ordre accepta identificadors històrics 4..40; no és el validador d'alta d'intencions bancàries, de manera que no es restringeix a 12 per analogia amb UC-063.

## Inventari revalidat i procedència
Blobs de main, excepte on s'indica. No són hashes desplegats.

| Fitxer | Blob | Classificació |
|---|---|---|
| `sif/public/api/redsys/callback.php` | `15bf0259ffab16f13c4c5ee31626a3db17a25e14` | Ja consolidat a main; límits/defectes explícits en aquesta revisió. |
| `sif/src/Service/RedsysCallbackService.php` | `fbbbe4430615c08f9d7e659bae877c82e54a1221` | Ja consolidat a main; límits/defectes explícits en aquesta revisió. |
| `sif/src/Service/RedsysCallbackWorker.php` | `3758593ff86ec2f136b22ac6612fe9a832befc94` | Ja consolidat a main; límits/defectes explícits en aquesta revisió. |
| `sif/src/Repository/RedsysCallbackQueueRepository.php` | `c5fcbe6c8b15fb655657b7e10940fb39a41be920` | Ja consolidat a main; límits/defectes explícits en aquesta revisió. |
| `sif/src/Service/RedsysCallbackDispatcher.php` | `46ab4f38ab819494fc46670826b1a737c7d946aa` | Ja consolidat a main; límits/defectes explícits en aquesta revisió. |
| `sif/src/Service/RedsysLegacySyncingProcessor.php` | `9465957d4b90405398ce73223e9e507bd584b639` | Ja consolidat a main; límits/defectes explícits en aquesta revisió. |
| `sif/scripts/process-redsys-callback-queue.php` | `a0f2101ac95b373853a44537ad1767923b3b91b1` | Ja consolidat a main; límits/defectes explícits en aquesta revisió. |
| `sif/scripts/preflight-redsys-callback-queue.php` | `362b03ced462b9119a9e10aef59fbdbe2e2c8c82` | Ja consolidat a main; límits/defectes explícits en aquesta revisió. |
| `sif/src/Service/RedsysWorkerResultClassifier.php` | `925dee3e61c29d1b0be06280ae6da338add6d783` | Ja consolidat a main; límits/defectes explícits en aquesta revisió. |
| `sif/public/api/incidents/manage.php` | `f7bb29912f3cad2cb9ca713d53b0f300df42741b` | Ja consolidat a main; límits/defectes explícits en aquesta revisió. |
| `sif/scripts/verify-redsys-callback-queue-health.php` | main `406dcb8356e207b9b6932a3b4ab6c8b5dfb6d6d1`; #919 `10affdf00f972a76bed5bb09db99683648446ee8` | Adaptat en #919, pendent de promoció; defecte C01. |
| `sif/scripts/inspect-redsys-callback-queue.php` | #919 `4a834b3093ac5e626b69488081935bf49380d11f` | Nou en branca, pendent de promoció; lectura preparada limitada a 50 (+1). |
| `original/web/realitzaPagamentAutomatic.php` | `16400aaf2cd450391629a27af55cbbd1011a5bed` | Substituït com a liquidació automàtica SIF; immutable, no promocionat. |
| `codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentAutomatic.php` | `ac472b2073243441d1a74fcc7b7eb26e115da42d` | Referència contrastada; inclou adaptacions respecte original; no és worker canònic ni release. |

El nou SIF té cua/custòdia/fencing propis; copiar callbacks antics recuperaria escriptures fiscals i secrets retirats. Diferència de contingut no implica defecte. Estat efectiu del hosting: **pendent de determinar**. No s'han modificat original ni codi-drive ni promocionat documents històrics sense revalidació.
**SUPERADA PARCIALMENT PER aquesta revisió:** la fotografia de SHA antic de RedsysCallbackService del README de #919; el blob actual és `fbbbe4430615c08f9d7e659bae877c82e54a1221`, amb comparació literal d'ordre i imports en cèntims. La resta d'històric es conserva.

## Defectes i propietaris; cap implementació competidora
### C01 — Health: excepció de configuració fora de la sanitització (FAIL reproduït)
Fitxer de #919: `sif/scripts/verify-redsys-callback-queue-health.php`, càrrega de config abans del try. Fixture privada substitueix config per una excepció amb marcador sintètic, sense config real/PDO/SQL. PHP 8.3.6: exit 255, JSON absent, marcador visible a stderr. El runner no imprimeix el missatge, només booleans.
Prova nova: `php sif/tests/run-uc052-health-config-error-no-db.php`, exit 1 mentre el defecte continuï. No s'afegeix a CI com si fos verda.
**Dependència de codi #919**: protegir la càrrega de configuració amb la mateixa frontera d'error sanititzat i inicialització segura del resultat; mantenir validació d'arguments abans de config, lectura només i els 40 PASS actuals. No es toca el runtime que ja porta el front; la regressió i aquest dossier queden dins de la mateixa PR per al seu responsable.

### C02 — CLI del worker: missatge cru al catch (revisió estàtica)
`sif/scripts/process-redsys-callback-queue.php`, main blob `a0f2101ac95b373853a44537ad1767923b3b91b1`, retorna `$exception->getMessage()` directament. També carrega config abans de try. No confondre la redacció interna del worker amb la frontera de sortida de la CLI.
Fitxer compartit amb #882, head `2eadce6db2aa0f5c8c7e531a8e16fb552a156231`, blob `5a6640eca4e4bce5750123ad5569f6ebab43eb00`: conserva sortida crua i fallback `$result['status'] ?? 'PROCESSED'` sense classifier integrat a main. **No importar aquella versió sobre main.**
Dependència #882/UC-003: preservar classifier/fencing/wiring main i sanititzar excepcions; prova proposada amb fàbrica de connexió falsa que llença marcador sintètic, més RETRY/INCIDENT/resultat incomplet. No s'ha executat aquesta prova del CLI ni s'ha creat patch competidor.
El preflight `preflight-redsys-callback-queue.php` també carrega config fora de try (revisió estàtica); revalidar la mateixa frontera en consolidar diagnòstics.

## Proves executades en aquesta sessió
PHP 8.3.6; fonts obtingudes pel connector i hashes locals git verificats, sense checkout complet autenticat. Cap credencial de hosting.
- Health CLI, blob test `b8cf02e2e33db409911943a4940c38a6c6469793`: **20 PASS / 0 FAIL**.
- Inspecció CLI, blob test `829ac9b3e57d9e1961a6641df47b079f1047acfb`: **20 PASS / 0 FAIL**.
- `run-redsys-ingress-concurrency-offline-tests.php`, blob `276b35e8db425f7b0fd170976bca441b0803d4e2`: **8 PASS / 0 FAIL**. PDO simulat: custòdia/clau retirada, pèrdua de resposta, lock viu/reaper i claim superat abans de negoci. **No prova locks de MySQL ni dues sessions reals.**
- Regressió C01 nova: **0 PASS / 1 FAIL**, reproducció real de procés PHP amb config sintètica.
- Lint de 2 CLI + 2 runners preexistents + runner nou: **5 PASS**.
Total funcional local: **48 PASS / 1 FAIL**. [Evidència estructurada](evidencia-reauditoria-2026-10-16.json). No substituir per «tot PASS».

## Dependències i validació posterior
#587/#750/#898/#901 verificades MERGED; codi crític contrastat amb main. #919 i #882 OPEN/DRAFT; #966 només decisió/certificació en branca. #960 consta CLOSED, no MERGED: no reutilitzar l'antic estat «oberta» ni inferir integració del seu contingut sense contrast específic de successor/main.
Cap absència de prova es transforma en falta de codi. Pendents de codi identificats: C01, C02 i integració selectiva #919; contracte de replay manual pendent de decisió (rol, evidència, efectes SIF, lock/CAS/journal). No habilitar botó ni UPDATE manual INCIDENT→RETRY.

**NO EXECUTAT / AJORNAT:** MySQL 8 descartable (TestDatabase::fresh és destructiu), dos workers reals, crash postcommit amb connexions reals, E2E Redsys sandbox per variant, health/preflight del hosting, SMTP/PDF/AEAT i CI remota. No es presenta el test PDO com a equivalent.
Configuració posterior: credencials pròpies SIF/WEB per entorn, merchant/terminal/clau correctes, esquema/migracions presents verificats només amb lectura, permissions/cron i registre d'operació. Inventariar primer el que ja està aplicat; no reaplicar migracions per inferència. La validació d'aquests entorns requereix la seva autorització, separat del lliurament de codi.
**Cap merge, desplegament, FTP, DDL, canvi de dades ni activació de flags.**
