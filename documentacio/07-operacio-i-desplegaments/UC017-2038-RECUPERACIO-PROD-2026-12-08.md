# UC-017 #2038 · Preparació de recuperació REGAL PROD

Candidata sobre main 31c394c5840da974dd4e47deaa4135f6cac29c7d. No desplegament ni activació. Es conserva la prova signada definitiva, el lock de regal i dels DS_ORDER, el POST PAY autenticat, la retirada auditada i el nou DS_ORDER. Cap mutació des del correu/GET.

Nou opt-in PROD SIF_PAYMENT_GIFT_ACCESS_PROD_ENABLED=1, a més de SIF_PAYMENT_GIFT_ACCESS_CODE_ENABLED, cutover i drenatge REGAL, SIF_NOTIFICATION_ALLOW_PRODUCTION i SIF_NOTIFICATION_SMTP_ENABLED; secrets OTP i HMAC REGAL independents vàlids. SIF_GIFT_DENIED_RETRY_ENABLED=1 autoritza retirada. BD factures i lector WEB gestio/web; no habilita OTP CURS/TALLER/PACK/GRUP. La cua de correus KO conserva flags #2150. Mantenir SIF_PAYMENT_ACCESS_OTP_ENABLED=0 a PROD: el flag global activaria els guards CURS, mentre REGAL ara usa només el seu opt-in específic.

L'enllaç KO PROD requereix preflight de retirada i OTP, absència de delegació/contacte modificat i perfil SMTP original disponible. Si no es compleixen, fallback de contacte. L'OTP es demana al comprador autoritzat, no al destinatari del regal ni al receptor fiscal; es conserva el ledger de challenges i les verificacions de sessió.

FreshConfirmationSession continua amb la seva política independent DEV-only: aquesta PR només cobreix la recuperació via OTP. L'extensió de fresh a PRE/PROD i l'autorització del circuit complet s'han de validar separadament (#2137). No es promet un checkout fresh PROD sense OTP amb aquesta candidata.

Pendent proves PHP lint/no-DB i MySQL8/HTTP/SMTP/Redsys, migracions de retirement/OTP i comprovació real WEB/PAY/SIF, KO->retry->OK, duplicats i callbacks tardans; no Actions acreditades. Flags OFF en plantilla. No tancar #2038 abans de QA.
