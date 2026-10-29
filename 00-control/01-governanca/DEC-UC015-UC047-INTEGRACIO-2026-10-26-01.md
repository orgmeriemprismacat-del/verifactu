# DEC-UC015-UC047-INTEGRACIO-2026-10-26-01 — integració del PACK amb postcommit

**Estat:** ACORDADA per la responsable, 26/10/2026.

## Origen i abast de l'aprovació

Després de la implementació i proves locals, la responsable pregunta què falta
per tancar UC-015. La resposta proposa revisar i fusionar #946 i #1311 a main,
validar el recorregut i la recuperació a DEV, i registrar l'acceptació. Respon
expressament **«fes»**. Autoritza aquests treballs; la fusió queda condicionada
al resultat de la revisió i a les regles ordinàries de GitHub, sense bypass.

SUPERADA només la limitació anterior de deixar #946/#1311 en DRAFT sense
integrar. No es modifica cap regla fiscal, comercial, de destinatari, SMTP o
fraccionament ni es declara aprovada la fiscalitat de les variants excloses.
El perímetre certificable és **PACK íntegre d'un únic receptor fiscal** i la
seva dependència postcommit UC-047. No es tanca tota la UC-015 per inferència.

## Motiu, alternativa i traçabilitat

Els pendents de codi de checkout complet i reconciliació UC-047 ja tenen
implementació i evidència local: #1311 codi conjunt 90b64e1c61eb4a350d51db946de41c888a8ae987,
#946 codi aacbca8937fb670bf51aaca589b67f6de78a4ab8, main revisat
46da43261aa29de0360ac4d99bf7830c6a7c5e6a. Es descarta mantenir el codi
indefinidament només en branca després de l'encàrrec d'integració, així com
copiar la branca antiga #946 sense reconciliar o importar #1099 sencera.

Revisió: OFF manté la projecció legacy; ON exigeix SIF compromès i writer WEB
separat, journal i una sola projecció. Es preserven UC130/DS_ORDER, USOC i
l'auditoria CLI. No es modifica original/ ni codi-drive/.

Proves natives: gate complet UC015 57/57 (13 controls, 28 lints, 16 scripts),
builder estricte real amb ambdós inspectors PHP i 2.752 fitxers; UC047 247
contractes core i runner offline ampliat PASS. Evidència al dossier UC015 i
[UC047/26](../../documentacio/04-casos-us/UC-047/26-main-reconciliat-checkout-complet-2026-10-26.md).
CI remot consultat: jobs UC047 dels runs 40401778572 i 40401780355 en failure
sense passos ni logs; no és un PASS remot ni prova d'error funcional.

## Acceptació d'entorn i estats separats

DOCUMENTAT i IMPLEMENTAT en candidates; PROVAT LOCALMENT segons evidències;
la integració a main s'ha de confirmar amb el SHA real de cada fusió.
VERIFICAT AL HOSTING / DESPLEGAT: NO.

La validació DEV sol·licitada requereix configuració i accessos d'entorn.
L'entorn cloud d'aquesta sessió no té secrets ni variables d'accés configurades;
la política de xarxa restrictiva no inclou web-dev.prisma.cat ni
pay-dev.prisma.cat i no té permisos TCP/VPN per a MySQL. Aquest és un bloqueig
material d'execució, no una denegació d'autorització ni una prova superada.
No s'inventen credencials ni s'eludeix la política. Redsys TEST, SMTP, MySQL8,
PDF/QR i E2E DEV només es poden acreditar després d'execució real amb accessos.
No s'executen cobraments productius, FTP, DDL de hosting, AEAT real ni activació
operativa de flags com a conseqüència de la fusió.


## Reconciliació immediata abans del merge

GitHub ha rebutjat l'intent inicial de #946 amb 405 «Pull Request has merge
conflicts»: main havia avançat a e82db51f2 (integració UC020/#1317) mentre es
preparava l'operació. No és un rebuig d'aprovació ni un bypass pendent.
S'incorpora el nou main a la candidata; únic conflicte al registre de decisions,
resolt per unió de les dues entrades. Codi UC047 propi preservat i regressions
reexecutades. El gate PACK es revalida també amb els nous serveis UC020.


## Resultat verificat de la instrucció

GitHub ha confirmat merged=true per #946 (`bf529eff422da73372b4441a9e2944f9456cd4b8`)
i #1311 (`df6aebefdbb94ec62f85b9a6c2bb49212a71b026`). Reexecució sobre aquest
main: UC015 57/57 + builder estricte/2 inspectors/2.810 fitxers PASS; UC047
247 contractes core i runner offline PASS. [Tancament de desenvolupament del
subcas i matriu d'acceptació DEV](../../documentacio/04-casos-us/UC-015/2026-10-26-tancament-desenvolupament-i-acceptacio-dev.md).
Integració completada; verificació de hosting, acceptació DEV i desplegament
continuen no executats pel bloqueig material d'accés descrit, sense activació.
