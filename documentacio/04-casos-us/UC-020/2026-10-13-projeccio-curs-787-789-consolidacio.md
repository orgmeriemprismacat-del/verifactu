# Consolidació #787 + #789 — projecció CURS WEB

DEC-PR-HYGIENE-2026-10-12-01. Base main `fb8cd13e93bf3a2d5e19d0d20017eb02f1d04c20`. Una sola candidata per la cursa #786, sense transplantar serveis fiscals ni activar cap entorn.

## Resultat

Una projecció antiga no pot llegir el saldo SIF abans del bloqueig WEB ni competir amb el settlement del mateix ID_INSC sense el mutex compartit. Ordre: connexions sense transacció ambient → GET_LOCK SIF.CURS → BEGIN WEB → SELECT matrícula FOR UPDATE → saldo SIF fresc → UPDATE WEB → COMMIT WEB → RELEASE_LOCK en finally. Refús de snapshots previs abans d'adquirir el mutex evita reentrada sobre una transacció del caller. Failures de BEGIN/UPDATE/COMMIT són errors, no confirmacions.

No usar GREATEST: un REFUND legítim pot reduir PAGAMENT. No crea una factura/CHARGE nou. Imports i càlcul del saldo es conserven; el canvi és serialització de projecció.

## Fonts preservades

- #787 head `877f2760f8416aa2f2164e94eec3daa67d0433dc`: mutex del settlement, dos tests de regressió adaptats i prova MySQL opt-in, dossier.
- #789 head `eb20e8df556e67fa2adde869e48fc965c404be5b`: lectura després del lock WEB, guards de transacció/commit/update, proves de cursa/rollback i runner, dossier.
- Sis blobs copiats EXACTES; tres fitxers reconciliats. [Manifest](2026-10-13-projeccio-curs-787-789-manifest.json) conté les 11 entrades font (9 paths distints), heads i procedència.
- Main no ha canviat cap dels tests #787 des del seu merge-base, verificat abans de portar-los. No es perd codi paral·lel de main. Només es modifica el servei de projecció i tests; documents afegits.

## Proves reals locals

PHP 8.3.6: **15 PASS / 0 FAIL** al runner pur amb PDO fake (7 escenaris de #787 i 6 de #789, més 2 de BEGIN/UPDATE false); lint d'11 PHP rellevants sense error, incloses quatre dependències de main copiades exactes només al checkout mínim local. [Transcript](../../05-proves-i-evidencies/2026-10-13-course-web-projection-union.log). S'adapta el fake SIF de #789 als named locks i la prova de snapshot de #787 al guard anterior al mutex, conservant el rebuig. La fixture fake no és MySQL real.

**NO EXECUTATS:** script MySQL opt-in de dues connexions, dues proves d'integració, suite global, HTTP/browser/Redsys, hosting/FTP/PRE/PROD. #791 i altres escriptors legacy PACK/GRUP tenen abast separat; no es declara tancat el risc transversal de tot el ledger.

## Estat

CODIFICAT en candidata, PROVAT LOCALMENT només l'abast pur/lint. DRAFT / NO-GO d'entorn. Les fonts #787/#789 són tancables com a candidates duplicades després de rellegir els hashes i el cap consolidat; branques/commits i tots els pendents preservats. No significa fusió a main ni desplegament o acceptació de concurrència MySQL.
