# DEC-UC088-REDSYS-HANDOFF-RECEPTOR-2026-11-17-01 — Paritat de pantalla final PACK/GRUP amb CURS

**Data de proposta:** 2026-11-17.  
**Estat:** APROVADA PER INTEGRAR A `main` el 17/11/2026, per petició expressa de la responsable (missatge «integra»). Validació funcional Redsys TEST/PRE/PROD pendent.  
**Origen:** captura de `POST /pagamentReceptor/` i observació de la responsable «és diferent a la pàgina de `efectPagAuto`». La captura inicial no constituïa l'aprovació; l'autorització expressa posterior d'integrar la proposta revisada sí que aprova l'eliminació del segon clic per PACK/GRUP, sense eliminar la confirmació fiscal.  
**Abast proposat:** UC-088, només transport bancari PACK i GRUP un cop la revisió fiscal s'ha confirmat.

## Diagnòstic sobre main

- `web/public/pagina_pagament_receptor.php` genera un HTML propi amb `body` gris, targeta, nom fiscal, pagador i botó «Confirmo el pagament amb targeta».
- `web/public/pagina_efectuar_pagament_automatic.php` (CURS) ja utilitza capçalera/peu PrisMa i un POST signat automàtic a Redsys, amb botó alternatiu si JavaScript no funciona.
- `DEC-UC014-REDSYS-AUTO-HANDOFF-2026-11-09-01` es va aprovar expressament **només per CURS** i no equival automàticament a aprovar PACK/GRUP.
- La confirmació fiscal PACK/GRUP abans d'intentar cobrar continua sent obligatòria segons `DEC-UC088-PAS-FISCAL-OBLIGATORI-2026-11-16-01`.

## Canvi candidat a la PR

1. Reutilitzar a `/pagamentReceptor/` la mateixa estructura visual de CURS: capçalera i peu de PrisMa, contingut central i botó `boto-blau`, amb fallback si WEB no proporciona assets.
2. Després de `requireConfirmed`, `forLaunch`, les comprovacions de gateway, l'intent SIF, la congelació de context i la signatura bancària, enviar automàticament **el mateix POST signat** a Redsys des d'un JS local allowlisted; conservar el botó manual «Continuar al pagament segur» com a fallback.
3. No reproduir a la pantalla de transport nom fiscal, pagador, import ni identificadors, ja revisats al pas anterior. Eliminar l'enllaç «Consultar aquest rebut més endavant», que CURS no mostra: el selector opac queda als retorns signats de Redsys, no a la pantalla intermèdia.
4. No crear una intenció nova des de JavaScript; no alterar `DS_ORDER`, import, passarel·la, callbacks, retorn, idempotència, SIF, factures, fraccions ni disponibilitat de transferència. Alinear explícitament el codi de comerç (`SIF_REDSYS_MERCHANT_CODE`), el terminal (`SIF_REDSYS_TERMINAL`) i la clau (`SIF_REDSYS_MERCHANT_KEY`) per no combinar credencials WEB legacy amb la signatura SIF; fallar abans de reservar cap intent si falta la configuració.
5. Restringir CSP a scripts propis de PAY i `form-action` a la URL Redsys autoritzada. Actualitzar **dues còpies** de PHP/JS, l'allowlist PAY i el manifest SHA-256.

## Comprovacions i límits

- **IMPLEMENTAT:** proposta revisada i autoritzada expressament per integrar a `main`; no és una autorització de desplegament PRE/PROD.
- **COMPROVACIÓ ESTRUCTURAL:** contracte ampliat `node web/tests/uc088_recipient_redsys_handoff_parity_test.cjs` per exigir credencials SIF, estils/textos de CURS, absència del segon enllaç, retorn Redsys, miralls, CSP i SHA-256. És una comprovació estàtica: no substitueix proves reals amb PHP, Node, navegador i Redsys.
- **NO VERIFICAT:** `php -l`, execució real de Node, prova HTML/navegador, Redsys TEST, no-JavaScript, callbacks tardans, duplicats i sessió real. Els workflows associats indiquen `failure` sense logs útils; la integració a `main` no significa QA superat.
- **NO DESPLEGAT:** la integració a GitHub no publica fitxers a Comvive. La còpia privada de PAY és necessària.
- **No afecta PRE/PROD** fins a prova i aprovació específica.

## Relació amb altres decisions

Complementa la paritat d'imatge PrisMa aprovada per a confirmació fiscal i la decisió de no duplicar pantalles a CURS; **no amplia automàticament** l'aprovació `DEC-UC014-REDSYS-AUTO-HANDOFF-2026-11-09-01`. La decisió final i la seva traçabilitat s'han de registrar a `registre-decisions.md` quan hi hagi aprovació expressa.
