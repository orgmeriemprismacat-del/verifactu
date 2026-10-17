# UC-107/27 · Auditoria de documentació i UML contra `main`

**Data:** 18/10/2026. **Commit revisat:** `main@2d96380637cbbe4161d45033ea33ce8bbbc0ec27`.  
**Objectiu:** consolidar la fitxa i **tots els tipus de diagrama aplicables** a la UC-107, sense reobrir el disseny funcional ratificat ni declarar executades proves ajornades.

## 1. Diagnòstic d'entrada

**Només existien a la carpeta històrica pendent de validar**:
- `documentacio-pendent-validacio/06-fitxes-funcionals/uc-107.md`, blob `db9fc1ab54ce5fe85c0f83a9a61a61735b289b90`, amb estat `STRUCTURED_DRAFT_NEEDS_CASE_REVIEW` / `NOT_COMPLETE`.
- `documentacio-pendent-validacio/07-uml-integrat/uc-107-detectar-inscripcio-duplicada.md`, blob `1d36394b010fa9193a1ccac7e1498f4821123ebf`, amb `EnrollmentDuplicateDetectionService` planificat, `commercial_operation` com si fos la persistència universal del detector, i «política de clau/estats PENDENT».

**Contrast amb el codi i decisions aprovades:** el predicat de duplicació **JA ESTÀ RATIFICAT** per `DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01`: `DNI + CURS + ANY + MES` i `INSC CURS IN ('0','1')`. El codi a `main` ja implementa el guard amb `Uc107EnrollmentWriteScope`, `Uc107EnrollmentBatchScope`, `Uc107EnrollmentReceipt` i el store MySQL. L'endpoint anònim és 410 i els comprovants V2 es poden reemetre per Moodle/Secretaria amb identitat acreditada; enlloc cal crear una classe fictícia de detecció.

**Decisió documental:** crear els artefactes canònics a `documentacio/` i **preservar immutables els documents històrics**. Registrar explícitament les parts `SUPERADA PER`. No reescriure els UML dels altres UC, ni canviar regles d'ingrés/baixa, fiscalitat o recuperació V1.

## 2. Paquet funcional i UML lliurat en aquesta branca

| Peça objectiu | Document canònic nou | Cobertura / model |
| --- | --- | --- |
| Fitxa funcional vigent | [`06-fitxes-funcionals/uc-107.md`](../../06-fitxes-funcionals/uc-107.md) | actors, dret de replay, regla 0/1, excepcions, persistència, seguretat, dependències i acceptació |
| Casos d'ús A/F | [`07-uml-integrat/uc-107-detectar-inscripcio-duplicada.md`](../../07-uml-integrat/uc-107-detectar-inscripcio-duplicada.md) | Use-case ACTUAL històric / FINAL en codi; frontend, portal, Secretaria, operador i límits |
| Classes A/F | [`07-uml-integrat/uc-107-classes-actual-final.md`](../../07-uml-integrat/uc-107-classes-actual-final.md) | PHP real de mutex, store, scope, batch, receipts, journal, HMAC i V2, sense classes de disseny fictícies |
| Seqüències A/F | [`07-uml-integrat/uc-107-sequencies-actual-final.md`](../../07-uml-integrat/uc-107-sequencies-actual-final.md) | **6** seqüències: llegat, individual/replay, PACK/GRUP, Moodle, Secretaria i conciliació |
| Activitats per superfície | [`07-uml-integrat/uc-107-activitats-pagines-actual-final.md`](../../07-uml-integrat/uc-107-activitats-pagines-actual-final.md) | **9** superfícies, activitats de CURS/USOC/TALLER/PACK/GRUP, precheck 410, dos canals de recuperació i CLI |
| Estats, dades i components | [`07-uml-integrat/uc-107-estats-dades-components.md`](../../07-uml-integrat/uc-107-estats-dades-components.md) | **5** diagrames: receipt UC107, journal UC106, binding UC106, ER WEB lògic i componentització WEB/PAY/Moodle/Intranet |
| Auditoria i traçabilitat | Aquest dossier | Inventari de fonts, matriu de contrast, decisions superades i pendents físics |

A/F no vol dir desplegat: **ACTUAL** = baseline de codi/flux històric per explicar la diferència; **FINAL** = disseny de codi efectivament integrat a `main`, però sense proves ni operació real acreditada.

## 3. Matriu de traçabilitat per superfície (codi del tall)

| ID | Fitxer real i blob Git de `main` | Component / diagrama | Evidència i límit |
| --- | --- | --- | --- |
| A107-01 | `web/ajax/inscripcioDuplicada.php` (410) | UC107 use-case, activitat A107-01 | Consulta anònima ja retirada; HTTP real diferit |
| A107-02 | `web/ajax/enviarInscripcio.php` `1268f890a1018eb9e694fc6420eb4a186c57c9d9` | SQ107-02, A107-02 | `Uc107EnrollmentWriteScope::acquire`, `Receipt::begin`, `confirmPersisted` |
| A107-03 | `web/ajax/enviarInscripcioAfiliat.php` `29e34c923eeec9c5f327b017baaa703c1acf083d` | SQ107-02, A107-03 | Guard idèntic acadèmic; altres tarifes UC013/019 |
| A107-04 | `web/ajax/enviarInscripcioTaller.php` `95620e85a2af904001b63588c5a25ce3b0070eed` | SQ107-02, A107-04 | Comprovant V2 amb scope TALLER |
| A107-05 | `web/ajax/enviarInscripcioPack.php` `2a9199efa57bdeca8ddc9ebe7b03cbd95f59d3e5` | SQ107-03, A107-05 | Rebuts membres, product token propi |
| A107-06 | `web/DescompteGrup.php` `f92159e04b20d891bf1fbb5f8b6c97a2a698304d` | SQ107-03, A107-06 | IDPAG compartit, ID_INSC diferents |
| A107-07 | `intranet-alumne/ajax/cursos/obtenirUrlConfirmacio.php` `698270bb582abc84bc336f51bc3d868061e18c47` | SQ107-04, A107-07 | sesskey + binding VERIFIED / WEB HMAC |
| A107-08 | `intranet/confirmacio-matricula.php` `231708a809f6edf1db90e4b3f2af74ac778421d4` | SQ107-05, A107-08 | Rol + CSRF + verificació humana i audit |
| A107-09 | `web/scripts/reconcile-uc107-receipt.php` `368bc0d54e9717d937e86ccc91c5913654ccdfa4` | SQ107-06, A107-09 | CLI DEV/PRE: read-only o `--commit-abort`, mai recuperació automàtica de diners |

**Classes i frontera:** `web/inc/Uc107EnrollmentMutex.php` `91ef62c3eff6df2da0b299e7148eef20066b2c7a`; `Uc107EnrollmentWriteScope.php` `a9acbb90964046f2c0ce3380ddb7f3797bc34b8c`; `Uc107EnrollmentBatchScope.php` `e83614c81025f0de9d4104279b2bfcb3c912851b`; `Uc107EnrollmentReceipt.php` `4e5eb2137f6cf90a40525c9f86b5d3ec0fd1b917`; `Uc107ConfirmationRecovery.php` `b8c109e52c3cbae7d40be456da94e757b2958f58`; `Uc107RecoverySignedProtocol.php` `48b0a55929bcffecb5571d5e2acbe76fb0e8dc5e`; `Uc107RecoveryPrivateClient.php` `2cdad14c827576fd6de1a742a67f4a1e9f52a421`; `Uc107ConfirmationTokenV2.php` `f9afc141ca21cc07753d1721a58da12675d132f3`.

**Dades:** les cinc migracions WEB / UC106 són només fonts DDL preparades a `web/database/migrations/`, no proves de l'estat de la BD. El model ER és expressament **lògic**: no afirma FK de `inscripcions` a `uc107_enrollment_receipt`, perquè el SQL de migració no la defineix i el llegat pot ser MyISAM.

## 4. Decisions vigents i frases obsoletes identificades

| Punt | Decisió o prova de codi | Lectura vigent |
| --- | --- | --- |
| Clau/estats de duplicat | `DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01` | RATIFICADA; matrícula 0/1, no correu, DS_ORDER ni IDPAG |
| Igualtat Moodle username/WEB.USUARI | `Uc106VerifiedCampusAccess` + #1053/#1054/#1055 | **SUPERADA** per binding VERIFIED d'origen/ID estable i instantànies WEB |
| Detector central fictici a SIF | Classes `Uc107EnrollmentWriteScope`, `...BatchScope`, `...Receipt` | **SUPERAT** per writers WEB i frontera SIF de pagaments independent |
| Reutilitzar V1 AES-CBC | `DEC-UC107-CONFIRMATION-V2-2026-10-16-02` | Prohibit en lector V2; emissió nova després de verificació |
| Recuperació per portal i Secretaria | `DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03` | ACORDADA, integrada en codi, no activada en entorn |
| PR de hardening encara «en branca» | #1088/#1095/#1100/#1103/#1107 i [UC107/26](26-consolidacio-cinc-integracions-main-2026-10-17.md) | **MERGED a main**, proves offline delimitades |

**Cap nou requisit funcional ni fiscal aprovat en aquesta auditoria:** només correcció de representació/traçabilitat del que ja està a `main`. L'aprovació del procés humà de verificar/revocar un binding Moodle és **pendent de procediment**; no es pot substituir per equivalència de documents o nom d'usuari.

## 5. Evidències i verificacions NO executades

- **Documentat:** fitxa, cas d'ús, classes, sis seqüències, nou activitats, estats, model ER, components i matriu de fitxers/superfícies. Font GitHub consultada al SHA del tall.
- **Codi:** nucli de cinc escriptors i enduriments #1088/#1095/#1100/#1103/#1107 a `main`; **no** hi ha nova implementació PHP en aquest lot.
- **Proves existents:** models purs de locks, receipt, V2, HMAC, cURL i contractes UI, amb evidències en dossiers dels commits corresponents. **No** declarar que s'han reexecutat ara.
- **UML:** la revisió estructural de Markdown/diagrames i links de la branca es documentarà com a **comprovació estàtica**, no com a render amb PlantUML ni com a execució PHP/MySQL.
- **Diferides:** les **17** `UC107-FIN-01..17` a [PROVES-DIFERIDES](../../05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md), MySQL real, concurrència, motors InnoDB, grants, SMTP, Moodle/sessions, HTTP/TLS, cookies/fragments, Redsys, AEAT i E2E. **NO EXECUTADES.**
- **Dependències fora d'abast:** operació de canvi de curs Intranet, UC-017/018 REGAL/BESCANVIA (aparcada), i integracions econòmiques, descomptes i documentals dels altres UC. No duplicar ni donar-les per integrades per aquesta revisió.

## 6. Conclusió documental

**El paquet objectiu UML i la fitxa funcional queden redactats i contrastats contra `main` en una branca documental única.** L'acceptació final de render, dades/entorn i validació funcional segueix separada. Els docs històrics a `documentacio-pendent-validacio/` continuen disponibles com a antecedents i no són l'autoritat de runtime.

**Etiqueta recomanada:** `DOCUMENTACIÓ UC107 · REVISADA EN CODI / UML CONSOLIDAT EN PR / PROVES FINALS D'ENTORN PENDENTS`. No «UC final operativa», no GO de desplegament.
