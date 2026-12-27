# DEC-INTRA-CONSULTA-ALUMNE-V12-PANELS-LECTURA-2026-12-28-01

**Abast demanat per Meriem:** auditar la pantalla principal de Consulta alumne contra l'original i V12, integrar els pendents en mode transitori i no activar cap flag. No es redissenyen els interiors dels modals.

**Decisió tècnica:** mantenir la cerca i els grups de la fitxa ja integrats; unificar els panells inferiors de lectura amb la targeta V12 i el color #486aa9. La promoció UC111 va al propietari SIF via HMAC a `/api/students/economics.php`, acció DEV `novice_promotion_summary`; es reutilitza el servei original de resum, no el gestor de decisions. La lectura requereix el gate UC111 Intranet existent, sessió i CSRF, permís econòmic FULL a PAY i coincidència normalitzada de DNI amb una matrícula WEB d'ancoratge. No es modifica el circuit de concessió, els drets, el ledger, factures ni el contracte del gate UC042. La consulta UC042 reutilitza el transport DEV acotat; no depèn de la configuració de transport dels escriptors no relacionats.

Una resposta absent, incompleta o d'una altra matrícula no es presenta com un resultat buit; un import desconegut no equival a zero. Si no es pot acreditar l'ancoratge/identitat (incloent identitat corregida encara no reconciliada) o manca ACL FULL, el resum promocional queda no disponible, no busca per una altra identitat ni usa un fallback. No es dona disponibilitat de diners.

**Estat:** codi i proves locals; DEV autenticat/hosting, comparació visual exacta V12 i acceptació MySQL no verificades. Sense flags nous/activats, migracions, escriptures de negoci o GO. Vegeu [evidència](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-28-consulta-alumne-v12-panels-lectura.md).
