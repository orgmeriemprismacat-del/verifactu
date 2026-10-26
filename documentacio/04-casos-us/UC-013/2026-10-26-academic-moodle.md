# UC-013 — tram acadèmic i Moodle integrat des del codi original

Continuació expressa de l'encàrrec: «tens tot el codi original» i completar-ne
la part acadèmica/Moodle. El codi existent permet implementar i provar aquest
tram; la manca de connexió a un campus real no és un impediment per completar
la integració local. Aquesta nota supera la qualificació de **codi acadèmic
pendent** de les notes anteriors, exclusivament dins l'abast descrit aquí.

S'apliquen DEC-FRAC-2026-10-11-04/05, DEC-SIF-2026-10-12 i
DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01. No s'aprova cap preu, criteri fiscal,
compte de desplegament o alta d'un alumne real.

## Procedència i adaptació

Fonts revisades: `original/intranet/Intranet.php`, el mètode canònic
`intranet/Intranet.php::realitzarCanviCurs_modalCanviCurs`, els SQL
`insertRegInscCanvi`, `updInscCanviCurs`, `buscarUsuariMoodle`,
`deleteMdlUserEnrol`, `deleteMdlRoleAssig` i els adaptadors de connexió originals.
Es conserven columnes personals/acadèmiques, curs/edició/grup d'origen, motiu de
baixa, retirada de matrícula manual i rols del context de curs a Moodle nou i
antic, i baixa de l'aula oberta quan PERENNE=1. La destinació queda en estat 0,
com en l'original: l'alta al curs nou correspon al flux d'activació posterior.

Adaptació selectiva, sense copiar el monòlit ni tocar `original/` o `codi-drive/`.
[Manifest de fonts, destinacions i hashes](2026-10-26-academic-moodle-manifest.json).
La nova implementació no reutilitza l'IDPAG ni la factura anterior, no copia
PAGAMENT a la destinació, no ignora una fallada Moodle, no mostra PII/SQL/secrets,
no usa imports calculats pel navegador ni envia els correus legacy directament.
La comunicació del canvi fiscal continua a l'outbox SIF existent.

## Recorregut implementat

1. El proxy canònic exigeix POST, sessió, permís d'edició, origen i CSRF. Només
   accepta referència SIF i motiu; no accepta destinació o imports del navegador.
   Gate acadèmic i rols propis OFF/buits per defecte.
2. Estat de preparació propi de l'actor i autorització signada SIF abans de
   qualsevol escriptura WEB: `course_change_academic_authorization` aplica el
   scope d'execució UC-013 i només permet un checkpoint REQUESTED compatible.
3. Lock MySQL per matrícula origen. Revalidació de tarifa/fons via preview SIF;
   la preparació congelada inclou ara les dates d'aprovació/vigència de la tarifa,
   preservant el mateix criteri que `web/inc/UsocFinancingTariff.php`.
4. Reserva autocommit d'IDPAG a la seqüència WEB compartida, amb el mateix lock
   `prisma_inscripcions_idpag_allocator`. Matrícula nova i quota congelada
   s'insereixen en una mateixa transacció. Les referències, aprovador i dates són
   els de la tarifa ja aprovada: aquesta operació no aprova un conveni nou.
5. Reserva persistent identificada per request; reintents recuperen la mateixa
   fila i congelen també el motiu. El bind SIF es confirma abans de tocar Moodle
   o tancar la matrícula d'origen.
6. Moodle nou i antic: les consultes han de funcionar i les identitats han de
   ser no ambigües. S'inspeccionen tots dos esquemes abans de retirar res. Es
   retiren les inscripcions manuals i els rols de l'edició i, si escau, de l'aula
   oberta. Una absència comprovada és idempotent; un error no és una absència.
7. Només després de les confirmacions Moodle es tornen a bloquejar i comprovar
   origen, destinació i quota. Tancament C de l'origen, PAGAMENT=0 i marcador
   acadèmic de destinació es confirmen junts a WEB. SIF revalida el handoff real
   i avança a LEGACY_COMPLETED.
8. Les rectificatives, factures i compensacions continuen en el pas fiscal
   separat amb aprovacions UC-074 per pagador i permisos UC-005. No es carrega
   ni es retorna diners al banc durant el tram acadèmic.

La pantalla de finançament inclou el botó explícit **Confirmar canvi acadèmic i
baixa Moodle**, visible només amb gate acadèmic. Cal consultar la preparació i
indicar el motiu. La matrícula/IDPAG seleccionats han de coincidir amb la preparació consultada. Davant una resposta incerta exigeix tornar a consultar l'estat
amb la mateixa referència.

## Fallades i recuperació

No hi ha transacció distribuïda entre servidors. Si falla el bind, queda una
reserva recuperable i l'origen/Moodle intactes. Si un campus ha confirmat la
baixa i l'altre falla, l'origen queda obert i sense marcador de finalització;
el reintent comprova l'absència al primer i completa l'altre. Si falla el handoff
SIF després del commit acadèmic, es reprèn la confirmació amb la mateixa reserva.
Un canvi d'identitat, de quota/vigència, de motiu o de fons provoca revisió i no
una nova matrícula. Les quotes revocades i els checkpoints en revisió no autoritzen
l'operació. No es promet recuperació automàtica davant contradiccions externes.

Compatibilitat provada amb les columnes i col·lacions latin1 del DDL original:
les concatenacions de marcadors converteixen explícitament el text a utf8mb4
abans de l'assignació, incloent preparacions PDO natives.

## Configuració i comprovació

`UsocCourseChangeAcademicRuntime` obre connexions PDO separades, sense credencials
ni servidors incrustats, només DEV/TEST. WEB-DEV queda fixada a `web_dev`; Moodle
nou i antic exigeixen pins explícits i bases diferents. Compte WEB independent
dels comptes SIF/lectura. TEST només accepta localhost i els tres noms de fixture
exactes `sif_test_uc013_academic_web/moodle/previous`.

Plantilla: `intranet/config/uc013-academic.env.example`. Gate
`SIF_USOC_COURSE_CHANGE_ACADEMIC_ENABLED=0`, rols
`SIF_USOC_COURSE_CHANGE_ACADEMIC_ROLES` buits, i comptes
`SIF_USOC_ACADEMIC_{WEB_WRITER,MOODLE,MOODLE_PREVIOUS}_{DSN,DATABASE,USER,PASSWORD}`.
Secrets fora del DocumentRoot. L'activació d'aquesta plantilla no s'ha fet.

`php intranet/preflight-usoc-academic.php` comprova configuració, pins, columnes,
InnoDB i seqüència amb lectures, sense reservar IDPAG, cridar SIF o retirar una
matrícula. No acredita grants d'escriptura ni autoritza desplegament. Igual que
el congelador WEB existent, el tram atòmic exigeix InnoDB: no converteix MyISAM
automàticament ni modifica DDL històric. El DDL original s'importa només a les
fixtures, on la conversió a InnoDB és explícita i sintètica.

## Proves i estat

15 proves d'integració acadèmica amb PHP 8.4 i MySQL 8.4, quatre bases sintètiques:
recorregut complet, replay, bind incert, fallada real de DELETE al segon campus,
handoff incert, tarifa canviada, actor/checkpoint indegut, API HTTP/HMAC real,
continuació fiscal UC-074/UC-005, gates/rols, quota revocada, MyISAM, identitat
Moodle ambigua, concurrència i motiu congelat. La prova HTTP usa també la factory
real de connexions i executa el preflight CLI comprovant que no canvia la seqüència
ni publica el secret. La prova fiscal arriba a 6 factures i compensacions de
10 EUR alumne / 25 EUR entitat a partir dels fons sintètics originals.

65 comprovacions de frontera HTTP Intranet i 26 assercions JS. Workflow UC-013
ampliat per executar la prova acadèmica amb els tres esquemes de campus/WEB.
Resultats detallats, regressions i hashes de la passada final:
[resultats-academic-moodle.json](../../05-proves-i-evidencies/uc013-2026-10-26/resultats-academic-moodle.json).

**IMPLEMENTAT i PROVAT LOCALMENT** el tram acadèmic/Moodle i la seva continuació
fiscal. La manca d'aquest codi ja no és un pendent. Sense connexions a campus o
bases reals, SMTP, Redsys o AEAT; sense commit/push/merge/desplegament. La suite
global i el recorregut complet del checkout/callback real continuen separats
d'aquest resultat. La qualificació fiscal de supòsits reals continua pendent.
