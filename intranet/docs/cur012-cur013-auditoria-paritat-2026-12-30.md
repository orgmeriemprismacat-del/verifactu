# Auditoria de paritat funcional i visual CUR-012 / CUR-013 · 30/12/2026

Base de revisió: main c18c843dcbb163ec4551b253e64f85eb129d4661. Font original immutable: original/intranet/Intranet.php, `__mostrarPage_Cursos_PreviInici_MostrarAvisCursosPendents`, `saveObservacionsInscripcio`, `sendMsgAvisCursosPendents`, `__mostrarPage_Cursos_PreviInici_MostrarAvisCursosPendentsTots` i enviaments generals d'alumne/tutor. Decisions aplicades DEC-INTRA-SHELL-COMU-2026-12-25-01, DEC-CUR013-AVISOS-2026-12-30-01 i DEC-CUR012-CUR013-CORREUS-ORIGINALS-2026-12-30-01.

## Contrast amb DEV autenticada (lectura i previsualització)

- Ambdues rutes obren amb la sessió real i l'autorització del menú existent. Capçalera única, hamburguesa inicialment tancada, perfil, sessió i logout, fons gris clar RGB(238,238,238), sense desbordament horitzontal de document en viewport 1348 px. CUR-013: obrir i tancar el menú confirma aria-expanded i ruta activa correctes. Shell comú acreditat per aquesta mostra; no s'han verificat tots els assets/hash FTP ni tots els rols.
- CUR-012: 7 edicions descobertes independentment; edició LING 01/2027 retorna 3 matrícules. El llistat, la selecció i l'esborrany real d'una matrícula responen; es visualitza la signatura i s'ofereix la prova exclusiva a QA (canal ja disponible). Els casos econòmics en revisió no se seleccionen automàticament. L'edició d'observacions i la cua no estaven disponibles a la pantalla observada; no s'ha alterat la configuració.
- CUR-013: 7 edicions, 26 alumnes i 6 tutors, 4 estats previs «Enviat a proves» i 28 destinataris seleccionables amb classificació. Selecció exclusiva de tutor i termini al modal; es confirma que l'avís i el resguard anirien a QA. S'ha tancat sense enviar.
- No s'ha contactat SMTP, editat observacions, registrat cap cua ni canviat cap dada de matrícula, reserva o flag. No s'acredita recepció física dels correus nous, PRE/PROD ni validació directa de MySQL.

## Correccions de paritat sense canviar regles ni gates

- CUR-012: recupera la dada numèrica de pagament que mostrava l'original, identificada com a import registrat a WEB, separada del criteri econòmic autoritzat. Els casos especials continuen en revisió; cap enllaç ni determinació fiscal derivats de l'import.
- CUR-012: projecció de lectura de les dues reserves QA existents (mateixa clau exacta, sense crear ni eliminar fitxers). Distingir avís/resguard acceptats, només avís acceptat amb resguard pendent, resultat incert i registre no disponible. El llistat i el resultat del lot els mostren sense actualitzar correu_pendent_inici. Si només està habilitada la prova, no es torna a oferir un parell acceptat o incert; una còpia pendent es pot completar segons el comportament existent. Quan la cua independent està habilitada, es manté la seva selecció i no es confon QA amb l'estat natural. Sense canvis al transport, ACL, canals, flags o marques WEB.
- CUR-013: es corregeix l'assert de Chromium, que esperava «Confirmació d'interès» d'un alumne del fixture amb PAGAMENT=10. El fixture pagat ha de mostrar «Tres alternatives»; la variant impagada es verifica als tests de compositor i dispatch. Cap canvi al comportament de CUR-013.
- 13 suites PHP WASM sense BD, sintaxi PHP/JavaScript i Chromium CUR-012 390/1280 px i CUR-013 375/1280 px PASS. Inclou el parell QA complet, resguard pendent, irregularitat en la reserva, selecció de cua independent i no reintent. Fronteres locals sintètiques, no acceptació SMTP real.

## Diferències de l'original encara pendents

1. **Resposta enregistrada (CUR-012)**: l'original mostrava la dada general OBSERVACIONS de WEB i una nota específica de resposta a part. `saveObservacionsInscripcio` afegia la nota a fitxers/observacions-cursos-pendents-ANY-MES-CURS.txt i enviava el correu «Resposta enregistrada | Curs pendent de començar (...)» a l'alumne i a resguard, amb signatura i variants segons import pendent. El servei actual edita OBSERVACIONS de WEB sota el gate existent, no registra aquesta nota separada ni envia el correu, i CUR-013 llegeix només l'indicador del fitxer històric. Per tant, no hi ha paritat funcional entre el desament actual i la classificació CUR-013. No s'ha modificat l'escriptor ni habilitat cap flag. PENDENT DE DECISIÓ de Meriem: recuperar la resposta específica i l'acusament amb control de concurrent, reserva de parell, ACL WRITE/SEND, QA exclusiu i sense sobreescriure OBSERVACIONS. Verificar el directori privat d'arxius històrics; no migrar ni inventar dades.
2. La vista individual és ara per edició, amb paginació/selecció de fins a 30 i ordenació per ID; original llistava totes les edicions, fins i tot buides, i ordenava per cognoms. CUR-013 manté les targetes de totes les edicions. Diferència de presentació deliberada en l'adaptació, no prova que la persona hagi declarat que prefereix exactament aquesta paginació.
3. En mode transitori, CUR-012 només té enviament manual QA i cua independent retinguda; CUR-013 natural manté gates generals. No recuperar accés GET mutador, correu natural a DEV o marca WEB d'una prova. Verificació real dels correus/resguards originals (totes les variants) continua pendent.

## Desplegament

Pujar conjuntament app/IntranetPendingNoticeQaState.php (nou), app/PendingNoticeQa.php, app/IntranetPendingNoticeCourseReader.php, app/IntranetDevAccess.php i public/js/intra-pending-notice-list.js. No eliminar private/cur012 o private/cur013; no modificar fitxers històrics de respostes. Aquestes correccions noves estan provades localment; encara no publicades al hosting.

## Recuperació de l'enregistrament de resposta (30/12/2026)

[Decisió i dossier d'implementació/FTP](cur012-respostes-2026-12-30.md): aprovada l'alta/edició de la resposta independent de WEB OBSERVACIONS i l'acusament més resguard QA. CUR013 consumeix l'indicador resultant sense mostrar text; diagnòstic d'històric preservat. Proves locals PASS; DEV verificat amb asset 20261230d (versió anterior), nova FTP/SMTP encara NV. Cap flag ni SMTP real executat en aquesta revisió.

## 30/12/2026 · Correcció de les cinc diferències

[DEC-CUR012-CUR013-PARITAT-2026-12-30-02](../../00-control/01-governanca/DEC-CUR012-CUR013-PARITAT-2026-12-30-02.md): CUR012 última nota (CUR013 primera), resguard abans d'alumne amb continuació segura de parells anteriors, cursor de cognoms/nom/ID, edicions P sense matriculats i avís de data vençuda sense compromís temporal fals. La versió anterior de CUR013 no es modifica; es conserva el compositor general i signatura. No s'alteren CSS, estructura, flags, ACL, CSRF, canal de correu o marques de WEB. El marcador privat `.copy-first` és nou i persistirà amb la resta de reserves; no eliminar-lo ni crear-lo manualment. Els arxius d'observacions i el journal no es migren.

**FTP INTRANET DEV (7 fitxers, conservar private/ intacte):**
- app/PendingCourseNoticeHistory.php
- app/IntranetPendingNoticeCourseReader.php
- app/IntranetPendingCourseMailComposer.php
- app/IntranetPendingNoticeQaState.php
- app/PendingNoticeQa.php
- app/IntranetDevAccess.php
- public/js/intra-pending-notice-list.js (versió 20261230j)

**Acceptació DEV després de FTP:** refrescar sessió/pàgina i comprovar asset nou; comparar l'ordre i edicions buides; revisar nota múltiple i classificació sense modificar l'històric; previsualitzar una matrícula elegible amb data vençuda; autoritzar únicament una nova prova QA de parell no enviat i verificar resguard, avís i bústia, sense duplicar reserves ni modificar WEB. CUR013: revalidar lectura, selecció de tutor, variants i missatges originals amb el compositor desplegat. SMTP real i recepció física amb aquesta versió NV fins a confirmació del hosting. No activar flags.

**Proves locals d'aquesta correcció:** 15 suites PHP 8.3 WASM, anàlisi sintàctica PHP i JS; Chromium CUR012 (390/1280, inclosa recuperació de les dues direccions), CUR013 (375/1280, alumnes i tutors i dos POST sintètics) i resposta (390/1280): PASS. Cap SMTP real, MySQL o FTP executat amb aquesta versió.
