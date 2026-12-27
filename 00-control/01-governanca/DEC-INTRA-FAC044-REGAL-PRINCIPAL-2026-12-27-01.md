# FAC044 · Principal del comprador REGAL · terminal de conciliació

27/12/2026 · Meriem autoritza completar codi i integrar amb main en mode transitori, sense activar cap flag. Increment parcial, NO GO operatiu. Decisions anteriors de REGAL, UC017/018, UC074/005 i FAC044 vigents. No es decideix fiscalitat nova.

## Abast i motiu

- El principal no és un lot de matrícula. El propietari candidat llegeix la compra comercial GIFT_PURCHASE PAID, el CHARGE Redsys original complet i exclusiu, l'assignació INVOICE_PAYMENT, el document F1 congelat, el dret GIFT i WEB del mateix entorn amb USAT buit. El dret ha d'estar ISSUED o ACTIVE, sense reserva, consum o cancel·lació. Es rebutgen altres rebuts, altres assignacions, lots, imports o titulars diferents.
- Només admet la rectificativa de diferències íntegra ja emesa per UC074/UC005 (F1 RECTIFIED, rectificativa ISSUED de total oposat, únic vincle invers, mateix titular fiscal, dues empremtes congelades i classificació/confirmació/esdeveniment operacional acreditats). Es comparteix la verificació nativa amb UC071 sense canviar-ne el contracte. No emet ni infereix la rectificativa.
- El context privat separa l'evidència del retorn del principal de la custòdia de duplicats/excessos. ACCOUNTED_GIFT_PRINCIPAL_RETURN exigeix dues signatures independents vigents del domini FAC044, mateixa empremta canònica de context, rebut, assignació, document original, rectificativa, classificació, dret, import íntegre, data i referència real única, retorn al comprador original i cancel·lació explícitament autoritzada del dret no consumit.
- El propietari amb gates DEV i fence transitori vigents, lock de rebut i transaccions separades de lectura WEB i escriptura SIF, registra REFUND/INVOICE_REFUND mitjançant PaymentService/claim, cancel·la el dret SIF amb compare-and-set, crea esdeveniment comercial CANCEL i crea expedient FAC044 COMPLETED amb imports autoritzat/confirmat iguals i reserva zero, ACL de consulta existent i cap lot. Tots els efectes SIF comparteixen commit. WEB USAT es llegeix, no s'escriu. El bescanvi WEB existent consulta i valida l'estat SIF, no es marca un regal anul·lat com a utilitzat artificialment. El reintent verifica el journal, l'assignació, el dret, la claim i la cadena fiscal sense tornar a registrar el moviment. El terminal no ordena un retorn bancari: concilia un retorn extern que ja ha estat realitzat. No envia correu ni crea document fiscal.
- Alternatives descartades: usar matrícula del beneficiari, cancel·lar dret consumit, deduir el retorn d'una coincidència d'import o emetre una rectificativa sense aprovació. Fluxos amb fraccions, retorn parcial o dret consumit/reservat mantenen revisió. No s'ha implementat preautorització del principal abans del retorn extern; exigeix el propietari/decisió independent corresponent.

## Composició privada candidata (OFF)

`php sif/scripts/reconcile-fac044-gift-principal.php --context DS_ORDER` llegeix context i empremta; `--preview DS_ORDER` revalida el parell sense escriure; `--apply DS_ORDER` registra només el retorn extern acreditat. El directori privat `sif/private/fac044-intake/gift-principal-disposition` reutilitza el format de pointer/parell/source SHA256 de custòdia; el parell no es pot reutilitzar en altres ordres o contextos. Cal provisionar independentment les dues signatures i el roster existent, no crear proves fictícies. El cron candidat `sif/scripts/cron/devolucions-conciliar-principal-regal.php` recorre pàgines de fins a 100 rebuts processats REGAL i només consumeix pointers expressament publicats; no s'ha programat ni habilitat. Les proves pures no acrediten permisos/dependències de hosting. 

## Evidència i límits

7 PHP lint PASS, prova pura de principal PASS, 14 grups de regressió FAC044 disposició i 14 comprovacions de handoff fiscal PASS. MySQL8/HTTP/concurrència i permisos reals NV. No canvi flags, DDL, ACL efectiva, runtime, desplegament, cron programat ni devolució real.

## Deute explícit

- REGAL: propietari d'autorització/reserva abans del retorn, devolució parcial, dret consumit/parcial o reservat, fraccions i nova rectificació especialitzada encara pendents. No donar per implementat el circuit complet.
- Custòdia CURS: saldos de múltiples F1 i traspassos previs exigeixen assignació per cobertura i línia, prova causal completa de traspassos i net WEB/SIF. El guard actual segueix restringit a una F1 amb saldo provat; no s'ha relaxat ni substituït.
- UC071: no emissió automàtica multiàmbit. Cal contracte fiscal per document, journal idempotent múltiple i integració amb UC074/UC005/issueInvoice; PENDENT VALIDACIÓ FISCAL. Només s'ha extret el verificador de classificació/confirmació compartit, sense ampliar l'àmbit de l'executor fiscal.
- QA física, hosting i migració separats, NO GO.
