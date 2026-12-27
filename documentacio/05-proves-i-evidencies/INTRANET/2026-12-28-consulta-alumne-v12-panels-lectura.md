# Consulta alumne · pantalla principal V12 · panells de lectura (28/12/2026)

Base main: `b08b3dc4dfcce7914890a325d213408a111c5128`. Revisió incremental de #2463/#2468 i dels acords V12 documentats, captures i original versionat (`original/intranet/alumnes-mostrar-alumne.php`, `original/intranet/js/alumnes-mostrar-alumne.js`, `original/intranet/ajax/alumnes/mostrarInformacioUsuari.php`). No es disposa dels cinc HTML en aquesta sessió per comparar píxel a píxel.

| Origen/problema | Destí | Correcció / prioritat |
|---|---|---|
| UC111 Intranet obre directori físic SIF | Intranet + PAY propietari natiu | P1: mateix HMAC, acció exclusiva DEV de lectura FULL, matrícula/DNI verificats contra WEB del mateix entorn, sense dependència de SIF_APP_ROOT ni de decisions de Secretaria. |
| UC042 usa client global | Intranet, client acotat existent | P1: transport STUDENT_READ independent dels escriptors. |
| Panells de lectura amb retards, JSON incomplet o resposta antiga | JS UC111 i UC042 | P1: timeout 15s, cancel·lació/generació, reintents limitats a la fitxa activa, ancoratge i estructura de l'envelope; desconegut no equival a zero/buit. Projecció MINIMAL etiquetada. |
| Cards inconsistents en estat d'error | CSS principal i versions de fitxer | P2: títols i ordre estable, colors de V12, text llegible, accions accessibles, sense banner orfe. Inclou crèdits pendents de revisió retornats pel propietari. |

**Proves locals:** 21/21 suites Node de Consulta alumne (contractes estàtics i fixtures de resposta), incloses UC111 i UC042 (timeouts, retry, dades incompletes, projecció limitada, ancoratge diferent i zero real vs desconegut); test PHP CLI WASM de transport acotat/ACL i estructura del propietari PASS; sintaxi PHP dels 6 PHP modificats PASS. Proves de navegador opcionals intentades amb jQuery real: no executables perquè `/usr/lib/chromium/chromium` no existeix; no es qualifica com a error de l'app ni com a prova visual superada.

**Acceptació pendent en DEV:** desplegar conjuntament els bytes revisats d'Intranet i PAY; verificar amb sessió de QA autoritzada i els gates actuals, HMAC, ACL i bases del mateix entorn. Contrastar V12 en escriptori/mòbil amb dades de prova reals, consulta amb/ sense drets i moviments, identitat discrepant i permisos mínims. No es fa cap alta, emissió, baixada de curs, traspàs o modificació de drets. No hi ha cap flag nou o activat, ni migració, ni GO. Si els flags existents estan OFF es manté aquesta decisió.
