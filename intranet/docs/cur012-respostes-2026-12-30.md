# CUR-012/CUR-013 · Respostes d'alumnes i acusament de recepció

Decisió [DEC-CUR012-RESPOSTES-2026-12-30-01](../../00-control/01-governanca/DEC-CUR012-RESPOSTES-2026-12-30-01.md). Base main a96c15ddf02564baa8008ceb509ba8c6d78a8ca2.

## Funcionament i disseny

A CUR-012, la columna «Resposta de l’alumne» és independent d'«Observacions». El modal reutilitza les targetes/controls i capçalera actuals. Permet llegir la resposta històrica o editar/enregistrar una resposta nova, previsualitzar el missatge original signat i confirmar el desament + parell de correus a QA. Funciona també després d'un avís individual previ. L'original enviava el mateix assumpte i missatge a alumne i Secretaria, amb variant d'import pendent; la còpia QA es distingeix al subjecte. No hi ha cap lliurament a alumnes o tutors reals.

La nota queda desada encara que el transport falli després del commit privat. Indicar estat PENDING, NOTICE_PENDING, SENT o REVIEW. Només reprendre una part absent amb exacte missatge i resposta; no regenerar una tramesa incerta. Si les dades, signatura, termini o destinatari QA han canviat, cal conciliació manual. No es pot generar un acusament històric sense nova nota. El circuit recupera el registre d'interès (no és la baixa ni el canvi de curs). A CUR-013 l'alumne impagat amb resposta passa a dues alternatives, sense veure el text intern; tutors i variants restants es mantenen.

## FTP (INTRANET DEV)

Pujar conjuntament aquests **13 fitxers runtime** relatius a `intranet/`:

- app/IntranetDevAccess.php
- app/IntranetPendingNoticeAccess.php
- app/IntranetPendingNoticeCourseReader.php
- app/IntranetPendingCourseMailComposer.php
- app/PendingCourseNoticeHistory.php
- app/PendingCourseNotices.php
- app/PendingNoticeQa.php
- app/PendingCourseResponse.php
- app/pages/cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php
- app/ajax/avisos-cursos-pendents-resposta.php
- public/ajax/avisos-cursos-pendents-resposta.php
- public/js/intra-pending-notice-list.js
- public/css/intra-pending-notice.css

No copiar les proves ni el directori original. Preservar private/fitxers, private/cur012, private/cur013 i private/cur012-responses si ja existeixen. PHP crea aquest últim exclusivament en desar, amb permisos 0700, fora del DocumentRoot; no tocar reserves ni carregar dades de PROD. Si private no permet crear-lo, el control queda inhabilitat fins a provisionar el directori privat, no aplicar canvis a permisos globals. No modificar cap valor de configuració, no migrar, no fer DDL.

## Proves i evidència

- PHP 8.3 WASM: 14 suites (inclosa cur012-response-no-db.php), parse PHP i Node --check PASS. Casos: exactitud de nota/edició, nota prèvia, avís previ, imports, dates, històric immutable, conflicte, desament/repetició, còpia parcial, recuperació exclusiva del destinatari pendent, incertesa, restricció QA i signatura corporativa. Fakes de transport, no SMTP real.
- Chromium local: cur012-response-workspace.cjs 390/1280 px, modal i desament confirmat sintètics, no enviar en preview, preservar OBSERVACIONS, nota escapada, no duplicar una nota no canviada. cur012-workspace.cjs 390/1280 i QA existent; CUR013 Chromium 375/1280 PASS. Es conserva el diagnòstic d’arxiu històric integrat concurrentment a main, amb estat de journal nou. 
- DEV autenticada 30/12: després d'un 503 transitori de connexió, GET real respon, 7 edicions, PREVIEW=1 i QA=1 visibles. Asset desplegat intra-pending-notice-list.js?v=20261230d, modal nou absent; la candidata usa 20261230h. Sense FTP disponible en aquesta sessió: no s'ha escrit nota ni contactat SMTP al hosting. No acreditar prova física del circuit nou.

## Acceptació després de FTP

Amb una matrícula específicament de proves, comprovar que el nou modal és disponible i que la resposta i la nota WEB són diferents. Fer preview, llegir correu i signatura, confirmar. Comprovar estat del parell i dos correus a la bústia QA existent, sense destinataris reals ni mutació WEB. Recarregar, comprovar persistència, repetir sense canviar nota (no tramesa); comprovar CUR013 amb una matrícula impagada i no entitat (variant dues alternatives). Per a un cas pagat comprovar absència de frase d'ingrés. No usar dades d'alumnes reals per enregistrar una resposta inventada. No activar ni desactivar flags; si manca autorització o SMTP, registrar el motiu sense saltar controls.

## Acceptació DEV real després de FTP · 30/12/2026, 18:35 CET

- Desplegament confirmat en sessió corporativa autenticada: JS `intra-pending-notice-list.js?v=20261230h`, modal de resposta present, PREVIEW=1, QA=1 i permís de resposta disponible. Set edicions, LING 01/2027 amb tres matrícules. Un 401 inicial de sessió s’ha resolt entrant per Inici; no s’han alterat permisos ni configuració.
- Cas propi de proves DEV 125464, LING 01/2027, import registrat 0,00 €: inicialment sense resposta; l’avís general indica variant `interest`. S’introdueix nota inequívocament QA. Previsualització real: assumpte original «Resposta enregistrada | Curs pendent de començar», variant d’ingrés pendent i signatura corporativa; el servidor anuncia que el correu i el resguard només van a QA.
- Confirmació real una sola vegada: la UI retorna **Resposta desada · Correu i resguard acceptats a proves** (2/2 acceptats per SMTP segons estat durable del circuit). Recarregar l’edició confirma persistència de la resposta i del parell; observacions WEB, pagament i marca d’avís anterior visibles sense canvis. Editar sense alterar la nota i previsualitzar retorna «La resposta no ha canviat»; no s’ofereix confirmar cap nou enviament. No s’han provocat errors parcials de transport sobre DEV.
- CUR013 en recarregar el mateix curs: `journal_directory_missing`, registre nou validat amb 1 matrícula/1 resposta. La variant passa d’`interest` a `two` i el modal amb només aquest destinatari mostra «Dues alternatives»; no s’ha confirmat cap enviament addicional de CUR013. Els fitxers històrics anteriors no estan localitzats en el directori privat: la prova acredita el registre nou, no la migració dels arxius antics.
- Recepció física independent encara **NV**: la cerca per assumpte a la bústia Gmail connectada no retorna missatges i aquesta no és la bústia QA corporativa. No confondre acceptació SMTP amb lliurament a la safata. Pendent confirmació de la responsable de la recepció dels dos correus. No es repeteix el parell. Cas pagat i recuperació parcial acreditats per proves locals, no SMTP real d’aquestes variants en aquesta sessió.
- Sense canvis de flags, credencials, DDL, dades fiscals, destinataris naturals, ni codi runtime. Només s’ha desat la nota QA en la matrícula de proves. No GO de PRE/PROD.

## Revalidació DEV després d'afegir el directori històric · 30/12/2026

La responsable ha afegit la carpeta privada d'històrics a DEV. Sessió autenticada, recàrrega real dels dos apartats, només lectura. SUPERADA l'absència del directori de la prova anterior:

| Edició | CUR-013 (diagnòstic servidor) | CUR-012 (lectura matrícula) |
| --- | --- | --- |
| CEMI 11/2026 | valid, 1 matrícula/1 resposta | 3 matrícules, 1 amb text i estat Resposta històrica |
| LING 11/2026 | valid, 1 matrícula/1 resposta | 3 matrícules, 1 amb text i estat Resposta històrica |
| ART, GUST, HTP, TEA 11/2026 | file_missing (directori ja existeix) | No s'acredita existència d'arxius originals per a aquestes edicions |
| LING 01/2027 | journal_file_missing, 1 matrícula/1 resposta, variants dues alternatives (1) i confirmació d'interès (2) | Registre QA anterior i estat de parell acceptat preservats a la prova prèvia |

No s'ha creat cap arxiu buit per silenciar l'absència; una edició sense resposta històrica pot no haver generat fitxer. No s'ha reenviat cap correu, escrit cap observació ni modificat cap flag. La recepció física QA anterior continua NV.

### Compatibilitat d'arxius antics (codi candidat)

Còpia privada Drive inventariada: 151 fitxers amb noms únics, edicions 2022–abril 2025 (16/76/48/11 per any). No és una còpia actualitzada de 2026 ni s'ha transferit a DEV o a Git. Auditoria de bytes de 12 fitxers: delimitadors i estructura originals vàlids, 6 fitxers amb registres que no són UTF-8 però són compatibles amb ISO-8859-1/Windows-1252; un conté simultàniament registres UTF-8 i no UTF-8. Una mostra addicional de gener 2025 també no UTF-8. La lectura UTF-8 estricta existent fallava per a aquests casos.

El lector compartit conserva UTF-8 vàlid, interpreta cada registre no UTF-8 amb Windows-1252 sense substitucions ni dependències PHP opcionals, i rebutja bytes de control/indefinits i estructura incompleta. Els bytes originals són immutables. Resolució limitada a les dues grafies de mes de la mateixa edició (01/1), amb conflicte si els dos fitxers difereixen. No es canvia la identitat del journal, la regla de primera coincidència, els gates ni la variant del correu. No s'acredita la codificació de tots els 151 fitxers.

PHP 8.3 WASM: sintaxi del conjunt local i 15 suites sense BD PASS, inclosa nova cur012-cur013-historical-encoding-no-db.php: lectura mixta, primera coincidència, resposta buida, variant dues alternatives, aïllament per edició, àlies i conflicte, bytes immutables i journal prioritari, control binari i truncament. No s'han reproduït dades personals reals en tests. FTP pendent únicament de `intranet/app/PendingCourseNoticeHistory.php` per millorar compatibilitat antiga; els dos fitxers de novembre ja funcionen a DEV amb la versió desplegada anterior. Conservar private/fitxers i private/cur012-responses intactes. No cal DDL, flag ni reenviament.

## Revalidació post-FTP #2918 · 30/12/2026

La responsable comunica l'FTP del lector actualitzat. Recarregades amb sessió autenticada les dues rutes: ara hi ha sis edicions pendents, totes de novembre 2026. CEMI i LING tenen cadascuna 3 matrícules al llistat individual, exactament 1 amb text i estat «Resposta històrica», i a CUR013 cadascuna retorna `valid`, 1 registre/1 resposta. ART, GUST, HTP i TEA tornen `file_missing` (no `directory_missing` ni `invalid`). Cap error de lectura observat. No s'ha inspeccionat la identitat exacta del PHP físic ni hi ha cas actiu acreditat amb bytes no UTF-8; la compatibilitat de codificació segueix acreditada per proves locals, no per una prova específica de bytes al hosting.

CUR012: permís de resposta disponible; s'obre la resposta històrica existent de LING 11/2026, es comprova el text preemplenat, i sense editar es prem previsualitzar: «La resposta no ha canviat», botó desar/enviar ocult; tancament sense mutació. CUR013: canal qa; 7 estats previs «Enviat a proves» (ART 2, CEMI 2, LING 3) preservats. Les variants disponibles al cens seleccionable són interès, tres alternatives i tutor. LING 01/2027 ja no apareix entre pendents en cap dels dos llistats, motiu no verificat aquí: no es torna a crear ni es reobre la matrícula QA 125464. No s'atribueix l'absència a un error del lector. La prova anterior del canvi interest → two i del parell de resposta (2/2 acceptats per SMTP) queda acreditada en l'apartat anterior; les dues proves fictícies del correu general (4/4 acceptats, inclosa resposta prèvia i pagament d'entitat) consten al [dossier CUR013](cur013-auditoria-2026-12-30.md). No es repeteixen enviaments completats ni es registra una resposta fictícia en una matrícula real. Recepció física independent a la safata QA continua NV fins a contrast de la bústia corporativa. Cap flag, SMTP nou, canvi de dades o desplegament addicional; PR documental.
