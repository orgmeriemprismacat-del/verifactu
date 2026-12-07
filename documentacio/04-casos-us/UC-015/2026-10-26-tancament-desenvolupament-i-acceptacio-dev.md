# UC-015 — tancament de desenvolupament del PACK íntegre, acceptació DEV pendent

**Tall verificat:** 26/10/2026, main `df6aebefdbb94ec62f85b9a6c2bb49212a71b026`.
**Perímetre:** compra PACK íntegre amb un únic receptor fiscal i dependència
postcommit UC-047. **DESENVOLUPAMENT D'AQUEST SUBCAS ACABAT I INTEGRAT A MAIN**
segons revisió estàtica i portes locals descrites aquí. **ACCEPTACIÓ FUNCIONAL
DEV PENDENT; NO DESPLEGAT. UC-015 GLOBAL NO TANCADA.**

## Integració i revisió

Autorització expressa «fes» registrada a
[DEC-UC015-UC047-INTEGRACIO-2026-10-26-01](../../../00-control/01-governanca/DEC-UC015-UC047-INTEGRACIO-2026-10-26-01.md).

- [#946](https://github.com/orgmeriemprismacat-del/verifactu/pull/946): fusionada amb
  SHA `bf529eff422da73372b4441a9e2944f9456cd4b8`.
- [#1311](https://github.com/orgmeriemprismacat-del/verifactu/pull/1311): fusionada amb
  SHA `df6aebefdbb94ec62f85b9a6c2bb49212a71b026`.

Fusions ordinàries de GitHub amb SHA de capçalera esperat, sense bypass. L'intent
inicial #946 va rebre 405 per conflicte amb el nou main UC020/#1317; incorporat
main e82db51f2, conservats els registres de decisions i unió additiva del manifest
PAY. No s'ha copiat #1099 en bloc ni alterat original/ o codi-drive/.

Revisió dels deltes: import PACK exacte, IDPAG persistent i tipat, RID/RH1,
confirmació fiscal i guards d'intenció, una sola projecció versionada ON,
comportament legacy OFF, writer separat i comprovació abans dels efectes WEB.
UC130/DS_ORDER, USOC i auditoria CLI preservats. Sense defectes de codi pendents
identificats dins aquest perímetre. El correu manual UC058/#1221 no és el
consumidor de les plantilles PACK i no s'ha importat per aquesta integració.

## Resultats reexecutats sobre el main fusionat

PHP 8.4.27 en contenidor sense xarxa i Node 24.19.0; checkout net.

| Control executat | Resultat |
|---|---|
| `node sif/tests/run-uc015-checkout-gates.cjs` | 57/57 PASS: 13 estructurals, 28 lints PHP, 16 scripts offline |
| Builder PAY real `--require-complete` | PASS; 2.810 fitxers, zero runtime absent, dos inspectors PHP PASS |
| `php sif/tests/run-uc047-offline.php` | PASS; inclou OFF/ON, preflight, journal i replay amb dobles locals |
| `php sif/tests/run-uc047-contracts-no-db.php` | 247 PASS / 0 FAIL |

[Evidència, blobs i hashes de logs](../../05-proves-i-evidencies/UC-015/2026-10-26-main-postmerge-acceptance.json)
· [sortida íntegra del gate](../../05-proves-i-evidencies/UC-015/2026-10-26-main-postmerge-checkout.log)
· [UC047 offline](../../05-proves-i-evidencies/UC-015/2026-10-26-main-postmerge-uc047-offline.log)
· [UC047 contractes](../../05-proves-i-evidencies/UC-015/2026-10-26-main-postmerge-uc047-contracts.log).
El paquet temporal generat s'ha eliminat en acabar. No és un desplegament.

CI remot consultat als HEAD previs: jobs UC047 dels runs 40401778572 i
40401780355 en failure sense passos/logs. No es presenta com a prova de codi
PASS ni s'atribueix una causa no acreditada. Les proves locals són evidència
independent; no certifiquen tot el repositori ni la fiscalitat d'altres variants.

## Acceptació DEV: controls concrets que continuen oberts

Tots els controls següents estan **NO EXECUTATS / BLOQUEJATS PER ACCÉS** en aquesta
sessió. No són manca d'autorització: la responsable ha encarregat continuar-los.

| Control pendent | Evidència d'acceptació necessària |
|---|---|
| Preflight només lectura de WEB/PAY DEV | Hashes desplegats, esquemes/índexs/engines, `PAGAMENT` per defecte, credencials separades i gates efectius; sense alterar DDL |
| Alta de PACK de dues o més inscripcions | Un IDPAG, RID/RH1 únics, suma i imports exactes, estat inicial sense pagament |
| WEB-DEV → PAY-DEV i confirmació | Receptor fiscal expressament confirmat, sessió/CSRF/nonce vàlids; errors negatius i privadesa de tokens/retorn |
| Redsys TEST → callback → worker | DS_ORDER únic, una sola F1 quan correspongui, un CHARGE, N assignacions, imports i receptor coherents |
| Doble clic/callback duplicat o tardà | Mateix resultat sense segona alta, CHARGE, factura o notificació |
| Tall abans/després del COMMIT i ACK perdut | Resultat incert en revisió; recuperació pel mateix request, sense reintent econòmic cec |
| Fallada postcommit WEB i reintent | SIF ja compromès, projecció/journal recuperables, cap marcador parcial presentat com a èxit |
| Notificació i document | Outbox/transport de prova traçables, sense duplicats, PDF correcte amb QR llegible; cap enviament a destinataris reals |
| Acceptació final | Logs/consultes/hashes sense secrets ni dades personals, resultat per cas i SHA/versió real desplegada |

No fer servir `TestDatabase::fresh()`/TRUNCATE sobre sif_dev, web_dev o cap BD
allotjada. Les proves destructives de concurrència requereixen fixtures dedicades
locals; les comprovacions del hosting segueixen el runbook d'entorn.

**Bloqueig acreditat:** environment_status informa zero secrets, zero variables
d'accés i cap identitat externa; política HTTP restrictiva sense web-dev.prisma.cat
ni pay-dev.prisma.cat, sense VPN o permisos TCP per MySQL. No s'ha intentat cap
connexió remota ni s'han llegit secrets de fitxers. Cal configurar accessos de
prova i hosts al gestor de l'entorn per completar aquesta fase, sense publicar
contrasenyes al xat o repositori.

## Abast restant de tota la UC-015

| Variant | Estat que es pot afirmar en aquest tall |
|---|---|
| PACK íntegre, receptor fiscal únic | Desenvolupament acabat/integrat; proves offline i paquet PASS; acceptació DEV pendent |
| Fraccions, cobertura mixta o F1 preexistent | Hi ha camins compartits sota gates; fora de la certificació d'aquest subcas, cal revisió i acceptació pròpies |
| Receptors fiscals diferents | Pagaments separats per receptor segons DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01; no s'autoritza un CHARGE multireceptor. Staging separat no certificat; guard 409 preservat |
| GRUP, REGAL i correu manual | Dependències compartides preservades, no es tanquen les UC propietàries per aquestes fusions |

Les matrius de 14/10 que descrivien un CHARGE amb diversos receptors són històric
superat per la decisió de 20/10 en aquest aspecte. Un bloqueig tècnic de variant
no és una exclusió comercial nova. No s'han activat flags, DDL, SMTP real,
pagaments, FTP, AEAT ni desplegament. [Seguiment d'acceptació #1300](https://github.com/orgmeriemprismacat-del/verifactu/issues/1300)
continua obert fins a evidència real de DEV; no marcar tota UC015 tancada.
