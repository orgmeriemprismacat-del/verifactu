# UC-087/38 · Composició PACK, confirmació GRUP i capacitat acadèmica SIF

> **SUPERADA PARCIALMENT PER [dossier39](39-complecio-academica-i-revalidacio-2026-10-26.md):** la comparació immutable del participant USOC ja està corregida a la mateixa branca, amb còpia/classificació i altres correccions acadèmiques. Es conserva la fotografia històrica; fiscalitat, decisions, migracions i proves natives/entorn segueixen separades.

26/10/2026. Continuació real de [PR #1307](https://github.com/orgmeriemprismacat-del/verifactu/pull/1307), mateixa branca. Encàrrec acotat registrat abans del codi a [DEC-UC087-TRES-PENDENTS-TECNICS-2026-10-26-02](../../../00-control/01-governanca/DEC-UC087-TRES-PENDENTS-TECNICS-2026-10-26-02.md). La resposta literal «fes» es refereix als tres pendents enumerats; no amplia les autoritzacions de proves, fiscalitat, identitat o desplegament.

Baseline publicat `fdb63b80c817f4620f36345b3b9e535139e92606`. Main reconsultat `cf062bcf0260d551f0c0f2d6dfd4471adfbc718c` (#1336, UC008), incorporat **a la branca** per `a598476ad0fe62c4c68b92a1fd67385a87045c71`. Tall final de codi `ed47df4becd1542c22854cdd368171d625e1c83d`. Cap merge a main.

## Correccions implementades

| Defecte | Resultat a la branca |
| --- | --- |
| La composició PACK podia acceptar dos cursos d’un conjunt de tres després d’una fallada del cursor | Bind/execute/store/result, files true, EOF null, errno=0 i recompte exacte abans de claims, IDPAG, matrícula o correu. Fallada: 503 fix i alliberament segur del lock/connexió |
| GRUP enviava una confirmació legacy a un consumidor de cookie PACK | Pàgina, AJAX i JS acadèmics propis. POST cap al PAY del mateix entorn, cookie de sessió HttpOnly/Secure/Strict per endpoint i pestanya, 303 a URL neta. Enllaç raw antic capturat abans d’assets |
| El token legacy GRUP té un IV no autenticat i no es pot recuperar desxifrant-lo amb seguretat | Tractat com a bearer opac: coincidència binària exacta amb RETURN_TOKEN del journal confirmat, una única fila i IDPAG positiu, un únic respGrups i totes les matrícules germanes del mateix producte G/edició; lectura completa sense error |
| SIF podia truncar/fallar amb documents acadèmics de 21–30 caràcters en VARCHAR(20) | Guard de capacitat física abans de nous INSERT d’operació CURS/USOC/AP/GRUP i abans del participant absent. Document íntegre, límit acadèmic 30; altres rols 20. Migració additiva nova preparada per ampliar la columna compartida a almenys 30 |

La confirmació GRUP mostra només curs, any, edició i recompte acadèmic; no crea intents ni credencials de pagament i no acredita cobrament o facturació. Cap document, contacte o receptor s’envia a la resposta. DOM amb textContent, sense HTML de dades. No usa cookie PACK ni desxifra CBC ni substitueix el token per gp2.

Enllaços anteriors sense token original al journal o sense prova coherent es rebutgen. No es recuperen per desxifrat alternatiu. La consulta a Secretaria és per incidència de matrícula, no per autenticitat física del document. La cerca binària del bearer pot escanejar el journal perquè no té índex de token; rendiment real no mesurat. No s’hi ha afegit DDL d’índex.

PACK manté literalment els 14 SQL, filtres, ordre, mínim de dos cursos, preus, quotes, RH1 i productor de token. Els replays confirmats precedeixen el catàleg actual. GRUP conserva el productor i els bytes retornats. AMICS, REGAL/BESCANVI i UC108 continuen separats.

## SIF: migració preparada i compatibilitat

`sif/database/migrations/2026_10_26_000002_uc087_academic_participant_capacity.sql` és **PREPARADA / NO EXECUTADA**. No es modifica la migració històrica ni el bootstrap ni es reescriuen documents. Només amplia commercial_operation_party.NIF_CIF en un esquema compatible InnoDB/varchar/nullable, conserva charset, col·lació, default, comentari i amplades majors; altres formes fallen abans d’ALTER. No encongeix. Sense SELECT de diagnòstic retornat; branca ja ampliada amb DO 0 per al runner PDO::exec existent.

Amb l’esquema 20 els documents curts compatibles poden continuar; els de 21–30 queden rebutjats abans de crear una operació nova. El guard exigeix metadata completa, SQLSTATE net, columna escrivible no generada i tancament del cursor. Compta caràcters UTF-8, sense retallar o normalitzar. Un replay immutable complet evita aquesta lectura; la reparació d’un participant absent la comprova abans d’INSERT.

La columna física és compartida, però el repositori manté altres rols ≤20. La frontera fiscal continua NIF9/IDOtro20, IDOtro OFF, receptor fiscal separat. PACK només desa PAYER; els escriptors directes Gift/Novice aparcats i el NULL de privacitat UC116 no es reactiven ni es converteixen en fallback acadèmic.

## Commits i fitxers

| Commit exacte | Lot |
| --- | --- |
| 05ca57599176cf513949131b620eba1525fc6a7b | Interpretació acotada de l’encàrrec documentada abans del codi |
| 7c90d55cec2f63b252c7d8ee15d141476dc710e2 | Composició PACK completa i fixtures |
| 51550e89307dc570e9001186a98eab6d2d7e83ac | Guard SIF, quatre stagers, repositori, migració candidata i fixtures |
| ed47df4becd1542c22854cdd368171d625e1c83d | Confirmació acadèmica GRUP privada, rutes i manifests |

[Manifest de 28 fitxers de codi/tests/configuració](../../05-proves-i-evidencies/UC-087/2026-10-26-three-pending-manifest.json): ruta, acció, bytes, SHA256, blob Git, baseline, main i contraparts original/codi-drive quan existeixen. original/ i codi-drive/ immutables. Sis declaracions noves al manifest de desplegament i una a les dependències PAY; cap paquet construït. Les dependències noves formen part del codi canònic i de la còpia privada prevista per PAY.

## Verificació real executada

[Tretze suites V8 sobre 56 fonts exactes](../../05-proves-i-evidencies/UC-087/2026-10-26-three-pending-aggregate-v8.json), amb [SHA256 verificats abans/després i al commit final](../../05-proves-i-evidencies/UC-087/2026-10-26-three-pending-source-sha256.json). JS real amb dobles en memòria; PHP només fonts/models. No és prova nativa o funcional completa.

| Suite/mètode | Resultat |
| --- | --- |
| ACK cinc canals | 467 PASS |
| Product replay | 32 PASS, incloses 9 mutacions |
| Documents individual/GRUP | 184/28 PASS |
| Consultes i payload cru | 203 PASS |
| Cicle de listeners/fallades | 717 PASS |
| TALLER / col·lisions | 54/34 PASS |
| Replay històric / error d’esquema PACK | 27+11 mutacions / 16+8 mutacions PASS |
| Manifest estricte | 10 fonts / 3 includes, sense paquet |
| Composició PACK | 43 PASS, incloses 11 mutacions |
| Consumidor GRUP exacte | 32 PASS i 4 controls negatius detectats |
| Python font/model SIF | 9 PASS |
| Revisió root de fonts/hashes/dependències | 39 PASS |
| Peer GRUP | 11 comprovacions textuals i 11 hashes; gaps d’errno i respGrups corregits |

El primer intent de manifest va fallar per l’adaptador path.dirname de la prova V8; s’ha corregit l’adaptador i s’ha passat la suite amb el codi de producte intacte. Ambdós intents consten a l’evidència. La propietat num_rows i el mètode num_rows() continuen reconeguts com API vàlida.

Evidència acotada: [PACK i preservació SQL](../../05-proves-i-evidencies/UC-087/2026-10-26-pack-composition-read-v8.json), [GRUP revisió independent](../../05-proves-i-evidencies/UC-087/2026-10-26-group-confirmation-peer-source.json), [quatre controls negatius GRUP](../../05-proves-i-evidencies/UC-087/2026-10-26-group-confirmation-negative-controls-v8.json), [SIF font/model](../../05-proves-i-evidencies/UC-087/2026-10-26-sif-participant-capacity-source-model.json), [root 39](../../05-proves-i-evidencies/UC-087/2026-10-26-three-pending-root-source.json) i [preservació del nou main](../../05-proves-i-evidencies/UC-087/2026-10-26-three-pending-upstream-source.json). Cap PASS natiu d’UC008 s’atribueix a UC087.

**Preparats, NO executats:** fixtures PHP de cursor PACK, lectura GRUP sintètica, capacitat pura SIF i fakePDO de staging/replays. Inclouen fallades bind/execute/store/fetch/EOF/errno/status/close i documents 20/30/31 sense truncament. **NO EXECUTAT:** PHP/Node CLI, lints/proves natives, MySQL/DDL/concurrència, HTTP/navegador, SMTP, Redsys/AEAT/PDF, hosting, builder/paquet, FTP o desplegament. CI no és evidència funcional. No es presenta l’ALTER com a aplicat ni el guard PHP com a executat.

## Estats i pendents justificats

**DOCUMENTAT i IMPLEMENTAT EN BRANCA:** captura tipada als cinc circuits, controls, persistència, recuperació, confirmació fiscal CURS i aquestes tres correccions. **PROVAT:** només fonts/models/Python/JS aïllat indicats. **INTEGRAT A MAIN:** el nucli fiscal NIF/IDOtro i les fronteres prèvies ja existents; els deltes d’aquesta PR de captura i d’aquest lot encara no. **VERIFICAT EN ENTORN / DESPLEGAT:** no per UC087.

Els tres defectes de codi descrits a [37](37-confirmacions-valides-i-replays-complets-2026-10-26.md) i al [contracte 35](35-contracte-document-academic-sif-i-owners-2026-10-26.md) queden **SUPERATS PARCIALMENT PER aquest dossier 38**, només quant a l’abast acadèmic/capacitat implementat. La migració, la fiscalitat PACK/GRUP i la validació operativa no queden tancades.

**Pendent d’implementar o decidir en altres fronts:**

- #1314 (reconsultada OPEN, 0 comentaris, última actualització 24/10/2026): mateix número amb tipus/país diferents; clau històrica i bloqueig preventiu es conserven. UC106: identitat/comptes Moodle no representables; no es crea username o binding nou.
- #1006/#856: checkout/facturació PACK/GRUP, receptor per cobrament UC088, fraccions i compatibilitat amb factures prèvies. Aquesta confirmació acadèmica no els substitueix.
- #1096/#976: integració amb cicle comercial USOC/AP i contractes propietaris. USOC encara compara el participant amb canonicalNif: AB-CD i ABCD poden considerar-se equivalents en replay; primer INSERT conserva el document cru. Comparació immutable pendent al front propietari, sense canviar ara la política fiscal PAYER.
- UC111/116 justificants específics i upload servidor, UC006/Intranet mutacions, UC020/117 elegibilitat històrica i UC130 metadades. Funcions aparcades sense reactivació.
- Validació fiscal expressa abans d’IDOtro; continua OFF. Validesa acadèmica no autoritza cobrar sense factura emetible.

Heads propietaris reconsultats sense canvis: #1006@216f17599a2671ea12de5660270723475bafe95d, #856@724f0f3c309756a14766cc084fdffc1be5190ce6, #1096@bb888f1ad602427516e4ec8df9f362eab66903e2, #976@cc78ab8038091a57aabd55bfd0ee62a2570aa3f6. No absorció de branques ni duplicació dels seus protocols.

**Pendent només de comprovació quan s’autoritzi:** runners PHP/Node i lints abans d’integrar; esquema/grants/indexos i comparació de files abans/després de migracions autoritzades; sessions/cookies/303/orígens/rutes/caché WEB↔PAY i recuperacions reals després de publicació autoritzada; SMTP controlat i barrera fiscal anterior a Redsys/AEAT als fronts corresponents. Els esquemes DEV/PRE/PROD i el rendiment del journal no s’han observat.

**PR preparada per a revisió tècnica dels deltes, mantinguda DRAFT. UC087 global parcial / NO-GO d’activació.** Integració futura condicionada a decisions/fronts i proves pendents, no a una nova verificació física del document. Cap dada real, secret, flag, BD o main modificats.
