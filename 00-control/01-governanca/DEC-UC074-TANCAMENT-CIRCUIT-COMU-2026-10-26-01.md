# DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01 — criteri de tancament i reutilització des de la Intranet

- **Estat:** ACORDADA expressament per la responsable, 26/10/2026 (Europe/Madrid).
- **Origen:** continuació de l’encàrrec de reconstrucció de la Intranet. La responsable confirma que aquest recorregut ha de garantir les derivacions UC-005/075/076 i les altres sortides previstes, perquè baixes i canvis de curs reutilitzin el mateix servei fiscal. Ratificació: «perfecte deixa apuntat això», amb petició del criteri de tancament, mapa d’UC, correu i diagrama.
- **Abast:** criteri funcional del circuit comú UC-074, consumidor Intranet i integracions amb executors canònics. No autoritza reimplementar el classificador dins la pantalla ni competir amb #1296/#1313/#880.
- **Complementa:** [abast de factures i verificació d’entorn separada](DEC-INTRANET-FACTURACIO-ABAST-2026-10-26-01.md), decisió fiscal de 18/06/2026 i política canònica de rectificació/subsanació/anul·lació.

## 1. Regla comuna

Les funcions de la Intranet presenten un **cas de negoci amb font autoritativa**, no una ordre lliure d’emetre una rectificativa o retornar diners. El servei fiscal canònic UC-074 resol la classificació/proposta; una persona amb permís específic confirma quan l’operació ho exigeix. La integració deriva després a l’executor canònic corresponent i retorna resultat/evidència al procés d’origen.

Es comparteixen regles, permisos, evidències i correlació; cada pantalla no implementa la seva taula causa→tractament. La Intranet no modifica el snapshot fiscal d’una factura emesa. Una classificació històrica consultada tampoc equival a una proposta vigent o una confirmació nova.

## 2. Sortides i casos d’ús

| Sortida justificada pel cas real | Cas d’ús o propietari | Distinció obligatòria |
| --- | --- | --- |
| Factura rectificativa per **diferències** o **substitució** | **UC-005 — Crear rectificativa** | Són modes d’una rectificativa; el signe pot ser positiu o negatiu. Tipus, mode, línies i imports s’obtenen de la proposta/càlcul canònics, no d’una elecció fiscal lliure del navegador. |
| Anul·lació d’un registre fiscal | **UC-075 — Crear un registre d’anul·lació** | No és anul·lar una matrícula ni generar per defecte una R o una devolució. UC-030 és l’acció funcional de decidir l’anul·lació quan s’utilitza aquell recorregut. |
| Subsanació d’un registre fiscal | **UC-076 — Crear un registre de subsanació** | No substitueix una rectificativa quan la causa real l’exigeix. UC-031 és l’acció funcional associada, no un altre efecte fiscal. |
| Nova factura ordinària / nova alta correcta, quan correspongui | **UC-001 — Emetre o reutilitzar factura** | Verificar operació, cobertura i idempotència abans d’emetre/reutilitzar. No s’emet una nova ordinària només perquè l’import resultant sigui positiu. |
| Variant concreta d’emissió ordinària abans de cobrament | **UC-004 — Emetre factura abans de cobrar** | Reutilitza el circuit d’emissió pertinent; no és una sortida addicional aplicable a tots els casos. |
| Cap efecte fiscal acreditat (`NO_FISCAL_EFFECT`) | **Resultat d’UC-074** | No hi ha un altre UC emissor. Cal prova autoritativa de l’operació i evidència registrada; retorna al procés d’origen sense crear document fiscal. No s’infereix de pagament zero, mateixa quantia o etiqueta «baixa/canvi». |
| Classificació no concloent, via no suportada, conflicte o revisió requerida | **UC-008 — Gestionar incidència / UC-081 — Gestionar el cicle complet d’una incidència**, quan correspongui obrir-la | Retornar estat bloquejat/revisió i traça sense executar una alternativa fiscal fictícia. UC-082 és reconciliació SIF–BD llegada, no el gestor genèric de revisió. |

Una «factura positiva» no identifica per si sola una via: pot ser rectificativa positiva UC-005 o ordinària UC-001 segons els fets. Aquest document fixa connexions i criteris de tancament, no una regla jurídica nova per assignar cada causa als tipus R ni una autorització de variants fiscals pendents.

## 3. Criteris de tancament funcional d’UC-074 i de la seva integració

1. **Entrada autoritativa i identificable.** Cas/operació d’origen, factura o factures afectades, actor/canal, motiu/fets i evidències; dades i imports exactes revalidats al servidor. El vincle amb l’operació no es prova amb un UUID o un import declarat pel client.
2. **Proposta consumible.** Tractament tipificat, justificació, documents/efectes previstos, imports i desglossament aplicables, referències de font/snapshot i versió de política. Definir el contracte al front propietari; aquesta decisió no inventa rutes o JSON executables.
3. **Confirmació efectiva.** Permisos backend revalidats per a proposta, aprovació i execució. Àmbits funcionals ordinaris Secretaria, Gestió i Facturació amb els rols reals. Mateix origen/CSRF al canal i autenticació interna existent. Si canvien font, fets, imports, permisos o política, invalidar la confirmació i exigir nova revisió quan pertoqui.
4. **Derivació real i provada a cada sortida suportada.** UC-005, UC-075, UC-076, UC-001/004, `NO_FISCAL_EFFECT` i revisió requerida amb el seu comportament explícit. Garantir el contracte amb cada executor necessari sense reescriure’l ni exigir tancar les seves funcionalitats alienes a aquesta integració. Un botó deshabilitat o una simulació d’èxit no acredita una via implementada.
5. **Resultat i traça duradors.** Identificadors de cas, decisió i documents/registres creats o reutilitzats; estat exacte, correlació i evidència recuperables. Diferenciar proposta aprovada, execució fiscal, document disponible i resultat AEAT. `NO_FISCAL_EFFECT` també exigeix evidència; revisió/bloqueig és un resultat explícit, no èxit d’execució.
6. **Idempotència i recuperació.** Doble clic, petició repetida, concurrència, drift i resposta perduda no creen dobles factures/registres ni decisions incompatibles. Poder consultar el mateix cas i reprendre només la fase autoritzada pendent; cap reintent fiscal cec ni escriptura alternativa al llegat.
7. **Reutilització des dels iniciadors.** La pantalla de factures i els adaptadors futurs de baixa/canvi consumeixen el mateix contracte fiscal, amb proves de productor/consumidor. Aquest front no implementa tota la baixa ni tot el canvi de curs; es prova la frontera amb aquests iniciadors i l’evidència que necessiti el tractament suportat.
8. **Proves locals del recorregut.** Cobrir sortides, identitats/àmbits de factura, imports, denegacions, confirmacions caducades, conflictes, absència de dades/evidència i errors parcials. La mera presència d’un servei o endpoint no acredita la integració.

**Implementació completa i proves locals** són un estat diferent de **verificació d’entorn**, que la responsable farà quan pengi el codi. No es bloqueja la programació per proves de hosting ajornades; tampoc s’ometen controls backend o dependències reals de codi. Cap declaració de validació d’entorn, desplegament o activació sense evidència/autorització.

## 4. Funcions Intranet consumidores i responsabilitats posteriors

| Iniciador | Funció/entrada relacionada | Contracte fiscal reutilitzat | Què queda al cas d’origen |
| --- | --- | --- | --- |
| Revisar tractament d’una factura | Substitut de `modalAnularFactura_Factures()`; els writers `anularFactura()` i `guardarDadesFactura_Factures()` continuen retirats | UC-074 → executor segons proposta confirmada | Consulta i seguiment del resultat, sense editar factura emesa ni deduir un refund. |
| Baixa | `confirmaBaixa_modalDonarBaixa()` → adaptació revisada **UC-027/072** | Mateix servei UC-074, amb context/evidència de l’operació | Decisió econòmica, baixa WEB, Moodle i comunicacions; no duplicar classificació ni executar el mètode antic per esquivar el SIF. |
| Canvi de curs | `realitzarCanviCurs_modalCanviCurs()` → adaptació revisada **UC-026/071** | Mateix servei UC-074, amb context/evidència d’origen/destí | Reserva i matrícula destí, fons, acadèmia/Moodle i comunicacions; UC-013 només quan s’apliqui la variant USOC. |

**Correcció de correspondència documental:** el canvi complet és **UC-071**, amb disparador administratiu **UC-026**. **UC-006** és «Registrar devolució, saldo o compensació», amb UC-028 devolució i UC-029 saldo quan pertoqui. La referència anterior «canvi de curs = UC-006» al dossier d’aquest front era imprecisa; queda corregida per aquest mapa sense alterar l’abast funcional aprovat ni els SHA de codi. La factura rectificativa no implica devolució bancària; una factura positiva no acredita cobrament.

## 5. Processos de suport

- **UC-009 / UC-077:** remissió AEAT, cua, intents i recuperació segons el registre generat; un commit fiscal no acredita acceptació AEAT.
- **UC-078:** generació/custòdia documental segons el tipus de document. Per al destinatari es preserva PDF amb QR integrat; no s’aprova XML Facturae o PNG QR independent ni un PDF nou per tota anul·lació/subsanació.
- **UC-007 / UC-080:** consulta i accés autoritzat als documents; mantenir projeccions i política d’accés.
- **UC-079:** comunicació fiscal auditable quan correspongui, separada dels correus acadèmics del procés d’origen.
- **UC-006 / UC-028 / UC-029:** circuits econòmics separats, amb decisió/evidència pròpies. No s’executen automàticament per haver classificat o emès un document fiscal.

## 6. Diagrama, fonts i estat real

- [Mapa de processos i resum per correu](../../documentacio/04-casos-us/INTRANET-FACTURACIO-NEGOCI-20261024/uc074-criteri-tancament-i-processos-20261026.md).
- [Diagrama Mermaid](../../documentacio/04-casos-us/INTRANET-FACTURACIO-NEGOCI-20261024/uc074-connexio-processos-20261026.mmd) i [font Graphviz](../../documentacio/04-casos-us/INTRANET-FACTURACIO-NEGOCI-20261024/uc074-connexio-processos-20261026.dot).
- IDs i títols contrastats amb [catàleg 142 casos](../revisio-cobertura-pantalles-2026-10-04/estat-142-casos.json); les fitxes històriques identifiquen els UC, no substitueixen les decisions canòniques vigents.
- [Política canònica R / subsanació / anul·lació / recuperació](../../documentacio/06-compliment-aeat/decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md); `InvoiceService`, `FiscalRecordService` i serveis de rectificació/evidència existents.
- **Main reconsultat:** `0c7449ca7bbe28617bc52069cd2c8d7279f95809`; refs #1296/#1313/#880/#905/#908 sense canvi. L’increment UC-130 de main afegeix decisions al registre compartit; aquestes entrades no es reescriuen i no es fusiona cap branca en aquesta acció. Els serveis fiscals consultats no han canviat respecte del tall anterior.
- **DOCUMENTAT:** decisió funcional i mapa en aquesta branca; no a main fins a la integració autoritzada.
- **IMPLEMENTAT / PROVAT LOCALMENT:** consulta dels lots 1–6 segons les seves evidències; no totes les connexions del diagrama. L’API observada de main exposa aprovació de rectificació, sense una proposta general unificada per a totes les vies; el productor `NO_FISCAL_EFFECT` de #1313 continua amb verificador de font no disponible. No s’anuncia com a implementat el que continua pendent.
- **Canvi d’aquest lliurament:** documentació i diagrama; cap canvi de runtime. El correu es prepara amb el resum i els adjunts; sense transport disponible no es declara enviat.
- **VERIFICACIÓ D’ENTORN / DESPLEGAMENT:** pendents per a la fase indicada per la responsable. Cap merge, FTP, migració o activació. Es mantenen les dependències i validacions fiscals materials que corresponguin.

**Alternatives descartades:** classificador per pantalla, restaurar writers fiscals antics, identificar tractament pel signe de l’import o considerar completa UC-074 només amb lectura/botons inactius. Aquesta decisió amplia el criteri explícit de tancament del circuit comú i precisa la reutilització; no canvia les regles fiscals del 18/06/2026 ni la propietat dels serveis.

## Addenda — ordre de revisió i estats informats per la responsable

La responsable demana acabar ara la **revisió acotada d’UC-074** i revisar després UC-005, UC-075 i UC-076. Informa: **UC-001 implementada**, **UC-004 pendent d’implementació**, **UC-008 i UC-081 en curs**. Aquests estats són informació expressa de la responsable; aquesta revisió no els converteix en una nova certificació independent de proves, integració o entorn d’aquells UC.

Es mantenen les sortides i el criteri funcional aprovats. Es revisen ara les fronteres necessàries d’UC-074, sense reobrir l’auditoria interna dels executors ni desenvolupar les dependències externes. Una via externa pendent ha de conservar el seu estat no disponible/revisió i no presentar-se com executada. La verificació d’entorn continua ajornada a quan es pengi el codi.
