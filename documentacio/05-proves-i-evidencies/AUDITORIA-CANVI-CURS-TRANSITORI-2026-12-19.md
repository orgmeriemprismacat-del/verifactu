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

#### Lectura real de dades d’avís unpaid

- Reutilitzats els destinataris històrics de `original/intranet/Intranet.php` 8930–9075: correu de tutor des de personal.MAIL_PRISMA, alumne des de WEB, còpies naturals de Secretaria/Inscripcions. El lector UC071 privat compara sol·licitud, destí/origen, DNI, IDPAG, edició, estat i dades personals; dóna error davant tutoria ambigua quan cal avisar. Utilitza el DATETIME original de sol·licitud (interpretació Europe/Madrid, cal validar timezone de WEB DEV), la mateixa funció de text/data de la previsualització i el digest independent autoritzat; no utilitza la data actual en reintents. No publica dades personals en projecció/registre SIF.
- Connectat el lector al terminal unpaid en lloc de la closure unpaidNoticeFields; conserva firma, journal, saldo zero comprovat, fence, emissor PAY i transport independent. La mateixa snapshot es pot usar per calcular el digest per l'aprovador (no autoritza l'operació). Canvis de dades/edició o destinatari exigeixen revisió. No s'ha enviat correu. El transport i l'emissor PAY unpaid encara no són compostos en el runtime. PHP regressió de destinataris, dates i digest versionada però NV; Node 85 PASS. NO GO.

#### Invitació PAY unpaid amb IDPAG de destí

- Connectat el comandament terminal unpaid al nou endpoint privat UC071 `/api/course-changes/transitional-unpaid-invitation.php`, autenticació interna HMAC existent, rol de canvi, actor/operació/hash de sol·licitud, DEV exclusiu i mateix gate OFF. No es retorna a la UI, no hi ha creació de checkout, rotació, canvi de titular ni moviment de diners.
- Revalida el registre original RSA sota el lock de publicador (mateixa clau pública a SIF_DEV_COURSE_CHANGE_PREPARATION_PUBLIC_KEY, no configurada), propietari del lock de comandament WEB, journal acadèmic/Moodle complet, nou IDPAG, DNI, preus, baseline de ledger/WEB zero, absència d'història de pagament/factura/reserva/esdeveniment SIF, bloqueig PAY d'origen i ordres Redsys sense conciliar. Reutilitza el generador canònic OTP/legacy i el cache privat xifrat estable; receptor hash coincideix amb WEB i contacte PAY. Només entrega URL canònica de PAY DEV a la funció de correu. Diferències o conflicte de lock => REVIEW, sense tornar a generar diners. Cases amb antecedents o lock extern incompatible poden continuar en REVIEW i exigeixen validació d'integració.
- El propietari paid conserva l'esquema propi; no s'ha generalitzat el motor. Proves de signatura, identitat, import, event/record i tractament unpaid versionades, PHP NV. Encara pendent QA de compatibilitat de locks del fence independent, transport real, credencials DEV i recorregut complet. Node 85 PASS. No s'ha emès cap URL o enviat correu. NO GO.

#### Recuperació del terminal unpaid després d'acceptació de tots els avisos

- El terminal comprova primer el journal d'avisos bloquejat, el scope del mateix intent i aprovació, els rebuts complets i decisió original send/skip. Si la caiguda és posterior a l'acceptació completa, el CAS de COMPLETE es pot fer sense tornar a resoldre la invitació, llegir destinataris o modificar Moodle. Admet PAGAMENT/factura/data i estat 1 posteriors només en el destí i només per tancar el comprovant ja complet; identitat, tarifes i origen C sense pagament, Moodle ACK i exclusió d'anul·lació segueixen exigits. Aprovació independent vigent i fence continuen obligatoris. Un lot parcial/IN_FLIGHT torna al camí estricte, no s'afirma acceptació ni es reenvia automàticament.
- Regressions de decisió skip, batch incomplet i incompatibilitat de tutor/estat versionades, PHP NV. Node 85 PASS. No enviaments ni operacions reals. NO GO.

#### Transport real SMTP Secretaria per avisos unpaid (DEV)

- Adapter propietari `IntranetCourseChangeSmtp` connectat al comandament en lloc de closures unpaidTransport i unpaidLookupReceipt. Reutilitza el perfil històric WEB.params autentificacioSecretaria, transport TLS Prisma/Comvive, PHPMailer privat existent i signatura original del secretari autenticat; plantilla original UC071. Comprova l'acceptació de send() real. Només DEV, bústia QA explícita SIF_DEV_SMTP_TEST_RECIPIENT diferent dels destinataris naturals i còpies operatives; mostra el destinatari previst dins el cos de prova, mai adreça SMTP real a alumne/tutor. Es prevalida la ruta abans de claim. No es configura el transport ni s'envia res des d'aquesta PR.
- Directori privat preprovisionat 0700 intranet/private/course-change-smtp, lock estable per clau i receipt no-PII de hash, claim durable abans de SMTP i acceptació durable després del retorn positiu. Enviament incert manté IN_FLIGHT i no es repeteix. Si el rebut ja existeix es retorna la prova i no es torna a enviar. Caps de recepció mai autoritzen traspàs. Els casos sense avisos o amb lot complet no necessiten obrir SMTP. Regressions envelope DEV versionades, PHP/SMTP i filesystem real NV. PAY/SIF de pagades segueix pendent de composició física del worker; no s'han activat flags. Node 85 PASS. NO GO.


### Continuació: composició real candidate de correus pagats i connexió WEB unpaid

- La ruta SIF UC071 usa ara `TransitionalCourseChangePaidNoticeRuntime` amb els fitxers originals d'INTRANET, no una closure de lliurament de missatges externa. `sif/scripts/build-course-change-notice-release.cjs <directori-nou-local-fora-repositori>` construeix exactament 16 fitxers canònics amb SHA-256, modes 0700/0600. No s'instal·la al hosting. Runtime llegeix només `sif/private/course-change-notice-release`, sense symlinks, verifica hashes i orígens de les classes abans d'usar Template.php original; cal reconstruir i revisar el manifest quan canviïn fonts canòniques. Connecta el lector WEB autoritzat, emissor PAY propietari i el servei existent NotificationPhpMailerTransport amb el perfil original Secretaria de WEB.params. Sense sessió INTRA en SIF, signatura de l'oficina Secretaria amb el nom del perfil SMTP; els avisos unpaid mantenen la signatura del secretari original. Cap correu natural ni còpia operativa enviada en DEV; tot a la bústia QA autoritzada. Directoris privats de rebuts no provisionats. El callback channelProof real encara és obligatori.
- El worker comprova que la connexió WEB del transport és independent i pertany al mateix MySQL que el diari propietari, amb el lock de comandament original encara actiu abans de llegir, resoldre PAY, enviar i conciliar. Reutilitza el rebut SMTP durable, no envia de nou un IN_FLIGHT incert ni declara recepció humana a partir de l'acceptació SMTP.
- Amb lot complet ja acceptat, el driver pagat va directament al terminal propietari sense regenerar el context econòmic/PAY després de pagaments posteriors. El terminal comprova l'elecció original send/skip i estat acadèmic abans del checkpoint SIF i del CAS WEB. Els lots parcials o incerts no prenen aquesta drecera.
- Unpaid: `IntranetCourseChangeUnpaidNoticeRuntime` obre un PDO explícit web_dev, no persistent i estricte amb el mateix perfil original LegacyConnexioWeb (host DNS/IPv4 i port opcional; configuracions socket/persistent no admeses sense adapter revisat), comprova server_uuid i presència del lock de comandament, també durant la lectura d'aprovació terminal. No cal una closure `openUnpaidNoticeWeb`. Es manté el fence real obligatori i el servei PAY/SIF de l'invitació original. No es modifica el connector legacy compartit.
- Proves executades: Node syntax modal i builder PASS, 85 particions d'estimació Node PASS, assemblatge local verificat de 16 fitxers canònics PASS. Tests PHP no-DB de release, terminal/replay i DSN candidats NO EXECUTATS (PHP absent). No hi ha prova real d'enviament SMTP, MySQL, PAY, Moodle, navegador ni execució monetària. NO GO. Factura prèvia/fraccions complexes/fees/fiscalitat encara requereixen contracte propietari, reserves FAC044 sense consum atòmic públic; no s'han modificat V5, motor compartit ni Consulta alumne general.

### Continuació: terminal sense dependència de canals innecessària

- La ruta SIF accepta l'absència del fitxer privat de channelProof exclusivament per poder arribar a la classificació de la represa. El driver, sota lock original i aprovacions vigents, permet terminal quan l'event SIF és COMPLETED o quan COMMUNICATION_PENDING té un lot complet de rebuts; sempre revalida el terminal al propietari. NEW, RECOVER i NOTICE amb avisos pendents sense channelProof queden AWAITING_EVIDENCE abans del marcador NEW i de qualsevol efecte. Cap callback que simuli una prova de canal, cap nova autorització econòmica. Si manca també una aprovació signada, queda REVIEW. 16 combinacions noves de política en test PHP no-DB (no executat), 85 particions Node PASS. NO GO.


### Continuació: fraccionament original amb historial real

- Contrast amb `original/web/realitzaPagamentAutomatic.php` (línies 304–309) i `original/intranet/Intranet.php::realitzarCanviCurs_modalCanviCurs`: FRACCIO és un text històric de modalitat/anotacions de cobrament (inclou import i data), no un import a repartir ni una prova de cobertura fiscal. El flag FRACCIONAT=1 pot persistir després del pagament complet. Rebutjar qualsevol FRACCIO no buit bloquejava aquests casos.
- El productor WEB `IntranetPaidCourseChangePreparation` i el propietari SIF `TransitionalCourseChangeAcademicClosure` accepten el text històric original d'un FRACCIONAT=1 únicament amb `source_fraction_sha256` calculat sobre les dades WEB originals i signat dins de **les dues aprovacions existents** (preparació i pla SIF). El mateix hash forma part del diari original i es revalida a staging i quan el propietari SIF bloqueja la matrícula. No és consentiment nou del pagador.
- El text queda a l'origen, no es copia com un cobrament al destí ni s'usa per inferir titularitat, assignació o factura. El destí manté FRACCIO=0 i FRACCIONAT derivat del pagat efectivament traspassat després de l'ACK. Les fraccions ja completades i parcials poden seguir el circuit **si la resta de proves independents i el contracte sense àmbit de factura ho permeten**. No s'eliminen guards fiscals, de lot, de reserva ni de canals.
- Noves proves candidates de paritat WEB/SIF, hash manipulat/absent, canvi d'historial, flag de fraccionament complet, document malformat i vincle al journal. PHP CLI no disponible; 85 particions Node PASS. No s'ha accionat cap BD ni emès cap factura. La pre-facturació, les despeses amb línia fiscal pròpia i el canvi d'àmbit de factura no s'han activat. `CourseChangeCommandService::completeFiscal` rebutja explícitament l'event transitori; `TransitionalEnrollmentFundTransferGuard::transferBatchInTransaction` rebutja scopes de factura i només té verificador de batch scoped, no writer. V5 MAIN encara no té consum atòmic de la reserva de canvi massiu: `transitionInternal` impedeix disposicions competidores de CHANGE_PENDING i retain/split tenen semàntica de conservació, no traspàs. NO GO.


### Continuació: prevalidació abans de l'intent irreversible UC071

- El driver rellegeix l'aprovació original i invoca la mateixa validació pura de partició, identitats d'edició, evidència fiscal independent i digest que el propietari de l'event usarà al registrar-lo. No assigna un UUID_EVENT ni escriu res. Contrasta també els cèntims exactes del destí i de la reserva amb la previsualització confirmada abans del CAS `sif_attempted_at`.
- Això evita marcar consumit l'intent NEW quan el pla firmat és determinísticament incoherent. Errors de locks, titularitat real, documents, canals o commits incerts continuen subjectes al propietari i la recuperació original, sense reset del marcador. No amplia el subset fiscal ni modifica FAC044/#2182.
- Proves candidates de paritat amb l'event registrat i rebuig de pla incorrecte, factura amb efecte, import, lot, edició, actor, UUID i digest no vàlid. 85 particions Node PASS i sintaxi JS PASS; PHP no-DB/BD/QA NV (sense PHP CLI). NO GO.


### Continuació: obtenció de l'empremta dels avisos abans del tancament

- El lector canònic WEB exigia origen C i matrícula destí ja creada fins i tot per obtenir el hash que havia de signar-se abans de l'execució. `IntranetCourseChangeNoticeData::originalDigest` calcula ara, dins una transacció de lectura DEV del responsable independent, l'empremta de les dades reals d'origen i l'edició destí de la petició persistent (sense assignar IDPAG, event, contactes nous ni generar enviaments). Rellegida i recomposició exacta del hash de la petició persistent.
- Mateixa funció comuna de fets reals per a l'aprovació i l'enviament; l'enviament encara exigeix origen C, destí real i coincidència de dades personals i IDPAG. L'aprovació no s'infereix ni se signa des del lector. El driver pagat comprova el hash signat abans del CAS NEW, i el propietari el revalida després dels locks WEB i registre però abans de la transferència. Sense release privada íntegra o dades coherents no hi ha efecte nou; no es relaxa la recuperació original.
- Manifest de release regenerat únicament pel hash del lector modificat; Template.php i la resta de plantilles i fitxers originals intactes. Nova prova candidata amb PDO de fixtures (sense BD ni SMTP): digest previ sense destí igual al de l'enviament després de tancament, no enviar abans del tancament, canvis de correu o petició i transacció absent rebutjats. Acoblat el lector existent als transports pagat i unpaid; cap enviament natural DEV ni credencials noves. 16 fitxers canònics staged localment PASS, 85 particions Node PASS, sintaxi JS PASS. PHP/BD/SMTP real NV. NO GO.

### Addenda: contractes propietaris expressament autoritzats

| Cas | Contracte candidat | Límit efectiu |
| --- | --- | --- |
| Factura prèvia, mateix import o destí superior, cobrament confirmat parcial/total | UC071, aprovació original i manifest de lots, dos documents emesos existents, writer #1986, segell i PREPARE en la mateixa transacció | No crea ni rectifica documents; requereix àmbit fiscal independent; QA PHP/MySQL pendent |
| Factura prèvia, destí inferior amb excedent/reserva o import superior a línia de destí | REVIEW abans de l'escriptura | Encara necessita decisió propietària fiscal i reserva conjunta |
| CUR-010 directe, reserva tota o parcial, destí staged i import seleccionat no superior al preu | API privada FAC044: exactitud de reserva, lots i roots, CAS atòmic, writer #1986, PREPARE, historial amb actor i digest, sense devolució fictícia | Sense entrada pública CUR-010 ni tancament acadèmic/ACK de massiu connectat; requereix aprovació signada, titularitat, revocació WITHDRAWAL i prova dels canals |
| CUR-010 amb reserva aliena, selecció superior, autorització existent o versió antiga | REVIEW i cap efecte; no reutilitza cas aliè | No implica que tots els productors CUR-010 estiguin implementats |
| Error dins el moviment de reserva | Savepoint únic cobreix consum, moviment, PREPARE i actualització de cas; comprovació residual per lot | Proves transaccionals de fallada i recuperació real pendents |
| Despeses de gestió / rectificació nova / retenció addicional | REVIEW | No s'ha definit cap política fiscal nova |

Prova local: `node intranet/tests/course-change-v9-partition.cjs` PASS 85.
`sif/tests/course-change-owner-contracts-no-db.php` prepara proves
de selecció parcial/total, reserva aliena, postcondició, àmbit signat i
rebuig d'excedent; PHP CLI no disponible en aquesta sessió, no executat.
Sense desplegament, migracions, flags ni consulta Actions.

### Revalidació del contracte d'execució i recuperació

Defecte reproduït per lectura de codi: l'evidència comercial protegia el preu
vigent de l'origen (correcte fora del canvi) mentre el guard de dèbit exigia
import alliberat; en inscripcions pagades fins al preu això bloquejava també
el canvi autoritzat. A més, la reserva ordinària excedent cridava
`reserveDirect` amb snapshot **sense destí**, incompatible amb l'evidència de
titularitat vinculada al canvi. Correcció: excepció única del reemplaçament
de l'obligació dins de l'esdeveniment UC071 original, exactament delimitada
per l'autorització, destí staged a zero, preu protegit verificat i fences;
el receptor FAC044 usa el snapshot típic de canvi amb el mateix destí i
context. Cap disponibilitat general, ni alteració de l'obligació WEB.

El contracte privat `recoverMassCancellationProjection` verifica l'ACL,
versió original, aprovació independent, event FAC044, manifest de fills i
CONSUMES, PREPARE i reserva residual abans de delegar al projector d'imports
absoluts compartit. Si ja hi ha ACK, no executa un segon moviment. Una
absència o ambigüitat exigeix REVIEW, no un NEW. Continua pendent la
composició amb la confirmació real CUR-010, alta acadèmica, Moodle i avisos
en el flux massiu; requereix prova real de tots els canals.

La prova sense DB afegeix sis condicions de protecció del reemplaçament
(vigent, sense evidència, context absent, decisió falsa, destí pagat, retenció
d'anul·lació). PHP CLI no disponible: no executada. Node PASS 85.


### 20/12/2026 — Composició de l'àmbit de factura preexistent amb la reserva de devolució

Defecte: el transport UC071 d'un lot amb factura d'origen/destí prèviament emeses rebutjava qualsevol partició amb reserva, tot i tenir un pla fiscal original signat i un receptor FAC044 pre-dèbit. S'afegeix la composició estricta (DEC-INTRA-CANVI-OWNER-CONTRACTS-20261219), sense variar la fiscalitat ni el motor genèric: import transferit <= preu de destí, pla fiscal resolt NONE, manifest canònic de lots transferits amb residual complet, verificació de l'atribució real dels cèntims reservats a la mateixa factura d'origen, també si són lots diferents. La reserva és FAC044 de l'event original, ACL i versió 1, exacta, sense alienes. Savepoint exterior conjunt i postcondició abans del PREPARE/ACK. Recuperació reusa el segell i la projecció existents, mai reserva o dèbit duplicats.

| Cas | Política candidata |
|---|---|
| Factura existent i retorn total del diferencial | Executable només amb dues aprovacions originals, verificació real de documents/abast i reserva exacta |
| Factura existent i decisió pendent sobre el diferencial | Mateix contracte; FAC044 conserva DECISION_REQUIRED |
| Retorn i transferència comparteixen lot | Partició exacta de remaining_cents i arrel original |
| Retorn i transferència usen lots diferents | Lot reservat també ha de pertànyer a la factura d'origen i a l'evidència original |
| Retenció total/parcial que excedeix la factura de destí | REVIEW; no es crea saldo ni s'imputa una factura nova |
| Abast diferent, reserva aliena o posterior, import canviat o fiscalitat no resolta | REVIEW, rollback del savepoint, cap efecte nou |

Evidència: 85 particions Node PASS. Afegides 16 assercions candidates de política/no-DB a `sif/tests/course-change-owner-contracts-no-db.php`; PHP CLI i BD no disponibles, **NV**. Cap migració executada, desplegament o flag activat. No s'ha implementat la nova rectificació/emissió, despeses fiscals ni l'executor massiu complet; continua DRAFT / NO GO.


### 20/12/2026 — Resultat final al modal propi del canvi (AL-011)

Defecte: després de la confirmació terminal, la UI tornava a dibuixar la inscripció d'origen amb l'estat i imports del primer GET (abans del canvi). La projecció del comandament, només amb terminal verificat, llegeix amb una única consulta els registres WEB actuals dels dos IDPAG i el mateix alumne; no deriva diners de l'esborrany ni infereix una devolució. Mostra inscripció/curs de destí, estat dels dos registres, A pagar, pagat, pendent, excés vinculat si existeix i import actual vinculat a l'origen (estat de devolució a Gestió de devolucions). Permet recarregar Consulta alumne amb el callback existent. No modifica la seva interfície general. El resultat no queda congelat quan hi ha un cobrament o retorn posterior; conserva el terminal històric. Amb projecció no verificable, no inventa imports.

Validació: `node --check` JS i test DOM PASS sintaxi; 85 particions Node PASS. Assercions PHP de projecció i DOM afegides. Execució DOM intentada amb Playwright però el wrapper Chromium no té binari instal·lat; PHP CLI NV; WEB/SIF real NV. No desplegament, migracions o flags.


### 20/12/2026 — Progressió efectiva de la confirmació i compatibilitat de cobrament PAY

- Driver UC071: quan l'executor retorna un checkpoint real i ja comès, continua automàticament amb connexions noves, clau i actor originals, mateixa aprovació sota lease, màxim set passos i interrupció entre passos a partir de tres segons per preservar el temps de resposta. Es permet únicament progrés monòton del mateix event (PREPARE, ACK, acadèmic, WEB, Moodle, comunicacions). Cap repetició automàtica d'una excepció, resposta incerta, fase igual o desconeguda; un clic a Reprèn recupera el diari original.
- Defecte operacional de cobrament de la diferència: a main, `RedsysCourseSifBalanceGuard::reconcile` i `RedsysCourseSettlementHandler::confirmedForEnrollment` rebutgen tots els INTERNAL_TRANSFER. `CourseReceiptCoveragePlanner` i `CourseBeforePaymentCollectionGuard` només compten assignacions de CHARGE/COMPENSATION directes, no l'import traspassat amb abast. Per tant, emetre un enllaç no prova que es pugui cobrar el pendent.
- Lector propietari `TransitionalCourseChangeCollectionEvidence` candidat: exclusiu DEV amb gate existent, mutex PAY/CURS, event UC071 amb ACK econòmic i acadèmic, manifest i segell revalidats pel guard #1986, PREPARE/ACK causal exacte, IDPAG de destí i set de moviments íntegre, cap reversió/traspàs sortint/compensació, només import original traspassat amb factura concreta. Retorna **import ja pagat a la matrícula**, mai saldo disponible, CHARGE fictici o disponibilitat de fons. També permet verificació de l'event després de comunicacions sense exigir que el signant renovi una aprovació expirada per cobrar una fracció més tard. No reutilitza el preu del modal. El lector només admet abast fiscal explícit, no facturació inferida per transferències sense abast.
- **No connectat encara als controls PAY**: s'ha demanat confirmació sobre l'ampliació mínima transversal a aquests consumidors, atesa la restricció de treball exclusiu dins propietaris del canvi. Cap canvi al motor de diners, cap relaxació de regles de cobrament existents. No es declara que el pendent sigui cobrable. La fiscalitat de nova emissió/rectificació segueix PENDENT VALIDACIÓ FISCAL.

Evidència: 85 particions Node PASS. Tests de progressió i lector de cobrament candidats afegits; PHP CLI i DB NV. No desplegament, migracions, flags ni merge.


### 20/12/2026 — Ajust manual justificat en matrícula sense cap cobrament

Incoherència V9: la previsualització accepta l'ajust d'A pagar dins la tarifa ordinària amb motiu, però l'executor sense pagament exigia adjustment=0 i comparava el preu revisat amb la tarifa automàtica. Ara el propietari de l'executor torna a llegir la sol·licitud original sota lock en cada fase; valida hash, actor, IDPAG, mateix destí i motiu, recalcula la partició V9 amb la tarifa real, exigeix coincidència de tots els imports i zero cobraments, zero despeses i preu positiu. Envia tarifa original i preu proposat amb motiu a la previsualització SIF existent; exigeix prova MANUAL i motiu/importe originals, cap factura ni efecte econòmic previ. El snapshot incorpora l'input_hash i preu ajustat quan és manual; automàtics mantenen exactament l'empremta prèvia. Alta WEB amb el preu revisat; guarda l'origen, IDPAG i contracte de correus/PAY existents. No es substitueix ni omet l'unpaidGuard independent.

Casos candidats: ajust a la baixa / a l'alça dins tarifa estàndard / automàtic, rebuig de tarifa canviada, hash/partició modificats, despeses o prova SIF manual absent. Node 85 PASS, assercions PHP afegides però no executades (PHP CLI NV), prova MySQL/HTTP/PAY final NV. No altera motor compartit ni política fiscal. El camí amb despeses de gestió i nova factura encara PENDENT VALIDACIÓ FISCAL.

### 20/12/2026 — Cobertura de factura emesa limitada als diners rebuts

V9 distingeix la factura prèvia pel total del curs de la factura emesa en cobrar una fracció. El propietari del canvi signat manté FULL_OBLIGATION per defecte. El mode explícit RECEIVED_ONLY, inclòs en les dues aprovacions independents, només és admissible per una transferència positiva inferior al preu del destí, sense excedent/reserva; el preu comercial no canvia. Abans d'escriure, la verificació propietària comprova les dues factures F1/A emeses, EMESA_ABANS_COBRAMENT=0, destí no rectificat i línia neta del destí exactament igual a diners traspassats. Cap factura nova, rectificació o document d'ajust es genera. Els diners no es compten una segona vegada com a pagament. Si cal una altra resolució fiscal, REVIEW. La connexió al càlcul PAY i la cobertura de futures fraccions encara no són operatives; no s'ha modificat el circuit compartit. PENDENT VALIDACIÓ FISCAL per nova emissió/rectificació/despeses.

Assercions candidates de mode per defecte, mode explícit, incoherència, mode nul, total complet, reserva i prova absent. Node 85 PASS, sintaxi JS PASS; PHP CLI i QA real NV. Sense desplegament, migracions, flags ni merge.

### 20/12/2026 — Connectors PAY/Redsys i projecció WEB (DEC-INTRA-CANVI-PAY-20261220)

Aprovació expressa de Meriem. No existeix saldo disponible: 80 € traspassats verificats + 20 € nou rebut confirmat = 100 € pagats al destí, sense un altre CHARGE dels 80 ni alterar l'IDPAG/titularitat del rebut original. El lector UC071 ja preparat és consumit pels guards UC014, UC004, planner de cobrament, settlement signat, repositori de cobertura UC023 dins de la transacció fiscal i sincronització WEB. Només amb gate DEV preexistent i prova exacta, un rebut original no pot comptar també com a assignació directa a la factura destí. Destí amb compensació/reversió, sense prova/ACK/segell o UC130 no passa. Els casos no UC071 mantenen el circuit anterior. Si es desactiva el gate després d'una ordre, el projector DEV detecta UC071 i rebutja sobreescriure el PAGAMENT només amb el rebut nou. No es modifica el motor compartit ni FAC044.

| Cas | Resultat de la candidata | Prova |
| --- | --- | --- |
| F1 prèvia 100 €, traspàs 80 €, cobrament 20 € | 20 a F1 existent, 100 pagats al destí | Fixture PHP NV |
| F1 prèvia 100 €, traspàs 80 €, fraccions 10+10 | mateixa F1, 90 i després 100 pagats | Fixture PHP NV |
| F1 de cobrament 80 €, traspàs 80 €, cobrament 20 € | només 20 de nova cobertura via política UC023 existent | Fixture PHP NV |
| F1 de cobrament 80 €, 10+10 posteriors | F1 separades de 10, cobertura total 100 | Fixture PHP NV |
| Import demanat superior a 20 €, preu total ja pagat, rebut original duplicat, segell/ACK invàlid, factura distinta | REVIEW, cap nou cobrament autoritzat | Fixtures PHP NV |
| Traspàs no scoped, massiu CUR-010, fiscalitat no resolta, despeses | REVIEW/pendent operatiu | No es dona per acabat |
| Ruta habitual sense UC071 | mateix càlcul i propietaris | Regresió PHP NC; no operativa verificada |

Per emetre nova F1, el repositori UC023 verifica totes les factures prèvies: només el document F1/A de cobrament exactament igual al traspàs i emès/segellat es pot reconèixer en lectura quan no tingui claim; no crea cap assignació ni claim retroactiu. La resta de claims i relacions han d'estar conciliats. El planner ho comprova abans del banc i l'emissor torna a verificar dins el mateix tx. La decisió no resol rectificatives/emissió prèvia del canvi ni despeses; PENDENT VALIDACIÓ FISCAL. Node 85 PASS, sintaxi JS PASS. PHP CLI absent; fixtures PHP i integració MySQL/Redsys/HTTP NV. No desplegament, migracions, flags ni merge. DRAFT / NO GO.

### Reconciliació amb main avançat durant la sessió — 23f7541f

MAIN incorpora #2206 i les decisions d'identitat acadèmica/Consulta alumne. Es preserven íntegrament les aportacions noves en els sis fitxers coincidents, mitjançant reconciliació de contingut amb tres versions, sense merge ni force-push. Úniques diferències de codi respecte a MAIN en aquests fitxers: clients i acció privada UC071 (inclosa en el router juntament amb totes les noves accions d'identitat), delegació al lector propi, callback del modal dedicat i IDPAG de cobertura UC071. Inventari: noves files i AL-020 de MAIN intactes, addenda pròpia #2205. Node sintaxi de JS general reconciliat PASS; PHP i integració UI/HTTP NV. Cap modificació de les funcions generals d'identitat/Consulta alumne de #2206.

### 20/12/2026 — Delimitació funcional: anul·lacions, despeses i fiscalitat V9

Aclariment de Meriem: l'anul·lació massiva de cursos correspon a Estat de cursos (CUR-010), no a Consulta alumne / UC071. La cancel·lació del curs, l'execució massiva, l'alta de reserves i els avisos d'anul·lació no són requisits de finalització del canvi ordinari. Si després Secretaria decideix canviar una matrícula ja anul·lada, és un handoff explícit des de l'expedient X i la seva pròpia reserva FAC044, mantenint titularitat i traçabilitat; no és un saldo disponible ni una segona anul·lació. Cap implementació nova de CUR-010 dins aquesta PR.

Despeses de gestió: la tarifa original es determina per les hores del curs d'origen i la fila vigent de `params` (`PARAM='despeses-gestio'`, `TIPUS=hores`, `DATAI/DATAF`); `IntranetTransitionalCourseChangePricing` ja ho respecta. V9 i `IntranetCourseChangePreview::amounts` separen preu, despesa i diferència i admeten ajust manual. Cal mantenir la tarifa actualitzable i l'import aplicat històric, separat del preu i vinculat al canvi. Exemple: preu 10000, despesa 1500, pagat 8000, pendent 3500 cèntims. No modificar retrospectivament despeses anteriors. No activar el cas traient simplement el guard fee=0: `IntranetCourseChangeCommand`, `IntranetEqualPriceCourseChange`, `TransitionalCourseChangeFunds` i la preparació/tancament actuals encara no admeten l'efecte complet amb fee. WEB A_PAGAR històric agrega l'import; aquesta projecció sola no acredita una despesa ni el seu tractament fiscal. Cal persistir la composició i reutilitzar els propietaris de factures i cobertura sense convertir el recàrrec en un altre cobrament o saldo. Pendent concretar si «incrementar» significa només actualitzar tarifa/ajust manual o també acumular despeses de canvis successius.

| Cas V9 | Efecte previst | Estat candidat |
| --- | --- | --- |
| Sense factura ni cobrament | Cap document nou pel canvi; facturar el cobrament futur quan pertoqui | Subset sense despesa implementat, QA NV |
| Mateix import i concepte vàlid | Conservar document | Àmbit verificat, QA NV |
| Factura prèvia 10000, destí 12000 | Rectificar -10000 i emetre document per 12000 | Nova emissió/rectificació no connectada |
| Cobertura de cobrament 6000, nou import 12000 | Rectificar la cobertura afectada; nova cobertura de diners aplicats, facturar pendent conforme es cobri | Reutilització de documents ja emesos i cobrament posterior candidat; nova rectificació no connectada |
| Document històric amb curs/edició afectats | Rectificar i reemetre si el concepte anterior ja no és vàlid | No connectat |
| Total igual però composició de preu/despesa/descompte diferent | Verificar documents i conceptes, no assumir que coincideixen pel total | REVIEW |

Aquestes són les regles del prototip V9, no una política fiscal nova. No canviar el criteri fiscal vigent de les despeses sense contracte autoritzat del propietari; l'antic constructor de factura amb una sola línia no acredita una línia separada. No modificar internament el motor de diners, FAC044/V5, ni Consulta alumne general. Aquest annex és només aclariment d'abast i diagnòstic, no acredita implementació de les despeses ni de nova emissió. DRAFT / NO GO, sense flags, desplegament, migracions o merge.

### 20/12/2026 — DEC-INTRA-CANVI-DESPESES-20261220, acumulació de despeses

Meriem resol la pregunta anterior: acumular despeses en successius canvis de la mateixa matrícula; no es canvia la tarifa global. CUR-010 anul·lació massiva fora de l'abast del canvi ordinari, confirmat.

- Nou lector privat WEB UC071 de cadena completada (intra_course_change_2007 + request): enllaç exacte de matricula d'origen/destí, DNI, IDPAG, estat C, edició, total, hash original, identitat operador, cicles i límit. Cada fee_prior ha de correspondre al total anterior; fee_increment s'afegeix una sola vegada. No recuperar per DNI ni tarifa vigent; observació antiga DESPESES GESTIÓ sense import exacte provoca REVIEW.
- La previsualització descompon preu d'origen i recàrrec acumulat per aplicar correctament la promoció; AJUST només increment nou. Preu de destí + despesa històrica + increment - diners realment pagats. El draft conserva el total fee (mateix contracte) i la versió de revisió incorpora digest de la cadena. Rellegeix la història sota transacció abans de gravar fee_prior/fee_increment al JSON original reviewed_amounts. Sense migració; contracte zero fee intacte. La previsualització del correu distingeix aportació anterior de la nova, sense modificar Template.php.
- Exemples: 10000 + 1500 + 1000 - 11500 = 1000 pendent; increment zero = 0 pendent; 8000 + 1500 + 1000 - 11500 = 1000 excés per tramitar. No saldo disponible, no nova disposició de fons ni doble cobrament.
- 85 particions Node originals + 108 successives PASS, sintaxi JS modal/fixture PASS. Afegida prova PHP no-DB de cadena/hash/IDPAG, ambigüitat, preus, cicles, recàrrec zero i ajust; fixture correu i DOM actualitzats. PHP CLI absent, Chromium wrapper sense binari; PHP/DOM/MySQL/PAY real NV. L'executor pagat/unpaid encara rebutja fee>0; no es declara cobrable ni executat. Nova emissió, rectificació i assignació fiscal de línia diferenciada PENDENT VALIDACIÓ FISCAL. Sense migracions, merge, desplegament o flags.
- MAIN ha avançat a e8737210 (FAC044). Només es reconcilien registre de decisions i inventari, preservant files i addenda de MAIN; cap modificació al codi FAC044. DRAFT / NO GO.

### 20/12/2026 — Contrast d'acords #2007/#2177 i motiu d'ajust comercial

Recuperats els documents històrics [07-pantalles-intranet](../../documentacio-pendent-validacio/03-canvis-pendents/07-pantalles-intranet.md#L165-L177), [10-procediments](../../documentacio-pendent-validacio/03-canvis-pendents/10-procediments-intranet-ecommerce.md#L398-L405) i [UC073](../../documentacio-pendent-validacio/07-uml-integrat/uc-073-documentar-ajust-descompte-despesa.md#L38-L55). La representació V9 desglossa les despeses; no s'aprova implícitament una nova classificació fiscal. La rectificació de l'acord #2177 el 15/12 manté el circuit manual controlat transitori i no exigeix automatització definitiva (#1988).

Defecte: el modal i `IntranetCourseChangePreview::amounts` exigien motiu només per ajustar el preu, no les despeses noves. Ara la justificació existent és necessària si canvia qualsevol dels dos components, inclosa una dispensa de la despesa prevista; queda vinculada al hash del draft original. No es canvien despeses històriques ni s'afegeix consentiment. El resum distingeix ajust i import anterior/nou. La simulació sense factura no es presenta com a revisió de conceptes per tenir el mateix import amb despeses. La factura parcial no pressuposa un repartiment fiscal dels recàrrecs.

Node: 85 particions, 108 acumulacions, 7 ajustos i 3 casos de previsualització fiscal PASS; sintaxi JS PASS. PHP/no-DB i DOM ampliats però NV per runtime absent; cap prova BD/PAY/Moodle/SMTP. No s'ha resolt el writer fiscal de línia diferenciada ni l'execució monetària amb despeses. DRAFT / NO GO; no merge, flags o desplegament.

### 20/12/2026 — Connexió comprovant la resolució fiscal manual i paquet de notificacions

- Defecte: la destinació s'havia de preparar després de resoldre el document fiscal, però cal identificar-la per emetre'l. Candidat: separar pla de preparació signat de comprovació final. Amb `MANUAL_REPLACEMENT` i fiscal pendent es pot preparar la destinació; no es mouen diners. El modal distingeix aquest estat i conserva la recuperació pendent d'evidència.
- Per a una F1/A original, R completa negativa i F1/A diferenciada de destí, UC071 valida la classificació UC074 i confirmació UC005 reals, relacions documentals, import, titular, ordre i empremta canònica, absència d'assignació duplicada i prova de l'operació. Comprovació en transacció SIF abans de marcar l'intent i dins del writer NEW. En recuperar s'exigeix la mateixa decisió registrada; no es repeteix emissió ni rectificació. No és emissió automàtica ni una nova decisió fiscal. Els àmbits històrics múltiples, les despeses amb línia separada i la cobertura de tots els casos encara no estan tancats.
- Defecte operatiu independent: el manifest privat de correu tenia dues empremtes desactualitzades i no incloïa el lector de despeses acumulades. Corregits manifest, verificació en runtime i constructor (17 fitxers). Construcció local del paquet i particions Node verificades; proves PHP/no-DB i DOM ampliades, no executades (runtime PHP/binari Chromium absent). Sense prova real WEB/SIF, PAY, Moodle o SMTP. DRAFT / NO GO; no merge, flags o desplegament.


### Continuació UC071: despeses íntegrament cobertes (candidata DEV)

- La matrícula staged de destí incorpora el total comercial (curs + despeses anteriors + increment nou); les dues components estan vinculades a la preparació i a la decisió signada, amb verificació de l'historial sota lock WEB, i al resultat terminal i els avisos. Recuperar la mateixa operació no torna a carregar despeses.
- Per a la substitució F1/A ja emesa pel circuit fiscal controlat, `manual_fiscal_resolution` vincula també `source_fee_line_id` (null únicament sense despesa anterior) i `destination_fee_line_id`. UC071 verifica explícitament els imports de curs i despeses en línies separades, titular, relacions, evidència UC074/UC005 i manifest monetari sota transacció. No genera ni classifica documents fiscals, no altera el motor de diners ni crea saldo disponible.
- Matriu d'efectes candidats: 100 € pagats → curs 90 € + increment 10 €: traspàs 100 €; segon canvi curs 80 € + 10 € anteriors + 10 € nous: traspàs 100 €; curs 70 € + 20 € acumulats: traspàs 90 € i reserva exclusiva de 10 € en el cas FAC044 original (decisió pendent o devolució total, no retorn bancari confirmat). Si el pagat no cobreix tot el nou total, manca factura prèvia compatible, manca prova signada o hi ha repartiment fiscal ambigu, continua REVIEW sense efecte monetari. Les despeses amb cobrament pendent, factura no emesa, fraccions complexes i altres supòsits fiscals requereixen completar l'adaptació propietària. PENDENT VALIDACIÓ FISCAL.
- Proves candidates actualitzades per a partició, imports, prova de línies, preparació, tancament, correu i projecció final; Node 85 + 108 + 10 PASS; sintaxi JS PASS; build privat 17 fitxers PASS. PHP, DOM real, MySQL, PAY/SMTP/Moodle i integració operativa NV. Gates sense canvis, NO GO, sense desplegament ni migracions.


### 21/12/2026 — Cobrament pendent amb despeses íntegrament cobertes pel traspàs (candidata DEV)

- Extensió tècnica estricta dels acords DEC-INTRA-CANVI-PAY-20261220 i DEC-INTRA-CANVI-DESPESES-20261220, no nova regla d'imputació o IVA. Si existeix F1/A de substitució íntegra emesa abans de cobrament, amb claim UC004 real i una línia de curs vinculada més la línia separada de despeses sense doble atribució a la matrícula, la resolució fiscal independent signada pot acreditar `fee_transfer_cents` igual a les despeses acumulades. Aquesta prova és **obligatòria només quan queda deute**, no es pressuposa una prioritat de cobrament. El pagat a origen ha de cobrir totes les despeses i ser estrictament inferior al total de destí. No inventar factures, claims, rebuts o repartiment fiscal.
- Verificació a UC071 abans del marcador NEW i abans del traspàs: titular, UC074/UC005, document emès, claim, línies, absència de document aliè/rectificació i reserva exacta. La preparació WEB desa preu complet, pagat real i despeses anteriors/noves. En canvis successius amb despeses anteriors, ara només s'admet l'origen íntegrament pagat en aquest àmbit; no es pressuposa la cobertura d'una fracció antiga.
- Reconeixement de la prova immutable UC071 en PAY: preflight d'invitació-ordre, cobertura prèvia, planner compartit checkout/callback i comprovació de la línia a l'assignador CURS. Només s'omet la regla de forma 'un producte positiu + descomptes' quan el propietari UC071 verifica explícitament les dues línies i el pendent és només del curs. L'assignador canònic continua fent el mateix write, amb el mateix IDPAG, UUID de pagament, línia de curs i clau idempotent. Verifica el mapa complet de cobraments directes contra les assignacions reals i contra el deute de destí abans de confirmar el nou rebut (o replay). No es modifiquen motor compartit, V5 ni emissor fiscal.
- Exemples candidats: 80 € pagats, destí 100 € + 15 € despeses, total 115 € → traspàs 80 € (inclou 15 € de despeses acreditades), pendent 35 € de curs, PAY 35 € o 20 + 15 €, cap nou F1. Segon canvi: 100 € pagats, destí 100 € + 20 € acumulats → pendent 20 €, si tots els requisits fiscals i de titularitat es compleixen. Casos íntegrament coberts i FAC044 exacta preservats. Correu/avís de pagament conserva preu, despeses i pendent exactes. Sense consentiment nou.
- REVIEW si les despeses no han estat íntegrament cobertes pel traspàs, no hi ha claim UC004 o factura compatible, hi ha més documents, manca prova signada o cal assignar una fracció directament a una despesa. Inscripcions impagades amb despeses i fraccions fiscals mixtes continuen pendents; no relaxar controls ni fabricar una imputació. PENDENT VALIDACIÓ FISCAL. QA PHP/MySQL/HTTP/PAY real NV. 203 comprovacions de càlcul Node PASS, sintaxi JS PASS i build privat de 17 fitxers PASS. Tests PHP no-DB ampliats però no executats per manca d'intèrpret. NO GO; sense merge, migracions, flags ni desplegament.


### 21/12/2026 · DEC-INTRA-CANVI-COBRAMENT-DESPESES-20261221 — Curs primer, despeses dins el pendent

**ACORDADA expressament per Meriem:** «elsdiners ess mantenen pel curs i despres que es pagui el que queda inclos les despes de gestio». Motiu: no exigir el cobrament previ de totes les despeses per fer el canvi. Abast UC071 comercial transitori DEV i lectura de cobrament PAY; no política d'IVA ni autorització d'emissió fiscal. **SUPERADA PER aquesta decisió** la limitació anterior de cobertura íntegra de despeses amb el traspàs per a operacions noves parcials; els intents V1 ja registrats es recuperen amb la seva evidència original.

- Preu curs + despeses acumulades = obligació total. El traspàs conserva el rebut original, la seva titularitat i IDPAG; primer cobreix comercialment el curs i només l'excés fins al total cobreix despeses. Pendent = total − import traspassat. No moneder, nou cobrament fictici ni doble assignació. Alternatives descartades: carregar despeses primer obligatòriament, repartir proporcionalment, inventar cobrament o esborrar despeses anteriors.
- Candidata: preparació admet qualsevol import positiu acreditat, encara que sigui menor que la despesa; nou efecte parcial exigeix el contracte signat UC071_MANUAL_FISCAL_RESOLUTION_V2 i fee_transfer_cents = max(0, pagat − preu curs). Manté UC074/UC005, F1/A prèvia de destí, claim UC004, dues línies separades, titularitat i segell de transferència. V1 no permet nous efectes parcials; recuperació immutable preservada.
- PAY: cobrament del pendent en la mateixa F1 completa, amb assignació monetària a la factura i un únic lot per rebut, ancorat a la línia vinculada a la matrícula (ancoratge de procedència, no imputació fiscal per línia). Es limita pel total i el deute real, amb prova UC071, import i IDPAG exactes; no s'escriu una segona assignació ni es canvia el writer compartit. Les dues línies de factura continuen separades. PENDENT VALIDACIÓ FISCAL d'aquest contracte de cobertura, especialment cobraments amb components mixtos.
- Canvi successiu amb origen parcial: segell FLOW, ACK monetari/acadèmic/comunicacions i F1 del predecessor; revalida despeses acumulades i rebuts directes exactes sense reobrir la factura ja rectificada, ni suposar que les despeses anteriors havien estat pagades. Repetir no suma res dues vegades.

| Preu destí | Despeses | Pagat | Pendent | Cas |
|---:|---:|---:|---:|---|
| 100 € | 15 € | 80 € | 35 € | 20 € curs + 15 € despesa |
| 100 € | 15 € | 10 € | 105 € | 90 € curs + 15 € despesa |
| 100 € | 15 € | 110 € | 5 € | només despesa restant |
| 95 € | 25 € (15 + 10) | 100 € | 20 € | segon canvi, 5 € de despesa ja coberta |
| 100 € | 15 € | 0 € | 115 € | càlcul correcte; execució sense cobrament amb despeses encara pendent |

**Estats:** DOCUMENTAT; IMPLEMENTAT candidat DEV per substitució amb F1/A i traspàs verificat positiu. Node 203 assercions de previsualització PASS, sintaxi JS PASS, inspecció lèxica PHP PASS (no equival a php -l); noves proves PHP no-DB de V2, continuïtat, rebuts, mails, preparació i fiscalitat no executades (PHP CLI absent). Pendent contracte d'emissió per impagades amb despeses, documents múltiples/fraccions emeses, emissors independents de prova, QA PHP/BD/HTTP/PAY i validació fiscal. No es declara operatiu ni complet; flags sense canvis, sense merge, migracions, desplegament o cobrament.

### Continuació: cobertura comercial del pendent i matrícules impagades sense recàrrec

| Cas comprovat contra el propietari | Candidata |
|---|---|
| Zero pagat, tipus 4, nou recàrrec justificadament reduït a 0, cap fee anterior | Abans rebutjat pel tipus de canvi; ara segueix l'executor unpaid, amb recomputació immutable, PAY original revocat, nou IDPAG i import íntegre pendent. |
| Zero pagat, FRACCIONAT=1 i FRACCIO buit/0, sense antecedent fiscal ni monetari | Admet el pla anterior sense confondre'l amb un pagament; SQL cru verificat, destí amb FRACCIO=0 i FRACCIONAT=0, import tot pendent. No es copia cap fracció. |
| FRACCIO no buit/0, flag desconegut, pagament o document anterior | REVIEW per aquest propietari; no relaxa els guards. |
| 100 curs + 25 despeses, pagat 0/60/112/125/150 € | Pendent de curs 100/40/0/0/0; pendent de despeses 25/25/13/0/0. L'excés manté el tractament existent. |
| Zero pagat amb recàrrec positiu, sense factura | Càlcul i desglossament comercial correctes; no s'afirma emissió automàtica. Execució/fiscalitat encara REVIEW fins al contracte propietari d'emissió. |

Node 85 + 108 + 10 + 91 PASS, sintaxi JS PASS. Proves PHP no-DB noves sense executar (PHP CLI absent), no es verifica durabilitat MySQL ni comunicacions/PAY/Moodle reals. Sense canvi compartit de diners, V5, Consulta alumne general, flags, merge, migració o desplegament. Vegeu DEC-INTRA-CANVI-DESPESES-20261220 i DEC-FRAC-2026-10-11. PENDENT VALIDACIÓ FISCAL / NO GO.


### 21/12/2026 — Revisió post #2214 / #2211: invitació PAY i verificació de devolucions

- Base de revisió MAIN `d5b8783e0063bc7a07a87939953222a7065f6e80`; candidat #2205 `4d84045e0981c45d99d7563162bfff09cd3f7576`. MAIN ha avançat 93 commits des de la base comuna. No substituir ni duplicar els propietaris FAC044 incorporats a MAIN; reconciliació de la branca encara pendent.
- UC071 no interpreta un estat FAC044 desconegut, no autoritzat o una resposta invàlida com a absència de casos. Confirmació i previsualització fallen tancades; el modal indica indisponibilitat, no inventa un expedient. La decisió de Secretaria no és consentiment de pagador ni autorització de retorn.
- Consumidor UC071 de PAY: admet `ci2` del generador canònic actual (DEC-PAY-INVITACIONS-TRANSITORI-2026-12-20-01), CBC històric només amb gates i resolució canòniques i `cp2` vigent exclusivament per comparació exacta de l'enllaç verificat pel propietari. Revalida matrícula i IDPAG, manté cache xifrat i no substitueix ni reemet si hi ha rotació/revocació/identitat diferent. El candidat continua interoperant amb la base antiga fins a reconciliar #2214. No canvia generador, OTP, pagador ni altres circuits PAY. Titular tercer amb recepció separada continua pendent.
- Evidència: Node V9 294 assercions PASS (85+108+10+91), JS `--check` PASS. Proves PHP no-DB de projecció de devolucions, admissió de la confirmació i invitacions CBC/ci2/cp2, IDPAG i rebuig de rotació afegides/ampliades (PHP CLI absent; no executades). Cap BD, PAY, SMTP, Moodle, flag, desplegament ni migració real; NO GO. Fonts d’evidències/fences, cobertura fiscal i reserva pròpia de MAIN encara requereixen connexió propietària.

### 21/12 — Alumne PrisMa amb F1/A prèvia de destí

- Connexió candidata estricta del lector UC071 al preflight UC014: només TIPUS_DESC=1 i VALID_DESC=1, traspàs original acreditat amb ACK, IDPAG i matrícula exactes i un únic claim UC004 de la mateixa F1 completa. S'utilitza l'existent cobrament contra factura emesa, no el camí d'emissió AP. USOC, denegacions, AP ordinari i altres descomptes conserven les seves portes. Relectura de WEB i del mateix claim/traspàs sota FLOW i lock de checkout; el guard UC004 comprova receptor, línies, total i import; el planner i callback no poden emetre F1 nova. No es canvien titularitat, preu ni criteris fiscals, ni es toca el writer compartit.
- Casos amb AP sense aquesta prova (incloses factures parcials antigues o no vinculades) continuen pel circuit propietari preexistent o REVIEW. No es declara paritat general AP ni finalització end-to-end. Proves PHP no-DB de prova absent, matrícula/IDPAG/factura incorrectes, claim doble, excés, quota posterior i total de despeses afegides, no executades (PHP CLI absent). Node V9 294 PASS (càlcul UI); cap operació real.
