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
