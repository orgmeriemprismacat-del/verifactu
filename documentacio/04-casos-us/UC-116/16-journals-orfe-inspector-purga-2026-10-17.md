# UC-116 · Tall additiu de coherència WEB–SIF, supressió i inspecció (17/10/2026)

**Estado:** codi candidat IMPLEMENTAT EN BRANCA; UC-116 NO-GO d'activació. **Baseline publicada de main:** `e61fb18b00840cf59219fb6d20077e73304e186c`. No s'ha fusionat res ni executat una migració, flag, permís, purga, SMTP, HTTP ni pagament. Abast estricte UC-116 (descomptes documentals 5–8 i reclassificació 0/1).

**SUPERADA PARCIALMENT PER aquest dossier** la fotografia del dossier 15 que atribuïa carències als inspectors de procedència i a la prova de supressió. Es preserven el dossier 15 i els anteriors com a historials amb SHA, no es canvien retrospectivament les declaracions de tests antics.

## Tres defectes reproduïbles per revisió de font i correcció

### 1. Journal WEB orfe amb tipus reclassificat a 0/1

- **Frontera propietària #996:** `sif/src/Service/DiscountEvidenceCheckoutProvenanceGuard.php`, blob `c250a0e6420c35afbb72ba3b3013b9a955ef006a` (correcció aplicada primer a #996; compost a #1098).
- **Abans:** si SIF no tenia `commercial_operation.SOURCE_TYPE='UC116_DOC'` i la matrícula ja era 0/1, el guard retornava `NOT_DOCUMENTARY` sense comprovar si WEB havia registrat una oferta documental.
- **Ara:** amb les taules WEB `discount_documentary_projection` i `discount_documentary_acceptance` instal·lades, comprova amb transacció de només lectura, `FOR SHARE` i InnoDB que cap dels dos journals conté l'ID_INSC si manca l'origen SIF. Journal orfe o esquema parcial/amb motor no transaccional → 409. Abans de la instal·lació de totes dues taules, matrícula antiga no documental sense origen SIF preserva el seu contracte. Les categories 5–8 sense origen ja fallaven tancat i continuen fent-ho.
- **Prova versionada:** `sif/tests/run-uc116-checkout-provenance-gate-fakepdo.php`, blob `1e504b24e00d4fc09db7ff0e9885ee4e99fb45be`. Nous casos: reclassificat AP amb acceptació o projecció orfes, esquema incomplet, MyISAM i cas ordinari sense journaling. Avaluació MySQL real ajornada.

### 2. L'inspector no verificava la prova d'esborrat

- **Frontera propietària #1029:** `sif/src/Service/DiscountEvidenceIntegrityInspector.php` blob `9a33eeb15aafea8e8a2b41690afbff3cacaaeca5`, i `sif/scripts/inspect-discount-evidence.php` blob `25a4cd078921260efca832e585bb9945b2a22177`. Inspecció **READ_ONLY**, sense decisions automàtiques, bytes ni identificadors en sortida.
- **Abans:** una evidència `DELETED` amb data/hash de format vàlid podia no tenir work `ERASURE/DONE` vinculat i encara no generar bloqueig diagnòstic.
- **Ara:** exigeix exactament un work d'esborrat del mateix document/validació, `STATUS=DONE`, `REQUEST_ID=uc116-erase:<UUID_EVIDENCE>`, `COMPLETED_AT=DELETED_AT`, `PAYLOAD_HASH` vàlid i `DELETION_PROOF_HASH` SHA-256 calculat a partir de request/binding/instant, exactament com el servei de supressió. Detecta work absent o duplicat i discrepàncies; exposa només codis.
- **Prova versionada:** `sif/tests/run-uc116-integrity-inspection-pure.php`, blob `7957d6bd0a28514a26a7a62d5b833f89cf15a98f`.

### 3. `--apply` de la purga no exigia flag d'habilitació

- **Frontera propietària #972:** `sif/scripts/purge-discount-evidence.php` blob `f0d7c3f334068b6f587787cb67091ed119418912`.
- **Ara:** `SIF_ENV` ha de ser `development`, `test` o `preproduction` i, per a `--apply`, a més `SIF_UC116_PURGE_ENABLED=1`. Amb flag buit/desactivat o en producció es retorna error abans de llegir configuració/fer SQL o IO. Un `--apply` sol ja no pot executar cap supressió. El servei intern continua exigint consentiment de policy de retenció, grant individual, review projectat, absència de holds i journal durable.
- **Prova versionada:** `sif/tests/run-uc116-purge-cli-gate-pure.php`, blob `4e24321f4b2462b644b7b4c97b1ecd2c3e4096db`.

## Evidències separades (no inferir una prova no executada)

| Verificació | Estat |
| --- | --- |
| Còpia local de dos blobs CLI amb `git hash-object` exactament igual als SHA Git, PHP 8.4.24 `php -l` | **PASS** de tots dos |
| `php sif/tests/run-uc116-purge-cli-gate-pure.php` en còpia local exacta + stub buit d'autoload, únicament camins denegats, sense dades ni BD | **8/8 PASS**, exit 0 |
| Inspector de wiring checkout `sif/tests/uc116_checkout_wiring_contract.test.cjs`, funció pura en V8 sobre fonts publicades | **14/14 PASS** (sintètic, no E2E) |
| Runners PHP nous de journal orfe / erasure inspector | **NO EXECUTATS** en aquesta sessió; publicats, no atribuir-hi PASS |
| Suite PHP completa de #1098, CI Actions, MySQL/ACID, HTTP/HMAC, Apache, Redsys, SMTP, tests entorn, backups i E2E | **NO EXECUTAT** |

El workflow offline de #1098 incorpora els runners d'integritat i el bloqueig de CLI; no es declara CI PASS fins a veure logs/passos de l'execució real.

## Pendents exactes abans de GO

1. **Decisions encara no ratificades:** document mínim de cadascun dels quatre TIPUS_DESC (5–8); matriu exacta de Secretaria/Gestió/Facturació i actor de purga; còmput tècnic dels tres mesos al final de mes i excepcions; tractament dels tipus 5–8 aprovats històricament que no tinguin `UC116_DOC`.
2. **Configuració/dades:** crear esquemes InnoDB amb les DDL revisades, root privat fora DocumentRoot, claus HMAC exclusives per entorn, identitat/grants per expedient, contenir fitxers públics i còpies legacy, comprovar `SIF_ENV`; **cap pas efectuat aquí**.
3. **Validacions d'entorn expressament ajornades:** HTTP-HMAC amb autenticació/CSRF, reintents i concurrència MySQL WEB↔SIF (ordre de locks), AP/ordinària després de denegació, Redsys/callback, outbox/SMTP, supressió física/backup i E2E DEV/PRE.
4. **Integració:** publicar codi en #1098 no vol dir main. Cap merge, desplegament ni activació sense autorització expressa.

**Resultat:** tres defectes addicionals corregits en els fronts propietaris i consolidats selectivament; no es dona la UC per acabada ni se substitueixen decisions pendents per defaults silenciosos.
