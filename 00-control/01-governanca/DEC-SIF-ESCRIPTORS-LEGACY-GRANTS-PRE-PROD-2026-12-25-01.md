# DEC-SIF-ESCRIPTORS-LEGACY-GRANTS-PRE-PROD-2026-12-25-01

**Decisió expressa de Meriem (25/12/2026):**

> doncs acaba de revisar i corregir tots els escriptors directes llegats de WEB, PAY i Intranet i els permisos de base de dades i integra-ho amb el main, mantenint el mode transitori i sense activar cap flag.

Mantenir la frontera de #2241; no desplegar ni canviar flags, grants reals, crons,
AEAT, QR, dades ni permisos efectius. Alternativa descartada: concedir UPDATE als
lectors compartits, executar revocacions massives o considerar un SQL regex una
autorització de base de dades. Els permisos són plantilles administratives
comentades i la inspecció és de només lectura.

## Inventari focal de codi i límits

| Front | Escriptor | Tractament |
|---|---|---|
| WEB/PAY checkout | web/public/realitzaPagamentAutomatic.php | CURS legacy ja tancat per la barrera #2241; revisar drenatge abans de qualificar |
| WEB/PAY checkout | web/public/realitzaPagamentRegalAutomatic.php, pagina_efectuar_pagament_regal_automatic.php | tancar callback antic amb 503 abans de mutar; 410 només amb drenatge anterior verificat; no ACK fictici |
| WEB/PAY Taller | realitzaPagamentTallerAutomatic.php, pagina_efectuar_pagament_taller_automatic.php | callback review-only; evitar nova comanda antigua sota fence |
| WEB packs/grups | realitzaPagamentGrupAutomatic.php | review-only; circuit SIF canonical |
| WEB/INTRA SQL | ConnexioBBDD.php, ConnexioBBDD_PreparedStatment.php, LegacyConnexioWeb.php | tripwire idèntic per sentències preparades antigues; factures/regal/pagaments i camps econòmics protegits; no és frontera de privilegis |
| INTRA Intranet.php | insertFactura, insertFacturaAut, updFactGenerada, updDadesFact, updPayInscr*, updInscAnulFact*, updDateInscr*, updFraccBD*, updFactInscr, updInscDadesPagInfo, updInscFacturaPrePag, updFactRegal, updValidDescByInscPreu | bloqueig si passen pel wrapper; operacions raw i triggers requereixen grants i inventari físic |
| INTRA | IntranetEqualPriceCourseChange, EnrollmentCancellationAcademicService, projecció econòmica del canvi dins Intranet.php | conservar propietaris SIF/locks; preparar credencials dedicades per als camps d'estat i la projecció abans de qualificar. No autoritzar el wrapper vell |
| WEB inscripcions i regal | UC108, UC107, UC020b, enviarInscripcioBescanvia.php, RegalCurs.php | no permetre INSERT econòmic antic via wrapper; les altes lícites necessiten un propietari/compte dedicat; el tripwire no és una implementació substitutiva d'aquestes altes |
| PAY connexions | ConnectionFactory::makeLegacy / makeLegacyIntranet | perfil lector SELECT només quan fence sol·licitat/qualificat; comprovar BD física i SHOW GRANTS |
| PAY UCS | Uc002WebPaymentProjectionRuntime, Uc023WebPaymentProjectionRuntime | perfil de projecció de pagament, compte propi; no permisos factures |
| PAY reclamacions | claim-payments/register.php | sessió separada de projecció, prova abans de l'operació, lease de deute original; no repetir cobrament per error postcommit |
| PAY Redsys | process-redsys-callback-queue.php, RedsysLegacySyncingProcessor | lector i projector separats; sense UC047, no permetre escriure relacions via compte de pagaments; recuperació original |
| PAY CLIs legacy | process-redsys-{course,gift,group,pack,usoc}.php | sota fence, utilitzar únicament cua original |
| PAY UC047 | Uc047LegacyWebWriterConnection | perfil exclusiu de resum i relació, PROD només fence qualificat |
| PAY UC019 | makeUsocSecretaryWriter | comprovar UPDATE exclusiu de 5 columnes USOC |
| PAY altres escriptors | UC116, UC020b, FAC044, UC047/altres migracions | conservar comptes i gates existents; verificar grants reals, escriptors raw i cobertura total abans de qualificar |

**NO-GO:** no es pot acreditar l'exhaustivitat de tots els escriptors raw, triggers,
procediments, accessos al hosting, o grants efectius només amb el repositori.
La comprovació restrictiva de SQL desactiva vies de reserva no qualificades
quan es demana el fence, incloses altes antigues que encara hagin d'usar un
propietari dedicat. L'alta acadèmica, descomptes i canvis de curs s'han d'acreditar
en PRE abans de retirar el compte ampli. La plantilla no s'aplica al hosting.
No activar cap flag ni retirar cap grant només per l'existència d'aquesta PR.

Proves previstes: lint, prova unitària de sintaxi SQL i grants, proves negatives
amb usuaris reals i sessions independents en una còpia aïllada, concurrència i
rollbacks; conservació del resultat fiscal original.
