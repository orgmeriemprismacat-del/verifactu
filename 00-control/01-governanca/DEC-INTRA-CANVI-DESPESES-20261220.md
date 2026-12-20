# DEC-INTRA-CANVI-DESPESES-20261220 · UC071 / AL-011

**Data:** 20/12/2026. **Estat:** ACORDADA; implementació comercial candidata a #2205, no GO operatiu.

## Aprovació, motiu i abast

Meriem confirma «Acumular les despeses de gestió quan un mateix alumne fa diversos canvis de curs». També confirma separar l'anul·lació massiva (Estat de cursos CUR-010) del canvi ordinari. Aquesta decisió concreta l'aclariment de l'auditoria V9, no substitueix #2112 ni autoritza una nova política d'IVA, facturació o devolució.

Les despeses de gestió constitueixen un component de l'obligació comercial de la mateixa cadena d'inscripcions successives. Preservar cada import anterior i sumar només el nou import aplicat. Un canvi sense recàrrec conserva la despesa anterior; un ajust manual modifica exclusivament la nova despesa. No acumular totes les despeses del mateix DNI procedents de matrícules independents. L'import ja pagat es resta una sola vegada del total; cap saldo disponible ni moneder.

| Exemple en cèntims | Preu destí | Despesa anterior | Nova | Total | Pagat | Pendent / retorn |
| --- | ---: | ---: | ---: | ---: | ---: | --- |
| Primer canvi | 10000 | 0 | 1500 | 11500 | 8000 | 3500 pendent |
| Segon canvi, anterior totalment pagat | 10000 | 1500 | 1000 | 12500 | 11500 | 1000 pendent |
| Canvi següent gratuït | 10000 | 1500 | 0 | 11500 | 11500 | 0 |
| Segon canvi, part pagada | 10000 | 1500 | 1000 | 12500 | 6000 | 6500 pendent |
| Segon canvi, sense cobrament | 10000 | 1500 | 1000 | 12500 | 0 | 12500 pendent |
| Destí inferior | 8000 | 1500 | 1000 | 10500 | 11500 | 1000 excés, FAC044 si correspon |

Alternatives descartades: recalcular despeses anteriors amb tarifes vigents, sumar el preu A_PAGAR (que ja les incloïa) als recàrrecs, recuperar imports per DNI o per observació lliure, substituir la despesa anterior amb l'ajust manual, transferir dues vegades el mateix rebut. L'original escrivia el marcador DESPESES GESTIÓ i agregava A_PAGAR; si no hi ha composició acreditada del recàrrec històric, REVIEW i no deduir-lo de la tarifa actual ni posar-lo a zero.

## Implementació i proves

- Propietari WEB UC071: segueix només l'enllaç source/target de jornals COMPLETE, valida DNI, IDPAG, estat C, total, edició, hash i sol·licitud original; valida la cadena completa, límit, cicles i increment de cada pas. No efecte monetari ni nova taula.
- Ajust de tarifa/promo de destí a partir del preu del curs anterior sense fee. Total acumulat separat, coincidència JS/PHP, nova despesa distinta en previsualització i avís. En intenció confirmada, rerelectura sota lock WEB i persistència immutables de fee_prior i fee_increment; forma zero-fee prèvia preservada. Els intents antic no-zero sense desglossament no es reescriuen.
- 85 particions originals + 108 de despeses successives Node PASS. Tests PHP no-DB de cadena, integritat, repetició, casos pagats/parcials i correu candidats; PHP CLI no disponible. DOM/BD/HTTP NV.
- L'executor UC071 actual encara requereix fee=0; ni el writer monetari ni els propietaris fiscals de cobertura admeten automàticament la línia separada. No retirar aquest guard abans de connectar el contracte fiscal i comercial complet. No canvi al motor de diners, V5, Template.php o Consulta alumne general. No tornar a crear CUR-010 aquí. PENDENT VALIDACIÓ FISCAL per emissió/rectificació/cobertura de despeses, no una política fiscal nova. Sense merge, flags, migracions o desplegament.
