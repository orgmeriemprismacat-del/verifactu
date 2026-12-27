# Consulta alumne V12 — productor acadèmic REGAL (27/12/2026)

Seguiment tècnic de DEC-INTRA-CONSULTA-V12-CINC-HTML-2026-12-26-01, AL-008, AL-011,
AL-025 i FAC-044. Continuació expressament encarregada per Meriem, en mode transitori,
sense activar cap flag. No modifica la política comercial o fiscal.

## Implementació

- Nou camí natiu de Gestió de diners → Traspassa el dret de REGAL → Canvia de curs
  i crea la matrícula REGAL. Any, mes, codi i UUID són selectors, no autoritat
  econòmica. Reutilitza el gateway HMAC FAC044, full-read, WRITE, CSRF, DEV, els
  gates existents, connexions centrals i cobertura d'exclusió transversal.
- Extreu la prova real del dret consumit que ja usava el propietari de #2419:
  contracte immòbil del comprador, CONSUME, compensació original, identitat
  tipada, pagament confirmat, absència de moviments aliens i curs/hores adquirits.
  No considera REGAL un saldo disponible.
- El productor només admet origen encara no inscrit al campus (estat WEB 0,
  PERENNE 0), matrícula individual REGAL sense imports, certificació posterior
  ni vincle USOC o altres transaccions, i destí actiu amb hores compatibles i no
  duplicat. Verifica esquema transaccional WEB d'inscripcions i del registre
  acadèmic abans de PREPARE; no fa una mutació multifila MyISAM.
- La previsualització vincula l'edició i la fotografia real de l'origen a una
  autorització independent signada FAC044_GIFT_RIGHT_APPROVAL_V1. Mateixa
  ubicació privada i format que #2419, sense clau ni fitxer de runtime nous.
  El bloqueig d'edició, FLOW i la reserva IDPAG real per
  idpag_sequence i prisma_inscripcions_idpag_allocator precedeixen qualsevol
  nova matrícula. PREPARED del recurs GIFT_ACADEMIC_CHANGE es confirma al SIF
  abans de publicar la nova matrícula i tancar l'origen conjuntament a WEB.
- Registre intra_course_change_2007 existent amb identificadors reals i
  empremta exacta. La mateixa UUID reprèn la reserva i/o el destí publicat,
  sense tornar a reservar ni crear una segona matrícula. En una segona
  frontera durable, el propietari #2419 verifica aquest destí, valida la
  signatura de l'etapa i aplica PREPARE/CAS regal.USAT/ACK. El lector manté el
  dret en revisió mentre falti l'ACK. Cap document ni moviment fiscal nou;
  compensació i consum originals intactes.
- L'alta de destí copia la identificació tipada i els camps acadèmics permesos;
  no copia certificació ni assignació Moodle. S'utilitza l'estat acadèmic
  inicial existent. El codi PAY forma part del manifest de desplegament;
  versió de l'script INTRA actualitzada per cache.

## Validació local

PHP WASM: lint de PHP modificats, 58 comprovacions SQLite del dret REGAL,
incloses les DML reals de creació, tancament i journal en una transacció,
reversió i reintent, PREPARE/ACK, vinculació de signatura i rebuig de duplicat.
Proves wallet: 188+43+10 comprovacions PASS. Node: proves de ruta V12,
ACL, CSRF, controls de lectura i contractes de gestió de diners.
La prova V3 protegeix el component d'històric read-only específic,
no tot el fragment que conté també els botons de mutació autoritzada.

## Límits i següent pas

No s'ha fet cap prova de MySQL real, HTTP autenticat, FTP ni connexió Moodle;
no s'ha modificat cap secret, migració o flag, i **NO GO** operatiu.
L'origen amb accés real de campus (estat 1/M o PERENNE 1) requereix el
propietari Moodle natiu, pla d'eliminació, relectura i recuperació; queda
bloquejat i no s'ha substituït per un ACK fictici. Si inscripcions o el
journal WEB són MyISAM, cal productor de recuperació específic no atòmic;
el nou camí es bloqueja abans del PREPARE. Queden pendents les reassignacions
fiscals lliures FAC044 amb noves F1/rectificatives (el productor UC071 no
es reutilitza com a fals canvi acadèmic), i grafs amb arrels externes
mixtes/consums successius que no disposin de prova íntegra.
