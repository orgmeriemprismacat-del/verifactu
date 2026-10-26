# UC-082 — compatibilitat amb el resolutor concurrent UC-053

**IMPLEMENTAT EN BRANQUES / PROVAT LOCALMENT. UC-082 global PARCIAL.** Continuació de l'encàrrec d'implementació, sense merge, desplegament, FTP, migració ni activació. Es preserven els [dossiers anteriors](03-consulta-revalidacio-i-inventari-v2-2026-10-16.md).

## Fonts i canvi concurrent

| Font | SHA fixat | Estat |
| --- | --- | --- |
| main | `ac7ca979e6e9019bf425f60054038c9f60a8b6d4` | Reconsultat, sense cap integració d'aquest lot |
| #992, increment anterior | `e7c07ff22e5a0e74122a7c9aed23389de1baa876` | Consulta/recheck V2, base d'aquest canvi |
| #918, correcció aportada anteriorment | `f9e673df00c8a704079ff2bd5102675ba1a3878d` | FULL/RELATIONS_ONLY, preservats pel nou head |
| #918, nou front concurrent | `83c09190fd998131f7d7dea368efbc1c64392b7c` | Inclou `86929a29f6570018926e14b18f150f7b5cc12deb`: lector live, resolució per item i regressió de compatibilitat |
| #926 | `c6ebaaa49a3158c29a49a6f3156fe6d5890ec281` | Fingerprint amb precisió màxima de sis decimals |
| #946 | `1579155deca390e8cf64db44ef6db05648faa41a` | Resum versionat/recuperació, dependència separada, no executada aquí |
| #903 | `fbb3e7977703031fc719317368dfbe58dc37216d` | Projecció monetària ordinària, lectura estàtica; no copiada ni modificada |

El nou #918 s'ha detectat **abans del lliurament**, per lectura de la referència Git. No s'ha sobreescrit amb el head anterior ni s'ha recreat el seu resolutor. La correcció d'UC-082 s'aplica només als seus fitxers. Les regles DEC-GOV i DEC-FRAC de l'auditoria continuen vigents; no hi ha una regla fiscal nova.

**SUPERADA PER aquest tall:** l'absència total de resolució UC-053 que descriu el dossier 03. En branca ja hi ha `SifLegacyReconciliationService`, `PdoLegacyDivergenceSource` i `PdoLegacyDivergenceStore`, amb lectura per item, intent durable, comprovació de dues lectures i resolució dels casos suportats. Cap d'aquestes peces és a main pel fet d'existir a #918.

## Defecte reproduït i correcció pròpia

`UC082-JSON-ORDER-01`: `LegacyReconciliationRunRepository::validateItem()` calculava el hash dels membres retornats pel JSON emmagatzemat en el seu ordre de presentació. El runner **exacte** de #918, `sif/tests/run-uc053-uc082-compatibility-no-db.php`, donava **2 PASS / 1 FAIL** contra el repositori de #992 publicat a `e7c07ff`. És una reproducció PHP del validador real, no una prova MySQL.

El validador ara comprova primer que el pla esperat conserva l'empreta congelada original i que la fila referencia aquella mateixa empreta. Després compara el contingut estructurat amb les claus d'objecte normalitzades recursivament. No canvia hashes existents ni reescriu JSON de la BD. Conserva l'ordre de llistes, tipus escalars, camps absents/extres i distinció entre objecte i llista JSON; un canvi d'un cèntim continua fallant.

Classificació del lot: repositori **ADAPTAT**; dos runners nous **CONSOLIDATS A LA CANDIDATA**; dossier/evidència nous **REVALIDATS**. #918/#926 continuen **PENDENTS DE PROMOCIÓ** pels seus fronts, amb compatibilitat local comprovada. `original/` i `codi-drive/` no s'han editat; no aporten un substitut vàlid dels contractes nous i la matriu de procedència anterior es conserva.

## Recorregut comprovat entre els dos serveis

1. El `LegacyReconciliationBatchService` i repositori reals creen un lot V2 amb els seus items i incidència, sobre el PDO simulat de la suite existent.
2. El `PdoLegacyDivergenceStore` real de #918 llegeix **l'item produït efectivament pel pla V2**, incloent-ne l'empreta i la versió. El test simula normalització d'ordre dels membres en emmagatzematge.
3. El servei real UC-053 amb actor/versió/motiu persisteix intent i resultat sobre el pont PDO sintètic. Una font sintètica proporciona dues lectures concordants del cas simple: UUID, IDPAG, import, estat, grup, marcador i enllaç WEB. El servei posa l'item en RESOLVED.
4. Repetir el lot UC-082 reutilitza el run, accepta les claus reordenades i conserva RESOLVED, el resolver i l'evidència congelada. Repetir la petició UC-053 reutilitza el rebut terminal sense una tercera lectura ni nous events.
5. La incidència del run i `ECONOMIC_SCOPE_NOT_VERIFIED` es mantenen; resoldre un item no declara conciliat el lot global. La consulta del panell/API reflecteix l'estat de resolució persistit.

El pont de prova només enllaça files sintètiques dels **dos repositoris reals**; no és un motor SQL, ni prova rollback, locks o durabilitat InnoDB. La font sintètica del roundtrip no acredita el lector live. Aquest lector es prova separadament amb els doubles del runner propietari, amb els seus límits explícits.

Rutes i configuració del CLI/API/panell UC-082: dossier 03. Entrada UC-053: `sif/scripts/reconcile-legacy-divergences.php` de #918, CLI privada amb `preview`, `inspect` i resolució explícita `--apply`, només DEV/PRE i rols privats denegats per defecte. **No s'ha executat --apply amb configuració o dades reals.** La recuperació de resum continua delegada al seu front #946, sense còpia del reparador ni tancament automàtic d'incidència global. No s'emeten factures, pagaments, documents ni comunicacions en aquest recorregut de prova.

## Proves executades d'aquest tall

PHP 8.3.6 amb les fonts fixades; sortides i blobs a [l'evidència](../../05-proves-i-evidencies/UC-082/2026-10-16-resolver-compatibility.txt).

| Prova | Resultat |
| --- | --- |
| Batch propi amb inspector actual de #918 | **66 PASS / 0 FAIL**; els contractes congelats V1/V2 es conserven |
| `run-uc082-evidence-order-no-db.php` | **11 PASS / 0 FAIL**; ordre de membres a diverses profunditats i preservació de tota la resta |
| Runner de compatibilitat exacta #918 → repositori corregit | **3 PASS / 0 FAIL**; baseline **2 PASS / 1 FAIL** preservada com a defecte reproduït |
| `run-uc082-uc053-roundtrip-no-db.php` | **6 PASS addicionals**, després dels 66 de base; no es compten els 66 repetits com a casos nous |
| Consulta independent / guardes de rutes | **10 PASS / 6 PASS**, respectivament, sense HMAC ni HTTP positiu |
| #918: identitat, compatibilitat, workflow i PDO | **19 / 10 / 43 / 34 PASS**, respectivament; execució local pròpia sobre font publicada |
| Acceptació exacta #997 sobre inspector actual #918 | **11 PASS / 0 FAIL** |
| #926: unitàries / contracte CLI | **27 / 12 PASS** |
| PHP propi / JS | **Lint 16/16 PASS**, sintaxi dels dos JS/CJS PASS |

**NO EXECUTAT:** MySQL/InnoDB, concurrència real, HMAC/sessió/CSRF positius, navegador (Chromium absent), flux HTTP/hosting, dades reals, recuperació real #946, transport d'avisos, SMTP/AEAT/PDF, suite global/CI o E2E. El runner MySQL segueix preparat i sense executar; no s'han reprès verificacions expressament ajornades.

## Pendent real per tancar UC-082

El recorregut d'identitats i el retorn al resolutor per item estan implementats en candidates compatibles. La #918 també compara el cas econòmic simple. **Encara falta** cobertura financera autoritativa dels casos compartits/transformats, múltiples factures, fons i historial complet, amb derivació i resolució pel domini corresponent. No és només configuració o validació d'entorn.

El batch UC-082 conserva `IDENTITY_ONLY` i no copia aquella comparació individual dins el pla congelat. Les comprovacions econòmiques detallades s'obtenen al recheck UC-053, amb evidència nova, no reescrivint el diagnòstic antic. El marcador agregat necessita aquest tancament de cobertura abans de poder definir una resolució global; no s'elimina perquè un cas simple passi.

Integració autoritzada de branques, qualificació d'esquemes i permisos, captures reals de les dues fonts, proves d'errors/concurrència/recuperació i canals/avisos continuen pendents separats. Aquesta auditoria no els converteix en PASS ni autoritza operacions. **UC-082 no declarada acabada.**
