# UC-069 · Contractes V1/V2, test-only apilat sobre #1067 (17/10/2026)

## Revalidació posterior del front propietari — corregit el downgrade UC087, preservada la província V1

**#1067 actualitzat:** `integration/uc069-v2-atomic-sif-20261017@a05ec91dbf3c55618b9286ba67da7ec0f799d891`, `intranet/SifUc004IssueCommand.php` **blob `51090ba91cdae8ccfaeeffc2a5f7226332d7c6e6`**. El nou comandament requereix `UC004_RECIPIENT_CONTEXT_VERSION>=2` per tota **confirmació** i pels camps `billing_country`, `billing_id_type`, `billing_id_country` i `billing_document` d'una preview. En canvi, la **província sola durant una preview consultiva V1** està admesa expressament perquè el contracte V1 existent sí que accepta/transmet aquest context sense autoritzar emissió. El runner propietari `test-uc069-recipient-v1-gate.php` ho comprova.

**Correcció de l'arnés d'aquesta PR #1071 (test-only):** el doble inicial de client V1 no acceptava cap argument de context i produïa un fals FAIL sobre la província. Aquesta hipòtesi no reflectia el contracte V1 d'UC004, i **queda SUPERADA PER** la nova versió del runner `intranet/tests/test-uc069-signed-client-v1-no-db.php@4812f200ddce0662d74458d3d181a8a2c3f94f75`. Ara la signatura V1 sintètica accepta context de província però continua rebutjant tota identificació fiscal UC087 i consentiment V2.

**Matriu PHP local (8.4.24, `php -n`, sources exactes GitHub):**
- Contra `SifUc004IssueCommand.php@f1b14f3a37a75daa35d44e4d7b9ac850eeeb0eb4` (estat anterior de #1067): **3 PASS / 4 FAIL, exit 1**. Els quatre casos vermells són país de domicili, tipus/país documental i confirmació. La preview amb província V1 és legítima i PASS.
- Contra el nou blob **`51090ba91cdae8ccfaeeffc2a5f7226332d7c6e6`** de #1067: **7 PASS / 0 FAIL, exit 0** (preview sense context, preview només província, quatre declaracions d'identitat rebutjades i confirmació rebutjada).
- Altres tres suites de la #1071 contra el codi de #1067: **48 + 9 + 14 PASS / 0 FAIL**, per un total actual **78 PASS / 0 FAIL**. `git hash-object` i `php -n -l` dels fitxers materialitzats coincidien amb el HEAD/candidata i tots els lints PASS.
- Runner SIF pur propietari (24 PASS) és addicional, sense sumar-se al nombre de tests nous de #1071.

**SUPERADES PER aquesta revalidació:** la matriu anterior de 2 PASS/5 FAIL amb doble V1 sense argument de província i la de 3 PASS/4 FAIL (d'ara endavant només antecedent del codi antic). El defecte UC087 de perdre país/tipus/document/consentiment queda **corregit EN BRANCA #1067, NO A MAIN**. El gate d'aquesta PR és verd localment, però els workflows de CI encara no tenen PASS acreditat (runs preexistents amb 0 passos o pendents); no es declara HMAC, HTTP, MySQL, fiscalitat internacional ni multireceptor completats.

---

## Comprovació independent del guard fiscal SIF (sense modificar #1067)

També s'ha executat **el runner existent del front #1067**, sense copiar-lo ni modificar-lo:
- `sif/tests/run-uc069-sapi-consent-no-db.php` Git blob `bbcd51f9e7f677aa2e76323122f6235243e5824f`.
- `sif/src/Service/InvoiceBeforePaymentFiscalConsentGate.php` Git blob `34931684362d06c39f271065af90eb626f49f66d`.
- `sif/src/Exception/SifException.php` Git blob `666b776e462322f5112b52908a178e9a026cc979`.

Els tres fitxers s'han reconstruït localment byte a byte, amb `git hash-object` idèntic als blobs del HEAD propietari, i els tres `php -n -l` han passat. Executat amb **PHP 8.4.24**, `php -n sif/tests/run-uc069-sapi-consent-no-db.php` → **24 PASS / 0 FAIL** (l'única compatibilitat sense writer és TEST+CLI; HTTP TEST simulat, local/DEV/PRE/PROD no bypass). És prova d'un **predicat pur de seguretat**, no emissió real, sessió HTTP, persistència ni validació AEAT. Aquest PASS no converteix en verd el test de downgrade V1, que continua **2 PASS / 5 FAIL** al mateix HEAD.

---

## Addenda executada — matriu completa de downgrade (SUPERADA PER aquesta prova)

**Nova versió del test V1:** `intranet/tests/test-uc069-signed-client-v1-no-db.php`, Git blob **`4e27a93d20abf900703f66950a1357569947dbb4`**. Aïlla una instància del doble client V1 per a cada cas, no s'atura en la primera fallada i manté l'oracle `503 abans de qualsevol crida`.

**PHP 8.4.24 amb les fonts canòniques exactes i `php -n`:**

| Subjecte | Preview consultiva | País | Província | Tipus document | País document | Document | Confirmació | Total |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| #1067 `SifUc004IssueCommand.php@f1b14f3a37a75daa35d44e4d7b9ac850eeeb0eb4` | PASS | FAIL | FAIL | FAIL | FAIL | PASS | FAIL | **2 PASS / 5 FAIL, exit 1** |
| Versió corregida històrica `95f74eb8ab13bc04004db081ead3f616a38b5edc` | PASS | PASS | PASS | PASS | PASS | PASS | PASS | **7 PASS / 0 FAIL, exit 0** |

El primer control negatiu del test anterior acabava amb `exit 255` després del primer `LogicException`; **SUPERAT PER** aquesta matriu completa amb `exit 1` i cinc defectes observables. No ha canviat el codi propietari de #1067, que segueix sense la correcció. **El gate de la PR apilada roman deliberadament FAIL.** Prova real contra la classe exacta i altres dependencies sintètiques; no és HMAC HTTP ni comprovació fiscal normativa.

---

## Referències exactes i autoritat

- **Branca base propietària:** `integration/uc069-v2-atomic-sif-20261017` (PR #1067), HEAD fixat a `8c046c4e763b6a533af3ae43009650c08c16af10`. Aquesta candidata es basa en el mateix codi; la PR de tests apunta a **#1067, no directament a main**.
- **Main canònic inicial:** `489c2bcff4a1dae1b95c369c171e817f199a1142` després de #1063 (nucli NIF/IDOtro) i #1065 (registre de decisions UC069/087/088).
- **Històric evitat:** #1068 tenia el validador/comandament/sessió duplicats dels de #1067. Aquest lot **només porta quatre proves úniques, CI propi i documentació**, sense modificar ni el comandament signat, ni les rutes, ni el registre de decisions. La implementació correctiva correspon al front #1067.
- **Governança:** `AGENTS.md`, `DEC-UC069-CONFIRM-2026-10-16-01`, protocol de decisions i DEC-FRAC. No es crea cap nova aprovació fiscal, no es modifica `original/` ni `codi-drive/`.

## Defecte reproduït a #1067: downgrade fiscal a client V1

Fitxer únic propietari: `intranet/SifUc004IssueCommand.php`, blob `f1b14f3a37a75daa35d44e4d7b9ac850eeeb0eb4`. La comprovació de `UC004_RECIPIENT_CONTEXT_VERSION` només reclama la versió 2 quan es declara `billing_document`. Quan un client amb capacitat 1 té un mètode PHP de cinc/sis arguments, els arguments extra amb país, província o `confirmed_fiscal_snapshot` són ignorats sense error. Per tant, una crida que aparenta signar el context podria haver-lo descartat.

**Prova negativa real executada:** s'ha reconstruït la font #1067 byte a byte en un arbre PHP local privat (`git hash-object` = `f1b14f3a37a75daa35d44e4d7b9ac850eeeb0eb4`), juntament amb el validador i el runner exactes. Amb PHP 8.4.24, `php -n intranet/tests/test-uc069-signed-client-v1-no-db.php` retorna **exit 255**, després de passar el preview V1 sense context, en la línia 47: `V1 client silently accepted country declaration`. Això és **FAIL funcional del codi de #1067** i és un gate vermell explícit, no una fallada d'infraestructura ni un FAIL de MySQL.

**Patch acotat a aplicar pel propietari #1067 (comunicat al seu fil):** un preview V1 sense declaracions pot seguir sent consultiu; qualsevol preview amb `billing_country`, `billing_province`, `billing_id_type`, `billing_id_country` o `billing_document`, i **tota confirmació**, requereix `UC004_RECIPIENT_CONTEXT_VERSION >= 2`; altrament 503 *abans* de trucar al client. No relaxar HMAC, CSRF, autorització o el 503 del punt HTTP.

La correcció focal existeix com a antecedent al blob `95f74eb8ab13bc04004db081ead3f616a38b5edc` de la branca històrica #1068: provada localment amb el mateix runner, **7 PASS / 0 FAIL**. **No es copia aquest PHP a la PR test-only** ni s'atribueix a #1067 fins que el propietari el publiqui.

## Runners exactes, SHA i resultats

| Ruta nova | Blob Git i evidència sobre la base #1067 |
| --- | --- |
| `intranet/tests/test-uc069-v2-input-no-db.php` | `108f4d0e68063d5e8e14c654b3c20be5535ed5b2` · **48 PASS / 0 FAIL** |
| `intranet/tests/test-uc069-signed-client-v1-no-db.php` | `186c84aedb57d81fc473c3835aaf8d7ca92bf233` · **FAIL reproduït** a #1067, exit 255; amb fix proposat, 7 PASS |
| `intranet/tests/test-uc069-signed-client-v2-no-db.php` | `6188ece5434db95853138e5707614c4b5049fb96` · **9 PASS / 0 FAIL** amb doble que captura arguments, no HMAC real |
| `intranet/tests/test-uc069-session-principal-no-db.php` | `b461b7fd42ae6cd4f23a1ca3a102c4ed7ff9f214` · **14 PASS / 0 FAIL** amb classes de sessió sintètiques |

PHP CLI 8.4.24, `php -n` sense `mbstring`. **7 lints PASS** dels tres components propietaris (#1067) i quatre runners. Les tres suites compatibles sumen **71 PASS** a #1067, mentre la quarta **FAIL** per un defecte reproduït (no declarar 78 PASS al HEAD propietari). Amb la correcció candidata provada aïlladament: 78 PASS, però **NO és el HEAD de #1067**.

Nou CI: `.github/workflows/uc069-owner-v2-boundary-regressions.yml`, focal, sense secrets/BD, que executa els quatre runners i detectarà el defecte quan GitHub Actions realment executi passos. Cap PAS CI acreditat per aquesta PR mentre no es comprovi el job.

## Frontera i dependències conservades

- **HTTP INTRANET i SIF:** #1067 manté el proxy inicial **503 literal** abans de dependències/configuració; cap flag ON ni desplegament. Aquest lot no obre endpoints.
- **Identificació internacional:** país de domicili fiscal i país documental són independents (FR + NIF espanyol no implica IDOtro); nucli pur #1063 és a main, però emissió IDOtro OFF i tractament 07/NIF censal/CP no ES romanen **PENDENT VALIDACIÓ FISCAL** (#942/#945/#928).
- **Multireceptor:** #856 només té guarda de declaració congelada; la ruta N factures / 1 CHARGE encara no té executor aprovat. #962 manté guard fail-closed del worker per a més d'un receptor. No inferir receptors fiscals diferents a partir de participants.
- **Persistència i replay:** #1067 és propietària dels writers `InvoiceBeforePaymentFiscalConfirmationRepository`, consentiment/versió i auditoria. Aquest test pur no prova MySQL/InnoDB, conflictes de replay, cadena fiscal ni AEAT.
- **Altres fronts:** #852 escolar/F-03, #1064 client HMAC font, #944 UI/complementària, #946 projecció, #976 GRUP. No duplicar.
- **NO EXECUTAT/NO-GO:** PHP/HTTP HMAC real, MySQL, concurrència, Redsys, XSD/AEAT, PDF, SMTP, hosting i build/desplegament. No merge, FTP, migracions, flags ni secrets.

**Estat:** test-only **DRAFT apilat** sobre #1067; bug específic reproduït, correcció pendent del front propietari. UC-069 global **PARCIAL / NO-GO**. 

## SUPERADA PARCIALMENT · execució exacta sobre el HEAD actual de #1067 (17/10/2026)

Els FAIL d'aquest dossier són **històrics** de l'antic dispatcher `f1b14f3a`; no s'han de traslladar a la versió actual. La propietària #1067 té ara `SifUc004IssueCommand.php` blob `51090ba91cdae8ccfaeeffc2a5f7226332d7c6e6` i validador `4f93735e920fb31bfebbeb80e0a78bf7a5969ce3`. Les fonts productives i els dos runners nous han estat reconstruïts **byte a byte** a PHP 8.4.24 (`git hash-object` de cada fitxer):

- `php -n intranet/tests/test-uc069-signed-client-v1-no-db.php`, runner blob `4812f200ddce0662d74458d3d181a8a2c3f94f75`: **7 PASS / 0 FAIL, exit 0**. V1 només admet preview consultiu; el contracte V1 existent suporta província en preview sense autoritzar emissió. País, tipus/país documental, document corregit i **tota confirmació** exigeixen V2 i fallen amb 503 abans d'invocar el signador V1. L'afirmació anterior «5 FAIL encara a #1067» queda **SUPERADA PER aquest resultat i el blob actual**.
- `php -n intranet/tests/test-uc069-signed-client-v2-no-db.php`, runner blob `6188ece5434db95853138e5707614c4b5049fb96`: **9 PASS / 0 FAIL, exit 0**. Conserva IDs, país de domicili separadament del país del document, fingerprint, consentiment literal `true`; casos invàlids rebutjats abans del client.
- `php -n sif/tests/run-uc069-explicit-e1-no-db.php`, builder blob `5d64e8c97ecc2e74309447557b436ad0ae4496a2` i runner `48274f2c6abc642118076d6a37277b8b5a094a92`: **20 PASS / 0 FAIL**; evita inventar `E1` sense causa explícita.
- Lint PHP dels sis fitxers del lot anterior: **6 PASS**. Evidència detallada: [manifest local d'execució exacta](../../05-proves-i-evidencies/UC-069/2026-10-17-owner-v1-v2-and-e1-executed.json).

Els sis fitxers de la PR apilada #1071 ja s'han promocionat literalment a #1067, i el central `InvoiceService` i tres tests provenen de #1070. **Cap de les tres execucions és un HMAC/HTTP real ni prova de BD**, i les altres suites de #1071 no s'han tornat a executar en aquest increment. No són «78/78 PASS» del total de #1071. #1067 continua DRAFT, HTTP 503 incondicional i IDOtro OFF; no merge, DDL, FTP, activació ni desplegament.
