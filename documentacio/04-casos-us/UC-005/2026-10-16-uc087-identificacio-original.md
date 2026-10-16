# UC-005 / UC-087 · Identificació immutable del receptor

**16/10/2026. Pare #880: bbceb557cb9e16bd15a85731f5d789eb27d10fbc.** Canvi de continuació UC087 fet al propietari del builder/proxy, sense branca competidora ni merge.

## Defecte i correcció

ManualRectificationPayloadBuilder reconstruïa nom/número/domicili des de BILLING_* i perdia el choice NIF/IDOtro del registre original. Amb domicili FR, la identificació ja classificada no arribava al guard UC087.

El builder públic ara passa l'original AEAT al mètode de billing:
- NIF original → id_type=NIF, inclòs domicili estranger.
- IDOtro original → conserva IDType, CodigoPais i número exacte, independentment de BILLING_PAIS.
- Un sol destinatari amb un sol identificador; discrepància de número/document, forma ambigua o identitat fiscal d'una altra factura → 422. La comprovació de número/data del registre ja existent es conserva.
- Sense identificació documental original no es fabrica cap tipus del domicili.
- SUBSTITUCIO pot conservar metadades declarades explícitament; canviar a NIF no conserva un país IDOtro antic. DIFERENCIES continua sense permetre canvi de receptor.
- El proxy conserva id_type/id_country de la correcció explícita. La classificació és revalidada pel guard canònic promogut exactament de #942; IDOtro OFF bloqueja amb 409. No es crea cap política fiscal nova.

Imports exactes, clau idempotent, línies fiscals, IVA, metadades d'originals, garanties UC074 i desactivacions es preserven. No s'ha editat una factura original ni escrit a BD.

## Proves

**PHP 8.3.6: 12 casos nous del builder públic PASS**: NIF a l'estranger, IDOtro independent del domicili, gate OFF, substitució explícita, originals ambigus/divergents, mode improcedent i immutabilitat.

**111 regressions monetàries existents PASS**, amb mbstring real (incloses funcions del proxy i CLI invàlida abans de config); sense BD, HTTP, HMAC, SMTP, AEAT o emissió. **12 PHP lint PASS** del snapshot focal i YAML PASS.

El nou runner contra el builder pare falla perquè id_type no es conserva. Log i fonts: [2026-10-16-connexion-rect.json](../../05-proves-i-evidencies/UC-087/2026-10-16-connexion-rect.json). Workflow propi PHP 8.2/8.4 preparat, sense acreditar execució remota.

**SUPERADA PARCIALMENT** la incidència UC087 del dossier 02 sobre pèrdua de classificació al builder. No supera els pendents d'UI humana UC074→UC005, transport de totes les correccions, verificació original a BD o tancament global UC005.

Codi implementat en #880 amb dependències canòniques exactes; no a main. Gate internacional OFF, UC087 global parcial. MySQL/locks, HTTP, Redsys, PDF/QR, AEAT/SMTP i entorns ajornats. Cap merge/rebase, deploy, FTP, migració, flag real o dades reals.


## Addenda UC-087 · IDOtro Unicode buit (16/10/2026)

**SUPERADA PARCIALMENT** en codi de branca la incidència UC087-IDOTRO-WHITESPACE-01. `sif/src/Service/FiscalRecipientIdentificationBoundary.php` de #880 s'ha sincronitzat *exactament* amb el guard canònic de #942: blob **33ebfedaddca438fd23169f72bd800b370953c93**, commit `c6c3707d28ef35bf364b19849d0fdb9f150e09b2`, preservant el builder/proxy i imports existents.

`sif/tests/run-uc087-rectification-identity-no-db.php` incorpora **8 regressions noves** per IDOtro invisible al registre immutable original o en substitució explícita (commit `225470804dbef8f46abe8e1062cb98a1377ed570`). Workflow afegeix lint de guard, builder i runner (`9e5a34c920696d572b389f729403d19553452139`). **Proves d'aquesta ampliació NO EXECUTADES** al HEAD actual; no transferir els 12+111 PASS històrics. Els jobs Actions consultats de la candidata havien acabat en failure però `steps=[]`: cap test funcional remot acreditat.

La prova exacta de **52 PASS** és del runner del guard #942 amb SifException/CountryCatalog doblats, no del builder #880 (veure dossier principal [UC087/07 a la #942](https://github.com/orgmeriemprismacat-del/verifactu/blob/49f8792617df491ca198fa0d97df687062d01a05/documentacio/04-casos-us/UC-087/07-validacio-invisible-integrada-candidates-2026-10-16.md) només a #942). Falta integrar coherència de les candidates i validar originals a MySQL/HTTP/AEAT. IDOtro real OFF; cap canvi d'original, SQL, factura emesa, merge, desplegament ni flags.


## Addenda posterior UC-087 · Formats Cf (16/10/2026)

**SUPERADA PARCIALMENT per aquest increment** la referència anterior del guard compartit `33ebfed...`. La còpia de #880 coincideix ara exactament amb la canon de #942 i les còpies WEB/SIF #945: blob **18baaabd999c65a31ad5f10d9cb248bd982a3b3b**, commit de sincronització #880 **798ee990036257453b3fdb05ade7e69aad828d8b**. Aquest guard rebutja document IDOtro amb caràcters invisibles Cf (U+200B/U+FEFF/U+202E/U+2060) inclosos els casos barrejats amb text visible, abans de sortir del builder o congelar registre.

Runner `sif/tests/run-uc087-rectification-identity-no-db.php`: **10 comprovacions noves versionades** (commit **3a72f514af2bf90aa8e8baea1d33fc8d4be0d49f**) d'identitat invisible a registre original immutable i substitució explícita; les 8 proves del lot anterior romanen. **NO EXECUTAT** aquest runner complet al HEAD nou, sense atribuir-li els **67 PASS** obtinguts sobre el guard #942 amb dobles. Vegeu el [dossier 08 canònic](https://github.com/orgmeriemprismacat-del/verifactu/blob/d9449576f31b22c8a8bfd0ef98ef789015fd6198/documentacio/04-casos-us/UC-087/08-controls-format-invisible-2026-10-16.md). Gate IDOtro real OFF, originals immutables, cap merge, BD, FTP, deploy o activació.
