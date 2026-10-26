# UC-074 — criteri de tancament i connexió dels processos

**Acord de la responsable:** 26/10/2026. [Decisió registrada i detall complet](../../../00-control/01-governanca/DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01.md). Aquest document descriu el recorregut que cal garantir; no afirma que totes les connexions estiguin ja implementades.

## Què ha de fer el circuit comú

La Intranet envia el cas de negoci i les seves referències autoritatives al servei fiscal UC-074. Aquest retorna una proposta justificada amb tractament, imports pertinents, font i política. Després de confirmar-la amb permisos backend, la integració executa el servei corresponent i retorna un resultat traçable al procés d’origen. Cada pantalla reutilitza aquest mateix circuit.

| Sortida prevista | Cas d’ús |
| --- | --- |
| Rectificativa per diferències o substitució, positiva o negativa | **UC-005 — Crear rectificativa** |
| Anul·lació de registre fiscal | **UC-075 — Crear un registre d’anul·lació** |
| Subsanació de registre fiscal | **UC-076 — Crear un registre de subsanació** |
| Nova factura ordinària / nova alta correcta, quan correspongui | **UC-001 — Emetre o reutilitzar factura** |
| Variant abans de cobrament | **UC-004 — Emetre factura abans de cobrar** |
| Cap efecte fiscal acreditat | **Resultat `NO_FISCAL_EFFECT` d’UC-074**, amb evidència i retorn a origen |
| Cas no concloent o bloquejat | **Revisió requerida**, amb **UC-008/UC-081** quan correspongui gestionar una incidència |

El signe de l’import no tria la via: una rectificativa també pot ser positiva. UC-030/031 són accions funcionals associades a anul·lació/subsanació, no dos efectes fiscals diferents dels executors UC-075/076.

## Quan es pot donar per implementada la integració UC-074

1. Rep i revalida el cas, les factures afectades, els fets, la font, l’actor i els imports exactes.
2. Presenta una proposta canònica tipificada amb justificació, política i referència del snapshot/fingerprint.
3. Exigeix confirmació autoritzada i torna a comprovar permisos/font/política; els canvis invaliden la confirmació quan pertoqui.
4. Integra i prova totes les sortides suportades amb els executors existents. No crea un classificador paral·lel ni una API fictícia.
5. Retorna evidència duradora i identificadors de decisió, execució i documents/registres; diferencia estat fiscal, documental i AEAT.
6. Gestiona doble clic, concurrència, drift, reintents i resposta perduda sense duplicacions, amb consulta/represa del mateix cas.
7. Té proves locals de productor/consumidor per als iniciadors i les sortides, incloses denegacions i errors parcials.

La verificació amb serveis i dades de l’entorn real es farà quan es pengi el codi; és un estat separat de completar la implementació i les proves locals. No cal acabar tota la baixa o tot el canvi de curs per provar i tancar la seva frontera amb el circuit fiscal comú.

## Com ho reutilitzaran les funcions de la Intranet

- **Factures:** «Revisar tractament de la factura», substitut de l’antic modal d’anul·lació. Els writers antics d’anul·lació/edició continuen retirats.
- **Baixes — UC-027/072:** l’adaptació de `confirmaBaixa_modalDonarBaixa()` enviarà el context/evidència al mateix circuit UC-074 i utilitzarà el resultat per continuar la baixa, la decisió econòmica, Moodle i les comunicacions.
- **Canvi de curs — UC-026/071:** l’adaptació de `realitzarCanviCurs_modalCanviCurs()` farà el mateix amb origen/destí i continuarà les seves fases econòmiques i acadèmiques. UC-013 és només la variant USOC.

**Correcció d’identificadors:** UC-006 és «Registrar devolució, saldo o compensació»; no és el canvi de curs complet. UC-028 registra devolució i UC-029 crea saldo. Aquests efectes econòmics requereixen decisió/evidència pròpies: una rectificativa no retorna diners automàticament i una factura positiva no acredita cobrament.

## Serveis de suport

UC-009/077 cobreixen remissió/cua/recuperació AEAT; UC-078, generació/custòdia documental; UC-007/080, consulta/accés autoritzat; UC-079, comunicació fiscal quan correspongui. El destinatari rep PDF amb QR integrat segons la decisió vigent de formats. El registre XML AEAT no es converteix en un nou format de factura destinatari.

## Diagrama i estat

[Font Mermaid](uc074-connexio-processos-20261026.mmd) · [Font Graphviz per als adjunts PDF/SVG](uc074-connexio-processos-20261026.dot).

La consulta de factures dels lots 1–6 està implementada i provada localment. La connexió general de proposta/confirmació/execució continua pendent del contracte canònic dels fronts propietaris. La decisió aprovada no equival a implementació completa, activació o desplegament.

**Lliurament actual:** documentació i diagrama; cap modificació de codi fiscal, merge, migració, FTP o activació. El missatge de correu i els adjunts es preparen fora de Git perquè contenen el destinatari; l’enviament depèn d’un canal de correu autoritzat disponible.
