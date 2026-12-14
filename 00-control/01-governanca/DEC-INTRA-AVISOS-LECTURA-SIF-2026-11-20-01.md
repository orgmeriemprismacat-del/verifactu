> **SUPERADA PARCIALMENT per [DEC-INTRA-AVISOS-WEB-FIRST-2026-11-20-02](DEC-INTRA-AVISOS-WEB-FIRST-2026-11-20-02.md):** per als avisos ordinaris la consulta base és ara WEB.inscripcions.A_PAGAR / PAGAMENT. El SIF no és requisit per als comunicats rutinaris; la resta de les condicions de seguretat i l'exclusió dels quatre apartats segueixen vigents. La regla SIF-only següent és històrica, no un criteri per activar la PR #1957.

# DEC-INTRA-AVISOS-LECTURA-SIF-2026-11-20-01

**Data:** 20/11/2026. **Origen:** petició de la responsable a ChatGPT el 20/11/2026: revisar i recuperar les funcionalitats d'Intranet que consulten si una matrícula s'ha pagat i, quan correspongui, adjuntar el text de com pagar, **excloent Passar pagaments, Factures, Consulta info i Canvi de curs**.

**Estat funcional:** ACORDADA la recuperació progressiva amb consulta econòmica centralitzada. **Estat del tall de codi:** IMPLEMENTACIÓ PARCIAL EN BRANCA / NO-GO d'activació fins a QA. No s'ha aprovat cap emissió fiscal, canvi de cobrament ni regla de reclamació automàtica.

## Regla

1. La situació econòmica es llegeix del SIF, no dels camps comercials WEB `A_PAGAR`, `PAGAMENT`, `IDPAG` o `FACTURA_RELACIONADA`. Aquests últims només es poden conservar com a context, mai com a font del deute.
2. Si el SIF retorna una projecció `FULL` i factures exclusives de la matrícula amb import total, cobrat i pendent reconciliats, una consulta de Secretaria pot mostrar `PENDING` o `COVERED`. `COVERED` no implica necessàriament una afirmació de cobrament: només saldo de factura zero.
3. Si falten dades, hi ha factures compartides, rectificatives, devolucions, fons, crèdits, pagaments en revisió, o una matrícula sense factura SIF inequívoca, la situació és `REVIEW`; no es pot atribuir un deute ni preparar automàticament instruccions de pagament.
4. Els enllaços de pagament provenen només del circuit de Secretaria ja autoritzat (UC-106). Una pàgina informativa no ha d'inventar URLs, generar cobraments ni emetre factures.
5. Les comunicacions recuperades exigeixen el permís actual de la ruta exacta en `intra_dev.apartats` i verificació de sessió i CSRF en cada POST. No es reutilitzaran els antics GET mutadors de correu. L'enviament massiu requerirà una implementació específica de destinatari, idempotència, cua, traçabilitat i QA.
6. Aquesta primera implementació deixa fora expressament els quatre apartats que la responsable ha indicat; no altera el comportament de les baixes ni de les reclamacions de deute per expedients especials.

## Implementació en aquesta fase (candidata)

- `intranet/app/IntranetNoticeEconomicPolicy.php`: decisió conservadora sobre la resposta existent d'UC-042.
- `intranet/app/IntranetPendingNoticeAccess.php`: sessió DEV, `apartats.URL` i comprovacions d'origen/CSRF.
- `intranet/app/ajax/avisos-cursos-pendents.php` + gateway públic: únicament POST de consulta, sense enviament.
- `intranet/app/pages/avisos-cursos-pendents.php`, gateway públic, JS i CSS: consulta per matrícula dins el shell.
- `INTRA_PENDING_NOTICE_PREVIEW_ENABLED=1` i `SIF_STUDENT_ECONOMIC_READ_ENABLED=1` són condicions tècniques de lectura. Sense totes dues, el nou recorregut no s'activa. No són rols ni autorització fiscal.
- La font de consulta ja existeix: `SifInternalApiClient::viewStudentEconomics()` amb HMAC i el contracte `/api/students/economics.php`.
- Les instruccions de pagament del codi original es conserven a `intranet/templates/inscripcions/pagaments/missatgeTextManeresPagar.php`. No s'hi introdueix un enllaç no verificat.

## Alternatives rebutjades

- Copiar els JavaScript històrics amb `https://intranet.prisma.cat/ajax/` i habilitar-los a DEV.
- Inferir el pendent de `web_dev.inscripcions.PAGAMENT` o d'una llista de morosos històrica.
- Reutilitzar el GET original `sendMsgAvisCursosPendents.php` per enviar correus.
- Enviar informació econòmica a un destinatari no revalidat o crear URLs amb cadenes estàtiques.

## Validació i desplegament

- **DOCUMENTAT:** aquesta decisió i el runbook de l'abast.
- **IMPLEMENTAT:** una primera previsualització de consulta, no la recuperació completa dels avisos.
- **PROVAT:** test unitari pur preparat a `intranet/tests/intra-pending-notice-economic-policy-no-db.php`; els resultats reals s'han de registrar després d'executar-lo amb PHP 8.4. No heretar resultats d'altres PR.
- **VERIFICAT:** contractes de codi per revisió estàtica; manca PHP/HTTP/MySQL real i paritat amb hosting.
- **DESPLEGAT:** NO. Cap flag activat, cap correu enviat, cap canvi en factures ni pagaments.
- **NO-GO** fins a conciliació d'ACL real, URL SIF, permisos FULL, sessió, CSS/JS, falta de factura i escenaris compartits.
- **PENDENT:** recuperar la llista original, el filtratge, els avisos a tutors i els correus individuals/massius, revisar plantilles i origen de les adreces, i incorporar les comunicacions no econòmiques sense dependències artificials de SIF.

## Traçabilitat

Referències: `AGENTS.md`, `00-control/01-governanca/registre-decisions.md`, `intranet/README.md`, `documentacio/04-casos-us/UC-002/01-consumidors-get-pagaments-2026-10-09.md`, UC-042, UC-106. L'original es consulta a `codi-drive/intranet-actual/` i `original/`; aquestes carpetes no s'editen.
