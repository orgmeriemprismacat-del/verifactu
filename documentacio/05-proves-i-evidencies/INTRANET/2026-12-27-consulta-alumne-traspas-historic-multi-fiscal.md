# Consulta alumne · traspàs d'un lot rebut i partició fiscal UC071

27/12/2026 · AL-008, AL-011, AL-025, FAC-044 · instrucció expressa de Meriem:
continuar les reassignacions fiscals amb nova F1/rectificativa, els traspassos
històrics complexos i el dret REGAL; integrar el codi amb main, mode transitori,
sense activar cap flag. Increment de codi, no canvi de criteri fiscal, no GO.

## Propietari i límits

- FAC044 lliure: el saldo romanent en un lot rebut ja no queda exclòs per
  no ser el UUID del cobrament original. Descoberta prèvia acotada (200
  matrícules, 256 arestes), FLOW i WEB ordenats, relectura sota bloqueig;
  la genealogia del snapshot continua comprovant cronologia, CONSUMES,
  reversions, import i coherència del ledger. Es revalida cada fill amb
  el manifest i segell per àmbit originals, el journal complet PREPARE/ACK,
  i el rebut físic i l'aprovació actual del titular. Per a UC071 anterior,
  exigeix també tancament acadèmic; per a FAC044 amb reserva, l'esdeveniment
  de confirmació del traspàs. L'arrel física individual ha de continuar
  acreditada pel lector autoritzat (inclòs el lector comptable existent);
  un origen compartit sense prova especialista continua REVIEW. El nou
  moviment només consumeix el lot actual, mai l'arrel o un saldo agregat.
  La signatura fiscal independent, la protecció, les reserves, el consentiment
  nou i el writer/projector únics continuen sent obligatoris. El mateix
  lector s'utilitza al resum i a la captura privada del consentiment.
- UC071: en el productor privat existent PREPARED/READY, el preflight
  conserva exactament totes les assignacions d'un cobrament confirmat
  dividit entre diversos documents F1, en lloc d'exigir una única factura
  i un únic lot per rebut. Verifica totes les files del rebut, IDPAG,
  imports, atribució íntegra nativa, proves vigents de titularitat,
  correspondència amb el pla signat i absència de consums/reserves previs.
  L'emissió continua sent UC074/UC005 i InvoiceService, amb els mateixos
  controls i idempotència. No crea un pagament ni emissor alternatiu.
- La preparació no és autorització fiscal. Les reassignacions lliures
  FAC044 que requereixen crear F1 i rectificativa encara no disposen del
  productor fiscal específic; UC071 continua limitat al canvi de curs i
  als supòsits aprovats de documents complets i arrels directes. Lots
  amb més d'una arrel, compensacions, atribucions històriques sense
  document físic o scope ambigües continuen REVIEW. No es converteix
  el graf d'observació de #2414 en autorització monetària.
- REGAL: encara no s'implementa la migració operativa del dret redimit a
  una altra matrícula. No es modifica el dret consumit, USAT, el principal
  del comprador, la factura ni el codi de regal. Necessita un propietari
  acadèmic amb journal per origen/destí i recuperació WEB/SIF, sense
  duplicar la redempció UC017. No s'ha habilitat una simulació.

## Proves

PHP WASM CLI local: lint dels fitxers canviats; 188 assertions PASS
`student-wallet-direct-transfer-sqlite.php` (journal SQLite, segell, ACK,
rebuig d'arrel o fill alterats, descobriment d'ascendents); 14 PASS
`fac044-course-change-multi-receipt-no-db.php` (partició exacta, negatives
d'import, factura, estat, IDPAG i cobertura nativa); 43 PASS
`student-wallet-summary-no-db.php`; 10 PASS `student-wallet-case-sqlite.php`.
La verificació d'un segon traspàs complet contra WEB/MySQL, els bindings
natius UC071/FAC044 amb dades reals, la connexió fiscal, Moodle i el
desplegament FTP/HTTP de DEV no s'han executat. Sense migracions, credencials,
nous flags ni activació dels existents. No es declara paritat funcional
o visual completa.
