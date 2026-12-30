# FAC-044 / AL-012 · Revisió del procediment natiu · 30/12/2026

## Abast i estat

Revisió incremental del codi vigent. Es mantenen DEC-FAC044-ACCIO-INTRANET-2026-12-28-03, DEC-FAC044-RECTIFICACIO-SALDO-2026-12-28-05 i DEC-FAC044-ESSENTIAL-DEMO-2026-12-29. No és una nova decisió fiscal ni un GO de desplegament.

* **DEV verificat, abans d'aquesta correcció:** sessió autenticada; quatre expedients oberts de només consulta (452,00 €), detall amb nom real de curs i edició; formulari de retorn i accions visibles però inhabilitades pels permisos de cas; la consulta contextual de la factura A2026/2947 retorna dades i línies. El canal PDF informa `READ_GATE_BOOTSTRAP_MISMATCH`. No s'ha intentat registrar cap moviment.
* **Implementat:** set causes tancades de conflicte en el productor individual natiu: snapshot canviat, lots/saldo, abast del rebut, rectificativa absent, abast fiscal, import fiscal i classificació. PAY retorna HTTP 409 i referència aleatòria només per aquestes causes de la ruta individual; INTRA tradueix a missatges fixos; el client exigeix recuperar la preparació després de resposta no confirmada. La revisió desada s'identifica com a tal i indica com actualitzar-la amb la mateixa decisió. El llistat marca els casos oberts de consulta i en mostra el recompte sense eliminar-los dels indicadors ni canviar imports.
* **Provat localment:** nou suites Node de presentació/contracte sense DOM físic, una prova estàtica PHP-PAY-INTRA (no executa PHP), `node --check` dels dos JS. PHP CLI, MySQL del hosting, DOM complet i execució física posterior: NV.
* **No verificat/desplegat:** no s'han creat els quinze expedients operatius; no s'ha emès ni duplicat una rectificativa, acreditat artificialment cap rebut, canviat ACL, activat cap flag, enviat correu ni fet cap moviment bancari. La baixa individual 125458 requereix recuperar l'esborrany original i la resolució fiscal real corresponent. No es converteixen mostres QA en casos amb permisos operatius.

## FTP DEV

Desplegar únicament els fitxers runtime revisats, respectant els directoris finals de cada aplicació (PAY, `sif/`; INTRANET, `intranet/`).

PAY:
- `sif/src/Service/EnrollmentCancellationApprovalProducer.php`
- `sif/public/api/enrollment-cancellations/manage.php`

INTRANET:
- `intranet/app/IntranetCancellationCommand.php`
- `intranet/app/pages/alumnes-mostrar-alumne.php` (versió del JS v27)
- `intranet/public/js/baixa-curs.js`
- `intranet/public/js/gestio-devolucions.js`

Per al PDF, contrastar els blobs canònics aprovats amb els fitxers físics, sense relaxar la frontera de lectura. Al main consultat:
- `intranet/app/inc/comprovarSessio.php` → `SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB=5852b3560787d877a6c6a3373c72fe26097bf46d`
- `intranet/app/SifInvoiceReadContext.php` → `SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB=14e20c6ea27cf042eda2a7e7bf955d6a1b54e99d`

Comprovar que no són còpies antigues ni bytes modificats per l'FTP; conservar els pins existents si coincideixen. No cal crear cap bandera, migració o cron per aquesta correcció.

## Prova física posterior

1. Recarregar la cua, comprovar nom/edició, columna estat i recompte dels casos de només consulta.
2. Obrir Factures relacionades, veure A2026/2947 i comprovar PDF pel canal existent.
3. Recuperar la baixa 125458, sense repetir l'acció econòmica. Si la resolució fiscal real és pendent, tramitar-la al circuit fiscal autoritzat; quan existeixi, actualitzar la comprovació amb la mateixa preparació. Verificar import i titularitat de rebut original; cap nova acreditació externa per al recorregut natiu ordinari que compleixi els requisits.
4. Si el SIF retorna una negativa, conservar referència i causa; recuperar el mateix estat abans de qualsevol nova acció. Si es confirma decisió, comprovar la reserva real i el cas a FAC-044, i continuar la baixa acadèmica des de la mateixa preparació quan toqui.
5. Repetir amb motius reals i cobraments elegibles; no forçar casos amb grafs històrics complexos, múltiples propietaris, fons consumits o compensacions indirectes ajornades.

La validació de totes les accions econòmiques i les quinze incorporacions exigeix casos operatius reals i evidència física, no aquest document ni una prova amb fixtures.
