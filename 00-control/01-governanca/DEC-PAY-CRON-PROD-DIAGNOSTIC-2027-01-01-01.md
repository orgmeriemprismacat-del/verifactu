# DEC-PAY-CRON-PROD-DIAGNOSTIC-2027-01-01-01

**Aprovació:** Meriem, 01/01/2027. Revisar crons de PROD, rutes i restriccions,
sense activar flags, duplicar cobraments ni perjudicar la migració.
**Motiu:** pagament real no reflectit; informes amb noms antics, portes SMTP i
sense heartbeat Redsys acreditat. L'absència de factura precedeix PDF i SMTP.
**Abast:** alias canònics en ruta CLI real (inclòs llançador PHP), heartbeat separat
d'arrencada Redsys, diagnòstic de portes de correu CURS, supervisor i perfil SMTP.
No canviar l'autorització, ni el tractament dels callbacks, la idempotència, la
numeració fiscal, la migració, ni les files econòmiques o cues.
**Alternatives descartades:** repetir el cobrament, treure gates de PROD, reenviar
manualment callbacks, activar SMTP o refabricar una factura sense evidència signada.
**Evidència:** informes aportats per la responsable: PDF IDLE, avisos interns i
factures manuals BLOCKED, supervisor SMTP_SEND_FAILED. No acrediten una
notificació bancària ni l'estat econòmic del cobrament.
**Verificació:** proves offline de noms, arrencada i alertes; verificació hosting
i consulta local de notificació/cua pendents. No GO per al cobrament concret.
**Impacte INTRANET:** cap canvi de funcionalitat ni ACL.
