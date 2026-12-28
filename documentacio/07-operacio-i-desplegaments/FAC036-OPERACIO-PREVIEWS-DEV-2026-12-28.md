# DEV · retocs FAC036 d'operació i previsualització

## FTP (només INTRANET)
Promocionar de forma conjunta els quatre fitxers modificats, a les rutes equivalents del desplegament existent:

- `intranet/app/pages/facturacio-crear-factura-manual.php`
- `intranet/public/js/facturacio-crear-factura-manual.js`
- `intranet/public/css/facturacio-crear-factura-manual.css`
- `intranet/public/js/facturacio-analitzador-tpv.js`

Refrescar la memòria cau del navegador si cal. Cap SQL, fitxer PAY, secret, SMTP, cron ni flag canviat en aquest tall. Preservar el desplegament separat dels canvis anteriors.

## Comprovar a DEV
1. Amb una inscripció seleccionada, comprovar nom de curs, alumne, edició i dates, resum econòmic lateral i cerca/fitxa sota les dades; també vista estreta. En mode pendent, centre i espai del bloc UC004.
2. Amb una inscripció elegible i dades reals, previsualitzar factura independent i vinculada. Verificar línies i totals contra el PDF real del SIF; obrir i descarregar el mateix esborrany PDF; confirmar només amb les autoritzacions prèvies vigents. No considerar el resum una factura fiscal.
3. Revisar la mostra de correu en blanc, metadata A/còpia/assumpte, plantilla real inert, adjunt i firma. Comparar correu pagat/pendent i rectificatiu; cap enviament només per previsualitzar. Els passos i el resultat emès no han canviat.
4. Si hi ha un TPV anterior: obrir Analitzador, importar el CSV legítim corresponent, filtrar l'ordre. Si consten diners, usar el registre/recuperació del rebut real; si no consten, **no** inferir cancel·lació. Un operador autoritzat ha d'acreditar tancament irrevocable sense càrrec al banc, conservar-ne la prova i executar el circuit canònic de retirada UC112 quan sigui admissible. La CLI privada existent requereix l'operador del hosting (no invocació pública FTP); no marcar CANCELLED manualment per SQL. Després, torna a comprovar a Factura manual, sense reintroduir transferència. No tots els històrics són elegibles per a conciliació automàtica.
5. Validar l'ordre 625957097101 només quan hi hagi evidència real. Mentrestant, emprar una altra inscripció elegible sense conflicte per provar la resta del recorregut. No crear una matrícula ni rebut artificial per esquivar el guard.

Proves locals PASS: 15 suites Node, sintaxi dos JS i PHP 8.5 WASM. MySQL, E2E, SMTP, PDF real i aparença DEV no verificats.
