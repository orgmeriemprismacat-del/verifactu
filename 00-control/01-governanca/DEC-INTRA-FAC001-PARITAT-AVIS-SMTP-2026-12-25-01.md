# DEC-INTRA-FAC001-PARITAT-AVIS-SMTP-2026-12-25-01 — Paritat visual i distinció de registre/evidència TPV

**Petició de Meriem 25/12/2026:** vuit correccions segons captures (capçalera de Factura abans de pagar; filtres d'amplada completa; icones de color sense cercle; detalls i incidència més estètics; SMTP no funciona; factura manual desactivada; molts SIF: Discrepància).

## Contracte

- Capçaleres centrades degradat #496baa–#264987 de UC004; formulari/cerca d'amplada disponible; quatre icones sense cercle ni fons, colors semàntics i focus accessible. Dues finestres amb estat destacat i blocs de dades/comprovacions. Shell, scroll ps, filtres i paginació intactes.
- L'API SIF conserva contracte i comprovacions: `SIF_CHARGE_WITH_UNCONFIRMED_SOURCE` és un cas específic després de verificar un CHARGE únic i exacte, mètode REDSYS, CONFIRMED i assignacions completes a factures existents. No és absència de cobrament ni discrepància d'import. La projecció INTRA mostra `REGISTERED_EVIDENCE_PENDING` dins de Registrats, amb avís visible i codi preservat; discrepància real GESTIÓ (import/ambigüitat/candidat titular) manté Per revisar. Altres conflictes, duplicats, pendents, cobertura i gates intactes. No acredita notificació signada ni elimina necessitat d'investigació.
- Factura manual segueix només per autorització amb absència verificada a ambdues fonts i handoff vàlid. Explicar el motiu del botó deshabilitat i recompte d'operacions aptes. La captura mostra zero no registrats; no inventar elegibilitat ni facturar de nou imports històrics/existents. 
- Incidència: **SUPERADA PARCIALMENT** DEC-INTRA-FAC001-INCIDENCIES-2026-12-25-01 només pel bloqueig de constants de test SMTP legacy: política explícita `MailConfig::sendTpvIncidentQa` exclusiva d'aquest canal intern a DEV, sota el mateix `SIF_NOTIFICATION_SMTP_ENABLED=1` i `SIF_DEV_SMTP_TEST_RECIPIENT` intern configurat, un únic destinatari QA, Comvive autenticat TLS, sense CC/BCC/adjunts, assumpte fix traçable, cap altre enviament. Les constants globals SEND/TEST/WORKSPACE no canvien ni s'activen. El `send()` genèric conserva bloqueig. Perfil privat Secretaria original, cap credencial/log PII; diagnòstics acotats per gate/QA/perfil/transport/llibreria/política/incertesa. Sense activació efectiva de runtime. Els altres controls i la deduplicació de sessió continuen intactes.
- No DDL ni escriptures econòmiques, cap canvi SIF, ni ampliació a PRE/PROD. Alternatives descartades: considerar tot cobrament històric no registrat al SIF, permetre facturar moviments existents, activar SMTP general o admetre adreça del navegador.

## Evidència
DOCUMENTAT/IMPLEMENTAT: FAC-001, projecció, CSS, JS, pàgina, incident i política MailConfig. PROVAT: PHP WASM 8.5 lint i proves locals de classificació (inclosa discrepància real preservada), SQLite només lectura, handoff, incidències i política QA amb transport doble; Node shell/DOM PASS. Cap SMTP real. Chromium local no disponible (binari absent), visual/HTTP/MySQL/SMTP/FTP i desplegament NV. No modificar flags físics ni garantir resultats del CSV real sense reanàlisi.

**SUPERADA PARCIALMENT PER [DEC-INTRA-FAC001-HISTORIC-INCIDENCIES-2026-12-26-01](./DEC-INTRA-FAC001-HISTORIC-INCIDENCIES-2026-12-26-01.md)** pel que fa a classificació històrica i dimensions dels modals. La resta de controls continua vigent.

**SUPERADA PARCIALMENT PER [DEC-INTRA-FAC001-COLORS-2026-12-27-01](./DEC-INTRA-FAC001-COLORS-2026-12-27-01.md)** només quant als colors de les icones de les accions; resta vigent la resta del contracte.
