# UC-111 · Preflight dels candidats de concessió postpagament

**Data:** 27/10/2026 (Europe/Madrid) · **Propietària:** PR #1109 · **Estat:** implementat en branca, prova offline acotada, entorn no verificat.

## Defecte i recorregut protegit

`NovicePromotionGrantReconciler::run()` consultava les operacions JASOM aprovades i amb factura pagada mitjançant `commercial_operation` + `discount_validation` + `factura`, però lliurava directament el resultat `PDOStatement::fetchAll(PDO::FETCH_COLUMN)` al bucle d'emissió. No exigia una llista de cadenes UUIDv4 canòniques, úniques ni limitada al nombre de candidats. Una font amb dues files per la mateixa operació podia produir dues crides a `issueForOperation` i comptar una repetició com a segon resultat de batch. La protecció UNIQUE del dret evita una segona concessió econòmica, però no justifica acceptar la font inconsistent ni una falsa comptabilització.

**Correcció executable:** mètode privat `requireCandidateRows(mixed $rows, int $limit)`, aplicat **abans** de crear el resum i abans de la primera crida a `NovicePromotionGrantService::issueForOperation`. Exigeix resultat `array_is_list`, mida menor o igual al límit, UUIDv4 ASCII minúscules exactes, sense blancs, truncaments o duplicats. Error 503 per consulta/rowset invàlida; 409 per identificador no canònic o duplicat. Cap `INSERT`, segon intent, casella de concessió o canvi de decisió comercial en aquest preflight; una font dubtosa deixa el lot sense processar.

El reconciliador continua comprovant conciliació del pagament i validació de Secretaria a través del servei de concessions real; els guards aprovats d'un únic dret per persona, idempotència, bloquejos i rollback no canvien.

## Proves executades amb PHP natiu

**PHP 8.4.24**. Construït un *checkout parcial local* de codi real amb l'autoload funcional mínim (cap repositori Git remot disponible dins del contenidor). SHA1 de Git blob verificats amb `git hash-object`:

- Reconciliador real `sif/src/Service/NovicePromotionGrantReconciler.php`: `bec79b89b8bbcfa10c3a266a74605a7514d34448`.
- Test executable publicat `sif/tests/run-uc111-grant-candidate-preflight-offline.php`: `4c22c1a4f5ab67fb0b4c2f56b06a0c775c9c3cea`.
- Excepció real existent `sif/src/Exception/SifException.php`: `666b776e462322f5112b52908a178e9a026cc979`.

Ordres locals: `php -l` dels dos PHP (2 PASS) i `php sif/tests/run-uc111-grant-candidate-preflight-offline.php` (**25 PASS / 0 FAIL**). El test carrega la classe real del reconciliador; utilitza una subclasse PDO/PDOStatement que retorna files sintètiques i un servei de concessions fals que només compta crides i **no pot crear drets**. Els casos inclouen conjunt buit, 2 UUID vàlids, duplicat, uppercase, no-v4, variant UUID no reconeguda, valors null/numerics/boolean, identificador amb espai, fila associativa/no contigua, excedir el límit, i prova amb el mètode `run()` real que confirma **0 crides al servei de concessions** per totes les fonts dubtoses. Amb dos UUID fiables, les dues crides arriben al doble inert.

En la primera execució, una fixture d'uppercase usava un UUID sense lletres; el test va fallar per un cas que no era realment diferent. La fixture es va corregir a un UUID amb `a`; nova execució completa 25 PASS. No és una fallada de producció ni una validació d'integració.

**Cobertura i límits:** el nou runner s'inclou al glob `sif/tests/run-uc111*.php` de `sif/tests/run-uc111-consolidated-offline.sh` i s'executa amb PHP PDO habilitat. El servei de reconciliació ja apareix a `sif/config/pay-domain-deployment.json`; cap canvi al manifest ni nova dependència d'execució. **No s'ha executat la suite consolidada completa** sobre el HEAD final, ni servidor MySQL real, concurrència intersessions, HTTP/HMAC, SMTP, concessió de saldo real ni tall de Secretaria. Les proves aïllades no autoritzen desplegament.

**No-GO:** el handler de Secretaria manté HTTP 503 incondicional, les flags segueixen OFF. No merge a main, DDL, migracions, FTP, correus o operacions fiscals reals. #1173 continua pendent de qualificació i cutover, sense reobrir les decisions aprovades.
