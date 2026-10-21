# Decisions UC-088 — pagament conjunt, perímetre d'amics i venda històrica de llibres

> **RECTIFICACIÓ FUNCIONAL EXPLÍCITA APROVADA EL 20/10/2026 — SUPERADA PARCIALMENT PER [DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01](DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md):** el plantejament històric d'**un sol CHARGE per a factures amb receptors fiscals diferents** queda **SUPERAT**. La regla vigent estableix **un receptor fiscal confirmat per cada pagament**, encara que el mateix `IDPAG` inclogui diverses compres. Per a receptors diferents cal **separar/fraccionar els pagaments per receptor**. Aquest acord no imposa una única factura quan el receptor és comú, ni invalida fraccionament per imports, cobertura fiscal prèvia i reintents. La resta d'aquest document conserva el text històric amb la seva data; **no llegir-ne els paràgrafs «N receptors/1 CHARGE» com una autorització vigent**. Nova decisió registrada a la PR #961, pendent de merge; validació fiscal encara necessària.

> **Estat d'integració a main (17/10/2026):** acord funcional de 1 CHARGE/N factures documentat; #962 només inclou un guard fail-closed integrat. #856 i executor N F1/1 CHARGE pendents; la confirmació per inscripció i qualificació fiscal continuen PENDENT DE DECISIÓ / PENDENT VALIDACIÓ FISCAL. L'aparcament d'amics i la venda cessada de llibres no autoritzen eliminar històrics.


**Data de confirmació:** 16/10/2026. **Responsable que confirma:** responsable del projecte PrisMa, en el fil d'aclariment funcional de la UC-088, després de revisar la documentació de GitHub.  
**Estat:** tres aclariments funcionals aprovats o confirmats; **no** són autorització de desplegament, fusió o classificació fiscal automàtica.  
**Font anterior:** `DEC-FRAC-2026-10-11-01..06`, `DEC-INT-PACK-GRUP-2026-10-12-01` i el registre de decisions. **Baselines de contrast:** `main@ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1`; fitxa UC-088 històrica `ce69ae609e3b02d5c1a66b1b85d7c055742c97d0`; fitxa UC-098 històrica `9cdbd0245b0f438bbe2e47ff1b78312a42941edb`. La PR #932 és documentació i prova en branca, no és `main`.

## DEC-UC088-PAGAMENT-CONJUNT-MULTIRECEPTOR-2026-10-16-01

- **Estat de decisió:** **ACORDADA FUNCIONALMENT**, **PENDENT VALIDACIÓ FISCAL** per a cada classe de receptor/servei.
- **Confirmació:** davant l'exemple «un cobrament de 200 € cobreix dues inscripcions amb receptors fiscals diferents; dues factures de 100 € i dues assignacions, un únic cobrament real», la responsable respon «em sembla bé».
- **Problema:** el nombre de pagaments o el sol `IDPAG` no determina el nombre de factures. Un pagador extern pot cobrir diverses obligacions amb receptors fiscals diferents. No duplicar rebuts bancaris ni forçar una factura única amb receptor incorrecte.
- **Regla:** es **manté el cobrament conjunt** quan hi ha una operació que agrupa diversos conceptes i el SIF pot acreditar i classificar cada receptor, emissor i import. Per al cas de referència, **un sol `CHARGE` real confirmat / `UUID_PAYMENT`**, **dues factures legítimes**, una per cada receptor acreditat, **dues `payment_allocation`** que sumen exactament el rebut, amb les relacions a factura, línia, inscripció i propietat dels fons que corresponguin. Poden caldre N factures amb 1 cobrament, però només les que estiguin fiscalment justificades.
- **Mateix receptor:** continua sent possible una factura amb diverses línies si emissor, destinació, tributació, cobertura i resta de requisits ho permeten. El comprador, alumne, responsable acadèmic, titular bancari i receptor fiscal **no s'han d'equiparar**.
- **Factura prèvia:** si hi ha cobertura fiscal vàlida, el rebut s'assigna a factures ja emeses sense duplicar-les; si és mixt, només es crea cobertura fiscal nova quan pertoca. Respectar les fraccions i el tractament legal de la facturació anticipada.
- **Contracte tècnic per implementar, no resultat acreditat:** congelar receptors i línies sobre dades verificades del servidor abans de l'intent; un `DS_ORDER` confirmat no es multiplica, cap segon `CHARGE`; bloc transaccional sota locks, claus d'idempotència, repartiment exacte en cèntims, `operation_line_invoice_link`, `payment_allocation` i `fact_rels` coherents, replay del resultat emès i recuperació postcommit de documents, AEAT i notificacions. Si hi ha desacord en receptor, emissor, imports, factura anterior o consentiment, bloqueig/REVIEW sense emissió substitutiva ni cobrament duplicat.
- **Alternativa rebutjada funcionalment:** imposar pagaments separats **només** perquè una compra tingui dos receptors fiscals. **No implica** que un checkout multireceptor estigui avui habilitat.
- **Límits:** la responsable no ha determinat en aquest fil **com es tria/confirmarà el receptor fiscal per inscripció**, ni ha emès un dictamen fiscal sobre qui ha de constar en factura quan un tercer paga. Això és **PENDENT DE DECISIÓ DE PRODUCTE** i **PENDENT VALIDACIÓ FISCAL**, respectivament.
- **Dependències sense duplicació:** [PR #856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856), preflight/consentiment congelat multireceptor només en draft; [PR #932](https://github.com/orgmeriemprismacat-del/verifactu/pull/932), auditoria/proves UC-088 en draft; coordinador/planners purs a main (no executen N factures); `#838` fusionada a main `9539fa74eddb3e400434df3e6d68ed56f3698fe5` com a writer WEB postcommit (no confirma entorn), més workers PAY/Redsys i notificacions compartides. No crear implementació competidora en fitxers d'altres fronts.

## DEC-UC088-DESCOMPTE-AMICS-APARCAT-2026-10-16-02

- **Estat:** **APARCADA — ACORDADA LA SUSPENSIÓ DE PRIORITAT** de la variant **descompte d'amics** (no és una exclusió definitiva de producte). No esborrar ni retirar codi o històrics per aquest acord.
- **Confirmació:** «el descompte d'amics no se si el tornarem a aplicar. de moment aparca aquest cas».
- **Aplicació:** no utilitzar aquesta variant per decidir les regles universals de UC-088 ni continuar-ne ara el desenvolupament o les proves específiques. Preservar-ne l'històric i la traçabilitat. **La PR #948**, de reserva d'IDPAG de la ruta `web/DescompteAmic.php`, queda com a **esborrany en espera de decisió de reactivació**, no s'ha de fusionar ni desplegar per aquesta resposta.
- **No supera** `DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01` per a la resta de productes. No desactiva automàticament una ruta real en hosting ni n'autoritza la retirada; això exigiria decisió operativa separada.
- **Alternativa rebutjada per ara:** dedicar recursos a completar la variant com a requisit per donar per acabat l'abast actiu de UC-088.

## DEC-UC098-LLIBRES-CIRCUIT-HISTORIC-2026-10-16-01

- **Estat:** **FET DE NEGOCI CONFIRMAT I PERÍMETRE ACTUAL ACORDAT**; no redefineix la fiscalitat històrica.
- **Confirmació:** «Era una societat diferent i ja no en venem».
- **Regla de perímetre:** la venda de llibres **pertanyia a una societat diferent** i **actualment no es comercialitzen llibres**. La variant de nova venda **curs + llibre / multiemissor** no és un requisit comercial actiu a implementar per tancar la UC-088 en l'operativa present. No inventar un titular fiscal ni sèries de factura per a un producte inactiu.
- **Conservació:** la fitxa històrica de **UC-098** i les dades/documents emesos per aquella societat es preserven; la seva consulta històrica, separació d'emissors i obligacions de custòdia no s'eliminen ni es declaren resoltes. Si es reprèn la venda, cal una decisió nova sobre societat emissora, SIF/sèries, fiscalitat i flux comercial **abans** d'habilitar-la.
- **No implica:** prohibir tota possible venda de productes diferents de formació sense consultar-ne el negoci, modificar històrics o considerar la UC-098 tècnicament completada.

## Vigència, substitucions i estat de lliurament

- **SUPERADA PER DEC-INT-PACK-GRUP-2026-10-12-01 (ja vigent abans):** la regla general antiga «una factura única per IDPAG/pagament» de les fitxes/PR #240. Conservar l'històric; l'agrupació continua possible quan sigui legítima.
- **SUPERADA PARCIALMENT per codi integrat:** l'afirmació de l'UML UC-088 històric segons la qual `InvoicePayloadValidator` no quadra totals de línies amb capçalera; a `main` ja hi ha `assertLineTotalsMatchHeader()`. No elevar aquest validador a classificador fiscal de qualsevol combinació de serveis.
- **Corregir lectures de l'auditoria #932:** `#838` ja és **merged**; #932 i #856 **no** ho són al tall. Les proves, el writer real sobre WEB, N factures/1 CHARGE i E2E tenen verificacions separades.
- **DOCUMENTAT:** aquest canvi només en branca fins a merge. **IMPLEMENTAT:** decisions de negoci aprovades; sense implementació nova del multireceptor en aquesta branca. **PROVAT:** revisió documental/estat de PR; cap test funcional executat. **VERIFICAT EN ENTORN / DESPLEGAT:** NO. **UC-088 global:** PARCIAL / NO-GO multireceptor fins a executor, controls i qualificació.

## Proves necessàries (futures, no executades en aquesta decisió)

Cas 200 € (receptors A i B; factures vàlides A 100 € i B 100 €): exactament un rebut confirmat / CHARGE i 2 assignacions de 100 €, cap segon moviment extern; mateix `DS_ORDER` i reintents 100% idempotents; concurrència; error abans de commit (cap efecte parcial) i fallada postcommit (recuperació documental sense nova emissió). Contrastos: receptor comú amb diverses línies, manca d'identitat fiscal, receptor canviat després de confirmació, cobertura fiscal preexistent, rebut mixt, pagador diferent, línies amb descompte, import de 0,01 €, error de cua i visibilitat de factures només als autoritzats. PHP/MySQL/HTTP/REDSYS/SMTP/PDF/QR/AEAT/PRE pendents segons els gates expressament ajornats.

**Referència funcional:** [dossier UC-088](../../documentacio/04-casos-us/UC-088/02-abast-aprovat-multireceptor-2026-10-16.md). Aquest document **no autoritza** merge, desplegament, FTP, migracions de BD ni flags.
