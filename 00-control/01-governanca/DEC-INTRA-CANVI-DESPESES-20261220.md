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

### Contrast dels acords originals (20/12/2026)

- [Pantalles originals, L165–177](../../documentacio-pendent-validacio/03-canvis-pendents/07-pantalles-intranet.md#L165-L177): despeses calculades automàticament, ajustables manualment; el llegat les agregava al total i el disseny SIF preveia una línia explícita quan es generés una nova factura o diferència.
- [Procediments originals, L398–405](../../documentacio-pendent-validacio/03-canvis-pendents/10-procediments-intranet-ecommerce.md#L398-L405): preu i despeses editables puntualment amb motiu. [UC073, L38–55](../../documentacio-pendent-validacio/07-uml-integrat/uc-073-documentar-ajust-descompte-despesa.md#L38-L55) distingeix aquest càrrec comercial d'un cost intern i no imposa una classificació fiscal automàtica.
- [#2177, rectificació del 15/12](https://github.com/orgmeriemprismacat-del/verifactu/issues/2177#issuecomment-7740713830) i [acord V9, #2007](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-CONSULTA-ALUMNE-CANVI-TRANSITORI-2007.md): mantenir factura a mateix preu segons criteri provisional; preu diferent amb cobertura afectada, R/F1 via circuit fiscal controlat; sense factura no inventar R; fraccions segons quantia facturable, no diners esperats. V9 mostra les despeses en línia separada de la nova factura completa, i el cas parcial indica que formen part del total comercial. No inferir què s'ha facturat de cada component en una fracció.
- Correcció candidata: motiu específic si l'operadora altera preu **o** noves despeses (també reducció/exempció), tant al servidor com al modal. Una sola justificació immutable en el draft existent, cap consentiment nou. Projecció de documents: si es desconeix la factura, no suposar rectificació; si existeix i el total coincideix però canvia la composició, revisar; si les despeses anteriors es mantenen, no presentar una falsa variació. Node 85 + 108 + 10 PASS; PHP i DOM NV. Aquest contrast no substitueix #2177 ni autoritza nova emissió o classificació d'IVA. El guard d'efectes amb despeses continua vigent.

### Continuació fiscal transitòria: preparació i resolució independent

Per a l'àmbit notificat de substitució d'una única factura F1/A, el permís signat de preparació pot declarar `fiscal_plan=MANUAL_REPLACEMENT`, `requires_invoice_scope=true`, `fiscal_resolved=false` i `fiscal_action=NONE`. Permet preparar la destinació sense diners. La resolució fiscal continua al circuit controlat UC074/UC005, no al motor UC071. L'aprovació final signada vincula també `manual_fiscal_resolution` (esquema UC071_MANUAL_FISCAL_RESOLUTION_V1, UUID de classificació, factura R, auditoria terminal i esdeveniment operacional), les dues factures de l'àmbit i el hash de preparació. UC071 comprova sota transacció SIF els documents, origen/destí, titular fiscal, imports, empremta canònica i evidència terminal abans de consumir NEW i novament abans del traspàs. No executar automàticament R ni F1, no substituir el circuit de validació fiscal, no atribuir un pagament inventat. Recuperació amb la decisió immutable; mai repetir una rectificació. Àmbits múltiples, parcials històrics i despeses amb línia separada encara no autoritzats per aquesta implementació.
