# UC-107 · Recuperació del comprovant segur des del portal o secretaria

**Decisió aprovada:** [DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03](../../../00-control/01-governanca/DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03.md).
Confirmació de la responsable: l'alumne podrà accedir al nou enllaç
des del seu portal o sol·licitant-lo a secretaria.

**Baseline rellegit:** main 23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c,
16/10/2026. Implementació preparada a
feat/uc107-confirmation-recovery-portal-secretary-20261016.
No es modifica original/, codi-drive/, SIF/fiscalitat ni
cap guard de preus, ni es reactiva V1. No es pressuposa desplegament.

## Límits de fonts i estat anterior

- #1008 / #1011 / #1024 / #1028: matrícula persistent, protecció
  duplicats, rebuts UC-107 V2, transport PAY i recuperació d'intents
  acadèmics ja estan integrats al main. Aquest lot no els copia.
- intranet-alumne/pagaments-cursos.php i
  intranet-alumne/inc/CampusPaymentSession.php: UC-106 integrada;
  el mòdul permet consultar matrícules i recuperar un enllaç
  **de pagament**, però no el **comprovant V2**. Es conserva
  intacta la regla deutor/checkout d'UC-106 i s'afegeix una acció
  de confirmació independent que també s'ofereix si ja està pagat.
- intranet/enllac-pagament-curs.php: entrada de secretaria ja
  autenticada; s'hi afegeix únicament navegació a la nova pantalla.
- El codi original/codi-drive no tenia un emissor amb aquestes
  comprovacions V2; **no hi ha cap fitxer llegat que s'hagi de
  promocionar sense adaptació**. El portal Moodle complet (meus-cursos)
  encara no està materialitzat com a pàgina canònica independent:
  es reutilitza l'entrada actual pagaments-cursos.php i es deixa
  pendent integrar el menú real quan es disposi del layout verificat.

## Recorregut PORTAL → confirmació (sense nou pagament)

1. L'alumne obre pagaments-cursos.php, amb sessió
   CampusPaymentSession::open() i origen HTTPS coincident amb Moodle.
2. La pàgina mostra un botó «Obtenir confirmació segura»
   per fila aparentment elegible; el botó **no és autorització**.
3. El JS fa GET al mateix origen:
   ajax/cursos/obtenirUrlConfirmacio.php?idInsc=ID. No envia DNI,
   correu, USUARI, preu, IDPAG ni cap token de V1.
4. El servidor torna a validar la sessió real i l'usuari Moodle,
   i consulta la matrícula WEB per ID + USUARI exacte. Exigeix
   estat acadèmic 0/1, IDPAG positiu i no compartit per cap fila,
   incloses les baixes, i tipus individual I/R/nul/buit o T.
   D'altres casos, 409 neutre (sense revelar existència).
5. Recupera l'ID **existent**, no reserva IDPAG, no crea matrícula
   i no consulta imports pendents. La clau privada configurada
   produeix un nou Uc107ConfirmationTokenV2 amb scope
   COURSE (CURS/USOC) o TALLER.
6. El navegador només accepta URL PAY HTTPS del mateix entorn,
   path de confirmació permès i fragment uc107v2. Redirigeix
   sense posar el bearer a path/query HTTP. El transport PAY
   existent fragment → POST same-origin → cookie de vista → 303
   i els lectors V2 ja integrats fan la lectura final.

Resultat incert de credencial, sessió, DB, titularitat o configuració:
401/403/409/503 segons contracte, sempre amb missatge neutre,
sense tornar a inscriure ni iniciar cap cobrament.

## Recorregut SECRETARIA → enllaç verificat

1. L'operador entra a intranet/confirmacio-matricula.php,
   accessible des d'enllac-pagament-curs.php, amb
   LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/'),
   revalidació del rol vigent i identificació de l'actor.
2. GET només presenta el formulari i CSRF de sessió; cap bearer.
   El POST exigeix mateix origen HTTPS, token anti-CSRF per
   header i rol configurat explícitament a la variable d'entorn.
3. L'operador declara que ha comprovat la identitat i aporta
   referència interna d'incidència, sense DNI ni dades personals.
   L'ID de matrícula es verifica de nou contra WEB; es pot
   recuperar una fila individual USUARI=0 sense inventar
   un compte Moodle.
4. Abans de retornar el token, la base WEB ha de disposar de
   uc107_confirmation_reissue_audit amb motor InnoDB.
   S'hi insereix ID, actor, referència, SHA256 del token i data.
   **El bearer V2 no s'arxiva en clar.**
5. Només després d'un INSERT confirmat, el token arriba al
   navegador de l'operador, que el pot copiar per facilitar-lo
   personalment al titular verificat. No es fa SMTP automàtic.
   Absència de rols, identitat no verificada, taula/grant mancant,
   canvi d'entorn, matrícula compartida o error DB: fallada
   tancada sense lliurament.

La reemissió és una capacitat nova de confirmació; no reassigna
el RETURN_TOKEN durable de la matrícula inicial ni modifica
cobraments o factures. El master V2 no apareix als logs ni al repo.

## Classificació dels fitxers

| Ruta | Estat |
| --- | --- |
| web/inc/Uc107ConfirmationRecovery.php | NOU, codi privat compartit per portal/secretaria |
| web/database/migrations/2026_10_16_uc107_confirmation_reissue_audit.sql | NOU, DDL additiva preparada **NO EXECUTADA** |
| intranet-alumne/ajax/cursos/obtenirUrlConfirmacio.php | NOU, endpoint de lectura/URL amb autenticació Moodle |
| intranet-alumne/js/course-confirmation.js | NOU, redirecció segura fragment PAY |
| intranet-alumne/pagaments-cursos.php | ADAPTAT des de main, sense recuperar la UI antiga ni canviar regles de pagament |
| intranet/confirmacio-matricula.php | NOU, control d'accés + CSRF + verificació secretaria |
| intranet/js/uc107-confirmation-secretary.js | NOU, còpia privada per operador |
| intranet/enllac-pagament-curs.php | ADAPTAT, només enllaç de navegació, antic circuit de pagament intacte |
| intranet-alumne/config/uc107-confirmation-recovery.json | NOU, manifest de dependències i gates sense desplegament |
| web/tests/fixtures/uc107_confirmation_recovery_mysqli_model.php | NOU, fixture sintètic sense MySQL |
| web/tests/uc107_confirmation_recovery_no_db.php | NOU, regressió de titularitat, rols i integritat V2, **NO EXECUTADA** |
| intranet-alumne/tests/uc107_confirmation_navigation_contract_test.cjs | NOU, contracte de flux, **NO EXECUTAT** |
| DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03.md | NOU, criteri funcional aprovat |
| UC-107/README.md i registre-decisions.md | ADAPTATS, enllacen la decisió i preserven històric |

## Gates de configuració i seguretat

La nova recuperació està **OFF per defecte** sense
UC107_CONFIRMATION_RECOVERY_ENABLED=1. Necessita la mateixa
clau mestre que WEB/PAY utilitzen per interpretar V2
(UC107_CONFIRMATION_RECOVERY_MASTER_KEY); no inventar una clau
diferent ni enviar-la per correu. El fet de distribuir el secret
històric als processos del portal i la intranet necessita
**revisió de seguretat/arquitectura abans d'autoritzar el cutover**.
Una alternativa és un emissor privat WEB que conservi la clau
al seu límit de confiança; la decisió funcional de les dues
vies de recuperació no obliga a aprovar un transport insegur.

WEB_DB_* i PRISMA_COURSE_ACCESS_CODE_ROOT han d'apuntar
a recursos PRIVATS i del mateix entorn; la connexió de secretaria
requereix únicament SELECT d'inscripcions i INSERT restringit
a la taula d'auditoria. La DDL preparada no valida una taula
preexistent incompatible; verificar-ne motor, columnes,
índexs i grants abans d'aplicar-la per procediment autoritzat.

El manifest de canals separat identifica els nous fitxers i
la dependència del helper privat. No es modifica a cegues
sif/config/pay-domain-deployment.json, compartit amb altres
fronts (UC-016/UC-020d); reconciliar-ne el runtime quan es
prepari un release conjunt. El portal real i el menú del
campus no es declaren instal·lats.

## Proves preparades (no executades ara)

- web/tests/uc107_confirmation_recovery_no_db.php:
  propietari/altres usuaris, estats D/M, IDPAG compartida,
  G/P rebutjats, TALLER diferenciat, curs pagat sense
  validació de deute, role denegat, CSRF/identitat a
  endpoint, audit sense bearer, token V2 de l'ID original.
- intranet-alumne/tests/uc107_confirmation_navigation_contract_test.cjs:
  dependències, titularitat, no DNI/GET públic, fragment,
  credencials de campus, guard CSRF i auditoria.
- **Ajornades expressament al final:** UC107-FIN-01..17,
  HTTP real, Moodle autenticat, staff real, MySQL/DDL,
  compatibilitat de les dades, cookies, SMTP, Redsys,
  AEAT i E2E WEB/PAY/INTRANET.

**Estat:** DECISIÓ ACORDADA, codi candidat preparat,
tests no executats, entorn/secret/DDL/flags no configurats,
no GO de desplegament. **SUPERADA PARCIALMENT PER aquesta
decisió** la manca d'un camí funcional triat per a V1
que constava als dossiers 12/14/15; s'hi manté la
prohibició de reobrir el decoder V1 insegur.
