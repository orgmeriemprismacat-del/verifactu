# DEC-INTRA-CORREU-WORKSPACE-AUDITORIA-2026-12-28-01 — Auditoria transversal del correu INTRANET

**ACORDADA expressament per Meriem, 28/12/2026:** revisar tots els enviaments de correu INTRANET, respectar la migració a Google Workspace, corregir el codi pendent i integrar main sense activar cap flag. Continuïtat de DEC-INTRA-FAC001-PARITAT-AVIS-SMTP-2026-12-25-01 i del criteri de domini aprovat el 28/12.

## Decisió i abast

- `@prisma.cat`: relay IP Google Workspace, `smtp-relay.gmail.com:587`, STARTTLS, ni SMTPAuth ni contrasenya. Enviar només des del domini autoritzat. `@formacio.prisma.cat`: Comvive `formacio.prisma.cat:587`, STARTTLS autenticat, contrasenya obligatòria. No recuperació automàtica per SMTP alternatiu ni redirecció a Gmail personal.
- Els constructors Mail, MailSMTP, MailSMTPComvive i BBCC mantenen MailConfig i els gates generals OFF. Els perfils Secretaria, Gestió, Coordinació, Consultes, Pagament i formulari es llegeixen via ConnexioWeb i una única fila vigent. Els punts llegats de perfil no pressuposen password Workspace; no es modifiquen textos, destinataris naturals ni escriptures de negoci.
- UC071 DEV (canvi de curs): el propietari de comunicacions i el journal de claim/acceptació resten; el transport local passa a MailConfig amb gate de notificacions QA existent, bústia interna, To i Reply-To QA, Message-ID estable i sense còpies ni adjunts. Si no hi ha gate configurat no s'envia. CUR010 DEV segueix el seu propietari de QA i aplica el mateix criteri de proveïdor/recipient. No es declara SMTP natural acceptat en DEV.
- PAY és un desplegament separat: perfils WEB dels workers Secretaria/Pagament i adaptador privat SIF segueixen el mateix contracte de domini, sense importar codi INTRANET ni duplicar outboxes. El transport CURS antic i els preflights admeten relay explícit; SMTP genèric autenticat existent es conserva. No canviar el propietari dels correus fiscals ni la custòdia de PDF, les cues ni l'idempotència.
- La contingència temporal de 14–15/12 ha vençut: shim sense enviament ni redirecció. Còpies arxivades i original immutable no són codi operatiu.

**Alternatives descartades:** forçar Comvive per a tots els remitents, reintroduir Gmail personal, activar constants globals/flags o donar per vàlida una prova de codi com a lliurament SMTP. Cap nova regla fiscal, canvi d'ACL, escriptura de configuració privada, migració SQL ni desplegament.

**Proves:** lint PHP i regressions focals sense xarxa; els tests de perfils empren PDO sintètic. No acrediten permisos reals, configuració Google Admin/IP, connexions SMTP ni recepció DEV/PRE/PROD. Veure PR i evidència de proves.

## Seguiment FAC-001 · error SMTP_LIBRARY

Després de #2539, referència DEV 8144e1651b5c52e7. La càrrega de la llibreria és anterior al transport; no acredita connexió SMTP. El carregador privat admet la font PHPMailer ja versionada a PAY/SIF, instal·lada localment al domini INTRANET mitjançant FTP; preserva autoloaders privats i rebutja fitxers incomplets, symlinks i conflictes. [Guia exacta de desplegament](../../intranet/app/EXTERNAL_DEPENDENCIES_2026-11-04.md). Prova real de llibreria local i 14 regressions PASS; SMTP/FTP NV. Cap flag ni ACL modificats.

## Seguiment FAC-001 · format de correu

A petició de Meriem, millorar la llegibilitat de la incidència. Capçalera PrisMa, estat amb el color de l'analitzador, motiu redactat, observacions de Secretaria al principi, dades de l'operació i comprovacions agrupades; codis i referències tècniques conservats al final. Assumpte amb categoria fixa i referència, sense dades personals. MailConfig admet únicament les categories explícites del mateix flux i conserva l'assumpte antic, controls DEV QA i bloqueig genèric. No canvia cap destinatari, regla de classificació, enviament, persistència ni flag. Lint i proves focals PHP WASM PASS sense SMTP real; visualització en client de correu/desplegament NV.
