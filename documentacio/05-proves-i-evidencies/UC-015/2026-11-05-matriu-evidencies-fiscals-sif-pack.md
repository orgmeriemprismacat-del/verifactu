# UC-015 · Matriu d'evidències fiscals del SIF per a la compra de PACK
**Revisió normativa i documental:** 2026-11-05. **Estat de la prova:** NO EXECUTADA. **Abast:** subcas BC-01, PACK íntegre (mínim dues inscripcions), un únic destinatari fiscal i cap factura preexistent.

> **Distinció obligatòria:** les captures E01–E14 acrediten el recorregut de l'usuari. Les comprovacions T01–T11 acrediten la integració de negoci i tècnica. Les evidències **F01–F14** són les que cal afegir per documentar el comportament **fiscal del SIF**. Cap conjunt de proves aïllat acredita el compliment normatiu del SIF complet, ni substitueix la declaració responsable del productor per a cada versió, ni equival a una certificació de l'AEAT.

## 1. Fonts normatives oficials
- [RD 1007/2023 consolidat, arts. 8–13](https://www.boe.es/eli/es/rd/2023/12/05/1007/con) i les especificacions de desenvolupament aplicables.
- [AEAT: modalitat VERI*FACTU / NO VERI*FACTU](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/modalidades-cumplimiento-obligaciones.html).
- [AEAT: traçabilitat/encadenament](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-trazabilidad.html).
- [AEAT: huella/hash](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/huella-hash.html).
- [AEAT: declaració responsable per versió, sense homologació externa obligatòria](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/certificacion-sistemas-informaticos-declaracion-responsable.html).
- [AEAT: remissió i respostes](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/sistemas-verifactu.html).

## 2. Matriu fiscal vinculada a BC-01

| ID | Objecte de la prova / què cal conservar | Criteri mínim d'acceptació | Estat inicial |
|---|---|---|---|
| F01 | **Identitat del SIF**: codi i SHA de WEB/PAY/SIF realment desplegats, mode operatiu VERI*FACTU o NO VERI*FACTU, entorn, configuració fiscal efectiva sense secrets, data i hora | Mateixa versió i mode als registres examinats i a l'acta | NO EXECUTAT |
| F02 | **Traçabilitat comercial a fiscal**: prova d'IDPAG, N inscripcions, RID/RH1, intenció i DS_ORDER, UUID_PAYMENT/CHARGE, assignacions i UUID_FACTURA si escau | Tots els identificadors lligats a una única operació i imports exactes; sense duplicitats | NO EXECUTAT |
| F03 | **Decisió d'emissió**: registre que identifica si cal emetre F1 nova o assignar el cobrament a factura preexistent | Cap F1 duplicada; la factura es genera en el punt que pertoqui legalment | NO EXECUTAT |
| F04 | **Número i sèrie fiscal**: factura de prova, dades d'emissor/receptor, data, desglossament i línies dels cursos del PACK | Numeració consistent, imports i destinatari corresponents al rebut; exempció art. 20.Uno.9 LIVA si aplicable i justificada | NO EXECUTAT |
| F05 | **Registre de facturació d'alta (RF)**: representació canònica del registre fiscal emès, amb identificació SIF i fiscal exigida | Generat en emetre factura; dades concordants amb F04 | NO EXECUTAT |
| F06 | **Huella/hash fiscal**: dades exactes que entren al càlcul, hash generat i comprovació independent/reproduïble amb especificació AEAT aplicable | Resultat determinista i concordant; no confondre SHA-256 de fitxers ni RH1 d'alta WEB amb huella fiscal del RF | NO EXECUTAT |
| F07 | **Encadenament fiscal**: identificació/empremta del RF precedent i del RF nou, sèrie temporal i comprovació d'integritat | Cadena coherent sense salts no justificats; registre immutable | NO EXECUTAT |
| F08 | **Custòdia i inalterabilitat**: hash del document/registre conservat, origen i versió, prova de recuperació en només lectura i controls d'accés | Reproduïble amb còpies protegides, sense edició silenciosa | NO EXECUTAT |
| F09 | **Cua AEAT**: estat, idempotència, payload fiscal/XML o prova de generació i intent de remissió amb correlació, sense credencials ni dades personals en GitHub | La gestió de cua és coherent amb l'operació; cap enviament duplicat indegut | NO EXECUTAT |
| F10 | **Resposta AEAT** (en entorn habilitat): rebut/protocol de resposta, acceptat / acceptat amb errors / rebutjat, causa, seguiment i nova remissió quan pertoqui | Registrar el resultat real; **TEST no equival a acceptació PROD**, ni acceptat amb errors equival a acceptació neta | NO EXECUTAT |
| F11 | **Factura PDF i QR tributari**: document expedit, empremta del PDF, imatge/lectura QR, sèrie, data, NIF i import | Document coherent amb F04/F05; un QR llegible per si sol **no prova enviament ni acceptació AEAT** | NO EXECUTAT |
| F12 | **Errors i recuperació**: callback Redsys repetit, ACK incert, cua AEAT, caiguda worker/postcommit en entorn segur | Reintents amb estats i incidències traçables, sense nova factura/CHARGE indeguda | NO EXECUTAT |
| F13 | **Rectificacions/anul·lacions**: casos de prova diferenciats de BC-01 amb RF i vincles fiscals pertinents | No s'acrediten amb una compra correcta; requereixen dossier independent | FORA D'ABAST BC-01 |
| F14 | **Declaració responsable del productor per versió**: document visible que identifica SIF, tipologia, funcions, productor, lloc/data i signatura responsable | Requisit de versió del producte; **no es pot donar per signada o validada només amb BC-01** | PENDENT / DOSSIER GLOBAL |

**Precisions:** el QR i els registres fiscals són propis de les factures, **no** del rebut bancari ni de la mera inscripció. En modalitat VERI*FACTU, la remissió dels RF a AEAT és el circuit propi; en modalitat NO VERI*FACTU calen controls addicionals com la signatura i el registre d'esdeveniments. No marcar el registre d'esdeveniments com a manca normativa de VERI*FACTU: l'AEAT el requereix per NO VERI*FACTU. L'ús de registres d'operació interns per auditar el nostre sistema és independent d'aquest requisit.

## 3. Cadena de custòdia de cada evidència
Per cada F01–F12 anotar: **identificador d'operació**, **origen i entorn**, **data i hora**, **commit desplegat**, **versió del SIF**, **responsable que ha obtingut la prova**, **nom de fitxer**, **SHA-256 del fitxer**, **resultat (PASS/KO/BLOQUEJAT/NO EXECUTAT)** i **ubicació en un arxiu restringit**. Conservem traces brutes amb accés restringit i una versió anonimitzada per compartir. No versionar a GitHub NIF, nom complet, claus, MerchantParameters, tokens, CSV o respostes AEAT amb dades personals.

Proposta d'arxiu: `documentacio/05-proves-i-evidencies/UC-015/` només per a **índex i documents sanejats**; originals sota custòdia privada, fora de Git, amb referència verificable a l'acta. L'índex ha de poder relacionar cada E, T i F amb un sol ID de prova, no només amb la data.

## 4. Criteris de tancament
1. **BC-01 funcional:** pantalles E, dades WEB i pagament TEST; només és PASS si hi ha confirmació SIF reconciliada amb l'operació.
2. **BC-01 fiscal/SIF:** F01–F11 exigibles quan el subcas produeix factura i es prova la remissió habilitada; si AEAT està desactivada o no disponible, F09/F10 **BLOQUEJAT/PENDENT**, mai PASS. F12 necessita proves separades segures, no destructives en hosting compartit.
3. **SIF complet:** cal dossier transversal per F1, altres modalitats/canals, rectificatives/anul·lacions, fallades, integritat, versions i declaració responsable. Les evidències de PACK cobreixen un subcas, no el SIF global.
4. **NO-GO:** sense versió real desplegada, sense registre fiscal/hash/encadenament, sense relació amb el pagament o sense evidència de la resposta AEAT quan aquesta s'afirma, no escriure «SIF acreditat», «VeriFactu certificat» ni «AEAT acceptat».

## 5. Documents relacionats
- [Guia de secretaria i comprovació tècnica UC-015](../../04-casos-us/UC-015/2026-11-05-guia-operativa-i-acceptacio-pack-dev.md).
- [Acta funcional UC-015](2026-11-05-acta-evidencies-pack-plantilla.md).
- [Acceptació DEV pendent a la issue #1300](https://github.com/orgmeriemprismacat-del/verifactu/issues/1300).
