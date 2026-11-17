# Preparació PRE: fluxos DEV, dades PRE i correus als destinataris originals

Decisió: [DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01](../../00-control/01-governanca/DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01.md).
Base: `main@f494190f12b7027726d143bed3853678520e4786`.
Reconciliada amb `main@7366a68bbacbf94f052ad44bccc77b0cc9d22ffa`: es conserva
el nou cron AEAT de lots de 20 amb el seu gate propi, sense habilitar-lo en PRE.

## Resultat preparat

PRE conserva `SIF_ENV=preproduction`. Les barreres de desplegament DEV dels
fluxos funcionals s'amplien a PRE i continuen comprovant les BDs i els dominis
del mateix entorn. Es preserven les regles funcionals/fiscals, els tokens,
els permisos, els locks, les transaccions i la idempotència.

| Host | BD | Configuració de referència |
| --- | --- | --- |
| `web-pre.prisma.cat` | `web_pre` | [WEB PRE](../../web/private/config/preproduction.runtime-secrets.example.ini) |
| `pay-pre.prisma.cat` | `sif_pre`, lectors `web_pre`/`intra_pre` | [PAY/SIF PRE](../../sif/config/environments/preproduction.runtime-secrets.example.ini) |
| `intranet-pre.prisma.cat` | `intra_pre`, lector `web_pre` | [INTRANET PRE](../../intranet/config/preproduction.runtime.example.ini) |

Són plantilles, no la configuració efectiva del hosting. Cada host manté el
seu fitxer privat fora del DocumentRoot. Substituir els placeholders amb
credencials PRE pròpies i editar les claus existents: no concatenar fitxers
amb claus duplicades. Les variables ja definides pel procés PHP prevalen;
retirar una definició DEV incompatible abans d'instal·lar el runtime PRE.

## Configuració i dades

1. Verificar el DocumentRoot i les rutes privades de cadascun dels tres hosts.
   No deduir la ruta física PRE de la de DEV. `SIF_PAY_WEB_ROOT` apunta a la
   còpia privada revisada de checkout del PAY PRE, fora de `public/`.
2. Contrastar les taules/migracions de `sif_pre`, `web_pre` i `intra_pre` amb
   les fonts d'aquesta candidata i els fluxos que s'habiliten. No copiar-hi
   registres de PROD ni donar per aplicada una migració perquè existeix a Git.
3. Configurar credencials separades per esquema/lector/escriptor. Els writers
   especialitzats continuen exigint el seu usuari i els permisos mínims.
4. WEB i PAY comparteixen les claus HMAC del mateix PRE quan el protocol ho
   requereix. No reutilitzar claus DEV/PROD. La gestió de sessió, CSRF i la
   comprovació de rols es mantenen; la paritat d'entorn no concedeix rols.
5. INTRANET conserva la comprovació de fonts preparades. La plantilla inclou
   els pins del codi revisat: contrastar-los amb els bytes instal·lats. Un pin
   de la candidata no acredita que el servidor ja contingui aquests fitxers.

Les flags amb noms històrics `*_DEV_ENABLED` es poden configurar independentment
al runtime PRE dels fluxos ampliats. No s'apliquen a PROD per ser presents a PRE.
Els gates de cutover, drenatge legacy i qualificació fiscal continuen vigents;
la configuració de cada flux ha de correspondre al seu estat real.

## Correu

- WEB PRE utilitza les identitats originals de `web_pre.params` i els
  destinataris originals de cada plantilla, també en Contacte. No necessita
  `WEB_DEV_SMTP_MODE` ni `WEB_DEV_SMTP_TEST_RECIPIENT`.
- L'OTP CURS/PACK/GRUP utilitza el contacte autoritzat del mateix PRE. La
  destinació persistida i emmascarada és aquesta adreça, no la bústia QA.
- PAY PRE llegeix `autentificacioPagament` o `autentificacioSecretaria` de
  `web_pre.params` en els mateixos serveis que DEV. Cada perfil ha de tenir
  una única fila activa vàlida. Altres workers que ja consumien `SIF_SMTP_*`
  continuen exigint el seu perfil privat explícit.
- Els workers de notificació continuen requerint `SIF_NOTIFICATION_SMTP_ENABLED=1`
  i les flags particulars. La flag històrica `SIF_NOTIFICATION_ALLOW_PRODUCTION=1`
  també autoritza PRE en el contracte existent: en aquesta plantilla és pròpia
  del host PRE i no habilita AEAT ni un host productiu.
- Els avisos addicionals i denegats conserven el seu cutoff temporal i les
  flags d'enqueue/SMTP separades. No habilitar un backfill d'enviaments antics
  per completar una prova. `SENDING`/acceptació incerta requereix revisió i no
  es reenvia automàticament.

DEV conserva la seva redirecció QA. Les proves locals d'aquesta preparació
capturen missatges amb un callback; no contacten cap destinatari real.

## Banc, AEAT i verificació

PRE utilitza la passarel·la Redsys sandbox i `SIF_AEAT_MODE=test`. No hereta
l'excepció diagnòstica LIVE de DEV. La plantilla del worker AEAT PRE és de
proves; els controls de certificat, emissor, endpoint i evidències segueixen
actius. El migrador general ja admet PRE i continua rebutjant PROD.

Comprovacions locals de la candidata:

```sh
php sif/tests/preproduction-runtime-mail-no-db.php
php web/tests/preproduction-private-bootstrap-no-db.php
```

Abans de fer servir el hosting: verificar la càrrega del runtime, la identitat
de les tres BDs, les migracions necessàries i un recorregut WEB → PAY → retorn
amb dades PRE. Contrastar cada tipus de correu amb el seu destinatari i
l'acceptació del transport; SMTP acceptat no acredita entrega a la safata.
No repetir matrícules o cobraments per comprovar un correu.

## Estat i límits d'evidència

La PR concreta els resultats locals, la comparació amb la base i els fitxers
privats sincronitzats. La preparació de codi i plantilles no constitueix una
verificació del hosting: aquesta tasca no disposa de les connexions privades
PRE, no ha migrat cap BD, no ha enviat correus reals ni ha fet FTP.

## Evidència local del 17/11/2026

PHP 8.4 amb `pdo_mysql`/`mysqli`, dins un contenidor sense xarxa. Les PDO i
la captura de correu són sintètiques: no hi ha MySQL ni SMTP real.

| Comprovació | Resultat |
| --- | --- |
| `php sif/tests/preproduction-runtime-mail-no-db.php` | 71 comprovacions correctes |
| `php web/tests/preproduction-private-bootstrap-no-db.php` | 17 comprovacions correctes |
| `php sif/tests/run-uc130-checkout-launch-pure.php` | 28 comprovacions correctes; DEV/PRE, sandbox i rebuig d’orígens creuats |
| `node sif/tests/pay-course-return-private-mirror-no-db.cjs` | 5 miralls, 20 comprovacions correctes |
| PHP `TOKEN_PARSE`, tots els PHP modificats/nous | 270 fitxers, cap error de sintaxi |
| `PayReleaseIntegrity::inspect` sobre el checkout privat | 957 fitxers, cap hash divergent ni fitxer inesperat |
| `PayCheckoutIncludeAudit::inspect` sobre tot el checkout | 721 PHP, cap include literal absent; 17 imports dinàmics pendents |
| Bateria dirigida de regressió | 107/119 runners correctes; 12 fallades també reproduïdes a la base |

Les 12 fallades preexistents són:

- `sif/tests/run-uc020b-projection-finalizer-fakepdo.php`
- `sif/tests/run-uc020b-projection-reconfirmation-fakepdo.php`
- `sif/tests/run-uc020b-projection-journal-fakepdo.php`
- `sif/tests/run-uc019-supplemental-pure.php`
- `sif/tests/run-uc088-recipient-notification-no-db.php`
- `sif/tests/run-uc020b-neutral-notification-plan-pure.php`
- `sif/tests/run-uc020b-web-commercial-stager-fakepdo.php`
- `sif/tests/run-uc088-group-consent-boundary-no-db.php`
- `sif/tests/run-uc020b-factory-flow-fakepdo.php`
- `sif/tests/run-uc019-secretaria-payment-access-no-db.php`
- `sif/tests/run-uc020b-neutral-notification-outbox-fakepdo.php`
- `intranet/tests/test-uc076-identity-environments.php`

Comparació feta contra `main@f494190f12b7027726d143bed3853678520e4786` amb
el mateix PHP. Els errors corresponen a fixtures SQL/autoload, contractes de
prova desfasats, un path de handoff i el runner que exigeix `php -n`; no es
presenta aquesta bateria com una suite completament verda. Els dos runners
UC088 modificats ara comproven que PRE està admès i PROD continua exclòs.

Regressions addicionals: UC111 recovery **23** correctes, guàrdia de destinatari
UC111 correcta, destinació interna UC111 **7** correctes, runtime UC130 **5**
correctes amb `UC130_TEST_OWNER_ROOT` apuntant al checkout candidat, preflight
d’esquema UC118 **6** correctes i diagnòstic UC107 **65** correctes.
El test antic `web/tests/uc118_group_contact_document_no_db.php` també falla
a la base: compara arrays amb ordre de claus diferent; no es modifica el
contracte documental per satisfer-lo.

El wrapper antic `inspect-web-pay-release.php` rebutja a la base l’entrada
`js1619773569/pay-billing-confirmation-shell.js` del seu propi manifest.
L’auditoria directa de la classe és una evidència de dependències literals,
no una substitució d’aquest gate ni dels 17 imports dinàmics pendents.

## Procedència del checkout privat

S’han reconciliat selectivament 43 fonts WEB modificades amb les seves còpies
PAY, conservant les 15 variants privades preexistents. El manifest conserva
l’ordre original i els hashes corresponen als bytes versionats reals;
`environment: development` és metadata històrica de l’artefacte, no el runtime
PRE, que prové de la configuració privada SIF. No s’ha copiat `codi-drive/`.

Dependències absents restaurades individualment:

| Origen revisat | Destí sota `sif/private/checkout-release/` | Blob d’origen |
| --- | --- | --- |
| `web/app/inc/Uc107CourseFailureDiagnostic.php` | `inc/Uc107CourseFailureDiagnostic.php` | `ac43e80ac924d5e458d19037d0ef756b5d6597fc` |
| `web/app/inc/Uc118GroupContactDocument.php` | `inc/Uc118GroupContactDocument.php` | `ab387e23e53c0b50a38e13a38af5c5e70e01a391` |
| `web/app/inc/Uc118GroupContactSchemaGuard.php` | `inc/Uc118GroupContactSchemaGuard.php` | `7f85d0454ac1f8d093edde213556eeb6a05d01a5` |
| `sif/vendor/phpmailer/src/Exception.php` | `vendor/phpmailer/src/Exception.php` | `c8a21423e9355d07cf7acdbc23353790c2ca356c` |

PHPMailer correspon a la versió 7.1.1 ja present al paquet; només es normalitza
CRLF a LF en restaurar `Exception.php`. També s’inventaria el helper UC020b que
ja era versionat però absent del manifest. Les dependències revisades no
modifiquen regles de negoci. Es corregeix l’escapatge PHP del JSON path
`"INSC CURS"` a `CourseLegacyNoticeOutboxPlanner`, que ja tenia un error de
sintaxi a la base i impedia utilitzar el planificador.


[Resultats per runner i referència del codi provat](../05-proves-i-evidencies/PRE-NATIVE-2026-11-17.json).
Després de reconciliar l’últim `main`, s’han repetit els 119 runners sense
fallades noves, el bootstrap PRE i els miralls. Les tres proves offline del
nou lot AEAT també passen: política **20**, contracte **16**, XSD/resposta **14**.
El cron opcional manté el seu gate propi; no s’habilita des d’aquesta candidata PRE.
