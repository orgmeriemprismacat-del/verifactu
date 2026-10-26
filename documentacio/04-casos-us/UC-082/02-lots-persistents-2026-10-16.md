# UC-082 — captures acotades i lots persistents recuperables

**Continuació posterior:** [consulta, revalidació i inventari V2](03-consulta-revalidacio-i-inventari-v2-2026-10-16.md). SUPERADA PER aquella fase la fotografia de precisió pendent, absència de canal HTTP/panell i de revalidació traçada, només pel codi en les branques indicades. Les proves i SHA d'aquest document continuen com a tall històric.

**Autorització de treball:** Meriem, 16/10/2026: «continuem fins a accabar d'implementar el cas d'ús». S'implementa la part de coordinació i persistència que faltava; no s'interpreta com a autorització de merge, DDL, hosting, flags, reparacions o política fiscal nova.

Base contrastada: `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. Continuació a la mateixa PR #992, sobre `2405a466601f7f9fc8f754bce3696695d80f4056`. **IMPLEMENTACIÓ EN BRANCA**, mai presentada com a integrada. L'[auditoria anterior](01-reauditoria-main-2026-10-16.md) es conserva. La seva afirmació «no hi ha coordinador de lots en aquesta PR» queda **SUPERADA PER aquesta implementació en branca**, sense alterar la fotografia de main ni els FAIL històrics.

## Regles preservades i abast de la implementació

S'apliquen [DEC-GOV-2026-10-11-01](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md) i [DEC-FRAC-2026-10-11-01/02/05](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md): traça durable, identitat de reintent, immutabilitat fiscal i atribució individual de diners. No es dedueix cobrament, deute, doble cobertura o propietat d'una factura a partir d'una relació existent.

**Aquest lot implementa el recorregut tècnic d'un diagnòstic d'identitats:** captura real acotada, comparador UC-053 existent, persistència de run/items, resume, consulta i traça. No substitueix la comparació econòmica/fiscal de UC-053 ni executa les seves reparacions. `COMPLETED` només vol dir inventari diagnòstic materialitzat, no incidències resoltes ni UC-082 completa. Un item permanent `ECONOMIC_SCOPE_NOT_VERIFIED` impedeix interpretar fins i tot un abast sense relacions com a «zero discrepàncies».

No s'aprova un nou criteri comercial/fiscal. Discriminadors i format de càpsula són detalls d'implementació versionats aquí; qualsevol extensió econòmica, permisos d'un futur canal HTTP o reparació automàtica requereix el seu contracte, decisió i evidència. No s'han copiat fitxers fiscals legacy.

## Peces executables i propietat

| Fitxer nou a `sif/` | Responsabilitat |
| --- | --- |
| `src/Service/LegacyReconciliationSnapshotCapture.php` | Captura per llista explícita d'inscripcions, en dues transaccions READ ONLY independents, amb límits. No consulta noms, DNI, correus, secrets ni imports innecessaris per al diagnòstic d'identitat. |
| `src/Service/LegacyReconciliationBatchPlan.php` | Valida bytes, metadades i abast; consumeix `RunIdentity` de #926 i `LegacyDivergenceSnapshotInspector` de #918. Construeix claus semàntiques deterministes per item, sense recrear-ne el comparador. |
| `src/Contract/LegacyReconciliationStore.php` | Frontera de persistència del coordinador. |
| `src/Repository/LegacyReconciliationRunRepository.php` | Usa el ledger canònic existent de setembre; run, items, `sif_audit_event` i productor canònic UC-081. Locks del run, identitat congelada i commits verificats. No modifica el repositori TPV ni el seu esquema. |
| `src/Service/LegacyReconciliationBatchService.php` | Autorització del context backend, preparació, obertura/reús, persistència incremental, tancament coherent i consulta. |
| `scripts/reconcile-sif-legacy-batch.php` | Canal CLI únic amb accions `capture`, `run`, `status`, configuració privada i errors sense dades d'entrada. No és endpoint públic ni scheduler activat. |
| `tests/run-uc082-batch-no-db.php` | Executa serveis, repositori, comparador i fingerprint reals amb PDO simulat i fallades injectades. |
| `tests/run-uc082-batch-mysql.php` | Prova opt-in preparada: dues connexions/processos, concurrència, represa i resolució UC-053 preservada, només amb esquema aïllat premigrat. No executada. |

Classificació: **nous/adaptats en aquesta branca** els vuit fitxers. Les dependències fiscals de main i els fitxers dels altres fronts romanen sense editar; `original/` i `codi-drive/` continuen de contrast. No s'ha promocionat documentació històrica sense revisar-la.

**Dependències explícites encara obertes:**

- #926 head `0c33b573b661196fa3bace191b8d53b3e5dbd2fe`: `RunIdentity.php`, blob `96080fb71aa3adc258ebcd49da793ff93c54cea6`. El defecte UC082-PRECISION-01 segueix al CLI independent. Aquest consumidor rebutja precisió superior a sis decimals abans d'invocar-lo; no edita ni substitueix aquell fitxer.
- #918 head `cc978ddd4b160e174550ae29a6935f50f4d6ab03`: `LegacyDivergenceSnapshotInspector.php`, blob `7a070cf93eff8661fa3d309735763fceb4608e95`. S'utilitza exactament aquest codi en les proves locals. No es copia a la branca ni es fabrica un comparador econòmic rival.
- #946: projecció postcommit; #980: etiqueta de rectificativa del reconciliador 4BD; #916: TPV. No es modifiquen els seus fitxers.
- DDL main revisat: `2026_06_02_000001_create_sif_core.sql`, blob `5576add8216fe877fd8f0b8e1500fea59c04aa6d`; `2026_09_15_000003_add_functional_audit_control.sql`, blob `7853919c63bbe39d712ffb715c89f1283badbdd9`. No SQL de migració nou ni executat.

El productor UC-081 es consumeix de main: `IncidentRepository.php` blob `83812c081f6a68509af86a91faa70a171a2ce19f`, `IncidentActionRepository.php` `285e01c16ac21b2cdb6be0cccb8007c9e4598203`, `PayloadIdempotencyValidator.php` `6d2403e986e3e9e552bab898b6eaa24a7e13d109` i la seva interfície `68412d61dc0ca9976fcfd825e4cb4067ccd0bc9a`; cap d'aquests quatre fitxers s'edita.

Sense #918/#926, `run`/`status` i els runners donen error explícit de dependència; no descarreguen codi remot, no creen fallback ni atribueixen PASS a una funcionalitat omesa. `capture` pot produir el paquet abans d'integrar-les perquè no compara ni escriu el ledger.

## Recorregut i límits de dades

1. Un procés CLI autoritzat aporta **llista explícita** d'IDs d'inscripció, de 1 a 1000, positius fins a 2147483647, sense duplicats. Es normalitza en ordre numèric. No hi ha mode «tota producció» ni selecció SQL aportada per l'usuari.
2. Es comprova el parell físic `sif_dev/web_dev` per development o `sif_pre/web_pre` per preproduction. Es rebutgen transaccions ja obertes, connexions iguals, entorns TEST/PROD i parells diferents. No s'inventa una BD WEB TEST oficial.
3. SIF: una transacció REPEATABLE READ + READ ONLY llegeix `fact_rels` INSCRIPCIO dels IDs i UUIDs de `factura` referenciats. Màxim 10000 relacions i 2000 documents; l'excés falla, no es marca com a export complet. WEB: una altra transacció equivalent llegeix només `inscripcions.ID` de l'abast. No llegeix ni atribueix tot un grup o factura a un únic inscrit.
4. Cada càpsula porta sistema, entorn, IDs, inici/fi de lectura i llistes. El descriptor registra SHA-256 dels bytes com a **cursor de snapshot**, no com a watermark temporal del servidor. El coordinador comprova que cursor, bytes i timestamp coincideixin. Màxim 5 MB per càpsula; el CLI limita el paquet JSON a 15 MB.
5. El pla consumeix el diagnòstic de #918 i afegeix el gap econòmic. La identitat de #926 queda lligada a l'abast, regla, bytes, captures i cursors. Mateixa clau amb input/pla diferent és conflicte; per dades noves cal clau nova, conservant l'anterior.
6. S'obre o reutilitza el run; la seva obertura també crea una incidència UC-081 i el journal amb el productor canònic, en la mateixa transacció. Es materialitza cada item en una transacció local separada. Es verifica tota evidència preexistent abans de saltar-la. El resum només es completa quan hi ha exactament tots els items esperats i cap extra/duplicat.
7. `status` retorna estat, resum i evidència mínima dels items al procés autoritzat per continuar la revisió UC-053. La consulta també genera auditoria. No hi ha acció de resolució/reparació en aquest CLI.

Les càpsules són artifacts locals d'operació confiats al procés autoritzat; el hash **no n'autentica criptogràficament l'exportador**. No carregar paquets de navegador o d'origen desconegut. Dues transaccions consistents per separat no són un snapshot global: es conserven les hores i `capture_times_differ`, amb `cross_host_atomicity_verified=false`. Recapturar dades noves inicia una altra evidència; repetir amb exactament el paquet conservat reprèn el lot anterior.

```mermaid
flowchart TD
 A["CLI autoritzat"] --> B["Captures SIF i WEB"]
 B --> C["Pla UC-082: hash i abast"]
 C --> D["Diagnòstic UC-053 existent"]
 D --> E["Run i items amb auditoria"]
 E --> F{"Interromput?"}
 F -->|"Sí: mateix paquet"| C
 F -->|"No"| G["Inventari completat; revisió pendent"]
 G --> H["UC-053: revisió i futura reparació"]
```

## Persistència, idempotència i recuperació

- `reconciliation_run`: `RECONCILIATION_TYPE=SIF_LEGACY_IDENTITY`, `SOURCE_SYSTEM=SIF_WEB`, clau `UC082:` + hash de clau original. El namespace evita col·lisions ordinàries amb UC-025; si algun altre productor utilitza la mateixa clau, es valida també tipus/font i es rebutja el reús incorrecte.
- `SUMMARY_JSON`: hashes d'abast/pla, regla, nombre esperat d'items, descriptors de captures, cobertura `IDENTITY_ONLY` i marcatges de no verificació econòmica. El nombre processat no vol dir nombre resolt.
- `reconciliation_item`: `ITEM_TYPE=LEGACY_IDENTITY`, clau semàntica SHA-256 en `SOURCE_REFERENCE`, `DIFFERENCE_JSON` amb evidència mínima/hash; `REVIEW_REQUIRED`, `PENDING`, acció `UC053_REVIEW`. No s'assigna una FK d'una factura només perquè aparegui en una captura: l'UUID observat es conserva com a evidència JSON.
- El DDL canònic no té UNIQUE d'item semàntic. Per això **totes les insercions UC-082 bloquegen la fila pare amb FOR UPDATE** abans de cercar/inserir. Qualsevol futur productor d'items del mateix run haurà de respectar aquest contracte. No s'ha afegit una garantia fictícia a l'esquema.
- Dos primers intents concurrents: UNIQUE de run i retry acotat de duplicate/deadlock en transacció nova. Insercions posteriors es serialitzen pel lock del pare. El comportament real InnoDB continua pendent de la prova preparada.
- Una fallada després de dos items conserva run RUNNING, els dos commits i un event INTERRUPTED quan el ledger continua disponible. Reexecutar el mateix paquet comprova els dos items i n'insereix només els absents. Si també falla l'auditoria de fallada, es propaga l'error original i el run queda pendent, sense èxit inventat.
- Un item RESOLVED per UC-053 manté estat, actor i evidència de resolució. El coordinador mai els reescriu. Evidència diagnòstica alterada, item duplicat o item absent d'un run COMPLETED impedeixen el replay reeixit.
- L'obertura del run, la incidència UC-081 i el journal inicial comparteixen transacció: un hard stop després de l'obertura deixa una incidència visible. Es consumeix `IncidentRepository::openDetailedWithJournal()` de main sense modificar-lo. Cada item i el seu event `sif_audit_event` comparteixen també transacció local. La fallada del productor d'incidències bloqueja l'obertura; no deixa un run orfe. Un replay no duplica ni reobre una incidència tancada. El `syncPage` existent pot projectar-la a la safata administrativa; no s'ha executat aquell transport. Fallar begin, audit o commit no retorna èxit. No es manté transacció fiscal oberta mentre es llegeix WEB.

## Operació preparada, no executada sobre l'entorn

L'accés CLI requereix usuari de sistema autoritzat, configuració privada SIF existent, `SIF_UC082_ENABLED=1`, `SIF_UC082_ACTOR_ID` i allowlist `SIF_UC082_ALLOWED_ACTORS`. El rol intern és TECHNICAL_RECONCILER; actor/request/correlation no provenen del paquet. L'enabled s'exigeix a l'entorn del procés abans de carregar configuració o obrir PDO; no és una activació feta per aquesta PR. El codi bloqueja PROD i no exposa cap ruta HTTP.

No s'han definit valors reals, activat aquests paràmetres ni comprovat connexions. Per una operació posterior autoritzada, executar des de l'arrel del repositori, amb permissions de fitxer privat per als paquets:

```bash
umask 077
php sif/scripts/reconcile-sif-legacy-batch.php capture scope.json lot-001 > bundle.json
php sif/scripts/reconcile-sif-legacy-batch.php run bundle.json
php sif/scripts/reconcile-sif-legacy-batch.php status UUID_RUN
```

`scope.json` és, per exemple, `[101,102]` sintètic. Els IDs reals només corresponen al seu entorn i operació. L'exportació retorna dades mínimes però operatives; custodiar el paquet fora del DocumentRoot i del repositori, amb accés limitat. Guardar el mateix paquet per al reintent; una recaptura pot canviar legítimament INPUT_HASH.

**Exit 3** indica diagnòstic retornat o lot diagnòstic completat; no GO funcional. **Exit 2** indica entrada, permisos, dependència o persistència no disponible. La sortida d'error és genèrica, sense paths, SQL, contrasenyes o dades d'entrada. No hi ha enviament SMTP, canvi de document fiscal, cobrament, AEAT, dret d'accés o actualització d'inscripcions.

## Proves i evidència d'aquesta continuació

[Sortida local preservada i hashes de les fonts provades](../../05-proves-i-evidencies/UC-082/2026-10-16-batch-no-db.txt).

Entorn: PHP 8.3.6; no hi ha driver PDO MySQL en aquest contenidor. Proves sobre còpia dirigida dels fitxers d'aquesta branca i dependències exactes indicades, amb autoloader real de main. No és un checkout íntegre ni CI.

| Prova | Resultat |
| --- | --- |
| `php sif/tests/run-uc082-batch-no-db.php` | **42 PASS / 0 FAIL**. Serveis/repositori reals, SQL modelat amb PDO simulat. Represa, reús, RESOLVED, corrupció/duplicats, comptatges, permisos/entorns, bytes/cursor, precisió, rollback d'auditoria i commit, dues lectures/captura fallida i límits. |
| `php -l` dels vuit PHP nous | **PASS 8/8**. |
| CLI `status` amb flag absent, en còpia dirigida sense config | **Exit 2 esperat**, error genèric abans d'obrir connexions. |
| `tests/run-uc082-batch-mysql.php` | **NO EXECUTAT**; preparat per esquema premigrat exclusiu `sif_test_uc082`, opt-in i credencials pròpies. No crea taules ni importa DDL. Prova dos processos/connexions, una sola execució, tres items, reintent de parcial i RESOLVED preservat; deixa evidència sintètica, sense neteja de dades de negoci. També comprova una sola incidència després dels dos intents concurrents. |
| Suite independent del CLI #926 de la passada anterior | **11 PASS / 1 FAIL històrics**. El wrapper d'aquest coordinador bloqueja l'entrada problemàtica; no es declara corregit el CLI propietat de #926. |
| MySQL real, read-only amb permisos efectius, interrupció del procés, InnoDB/gap locks, dos servidors, captures reals, SMTP/UC-081, HTTP, AEAT, hosting/PRE/PROD | **NO EXECUTAT / AJORNAT**. |

La prova MySQL requereix PDO MySQL, `UC082_MYSQL_TEST_OPT_IN=1` i variables UC082_MYSQL_TEST_DSN/USER/PASSWORD d'una BD tècnica independent **ja preparada** amb les cinc taules canòniques necessàries (run, item, auditoria, incidències i journal, amb les seves columnes vigents). Rebutja qualsevol nom diferent de `sif_test_uc082`. Aquesta convenció és només el banc de proves; no crea ni declara un nou entorn WEB TEST. No s'ha executat cap escriptura SQL real en aquesta sessió.

## Què falta per acabar el cas d'ús complet

**Implementat en aquesta branca:** el coordinador del lot d'identitats, captures acotades, persistència idempotent, consulta amb evidència, auditoria i recuperació. **No integrat ni desplegat.**

**Dependències de codi encara obertes:** integració coherent de #918/#926; comparació econòmica completa per inscrit/IDPAG/import/estat a UC-053, orígens de fons i casos compartits, així com revalidació de les dues fonts després de la seva reparació. El coordinador registra resultats del comparador existent; no el pot convertir en un comparador financer sense aquella implementació. Llistes d'IDs, `UUID` present o PAGAMENT legacy mai es declaren diners verificats.

**Encara no implementat aquí:** transport efectiu de notificacions UC-081 al canal administratiu/SMTP, reparació individual UC-053 i tancament correlacionat posterior, consulta d'un operador mitjançant panell/HTTP. El canal CLI concret és executable; no s'inventa que hi hagi UI o autorització HMAC pública. Cap d'aquests gaps es tapa amb un flag de complete.

**Pendents de decisions funcionals/fiscals:** criteri econòmic i de consistència temporal aplicable a cada variant, permisos i política de reparació/escalat; no hi ha acord acreditat per modificar automàticament factures o diners. Una reconstrucció temporal/econòmica més àmplia no s'aprova implícitament per implementar el ledger de diagnòstic.

**Pendents d'entorn:** inventari físic i permisos, execució MySQL preparada, dues fonts reals, concurrència/fallades parcials i evidència de relectura/recuperació. Respectar les verificacions ajornades. Les dades històriques informades com a migrades el 13/10 no es tornen a classificar com a pendents basant-se en dumps anteriors.

**Estat final d'aquest increment:** DOCUMENTAT/IMPLEMENTAT/PROVAT localment en branca, amb els límits anteriors; NO verificat en BD/hosting, NO desplegat. UC-082 completa continua **NO-GO**. La petició de continuar no autoritza merge, deploy, FTP, migracions de BD ni activacions de flags.
