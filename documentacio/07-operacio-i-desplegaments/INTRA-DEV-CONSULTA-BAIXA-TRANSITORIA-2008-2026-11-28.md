# #2008 — Baixa de curs transitòria: accés contextual preparatori

**Estat: candidat parcial, DRAFT / NO GO.** Base de treball #1956 @ `efbf7eab4f03fcc0a5690fc8c7e9725d142995b5`. No implica activació, desplegament o canvi de flags.

## Procedència i límits

- Original: `original/intranet/js/alumnes-mostrar-alumne.js` (handler `.donar-baixa`, `mostrarModalDonarBaixa`, motiu i opció de no enviar correu), `original/intranet/ajax/alumnes/mostraModalDonarBaixa.php` i `confirmacioBaixa_DonarBaixa.php` (GET antic; no es recupera). El connector no ha retornat el blob complet del gran renderer `original/intranet/Intranet.php`: cal acabar l'inventari del cos de les funcions originals.
- #1956: renderer sanititzat, ACL, CSRF, POST, modal acadèmic únic i invalidació de peticions antigues. El botó original es reemplaça amb una classe diferent; no es reactiva el controlador legacy.
- #1357 ja fusionada: `EnrollmentCancellationWorkflow`, `EnrollmentCancellationEndpoint`, `EnrollmentCancellationAcademicService`, `EnrollmentCancellationRuntime`, pàgina i JS canònics. Reutilitzar les peces validades, no duplicar el motor de fase 2 #2004. El motor existent exigeix economia/fiscalitat prèvia i InnoDB per a la baixa acadèmica; verificar-ho en l'entorn transitori, no saltar-ho per MyISAM.
- #747 fusionada: servei canònic de bloqueig PAY, deute posterior a baixa i callbacks tardans. No crear una segona invalidació ni donar per extingit el deute. Consultar DEC-UC006-BAIXA-DEUTE-CURS-2026-10-12-01 i DEC-UC006-FUSIO-2026-10-27-03 del registre.
- #2006 és propietària del modal de pagament; #2007 del canvi; #2024 de correccions acadèmiques. No afegir aquí editors d'estat, lector monetari duplicat, canvis de curs ni decisions de devolució.

## Implementat en aquesta candidata

POST de només lectura `cancellation_context` amb els mateixos controls de DEV, sessió, READ, origen, CSRF i permís WRITE explícit. Identificador i DNI seleccionat, comprovació exacta i fila única. Reutilitza ENROLLMENT_SQL i les funcions d'escapament, dates i render de l'actual lector acadèmic. Mostra context de matrícula i baixa històrica si existeix; el text d'estat WEB no és prova d'economia ni de retirada d'accés. El modal compartit es tanca i invalida en navegar; no s'activa l'editor personal des de la vista de baixa. Confirmació deshabilitada per disseny; no fa crides SIF, PAY, Moodle o SMTP, no desa observacions, no genera casos ni altera factures/cobraments. El botó només apareix a partir d'un control original admès i amb ACL d'edició; pendent verificar el markup real de totes les files.

## Següent delta de desenvolupament (no és acceptació)

| Cas | Frontera segura pendent |
| --- | --- |
| Sense cobrar, sense factura | Confirmar que no hi ha cobrament, intenció en curs, factura o fracció i que el bloqueig PAY és efectiu abans del tancament acadèmic. |
| Parcial o total | Llegir assignacions SIF i projecció WEB; documentar procediment manual autoritzat amb titular, referència, import i conciliació. |
| Factura abans de pagar | No inferir absència d'efecte fiscal de zero cobrat; conservar original, classificar i rectificar quan pertoqui. |
| Deute i despeses | Preservar el deute exigible i determinar retenció/despeses segons política aprovada, sense CHARGE fictici. |
| PACK/GRUP/tercer | Atribució i abast inequívocs, pagador i titular verificats; mantenir bloqueig si no es poden reconciliar. |
| Callback tardà, reintent, fallada Moodle/correu | Reutilitzar gates i traça existents; recuperar la mateixa operació, mai reenviar o duplicar diners. |

No es declara aprovat cap procediment manual nou. Pendent validar què es pot habilitar independentment del motor complet, recuperació dels controls de motiu/observacions, opció de notificació, connexió segura amb revocació i conciliació i tancament acadèmic, i revisar contracte de la PR #1956 i inventari viu #1965 abans d'integrar.

## Proves ajornades expressament

No executades en aquest desenvolupament: PHP lint i regressions, contractes JS i races, HTML real de la icona, HTTP ACL/CSRF/IDOR (inclòs ID/DNI aliè, valors malformats, READ sense WRITE), DEV/PRE MySQL històric, concurrència canvi/baixa/cobrament, idempotència, callback tardà, Moodle i notificacions, reconciliació de tots els casos de la matriu. No substituir aquestes proves per lectura de codi. Sense merge a main ni flags/DDL/FTP.

## Continuació 11/12/2026 — reconciliació #1956 i lectura del pagament/PAY

Base actualitzada a #1956 @ `e4d358944c8fb1e3d13a2f82ab222ce832341a3e`, conservant els cinc commits anteriors de #2113 com a primer pare. S'incorporen els vuit commits del pare, inclosa #2006: el modal de baixa consumeix `IntranetEnrollmentPaymentReader::read` exactament com el modal Informació. No hi ha nou ledger, càlcul de pendent per diferència o inferència de zero cobrat. SIF exigeix FULL; l'absència d'evidència directa no acredita absència de cobrament.

El lector de context deriva IDPAG i comprova tipus I, un únic membre, cap regal vinculat, no USOC i model buit abans de delegar la consulta de l'enllaç CURS a `SifPaymentLinkAdminService::previewOriginalCourseLink`. Aquest servei ja exigeix ACL pròpia de revocació i verifica ID+IDPAG amb SIF. Es mostra només un estat de lectura (bloqueig registrat, no consta, o no verificable). No reutilitzar-lo com a autorització de baixa, no inferir que un enllaç és cobrable; no generalitzar a PACK/GRUP/REGAL/USOC. Consulta no atòmica entre WEB i SIF; el circuit d'execució ha de revalidar totes les fonts i els callbacks. No s'ha modificat el SIF ni el servei de revocació.

### Paritat original contrastada (blob b4b3ee742c705d823f79533bdf295a61484daf4b)

- Renderer original `Intranet.php` L6722: icona `baixa-ID`, text material `cancel`; per estats exclosos `donar-baixa-hide no-disponible`. Es reemplaça només l'acció exacta i no es reactiven els handlers legacy.
- L9114–9178: modal amb any/mes/curs, A PAGAR/PAGAT/PENDENT, motiu i opció de no enviar correu. Es recuperen any/mes/curs/aula i controls de motiu i notificació deshabilitats. Imports provenen del lector compartit, sense calcular deute pel delta de projeccions.
- L9179–9450: retirada Moodle actual/antic i perenne per inscrit 1; tutor si curs no acabat o fins a 15 dies després, resguard Secretaria; notificació alumne opcional. L'original prometia traspàs del PAGAMENT íntegre si hi havia import, que no és prova de disponibilitat o titularitat del saldo. No recuperar aquest text automàticament; revisar contracte de notificació existent #1357 i política #1991, preservar el tractament excepcional PROMOJUL 2023 com a històric, no com a regla genèrica. Sense enviaments nous.
- S'ha versionat l'URL del JS per evitar que el navegador conservi el comportament anterior.

### Inventari viu

AL-012 (Donar de baixa la inscripció): MAIN — circuit canònic #1357 present, gate vigent; #2008/#2113 — candidata parcial de consulta contextual, POST READ+WRITE+CSRF, PAY ACL independent, confirmació bloquejada; QA/DEV/PRE/PROD NV. Següent pas: flux transitori amb revocació/conciliació, política de procediment manual i retirada acadèmica. L'inventari viu de main (203 funcionalitats, #1965) encara no existeix a la branca pare #1956; no copiar-lo sencer ni substituir-lo amb una versió antiga. Aplicar aquesta actualització AL-012 en reconciliar amb main; preservar totes les altres files.

No s'han executat proves, segons instrucció. No merge a main ni flags, DDL, SMTP, FTP o desplegament. La confirmació continua bloquejada. Pendent validar l'execució i recuperar les decisions de notificacions; els controls de motiu i notificació encara són només visuals.


## Continuació 11/12/2026 — acord #2177, preparació del modal

Contrast de `codi-drive/intranet-actual/Intranet.php` (blob f947489d69d48b21199bab7afab1e0b41dbbd992, L9431–9481 i L9629–9880) i dels dos AJAX de baixa: es manté motiu, casella de correu, imports llegats, retirada Moodle i avisos. El confirmador de la còpia Drive és POST amb CSRF i guards però encara invoca `confirmaBaixa_modalDonarBaixa` directament. No es promociona aquest executor ni el GET de lectura. El text original que promet el traspàs íntegre no és vàlid com a autorització de fons.

Candidat de modal: esborrany exclusivament local amb motiu, observacions actuals escapades i noves observacions, casella de no enviar correu a alumne, conservar diners per defecte, sense pagament, devolució total/parcial i revisió econòmica. Import parcial orientatiu, sense validació d'import, no persistit. Estats diferents de 0/1/M deshabiliten el fieldset. No hi ha formulari de submit, handler nou, ni endpoint nou. Tancar/navegar descarta els camps. La confirmació continua bloquejada. El límit de 1500 caràcters és només una proposta de UI, no límit de persistència aprovat.

Reutilització prevista: `EnrollmentCancellationAcademicService::complete` ja fa baixa X i PERENNE X, data/motiu/actor i traça, amb transacció InnoDB i retirada Moodle actual/antic; no modifica PAGAMENT. `EnrollmentCancellationWorkflow` exigeix ECONOMIC_FISCAL_APPLIED (o estat posterior) abans de l'acadèmica; no saltar aquesta precondició ni activar el motor complet. Cal un handoff transitori durador i autoritzat que verifiqui i bloquegi PAY i callbacks, classifiqui deute/cobertura i titularitat i protegeixi diners abans d'invocar el servei acadèmic; #2178 és propietària de reserva i cua de retorn. No crear un segon ledger. Revisió fiscal de retencions/bestretes pendent. PACK parcial després de baixa general; preservar la decisió de descompte PACK, sense generalitzar CURS.

Prova de render preparada: `intranet/tests/test-cancellation-transitional-draft-render.php` (opcions, escapament, estats, absència de submit). **No executada.** Pendents proves i acceptació conjuntes. AL-012: afegir al registre viu, quan existeixi a la branca reconciliada, el delta d'esborrany editable local i dependències #2177/#2178, mantenir NV en QA/DEV/PRE/PROD. El fitxer d'inventari de main continua absent a la branca, no s'importa tot el fitxer ni es modifiquen altres files. Sense merge, flags o desplegament.

## DEC-INTRA-2008-20261213 · AL-012 · Modal de baixa

Acord de la responsable del 13/12/2026, #2008 i #2177. Manté la lectura POST protegida de #2113, el botó filtrat, la matrícula, l’històric, el pagament FULL i PAY. La informació econòmica prové de la mateixa lectura autoritzada de #2006. La projecció WEB és orientativa. Si falla, no es pressuposa zero. No es pot inferir una rectificativa de FACTURA_RELACIONADA ni descartar-la si manca. PENDENT VALIDACIÓ FISCAL.

Es conserva PAGAMENT a origen amb les condicions acordades. El retorn autoritzat total o parcial necessita expedient i reserva comuna de #2178. El romanent parcial es conserva i només l’import efectivament retornat redueix PAGAMENT. En revisió, bloquejar els fons fins a decisió. Amb zero no s’ofereixen devolucions. Abans d’executar cal revalidar imports, titularitat, fraccions, deute, factures prèvies, enllaços i pagaments tardans. Cap cua alternativa a #2181. PACK parcial, GRUP, USOC i pagadors tercers no s’executen.

La casella només exclou el destinatari alumne. Resguard i Inscripcions mantenen còpia independent. Tutoria en estat 1 fins al quinzè dia inclòs, amb còpia a Resguard. L’alternativa de suprimir totes les còpies perdria traça. En comptes de duplicar HTML en JS, Template.php carrega els dos fitxers privats de secretaria/baixa-curs amb els marcadors originals. MailSMTPComvive comparteix la signatura sense obrir SMTP. Previsualització amb dades de sessió i curs. Sense emetre documents, enviar, persistir observacions, fer reserves ni reactivar el POST antic.

Base 674cefb3. Cal conciliar els punts comuns de consulta.php, pàgina, lector i JS amb #2112 i #2179 abans d’integrar. Mantenir l’ordre del workflow existent i l’actualització WEB/Moodle, data, actor i motiu acumulat quan es connecti l’execució. El procediment manual només s’ha de fer pel circuit controlat amb evidència i conciliació, mai reenviant el formulari antic.

Provat localment en PHP 8.3 WASM, Node amb jsdom i Chromium amb Bootstrap 5.3.3 a 390 i 1200 px, matrícula fictícia. Reproducció amb php intranet/tests/test-cancellation-transitional-draft-render.php --html | node intranet/tests/cancellation-modal.cjs (jsdom extern). Sense BD, dades reals, SMTP, SIF, PAY ni Moodle. No desplegat. Mantenir NO GO fins a acceptació conjunta.

Reconciliada amb #1956 a 61f09b17 (quatre commits posteriors a e4d35894). La projecció del modal es manté indisponible si algun mètode queda en revisió. No s'obre gestió de pagador dins l'esborrany. Es preserven el lector i la navegació del pare per a la consulta habitual. Continuen pendents les proves d'integració amb #2179, #2112 i #2181.
