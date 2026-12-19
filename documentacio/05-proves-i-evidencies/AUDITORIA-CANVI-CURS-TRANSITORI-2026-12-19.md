# Auditoria del canvi de curs ordinari — 19/12/2026

**Base:** main `7f7132ae807ea659ba55c443f2d231d52eed7918`, arbre `f762f93ca6a490ac0766de6c0327d838155b280a`. El commit d'integració incorpora #2112, #2113, #2179, #2180, #2181 i #2182. Correcció incremental de #2112, no reimplementació. HTML aportat per la responsable: `Canvi-de-curs-v9.html`. Abast CURS individual, mode transitori; decisions DEC-INTRA-CANVI-V9-20261213 i DEC-INTRA-CANVI-CURS-SENSE-CONSENTIMENT-20261218. Encàrrec explícit de Meriem del 19/12: auditar des de main i corregir serveis propietaris, mantenir IDPAG, titularitat i traçabilitat; no modificar motor compartit, V5 ni Consulta alumne general; no merge, activació, desplegament o migració real. No s'adopta una regla comercial/fiscal nova. Alternativa descartada: habilitar confirmació sense proves independents ni fences. **NO GO.**

**Revalidació de main abans de publicar:** `c9ae1d04497a1258f4fb9e93fe99d68795c78946` incorpora #2203 i #2204 (FAC044 V5.3 i petició directa). La comparació de les vuit noves revisions mostra cap solapament amb els fitxers propietaris corregits, tret de l'inventari; es reaplica només la fila AL-011 al nou inventari, preservant la resta. El split `PendingRefundCourseChange::split` no ha canviat. La firma de `PendingRefundCases::reserve` es conserva; les noves regles de reserva/autorització parcial i ACK WEB/retorn directe són responsabilitat FAC044, no modificades per aquesta PR. Es mantenen els controls; QA de compatibilitat de punta a punta pendent.

## Matriu de casos: revisió estàtica del codi real

Imports d'exemple EUR, preu origen 60, sense despeses. Pagat és l'import efectivament atribuït; la projecció WEB només serveix per previsualitzar. Cal conciliar CHARGE, lots, titulars, reserves i factures abans de l'efecte. No hi ha escriptures de prova en entorns reals.

| Origen | Destí | Pagat | Traspàs (KEEP o sense excés) | Pendent | Excés | MAIN: servei privat / modal | Candidata |
|---|---:|---:|---:|---:|---:|---|---|
| Sense pagar | 40 | 0 | 0 | 40 | 0 | Previsualització; executor privat refusava preu diferent | Executor privat calcula i insereix tarifa destí, si gate i SIF |
| Sense pagar | 60 | 0 | 0 | 60 | 0 | Previsualització; executor privat igual preu, sense ruta | Verificacions addicionals |
| Sense pagar | 90 | 0 | 0 | 90 | 0 | Previsualització; executor privat refusava preu diferent | Executor privat calcula i insereix tarifa destí, si gate i SIF |
| Parcial | 40 | 30 | 30 | 10 | 0 | Previsualització i owner pagat privat | Reconciliació de presentació |
| Parcial | 60 | 30 | 30 | 30 | 0 | Previsualització i owner pagat privat | Reconciliació de presentació |
| Parcial | 90 | 30 | 30 | 60 | 0 | Previsualització i owner pagat privat | Reconciliació de presentació |
| Total | 40 | 60 | 60 | 0 | 20 | Previsualització, FAC044 split i owner privat | Distingeix excés i import a origen/destí |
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

Fórmula de presentació: total = preu + despeses; pendent = max(0,total - pagat); excés = max(0,pagat - total); reservat origen = retorn proposat o excés si decisió pendent; traspàs destí = pagat - reservat origen; excés destí = excés - reservat origen. Es preserva pagat = traspàs + reservat. Exemple amb despeses: preu 40 i despeses 15, pagat 60, excés 5. Amb 30 pagats, pendent 25. **Els executors privats admesos només autoritzen despeses zero**; el càlcul no acredita aprovació ni una política fiscal per cobrar despeses. Preus editats manualment només en previsualització amb motiu i topall tarifa ordinària; falta font independent d'autorització d'execució. Prova unitària de presentació: 85 particions (4 imports pagats × 5 tarifes × 2 despeses, ampliat a 4 tractaments quan excés; inclou sobrepagament). Prova PHP addicional compara els resultats amb el split real FAC044 i els tres valors obsolets consent.

## Recorregut i comparació funcional V9

| Funció | Evidència real MAIN | Resultat i correcció |
|---|---|---|
| Obertura del modal/ACL | `intranet/public/js/alumnes-mostrar-alumne.js`, `intranet/public/js/alumnes-canvi-curs.js`, `intranet/app/ajax/alumnes/consulta.php` | Present: render privat del modal, accions POST de lectura amb ACL, context/target/preview, caducitat de versió. No tocar Consulta alumne general. |
| Context d'origen | `IntranetTransitionalCourseChangeReader.php`, `IntranetCourseChangeEconomicEvidence.php`, `IntranetCourseChangeRefunds.php`, `IntranetCourseChangeTerms.php` | Present: matrícula, dates, grup, tutor, certificat, històric, pagament i factures/reserves. Correcció certificat 0 = absent. Casos amb baixa i expedients oberts: només lectura/revisió. |
| Selecció i informació destí | `IntranetTransitionalCourseChangeReader.php`, modal V9 | Present: any, mes, curs, informació i tarifa estimada. No acreditació visual pixel a pixel del prototip; conservar estil original. |
| Tipus de canvi, motiu, observacions, desactivar avís alumne | modal V9 i `IntranetCourseChangePreview.php` | Presents a editor; tipus 0–4, despeses segons origen amb tipus 4; autorització d'efecte per tipus 4 pendent. |
| Condicions comercials | reader/preview, `IntranetEqualPriceCourseChange.php` | Estimacions tarifa ordinària, exalumne, Carnet Jove, descomptes validats/històric; descompte històric o ambigüitat no es pressuposa. Preu manual justificat i topall. Candidata admet tarifa automàtica diferent en cas unpaid verificat, no amplia a manual. |
| Càlcul i vista prèvia | `IntranetCourseChangePreview::amounts`, JS V9 | Present; abans no separava formalment traspàs de reserva. Candidata quantifica traspàs, reserva, excés, pendent i contrasta retorn del servidor; previsualització sense efectes. Sense consentiment obligatori. |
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

- Executat inicialment: Node --check JS modal i prova DOM (només sintaxi); node `intranet/tests/course-change-v9-partition.cjs`: PASS 85 particions sense DOM/DB.
- L'entorn de treball va fallar en publicar; candidata reconstruïda directament amb el connector GitHub a partir del main verificat. Sobre la còpia reconstruïda del JS es van repetir les 85 combinacions en un entorn JavaScript aïllat: PASS. No s'ha reexecutat Node sobre els fitxers finals.
- No executat: proves PHP unitàries i SQLite, per absència d'executable PHP; prova DOM no executada perquè el binari Chromium real no existeix (wrapper present). Proves PHP i DOM versionades. No es declara QA completada. No es fa servir el bloqueig Actions per abandonar correccions.
- P0: crear proveïdor durable d'autorització comercial i fiscal i fence PAY/WEB/SIF de tots els escriptors implicats; després productor destí staged idempotent, sense modificar el motor comú.
- P0: composar endpoint de confirmació ordinari amb permisos, CSRF, revalidació, idempotency key, recuperació per fase i resultat Consulta alumne. No reutilitzar el flux definitiu.
- P0: integrar l'execució de notices, recepció verificable QA i finalitzador amb els proveïdors reals; també tancament de notices unpaid.
- P0: QA amb MySQL/HTTP/Moodle/SMTP de proves, fallades abans/després de cada commit, late callback, races, reentrada i casos d'escriptura. Verificar V5, lots i IDPAG amb lectures abans/després. Només decisió separada autoritzarà qualsevol activació.
- P1: completar casos comercials/fiscals que necessiten aprovació independent i validar comparació visual del modal V9.

Cap merge, desplegament, migració executada en entorn real, ni activació de flags o noves regles fiscals.
