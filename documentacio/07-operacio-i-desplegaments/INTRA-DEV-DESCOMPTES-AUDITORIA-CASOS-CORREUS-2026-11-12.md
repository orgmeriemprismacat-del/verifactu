# INTRA DEV · Auditoria dels casos de validació i dels correus

**Seguiment:** aquesta auditoria es conserva com a fotografia de #1719/#1720. La instrucció posterior «donc implementa i arregla» es desenvolupa al [lliurament de compleció de casos i correus](INTRA-DEV-DESCOMPTES-COMPLECIO-2026-11-12.md), amb implementació, evidència local i límits de desplegament separats. Les mancances de la matriu següent descriuen el codi auditat, no l’estat resultant de la correcció.

**Data:** 12/11/2026. **Codi auditat:** `main@05f5698ae8f7799cc61aac17b969091a90595240` (#1719).
**Motiu:** Meriem demana si tots els casos es validen correctament i si s’envien
els correus que pertoquen. Continuació de
[DEC-INTRA-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12-02](../../00-control/01-governanca/DEC-INTRA-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12-02.md).

## Conclusió

**El circuit complet no està preparat per certificar tots els casos ni la
paritat dels correus amb l’original.** Hi ha mancances demostrades de
contingut, destinataris i operativitat, a més de la verificació pendent del
hosting. Les proves de càrrega de #1719 no certificaven aquest recorregut.

La cua asíncrona és el mecanisme vigent: ENVIA confirma una decisió i/o una
intenció durable d’avís; un worker separat fa l’SMTP. Aquest disseny no
implica un defecte. El defecte de paritat és què es planifica i es compon,
i hi ha casos addicionals que encara no es poden completar.

## Matriu funcional del codi actual

| Cas | Evidència actual | Límit pendent |
|---|---|---|
| USOC afiliat ordinari, aprovar | Model `AFFILIATE_DISCOUNT` i preu congelat diferenciats del finançat; proves pures de política/lector i escriptura condicional | Sense model explícit la matrícula antiga es mostra però el writer rebutja decidir-la; correu simplificat, només alumne |
| USOC finançat, aprovar | Model `ENTITY_FINANCING` explícit; les proves separen l’aportació d’alumne i d’entitat | El correu aprovat no comunica l’aportació de l’alumne que explicava l’original; falta resguard de Secretaria |
| USOC, denegar | Oferta alternativa congelada Alumne PrisMa o ordinària; no aplica finançament d’entitat | No hi ha paritat de text/destinataris ni verificació SMTP al hosting |
| Documental 5–8, aprovar amb justificant READY | Backend, import, projecció WEB i conciliació comprovats amb PDO sintètic i fixture positiva tipus 5 | No és cobertura positiva E2E de tots quatre tipus; requereix expedient/concessions; avís només alumne, sense import, curs o URL de pagament |
| Documental 5–8, denegar un document disponible | La denegació prepara tarifa Alumne PrisMa si escau, altrament ordinària; comprovació PDO sintètica amb fixture tipus 5 | No és cobertura positiva E2E de tots quatre tipus; mateixa manca de correu original i resguard de Secretaria |
| Documental sense prova READY o amb fitxer desaparegut | Resolució REJECTED rebutjada: 409 per prova absent/FAILED/LEGACY_UNVERIFIED, 503 si falten els bytes; cap write | Aquesta pantalla no ofereix una denegació sense lectura d’una prova disponible |
| Docent novell JASOM, aprovar/denegar | Journal, writer i dues intencions d’avís; saldo promocional subjecte al cobrament/conciliació vigents | Plantilles genèriques sense el contingut original; falta visor privat de titulació des d’aquesta pantalla |
| Recent titulat d’altres cursos | Visible a la cua | Writer i lookup limitats a JASOM, acció no disponible |
| Docent novell i documental a la mateixa matrícula | Els dos stagers exigeixen la seva operació exclusiva; el documental exigeix el seu schema de snapshot | Integració combinada no resolta. És evidència estàtica dels guards, no una E2E de hosting |
| Reintent UC111 amb mateixa sessió i petició | Reproduït: primer 200, després 409, sense repetir el write WEB | **Corregit en aquest lliurament**, després de revalidar permisos, estat WEB i checkpoint SIF |

Els tipus documentals són 5 discapacitat, 6 família nombrosa, 7 monoparental
i 8 violència de gènere. El control combinat de pagament JASOM sí que exigeix
resoldre recent titulat i validar el descompte documental/USOC aplicable:
45 combinacions pures comprovades. No s’ha demostrat cap cobrament prematur
i no es dedueix un dret de pagament només de `READY_FOR_PAYMENT`.

## Paritat dels correus

L’original immutable `original/intranet/Intranet.php` (blob
`b4b3ee742c705d823f79533bdf295a61484daf4b`), mètodes
`sendMsgValidatCurosDescomptes()` i `sendMsgValidatCurosProfessorNovell()`,
construïa el correu d’inscripció amb assumpte **Inscripció al curs {títol}**,
dades/curs/dates, text de la decisió, condicions i instruccions de pagament
quan corresponia. Enviava dues entregues: alumne i
`resguard.secretaria@formacio.prisma.cat`, amb Reply-To adequat a cadascuna.

El mètode original de novell tenia branques de correu per als tipus 0–3 i
per al 4 (USOC encara pendent); no tenia una branca equivalent per als
tipus 5–8. El pla nou no distingeix aquests casos. La paritat no consisteix
a copiar promeses antigues de codi/saldo ni a modificar l’altra validació
sense decisió manual: es mantenen les regles SIF/postpagament aprovades.

| Circuit | Destinataris planificats ara | Contingut executat en la prova local |
|---|---|---|
| USOC | Només ALUMNE | Assumpte «Afiliació USOC validada/denegada», cos breu amb capçalera de simulació DEV i URL segura de 24 hores |
| Documental | Només ALUMNE | «Resultat de la validació del descompte», un paràgraf de resultat; sense nom, curs, import ni URL; `payment_link_status=NOT_PROVIDED` |
| Novell JASOM | ALUMNE i SECRETARIA configurada | «Docent novell JASOM · validació aprovada/denegada», quatre paràgrafs genèrics; sense dades de curs, import, URL ni explicació del cas USOC pendent |

La còpia de Secretaria absent en USOC/documental no s’envia per CC/BCC:
el pla i el worker només contemplen ALUMNE. Les sis composicions USOC
(afiliat/finançat × aprovat/denegat ordinari/denegat Alumne PrisMa) ho
confirmen amb el bloc pur real del worker. Les quatre plantilles UC111
(aprovat/denegat × alumne/Secretaria) també s’han renderitzat realment.

Fonts del comportament actual:

- USOC: [pla de destinataris](../../sif/src/Service/UsocSecretaryNotificationPlan.php)
  i [worker/composició](../../sif/scripts/process-usoc-secretary-notifications.php).
- Documental: [pla de destinataris](../../sif/src/Service/SensitiveDiscountNeutralNotificationPlan.php)
  i [contingut](../../sif/src/Service/DiscountEvidenceNoticeContent.php).
- Novell: [pla de destinataris](../../sif/src/Service/NovicePromotionSecretaryNotificationPlan.php),
  [plantilla](../../sif/src/Service/NoviceSecretaryNotificationTemplate.php)
  i [worker](../../sif/scripts/process-uc111-secretary-outbox.php).

L’enllaç USOC segur existent no s’ha de substituir per un token legacy
fabricat. La renovació existeix a `UsocSecretaryPaymentAccessService`, però
la nova pantalla de taules no crida `action=payment-access`. El correu
documental, en canvi, no proporciona un enllaç executable.

## Enviament efectiu i preparació de l’entorn

USOC i documental disposen de workers privats Comvive que carreguen
configuració, verifiquen gates, resolen el perfil de Secretaria a
`web_dev.params.autentificacioSecretaria` i redirigeixen a QA en DEV.
Cada execució consumeix com a màxim un avís pendent. No s’ha consultat si
el cron, flags, perfil o bústia de proves estan operatius al hosting.

UC111 utilitza un consumidor diferent:
`scripts/process-uc111-secretary-outbox.php`. Comprova el flag
`SIF_UC111_SECRETARY_SMTP_ENABLED` **abans** de carregar `config/sif.php`.
Un cron sense aquest flag heretat/exportat surt DISABLED abans de carregar
el runtime privat. A més, llegeix `SIF_SMTP_*` d’entorn directament i no
reutilitza `DiscountSecretaryLegacySmtpProfile`. La bústia de Secretaria
prové de `SIF_NOVICE_SECRETARY_NOTIFICATION_EMAIL`; no queda implícitament
vinculada al resguard original.

- `PENDING`: avís en cua; no acredita enviament.
- `SENDING` després d’un resultat SMTP ambigu: requereix conciliació;
  no correspon reenviar automàticament.
- `SENT`: acceptació confirmada pel transport; no acredita recepció a la
  bústia ni lectura. En DEV, la destinació efectiva és QA.

**No s’ha executat SMTP ni s’ha acreditat cap recepció d’aquests avisos.**

## Expedients nous i permisos de cas

`Uc020bEnrollmentEvidenceBridge` crea una concessió `SUBMIT_EVIDENCE` per
a l’actor WEB; pujar un justificant READY no crea READ/DECIDE de Secretaria.
`DiscountEvidenceCaseAccess` exigeix la concessió d’actor/cas/acció, i
`DiscountEvidenceGrantAdminService` prepara les accions de lectura, decisió
i projecció. Això és una dependència operativa explícita: tenir el rol a
`apartats` no supleix l’alta d’aquestes concessions. No s’han canviat ni
creat permisos per fer passar les proves.

## Correcció acotada del reintent UC111

El controlador obtenia `$cachedResponse` però no l’utilitzava. La primera
confirmació desava «s’ha registrat correctament»; en reintentar, generava
«ja constava aplicada». `rememberSuccess()` rebutjava canviar el text
associat al mateix identificador, i la resposta acabava en 409 encara que
el checkpoint SIF i les dues intencions d’avís fossin correctes.

La correcció reutilitza el text anterior **només després** de revalidar
sessió/WRITE, CSRF, identitat/sentit, estat WEB, preclaim i checkpoint viu
SIF/outbox. No hi ha return anticipat ni nova escriptura WEB. La regressió
conserva la sessió entre peticions i comprova aprovació, denegació, WRITE
revocat, sentit canviat i SIF no disponible. El controlador anterior falla
la mateixa regressió; el corregit la supera.

## Proves i límits

- USOC: 129 comprovacions pures/IO sintètic correctes, més sis composicions.
  La suite antiga d’outbox no passa perquè el mock PDOStatement no implementa
  `errorCode()` i l’objecte natiu no està inicialitzat. Es registra com a
  fallada del fixture, sense atribuir-la a una BD real ni comptar-la com PASS.
- Documental: 117 comprovacions del backend canònic amb PDO sintètic;
  37 de revisió/retenció i 19 del contingut actual del correu.
  La fixture positiva canònica és tipus 5, no una E2E positiva dels quatre
  tipus. Les 16 reproduccions de denegació sense prova disponible sí que
  cobreixen 5–8; totes acaben sense write.
- Novell: 61 comprovacions pures, incloses quatre plantilles i 45 casos de
  pagament combinat. Reproducció separada del 409 del reintent.
- Correcció del reintent: 31 comprovacions d’orquestració, 17 de gates i
  93 DOM; **141 PASS** i dos lints correctes sobre la candidata.

Evidència: [resum estructurat de l’auditoria](../05-proves-i-evidencies/INTRA-DEV/descomptes-casos-correus-audit-2026-11-12.json).
Són proves locals amb dades sintètiques. No equivalen a MySQL real, HMAC
entre servidors, sessió del hosting, SMTP, recepció ni E2E WEB–SIF–INTRA–PAY.

## Treball que falta per a la paritat

1. Recuperar composició, informació i dos destinataris del correu original
   en cada decisió, amb claus idempotents separades per destinatari.
2. Connectar l’accés de pagament documental i la renovació USOC amb les
   autoritats i tokens vigents; no concedir pagament per l’existència d’un avís.
3. Preparar expedients/grants i els casos antics, sense ampliar permisos
   implícitament; resoldre el circuit de denegació sense prova disponible.
4. Completar el cas combinat novell/documental i el visor de titulació;
   tractar explícitament l’abast dels cursos diferents de JASOM.
5. Unificar la càrrega de runtime/perfil SMTP d’UC111 i comprovar la cadena
   real de cua → worker → SMTP QA → recepció amb un cas de cada branca.

Aquesta auditoria documenta els pendents i repara un reintent; **no els
presenta com a resolts ni declara la pantalla globalment operativa**.
