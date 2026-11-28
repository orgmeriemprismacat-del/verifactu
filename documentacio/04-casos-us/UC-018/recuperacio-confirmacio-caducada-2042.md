# UC-018 — Recuperació de confirmació caducada (#2042)

## Candidata parcial, sense ruta pública
El lector intern GiftRedemptionConfirmationRecoveryReader comprova únicament evidència existent: matrícula WEB vinculada a regal.USAT, identitat canònica del destinatari, dret CONSUMED, operació COMPLETED, compra i CHARGE confirmats, assignació de fons específica no revertida. Retorna només ID i estat, o null. No invoca redeem(), no emet token, no envia correu, no altera TTL ni cap registre fiscal o acadèmic.

## Integració pendent
- Secretaria/Intranet: aplicar permís explícit de recuperació, verificar titularitat amb procediment aprovat independentment del DNI/correu/codi, construir party key a partir de la identitat verificada, no d'un paràmetre lliure. Auditar actor, resultat i referència interna sense credencials ni PII en logs. Només després facilitar resguard existent per canal autoritzat.
- Si es decideix autoservei, OTP de propòsit UC-018 al correu registrat del destinatari, resposta neutra, rate limit, caducitat, repte d'un sol ús i revalidació al moment de reemissió; no reutilitzar OTP comprador. No acceptar bearer caducat. No connectar encara el lector a cap endpoint públic.
- Si no hi ha evidència inequívoca o existeix reversió, derivar a revisió manual; no reconstruir ni corregir registres en aquesta consulta. Les dades llegades i els canvis acadèmics posteriors poden impedir la verificació automàtica.
- La lectura de dues BD no és una transacció distribuïda; revalidar abans de lliurar el document. La recuperació no implica certificar estat acadèmic actual ni lliurament SMTP.

## QA ajornada
Provar token caducat, titular correcte/incorrecte, codi filtrat, matrícula no consumida, assignació absent/revertida, desajust d'identitat, múltiples registres, SIF/WEB no disponible, repeticions i concurrència, no mutacions. Validar SQL real MySQL8 i permisos Intranet, HTTP i proves de regressió quan es reprengui QA. Cap test executat, cap desplegament, ni activació. #2042 continua oberta.

## Segon tall 28/11/2026 — via Secretaria implementada en branca

Preval sobre l'apartat Integració pendent anterior: s'ha incorporat a Gestió REGAL existent, amb ACL VIEW+EDIT, sessió actual, CSRF, origen DEV, rols dedicats i verificació humana amb referència interna. El SIF revalida el dret consumit, la vinculació de matrícula, titularitat i assignació; emet un nou giftconf2 (900 s), fragment/POST existent, i registra auditoria abans de retornar el bearer. HMAC dedicat INTRA–PAY, independent del general; cap OTP públic ni correu nou. No es modifica TTL comercial ni matrícula, factura, dret o moviment. L'enllaç no acredita SMTP. Decisió: [DEC-UC018-RECUPERACIO-SECRETARIA-2026-11-28-01](../../../00-control/01-governanca/DEC-UC018-RECUPERACIO-SECRETARIA-2026-11-28-01.md). Els dos gates estan OFF per defecte; cal configurar rols i secrets privats, acreditar el procediment humà de verificació i conciliar amb les altres PR de gestió REGAL. Proves ajornades, no integrat ni desplegat. No es recupera el correu original ni un resguard PDF nou.
