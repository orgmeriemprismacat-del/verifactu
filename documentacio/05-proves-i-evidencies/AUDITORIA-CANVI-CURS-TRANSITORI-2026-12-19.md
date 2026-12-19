# Auditoria del canvi de curs ordinari — 19/12/2026

**Base:** main `7f7132ae807ea659ba55c443f2d231d52eed7918`, arbre `f762f93ca6a490ac0766de6c0327d838155b280a`. El commit d'integració incorpora #2112, #2113, #2179, #2180, #2181 i #2182. Aquesta és una correcció incremental, no una reimplementació de #2112. HTML de referència aportat per la responsable: `Canvi-de-curs-v9.html`. Abast CURS individual, mode transitori; decisió vigent DEC-INTRA-CANVI-V9-20261213 i DEC-INTRA-CANVI-CURS-SENSE-CONSENTIMENT-20261218. REFUND_ALL i REFUND_PART són sol·licituds a tramitar a FAC044, no retorns bancaris executats. KEEP conserva l'excés a la matrícula nova amb la titularitat i procedència originals; DECIDE_LATER el reserva a l'origen. No existeix moneder, saldo disponible ni consentiment addicional obligatori. NO GO.

## Matriu de casos: revisió estàtica del codi real

Imports d'exemple EUR, origen 60, sense despeses. Pagat és l'import efectivament atribuït; la projecció WEB només serveix per previsualitzar. Cal conciliar CHARGE, lots, titulars, reserves i factures abans de l'efecte. No hi ha escriptures de prova en entorns reals.

| Origen | Destí | Pagat | Traspàs (KEEP o sense excés) | Pendent | Excés | MAIN: servei privat / modal | Candidata |
|---|---:|---:|---:|---:|---:|---|---|
| Sense pagar | 40 | 0 | 0 | 40 | 0 | Previsualització; executor privat refusava preu diferent | Executor privat calcula i insereix tarifa destí, si gate i SIF |
| Sense pagar | 60 | 0 | 0 | 60 | 0 | Previsualització; executor privat igual preu, sense ruta | Verificacions addicionals |
| Sense pagar | 90 | 0 | 0 | 90 | 0 | Previsualització; executor privat refusava preu diferent | Executor privat calcula i insereix tarifa destí, si gate i SIF |
| Parcial | 40 | 30 | 30 | 10 | 0 | Previsualització i owner pagat privat | Reconciliació de presentació |
| Parcial | 60 | 30 | 30 | 30 | 0 | Ídem | Ídem |
| Parcial | 90 | 30 | 30 | 60 | 0 | Ídem | Ídem |
| Total | 40 | 60 | 60 | 0 | 20 | Previsualització, FAC044 split i owner privat | Distingeix excés i import a origin/destí |
| Total | 60 | 60 | 60 | 0 | 0 | Previsualització i owner privat | Reconciliació de presentació |
| Total | 90 | 60 | 60 | 30 | 0 | Previsualització i owner privat | Reconciliació de presentació |
| Parcial (excés) | 40 | 50 | 50 | 0 | 10 | Previsualització, FAC044 split i owner privat | Distingeix excés i import a origen/destí |

**Totes les files: no confirmables des del modal de Secretaria en main ni en aquesta candidata.** Els executors privats no són una operativa desplegada; en pagats, qualsevol facturació que exigeix un efecte fiscal, cobrament/procedència ambigu, mandat comercial absent, o lot no conciliat és REVIEW. El repartiment no autoritza la devolució.

| Cas d'excés (pagat 60, nou 40) | Destí | Reservat origen | A retornar proposat | Excés vinculat destí | Pendent |
|---|---:|---:|---:|---:|---:|
| KEEP | 60 | 0 | 0 | 20 | 0 |
| REFUND_ALL | 40 | 20 | 20 | 0 | 0 |
| REFUND_PART (8) | 52 | 8 | 8 | 12 | 0 |
| DECIDE_LATER | 40 | 20 | 0 | 0 | 0 |

Fórmula de presentació: total = preu + despeses; pendent = max(0,total - pagat); excés = max(0,pagat - total); reservat origen = retorn proposat o excés si decisió pendent; traspàs destí = pagat - reservat origen; excés destí = excés - reservat origen. Es preserva pagat = traspàs + reservat. Exemple amb despeses: preu 40 i despeses 15, pagat 60, excés 5. Amb 30 pagats, pendent 25. **Els executors privats només autoritzen despeses zero**; el càlcul no acredita aprovació ni una política fiscal per cobrar despeses. Imports editats manualment només en previsualització amb motiu i topall tarifa ordinària; falta font independent d'autorització d'execució. Prova unitària de presentació: 85 particions (4 imports pagats × 5 tarifes × 2 despeses, ampliat a 4 tractaments quan excés; inclou sobrepagament). Prova PHP addicional compara els resultats amb el split real FAC044 i els tres valors obsolets consent.

## Recorregut i comparació funcional V9

| Funció | Evidència real MAIN | Resultat i correcció |
|---|---|---|
| Obertura del modal/ACL | `intranet/public/js/alumnes-mostrar-alumne.js`, `intranet/public/js/alumnes-canvi-curs.js`, `intranet/app/ajax/alumnes/consulta.php` | Present: render privat del modal, accions POST de lectura amb ACL, context/target/preview, caducitat de versió. No tocar Consulta alumne general. |
| Context d'origen | `IntranetTransitionalCourseChangeReader.php`, `IntranetCourseChangeEconomicEvidence.php`, `IntranetCourseChangeRefunds.php`, `IntranetCourseChangeTerms.php` | Present: matrícula, dates, grup, tutor, certificat, històric, pagament i factures/reserves. Correcció certificat 0 = absent. Casos amb baixa i expedients oberts: només lectura/revisió. |
| Selecció i informació destí | `IntranetTransitionalCourseChangeReader.php`, modal V9 | Present: any, mes, curs, informació i tarifa estimada. No acreditació visual pixel a pixel del prototip; conservar estil original. |
| Tipus de canvi, motiu, observacions, desactivar avís alumne | modal V9 i `IntranetCourseChangePreview.php` | Presents a editor; tipus 0–4, despeses segons origen amb tipus 4; autorització d'efecte per tipus 4 pendent. |
| Condicions comercials | reader/preview, `IntranetEqualPriceCourseChange.php` | Estimacions tarifa ordinària, exalumne, Carnet Jove, descomptes validats/històric; descompte històric o ambigüitat no es pressuposa. Preu manual justificat i topall. Candidata admet tarifa automàtica diferent en cas unpaid verificat, no amplia a manual. |
| Càlcul i vista prèvia | `IntranetCourseChangePreview::amounts`, JS V9 | Present; abans no separava formalment el traspàs de la reserva. Candidata quantifica traspàs, reserva, excés, pendent i contrasta retorn del servidor; previsualització no té efectes. Sense consentiment obligatori. |
| Factures/impacte fiscal | `IntranetCourseChangeEconomicEvidence`, JS `documents`, SIF `CourseChangePreviewService` | Evidència i estimació, no autorització d'emissió. Correcció de textos que podien anticipar rectificatives / conservar concepte; verificació no fiscal exacta per unpaid. F1, R, múltiples factures i prepagament: revisió independent necessària, no reintroduir mode definitiu. |
| Titularitat | #2179; `TransitionalCourseChangeFunds` / `TransitionalCourseChangeEventBinding` | Conserva titular i lots acreditats (no DNI ni OTP com a prova). El consent obsolet és inoperant en preview; el contracte aprovat és independent. Titular diferent no invalida per si mateix; falta composició real amb pagador acreditat i casos mixtos. |
| Excés: quatre opcions | `PendingRefundCourseChange::split/beforeTransferCommand`, owner | FAC044 existent; reserva abans de debit, conserva l'excés expressament mantingut vinculat destí. Candidata corregeix editor, revisió i correu (no moneder/saldo). No es modifica V5. |
| Confirmació efectiva | `consulta.php`; JS botó permanentment disabled | **FALTA** endpoint/composició confiable d'efecte; no activar flag ni connectar amb manage definitiu. |
| Traspàs sense pagar | `IntranetEqualPriceCourseChange::execute` | Private, gate conjunt obligatori, PAY bloqueig, journal PAY_PENDING -> MOODLE_PENDING -> COMPLETE. Candidata preu inferior/igual/superior i lectura exacta; manca composició de guard independent i notificació real. |
| Traspàs pagat | `IntranetPaidCourseChangePreparation`, `TransitionalCourseChangeOwner` i `TransitionalCourseChangeFunds` | Private, prep/bloqueig; **falta productor de PAID_DESTINATION_STAGED**, font immutable d'aprovació comercial/fiscal i fence global verificat. No simular destí ni crear matrícula activa sense protecció. Owner usa writer comú #2182 i FAC044 abans de traspàs. |
| Pagament pendent i PAY | original IDPAG + nou IDPAG únic; `IntranetCourseChangeNotice`, `CanviCursMail.php` | Preparació privada, previsió d'accés PAY, bloqueig original i consulta d'accés Secretaria; falta composició real estable per reentrades i correulink de titular tercer. No generar link d'alumne d'un altre pagador. No canvi al generador (AL-020). |
| Actualització acadèmica | `TransitionalCourseChangeAcademicClosure`, `...AcademicAck` | Private: baixa origen C/PERENNE X i evidència job, destí preparat; sense productor o confirmació no es pot executar. No alta automàtica Moodle destí si correspon a gestió habitual posterior. |
| Moodle | `IntranetCourseChangeMoodle::plan/finishVerified`, `TransitionalCourseChangeMoodleCheckpoint` | Private DEV, identitats exactes i absència readback; replay ACK no torna a esborrar. Correcció de shared room en unpaid. Sense prova de campus real. |
| Comunicacions | `CanviCursMail`, `IntranetCourseChangeNotice`, `templates/secretaria/canvi-curs` | Template.php original; previsualització sense enviament; private CAS PENDING/IN_FLIGHT/receipt. Candidata vincula journal a event/aprovació/projecció/dades, afegeix terminal owner private SIF -> WEB, sense reenviar ni tocar diners. DDL candidata DEV només, no executada; journals antics sense scope queden en REVIEW. Falta transport verificat i composició. |
| Errors i idempotència | journals WEB, event UC071, shared money #2182, FAC044, PAY, Moodle | Revalidació, locks, CAS, reintent per aprovació immutable; candidata terminal reread SIF abans de tancar WEB, no retorna a writer. Manca QA de falles reals per cada frontera, no assumir atomicitat distribuïda. |
| Resultat Consulta alumne | `IntranetCourseChangeProgress`, modal específic | Estats visibles/revisió i bloqueig de repetició. Candidata permet al futur owner marcar COMPLETE verificat en pagats (sense modificar Consulta alumne general). Sense endpoint no es pot demostrar la pantalla final ni moviments conciliats de punta a punta. |

## Separació de responsabilitats i casos limitants

No s'ha modificat internament el writer compartit #2182, FAC044/V5, la UI general, Template.php, ni USOC, REGAL, PACK, GRUP. No es creen saldos. Casos que s'han de provar amb recursos autoritzats i no es donen per resolts: despeses i preu manual, pagaments fraccionats amb diverses factures, factures abans de pagament, rectificacions, titularitat de tercers/mixta, canvi successiu, saldo WEB discordant amb SIF, devolucions pendents/autoritzades/parcials, duplicats i grups, alta Moodle compartida, expiració i reentrada PAY. El circuit USOC específic no és el circuit ordinari ni se n'hereten permisos.

## Microtasques corregides en candidata

1. Reconciliació de càlcul i repartiment en preview PHP/JS: comparació amb FAC044, textos de diferència i fiscalitat, vista prèvia de correu.
2. Executor private unpaid: diferenciació preus origen/destí, classifier SIF exact, origen/destí i exclusió baixa, readback i protecció de Moodle compartit.
3. Preparació pagada: comprovar també motor InnoDB del journal de baixa.
4. Comunicacions: prova duradora lligada a l'aprovació, fase terminal amb confirmació econòmica/acadèmica/Moodle preexistent, receipts acceptats, CAS WEB després de commit SIF original. No reautoritzar moviment ni reenviar en recuperació.
5. Tests ampliats i documentació AL-011. Res de #2112 duplicat.

## Verificació i següents passos (NO GO)

- Executat: Node --check JS modal i prova DOM (només sintaxi); node `intranet/tests/course-change-v9-partition.cjs`: PASS 85 particions sense DOM/DB.
- No executat: proves PHP unitàries i SQLite, per absència d'executable PHP; prova DOM no executada perquè el binari Chromium real no existeix (wrapper present). Proves PHP i DOM versionades. No es declara QA completada. No es fa servir el bloqueig Actions per abandonar correccions.
- P0: crear proveïdor durable d'autorització comercial i fiscal i fence PAY/WEB/SIF de tots els escriptors implicats; després productor destí staged idempotent, sense modificar el motor comú.
- P0: composar endpoint de confirmació ordinari amb permisos, CSRF, revalidació, idempotency key, recuperació per fase i resultat Consulta alumne. No reutilitzar el flux definitiu.
- P0: integrar l'execució de notices, recepció verificable QA i finalitzador amb els proveïdors reals; també tancament de notices unpaid.
- P0: QA amb MySQL/HTTP/Moodle/SMTP de proves, fallades abans/després de cada commit, late callback, races, reentrada i casos d'escriptura. Verificar V5, lots i IDPAG amb lectures abans/després. Només decisió separada autoritzarà qualsevol activació.
- P1: completar casos comercials/fiscals que necessiten aprovació independent i validar comparació visual del modal V9.

Cap merge, desplegament, migració executada en entorn real, ni activació de flags o noves regles fiscals.

### Continuació: productor de destí pagat (#2205)

- `IntranetPaidCourseChangePreparation::stageDestination`: exigeix PAID_PAY_BLOCKED, reserva IDPAG original, aprovació independent, bloqueig PAY verificat i lease extern amb exclusió de tots els escriptors fins a ACK. En una transacció WEB DEV crea un únic destí individual amb PAGAMENT=0 i estat 0 i CAS de diari, amb prova persistent; el replay comprova el mateix destí i prova.
- `paid_stage` és una migració candidata, no executada. L'autorització final ha de contenir `academic.stage_sha256` i el consumidor UC071 la valida; no es backfillen proves inexistents.
- Proves PHP sense BD ampliades (preparació i tancament acadèmic; no executades, runtime PHP no disponible). No s'ha verificat la inserció sobre WEB_DEV ni l'exclusió real de canals. No existeix un proveïdor real del lease en aquesta PR. NO GO.


### Continuació: confirmació, evidència i recuperació del mateix intent

- `IntranetCourseChangeReview` reusa exactament el pipeline de previsualització des de l'ordre CONFIRM; cap dada del formulari és una autorització econòmica.
- `IntranetCourseChangeCommand` (ACL/CSRF existent, només WEB DEV i `INTRA_COURSE_CHANGE_2007_DEV=1`, no activat) desa una sol·licitud única per origen amb IDPAG, actor, clau original, hash del draft i partició recalculada. Repetir el mateix input recupera l'intent; un canvi d'actor, destí o imports no crea una altra operació. El modal específic mostra estàtus de sol·licitud, destí i represa (sense reenviar imports); no confon la confirmació amb la finalització. L'executor unpaid només s'invoca amb tariffa automàtica, zero fee i un wrapper real; el seu COMPLETE històric es presenta com UNPAID_NOTICE_PENDING.
- `IntranetCourseChangePreparationEvidence`: lector d'evidència signada RSA (domini específic de preparació, key públic de configuració, fitxer privat per hash de clau, lock estable compartit durant l'operació, caducitat). No genera una aprovació de previsualització. El productor no funciona sense closures reals de fence. Cap consentiment addicional obligatori.
- `TransitionalCourseChangeOriginalApproval`: dos signants independents per l'envelope original UC071, domini separat, lock de publicador privat i caducitat renovable sense canviar el digest original. `TransitionalCourseChangeDriver::advanceSigned` consumeix el mateix intent WEB, compara target, IDPAG i imports/treatment aprovats, prova staged i hash del draft. CAS `sif_attempted_at` abans de NEW; després d'incertesa MAI repeteix NEW (si no hi ha event o anchor, REVIEW); usa resumeCommitted o tancament de comunicacions quan correspongui. El callback privat de transport no pot declarar COMPLETE: el terminal verifica rebuts persistents. DI sense compondre a cap servei públic.
- Mantenim bloqueig de nova sol·licitud per origen, sense moneder; falta resoldre el circuit automàtic de transport i invitació PAY (especialment tercer pagador), i la semàntica de fees/fraccions/rectificació no autoritzada explícitament. No s'ha modificat cap motor compartit ni V5.
- `course-change-command-no-db.php` i `course-change-driver-no-db.php`: proves candidates de hash, idempotència, signatura, àmbit, caducitat i rebuig de NEW després d'incertesa. DOM candidat de represa i no duplicació. Node syntax i 85 particions PASS; PHP i DOM no executats (no runtime local), cap test BD/QA real. Migracions candidates exclusivament WEB DEV, no executades. NO GO.

#### Contracte de composició pendent (no activar)

- El publicador privat WEB ha d'escriure `intranet/private/course-change-evidence/<sha256(operation_key)>.json` amb `json` i `signature`, i usar `LOCK_EX` sobre el fitxer estable `.lock` en escriure/retirar. Clau pública `INTRA_COURSE_CHANGE_PREPARATION_PUBLIC_KEY`. No es versionen claus ni evidència.
- El runtime privat `intranet/private/course-change-runtime.php` ha de retornar closures `sourceFence`, `stageFence`, `assertLease`, i opcionalment `unpaidFence`, `unpaidGuard`. Abans de proveir-los cal evidència de revocació/exclusió persistent de tots els escriptors (PAY, Redsys, banc, ingrés manual, sessions, checkout i callbacks); el fence compartit UC020b no n'és prova suficient. No hi ha cap provider que retorni true de conveniència.
- El publicador SIF ha d'escriure `sif/private/course-change-evidence/<sha256(operation_key)>.json` amb `json`, `commercial`, `ownership`, lock estable i claus públiques diferents `SIF_DEV_COURSE_CHANGE_COMMERCIAL_PUBLIC_KEY` i `SIF_DEV_COURSE_CHANGE_OWNERSHIP_PUBLIC_KEY`. El worker privat ha de proveir sessions PDO fresques DEV, evidència de lots/titularitat, channelProof real, adaptador Moodle i entrega de notificacions amb receipts. No s'ha registrat un cron ni cap ruta de SIF pública; enllaç PAY no retorna cap token al modal.


### Continuació: PAY estable i conciliació de notificacions

- Revisat codi real: `CoursePaymentContinuationLink::url` crea IV aleatori cada crida; `PaymentAccessOtpService::noticeInvitation` revalida el contacte i retorna el link rotat vigent (o null). El worker original mantenia un manifest de bytes; recrear el link legacy després d'un timeout podia impedir reconciliar el lliurament original.
- `TransitionalCourseChangeStableInvitation` conserva la mateixa invitació per event en un fitxer privat segellat AES-256-GCM, AAD lligat a event, destí/IDPAG, import, hash destinatari, aprovació/projecció i dades originals. Bloqueig estable, fsync, rename i lectura verificada abans de transport. Mai token en el diari fiscal, resposta de Secretaria o log. Cal directoris/locks privats (0700/0600), secret base64 de 32 bytes `SIF_DEV_COURSE_CHANGE_NOTICE_KEY`, i filesystem DEV que suporti fsync de directori. No es provisiona res.
- El servei propietari `TransitionalCourseChangeDestinationLink` continua usant l'emissor PAY original i els gates canònics. En replay, el token rotat ha de coincidir exactament, o el legacy ha d'estar verificat pel lector canònic amb clau actual i el mateix IDPAG/matrícula. Si hi ha rotació o canvi de destinatari incompatible, REVIEW, no reenvia a cegues. No es modifica el generador general ni l'autenticació de PAY.
- El driver privat envia el callback de PAY al transport WEB, únicament amb context COMMUNICATION_PENDING rellegit per l'owner, i compara context/idpag/import abans de lliurar l'URL. La composició del transport i el proveïdor dels canals reals continuen pendents. Tercer pagador amb contacte diferent continua REVIEW, no es força el correu de l'alumne.
- El gate monetari exigeix la mateixa referència del lease durable original, no una evidència de canal aliena al destí staged. Preparació exclou aules compartides abans de traspàs; NEW valida el pla signat abans de consumir el marcador irreversible. Sense execució de PHP/BD; prova no-DB de segellat i canvi d'àmbit afegida i prova de fence ampliada. NO GO.


### Continuació: connexió Secretaria–SIF i ACK sense pagament

- Ruta **exclusiva transitòria** `/api/course-changes/transitional-advance.php`: POST autenticat amb el protocol intern existent, rol de canvi, actor original, clau i hash del diari WEB. Només `SIF_ENV=development` i gate candidat `SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV=1`, no activat. No redirigeix mai a l'endpoint definitiu. Compon `TransitionalCourseChangeDriver` amb els serveis compartits existents, sense modificar-los. Filtra la resposta a estat.
- Connexió WEB writer pròpia de UC071 (`SIF_UC071_WEB_WRITE_DSN/USER/PASSWORD`); sense fallback al compte comú readonly ni al d'UC019. Comprovació de `web_dev` i `sif_dev`. No es provisionen credencials ni grants.
- `SifInternalApiClient::advanceTransitionalCourseChange` signa la ruta concreta HTTPS; `IntranetCourseChangeCommand` l'invoca sobre el mateix intent des de staged i fases posteriors, després d'alliberar el lock de comandament. URL privada `SIF_TRANSITIONAL_COURSE_CHANGE_API_URL` no configurada. La ruta exigeix `sif/private/course-change-worker.php` amb els providers reals d'evidència, canal, Moodle i transport; sense fitxer queda pendent, sense tornar a l'antic motor.
- Sense pagament: l'executor ja no marca COMPLETE després de treure accés Moodle. Persistència nova `UNPAID_MOODLE_ACKNOWLEDGED` amb rebut original i represa de només lectura; bloqueja un canvi nou sobre destí fins a tancament. Consulta del canvi mostra comunicacions pendents, també si s'observa un COMPLETE antic sense comprovant. No existeix encara terminal d'avisos sense pagament ni emissió efectiva de l'enllaç d'aquest cas; cal implementació/prova abans de GO. Migració candidata WEB DEV no executada.
- Proves no-DB de classificació ampliades; Node check i 85 particions PASS, PHP/DOM/HTTP/BD no executats en aquest entorn. El candau de tots els escriptors i la composició privada dels serveis són prerequisits reals dels quals no es pot deduir compliment per la sola presència del codi. NO GO.


### Continuació: terminal propi del canvi sense pagament

- `IntranetEqualPriceCourseChange` desa context WEB original no-PII del canvi unpaid amb clau de sol·licitud, estat original, imports, IDPAG i hash del checkpoint. `IntranetCourseChangeUnpaidCompletion` el consumeix exclusivament des d'UNPAID_MOODLE_ACKNOWLEDGED, verifica dues matrícules, IDPAG exclusius, PAGAMENT=0 i absència de factura/data de pagament, imports vigents, baixes concurrents i prova Moodle; exigeix aprovació signada zero-pagament vinculada al destí i digest de destinataris. No crea event monetari al SIF.
- Usa el mateix renderer de canvi i `Template.php` original. El context `UC071_UNPAID_NOTICE_CONTEXT_V1` exigeix tots els imports traspassats/reservats/retornats a zero. ID del lliurament estable específic unpaid derivat de la clau original (no és un UUID d'event monetari). Reusa journal CAS d'avisos (IN_FLIGHT mai es reenvia sense receipt), scope/manifest i verificació de tots els rebuts abans del CAS WEB COMPLETE; l'estat a Consulta alumne valida l'ACK contra el journal. Sense backfill d'antics COMPLETE.
- Substitueix la mancança de terminal detectada a la secció anterior. El worker encara necessita proves reals de tots els escriptors, `openUnpaidNoticeWeb`, `unpaidNoticeFields`, `unpaidResolvePay` (invitació canònica estable i titular verificat), `unpaidTransport`, i opcional `unpaidLookupReceipt`, sota `unpaidFence` durant tota la represa. L'aprovació privada zero-pagament ha de tenir `notice_schema=UC071_UNPAID_NOTICE_APPROVAL_V1`, amb les identitats i imports originals. No existeix un emissor o transport real configurat ni un tercer pagador automàtic. No es demana consentiment nou al pagador. No es fa cap alta de flag/migració/secret.
- Proves candidates `course-change-unpaid-notice-no-db.php`: context zero, prohibició de zero en context pagat i comprovant terminal inalterat, rebuig d'IN_FLIGHT. No executades (PHP absent). Node syntax i 85 particions PASS; PHP/DOM/BD/QA NV. NO GO.


### Continuació: resultat terminal verificat a Consulta alumne

- El terminal UC071 pagat desa una prova WEB no-PII del rebut complet després de rellegir el checkpoint SIF **COMPLETED** i verificar els ACK econòmic/acadèmic/Moodle. CAS amb fase i prova en la mateixa transacció; reentrada només compara la prova original. No es marca COMPLETE si l'única evidència és una etiqueta històrica ni es reconstrueixen ACK absents.
- `IntranetCourseChangePaidTerminal` valida a la projecció específica del canvi clau de petició, actor, IDPAG, hashes, tancament acadèmic, Moodle i rebut d'avisos (mateix algorisme dels propietaris WEB i SIF). El modal prioritza aquesta projecció sobre l'etiqueta del diari antic; no modifica la UI general Consulta alumne.
- El terminal unpaid exigeix exactament un conjunt complet de rols d'avís (0, 2, 3 o 5) i dos CAS per cada rebut. No accepta un subconjunt ni un IN_FLIGHT encara que el hash coincideixi. Sense reobrir diners ni V5.
- Migració candidata WEB DEV `paid_terminal` no executada. Tests sense BD de contracte de rebut comú, fases o dades incoherents i grup parcial. Node 85 particions PASS; PHP/DOM/BD/QA NV. NO GO.


### Continuació: ingesta privada de l'evidència independent

- Utilitats candidates CLI `intranet/scripts/course-change-preparation-evidence.php publish` i `sif/scripts/course-change-original-evidence.php publish`, exclusivament `SIF_ENV=development`. Reben per STDIN un objecte amb `request` (source_id, source_idpag, actor, operation_key, input_hash) i `record` (json, signature) per WEB; per SIF `operation_key`, `actor` i `record` (json, commercial, ownership). No generen ni custodien claus privades, no signen cap pla, no escriuen BD. La vinculació amb el diari real i lots/condicions continua sent revalidada pel propietari abans de cada efecte.
- Únic directori privat preprovisionat `private/course-change-evidence` de cada canal amb permisos sense accés grup/altres (0700); fitxers/lock 0600. Lock estable compartit amb el lector durant els commits, publicació atòmica, fsync, readback i verificació RSA; idempotència del mateix envelope; renovació de caducitat només amb idèntic contingut aprovat, sense rollback d'expiració.
- `withdraw <operation_key>` (CLI privada) conserva l'evidència revocada amb extensió .withdrawn sota el mateix lock. No pot ressuscitar-se un envelope retirat per reintentar un canvi. No s'autoritza cap nova sol·licitud ni moviment; la conciliació d'una revocació requereix revisió del propietari. No es provisionen directoris ni claus reals ni s'executen les utilitats contra el hosting.
- Proves candidates de publicació, equivalència WEB/SIF, renovació, firma manipulada, lock del lector, exclusió PROD i retirada permanent. Sense executable PHP, les proves encara no s'han executat. Aquesta ingesta no és el signant independent ni acredita cap fence, font comercial/fiscal o titularitat en un cas real. NO GO.


### Continuació: composició del propietari amb l'evidència canònica de #2179

- `TransitionalCourseChangeApprovedEvidence` consumeix les dues signatures independents del mateix pla inicial per proporcionar `protection` i `ownership_receipt_approval` al servei canònic `CourseTermsFundEvidence`. El pla UC071 incorpora `commercial_protection` (prova activa de l'obligació original amb estat, import, matrícula, IDPAG i referència) i `receipt_scope_sha256` exactament per a cada lot traspassat/reservat. La prevalidació abans de l'intent NEW exigeix el preu original del draft i tota la partició; no pot deduir la prova del preview.
- El lector #2179 existent consulta el certificat original del cobrament i les assignacions reals sota locks. El callback propi revalida el hash aprovat de tot l'àmbit canònic (titular opac, IDPAG i import original, lot/arrel, referència, cobertura, fingerprint del certificat i import residual), amb la firma encara vigent. Tercers titulars no són substituïts per l'alumne, DNI, OTP o perfil de pagador; no hi ha consentiment addicional.
- El driver no necessita una closure d'evidència genèrica procedent del worker: la composició del propietari es fa exclusivament després del lector signat. Els emissors independents encara han de generar les proves des de dades autoritatives. El contracte del worker continua requerint `channelProof`, `finishMoodle` i `deliverNotice` reals.
- Límit del codi canònic verificat: `CourseTermsFundEvidence::verifiedReceiptReader` només acredita arrels individuals directes; `TransitionalEnrollmentCommercialEvidence::__invoke` marca tots els lots com no verificats quan són de més d'un titular. Per tant, canvis successius sobre lots ja traspassats, titularitat mixta i rebuts històrics sense prova canònica continuen REVIEW; no es relaxen les verificacions del motor compartit. Tampoc es converteix el titular de diners en responsable del pendent de pagament.
- Proves candidates de partició incloent reserva parcial, vinculació exacta i mutacions del certificat/titular/import, sense BD. Node 85 PASS; PHP i QA reals NV. NO GO.

### Revisió de les deu microtasques i represa (19/12)

- Confirmació: verificat que a MAIN el botó continua deshabilitat; la candidata el permet exclusivament amb projecció/gate servidor. Etiqueta «Confirma el canvi», enviament de l'ordre CONFIRM al propietari (no endpoint definitiu), bloqueig de doble clic, fase pendent ben diferenciada de COMPLETE. Avanç local encadenat de fins a tres checkpoints de preparació pagada (només si s'ha rellegit un avanç estricte); no reintenta un commit incert ni envia avisos unpaid una segona vegada.
- Moodle: la ruta transitòria SIF compon ara l'adaptador propietari dedicat `TransitionalCourseChangeMoodleRuntime`, no exigeix una closure Moodle externa. Compara les identitats exactes del pla durable, les representa igual amb PDO/mysqli, verifica manual/student, exclusió d'ambigüitat entre campus i de rol orfe, dues BD DEV diferents i taules InnoDB. Bloqueja i rellegeix ambdues BD abans de donar baixa; si s'interromp entre commits, només reconcilia absència de les identitats originals, mai elimina identitats noves. Replay amb ACK només llegeix. Es reforça també la captura/readback de l'adaptador WEB unpaid. L'alta WEB del destí és en estat 0 segons el circuit d'inscripció original; no es força una alta anticipada a Moodle ni s'atribueix un grup no aprovat. Les credencials separades `SIF_UC071_MOODLE_{CURRENT,OLD}_{DSN,DATABASE,USER,PASSWORD}` no es configuren aquí. Exigeix MySQL amb server_uuid i bases explícites DEV.
- PAY: l'issuer propi del canvi pagat pot crear automàticament el lock privat per event (0600, directori 0700 prèviament autoritzat, identitat i durabilitat comprovades). La revocació d'origen del servei existent continua lligada a la prova del fence; el gate, la verificació de titularitat i el lector PAY canònic no es relaxen. No s'instancia cap invitació en aquesta auditoria.
- Comunicacions: el transport rep ara l'adreça natural exacta autoritzada (quart argument), que abans mancava al callback tot i estar inclosa al manifest. El journal conserva només el hash; en DEV l'adaptador ha de continuar encaminant a la bústia/sink QA, no a l'adreça real. Prova SQLite ampliada per assertar la vinculació de tots els rols. El transport físic i el lector privat de dades segueixen pendents de composició verificable, tant pagat com unpaid.
- Massiva: revisats el contracte del 17/12 i la decisió vigent del 18/12 a `INTRA-DEV-CONSULTA-ALUMNE-CANVI-TRANSITORI-2007.md`, i el codi MAIN FAC044 i del planner. `lockedCourseCancellation` acredita el cas i l'exacta reserva pròpia; `massCancellationPlan` només retorna REVIEW, el planner conté `RESERVED_TRANSFER_HANDOFF_NOT_WIRED`. Històricament no hi havia consum atòmic. `PendingRefundCases` no té API pública equivalent, `reduceOwnLot` és privada. No fer alliberament + transferència separats, ni SQL privat sobre reserves, ni reimplementar V5/#2182. Pendent contracte atòmic del propietari.
- Fraccions, factura prèvia, despeses i impacte fiscal: verificats els rebuigs explícits de staging i de `approvedPartition`. No es converteix cap classificació del preview en autorització fiscal ni s'infereix una R/F1. Continuen REVIEW quan cal una resolució o termes fora del subset aprovat. Les 85 particions són verificació d'estimació UI, no 85 operacions monetàries end-to-end.
- Proves: `node --check` modal i DOM PASS; `node intranet/tests/course-change-v9-partition.cjs` PASS 85. Test DOM confirmació i doble clic, i PHP no-DB de Moodle/progrés/contracte del transport versionats però no executats: entorn sense PHP i Chromium funcional. No s'han accionat BD, PAY, Moodle, SMTP, migracions, flags ni producció. #2205 continua DRAFT / NO GO.

#### Revalidació amb MAIN avançat (#2207)

- MAIN ha avançat durant l'auditoria i integra #2207 (`10a4802b6bc063ffb198e9cda31eddd5d6757362`). Diferències des de la base c9ae1d04: ACL FAC044, checkpoint del fence continu, recoverRegistration i verificacions de retorn UC028; cap API pública de consum atòmic de la reserva pròpia de canvi. Revalidats `PendingRefundCases` i `PendingRefundRegistration` actuals i dossier de devolucions. Les regles històriques de reserva pròpia, CHARGE, titularitat i romanent íntegrament reservat es mantenen; no extrapolar la recuperació de REFUND a traspàs de curs.
- Restituïda exactament la fila FAC-044 de l'inventari de la base; el diff correctiu només canvia AL-011. No sobrescrivim les noves anotacions ni el codi V5 de MAIN. Sense actualitzar main, fusionar/rebase ni activar res.

#### Paritat comercial amb el canvi original: fracció i estat acadèmic

- Revisat `original/intranet/ajax/alumnes/realitzarCanviCurs_CanviCurs.php` i `original/intranet/Intranet.php::realitzarCanviCurs_modalCanviCurs` (línies 8513–9025, MAIN). El circuit anterior reutilitzava IDPAG, copiava PAGAMENT/DATA PAG/FACTURA_RELACIONADA directament a destí, posava PAGAMENT=0 a origen, generava URL legacy, estat 0 a destí i baixa Moodle a origen. Enviava per MailSMTPComvive sense un comprovant durable (el constructor no valida el retorn de send). No és un precedent de consum de reserva V5 ni d'atomicitat, i no s'ha recuperat aquest writer.
- Regla comercial històrica (línies 8741–8764): FRACCIONAT=1 només quan hi ha part pagada i resta positiva; 0 si no hi ha pagament, està íntegrament pagat o hi ha excés. DEC-FRAC-2026-10-11-01/02/05 preservades: no emetre factura ni generar cobrament per canvi acadèmic. La porció simple de pagament parcial ja no queda exclosa només per FRACCIONAT=1 quan no hi ha FRACCIO/mètode històric i el pagat és estrictament inferior al preu original. Autorització independent fiscal i de rebuts encara imprescindible.
- Destí pagat: staging sempre FRACCIONAT=0, FRACCIO=0; check abans d'efecte. Després de l'ACK monetari compartit i dins la mateixa transacció WEB de tancament acadèmic, es calcula el flag de destí amb els cèntims exactes de la projecció original i el preu aprovat, comprova la fila real i CAS només FRACCIONAT. Replay verifica flag, no actualitza ni copia mètode, pagaments, factura, data de pagament o lots. No s'altera el writer o projector compartit. Si un tancament antic presenta un flag incompatible, REVIEW i no backfill.
- Proves PHP no-DB de preparació i flag candidates; 85 particions Node PASS. No acredita encara execució amb factura prèvia, fraccions fiscals complexes, rectificatives, despeses, dades reals o aprovacions independents. Decisions de fraccionament existents no donen una exempció de la resolució fiscal del canvi. NO GO.


#### Confirmació sense factura directa (V9)

- La projecció UC042 FULL distingeix `NO_DOCUMENTS` (cap relació/línia fiscal directa) del cas incomplet `REVIEW`. No certifica absència de diners. La confirmació persistent de l'operació sense pagament exigeix comprovacions separades de PAY_OPEN, NO_DIRECT_MATCH, NO_MATCH i absència de revisió de devolucions. En pagades sense factura directa, només es registra la intenció quan hi ha atribució MATCH; l'efecte exigeix les mateixes proves independents del propietari que abans. Cap modificació de diners o factures.
- Quan el checkpoint durable unpaid Moodle avança a UNPAID_MOODLE_ACKNOWLEDGED, el comandament intenta el terminal privat d'avisos sense exigir una nova acció de Secretaria; no repeteix una fase incerta o sense avanç.
- Regressions PHP no-DB de documentació absent/incompleta, confirmació i checkpoints incorporades (PHP no disponible). Node 85 particions i sintaxi JS PASS. No acredita execució real; proveïdors independents pendents, NO GO.
