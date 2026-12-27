# Factura manual transitòria · revisió final de recuperació i atribució

Data: 27/12/2026. Mandat de Meriem: revisar pendents a nivell de codi i
integrar main en mode transitori, sense activar cap flag. Continuació de
DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01 i del canvi #2416 (FAC-008,
FAC-016, FAC-036, FAC-043). No és una nova decisió fiscal ni un GO operatiu.

## Correccions

- UC074: consulta de l'última proposta del mateix actor, factura i entorn.
  Reconstrucció del candidat amb les mateixes regles i petjades del productor
  (incloses les propostes antigues de destinatari sense mostra persistida).
  Caducitat, canvi de font o d'àmbit fiscal invaliden la proposta. L'event
  aprovat recupera la seva decisió i execució exactes; no substitueix una
  proposta vigent per l'última decisió global d'un altre operador. L'ACL
  UC005 de lectura es manté independent de l'ACL UC074. L'àmbit de baixa
  vinculat es torna a verificar al terminal d'aprovació existent.
- SIF i INTRANET: la mostra recuperada inclou el PDF de prova i el correu
  pels mateixos productors que la proposta nova, i els efectes de la
  classificació per matrícula o per línia fiscal, també després d'aprovar.
  Un candidat només de lectura no obté UUID de proposta executable; es
  mantenen els gates i la confirmació explícita. La classificació i la
  recuperació no registren diners ni emeten cap factura.
- Una F1 especialista que ja tingui una rectificació (també una antiga
  no escopada) no pot iniciar un altre càlcul genèric sobre la base inicial.
  Només la repetició idempotent exacta o el circuit escopat amb cadena
  immutable pot continuar. La substitució continua terminal; no es
  rectifica directament una R ni s'infereix una distribució fiscal.
- La descoberta de rebuts històrics utilitza el mateix DAG fiscal immutable
  que el terminal, també si una R positiva no figurava directament a la
  cerca per matrícula. Totes les arrels F1 han de correspondre a l'àmbit.
  El lector i el terminal comparteixen la prova de línia i relació congelada;
  una relació legacy a una línia no identificada per matrícula només es
  recupera si són unívocs membre i línia positiva. Les R són context de
  diners ja assignats; mai són capacitat nova ni cobraments TPV. Diverses
  línies positives del mateix membre d'una R amb punters exactes són context,
  no una nova ruta de lot.
- En recuperar un delta d'assignació de la F1 rectificada, validar totes
  les ALTA rectificatives directes, ordre, hash i relacions, i comparar el
  punter físic amb la primera data real de rectificació. Cap delta sobre
  una R, cap punter de traspàs, cap import nou ni nova cobertura després
  de rectificar. Imports superiors o evidència incompleta continuen REVIEW.

## Evidència local

- SQLite/PHP WASM: `sif/tests/manual-rectification-resume-sqlite.php`.
  Classificador/diari i SQL reals sobre fixture aïllat: recuperació del
  destinatari, proposta antiga, actor aliè, canvi de font, caducitat, aprovació
  idempotent, dues I i S sobre la base neta exacta (builder i mapper canònics,
  registres ALTA i auditories de fixture), recuperació del resultat, DAG,
  rebuig de R negativa i cobrament ordinari sobre R, delta històric per
  punter físic anterior amb ALTA completa; relació unívoca i proves negatives.
  L'adaptació SQLite no implementa locks InnoDB ni executa l'emissió real.
- Regressions: `manual-historical-receipt-family-no-db.php` actualitzada
  per exigir el delta exacte de punter existent i el rebuig de sobreassignació;
  `manual-workspace-rectification-session-no-db.php` i
  `manual-workspace-rectification-boundary.test.cjs` verifiquen recuperació,
  gates, PDF/correu i separació per línia.
- Resta de scripts focals de grafs consumits, retorns, crèdits natius,
  família parcial, transferències externes, lectura de rebuts, fraccions
  USOC i devolució multi-F1, REGAL i especialistes: PASS local.
- Lint PHP i Node. No s'ha executat MySQL8/locks reals, navegador/HTTP DEV,
  SMTP, Redsys, PDF real, AEAT ni hosting. No s'executen migracions, no
  s'han modificat secrets, configuració, permisos, flags ni desplegament.

## Estat

Correccions de codi dels supòsits revisats integrables. Els casos sense
prova immutable, amb propietaris econòmics aliens, o que requereixin una
nova decisió fiscal continuen en revisió: no són una autorització a
emetre/cobrar. Es manté pendent la validació física del circuit transitori
i la validació fiscal dels supòsits acreditats; no es declara GO.

**Conciliació amb #2418 (FAC044):** es conserva íntegrament el nou context
de rebuts bancaris mixtos i arrels alienes acreditades (mai seleccionables
com a cobrament nou). Es repeteixen els 12 scripts focals i el contracte
Node sobre main concorrent; també `fac044-historical-credit-chain-sqlite.php`
amb particions locals/alienes, crèdits i cobertura fiscal mixta: PASS.
