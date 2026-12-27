# Consulta alumne V12 · propietari transitori del dret REGAL i ACK FAC044

27/12/2026 · AL-008, AL-011, AL-025, FAC-044 · instrucció de Meriem:
continuar la implementació i integrar a main, mode transitori, cap flag activat.
Increment sobre #2415 i #2416; no és autorització de desplegament.

## Circuit acadèmic separat

- A Gestió de diners hi ha una acció de dret REGAL (no import) quan el registre
  té marcador de regal o el lector acredita el dret. Mateixa sessió, CSRF,
  permís d'edició, ACL d'ambdues matrícules i grants FAC044 READ/WRITE; HMAC
  INTRA→PAY i full read scope. Cap nou flag. DRAFT, READY, confirmació explícita
  i recuperació amb la mateixa referència. Un DRAFT no és executable.
- El propietari SIF verifica el dret CONSUMED, compra, titular documental
  congelat, l'operació original, CONSUME únic, compensació original no monetària
  i principal confirmat. Verifica imports zero i IDPAG individual, absència de
  documents fiscals, altres pagaments, lots i operacions a les matrícules de
  la parella, i el contracte del curs/hores del regal. No infereix titularitat
  del DNI, no duplica el regal i no escriu cap factura ni cap moviment.
- Requereix matrícula d'origen C i destí ja existent 0/1/R, mateix document,
  codi/FACT_REL exactes i un únic destí actiu amb el codi. Si existeix canvi
  natiu, exigeix esdeveniment COMPLETED i ACK acadèmic exactes. Si no
  existeix esdeveniment (canvi WEB històric), exigeix tancament real i dates
  compatibles més autorització independent exacta de l'associació;
  no fabrica un UC071 ni modifica l'estat acadèmic.
- Reutilitza el fitxer de configuració privada FAC044 existent, el directori
  i la clau pública de confiança, les connexions centralitzades i els
  bloquejos FLOW, edició, WEB i shared all-channel fence existents. No es
  crea cap credencial, nova configuració runtime ni bypass. La connexió
  WEB existent necessita el permís de l'operació nativa sobre regal.USAT.
- Autorització: fitxer privat de custòdia independent
  `gift-right-transfer-<request UUID>.json` amb `payload` i `signature`
  en base64, signatura SHA256 del payload amb la clau privada independent.
  Payload JSON de vuit camps: `schema=FAC044_GIFT_RIGHT_APPROVAL_V1`,
  `request`, `actor`, `scope_hash`, `action=ACADEMIC_RIGHT_ONLY`,
  `approval_ref`, `valid_from`, `valid_until` (UTC amb sis decimals).
  Els cinc primers es generen al DRAFT. El propietari independent ha de
  acreditar la parella i el canvi històric/natiu abans de signar; l'aplicació
  no signa ni publica el fitxer. No s'autoritzen imports ni factures.
- El journal immutabilitza PREPARE abans de la CAS de WEB
  (només `regal.USAT` del valor origen al destí exacte) i ACK després de
  verificar la projecció real i el mateix scope. Si falla qualsevol COMMIT,
  es recupera la mateixa referència. No es reemet ni es torna a consumir.
  Si el canvi WEB ja és durable, la recuperació només acredita ACK; no
  necessita una nova autorització per tornar a escriure WEB. Si falta
  l'efecte WEB, requereix la mateixa autorització vigent. Un PREPARE sense
  ACK bloqueja l'acreditació econòmica del regal. Es rebutgen cicles,
  duplicats, salts d'origen i substitució de la prova.
- El lector diferencia RIGHT_TRANSFERRED (destí amb ACK i document del
  titular), RIGHT_MOVED (origen original) i CHANGE_UNVERIFIED (pendent);
  RIGHT_TRANSFERRED **no** esdevé CONSUMED_VERIFIED per als propietaris
  de devolució/anul·lació. Gestió de diners manté imports no acreditats
  com a caixa del beneficiari. No es dedueix disponibilitat de principal.

## Altres correccions

- `pending-refunds.php`: els propietaris de wallet i REGAL gestionen
  les seves transaccions. Ambdós queden exclosos tant del BEGIN exterior
  com del COMMIT exterior. El wallet preexistent podia respondre amb
  commit incert/503 després de finalitzar correctament; no es toca el writer.
- La revalidació d'un rebut històric individual permet afiliació USOC si
  el propietari de família acredita exactament AFFILIATE_DISCOUNT, un únic
  membre, família econòmica buida i cap intenció PAY pendent. Conserva el
  lector autoritzat del rebut individual, no degrada USOC finançat a CURS.

## Proves locals

- PHP WASM CLI: lint dels fitxers PHP modificats; 38 assertions PASS
  `gift-right-transfer-sqlite.php`: journal real SQLite, CAS condicionada
  de regal, commit tallat i recuperació, traspàs successiu, rebuig de cicles
  i termes/scope d’autorització invàlids, proveïments originals preservats i lectura
  d'origen/destí/pending, identitat canviada. No és un MySQL E2E.
- 188 PASS `student-wallet-direct-transfer-sqlite.php`; 43 PASS
  `student-wallet-summary-no-db.php`; 10 PASS `student-wallet-case-sqlite.php`;
  14 PASS `fac044-course-change-multi-receipt-no-db.php`.
- Node: wallet, free-transfer, gift-right-transfer, dev-seguretat
  (94 PASS / 0 FAIL), V12 paritat estàtica, HTML i invoice-route PASS.
  Browser fixture V12 omès (Chromium/jQuery no provisionats).
- Manifest PAY incorpora els dos fitxers nous. Sense canvi de flags ni
  fitxers de secrets, sense dades reals, distribuïdor/FTP o prova DEV.

## Pendents explícits

- El traspàs del dret requereix destí acadèmic ja creat; no és un productor
  autònom de matrícula ni tancament Moodle. Falta qualificar amb el WEB/SIF
  real els bloquejos i la recuperació en MyISAM, i integrar amb el productor
  de canvi/baixa REGAL quan calgui crear i tancar la matrícula.
- Les noves F1/rectificatives parcials d'una reassignació lliure FAC044,
  els grafs monetaris amb compensacions i múltiples arrels barrejades,
  i l'atribució històrica a documents no acreditats no es donen per
  resolts. Es manté REVIEW per no crear fiscalitat o saldo fictici.
- No hi ha GO de DEV/PRE/PROD. Les comprovacions físiques MySQL/HTTP,
  firma del propietari i permisos efectius del compte WEB, i QA visual
  amb les maquetes reals continuen pendents.
