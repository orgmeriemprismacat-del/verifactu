# Pantalla comuna — entrada al consumidor canònic UC076

**Origen:** continuació expressa «continua» de l'encàrrec d'implementar UC076,
després d'identificar-ne l'entrada comuna com a pendent. Es materialitza el
criteri de reutilització de `DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01`,
sense canviar causes, rols, regla fiscal o abast acadèmic/econòmic.

**Base d'aquest front:** #1333 `c98f7388d4f7d4d823066f674ad9b86e7502d0c6`.
**Suport propietari UC076:** #1316, delta sobre `95cbe982273449fad9feeb3d1899cfe43be3547d`.
**Composició prevista:** mateixa #1332, preservant main
`cf062bcf0260d551f0c0f2d6dfd4471adfbc718c`. No es crea una pantalla o executor
competidor; es modifiquen els punts d'enllaç d'aquesta mateixa PR.

## Contracte i recorregut implementats

1. GET `factura-tractament.php` conserva els seus gates i consulta. Si la flag
   existent `SIF_UC076_INTRANET_ENABLED` és 1, exigeix l'asset UC076 i el helper
   CSRF, genera token `uc076_entry` i exposa l'entrada. OFF no carrega l'asset.
2. Després d'una consulta autoritzada, el renderer munta
   `Uc076InvoiceSelection` amb el UUID actual i el token de propòsit. No fa
   peticions fins que l'usuari demana revisar la subsanació del registre.
3. El mòdul propietari #1316 envia POST JSON amb només UUID a
   `/ajax/alumnes/uc076-invoice-selection.php`. Aquest adaptador rellegeix la
   factura al SIF i revalida actor/lectura/edició/rol/origen/CSRF abans de crear
   un context temporal de sessió. Una execució comuna UNKNOWN de la mateixa
   factura i actor impedeix la selecció abans de consultar el SIF.
4. La navegació és POST a `/uc076-registre-subsanacio.php`, només amb context
   opac i CSRF; URL sense UUID o fets. La pàgina resol la mateixa sessió/actor,
   mostra la factura verificada i vincula `prepare` a aquella identitat.
5. Preview, confirmació humana, execució i recuperació continuen al contracte
   canònic UC074/076 ja existent, amb font immutable, guard de drift i únic writer.

La variant és registre incorrecte sobre factura immutable correcta. El SIF
valida la modalitat i la causa declarades; la pantalla comuna no les infereix
ni crea un JSON d'aprovació. Consultar/seleccionar no crea un registre, factura,
devolució, document, matrícula o correu.

## Preservació, errors i lifecycle

`invoice-treatment-workflow.js` exposa `canLeave()`: bloqueja el canvi de circuit
mentre és ocupat o hi ha incertesa de confirmació. Aquest marcador de navegació
no s'esborra editant o descartant fets locals; s'allibera amb resultat fiscal
correlacionat COMMITTED. No es reimplementa la seva proposta/execució UC005.
Una manca del context UC005 de només lectura no bloqueja la via UC076 independent.

Els fets locals requereixen confirmació de descart abans del traspàs. Després
de resposta correcta es desactiva l'avís d'unload perquè l'usuari no hagi de
confirmar dues vegades. Canviar/netejar factura destrueix el controlador de
selecció, avorta la petició i ignora qualsevol resposta antiga.

La regressió conjunta PHP/Chromium ha reproduït un marcador dirty fals en
buidar els fets: el callback UC005 marcava sempre true i impedia la consulta
vinculada sense diàleg. Es calcula ara amb els fets i els camps de destinatari
realment diferents del valor inicial. No elimina el marcador independent
d'incertesa ni la proposta/auditoria del servidor.

La CSP només canvia `form-action 'none'` per `form-action 'self'` per permetre
el POST local. Es conserven scripts/connect/default/frame restrictions.
La lectura d'un token al frontend no concedeix rol fiscal; el backend el revalida.

Els fitxers d'aquest delta són la pàgina, renderer, guard de navegació UC005,
proves i documentació. Els nous adaptador/helper/asset UC076 tenen un únic
propietari a #1316 i s'han de consolidar amb les seves dependències; no s'han
copiat codi-drive/original ni secrets. No canvia cap flag efectiu.

## Proves i límits

Executades localment sobre els deltes conjunts: helper/selecció fins a
serveis SIF reals amb SQLite en memòria; HTTP PHP real loopback amb sessió,
origen, CSRF i rols sobre dobles d'autenticació/SIF; Chromium real amb HTTP
sintètic que comprova POST sense dades a URL, descart, canvi de factura i
resposta tardana. Regressions de consulta comuna i workflow UC005 preservades.
Els SHA, ordres, comptadors finals i logs són a la composició de #1332.

**SUPERADA PARCIALMENT** la manca d'entrada UC076 per a aquesta variant quan
els dos deltes són presents. La resta de tractaments UC074, el productor
de destinatari #1296 i el canal PRE/PROD conserven els seus fronts/estats;
no es declara completa tota la pantalla fiscal. Hosting, permisos/DB reals,
HMAC entre servidors, AEAT, PDF/SMTP i gate #1309 continuen ajornats. Cap merge,
activació, BD, FTP o desplegament.

[Contracte propietari complet UC076](https://github.com/orgmeriemprismacat-del/verifactu/blob/feat/uc074-fiscal-record-approval-boundary-20261024/documentacio/04-casos-us/UC-076/08-entrada-comuna-2026-10-26.md).

## Reconciliació amb el front concurrent

Revisat #1333 `3278c3e854edbda0258063f21e18cfb0b0f4a031`, publicat durant
aquesta continuació. Es preserven el context de rectificació ja aprovada,
les seves proves i el guard de respostes de components retirats. El càlcul dirty
es conserva del propietari, que ha corregit la mateixa regressió en paral·lel;
no es duplica. Només s’hi afegeixen el guard de navegació incerta i el traspàs
UC076. El productor corresponent continua a #1296 (nou head observat
`a00494e5add99ebae0158dedba7fb972e7f64c55`), no integrat aquí.
