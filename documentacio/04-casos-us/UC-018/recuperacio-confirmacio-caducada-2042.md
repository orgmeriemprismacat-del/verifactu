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
