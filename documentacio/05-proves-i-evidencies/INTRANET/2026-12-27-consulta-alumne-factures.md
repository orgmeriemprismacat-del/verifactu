# Consulta alumne · factures per matrícula — 27/12/2026

## Abast i contrast
Encàrrec explícit de Meriem: consultar factures des de cada matrícula, visor,
històric, múltiples i rectificatives, evitant una pàgina JSON d'error; integrar
main sense flags, mantenint mode transitori. Baseline reconciliada b0b35008
(#2458, conserva els canvis paral·lels de baixa, pestanyes i UC004).
Referències: original/intranet/js/alumnes-mostrar-alumne.js (modal i
descàrrega), original/intranet/Intranet.php (modalConsultaFactura_resultatCerca
i generaFactura), dossier de captures de 25/12 i cinc HTML de 26/12.
Els adjunts nous anunciats no eren disponibles en aquesta sessió, de manera que
no s'acredita equivalència visual amb ells. No s'ha recuperat l'antic GET ni la
generació de PDFs des de WEB.

## Canvis
- Prioritzar el modal de la matrícula quan existeix el canal contextual
  UC042 FULL. La consulta és POST READ, DNI i ID exactes revalidats a WEB,
  signatura/actor i ACL fiscal existents. Si també està preparat UC007, es pot
  obrir el detall complet; si només UC007 està disponible conserva la ruta
  canònica. Els errors de preflight, sessió i ACL de la pàgina GET ara retornen
  HTML d'error INTRA, amb codi HTTP preservat i sense sessió/menú privat ni CSRF;
  els endpoints API i les denegacions no-GET no es converteixen en HTML.
- Projecció de totes les factures vinculades autoritzades, identificació
  d'històriques i rectificatives/originals rectificades amb els booleans del
  propietari SIF; no s'infereix relació o saldo. Mostra READY i ARCHIVED només
  del PDF ja custodiat; no XML, QR separat ni fitxers transitoris.
- Visor PDF i descàrrega en el modal amb botons #f0f8ff/#486aa9. Només un
  blob de resposta 200 application/pdf via POST UC080; es revoca el visor
  quan es tanca, canvia el context o es reconsulta. La ruta de PDF segueix
  exigint READ a Factures, signatura, ACL SIF i integritat; la UI no concedeix
  cap dret. L'error API es presenta al modal i no s'obre com a document.
- El meta d'accés UC007/UC080 exigeix la lectura exacta Factures, a més de
  la preflight existent; no es rebaixa cap permís. UC005 continua independent
  i no es modifica el circuit de rectificació o fiscalització. No flags,
  DDL, secrets, pins d'aprovació, escriptors o desplegament.

## Evidència
PROVAT localment (no HTTP real): 8 suites Node focalitzades i de regressió
(route, history amb PDF rebutjat/obsolet/revocat, HTML, seguretat 94/94,
main-screen, V3, info-tabs i cancellation), UC007 query 55/55 i entry 25/25.
PHP WASM: lint de quatre fitxers operatius i contractes seleccionats, prova
documental exacta incloent històric/rectificativa i PDF ARCHIVED, pàgina GET
desactivada HTML 503 / POST JSON 503 PASS. Suite comuna d'error té fallada
preexistent INTRANET_THEME_VARIABLE confirmada a la baseline. L'antiga prova
UC080 UI apunta a camins antics i, fins i tot canviant-los, requereix adaptar
el fixture a uc007DataOperacio; no es declara PASS. No s'han alterat els
altres circuits per fer passar les suites històriques.

## Pendent d'acceptació DEV (NO GO operatiu)
Amb sessió real i permisos reals, comprovar matrícula sense factures, una F1,
diverses F1, original rectificada + R, històrica ARCHIVED, SIF MINIMAL/denegat,
UC080 denegat, connexió PAY fallida i sessió caducada. Validar visualització,
descàrrega i navegació de retorn en navegador real contra els HTML/captures
definitius. No MySQL, HTTP autenticat, SIF/PAY físic ni desplegament acreditats.
