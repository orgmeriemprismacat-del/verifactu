# DEC-INTRA-FAC044-PARITAT-V53-2026-12-28

28/12/2026 — petició de la responsable: completar exclusivament FAC-044 per a la
demostració del 29/12, conservar el disseny aprovat i les funcionalitats.

## Referència i abast

Referència de disseny facilitada per la responsable: Gestio-devolucions-v5.3(2).html,
Gestio-devolucions-v5.3(4).html i 01-devolucions-llistat(1).png,
02-devolucions-expedient(1).png. Es manté la capçalera comuna posteriorment
aprovada (DEC-INTRA-SHELL-COMU-2026-12-25-01) i no s'incorporen el reset de demo,
dades de mostra ni accions fictícies dels prototips.

- Cerca a tota l'amplada, filtres en una segona fila, estats i KPI,
  codi/nom/edició del curs i recompte. Modal amb títol blanc, tres indicadors,
  pestanyes i peu persistent. Les taules de factures mantenen capçaleres i
  desplaçament horitzontal en pantalles petites.
- Peu de tramitació: Indicar un problema, Marcar en tramitació i Cancelar retorn
  si corresponen a l'estat i ACL. Obrir un editor no esborra el justificant
  ni permet confirmar simultàniament un retorn. Factures/Historial tenen
  Tornar a l'expedient. Pestanyes navegables amb teclat.
- Formulari de retorn total/parcial TPV o transferència: botó Revisar el retorn
  només amb import vàlid, data no futura, referència i fitxer admès (PDF/JPG/PNG
  fins a 4 MiB segons el backend). Selector visible i arrossegar/treure; la
  comprovació continua exigint la prova privada real. Cap ordre al banc.
- La decisió sobre conservar/retornar segueix la protecció, ACL i ACK del
  propietari. El canvi de curs només es mostra per anul·lació de curs conforme
  a la decisió prèvia. Accés de navegació a Gestió de diners de Consulta alumne
  per baixa/anul·lació ordinàries amb una matrícula; el propietari de traspàs
  verifica elegibilitat, destinació, import i reserva. No és una ordre ni
  preautorització de traspàs; no s'incorpora un segon escriptor econòmic.
- Consulta individual de factura: criteri exacte del número més família
  de la matrícula seleccionada (enrollment_offset=0), també quan l'evidència
  de la família és a línies d'origen. Resultat únic i ACL SIF; PDF només amb
  identificador READY únic i permisos reals. Per múltiples matrícules es manté
  el criteri contextual preexistent, sense ampliar l'àmbit.
- Sense canvis de secrets, flags, migracions, permisos, fonts de proves,
  productors, escriptors o moviments. Es manté el mode transitori i els casos
  ajornats de DEC-FAC044-ESSENTIAL-DEMO-2026-12-29.

## Evidència i límits

Tests no-DOM FAC044, test de formulari sense cap HTTP, ACL, consulta de factura,
incorporació sense BD i sintaxi JS correctes al checkout revisat. Es deixa
`intranet/tests/fac044-v53-browser.py` per comprovar el DOM real en Chromium
amb peticions de xarxa denegades (només dades d'entrada de test locals).
Intent d'execució bloquejat: /usr/bin/chromium existeix però el binari
/usr/lib/chromium/chromium no és present en aquest executor.
No s'afirma paritat visual pixel a pixel ni prova física a DEV.
Els 15 cobraments pendents requereixen titularitat independent real, petició
autoritzada i execució dels crons del runbook anterior; cap expedient nou ha
estat acreditat per aquesta correcció de la UI.

Desplegament incremental: `intranet/public/js/gestio-devolucions.js` i
`intranet/public/css/gestio-devolucions.css` del mateix main, sobre la release
completa anterior a INTRA DEV. El cache-busting empra el hash del fitxer.
