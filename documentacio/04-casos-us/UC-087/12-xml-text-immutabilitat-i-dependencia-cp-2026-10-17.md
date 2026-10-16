# UC-087 · XML segur abans del freeze i dependència de codi postal no-ES

**Data:** 17/10/2026 · **Estat:** implementació parcial en PR #942 / **NO-GO UC-087 global**. Document de continuació del dossier 11; no substitueix ni elimina els dossiers anteriors, la decisió parcial o els estats pendents de fiscalitat.

## Baseline i dependències llegides

- `main`: **89859625f94629c56d83649cf7c62358a962f22d**. `AGENTS.md`, `00-control/01-governanca/registre-decisions.md` SHA **1515b87bb4a6f8605ffb00e57e5cab240751fd62**, protocol SHA **cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da**, la decisió parcial `DEC-UC087-DADES-FACTURACIO-2026-10-16-01` (encara només a #942), documents UC087 00–11 i les PR propietàries revisats. El registre canònic de main no conté una DEC-UC087; **no** deduir-ne aprovació fiscal per estar publicada en draft.
- PR #942 inicial d'aquest lot: **2bb4f380e56dd8f99e8a8a08aa2beac5156ab519**, draft, no mergeable; s'han publicat els canvis exclusivament en aquesta branca.
- Consumidors #945 (WEB/PAY) i #928 (PDF) continuen amb branques pròpies obertes i sense integrar, i no s'han modificat els seus fitxers aquí; dependències estrangeres/rectificatives #880, operador #944/#852 i F01 #856 segueixen sense GO.

## Defecte verificat i codi corregit

El control de presència de `InvoicePayloadValidator` i `FiscalSnapshotFactory` utilitzava `preg_match('/[^\\p{Z}\\p{C}]/u')`; aquest patró obliga a tenir text significatiu però **no impedeix caràcters prohibits per XML inserits en una cadena visible**, p. ex. `"Jo\\x00an"`, `"Jo\\x01an"` o `"Jo\\u{FFFE}an"`. En reproducció de la mateixa expressió PHP abans del canvi, aquestes cadenes donaven `1`. No s'ha invocat cap DB ni creat cap factura.

**Correcció tècnica d'integritat, no nova regla fiscal:** nova classe pura `sif/src/Service/FiscalTextXmlGuard.php` (Git blob **c1ef7bff110ba6864bebb650fbf64ee992d69808**), que exigeix text significatiu Unicode **i** conjunt `Char` vàlid d'XML 1.0 (W3C) sense canviar nom, accentuació, combinacions Unicode legítimes ni caràcters `&`/`<` que els serialitzadors han d'escapar. Es reutilitza a:
- `sif/src/Service/InvoicePayloadValidator.php`: Git blob **5291d8e23962342192dd4bfdc43650e323e74e7f**, rebutja el nom/NIF tècnicament impossible ja a l'entrada.
- `sif/src/Aeat/FiscalSnapshotFactory.php`: Git blob **ec5b8077e965a429ffd598f34ef25affef16d850**, rebutja nom, adreça, CP, població i província ES abans del freeze irreversible. Preserva la llista de camps vigent i l'excepció `F2/R5`; no modifica imports, hash, AEAT records, PDF, DS_ORDER ni flags.
- `sif/tests/run-uc087-issuance-boundaries-no-db.php`: Git blob **b8c68d710be4e72f3252f1593770261460b36f33**, **38 assertions noves publicades** (5 caràcters il·legals × 5 camps, 5 casos addicionals del validador i una cadena XML-escapable legítima). **NO EXECUTAT** aquest runner íntegre amb totes les classes/entorn del repositori al HEAD actual.
- `sif/tests/run-uc087-xml-text-pure.php`: Git blob **099d37fcc2adde301bd2cba5e727c953734f3b96**; **32/32 PASS / 0 FAIL** amb PHP CLI 8.4.24 normal i amb `php -n`; lint de classe i runner PASS. Tots dos fitxers executats localment coincideixen amb el Git blob de GitHub verificat per `git hash-object`. **No és prova de congelació integrada.**
- Workflows `.github/workflows/uc087-issuance-boundaries-no-db.yml` Git blob **67c0609ae59bbc3061c7fe1bb01b72b8d5434d77** (PHP 8.2/8.4 + `php -n`) i `.github/workflows/uc087-recipient-no-db.yml` Git blob **a98c45616cb39f1e8d09ac0315391d28d374be3f**: paths, lints i execució del nou runner. La CI remota encara no aporta PASS acreditat.

**Proves i font tècnica:** XML 1.0 Fifth Edition, regla `Char`: https://www.w3.org/TR/xml/#charsets ; [evidència vigent 32/32](../../05-proves-i-evidencies/UC-087/2026-10-17-xml-text-pure-32-pass.md). Revisió estàtica del lot: **10/10 PASS** sobre els blobs publicats.

## Dependència funcional real no modificada unilateralment: CP destinatari no-ES

L'AEAT assenyala al manual de l'aplicació gratuïta VERI*FACTU que província i CP del destinatari **no són obligatoris** si el país del domicili no és Espanya: https://sede.agenciatributaria.gob.es/Sede/ayuda/consultas-informaticas/presentacion-declaraciones-ayuda-tecnica/aplicacion-gratuita-verifactu-aeat/emision-facturas.html . Tanmateix, la decisió interna UC087 parcial no ha aprovat si el CP pot ser opcional a tots els canals comercials (un requisit operatiu addicional no equival a una obligació fiscal universal).

El **triple bloqueig existent** és deliberadament coherent, però massa estricte per al cas internacional sense CP si aquest s'autoritza:
- #942 `sif/src/Aeat/FiscalSnapshotFactory.php` blob `ec5b807...`: `cp` obligatori per totes les F1/R1–R4.
- #928 `sif/src/Service/VerifactuFiscalPdfRenderer.php` blob `a45e466...`: mateix CP requerit abans de render.
- #945 `sif/src/Service/CourseBillingConfirmationPolicy.php` blob `287e7e2007c007a863dba58c4c62ac8909ac9aec`: CP de longitud 2–20 encara que el domicili sigui FR amb NIF espanyol.

**No relaxar unilateralment el SIF**: podria generar una ALTA immutable que el PDF no pot renderitzar, o un checkout que continua rebutjant la mateixa entrada. S'ha documentat el defecte, el fitxer i la prova d'acceptació coordinada als propietaris **#945 (comentari 6225915251)** i **#928 (comentari 6225916751)**, sense implementar una via competidora. Es necessita decidir si CP no-ES buit és admissible en cada canal, i si ho és provar F1 `country=FR,id_type=NIF,cp=null,address/city presents`, PDF coherent, ES sense CP/província rebutjat, cap dades inventades, cap canvis monetaris.

## Resultats independents i pendents

- **PASS executat:** 32/32 guard pur XML, dues sintaxis PHP i dues configuracions CLI; patró antic reproduït com a control negatiu local; 10/10 comprovacions estàtiques de connexió al codi i als workflows.
- **NO EXECUTAT:** nou runner integrat de 38 regressions amb `InvoicePayloadValidator` + `FiscalSnapshotFactory` de l'arbre complet, mapper/XML/XSD per HEAD final, MySQL/locks/replay, HTTP/HMAC, Redsys, PDF/QR, AEAT, SMTP i entorns.
- **Pendent de codi/decisió/dependències:** paritat WEB/PAY/SIF/PDF per CP exterior, executor PACK/GRUP N receptors (#856), classificació IDOtro tipus 02–06/07 per país, comprovació censal/NIF i decisió de política, reconciliació selectiva de PRs amb main actual.

**No s'ha fet merge, rebase, desplegament, FTP, migració ni canvi de flags.** `SIF_UC087_IDOTRO_ISSUANCE_ENABLED` segueix OFF per defecte. UC-087 continua parcial encara que aquest defecte XML de codi de #942 quedi corregit en branca.


### Addenda del mateix lot: província estrangera opcional però vàlida

Després de publicar la primera versió de l'XML guard s'ha detectat que `billing.province` **fora d'ES** és opcional, però un valor *present* podia incorporar NUL/U+FFFE o espais invisibles i quedar congelat. `FiscalSnapshotFactory` ara permet `province` absent, `null` o `''` en receptor no-ES, però rebutja qualsevol valor present sense contingut Unicode significatiu i XML 1.0 segur. S'utilitza `FiscalTextXmlGuard::isAbsentOrMeaningful` sense inferir província espanyola ni alterar F2/R5.

**Codi final:** classe pure blob `c1ef7bff110ba6864bebb650fbf64ee992d69808`, Factory blob `ec5b8077e965a429ffd598f34ef25affef16d850`, test integrat blob `b8c68d710be4e72f3252f1593770261460b36f33`, runner pur blob `099d37fcc2adde301bd2cba5e727c953734f3b96`. Commits `1e9d6afe95414db1243ad783a8ece11e6fb15f54`, `088d4a8fc49e2b76f3d985b9a7650d714f59b316`, `59ef126583b0efdf6896bc2744d0d4ecdb8a458f`, `46c53c5e4e0206dd694937c57fa704bd178ee3db`, `e28af542557cc20fd5b08b0982fc9e8d48a29338`. Les 7 regressions afegides al runner integrat continuen **NO EXECUTADES**; les 7 variants noves del guard pur han passat amb PHP 8.4.24, tant normal com `-n`, integrades en el total **32/32 PASS**. Els dos fitxers executats són byte-idèntics a GitHub segons `git hash-object`.


## Revalidació final de main i tests del lot (17/10/2026)

La branca `main` ha continuat avançant en paral·lel fins al SHA **907d07c1ca3dad0d71f5679bde8fe27ccdd70424**. La comparació des de **89859625f94629c56d83649cf7c62358a962f22d** mostra **70 commits i 47 fitxers**; cap correspon als fitxers del guard XML, Factura/CP o classificació UC087 revisats. A `main` continuen **absents** `FiscalRecipientIdentificationBoundary.php` i `FiscalTextXmlGuard.php`; la Factory de `main` tampoc crida el nou helper. No atribuir el desenvolupament de #942 a `main` pel moviment d'altres fronts.

**Verificacions estàtiques finals:** **12/12 PASS** de paritat de blobs, connexions d'entrada, F2/ES/estranger, casos de regressió i CI. **Prova local executable final:** **32/32 PASS** amb els blobs exactes de helper i runner, en PHP CLI 8.4.24 normal i `php -n`; ambdós lints PASS. **NO EXECUTAT:** runner integrat de les 38 assertions noves sobre les classes completes, suites del nou HEAD, entorns i CI remota.

La PR #942 segueix draft i no mergeable; el CP no-ES es manté dependent de decisió funcional i correccions coordinades amb #945/#928. No s'ha fet merge, rebase, deploy, FTP, BD ni activació de flags.
