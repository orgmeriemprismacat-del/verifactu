# Validar descomptes: compleció de casos i correus

> **Actualització operativa 13/11/2026:** el [procediment vigent de configuració, visor i preflight](INTRA-DEV-DESCOMPTES-PREFLIGHT-2026-11-13.md) completa aquesta fotografia amb les claus exactes d’INTRA/PAY, precedència d’entorn, propietari de grants, custòdia novella i els tres crons. Es conserva aquest document com a traça de #1726. Cap prova local acredita SMTP o desplegament al hosting.

Decisió: [DEC-INTRA-DESCOMPTES-CASOS-CORREUS-2026-11-12-03](../../00-control/01-governanca/DEC-INTRA-DESCOMPTES-CASOS-CORREUS-2026-11-12-03.md).

Aquest lliurament implementa els defectes identificats a l’[auditoria anterior](INTRA-DEV-DESCOMPTES-AUDITORIA-CASOS-CORREUS-2026-11-12.md). Les proves executen codi real amb PDO/transport sintètics, PHP nadiu i el controlador JS amb la vista PHP real. No acrediten el desplegament ni una connexió MySQL o SMTP al hosting.

## Resultat funcional

| Circuit | Comportament implementat | Correspondència |
|---|---|---|
| USOC afiliació | Aprovació; denegació amb oferta ordinària o Alumne PrisMa; recuperació de llegat pendent amb tarifa única | Alumne + resguard de Secretaria, dades originals i import verificat |
| USOC finançat | Model explícit i quotes congelades; aprovació amb la part de l’alumne; denegació amb oferta substitutiva | Conserva l’import de l’alumne i la condició de confirmació de plaça; no ofereix fraccionament d’aquesta quota |
| Discapacitat, família nombrosa, monoparental i violència de gènere | Aprovació o denegació després de revisar la prova; preparació del cas i projecció verificades | Motiu al cos autoritzat, mai a l’assumpte ni com a justificant adjunt |
| Justificant absent/no disponible/llegat no verificat | Denegació administrativa expressa; no aprovació; una càrrega en curs queda pendent | Mateix circuit de denegació, import i dues entregues; sense inventar evidència |
| Docent novell JASOM | Validació independent; saldo només després de contracte final i caixa completament conciliada | Avís amb les dades originals i condicions actuals del SIF |
| Docent novell d’altres cursos | Aprovació/denegació administrativa, sense saldo promocional | Alumne + Secretaria, amb dades del curs real |
| Docent novell + USOC/documental | Es poden resoldre en qualsevol ordre; l’altra validació pendent conserva el bloqueig de pagament | Cada avís explica què falta i omet URL/instruccions de pagament mentre hi ha un pendent |
| Reintent o resposta perduda | Mateixos IDs, decisió i fase; relectura d’autorització i estat abans de confirmar | Una entrega SENT no es repeteix per reparar l’altra |

Es mantenen les dues taules originals a `/alumnes/validar-descomptes/`. L’històric continua a `/dades/historic/validacio-descomptes/`. El canvi no mou l’històric de tornada ni converteix el llistat de pendents en un visor d’auditoria.

## Dependències de codi

La font és el repositori complet, amb les modificacions de la PR integrades sobre el `main` actual. La còpia parcial utilitzada per proves no és una release autònoma.

- INTRA: lector de cua, adaptadors i gates documentals, client/lookup/writer novell, controlador `validar-descomptes-taules.js`, CSS i endpoints privats de titulació i d’accés de pagament. Els assets porten la versió basada en hash que ja utilitza `IntranetDevAccess`.
- SIF: serveis dels tres circuits, compositor/context compartits, dues plantilles a `templates/mail/discount-validation/`, transport, journal, outbox, preparació del llegat, consumidors de contracte final i endpoints signats.
- WEB/PAY: preservació de la procedència documental a la tarifa substitutiva i al snapshot, consumidor de denegació documental i guard del docent novell. Les còpies privades de checkout es mantenen coherents amb els fitxers canònics WEB.
- Manifests: `sif/config/pay-domain-deployment.json` i `sif/config/pay-web-dependencies.json` inclouen els nous serveis, plantilles, migració i wrappers de cron. El builder canònic és `sif/scripts/build-pay-dev-overlay.cjs`; s’ha de construir des del repositori complet i la revisió integrada, sense copiar `original/` o `codi-drive/`.

## Base de dades i permisos

La migració nova és `sif/database/migrations/2026_11_12_000117_documentary_administrative_denial.sql`. Fa nullable `discount_evidence_work.UUID_EVIDENCE` per a la denegació administrativa explícita i afegeix unicitat de REVIEW/PRICE_PROJECTION per cas. No crea un justificant fictici ni altera retencions ja fixades.

Abans d’aplicar-la a `sif_dev`, comprovar l’esquema i les possibles revisions duplicades:

```sql
SELECT DATABASE();
SHOW CREATE TABLE discount_evidence_work;
SELECT UUID_VALIDATION, WORK_KIND, COUNT(*) AS TOTAL
FROM discount_evidence_work
WHERE WORK_KIND IN ('REVIEW', 'PRICE_PROJECTION')
GROUP BY UUID_VALIDATION, WORK_KIND
HAVING COUNT(*) > 1;
```

Una duplicació requereix conciliació explícita; no s’ha d’esborrar automàticament per instal·lar l’índex. Aplicar la migració amb el procediment canònic i conservar-ne el registre/hash; no repetir l’ALTER si ja està registrada. Aquest treball no l’ha executada en cap base de dades real.

El writer WEB dedicat USOC necessita els permisos ja corresponents al nou camí de preparació:

| Objecte WEB | Operacions necessàries |
|---|---|
| `inscripcions` | Lectura i UPDATE limitat a `VALID_DESC`, `TIPUS_DESC`, `A_PAGAR`, `USOC_PAYMENT_MODEL`, `ENTITAT` |
| `usoc_affiliate_enrollment_price_snapshot`, `usoc_enrollment_contract_quote` | SELECT i INSERT; mai UPDATE/DELETE per reconstruir una oferta |
| `curs`, `preu`, `descomptes`, `params` i fonts de revocació existents | Lectures necessàries per validar tarifa, edició i condicions |
| `recent_titulat` | Lectura per comprovar la validació combinada; el writer novell existent conserva l’UPDATE específic de `VALIDAT` |

No cal concedir permisos fiscals o d’actualització de pagaments als writers d’Intranet. La preparació documental del llegat no escriu al WEB: crea un origen SIF explícit `UC020B_LEGACY_PENDING_V1`, sota bloqueig i només per una matrícula pendent no pagada, sense intents/factures incompatibles. Els permisos per expedient continuen sent necessaris.

**Límit de recuperació JASOM:** una matrícula antiga sense el seu origen comercial autoritzat no es converteix automàticament en un contracte actual. El staging JASOM exigeix el rebut UC107 COMMITTED, la identitat fiscal tipada i el snapshot original amb política fiscal autoritzada. Si aquestes fonts no existeixen, la revisió econòmica continua bloquejada per conciliació de dades; no s’ha creat un fallback que inventi l’import, la fiscalitat o el dret al saldo. La matrícula real que motivava la incidència no ha estat consultada al hosting en aquesta sessió.

Quan aquestes fonts sí que existeixen, el resolver recupera el coordinador JASOM idempotentment amb `NoviceSecretaryJasomPreparation` i el stager canònic, sense consultar tarifes actuals. Els diagnòstics distingeixen rebut original absent, identitat/snapshot/fiscalitat no verificables, contracte que necessita conciliació i runtime privat no disponible. Una titulació antiga fora de custòdia privada també necessita ingressar pel flux autoritzat abans de poder-se consultar: el visor no recupera rutes públiques basades en DNI ni concedeix permisos com a efecte d’una lectura.

Els avisos UC116 v1 amb projecció final verificada també estan coberts, inclosa la seva representació històrica de denegat amb `TIPUS_DESC=0/1` i `VALID_DESC=1`. El compositor només l’accepta després del guard v1. Les files històriques `AWAITING_RECONFIRMATION` conserven el contingut v1 anterior sense tarifa o URL inventades; continuen requerint conciliació del contracte, no una falsa conversió a UC020b acabat.

## Contracte i saldo del docent novell

La vinculació de factura, la concessió del saldo, l’activació del codi, el lliurament al mailer privat i la reserva/aplicació tornen a comprovar el contracte final i la caixa conciliada. El guard compartit manté l’import original del dret com a límit i exigeix una validació vigent; també es comproven caducitat, cancel·lació i estat després del claim. Un canvi de preu documental o USOC no reescriu el snapshot de la inscripció original.

Per exemple, un curs finançat de 80 € amb 10 € de l’alumne i 70 € de l’entitat exigeix haver conciliat els 80 €, però només concedeix els 10 € de l’alumne. Una part de l’entitat pendent o reemborsada bloqueja l’activació i el consum. Les assignacions a factures es comproven acumuladament contra l’import real de cada cobrament: un rebut de 50 € no pot justificar 100 € assignats, ni en una factura ni repartits entre dues.

Si el pagament queda confirmat i falla la preparació posterior de la promoció, es conserva el pagament i s’informa `RECOVERY_REQUIRED`, amb `retry_payment=false`. La recuperació utilitza la conciliació USOC existent, sense repetir el cobrament. Les proves han executat també l’activació real amb una clau sintètica i han comprovat que els reintents no creen un segon codi o dret.

## Activació i comprovació a INTRA/PAY DEV

1. Desplegar els fitxers revisats i la migració coherent amb la release. Verificar també els prerequisits del [lliurament de pantalla original i menú d’històric](INTRA-DEV-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12.md), sense tornar a executar migracions ja aplicades. Validar que els tres crons resolen les seves classes i plantilles, i que el runtime privat es carrega abans de llegir els flags.
2. Verificar les configuracions existents d’`apartats`, HMAC, cas documental, propietari de grants, writers WEB i arrels privades. No s’ha canviat cap valor real durant aquesta implementació. El propietari ha de conservar identitat/rol/clau administrativa; tenir edició d’`apartats` per si sol no dóna dret a concedir permisos.
3. L’accés de pagament positiu requereix el cutover CURS verificat (`SIF_REDSYS_COURSE_CUTOVER_ENABLED=1` i `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1`) i el runtime PAY privat configurat. El resultat sense import pendent o amb una altra validació pendent no crea token. L’enllaç és d’accés a matrícula, no una ordre de cobrament.
4. Per al resguard novell, comprovar l’arrel privada, la política de retenció i el grant READ_EVIDENCE: el límit és 5 MiB, MIME PDF/JPEG/PNG i hash íntegre. El justificant documental conserva el límit de 2 MiB. Cap ruta basada en DNI o nom de fitxer del navegador.
5. Amb una matrícula sintètica, completar aprovació i denegació per cada circuit, incloent les combinacions i l’oferta d’Alumne PrisMa. Verificar estat WEB/SIF, import i absència de cobrament provocat per la validació.
6. Verificar els dos registres d’outbox. Obtenir l’enllaç des de la fila resolta i comprovar l’obertura del checkout del mateix entorn. Si falta l’altra validació, cap URL/instrucció de pagament ha d’aparèixer al correu.

## Correus i crons

Workers canònics:

- `sif/scripts/process-usoc-secretary-notifications.php` i wrapper `comvive-usoc-secretary-notifications.php`.
- `sif/scripts/process-discount-evidence-notices.php` i wrapper `comvive-discount-evidence-notices.php`.
- `sif/scripts/process-uc111-secretary-outbox.php` i nou wrapper `comvive-novice-secretary-notifications.php`.

Els tres workers utilitzen **exclusivament** el perfil original de Secretaria de `web_dev.params`, `TIPUS='autentificacioSecretaria'`, una fila vigent amb format `email|password|display-name`, mitjançant `DiscountSecretaryLegacySmtpProfile`. No substituir aquesta autenticació per `SIF_SMTP_USERNAME/PASSWORD`. En DEV cal una bústia QA configurada: To i Reply-To es redirigeixen a aquesta bústia, amb marcador DEV i destinatari previst. No s’ha enviat cap correu de prova real durant aquesta implementació.

| Wrapper privat sense arguments | Flags de PAY-DEV | Resultat privat |
|---|---|---|
| `comvive-usoc-secretary-notifications.php` | `SIF_UC019_SECRETARIA_DEV_ENABLED=1` + `SIF_UC019_NOTIFICATION_SMTP_DEV_ENABLED=1` | `private/logs/usoc-secretary-mail-last.json` |
| `comvive-discount-evidence-notices.php` | `SIF_UC116_SMTP_DEV_ENABLED=1` | `private/logs/discount-evidence-mail-last.json` |
| `comvive-novice-secretary-notifications.php` | `SIF_NOVICE_SECRETARY_DECISION_ENABLED=1` + `SIF_UC111_SECRETARY_SMTP_ENABLED=1` | `private/logs/novice-secretary-mail-last.json` |

Tots tres carreguen el runtime privat abans dels flags, exigeixen PHPMailer i `SIF_NOTIFICATION_SMTP_ENABLED=1` derivat pel loader PAY d’un `SIF_DEV_SMTP_TEST_RECIPIENT` vàlid. Si hi ha política WEB carregada, `WEB_DEV_SMTP_MODE=redirect` i la mateixa bústia QA són obligatoris. Han de poder escriure el registre privat abans de reclamar una entrega. El nou `comvive-discount-validation-preflight.php` només inspecciona prerequisits; no substitueix una execució del worker ni transmet missatges.

Comprovar per separat les dues entregues i la seva acceptació SMTP. Un estat de cua PENDING o el resultat d’una validació no prova que s’hagi lliurat el correu. SENT agregat exigeix les dues entregues confirmades. Si una entrega ja és SENT, el reintent conserva aquella fila i prepara/repara només la que falta.

Un SENDING després de timeout/crash no es reenvia automàticament: cal conciliar-lo amb el servidor SMTP i el Message-ID estable. La cua documental pot apartar una font obsoleta de manera explícita i continuar amb el següent element; una avaria temporal d’infraestructura no es classifica com a font obsoleta.

## Evidència i estat

Els noms de les suites, resultats, hashes i límits consten a [descomptes-implementacio-2026-11-12.json](../05-proves-i-evidencies/INTRA-DEV/descomptes-implementacio-2026-11-12.json). Inclou proves reals dels serveis amb PDO sintètic, renderització/composició original, token PAY real en local, transport enregistrador sense xarxa, vista PHP + JS/DOM, revocació de permisos, reintents i guards de saldo.

**Implementació i proves locals no substitueixen:** execució de la migració a MySQL, transferència FTP, configuració efectiva dels crons, identificació de la matrícula real que faltava al llistat, ni dues acceptacions SMTP observades a Comvive. Aquests passos continuen pendents fins que hi hagi evidència de l’entorn.
