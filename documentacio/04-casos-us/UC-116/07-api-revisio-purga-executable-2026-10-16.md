# UC-116 · API interna, revisió manual i purga executable

**Encàrrec de Meriem:** continuar fins a implementar el cas d'ús (16/10/2026).
**Main reconsultat:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.
**Propietària d'aquest lot:** #972; depèn de #958 `dd43d489da3cba41fb1275fd50c0b29a8fc5b7c7`.
**Codi en branca, no integrat ni desplegat. UC PARCIAL per les fronteres descrites al final.**

## Codi connectat

La capa de custòdia de #958 continua sent l'única propietària de bytes. Aquest lot en consumeix les lectures i la retirada física, no en crea una segona implementació.

| Peça | Responsabilitat implementada |
| --- | --- |
| `DiscountEvidenceCaseAccess` | Rol configurat **i** grant explícit, vigent i no revocat per actor/expedient/acció. Comprova operació i subjecte de BD; cap grant per defecte. |
| `DiscountEvidenceReviewGate` | Manté preflight; afegeix autorització reutilitzable per replay i lectura real dins transacció amb locks. Accepta IDs de rol numèrics configurats, com el model Usuari existent, sense assignar-los permisos. |
| `DiscountEvidenceContentService` | Autoritza i bloqueja pare/evidència abans de llegir els bytes exactes amb SHA/MIME/mida; no retorna cap path o URL. La lectura es limita a expedients PENDING segons el gate vigent. |
| `DiscountEvidenceResolutionService` | Resolució manual APPROVED/REJECTED, vinculada al hash mostrat al revisor, idempotència estricta, actor/data UTC, causa interna genèrica i outbox PENDING_PROJECTION en la mateixa transacció SIF. |
| `DiscountEvidencePurgeService` | Intenció durable abans d'unlink, revalidació de permisos/hold/termini, retirada física i tombstone amb prova d'absència. Recuperació de fallada després d'unlink sense falsificar una supressió absent de journal. |
| `DiscountEvidenceServices` | Composició única de gates, storage, serveis i accessos per HTTP i worker. |
| `config/discount-evidence.php` | Configuració privada d'entorn amb rols buits per defecte, root explícit, límit 2 MiB, quatre categories i política de tres mesos. |
| `public/api/discount-evidence/manage.php` | POST intern signat amb l'InternalApiAuthenticator existent; accions submit/preview/download/resolve; body limitat i errors sense bytes, SQL o paths. |
| `scripts/purge-discount-evidence.php` | CLI, màxim 50 candidats per lot, dry-run per defecte; --apply explícit; identitat i grants propis. No es programa ni executa en aquest canvi. |
| `intranet/SifInternalDiscountEvidenceClient.php` | Client backend real amb HMAC, nonce nou per transport i request_id de negoci estable, TLS, host PAY del mateix entorn, sense redirects i resposta limitada. No és un endpoint públic ni accepta actor de formulari. |

La migració preparada `2026_10_16_000116_add_discount_evidence_review_work.sql` afegeix
`discount_evidence_access_grant`, `discount_evidence_work` i `discount_evidence_hold`.
No inclou dades, grants automàtics, secrets ni documents. **NO EXECUTADA.**
Les claus foranes referencien les taules 000004/000005 i el lifecycle 000031 continua necessari.
Cal contrastar qualsevol esquema físic preexistent abans d'autoritzar-ne l'aplicació.

## Regles i procedència

Consultades les instruccions AGENTS i registre/protocol DEC-GOV-2026-10-11-01, els README aplicables, la fitxa històrica UC-116 v2.2 i els dossiers 02–06. Es reutilitzen DEC116-01…05 documentades com a acordades a la fitxa: revisió manual, rols diferenciats, tres mesos des de resolució, no cobrar pendent i mantenir matrícula/preu AP o ordinari després de denegació. No es decideix fiscalitat ni s'assignen els permisos concrets que encara falten ratificar.

**Decisions tècniques candidates del lot, sense activació:** grants explícits per recurs; lectura bloquejada i verificada; journal previ a retirada física; outbox separada de projecció comercial. Es documenten aquí per l'encàrrec d'implementació, sense presentar-les com a autorització de dades/permisos al hosting. La reconciliació de les DEC116 al registre compartit continua coordinada amb #963/#987; no se sobreescriu aquell fitxer des d'aquest lot.

Els nous serveis són **implementació canònica nova**, no promoció d'un upload legacy:
els originals sense vinculació ni auth no són reutilitzables per a aquesta responsabilitat.
Original/codi-drive no s'han modificat. L'upload de carnet i el JS continuen sota #950/#963;
el wrapper i shell de Secretaria són compartits amb #987/#906/#915.

Fonts canòniques reutilitzades al tall:
- InternalApiAuthenticator `sif/src/Service/InternalApiAuthenticator.php`: signa mètode, path exacte, timestamp, nonce, actor, rols i body hash; la taula interna només conserva hash, no el document.
- `InternalApiRequestRepository`: antireplay de transport separat de la idempotència de negoci.
- `SifAuthenticatedActor` blob `74f5970bf8bb12ff68cf00cce93b71d19b10f4b7` i bootstrap `inc/comprovarSessio.php` blob `d5a14eb918583ba487a547574c0c5df4635c324a`: l'adaptador de pantalla haurà d'usar la sessió revalidada i els rols vigents; no copiar claims del POST.
- `Uc001ReadChannelGate::assertSifTarget` només accepta rutes de factures/documents fiscals: **no s'ha ampliat** per fer passar UC-116 per la frontera UC-001. El client UC-116 valida el seu propi path i la mateixa separació d'entorns.

## Recorregut executable al backend

1. Un adaptador de confiança disposa d'un UUID_VALIDATION ja creat i vinculat a l'operació/persona correctes. El SIF sempre rellegeix operació i subjecte: el navegador no els pot substituir.
2. HMAC verificat i nonce reclamat abans de processar l'acció. Una entrada sense signatura no és un canal de càrrega pública.
3. SUBMIT exigeix grant i rol SUBMIT_EVIDENCE, valida base64/mida, usa staging privat temporal 0600 i crida el SubmissionService de #958. El temporal es neteja en finally. No es desa nom de fitxer original.
4. PREVIEW exigeix READ_EVIDENCE i grant sobre l'expedient; mostra només metadades. DOWNLOAD repeteix l'autorització dins transacció, bloqueja files i llegeix bytes verificats. L'API interna retorna base64/MIME/hash, sense URL pública. El futur adaptador de navegador ha de lliurar-los com attachment, no HTML inline.
5. RESOLVE exigeix DECIDE_DISCOUNT i grant, decisió explícita i content_hash observat. Lock del pare → prova READY privada → hash esperat → UPDATE de resolució + DELETE_AFTER + work REVIEW/PENDING_PROJECTION → commit. Un replay requereix permís actual i hash/payload idèntics.
6. La resposta de resolució inclou explícitament projection_status=PENDING_PROJECTION (o l’estat durable en replay), per no confondre revisió registrada amb preu aplicat. La decisió **no** muta WEB.VALID_DESC, no recalcula tarifa, no emet factura, no cobra i no envia correu. El work PENDING_PROJECTION és un missatge durable per al consumidor comercial pendent; no es presenta com notificació lliurada.
7. PURGE només és CLI: selecció per data → grant PURGE_EVIDENCE → pare/evidència/hold sota lock → validació del termini → journal ERASURE/PREPARED i commit → nova transacció/revalidació → unlink verificat → tombstone DELETED i work DONE. Hold o grant revocat entre fases bloquegen abans d'unlink.

## Errors i recuperació

- 401/403: identitat o grant absent; cap bytes retornat. No hi ha bypass de rol ni assignació automàtica de cas.
- 409: expedient resolt/no coincident, hash canviat des de preview, versions múltiples, retenció ambigua o replay diferent. No reintentar amb identitat o categoria alterada.
- Body sobredimensionat/JSON o decisió invàlids: rebuig sense persisitir document. L'auth pot conservar el nonce/body hash antireplay, mai el contingut.
- Fallada de commit de resolució: rollback de resolució, data i outbox junts. No SMTP prematur.
- Fallada abans d'unlink: bytes conservats i journal recuperable.
- Fallada després d'unlink i abans de commit: READY encara a BD i journal PREPARED durable; el reintent autoritzat amb binding igual constata absència i completa metadades. Absència **sense** journal previ és incidència, mai supressió atribuïda al servei.
- Prova d'absència és evidència de l'objecte principal en aquell instant; no acredita sanitització física del suport o desaparició de backups, còpies, aliases o cachés.
- **Final de mes ambigu:** es registra la revisió però DELETE_AFTER queda NULL; el worker no elimina. Cal concretar política abans de programar aquells terminis. No s'inventa arrodoniment.
- Expedient amb més d'una evidència activa requereix reconciliació de versions: no es tria automàticament la darrera ni s'esborra la resta.

## Proves del lot

PHP 8.3.6, autoload real, filesystem sintètic i PDO doble amb injecció de fallades:
- **24/24 PASS** lifecycle: lectura autoritzada, denegacions per rol/grant/subjecte, IDs de rol numèrics, hash de preview, aprovació/denegació, replay/contradicció, rollback, final de mes, dry-run, holds, revocació entre fases, bytes absents, tombstone i crash després d'unlink.
- **10/10 PASS** lectura/retirada de storage a #958.
- **10/10 PASS** client: signatura exacta, nonce de transport, host/entorn/path/TLS, injecció de capçalera i absència de purga HTTP.
- Regressions existents: **25/25 storage**, **20/20 submission**, **34/34 gates**.
- **24 PHP lints PASS**, inclosos endpoint/config/CLI/client. Barrera GET del nou endpoint: **405 PASS via CLI**, sense BD.
- [Log de la composició](../../05-proves-i-evidencies/UC-116/2026-10-16-lifecycle-runtime.log).

Total de la passada: **123 controls PASS / 0 FAIL**, més la barrera GET. La prova amb PDO simulat **no valida SQL MySQL, FK, ACID ni concurrència reals**. La prova de signatura comprova el protocol; no s'ha executat HTTP/HMAC contra l'endpoint amb BD.
El runtime local no té pdo_mysql, mbstring ni cURL; les parts d'hosting/transport reals no es donen per executades ni es substitueixen per stubs silenciosos.

## Límits que impedeixen declarar la UC acabada

Hi ha codi funcional al backend, però falten **productor i consumidors de canal**:
1. El writer d'alta ha de crear/vincular la validació abans d'oferir càrrega i pagament. Aquest lot **no crea files de validació des d'un ID de navegador** ni fabrica operacions comercials per esquivar aquella frontera.
2. L'adaptador WEB ha de comprovar identitat/capacitat del titular i enviar el document per canal intern. #950 té el handler i #963 comparteix el JS/preu; no s'ha retirat el seu 503 ni afegit una tercera implementació.
3. La pantalla de Secretaria ha de reusar sessió/CSRF vigents, obtenir expedients autoritzats i connectar aquest client. #987 és el propietari actual de shell/handler comuns; aquest lot no els sobreescriu ni activa permisos USOC per a dades socials.
4. Falta consumidor de REVIEW/PENDING_PROJECTION: oferta AP/ordinària revalidada, persistència WEB recuperable i notificació sense causa sensible. Un registre de revisió SIF no equival a contracte comercial aplicat.
5. Reconciliació/versionat de múltiples uploads i lectura d'expedients ja resolts necessiten contracte propi; l'accés actual queda restringit al PENDING.
6. Configuració i dades: root fora de tots els DocumentRoot/aliases, PHP/fileinfo/PDO/cURL/mbstring, rols/grants explícits i caducitats, política de holds i inventari de còpies. Cap dada ni grant provisionat aquí.
7. Proves finals ajornades: MySQL/ACLs, HTTP amb signatura/nonce/CSRF i usuari revocat, navegador, acceptació/denegació→oferta→pagament, outbox, reintents i retenció real/backups. CI ha de revisar-se al SHA publicat.

**DRAFT, sense merge/desplegament/FTP/migracions executades/flags/cron.**
L'encàrrec de completar implementació no es converteix en autorització per sobreescriure fronts actius o inventar permisos i decisions de retenció.


## Addenda 17/10/2026 · Tall explícit del CLI de supressió

**SUPERADA PARCIALMENT** la descripció «`--apply` explícit és suficient»: l'execució amb `--apply` requereix **a més** `SIF_UC116_PURGE_ENABLED=1` i `SIF_ENV=development|test|preproduction`, sense valor per defecte. També es rebutja el dry-run en producció. Es comprova la barrera **abans** de carregar configuració, obrir connexions o consultar cap fitxer. Les decisions de venciment a final de mes i rols individuals continuen pendents; el flag no les resol i no s'ha activat.

**Fitxers del front:** `sif/scripts/purge-discount-evidence.php` i `sif/tests/run-uc116-purge-cli-gate-pure.php` (8 comprovacions de CLI bloquejat que no invoquen mai un `--apply` autoritzat). No s'ha executat el runner en aquest entorn. Preservats el journal durable, la prova física, les retencions, grants per cas i el dry-run per defecte. Sense FTP, cron, SMTP, BD, deploy ni purga real.
