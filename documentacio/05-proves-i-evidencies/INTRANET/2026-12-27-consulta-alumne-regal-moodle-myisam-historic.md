# Consulta alumne V12 — REGAL amb campus, recuperació WEB i lots històrics (27/12/2026)

Seguiment tècnic de DEC-INTRA-CONSULTA-V12-CINC-HTML-2026-12-26-01,
DEC-FAC044-CONCILIACIO-REBUT-MIXT-TPV-2026-12-27-01 i del productor #2421.
Meriem ha encarregat explícitament completar els circuits en mode transitori,
sense activar cap flag. No s'aprova una nova regla fiscal ni un moviment
econòmic sobre REGAL. AL-008, AL-011, AL-025 i FAC-044.

## REGAL acadèmic V2

- La petició normal des de Consulta alumne manté els selectors d'any, mes,
  curs i UUID. El servidor INTRA construeix el pla real a través de
  IntranetCourseChangeMoodle i les connexions centrals CURRENT/OLD,
  amb verificació de l'aula i l'usuari, la pertinença manual i el rol alumne,
  absència d'ambigüitat entre campus i d'una altra matrícula que necessiti
  l'accés. El navegador no pot enviar el pla, IDs Moodle ni ACK.
- SIF valida que les aules corresponen a l'estat (0/1/M), PERENNE i grup
  de la matrícula WEB real. Congela pla, empremta d'origen i edició de destí
  sota l'autorització independent FAC044_GIFT_RIGHT_APPROVAL_V1. V1
  PREPARED antics continuen llegibles/recuperables.
- Abans de tancar l'origen, reserva l'IDPAG, confirma PREPARED SIF i
  confirma el journal WEB existent en PAY_PENDING. Es comproven l'esquema
  i la disponibilitat de paid_moodle abans de començar si hi ha aula activa.
- Recuperació de taules InnoDB/MyISAM i combinacions: tancament d'origen
  amb CAS i marcador UUID, alta única amb l'IDPAG reservat, verificació
  de la còpia i publicació del destí en el journal. Si una escriptura
  MyISAM persisteix malgrat una interrupció o rollback, es reprèn
  l'efecte exacte (tancat, destí creat o journal avançat). Cap MAX(IDPAG),
  cap segon IDPAG i cap reclamació d'atomicitat multifila a MyISAM.
  Les lectures INTRA detecten una reserva per IDPAG encara sense target_id.
- Amb pla Moodle, el journal WEB queda MOODLE_PENDING. L'INTRA rep
  la continuació HMAC de PAY amb empremtes del pla, origen, usuari i destí.
  El propietari natiu pren els mateixos locks WEB d'origen/destí, verifica
  el journal i la signatura de l'etapa per empremta, elimina les pertinences
  originals mitjançant finishVerified i acredita l'absència amb lectura
  posterior. La comprovació de campus alternatiu i matrícula compartida
  és obligatòria. La fase COMPLETE amb paid_moodle i certificat de pla
  exacte és el prerequisit de PREPARE/CAS regal.USAT/ACK SIF.
  Amb ACK existent no es torna a esborrar una pertinença.
- Si no hi ha aula, no s'obre cap connexió Moodle i es continua directament.
  Els errors es recuperen amb la mateixa UUID, no amb nova autorització
  o una alta diferent. El comprador, CONSUME original, compensació,
  CHARGE i factura no es modifiquen.

## Grafs històrics acreditats

- StudentWalletFamilyEvidence ja no busca un UUID de lot fiscal lògic
  a la taula física com si fos un pagament nou. Reutilitza el lector de
  logical lots i bloqueja el moviment físic i l'assignació de la línia.
  Comprova identitat immutable, moneda, import, matrícula, UUID lògic
  determinista, factura i línia exactes. Se segueixen revalidant totes les
  operacions ancestrals i els ACK originals: no n'hi ha prou amb l'IDPAG.
- CourseTermsFundEvidence i la lectura de membre seleccionat utilitzen
  les assignacions lògiques verificades, no la totalitat del moviment
  físic fraccionat. Continuen exigint cobertura del rebut, certificat
  de propietat vivent i consentiment concret. Marca REGAL I explícita
  pendent del CAS no es tracta com a caixa ordinària.
- Això cobreix lots fiscals acreditats amb enllaços històrics natius i
  consums previs verificables. No legalitza un fill històric que barreja
  arrels sense partició durable, el consum extern sense prova de titularitat,
  l'atribució històrica especialista amb família no bloquejada o la
  compensació sense document/assignació. Aquests camins continuen REVIEW.

## Validació

PHP WASM lint PASS. Fixture SQLite REGAL: 79 comprovacions, incloent
fronteres de commit independents reserva→tancament→alta→journal→ACK,
rebuig d'un ACK absent/modificat, pla ambigu i marcador manipulat. El
fixture comprova les DML reals; no és MyISAM/MySQL físic ni campus actiu.
Wallet: 199+43+10 comprovacions, incloent identitat de lots fiscals
fraccionats, canvi d'import, factura, línia, pagament i UUID. Partició
fiscal UC071: 14 comprovacions (sense emissió). Propietari FAC044:
suite dedicada PASS; 20 suites JavaScript de Consulta alumne PASS.

## Límits i operació

Sense flags nous ni activats, configuració/credencials intactes, no hi ha
migració aplicada ni desplegament. Cal disponibilitat real dels dos campus
DEV amb els pins existents INTRA_MOODLE_CURRENT_DEV_DATABASE i
INTRA_MOODLE_OLD_DEV_DATABASE per a les aules actives; journal WEB existent
amb paid_moodle. Sense BD real, HTTP HMAC, FTP i dades reals, NO GO operatiu.
L'emissió fiscal lliure FAC044 amb noves F1 i rectificatives parcials
requereix el productor i segell de reassignació propis; no es reutilitza
un fals UC071. Romanen pendents els grafs mixtos sense partició
acreditada. No es dona per acabada tota Consulta alumne.
