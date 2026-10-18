# UC-078 / UC-087 · PDF del receptor lligat al NIF/IDOtro de l'ALTA immutable

**Data:** 16/10/2026. **Tall:** main `23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c` i PR propietària #928 inicial a `905bca463f0db9732e79fbd4be3b32ccd0dd32bb`; estat **PARCIAL / NO-GO**. Aquest canvi només toca la branca PDF propietària, no crea un renderer competidor a #942. Sense merge, DDL, FTP, flags o desplegament.

## Defecte identificat i resolt en branca

El PDF fiscal existent mostrava `payload.billing.nif` sense comprovar que fos el mateix destinatari i el mateix **choice** `Destinatarios.IDDestinatario.{NIF|IDOtro}` enregistrat per l'AEAT. Els controls previs verificaven número/sèrie, data, emissor, imports i taxes, però no l'identificador concret del receptor. Aquest error pot generar un PDF materialment divergent d'una alta AEAT immutable, especialment per a IDOtro.

La correcció a `sif/src/Service/VerifactuFiscalPdfRenderer.php` (commits `7c0b468b5e653efe3bfa8bd3033abf2efb8e8ea4` i `227a7b15410c753b91335f2fe791e48b065f51c3`, **blob final `09cc59d9e60c16a2647ae1306db7982318e48ea3`**) exigeix, per F1/R1/R3/R4:

- Exactament un destinatari en l'ALTA fiscal immutable, amb `NIF` o `IDOtro`, mai ambdós. Tipus, país documental, número i nom han de concordar amb les dades que s'imprimeixen; es contrasta també el billing duplicat del snapshot quan hi consta.
- El PDF etiqueta `NIF: <valor>` o `IDOtro (tipus, país): <valor>`, escapant sempre HTML. Un NIF espanyol declarat amb domicili FR continua essent NIF; no s'infereix el tipus del país de domicili.
- Un PDF d'una factura **ja emesa** amb IDOtro es pot regenerar/recuperar des del seu registre immutable amb `SIF_UC087_IDOTRO_ISSUANCE_ENABLED` real **OFF**: és lectura documental, mai autorització d'una nova emissió o mutació de cadena.
- F2 conserva l'excepció existent perquè no inclou `Destinatarios`. La validació de camps obligatoris del PDF complet és coherent amb la nova barrera UC087 de presència Unicode significativa, inclosa la província ES. No s'imposa província espanyola a domicilis estrangers.
- Diferència en AEAT, billing congelat, doble receptor, camp buit/invisible o nom divergent → **409 conflict** en el worker documental, sense publicar un PDF inconsistent. Recuperació de job i incidència segueixen `FiscalDocumentJobProcessor`; no modificar alta fiscal ni crear refund.

**Codi i proves del mateix front:**
- `sif/tests/Unit/VerifactuFiscalPdfRendererTest.php`: fixture AEAT amb destinatari explícit, prova de NIF exterior, IDOtro OFF llegible, 8 variants de discrepància i 17 inputs invàlids de dades postals, conservant els altres tests. Commits `dc32b00970dc325d6959c53ef787cb85c16738ce`, `196122f441dd365a525e93a929f9b177bfab8ac0` i `2cc41c21b50ac1c17390ee2bdfd249e8f13d48c6`.
- `sif/tests/run-uc087-pdf-identity-no-db.php` (blob **`840f3ffabf768e7b0d31469653db9a6dd59fc056`**) prova per Reflection el mètode real del renderer, sense DOM/PDF engine/DB, inclosa lectura d'IDOtro històric amb gate OFF. Commit `5f55fedb90285f29e62b3b9972088f7d921f259e`.
- `.github/workflows/uc078-pdf-custody.yml`: afegeix lint i runner focal dins el workflow existent de #928, commit `5d9c5c9795467bbe2467ccc3e35348d00838ba33`. És preparació de CI, no PASS remot.

## Evidència executada i límits

- **11 PASS / 0 FAIL locals** amb el *cos exacte* de `immutableRecipientIdentifier()` extret del blob final i inserit en classe PHP minimal per provar la lògica; empremta FNV32 verificada idèntica a la font del mètode de GitHub (**2727 caràcters, FNV32 `b2e32c9b`**); sintaxi PHP **PASS**. `SifException` local simulat amb codi 409. Són proves de mètode aïllat, **no** la suite completa del repositori.
- **NO EXECUTAT en aquest HEAD:** `run-uc087-pdf-identity-no-db.php` amb autoload i classe completa reals, `run-uc078-renderer-pure.php` amb motor sintètic, PDF bytes veritables/QR òptic, MySQL/locks, worker/recuperació, HTTP ACL, SMTP, AEAT, DEV/PRE/PROD. Cap PASS històric transferit.
- Els codis compartits de NIF/IDOtro viuen a #942/#945/#880; el renderer és només consumidor. #928 encara necessita reconciliació amb main i les PR documentals #876/#921/#923.

**No s'aprova cap tipus de document o règim fiscal estranger.** Tipus 07, validesa substantiva NIF/NIE/CIF, jurisdiccions IDOtro i activació internacional continuen pendents. El PDF recuperable no converteix la UC087 global en implementada ni activa.


## Addenda posterior · Fail closed del snapshot congelat (16/10/2026)

**SUPERADA PARCIALMENT** la limitació del guard inicial que comprovava l'igualtat només quan `fiscal_snapshot.invoice.billing` era un array. Una factura completa **sempre exigeix** el receptor fiscal congelat; absent, no-array o diferent de `payload.billing` → 409, sense imprimir una projecció mutable. No canvia l'excepció F2, ni imports, flags, política de re-render immutable o custòdia.

- Codi `VerifactuFiscalPdfRenderer.php` commit **bf52c667dca33bc45af8d309e554f471e5237180**, **blob a45e4660418162b55490f191be30609596a627fc**.
- Test unit existent: fixtures ara inclouen `fiscal_snapshot.invoice.billing` exacte, commit **3869072583622a002e404d2aa3ae546ba99afcb4**; proves negatives absent/no-array, commit **0b8387554f07142658392eb3bcba035c4434bebe**, test blob **b3d7f9133f9477af2ee1e0bd5c34d14811b55085**.
- Runner `run-uc087-pdf-identity-no-db.php` ampliat amb dos rebutjos, commit **3baa366774b3cd7b405f3b36101f9e15d06fa435**, blob **53d8abfc0808c3133bcfd67008896d2789eadb2a**.
- Prova local del **mètode exacte** amb excepció simulada PHP 8.4.24: **14 PASS, 0 FAIL** i lint PASS; codi original 2727 unitats UTF16 FNV32 `b2e32c9b` **acceptava indegudament** NIF amb fiscal_snapshot.billing absent; nou mètode 2948 unitats FNV32 `80a0adab` el rebutja. Fonts verificades per empremta. [Evidència exacta](../../05-proves-i-evidencies/UC-087/2026-10-16-pdf-frozen-recipient-14-pass.md).
- **NO EXECUTAT:** runner amb autoload real, suite completa de renderer amb engine sintètic, worker de custòdia, MySQL, PDF/QR, SMTP/AEAT, CI amb passes i hosting. No extrapolar els 14 PASS al conjunt.

**No merge, FTP, DDL, desplegament ni flags activats.** #928 continua propietària d'aquest codi; la UC-087 global encara requereix reconciliació de branques i validació fiscal.
