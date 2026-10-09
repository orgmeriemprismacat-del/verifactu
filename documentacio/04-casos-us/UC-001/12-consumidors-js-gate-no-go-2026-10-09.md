# UC-001 · Lot 9 — auditoria real de consumidors JavaScript i gate de cutover NO-GO

**Tall:** 09/10/2026. **Base GitHub:** `main@a3f576f8cd0b55eb55b566a14543aaab14440860`.
**Branca:** `audit/uc-001-js-consumer-cutover-gate-2026-10-09`. **Estat:** auditor estàtic i tests de fixtures desenvolupats; no s'ha activat ni modificat cap JS, pàgina o endpoint de producció.

## 1. Comparació ORIGINAL / ACTUAL PRODUCCIÓ / DESENVOLUPAT / FINAL

| Estat | Font SHA / resultat |
|---|---|
| ORIGINAL | `original/intranet/js/alumnes-factura.js`, blob `4bbe64ccd7434c8aa907d04cb26c8a096be58422`: crida a editar factura línia **378**, crida a anul·lar **558**, event click que obre modal d'anul·lació **300**. Conservat immutable. |
| ACTUAL PRODUCCIÓ | **NO VERIFICAT**: no hi ha manifest del JS servit, versió PHP efectiva ni evidència de navegador / xarxa. |
| DESENVOLUPAT | `codi-drive/intranet-actual/js/alumnes-factura.js`, blob `967395873d063b2b6564c331878c4b9e6a7a02bf`: no es detecta crida literal d'edició llegada, però **anul·lació residual** línia **1053**, definició de modal **1029**, missatge `Factura anul·lada!` **1067**, ruta UC-005 **37**, eliminació dels botons d'anul·lació als resultats **920**. L'absència d'un event handler a la pàgina inspeccionada no demostra que la funció sigui globalment inabastable. |
| DESENVOLUPAT — altres consumidors | `codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js` `e2c11a4db8b19b3783ac859a46fabe1ea91dec95`: en aquest fitxer **no hi ha referències literals** als dos noms d'endpoint de mutació fiscal (no vol dir que no hi hagi URLs construïdes o altres crides). `codi-drive/intranet-actual/alumnes-factura.php`, SHA `46c272b09ac4a0cd288e5c31d1dcf4ae208fa4cc`, inclou `/js/alumnes-factura.js` a línia **61**. |
| FINAL preparatori (lot 8) | A `intranet/ajax/alumnes/` hi ha els dos endpoints 410 integrats per #371: editar `20548601e3e226e056567daea0d6f6125ac2d7e2`, anul·lar `291830a5443da1c4bafbd10c6ff6bd4a5e0b79e6`; **encara no hi ha un JS final migrat i provat** a `intranet/js/`. |

## 2. Problema funcional concret

El callback d'èxit de l'anul·lació a `alumnes-factura.js:1064–1081` rep una resposta `dataType:"html"` i mostra **«Factura anul·lada!»** si el text no conté `error`. Aquest patró no verifica una confirmació SIF real, ni una rectificativa ni un rebut de devolució. **No afirmar que un HTTP 410 genera aquest fals èxit**: amb jQuery un 410 acostuma a passar a `.fail()`. El risc és un consumidor residual que, en una resposta 2xx antiga o inesperada, pot informar d'èxit sense evidència fiscal.

El canvi de lot 8 elimina les escriptures si la ruta real apunta al tombstone, però també talla una acció d'usuari. Cal UI de substitució validada per UC-005 i tractament de factures històriques no governades pel SIF. Un guard fiscal de consulta previ no pot serialitzar la BD original amb el SIF.

## 3. Gate estàtic implementat (lot 9)

Fitxers a `intranet/tests/`:

- `Uc001LegacyConsumerCutoverGate.php` — classe pura d'auditoria per a **sis fonts**; exigeix totes les fonts, localitza coincidències literals amb número de línia 1-based, produeix hash Git blob i deu checks, sense cap canvi de fitxer ni efecte.
- `check-uc001-consumer-cutover.php` — CLI real sobre un checkout del repositori. Imprimeix JSON amb paths, SHAs, línies i blockers; **exit 2** si hi ha bloquejos estàtics, **exit 3** si l'informe és net però no hi ha proves E2E o si falten fonts. **Mai autoritza deploy / exit 0.**
- `test-uc001-consumer-cutover-gate.php` — tests de fixtures de camins originals, residus al candidat, fals èxit, paginació de línies, dos endpoints 410, fitxers inexistents i persistència del NO-GO.

**Tres blockers confirmats al desenvolupament amb lectura dels blobs reals:**
1. `UI-CANCEL-LEGACY-JS` — `alumnes-factura.js:1053`, encara envia POST a `anularFactura_Factures.php`.
2. `UI-RESIDUAL-LEGACY-MODAL` — `alumnes-factura.js:1029`, encara defineix el modal antic.
3. `UI-LEGACY-SUCCESS-CALLBACK` — `alumnes-factura.js:1067`, missatge d'anul·lació sense comprovant fiscal.

**No són blockers observats** dins dels fitxers literalment llegits: crida d'edició al JS desenvolupat, les dues rutes de mutació fiscal al JS de fitxa alumne, manca de ruta UC-005 al JS desenvolupat, manca de la referència a script a la pàgina, manca dels dos tombstones 410.

**Límits imprescindibles:** el gate és una cerca literal, pot veure comentaris com a codi i no detecta URLs compostes dinàmicament, còpies minificades, scripts de prova ni altres portals. L'estat de reachability del modal continua **NO VERIFICAT**. La inexistència de bloquejos a l'anàlisi estàtica tampoc no demostra el flux complet ni pot habilitar un desplegament.

## 4. Evidència de tests

**PHP 8.4.24 local:** `php -l` als fitxers `Uc001LegacyConsumerCutoverGate.php` i `test-uc001-consumer-cutover-gate.php` sense errors. Test de fixtures **22/22 PASS, 0 errors**. Els blobs locals comprovats amb `git hash-object` coincideixen byte a byte amb GitHub:
- auditor `d3e5a03ae126f278996171d67c805ee335c898a6`;
- test `98892aa0edd37db53061a833dcca210a9d2cd599`.

El CLI JSON `check-uc001-consumer-cutover.php` s'ha creat a GitHub i **no consta encara execució sobre un checkout local complet**. Els tres blockers reals s'han contrastat per inspecció directa dels blobs del repositori. No consten proves de navegador, API UC-005 ni MySQL, E2E, runner complet o CI remota funcional.

## 5. UML / seqüència contrastada i FINAL desitjat

```mermaid
sequenceDiagram
    autonumber
    actor Operador
    participant UI as JS desenvolupat (codi-drive)
    participant Legacy as Endpoint anular llegat
    participant SIF as UC-005 Rectification Command
    participant Tombstone as Endpoint 410 (intranet)
    Operador->>UI: Acció fiscal (possible modal residual)
    alt Camí residual sense tall
        UI->>Legacy: POST anularFactura_Factures.php
        Legacy-->>UI: HTML/OK antiga
        UI-->>Operador: Possible "Factura anul·lada!" sense evidència
    else Si ruta nova 410 realment desplegada
        UI->>Tombstone: POST endpoint llegat
        Tombstone-->>UI: HTTP 410 i mutation_performed=false
        UI-->>Operador: Error - cal substituir UX
    else FINAL UC-005 integrat (pendent)
        UI->>SIF: preview/confirm amb permisos i CSRF
        SIF-->>UI: Evidència fiscal/estat verificable
        UI-->>Operador: Confirmació només si resultat vàlid
    end
```

## 6. Gates de lliurament i coordinació

- **UI-01:** retirar crides/modals legats de la UI final i provar que qualsevol 410 o resposta JSON invàlida és un error explícit, no un èxit. Si es manté informació de consulta, ha de ser read-only i amb permisos.
- **UI-02:** enllaçar UC-005/UC-074 autoritzats (preview, confirm, CSRF, fingerprint, protecció contra replay) i UC-007 de lectura; **no copiar tot el JS** de `codi-drive/` sense reconciliar UC-005/007.
- **UI-03:** resoldre factures històriques no migrades al SIF sense fabricar rectificatives per un UUID inexistent; retorn econòmic separat i conciliable.
- **UI-04:** executar aquest CLI a checkout complet, suite UC-001, regressió de pàgina/fitxa alumne, browsers, HTTP 410, MySQL 8, concurrència, PREPROD, logs, documents i prova de rollback.
- **UI-05:** contrastar scripts minificats, rutes alternatives, pàgines compartides i manifest dels JS/PHP realment servits. Solament una prova E2E i aprovació d'un release concret pot començar a tancar G-003/G-010/G-011 a la infraestructura real.

**Decisió actual:** `NO_GO_RESIDUAL_UI_PATHS` segons les fonts reals examinades. L'auditor incorporat al repositori és segur de fusionar com a eina inerta i proves, **però no habilita el tall de facturació**.

Seguiment: [issue UC-001 #294](https://github.com/orgmeriemprismacat-del/verifactu/issues/294).
