# UC071 — F1 prèvia amb descompte i represa V9.36 (01/01/2027)

PR #3033, continuació del bloc ordinari `01d3cbfc4c96872a5838386e303815bbf4472375`.

## Original impagat amb descompte

El comprovador natiu d'originals UC004 impagats exigia una sola línia sense descompte, mentre que
el propietari fiscal UC071 ja admet línies originals amb descompte separat i amb descompte inclòs
en una única línia. Es reutilitza exactament `assertOriginalCourseLine` sobre totes les línies
bloquejades (màxim existent de 21), el net real del document i la mateixa matrícula.
El claim UC004, IDPAG, ALTA, estat fiscal i absència de qualsevol assignació o moviment continuen
obligatoris. Mai s'atribueix un cobrament a una factura impagada. La prova simple sense descompte
manté el format original del segell; les noves variants vinculen també el digest de totes les línies.
No s'admet una despesa, un producte aliè o una diferència neta com a descompte. No s'ha rebaixat la
validació de l'emissió de la factura destí ni la dels documents múltiples originals amb zero diners.

## Represa a Consulta alumne

Quan existeix una preparació pagada pendent de fiscalitat, les instruccions eren singulars i
podien interpretar-se com una ordre d'emetre o rectificar manualment malgrat el propietari natiu
multifactura. Ara indiquen verificar els documents i reprendre la mateixa sol·licitud, evitant
duplicar documents, rectificatives o cobraments. Quan hi ha despeses i pendent, mostra separadament
pendent del curs i de les despeses, amb la regla comercial acordada «curs primer», aplicant-la a
l'import de traspàs previst, no a una assignació fiscal real ni a diners disponibles.
Només s'actualitza l'asset JS a 9.36; mateix modal/capçalera/Template.php, ACL, controls i gates.

## Evidència

- Prova PHP 8.5 WASM de descompte (ordinari, explícit, inclòs, digest alterat i negatius)
  PASS; lint del handoff PASS. 38/39 PHP sense BD; prova de permisos POSIX NV.
- 22/22 suites Node PASS; DOM real Chromium amb fixture i dades sintètiques PASS,
  incloent pendent només de despeses, cobertura total i excés a origen.
- Chromium modal editor/revisió 1280 i 390 px: cap overflow horitzontal, cap error JS,
  capçalera/tancament originals, peu antic ocult. No equival al servidor DEV real.
- Pendents: multifactura amb despeses pendents, acumulades, grafs de procedència complexa,
  conservació fiscal quan procedent i àmbit de zero pagat amb múltiples F1. Validació fiscal,
  emissors/propietaris independents, PHP/SQL DEV, PAY/Moodle/FAC044/V5 i SMTP reals no verificats.
- Cap merge a main, flag, migració, desplegament ni efecte econòmic/fiscal real.
