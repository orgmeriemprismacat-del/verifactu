# REGALA i BESCANVIA — mantenir els assumptes originals dels correus interns

**ID:** DEC-UC017-UC018-ASSUMPTES-ORIGINALS-2026-12-07-01  
**Data d'aprovació:** 2026-12-07  
**Estat:** ACORDADA EXPRESSAMENT.  
**Font:** instrucció de la responsable: «deixa el assumpte com en l'original per molt que inclogui el dni i el codi regal a l'assumpte», i autorització de fusió condicionada a la revisió («revisa i si esta tot be integra»).  
**Àmbit:** UC-017/018, WEB/PAY/SIF, avisos interns de comanda i matrícula.

## Regla i límits

- REGALA, nous avisos curts interns: `Curs regal: CODI_REGAL`, amb CODI de la reserva persistent. Es manté sanejament CR/LF.
- BESCANVIA, detall intern: `Inscripció regal CODI_CURS EDICIÓ - DOCUMENT`, amb document verificat i sufix ` + O` quan pertoqui.
- L'alternativa de substituir aquests valors per ID intern (PR #2088, tancada sense fusió) queda DESCARTADA per a aquest abast. Se supera parcialment el criteri d'eliminació dels assumptes aplicat en correccions posteriors. No eliminar l'històric ni altres mesures de seguretat.
- El DNI és dada personal i el codi regal és una credencial; l'excepció aprovada es limita als assumptes interns originals i destinataris vigents. No amplia destinataris, permisos, cossos, logs, URLs ni payloads SIF. No afirma conformitat normativa general. Es mantenen gates DEV/QA i SMTP.
- Els bundles històrics 2/3 no canvien. Als de quatre notificacions, l'outbox compara el fingerprint anterior o actual exactament amb el guardat per missatge, sense modificar payload, UUID ni estat. Els nous fan servir el format original; els reintents només el render acreditat. Divergència de cos o destinatari es bloqueja. No reenvia SENT ni desbloqueja SENDING. No altera pagament, consum ni facturació.

## Traçabilitat i evidències

PR [#2131](https://github.com/orgmeriemprismacat-del/verifactu/pull/2131), substitueix #2088, seguiment #2036/#2068. Codi WEB i mirall PAY, manifest SHA-256, servei GiftReservationNotificationService i regressions de frontera i MySQL. Es preserven les sis correccions visuals de main en RegalCurs.php i es propaga la mateixa font al mirall privat. Desplegament coordinat WEB/PAY/SIF: primer servei SIF compatible, després consumidors en la mateixa promoció, sense habilitar flags.

DOCUMENTAT i IMPLEMENTAT en candidata. Comprovacions estàtiques i paritat verificables. CI anterior: lint de fitxers aliens a aquesta PR i preparació MySQL bloquejats; no es considera validació funcional superada. Sense SMTP, DDL, FTP ni activació. La fusió i el desplegament s'acrediten separadament.
