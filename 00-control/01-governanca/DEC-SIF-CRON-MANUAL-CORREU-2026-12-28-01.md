# DEC-SIF-CRON-MANUAL-CORREU-2026-12-28-01 · Consumidor de correu manual

- Aprovació: Meriem, 28/12/2026, conversa Factura manual: revisar el cron d'enviament de correus de factures manuals, corregir pendents de codi i integrar main en mode transitori, cap flag activat.
- Evidència reportada per la responsable: factura independent emesa, PDF preparat, dues files de cua PENDING amb NEXT_ATTEMPT_AT NULL (resguard v1 i opcional v3). Això acredita reserva, no execució cron/acceptació SMTP. No es coneix la causa física sense l'informe privat; no manipular les files.
- Abast: UC058/FAC-010/011/012/036. Complementa DEC-SIF-CRON-MANUAL-2026-12-24-01, DEC-SIF-TRANSITORI-FLAGS-2026-12-24-01 i DEC-INTRA-FAC036-PARITAT-RESULTAT-2026-12-28-01. Consumidor recurrent original, perimetre manual exacte; gates previs (global, QA DEV coherent, mail manual específic, PRE, PROD, drenatge, transitori i gates de cada modalitat) preservats. No substitueix ni crea un segon cron, no canvia productors/versions ni el perfil Workspace.
- Corregir desajust DEV de la selecció de vinculades: no intentar preparar ni reclamar si el mateix gate que requereix el compositor està tancat. Pedir la mateixa identitat/hash en el claim i revalidar el gate abans de dispatch. Verificar connexions SIF/WEB reals (també DEV), arrel documental privada configurada i llegible, perfil i llibreria SMTP/TLS abans del lot. Un error global de custòdia no ha de marcar fallides totes les files pendents. Lock privat no bloquejant entre àlies i CLI històric, sense substituir el claim transaccional DB; no sobreescriure l'informe del procés actiu.
- Les esperes de PDF/conciliació continuen amb ajornament segur; si hi ha una indisponibilitat 503/PDO anterior al claim, ajornar cinc minuts amb UPDATE condicionat per identitat, PENDING, referència de destinatari i data anterior. No modificar SENDING/FAILED/CANCELLED, ni repetir SMTP ambigu. Els errors de prova fiscal/recipient segueixen a revisió; cap reintent automàtic posterior al claim. Una espera tècnica es marca explícitament per a revisió operacional. No revertir una emissió.
- Resultat privat: error de configuració específic sense dades sensibles ni missatges raw; agregats de selecció, SMTP acceptat, esperes, gates, pendents elegibles, inflight i històric FAILED, sense doble recompte dels errors del lot. Si no es coneix SIF_ENV, no etiquetar DEV per defecte en aquest cron. Manté noms d'informe originals i de l'àlies. No obre cap endpoint HTTP.
- Alternatives descartades: activar SMTP, canviar destinataris, reenviar factura, restablir totes les files PENDING/FAILED, saltar les validacions del PDF, desbloquejar els terminals o executar el genèric de correus.
- Proves: lint PHP WASM dels set fitxers PHP nous/modificats; proves sense BD de diagnòstic, plantilla independent/linkada, supervisor i noms d'informe (40). Sense execució de cron de negoci, enviament, pagament, emissió o proves SMTP/DB del hosting. DEV/PRE/PROD NV. Sense DDL, secrets o flags modificats.
- [Runbook d'FTP i diagnòstic](../../documentacio/07-operacio-i-desplegaments/FAC036-CRON-CORREU-DEV-2026-12-28.md).

### Seguiment 29/12 · Separació de la lectura SMTP de la connexió d'enllaços

En el mateix abast aprovat, el log DEV `MANUAL_SMTP_WEB_CONNECTION_FAILED`
i la confirmació de configuració `web_dev` justifiquen corregir la dependència
innecessària del preflight de correu respecte del fence de projecció.
No es confirma encara quina comprovació física concreta ha fallat. Només el
cron manual DEV transitori amb els gates de correu vigents crea una sessió WEB
nova i comprovada de lectura per a SMTP, sense exigir la qualificació de
l'escriptor. Les invitacions/verificacions de cobrament continuen amb
`makeLegacy` i tots els controls originals per demanda; no es promociona
la sessió lectora ni s'autoritza cap escriptura addicional. Es manté
la comprovació de base real i els requisits d'identitat fiscal, PDF,
destinatari, custòdia del link i claim UC058. Sense flags ni migracions;
cinc suites sense BD i sis lints PASS, desplegament i acceptació física NV.
