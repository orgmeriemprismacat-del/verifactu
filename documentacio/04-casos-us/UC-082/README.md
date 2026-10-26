# UC-082 — Reconciliar el SIF amb la BD llegada · auditoria 15/10/2026

**Estat: PARCIAL / NO-GO.** Baseline verificat: main@6f72def5b5b638e0582733a174190da7717bd9c6. Aquest increment només implementa un diagnòstic offline d'identitat de lots; no executa reconciliació sobre BD, no persisteix items i no prova cap desplegament.

## Fonts, decisió i precedent

- Llegits AGENTS.md (blob c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3), README, sif/README.md, documentacio/README.md, sif/config/ENVIRONMENTS.md i plantilla de PR.
- Governança: 00-control/01-governanca/registre-decisions.md (blob 088fe59cccbf3d1bdc1db92927956c9ff2f41dad), protocol DEC-GOV-2026-10-11-01 (blob cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da) i DEC-FRAC-2026-10-11-01/02/05. No hi ha acord acreditat per reparar automàticament factures o diners.
- Fitxa històrica: documentacio-pendent-validacio/06-fitxes-funcionals/uc-082.md (blob 1e103f7142d8e88eac9642c1ce682ac68de1c4e0) i UML documentacio-pendent-validacio/07-uml-integrat/uc-082-reconciliar-sif-bd-llegada.md. Preservats, no promocionats literalment: descriuen DISSENY, no resultat E2E.
- **SUPERADA PER la lectura d'aquest main, únicament la fotografia històrica** que afirmava que cada reintent torna a concatenar la mateixa nota a OBSERVACIONS: ara LegacySyncRepository cerca l'UUID abans de concatenar. No es canvien decisions aprovades ni esborren antecedents.
- L'esquema canònic de reconciliation_run/item és el de setembre; #532 fusionada i documentacio/05-bases-de-dades/CONTRACTES-CANONICS-CANVI-CURS-I-CONCILIACIO-2026-10-10.md distingeixen el CREATE IF NOT EXISTS posterior d'octubre. Cap SQL editat o executat.

## Recorregut contrastat i fronteres

UC-082 **hauria** d'obrir o reprendre un lot idempotent amb abast, regla, cursors i hash de les dues lectures, generar items per factura/IDPAG/import/estat, persistir-los sense duplicar, derivar la reparació particular a UC-053 i revalidar ambdues fonts. Això no està complet a main.

1. REDSYS: sif/src/Service/RedsysLegacySyncingProcessor.php (blob 9465957d4b90405398ce73223e9e507bd584b639) executa una projecció WEB posterior al resultat SIF; el resultat fiscal/econòmic no demostra per si sol la coherència de WEB. Els reintents econòmics i de projecció tenen altres controls propis.
2. PROJECCIÓ: sif/src/Service/LegacySyncService.php (blob 3e01a8825cdf8a112e970a2f8e08b65e86dfcd07) i Repository/LegacySyncRepository.php (blob 050ebcdca74bce47325087e8c79c947176bea3ed) projecten INSCRIPCIO/REGAL. FACTURA_RELACIONADA = COALESCE(...,?) no detecta agrupador històric ja erroni, ni verifica atribució individual d'import, ni converteix un PAGAMENT=1 en ingrés bancari.
3. TPV EXISTENT: POST /api/payments/reconcile.php (blob 0645a4d8afe1b55a31b9a0a5e87e7f0e0124696f) és un endpoint HMAC, rols de backend, acció exclusiva reconcile_tpv_file. TpvReconciliationService.php (blob a81b214f7354f2aebbb992c2d3ed66bf65d3a98b) i Repository (blob db86789cd691af232887f88deb9cc34c048fd570) graven reconciliation_run/item per TPV_FILE/REDSYS, sense llegir la BD WEB. No és el motor UC-082.
4. DIAGNÒSTIC DE 4 BD: documentacio/05-bases-de-dades/diagnostics/exports_4bd_2026_10_11/reconcile_4bd.py existeix i treballa amb CSV estructurals. No prova diners, imports per inscrit, AEAT, sincronització vigent ni COMMIT interhost; els dumps comunicats del 13/10 són un estat posterior a les notes dels dumps del 11/10.
5. ITEMS: #918 **oberta i no fusionada** porta sif/src/Service/LegacyDivergenceSnapshotInspector.php i sif/scripts/diagnose-uc053-offline.php per diagnòstic UC-053 d'identitats. No duplicar-ne el comparador ni donar-lo per main. La reparació i recuperació de cada item pertanyen a UC-053; incidències i notificacions a UC-081, TPV a UC-025, import individual a UC-105, rectificatives a UC-074, matrícula Moodle a UC-129.

**Errors/recuperació fora del que executa aquest lot:** una sola font accessible, diferents instants/cursors, mateixa clau amb input diferent, run RUNNING amb només part dels items, un item ja RESOLVED, dues sessions concurrents, permisos revocats, grup o PACK compartint factura, DS_ORDER diferents per fraccions, pagament no acreditat, divergència fiscal, sincronització pendent i outbox fallit. Sense una lectura autoritzada i persistència transaccional de cada pas, mai declarar zero discrepàncies ni donar per resolta una incidència.

## Inventari de procedència

| Fitxer o família | Classificació | Per què |
| --- | --- | --- |
| sif/src/Service/LegacySyncService.php, sif/src/Repository/LegacySyncRepository.php | Ja consolidats **parcialment** | Projeccions actuals; no reobrir el writer compartit, defecte COALESCE documentat. |
| sif/src/Service/TpvReconciliationService.php, sif/src/Repository/TpvReconciliationRepository.php, sif/public/api/payments/reconcile.php | Ja consolidats per UC-025 | Només conciliació TPV/REDSYS, no SIF versus WEB. |
| reconciliation_run / reconciliation_item, migracions setembre/octubre | Ja versionades, **estat físic no acreditat** | Contracte #532, sense noves migracions ni proves MySQL. |
| reconcile_4bd.py i SQL read-only de les 4 BD | Ja consolidat com a diagnòstic independent | Només estructural/offline. |
| sif/src/Service/LegacyDivergenceSnapshotInspector.php, CLI i tests de #918 | **Pendent de promoció per altre front** | Diagnòstic UC-053 en PR oberta, mai editat aquí. |
| codi-drive/intranet-actual/facturacio-comprovar-idpags.php i original/intranet/facturacio-comprovar-idpags.php | Substituït / no promocionar a UC-082 | Blob comú 9a0a9f18b64cb6b74755f69ece102f19aa5a06a9; carcassa HTML/JS legacy amb rutes PROD, no servei de lots SIF. |
| sif/tools/uc082/RunIdentity.php i inspect-run.php; sif/tests/Unit/Uc082RunIdentityTest.php | **Adaptats / nous en aquesta branca** | Fingerprint segur de lot, sense comparar items ni tocar DB. |
| API/worker/panell UC-082, writer/lock de lots, revalidació de dos sistemes, outbox | **Pendent de determinar / no acreditat** | No donar-los per integrats o complets per una classe/taula o un UML. |
| Fitxa i UML històrics | Preservats | Només aquest dossier està revalidat contra l'SHA especificat. |

## Increment executable: empremta d'un lot, NO comparador

sif/tools/uc082/RunIdentity.php és una utilitat PHP pura. Llegeix metadades d'abast, versió de regla, clau idempotent, actor/correlació i descriptors SIF/WEB (capture, cursor i bool scope_complete), més bytes locals de dues captures. Calcula SHA-256 sobre cada captura real i INPUT_HASH estable de l'abast + regla + les dues evidències. Un fingerprint anterior opcional compara estrictament clau i input: SAME_INPUT_REPLAY_CANDIDATE, NEW_INPUT_CANDIDATE o CONFLICT_DIFFERENT_INPUT_SAME_KEY. Un abast declarat incomplet genera INCOMPLETE_SOURCE_SCOPE. Cap estat autoritza emetre, cobrar, desar runs ni reaplicar un item resolt.

**Contracte sintètic de manifest** (els bytes SIF/WEB són fitxers apart):
~~~json
{"scope_key":"DEV:INSCRIPCIO:20261015","rule_version":"UC082-DIAG-V1","idempotency_key":"scope-15-oct-run-1","actor_id":"offline-auditor","correlation_id":"offline-local-001","sources":{"SIF":{"captured_at":"2026-10-15T10:00:00+02:00","cursor":"SIF:1234","scope_complete":true},"WEB":{"captured_at":"2026-10-15T10:00:00+02:00","cursor":"WEB:5678","scope_complete":true}}}
~~~

Execució local en checkout complet:
~~~bash
php sif/tests/Unit/Uc082RunIdentityTest.php
php sif/tools/uc082/inspect-run.php manifest.json sif-snapshot.json web-snapshot.json [previous-fingerprint.json]
~~~

CLI: exit 3 = diagnòstic NO-GO, inclòs candidat de replay; exit 1 = conflicte de hash amb la mateixa clau; exit 2 = entrada invàlida. **No confondre el fingerprint amb un run real creat o recuperat de MySQL**. La declaració scope_complete i cursor prové de l'exportador, no queda validada per aquesta eina. No apareixen IDs personals a la sortida ni es publiquen snapshots reals. Marcatges invariants: diagnostic_only=true, persisted_run_or_items=false, cross_host_atomicity_verified=false, source_completeness_verified=false, can_resolve_items=false, uc082_complete=false. No obre connexions, no executa SQL, no és endpoint públic.

## Evidències i pendents

- Revisió estàtica de main i PR obertes #918 (UC-053), #916 (UC-025a), #838 (writer fact_rels), #883 (migra històric vs dades noves), #911/#903 (rebuts/workspace). Cap implementació competidora ni edició de shared writers.
- PHP 8.4.24 local: php -l sobre els 3 PHP nous **PASS**; test propi **20 PASS, 0 FAIL** amb fixtures sintètics (mateix input, hash/cursor/versió nous, replay, incompletes, horaris, JSON/identificadors invàlids). CLI nominal/replay retorna exit 3 **esperat**, entrada JSON trencada retorna exit 2 **esperat**.
- **NO EXECUTAT:** tests de PR en CI, MySQL 8/migracions, HTTP/autenticació, cursors d'origen comprovats, BD DEV/TEST/PRE/PROD, conciliació de dades reals, concurrència, recovery de RUNNING/RESOLVED amb items persistits, Redsys, AEAT, SMTP, notificacions, documents i deployment.
- **Per GO posterior:** contracte d'exportador i política de snapshots aprovada, permisos i autenticació backend, atomicitat local i idempotència/collision a reconciliation_run/item compatible amb #532/UC-025, consumidor del diagnòstic #918 integrat, incidències UC-081, reparació individual UC-053, relectura de SIF i WEB després de reparar, proves de dos servidors/fracassos parcials, ledger d'imports per inscrit i validació fiscal quan pertoqui. Cap merge, FTP, flags o migració autoritzats per aquesta PR.


## Revalidació incremental 16/10/2026 — main actual (no substitueix el tall històric)

**Tall verificat:** `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`, comparat amb la base d'aquesta PR `6f72def5b5b638e0582733a174190da7717bd9c6`: `main` ha avançat 12 commits; la PR manté quatre commits exclusius. La fotografia anterior que situava el writer WEB↔SIF #838 només «en branca» queda **SUPERADA PER aquesta revalidació en allò relatiu a integració de codi**, no en verificació funcional.

### Diferenciar projecció ordinària i reconciliació de lots

- **Integrat a main:** `sif/src/Service/WebInvoiceRelationWriter.php` (blob `a4ab7ac4f00ad2caf1fa4a15f59306298d207fbf`), `WebInvoiceRelationOutbox.php` (blob `bd1889f6c2ac80f22ec59b5099a2f256e1af6f08`), `sif/scripts/sync-web-invoice-relations.php`, migració `2026_10_14_000001_add_web_invoice_relation_outbox.sql` i proves pròpies. Són projeccions d'enllaços a WEB després de confirmar documents SIF; **no** són un exportador autoritzat ni un comparador global UC-082. L'esquema versionat no acredita l'estat físic de cada entorn.
- **Encara en aquesta PR #926:** fingerprint de dues captures locals, diagnòstic read-only i proves sintètiques. `main` no conté `sif/tools/uc082/RunIdentity.php` al tall. Aquests components no declaren cap lot persistent i no reparen dades.
- **En un altre front #918:** comparador offline de la UC-053; cal consumir-lo quan s'integri, no recrear-lo aquí. Les reparacions individuals continuen fora de l'abast de l'empremta de lot.
- **No acreditat a main ni a #926:** execució UC-082 completa amb lectura autoritzada de dues BD, abast/cursors comprovats, persistència i locks de run/items, resum/reinici transaccional, preservació d'items RESOLVED, relectura posterior i incidències UC-081.

### Contracte d'errors i recuperació pendent d'implementació

L'exportador només pot declarar abast complet després de verificar que ha acabat la lectura. Si cau una font, canvia el cursor o les lectures corresponen a instants diferents, no s'infereix «zero divergències». Un hash estable només identifica els bytes i descriptors facilitats; no demostra completitud real, causalitat entre hosts ni seguretat fiscal. Si un lot està RUNNING amb items parcials o hi ha execució concurrent, cal tancament transaccional i reconciliació de l'estat persistent abans de reprendre. Un item RESOLVED no es reaplica sense nova revisió traçada de la UC-053. No reutilitzar `reconciliation_run/item` de TPV com si fos automàticament un executor SIF–WEB: primer validar discriminadors, contractes i propietat amb la UC-025.

### Matriu de proves d'aquest tall

- **PASS — revisió estàtica:** comparació GitHub `6f72def...main` i presència del writer/outbox; divergència de quatre fitxers #926 sense solapament amb els nous fitxers de main.
- **NO EXECUTAT en aquesta revalidació:** PHP CLI, suite #926 en CI, MySQL, cursors reals, transaccions, HTTP/rols, concurrència, reparació UC-053, Redsys, AEAT, notificacions, DEV/PRE/PROD. Les proves PHP indicades més amunt corresponen al tall anterior de la PR, no es reatribueixen al SHA nou.
- **Dictamen:** DOCUMENTAT en aquesta PR, IMPLEMENTAT només diagnòstic parcial; NO-GO de reconciliació UC-082. Sense merge, desplegament, migració, FTP ni activació de flags.


### Ampliació de cobertura de contracte — 16/10/2026

Commit `f26be0ca0a6d7cc3ba1ea5f6232b924153629ffb`: cinc nous asserts sintètics al test de `RunIdentity`: mateixa clau però abast diferent provoca conflicte, l'actor diferent no altera la identitat de les dues fonts, bytes de més de 5 MB es rebutgen, la completitud exigeix boolean estricte i no s'accepta una clau idempotent buida. El nombre de comprovacions codificades passa de 20 a 25.

**Proves noves: NO EXECUTAT en aquesta sessió.** Els PASS/0 FAIL anteriors només acrediten el tall anterior de 20 casos; no s'ha atribuït cap PASS als cinc casos afegits, ni a MySQL/CI. La modificació només amplia proves de la utilitat offline de la PR #926; no habilita la reconciliació de dades reals.


## Correcció UC082-PRECISION-01 — continuació 16/10/2026

La reproducció de #992 va demostrar que PHP acceptava més de sis decimals i els truncava, fent coincidir metadades diferents. La regex de RunIdentity ara admet d'1 a 6 decimals; la precisió superior es rebutja explícitament abans de DateTimeImmutable. No es modifica el format de cap captura vàlida ni es calcula una identitat alternativa. Correcció dins aquesta mateixa PR #926, sense implementació competidora.

SUPERADA PER aquesta correcció només la descripció anterior que admetia fracció arbitrària: la precisió màxima suportada és de microsegons. El FAIL publicat a #992 es conserva com a evidència històrica i es reexecuta contra aquest canvi. Dues proves noves cobreixen el rebuig de set decimals i la preservació exacta de sis. No hi ha canvi fiscal, escriptura de BD, merge, flags o desplegament.

PHP 8.3.6 local: 27/27 comprovacions del runner PASS; contracte black-box #992 12/12 PASS contra aquests bytes, PHP lint 2/2 PASS. Són proves locals sintètiques, no MySQL, CI ni entorn. El coordinador de lots i la seva revalidació continuen a #992, separats d'aquest fingerprint pur.
