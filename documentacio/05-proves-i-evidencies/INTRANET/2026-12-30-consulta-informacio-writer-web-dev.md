# AL-002/003/004/009 · Reprova física DEV i propietari administratiu WEB (30/12/2026)

Continua #2878 i la decisió de journal INTRA. [Nova decisió expressa](../../../00-control/01-governanca/DEC-INTRA-STUDENT-ADMIN-WEB-REUSE-2026-12-30-01.md).

## HTTP autenticat, versió desplegada anterior a la candidata

- Sessió caducada inicial; formulari va donar DEV_ACCESS_CSRF_REQUIRED després de l'espera d'autorització i enllaç de recuperació va entrar a la sessió. Fitxa QA i historial de matrícules carregats, obert ART 125438. Quatre pestanyes Curs, Dades personals, Inscripció i Pagament; Curs mostra edició, estat i metadades. Moodle «Curs no localitzat al Moodle actual» mantenint els quatre slots deshabilitats i el cinquè accés Dades del curs. No equival al cas positiu Moodle.
- Editor personal/modal: WRITER_SCOPE, ref `8007e9b5c4ca5522`; editor inscripció: WRITER_SCOPE, ref `5f20bfb31590947f`. El diagnòstic nou de #2878 és present a DEV; journal INTRA ja no és el bloqueig observat. Reintent explícit disponible, cap desament.
- Editor pagament: PAYMENT_AUDIT_SECRET, ref `31db6bf451546e37`; no és credencial MySQL. Historial SIF respon amb negatiu explícit i no equipara absència de registre amb absència de cobrament. Cap gestió fiscal, cobrament o canvi de dades real sol·licitat.
- Defecte de disseny reproduït: la capçalera del modal prenia temporalment el nom de l'última matrícula del perfil mentre sol·licitava una matrícula històrica diferent. Després de la resposta substituïa el nom pel de la matrícula. Ara capçalera provisional «Matrícula ID» i identitat exacta quan es validen les quatre pestanyes; en error no presenta un nom no atribuït. Paleta, quatre pestanyes, espaiat, botons, shell i CSS originals V3 es mantenen. Cache-bust sincronitzat; cal pujar pàgina i JS.

## Correcció candidata

- Propietari WEB administratiu DEV autoritzat per Meriem; qualificació de sessió privada, SQL CAS generat i allowlist independent, EXPLAIN amb paràmetres reals, consulta read-only en sessió diferent i verificació servidor efectiu. No s'elimina el guard fiscal compartit. Inclou generals, modal i pagament només quan el secret de pagament existent està disponible. L'editor no es presenta com escrivible si falla la qualificació. ACL/CSRF i verificació de la situació de pagament originals. No canvia formats V1 ni l'opció de resultat acadèmic propietari separat.
- `IntranetStudentAuditJournal::insert` comprova titularitat del lock; tots els writers preparen abans d'UNKNOWN, també el PDO de correcció acadèmica. Si falla EXPLAIN/preparació, no es deixa un UNKNOWN fals. Si el journal falla, cap DML; si resultat indeterminat després de l'intent, es conserva UNKNOWN. No reintentar automàticament ni editar registres previs. L'ús del compte actual no acredita grants físics exclusius.
- No s'activen flags, no s'apliquen SQL de migració ni s'afegeixen credencials. L'absència de secret específic de Pagament requereix decisió explícita sobre gestió criptogràfica; no generar ni assumir una nova clau. El PDF UC080 anterior tenia pin de bootstrap discrepant: no requalificat en aquesta execució ni modificat. No es dóna cap PASS per als circuits no reprovats.

## Proves i FTP

79/79 proves Node (`node --test --test-reporter=spec intranet/tests/consulta-informacio*.cjs intranet/tests/consulta-alumne-*.test.cjs intranet/tests/student-admin-journal-owner.test.cjs`), `node --check` i sintaxi PHP en WASM; tests `consulta-informacio-edit-no-db.php` (planners, CAS i denies) i `consulta-informacio-audit-config-no-db.php` (14 casos). No s'ha executat MySQL natiu ni PHP-FPM a la candidata en aquest workspace. La prova pura no està validant permisos físics ni fent escriptures.

Pujar conjuntament des de main:

- `intranet/app/IntranetStudentAdminWebWriter.php` (nou)
- `intranet/app/TransitionalDedicatedWebWriter.php`
- `intranet/app/IntranetStudentAuditJournal.php`
- `intranet/app/IntranetStudentPersonalEditor.php`
- `intranet/app/IntranetStudentEditAudit.php`
- `intranet/app/IntranetConsultaInformacioEdit.php`
- `intranet/app/IntranetPaymentNoteAudit.php`
- `intranet/app/ajax/alumnes/consulta.php`
- `intranet/app/pages/alumnes-mostrar-alumne.php`
- `intranet/public/js/alumnes-mostrar-alumne.js`

No pujar tests, documents, secrets ni dades. Reprovar perfil general i les dues pestanyes del modal amb matrícula QA autoritzada; la precomprovació no fa DML. Només amb els canvis QA expressament aprovats, validar APPLIED, restauració controlada, CONFLICT i journal; no provocar incerteses a dades reals. Pagament conserva el bloqueig de clau fins decisió/configuració; reprovar les accions disponibles quan estigui resolta. Altres circuits (PDF original, Moodle positiu, variants PACK/GRUP, certificat i gestió diners) tenen validacions pròpies i no s'han de marcar com a acreditats per aquest merge.

GO integració de codi i prova local. NO GO acceptació completa DEV fins desplegament, permisos i persistència verificats i desbloqueig clau/PDF.


## Reprova documental posterior al merge #2903

DEV autenticat abans de publicar la candidata: matrícula LOGO 125439, 1 factura vinculada A2026/2947 (emesa, pagada); històric WEB negatiu. Persisteix el bloqueig explícit de bytes de sessió UC080 i el visor no ofereix PDF. Els blobs de main són exactament els pins ja aprovats a DEC-INTRA-FAC044-PERFIL-SESSIO-2026-12-28-01 (sessió `5852b3560787d877a6c6a3373c72fe26097bf46d`, context `14e20c6ea27cf042eda2a7e7bf955d6a1b54e99d`). Comprovar que `app/inc/comprovarSessio.php` i `app/SifInvoiceReadContext.php` desplegats corresponen a aquests blobs i sincronitzar les dues claus `SIF_UC001_APPROVED_*_BLOB` a la configuració privada DEV existent (no flags). No canviar gate ni generar PDF substitut. El visor contextual també usava el nom del perfil més recent sense acreditar el de la matrícula; s'identifica ara amb l'ID exacte, no amb el nom fiscal. Nova regressió 80/80 Node PASS; cap canvi econòmic, document ni desplegament.
