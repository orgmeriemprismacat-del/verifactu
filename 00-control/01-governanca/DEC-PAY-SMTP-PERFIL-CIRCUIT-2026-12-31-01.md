# DEC-PAY-SMTP-PERFIL-CIRCUIT-2026-12-31-01

**Acordada per Meriem, 31/12/2026.** Els workers i diagnòstics de PAY/SIF a PROD han de recuperar els perfils originals com a DEV, sense cap compte SMTP global. Completa DEC-WEB-PAY-MAILCONFIG-2026-12-30-01 i substitueix els requisits antics de variables globals SMTP als workers.

| Circuit | TIPUS actiu a WEB.params |
| --- | --- |
| CURS, PACK, GRUP, REGAL, rebuts de pagament, UC002 manual i UC049 | autentificacioPagament |
| Canvi de curs USOC, baixa, descompte tardà i família, avisos de workers i d'incidències AEAT (font existent DEV) | autentificacioSecretaria |
| Reclamacions de deute, devolucions UC028 (resguard) i FAC044 (avisos interns) | autentificacioGestio |

Meriem ha confirmat explícitament Gestió tant per al resguard de devolució com per a avisos interns. Els perfils de reclamació, baixa i canvi de curs corresponen a l'original; els circuits nous segueixen la categoria funcional indicada, no una adreça inventada. No es canvien els destinataris, plantilles ni propietaris de notificació.

- SELECT acotat a un únic perfil vigent (DATAI/DATAF), amb rol WEB del runtime (SIF_LEGACY_DB_DSN) i identitat real de la connexió verificats. Ni canvis de BD ni fallback; un perfil invàlid, duplicat o absent bloqueja únicament el correu del circuit abans de reclamar-lo.
- MailConfig conserva Workspace relay IP/TLS sense autenticació per a @prisma.cat i Comvive TLS autenticat per a @formacio.prisma.cat. No s'exposen credencials, adreces ni valor de params als diagnòstics.
- El worker genèric resol el transport per plantilla autoritzada, no per dades del navegador. La resta de crons especialitzats que ja usen perfils originals conserven els seus gates específics.
- La preflight PROD V6 valida els perfils de treballador (Pagament, Secretaria, Gestió) i també els dos perfils d'inscripció WEB. Manté la preflight de Redsys i PDF, sense transaccions bancàries ni enviaments SMTP; no és prova d'acceptació de missatges.
- No s'activa cap flag, no s'aplica cap migració, no es fa cap pagament, no es contacta AEAT i no s'executa cap enviament de correu. QA DEV conserva la redirecció actual, PRE/PROD els destinataris que ja tenien autoritzats.

**Acceptació pendent:** desplegament FTP i informe privat V6 del servidor, comprovació real dels perfils vigents i autorització de relay per IP. El canvi de codi no implica un GO de producció.
