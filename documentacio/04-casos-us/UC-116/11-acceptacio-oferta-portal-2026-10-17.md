# UC-116 · Acceptació de tarifa alternativa al portal Moodle (17/10/2026)

**Estat: implementació en branca / DRAFT / NO-GO funcional.** Candidata apilada sobre la PR #1049 (dependent de #972 i #958). Sense integració, desplegament, migracions, flags o cobraments.

## Regles i procedència

Consultats AGENTS.md, registre i protocol DEC-GOV, fitxa històrica v2.2 UC-116 (blob e4eb68a90be247b28f7b685fa12cc44a227b6c1d), DEC-UC020-FALLBACK i dossiers UC-106/107/116. Descompte documental TIPUS_DESC 5–8 pendent: no cobrar; Secretaria resol manualment; si denegat, mantenir matrícula i oferir Alumne PrisMa si elegible o preu ordinari, amb acceptació expressa abans del pagament. Un error tècnic mai és una denegació. Aquesta implementació **SUPERÀ el pendent de codi d'acceptació** documentat als dossiers 07/09 de UC-116, però no supera decisions de permisos i retenció encara obertes.

## Recorregut executable en branca

1. El projector #1049 deixa el registre WEB discount_documentary_projection amb DECISION REJECTED, STATE AWAITING_RECONFIRMATION, preu/target decidits i treball SIF AWAITING_RECONFIRMATION. No modifica automàticament el tipus documental original ni VALID_DESC=0.
2. La pàgina intranet-alumne/uc116-oferta-documental.php obre la sessió Moodle real mitjançant CampusPaymentSession::principal i reutilitza Uc106VerifiedCampusAccess::courses. Les matrícules mostrades necessiten vinculació explícita VERIFIED al Moodle user ID actual; el navegador no pot aportar l'autoritat d'identitat.
3. La persona accepta expressament el preu alternatiu. POST només mateix origen, confirm_sesskey i request_id UUIDv4 estable conservat a sessionStorage del navegador. Un reintent manté el mateix request_id.
4. Uc116PortalOfferClient envia POST HMAC amb nonce nou a PAY del mateix entorn, TLS i sense redirects, amb actor del servidor i principal Moodle actual; endpoint /api/discount-evidence/offer-accept.php autentica InternaApiAuthenticator, fixa actor/rol i campus origin des de variables de servidor.
5. DiscountEvidenceOfferAcceptanceService bloqueja SIF i WEB, comprova decisió REJECTED, prova READY única, cap efecte fiscal/cobrament, matrícula, subjecte, curs, Moodle binding VERIFIED no revocat, tarifes vigents i elegibilitat AP. Si el preu ha canviat, no accepta silenciosament.
6. En transacció WEB, actualitza la **mateixa matrícula** TIPUS_DESC 0/1, VALID_DESC=1 i A_PAGAR amb cèntims exactes, i journal STATE ACCEPTED amb hash de la petició i instant. Després d'un commit WEB reeixit marca l'ACK SIF OFFER_ACCEPTED. Un timeout/crash després de WEB però abans de l'ACK permet repetir exactament el mateix UUID sense una segona mutació; una altra petició divergeix i falla.
7. L'alumne pot tornar a pagaments-cursos.php per continuar mitjançant la via ordinària UC-106/014/003. Aquest canvi NO crea intents Redsys, factura, SMTP o reemborsament.

## Migració preparada, NO executada

El DDL existent de #1049 web/database/migrations/2026_10_17_000116_discount_documentary_projection.sql es modifica en aquesta PR apilada: ACCEPTANCE_REQUEST_HASH CHAR(64), ACCEPTED_AT, estat ACCEPTED i CHECK de coherència. **No es crea una segona taula**. Falta preflight de la BD física, privilegis i autorització abans d'executar.

Configuració OFF per defecte: SIF_ENV development/preproduction, SIF_UC116_PORTAL_ENABLED, SIF_UC116_ACCEPTANCE_ENABLED, SIF_UC116_PORTAL_KEY_ID/SECRET/ACTOR/ROLE, SIF_UC116_CAMPUS_ORIGIN, SIF_UC116_WEB_ACCEPT_DSN/USER/PASSWORD. El compte WEB d'acceptació és separat de SIF_LEGACY_DB (lector). Requereix permisos mínims sobre curs/preu/inscripció/uc106 binding i UPDATE limitat de matrícula/journal. Cap credencial, flag o grant nou activat.

## Proves i límits

**PASS local amb fonts exactes de política i servei i dobles sintètics:** 44 controls de DiscountEvidenceOfferAcceptancePolicy i 30 controls de DiscountEvidenceOfferAcceptanceService, **0 FAIL**, i PHP lint dels PHP corresponents. Dues proves addicionals (HMAC del portal i fail-closed de l'escriptor) i workflow de la PR publicats, però no declarar-los PASS fins executar-los.

**NO EXECUTAT:** MySQL/FK/locks i concurrència real, cURL/HMAC/HTTPS, sessió Moodle/CSRF de hosting, navegació, Redsys, SMTP, E2E, retenció, backups i DEV/PRE/PROD; mantenir les verificacions d'entorn expressament ajornades.

## Dependències i classificació

#950/#963 són propietaris del JS de pujada i de retirar l'upload públic; #996 és propietari del doble gate de cobrament documental pendent; #1062 implementa Secretaria documental privada sobre #1049 i encara requereix grants/configuració; #1029 inspecciona orfes/versions. Resten notificacions genèriques de decisió/obertura d'oferta, enllaç de navegació al portal i decisions de mínim document/retenció al final de mes. La presència d'aquesta PR no equival a funcionalitat integrada a main ni a GO d'entorn. Original i codi-drive no s'han modificat.

**Cap merge, FTP, desplegament, migració executada, flags, operació econòmica, cron ni dades reals.**
