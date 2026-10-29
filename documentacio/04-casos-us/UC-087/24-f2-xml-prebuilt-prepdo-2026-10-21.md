# UC-087/24 — F2 preconstruïda: nom XML-safe abans de llegir la cadena fiscal (21/10/2026)

**Front propietari:** [#945](https://github.com/orgmeriemprismacat-del/verifactu/pull/945) (UC128 / validació de presència i guard fiscal), sense crear un segon validador competidor.  
**Codi de partida:** `main@0b8688a0d2676ec9e7c5da1d824bb23f574ffb1d`, `FiscalSnapshotFactory.php@c70f29b89d6bd1bb99839bef04f92cd17e3bb2d5`.  
**Modificació propietària:** `sif/src/Aeat/FiscalSnapshotFactory.php@28fd61aab304e9d01e9e3276759ccc0abaf6da0d`. Conserva la totalitat del contingut de main fora del bloc F2/R5: **paritat estàtica exacta un cop extret el bloc**, preserva l'enduriment #1179 dels camps F1 i l'excepció postal F2.

## Defecte i recorregut
`InvoicePayloadValidator::validate()` comprova noms XML/Unicode en l'entrada ordinària. Però `RegistrationSnapshot::invoice()` és una altra porta sobre snapshot immutable preconstruït: crida `FiscalSnapshotFactory::assertCompleteRecipientBeforeRegistration($invoice)` abans de `previous(PDO)`, sense necessàriament haver passat per `InvoicePayloadValidator`. En una F2 el bloc simplificat comprova només nom inferior a 120 Unicode; podria admetre `U+FFFE`, `U+000B`, bytes UTF-8 invàlids, controls de format, espais Unicode sense text, tipus no cadena i arribar a la lectura de la cadena fiscal abans de rebutjar-se. **No s'ha demostrat que una factura real hagi estat afectada.**

## Correcció de codi
La comprovació F2/R5 conserva l'excepció de domicili complet però rebutja un bloc `billing` explícit de tipus incorrecte. Si `billing.name` està informat, exigeix `FiscalTextXmlGuard::hasMeaningfulXmlCharacters` i **després** el límit 120. Si el bloc o el nom estan absents, no s'inventa receptor ni CP ni província i es conserva el guard directe històric. És validació pre-PDO i pre-freeze, no reescriptura de snapshots, ni canvi de classificació NIF/IDOtro. `R5` continua fora de l'abast d'emissió actual.

**Test propietari nou:** `sif/tests/run-uc087-f2-prebuilt-xml-no-db.php@af418d8900ec81a4167a3142ccca8fc6c4f9139b`; comprova 11 variants de nom invàlid × dues barreres (preflight i registre pre-PDO), tres formes de billing malformades × dues barreres, i quatre casos positius de compatibilitat F2 (nom vàlid fins a 120, sense domicili, nom absent o billing absent). La classe de prova `Uc087F2ForbiddenPdo` aixeca una excepció si es consulta PDO. **Preparat però encara no executat sobre el checkout complet.**

## Estat i controls
- **PASS estàtic executat:** només el bloc F2/R5 canvia respecte de `main`; `FiscalTextXmlGuard`, límit 120, exclusió de postal F2 i guard abans de `previous(PDO)` presents. Test PHP preparat, però no marcar com a PASS natiu sense executar-lo.
- **NO EXECUTAT:** PHP del checkout complet i entorns DB/HTTP/PDF/AEAT/SMTP. Normalització postal avançada UC128 expressament ajornada.
- **No canvis** al flag `SIF_UC087_IDOTRO_ISSUANCE_ENABLED` (OFF), 7×503 UC069, dades, API, Redsys, consentiment, emissió F1 o factura històrica. Cap desplegament, FTP, DDL ni migració.

**Integració desitjada:** promoció selectiva de l'exacte blob de guard del propietari a `main`, sense fusionar en bloc #945, que encara conté molts altres deltes i documentació històrica. Abans d'integrar, contraposar el main més recent i no substituir modificacions concurrents.
