# UC-002 — Reconciliació Git amb main i comprovació nativa del contracte de factura

**Data:** 21/10/2026. **PR propietària:** #903. **Objecte:** consolidació no destructiva de la mateixa branca, comprovació de l'ACK i estat explícit de la integració; NO implica aprovació de desplegament ni canvi fiscal.

## Baselines revisades i integració feta

- HEAD de la branca abans de la reconciliació: `3adf40d0b720c8e692b8395b031c0504163b1653`.
- Nou `main` incorporat: `97db7114644136f448e57018acf23a150471c986`, després del tall `e97d239b3d015990aad70b7411b7ee55629d55ae`.
- Comparació GitHub abans de fusionar: **144 ahead / 3 behind**, 181 rutes modificades a #903 i 26 a main des del tall anterior, **cap coincidència de ruta**.
- Arbre de #903: `0b6bf4f8706093105012e0064afb5db56c8e5d54`; arbre de main: `60ed5e5e20f335e5fd88158d8b42bbe26bcf5dfd`.
- Nou arbre Git: `187ec8220affd028043641be76352b7d4fa3b01c`.
- Commit de merge **exclusivament a #903**: `14cf51599f1a764ab35912f253a057dc134e1e6b`, amb primer pare de la branca i segon pare de main. Actualització del ref sense força i amb protecció `expected_sha`.

**Verificació abans d'actualitzar el ref:** els tres arbres recursius de GitHub tenen `truncated=false`. **181/181 blobs del codi de #903 preservats** i **26/26 blobs canviats recentment a main preservats**; zero pèrdues als dos conjunts. Després del merge, GitHub confirma la PR **OPEN/DRAFT**, `145 ahead / 0 behind` i 181 fitxers al tall comprovat. **Cap merge de #903 cap a main**.

## Contracte del rebut actualitzat per un altre front abans d'aquest tall

S'ha comprovat que la mateixa branca ja incloïa, abans del merge, les modificacions de `SifPaymentCommandResult::execute()` per validar `expectedInvoiceUuid`, i el controlador `efectuarPagament.php` ja passa `$uuidFactura` amb `requireInvoice=true` per a compensació UC-006. No s'ha duplicat ni sobreescrit aquesta implementació concurrent.

**Blobs en aquest tall:**
- `intranet/SifPaymentCommandResult.php@5e46769b634a3f9c478525ae0d1ac042391ed518`.
- `intranet/tests/uc002-expected-invoice-ack-contract-test.php@84c2f7dbd55c0127f75a4807d91b7ea29751a41b`.
- `intranet/tests/uc002-ack-invoice-target-test.php@dcc5b01d32048eb53a3d5436b37827544960c54a`.
- `intranet/ajax/alumnes/efectuarPagament.php@39439e04db86a64c38bc51810c258aa8f03816ac`.

**Proves natives reexecutades** amb PHP CLI 8.4.24 i Node v22.16.0, arxius locals ja materialitzats amb `git hash-object` igual als blobs del repositori:
- `uc002-expected-invoice-ack-contract-test.php`: **27 PASS / 0 FAIL**, exactament el test canònic.
- Helper `Uc002PaymentFailureOutcome`: **20 PASS / 0 FAIL** en el focus de comportament pur, no el test canònic complet.
- Helper `Uc002CreditApplicationInput`: **36 PASS / 0 FAIL** en el focus de comportament pur, no el test canònic complet.
- Funció del guard d'ACK JS: **8 PASS / 0 FAIL** en execució focalitzada (no tota la suite).
- `php -l` sobre el wrapper i els tests d'ACK materialitzats: **3 PASS**.
- `uc002-ack-invoice-target-test.php`: **16 assercions funcionals PASS**; l'última comprovació d'integració estàtica ha fallat **només perquè el controlador de GitHub de 10 KB no estava materialitzat al directori local del test**. Aquest error de fixture **no** es pot comptar com a prova que el controlador sigui correcte ni com una fallada funcional confirmada. GitHub confirma el cablejat estàtic al blob remot, però queda pendent executar el test íntegre en un checkout complet.

[Log separat amb les execucions i límits](../../05-proves-i-evidencies/UC-002/2026-10-21-ack-native-and-main-merge.log).

## Fronts funcionals pendents

El controlador del pagament continua amb 503 **abans de dependències**; `mostrarModalInfoPag.php`, `uc002ModalConsulta.php` i `buscarInfomacioPagament.php` també mantenen el 503; els dos mutadors GET de consulta mantenen el 410. No hi ha un bypass autoritzat.

Encara no existeix `intranet/SifInternalInstallmentClient.php` dins #903; el controlador fa `is_file` i rebutja amb 503 si falta. La PR #929 continua sense la font independent bancària/comptable real aprovada i sense el callback de l'emissor fiscal MANUAL F1 canònic en la mateixa PDO. No crear aquí un escriptor fiscal alternatiu. #1167/#1130 (modal/notes) tampoc estan fusionades, i els blocs de notificació/projector continuen subjectes a les seves acceptacions. DEC-UC088 (un receptor fiscal per CHARGE) es manté vigent.

**NO EXECUTAT** sobre l'arbre complet reconciliat: `bash intranet/tests/run-uc002-tombstones.sh`, MySQL8/dues sessions, HMAC/CSRF/ACL HTTP, navegador, worker/SMTP, AEAT, DEV/PRE/PROD. **Estat de la branca:** divergència de Git resolta en el tall revisat, guarda d'ACK prevista i documentada; **UC-002 global PARCIAL/NO-GO** per dependències d'altres fronts i acceptació no executada. Sense DDL, migracions, activació de flags, FTP, cobrament ni desplegament.
