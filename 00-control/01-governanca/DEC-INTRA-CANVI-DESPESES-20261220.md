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


### Continuació UC071: despeses íntegrament cobertes (candidata DEV)

- La matrícula staged de destí incorpora el total comercial (curs + despeses anteriors + increment nou); les dues components estan vinculades a la preparació i a la decisió signada, amb verificació de l'historial sota lock WEB, i al resultat terminal i els avisos. Recuperar la mateixa operació no torna a carregar despeses.
- Per a la substitució F1/A ja emesa pel circuit fiscal controlat, `manual_fiscal_resolution` vincula també `source_fee_line_id` (null únicament sense despesa anterior) i `destination_fee_line_id`. UC071 verifica explícitament els imports de curs i despeses en línies separades, titular, relacions, evidència UC074/UC005 i manifest monetari sota transacció. No genera ni classifica documents fiscals, no altera el motor de diners ni crea saldo disponible.
- Matriu d'efectes candidats: 100 € pagats → curs 90 € + increment 10 €: traspàs 100 €; segon canvi curs 80 € + 10 € anteriors + 10 € nous: traspàs 100 €; curs 70 € + 20 € acumulats: traspàs 90 € i reserva exclusiva de 10 € en el cas FAC044 original (decisió pendent o devolució total, no retorn bancari confirmat). Si el pagat no cobreix tot el nou total, manca factura prèvia compatible, manca prova signada o hi ha repartiment fiscal ambigu, continua REVIEW sense efecte monetari. Les despeses amb cobrament pendent, factura no emesa, fraccions complexes i altres supòsits fiscals requereixen completar l'adaptació propietària. PENDENT VALIDACIÓ FISCAL.
- Proves candidates actualitzades per a partició, imports, prova de línies, preparació, tancament, correu i projecció final; Node 85 + 108 + 10 PASS; sintaxi JS PASS; build privat 17 fitxers PASS. PHP, DOM real, MySQL, PAY/SMTP/Moodle i integració operativa NV. Gates sense canvis, NO GO, sense desplegament ni migracions.


### 21/12/2026 — Cobrament pendent amb despeses íntegrament cobertes pel traspàs (candidata DEV)

- Extensió tècnica estricta dels acords DEC-INTRA-CANVI-PAY-20261220 i DEC-INTRA-CANVI-DESPESES-20261220, no nova regla d'imputació o IVA. Si existeix F1/A de substitució íntegra emesa abans de cobrament, amb claim UC004 real i una línia de curs vinculada més la línia separada de despeses sense doble atribució a la matrícula, la resolució fiscal independent signada pot acreditar `fee_transfer_cents` igual a les despeses acumulades. Aquesta prova és **obligatòria només quan queda deute**, no es pressuposa una prioritat de cobrament. El pagat a origen ha de cobrir totes les despeses i ser estrictament inferior al total de destí. No inventar factures, claims, rebuts o repartiment fiscal.
- Verificació a UC071 abans del marcador NEW i abans del traspàs: titular, UC074/UC005, document emès, claim, línies, absència de document aliè/rectificació i reserva exacta. La preparació WEB desa preu complet, pagat real i despeses anteriors/noves. En canvis successius amb despeses anteriors, ara només s'admet l'origen íntegrament pagat en aquest àmbit; no es pressuposa la cobertura d'una fracció antiga.
- Reconeixement de la prova immutable UC071 en PAY: preflight d'invitació-ordre, cobertura prèvia, planner compartit checkout/callback i comprovació de la línia a l'assignador CURS. Només s'omet la regla de forma 'un producte positiu + descomptes' quan el propietari UC071 verifica explícitament les dues línies i el pendent és només del curs. L'assignador canònic continua fent el mateix write, amb el mateix IDPAG, UUID de pagament, línia de curs i clau idempotent. Verifica el mapa complet de cobraments directes contra les assignacions reals i contra el deute de destí abans de confirmar el nou rebut (o replay). No es modifiquen motor compartit, V5 ni emissor fiscal.
- Exemples candidats: 80 € pagats, destí 100 € + 15 € despeses, total 115 € → traspàs 80 € (inclou 15 € de despeses acreditades), pendent 35 € de curs, PAY 35 € o 20 + 15 €, cap nou F1. Segon canvi: 100 € pagats, destí 100 € + 20 € acumulats → pendent 20 €, si tots els requisits fiscals i de titularitat es compleixen. Casos íntegrament coberts i FAC044 exacta preservats. Correu/avís de pagament conserva preu, despeses i pendent exactes. Sense consentiment nou.
- REVIEW si les despeses no han estat íntegrament cobertes pel traspàs, no hi ha claim UC004 o factura compatible, hi ha més documents, manca prova signada o cal assignar una fracció directament a una despesa. Inscripcions impagades amb despeses i fraccions fiscals mixtes continuen pendents; no relaxar controls ni fabricar una imputació. PENDENT VALIDACIÓ FISCAL. QA PHP/MySQL/HTTP/PAY real NV. 203 comprovacions de càlcul Node PASS, sintaxi JS PASS i build privat de 17 fitxers PASS. Tests PHP no-DB ampliats però no executats per manca d'intèrpret. NO GO; sense merge, migracions, flags ni desplegament.


### 21/12/2026 · DEC-INTRA-CANVI-COBRAMENT-DESPESES-20261221 — Curs primer, despeses dins el pendent

**ACORDADA expressament per Meriem:** «elsdiners ess mantenen pel curs i despres que es pagui el que queda inclos les despes de gestio». Motiu: no exigir el cobrament previ de totes les despeses per fer el canvi. Abast UC071 comercial transitori DEV i lectura de cobrament PAY; no política d'IVA ni autorització d'emissió fiscal. **SUPERADA PER aquesta decisió** la limitació anterior de cobertura íntegra de despeses amb el traspàs per a operacions noves parcials; els intents V1 ja registrats es recuperen amb la seva evidència original.

- Preu curs + despeses acumulades = obligació total. El traspàs conserva el rebut original, la seva titularitat i IDPAG; primer cobreix comercialment el curs i només l'excés fins al total cobreix despeses. Pendent = total − import traspassat. No moneder, nou cobrament fictici ni doble assignació. Alternatives descartades: carregar despeses primer obligatòriament, repartir proporcionalment, inventar cobrament o esborrar despeses anteriors.
- Candidata: preparació admet qualsevol import positiu acreditat, encara que sigui menor que la despesa; nou efecte parcial exigeix el contracte signat UC071_MANUAL_FISCAL_RESOLUTION_V2 i fee_transfer_cents = max(0, pagat − preu curs). Manté UC074/UC005, F1/A prèvia de destí, claim UC004, dues línies separades, titularitat i segell de transferència. V1 no permet nous efectes parcials; recuperació immutable preservada.
- PAY: cobrament del pendent en la mateixa F1 completa, amb assignació monetària a la factura i un únic lot per rebut, ancorat a la línia vinculada a la matrícula (ancoratge de procedència, no imputació fiscal per línia). Es limita pel total i el deute real, amb prova UC071, import i IDPAG exactes; no s'escriu una segona assignació ni es canvia el writer compartit. Les dues línies de factura continuen separades. PENDENT VALIDACIÓ FISCAL d'aquest contracte de cobertura, especialment cobraments amb components mixtos.
- Canvi successiu amb origen parcial: segell FLOW, ACK monetari/acadèmic/comunicacions i F1 del predecessor; revalida despeses acumulades i rebuts directes exactes sense reobrir la factura ja rectificada, ni suposar que les despeses anteriors havien estat pagades. Repetir no suma res dues vegades.

| Preu destí | Despeses | Pagat | Pendent | Cas |
|---:|---:|---:|---:|---|
| 100 € | 15 € | 80 € | 35 € | 20 € curs + 15 € despesa |
| 100 € | 15 € | 10 € | 105 € | 90 € curs + 15 € despesa |
| 100 € | 15 € | 110 € | 5 € | només despesa restant |
| 95 € | 25 € (15 + 10) | 100 € | 20 € | segon canvi, 5 € de despesa ja coberta |
| 100 € | 15 € | 0 € | 115 € | càlcul correcte; execució sense cobrament amb despeses encara pendent |

**Estats:** DOCUMENTAT; IMPLEMENTAT candidat DEV per substitució amb F1/A i traspàs verificat positiu. Node 203 assercions de previsualització PASS, sintaxi JS PASS, inspecció lèxica PHP PASS (no equival a php -l); noves proves PHP no-DB de V2, continuïtat, rebuts, mails, preparació i fiscalitat no executades (PHP CLI absent). Pendent contracte d'emissió per impagades amb despeses, documents múltiples/fraccions emeses, emissors independents de prova, QA PHP/BD/HTTP/PAY i validació fiscal. No es declara operatiu ni complet; flags sense canvis, sense merge, migracions, desplegament o cobrament.

### Continuació: imputació comercial visible i supòsits sense cobrament ni despesa nova

- La distribució comercial del 21/12 (curs primer) es calcula també al modal: mostra pendent de curs i de despeses separats; la simulació de cobertura parcial no representa com a curs la part de la despesa comercial que ja estaria coberta. El lector SIF V2 reutilitza el mateix càlcul pur en cèntims, sense crear moviments, assignacions fiscals, ni modificar el contracte del writer. V1 immutable es manté. Sense factura i amb recàrrec positiu, el modal no promet una emissió automàtica: la classificació fiscal de la despesa continua PENDENT VALIDACIÓ FISCAL.
- Execució unpaid sense diners ni despeses: el tipus 4 amb exempció justificada a 0 € passa pel mateix propietari que els tipus 0–3; el guard torna a recalcular la tarifa i les despeses des del contracte immutable, i no permet eliminar despeses acumulades. Empremta de la sol·licitud vinculada a l'exempció; qualsevol fee positiu continua REVIEW. No és una nova regla de fiscalitat.
- Una matrícula marcada FRACCIONAT=1, però sense FRACCIO efectiva ni data o rebut, pot seguir el camí unpaid amb les verificacions SIF i WEB originals. El propietari verifica el valor brut FRACCIO buit/0 sota lock (no el text de la previsualització), conserva l'històric a l'origen, i prova destí amb FRACCIO=0, FRACCIONAT=0, PAGAMENT=0. Segueix la regla existent de no copiar l'històric al destí ni convertir un pla en pagament; no autoritza una nova política de calendari de fraccions. La nova obligació roman íntegrament pendent. Historial no buit/ambigu, factura emesa o cobrament acreditat continuen excloses d'aquest camí.
- Candidata DEV #2205: 294 assercions Node de càlcul/previsualització PASS; proves PHP no-DB de tipus 4, justificació, fracció buida, rejects i paritat de distribució afegides, no executades (PHP CLI absent). Guard privat all-channel continua obligatori. NO GO; no merge, flags, migracions, desplegament ni efecte real. No dona per implementada l'emissió d'una inscripció impagada amb recàrrec positiu, ni factures múltiples.

### Ratificació de la regla de factures · 21/12/2026

Meriem ratifica l'acord existent: «HAbiem dit de sembre fer la factura
rectficativa i una de nova amb l'import de despes de gestio.» Es manté,
quan hi ha factura anterior que cal substituir per un canvi amb despeses,
la rectificativa de l'original i la nova factura amb el curs i les
despeses acumulades separats. Els diners acreditats segueixen la regla
curs primer; al destí queda pendent el que falti incloses les despeses.
No es produeix una rectificativa de cap document inexistent: quan no hi ha
factura d'origen, cal connectar la nova factura desglossada pel circuit
fiscal propietari existent. No s'inventa un IVA, una nova imputació fiscal
per fracció, una factura d'origen ni un cobrament. La ratificació no fixa
un nou moment d'emissió si no hi ha document anterior. Queda pendent
d'implementació l'execució unpaid amb despesa positiva (amb factura
anterior i sense), incloent la cobertura del cobrament posterior de la
nova factura; no obrir PAY sense cobertura fiscal acreditada. No canviar
UC005/UC074, devolucions V5 ni el writer monetari per suplir aquesta prova.
