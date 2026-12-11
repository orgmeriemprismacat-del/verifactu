# DEC-SIF-PANELL-RECUPERACIO-PAGAMENTS-2026-12-11-01 — Apartat privat de recuperació de pagaments

**ACORDADA expressament per Meriem, 11/12/2026:** «VALE FEM-LA PERO POTSER TOCARIA POSAR-LA A LA INTRANET DEL SIF I PER ARA NOMÉS QUE HI TINGUI ACCESS JO EN UN APARTAT NOU N?».

Motiu: resoldre incidències de reintent bancari sense SQL manual, eliminació de notificacions ni PR per alumne. Apartat independent del panell SIF (PAY), no Analitzador TPV de la intranet general. Consulta per IDPAG o DS_ORDER; previsualització, acció específica, confirmació explícita, relectura i auditoria. No botó genèric de reprocessament. Aquesta aprovació prioritza només el primer mòdul de pagaments de #1678/SIF-006, no la resta del backlog.

## Implementació candidata V1 (límits tècnics prudencials)
- Ruta /sif/recuperacio-pagaments/ des del panell d'incidències autenticat; reutilitza la sessió firmada SIF_PANEL. Accés exclusiu al compte exacte de Meriem, sense concedir-lo a un rol complet. La responsable confirma l'usuari habitual d'INTRA-DEV `meriem_developer` el 11/12/2026. Configurar-lo com a actor autoritzat al runtime privat; verificar que `$user->getUsuari()` retorna exactament aquest valor en la sessió signada abans d'activar. Flag SIF_PAYMENT_RECOVERY_ENABLED=0 i SIF_PAYMENT_RECOVERY_OWNER_ACTOR_ID buit per defecte; mai hardcodejar nom o correu no acreditat. Sessió <=30 min; CSRF; token de confirmació únic (5 min), lligat a actor i DS_ORDER. Autorització de servidor per cada petició i acció.
- Inicialment DEV/sif_dev, amb activació i QA separades. Consulta mínima de tots els intents, cap dada de targeta/pagador o snapshot cru. Acció V1 només denegació final signada CURS amb propietari comercial compatible amb servei existent; previsualització de prova completa sota locks, rollback sense escriptura; APPLY revalida i registra actor a operational_event juntament amb retirada immutable. Si hi ha cobrament, evidència ambigua, cua, claim o vincle fiscal, bloqueja. No s'esborra res ni es crea DS_ORDER, F1 o CHARGE des del panell.
- La compatibilitat Alumne PrisMa del primer intent està pendent de la correcció #2163 i reconciliació del servei compartit; posteriors fraccions, PACK/GRUP/USOC/REGAL, recuperació amb comprovació externa sense callback i workers requereixen els executors propis i proves. No s'autoritzen noves polítiques de risc per accelerar.
- Es conserven DEC-UC112-RENEWAL-2026-10-16-01, DEC-UC014-REDSYS-DENEGAT-REINTENT-2026-11-16-01 i els gates existents. No es canvien fiscalitat, AEAT, cobrament o notificacions.

**Estat:** DOCUMENTAT i IMPLEMENTAT en branca candidata, no main, no proves reals ni desplegament. Decisions tècniques d'entorn, TTL i cobertura V1 proposades per a QA; no autorització de PRE/PROD. Vegeu #1771 i #1678. Cal validar permisos reals, PHP/MySQL/HTTP i Redsys abans d'activar.

## Identitat autoritzada confirmada (11/12/2026)

Al runtime privat PAY-DEV, després de les proves i autorització d'activació, configurar `SIF_PAYMENT_RECOVERY_OWNER_ACTOR_ID="meriem_developer"` i `SIF_PAYMENT_RECOVERY_ENABLED="1"`. Les plantilles versionades continuen amb el propietari buit i el flag a 0; no es crea cap compte ni credencial, i no s'ha modificat el runtime real.
