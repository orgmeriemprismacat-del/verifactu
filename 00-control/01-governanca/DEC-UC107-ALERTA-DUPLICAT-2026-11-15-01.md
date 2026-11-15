# DEC-UC107-ALERTA-DUPLICAT-2026-11-15-01 · Recuperar l'avís original de matrícula duplicada

**Data:** 15/11/2026  
**Estat funcional:** ACORDADA expressament per la responsable en el seguiment WEB-DEV, arran d'un HTTP 409 de matrícula documental.  
**Decisió prèvia aplicable:** [DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01](DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01.md).  
**Abast:** formulari de matrícula CURS a WEB, inclosa la via provisional documental UC020b, sense modificar PAY ni SIF.

## Problema, regla i resultat visible

El codi original presentava un modal de PrisMa amb l'avís **«Ja t'has inscrit en el curs [nom del curs] a l'edició que dura des [dates]»**. El recorregut UC107 actual ja bloqueja l'alta duplicada, però l'error genèric 409 amaga aquest avís. La responsable n'ha demanat expressament la restitució.

El predicat **no canvia**: coincidència `DNI + CURS + ANY + MES` en `inscripcions` amb `INSC CURS IN ('0','1')`. El correu, el preu, el tipus de descompte i l'IDPAG no defineixen una nova clau de duplicitat. Una edició diferent no és duplicada per aquesta regla. Les baixes i altres estats no entren automàticament al predicat.

Quan el servidor identifica **aquest conflicte exacte**, el navegador presenta el mateix modal d'errors de PrisMa amb el nom i les dates públiques del curs, escapats com a text segur. **No** obre el checkout, envia de nou la matrícula, genera un nou IDPAG, envia correus ni crea cap efecte al SIF.

## Contracte de resposta i alternatives

- CURS ordinari: només `HTTP 409` + `X-Prisma-Enrollment-Error: CURS_ACADEMIC_CONFLICT` activa el text de duplicat. Aquest codi prové de `UC107_EXISTING_ACTIVE_ENROLLMENT`.
- UC020b provisional: només `HTTP 409` causat per `UC020B_ENROLLMENT_ALREADY_EXISTS` retorna el marcador fix `status=ALREADY_ENROLLED`. Les altres causes 409 continuen sent `REVIEW_REQUIRED` i conserven el missatge prudent.
- Si una petició identica prova el seu `requestToken` i supera el replay validat, s'ha de recuperar el resultat anterior; això **no** és una alta nova ni un error de duplicat.
- No es restaura `ajax/inscripcioDuplicada.php` ni la consulta anònima GET del codi original, perquè exposaria existència i fins i tot ID de matrícula. No es retorna cap ID, DNI, correu ni token al navegador en l'error.
- Altres conflictes (lock, COMMIT incert, preu, reconciliació, autoria documental, errors tècnics) **no** es poden presentar com a matrícula duplicada.

**Risc de privacitat restant:** un marcador públic de duplicat al POST pot revelar que existeix una matrícula a qui conegui les dades acadèmiques i personals introduïdes. Es restringeix al POST complet i al resultat exacte, sense consultes GET, identificadors ni dades personals, però cal revisar la proporcionalitat i les mesures antiabús abans d'activar-lo fora de DEV. La recuperació d'enllaços i dades de la matrícula segueix requerint titularitat verificada per UC107.

## Implementació i traçabilitat

- `web/public/ajax/requestSensitiveDiscountPendingEnrollment.php`: nou marcador fix per al conflicte exacte sense alterar el writer o les respostes de 503.
- `web/public/js1619773569/mostrarInscripcions.min.js`: restitució del modal original per CURS i UC020b, amb escaping HTML i sense reactivar el GET.
- `web/tests/uc107_duplicate_enrollment_alert_contract.test.cjs`: contracte sintètic d'estats, normal/provisional, seguretat HTML i absència de falsos duplicats.
- **Diagnòstic #1602 conciliat a la candidata #1803:** el mateix endpoint conserva `UC020B_PENDING_FAILURE`, les etapes de diagnòstic i `X-Prisma-UC020B-Reference` a més del marcador de duplicat exacte. La PR #1602 continua oberta; no fusionar-la posteriorment aïlladament sobre #1803 perquè podria eliminar aquesta classificació. La resposta d'altres errors mostra la referència opaca segura.

## Estats independents

- **DOCUMENTAT:** aquesta decisió i la ratificació UC107 anterior.
- **IMPLEMENTAT:** codi candidat a branca; fusió a `main` no acreditada.
- **PROVAT:** verificacions sintètiques del formatador de missatges, sense dades ni serveis reals; prova Node versionada pendent d'execució en checkout complet.
- **VERIFICAT:** HTTP/BD MySQL/Chromium reals pendents.
- **DESPLEGAT:** no acreditat. No es modifica PRE/PROD, ni taules, claus, configuració o cobraments.

**Criteri GO/NO-GO:** verificar un duplicat CURS ordinari i un UC020b, un replay vàlid, 409 diferents i una altra edició; comprovar que no hi ha nova fila, IDPAG ni cap correu/pagament. Preservar el diagnòstic desplegat per #1602 abans de publicar el PHP corresponent a WEB-DEV.
