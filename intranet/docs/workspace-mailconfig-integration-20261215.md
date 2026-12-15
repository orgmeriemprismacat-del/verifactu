# Integració de la configuració permanent de correu a Intranet

15/12/2026. Abast: reutilitzar MailConfig.php aportat en la migració del 14/12, per al transport compartit que consumeix CUR-010 #2194 i la resta de wrappers. Branca apilada a #2165; no duplica PHPMailer, signatura ni servei de correu. El fitxer existent de migració local és la font del candidat; no crear una política divergent entre WEB i INTRANET. Els DocumentRoots són independents: en desplegament ha de coincidir el fitxer de configuració de cada aplicació (mateixa versió i validació), no dues implementacions. Les funcions de formularis WEB no són invocades pels wrappers d'Intranet.

- MailSMTPComvive usa MailConfig::configure i ::send, conserva constructor, From, To, Reply-To, cos, signatura i resguard; wasSent() informa si el transport accepta el missatge. False no autoritza reintents automàtics.
- MailSMTPComviveBBCC reutilitza la mateixa configuració i conserva addAddress/addBCC/send; el transport no s'executa si la configuració o les capçaleres principals no són vàlides.
- WORKSPACE_ENABLED=false tal com a la font local. Les identitats @prisma.cat NO enviaran amb aquesta configuració fins a activar-la explícitament en el desplegament autoritzat. No desplegar parcialment: validar tots els consumidors i comptes amb la migració conjunta. @formacio.prisma.cat conserva Comvive autenticat. No activar ni copiar secrets. No incorporar la contingència temporal MailMigration ni redirigir resguards.
- Les proteccions DEV QA i la política PRE són del circuit compartit/consumidor; no enviar des de l'escriptor acadèmic o abans de commit. No donar per implementada la composició d'Estat dels cursos.
- Prova offline preparada amb transport fake. PHP 8.5 i prova SMTP QA conjunta pendents. Cap canvi de runtime, FTP, flags, merge o enviament real.

Inventari: impacte transversal en transport de correu, cap canvi d'estat funcional ni QA de CUR-010 o altres pantalles. Conciliar #2165/#2164 i el fitxer WEB abans de desplegar.

## Evidència offline 15/12
PHP CLI 8.4.24: lint MailConfig.php i test PASS; test fake PASS (8 comprovacions). Blobs exactes GitHub verificats amb git hash-object: configuració 713a5fe2d575e0efcc302ef06c27679b58923f83, prova ef81763b59891515275e1244980b5c339c0f6bcd. No PHPMailer real, PHP 8.5, xarxa SMTP ni Workspace activat. No valida wrappers ni enviament real.
