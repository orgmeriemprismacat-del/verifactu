# DEC-INTRA-FACTURA-MANUAL-2026-12-21-02 — Revisió factura manual, mode transitori

Data: 21/12/2026. Acord funcional de Meriem en la revisió de la maqueta de factura manual (Space PrisMa) i petició de corregir els pendents i alinear el disseny amb Consulta informació i Gestió de devolucions. Desenvolupament incremental a PR #1954, contrastat amb #1812 i main. No implica aprovació de desplegament ni de drets de disposició de fons.

## Acords a conservar
- Tres situacions: factura sense registrar cobrament; associar pagament existent; registrar pagament efectuat (transferència o TPV). Passar pagaments continua ajornat. Cobrar una factura prèvia significa assignar a l'original, mai reemetre-la.
- Cobraments existents: verificar sempre procedència, titularitat i import disponible; un rebut ja facturat amb dades errònies segueix el circuit de rectificació / canvi de receptor, no una F1 duplicada. Sense saldos en mode transitori.
- Positiva: una operació / PACK / GRUP com a unitat; rectificativa: cerca de factura original. Preu net, cobrat i pendent visibles; preu original i descomptes al detall. Conceptes i descomptes en línies separades; els vinculats venen de les condicions econòmiques originals.
- Destinatari principal (Gestió o responsable/habitual) elegit abans d'emetre amb mostra del correu; resguard fix a resguard.gestio@formacio.prisma.cat. La data d'operació i descripció fiscal es resolen internament.
- Paleta i components administratius de Consulta informació i Gestió de devolucions; el PDF conserva marca pròpia i mostra Concepte | Import.

## Implementació limitada d'aquest increment
- Cercador exacte de cobrament SIF (referència bancària / DS_ORDER / UUID, alias de proveïdor) al workspace DEV ja autenticat. Només mostra un CHARGE confirmat amb assignacions totes del mateix receptor fiscal espanyol, únic a entitats. Cap disponibilitat autoritzada; no exposa dades quan l'àmbit no es pot confirmar. La coincidència de NIF de receptor fiscal **no** acredita titularitat dels diners.
- Reutilitza el repositori canònic de rebuts; bloqueja referències ambigües i cobraments sense assignacions o mixtos. Diferència no conciliada no és import disponible. No modifica payment_transaction, payment_allocation, claims ni factura.
- Canvia CSS local, etiquetes de cobrament i previsualització HTML (Concepte | Import, base abans d'IVA, DETALL al mateix concepte). No toca la plantilla fiscal immutable.
- Alternativa descartada: fer CHARGE nou per un rebut existent, afegir assignacions a posteriori sense contracte canònic, deduir disponibilitat per resta, o simular un QR fiscal.
- Proves: JS syntax check i simulació DOM del Space; test PHP SQLite preparat però no executat (runtime PHP no disponible). Cal verificar integració MySQL / permissions / navegació, així com coherència del renderer final.

## Pendent abans d'activar
La branca es troba considerablement endarrerida i divergeix de main. Reconciliar a QA sense sobreescriure el motor econòmic vigent. Integrar fonts autoritatives de titularitat / rebut pre-SIF, aplicació de cobraments existents i factures prèvies, recuperació TPV, vinculats (CURS/PACK/GRUP/USOC), rectificatives, descomptes i compositors, resolució fiscal i data interna, selecció de correu abans d'emetre i PDF real. Conservar les proteccions actuals i estudiar la retirada de la confirmació bancària només amb un contracte d'evidència verificat. No activar flags. Inventari main FAC-010/011/012/036: actualitzar en reconciliació, no copiar inventari de main a branca antiga. L'associació posterior a factura independent (#1983) i canvi de receptor (#1967) continuen amb el seu abast separat.

## Precisió operativa de la cerca i presentació aprovada (21/12/2026)
Meriem ha confirmat recuperar el selector de Passar pagaments/Consulta alumne, incloent nom, cognoms, DNI, escola, IDPAG i telèfon; mostrar només pendent de pagar i seleccionar una única inscripció o una unitat PACK/GRUP completa. El detall de cada inscripció és desplegable, amb preu original i descomptes quan hi ha evidència, i accés a Consulta informació de l'alumne. Fons del pendent #fde6e7, vora #e5b7c2, text #353232 i icona d'informació a la dreta. Alternativa descartada: cerca amb un camp ambigu i selecció lliure de files. Aquesta precisió no resol la titularitat, assignació o emissió; aquestes requereixen els propietaris canònics. Evidència i límits a `documentacio/04-casos-us/FACTURA-MANUAL/2026-12-21-reconciliacio-main-mode-transitori.md` i PR #1954.
