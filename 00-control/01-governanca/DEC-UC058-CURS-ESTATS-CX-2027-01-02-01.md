# DEC-UC058-CURS-ESTATS-CX-2027-01-02-01 — Continuació de pagament CURS amb històric C/X

**02/01/2027 · ACORDADA expressament per Meriem:** davant el segon pagament confirmat d'una matrícula amb el mateix IDPAG que una inscripció C, el correu mostra correctament el saldo però no l'enllaç. A la proposta de prescindir de les files cancel·lades, respon «exacte. ignora les 'C' i les 'X'».

## Regla acotada

- SUPERADA PARCIALMENT la unicitat física estricta de [DEC-UC058-CURS-FRACCIONAMENT-TRANSITORI-2027-01-02-01](DEC-UC058-CURS-FRACCIONAMENT-TRANSITORI-2027-01-02-01.md) al generador del recordatori: els altres registres del mateix IDPAG amb `INSC CURS` C o X no competeixen amb la matrícula del rebut. Tota altra fila del mateix IDPAG (inclòs estat NULL/desconegut) bloqueja l'enllaç. El registre del rebut ha de continuar elegible (0/1/M), mai C/X. No seleccionar un altre ID ni desambiguar PACK/GRUP.
- No canviar el cobrament, imports, assignacions, revocació, OTP, pagador, lectura WEB, flags o dades. No exigir eliminar cap inscripció històrica ni relaxar la unicitat davant dues matrícules actives. El circuit manté el recheck abans del SMTP i l'elegibilitat del saldo.
- Dependència de [DEC-PAY-INVITACIONS-OPAQUES-PERMANENTS-2027-01-02-01](DEC-PAY-INVITACIONS-OPAQUES-PERMANENTS-2027-01-02-01.md), ja acordada: les proves contra el main actual evidencien que el còdec emet ct2/ci3 però el filtre del correu només acceptava AES/ct1/ci2. Corregir únicament el filtre del mateix recordatori; ct2 únicament DEV, autenticat al productor amb la clau WEB abans de renderitzar (no guardar clau al payload), ci3 verificat contra entorn i IDPAG pel còdec existent, forma base64url canònica estricta. Els formats anteriors es mantenen. No alterar còdecs, cap altre emissor, missatge o política d'enviament.

## Evidència i operativa

- SQL extret de la consulta real en SQLite a memòria: 11 PASS; reproducció de la supressió antiga quan hi ha una germana C.
- PHP WASM amb PDO de prova i còdec real del main: `run-uc058-campus-fractions-original-no-db.php` 86 PASS (C/X, estats actius i NULL/desconeguts, dos rebuts sintètics d'1 € amb 58 € pendents, ci3/ct2, AES/ci2/ct1, revocació, alteració/entorn/IDPAG incorrecte), `run-uc058-course-mail-balance-payer-no-db.php` 15 PASS i `run-uc058-original-course-full-template-no-db.php` 28 PASS; 3 lints PASS. MySQL, HTTP, SMTP i hosting reals no verificats.
- Runtime modificat: només `sif/src/Service/CoursePaymentContinuationLink.php` i `sif/src/Service/OriginalPaymentMailTemplate.php` (destí FTP `htdocs/src/Service/`), dependència ja existent del còdec privat actual; cap fitxer de configuració o cron nou. Sense impacte funcional INTRANET. Cap desplegament, migració, mutació de dades, canvi de flags, enviament, pagament o reemissió de correus SENT.
