# WEB-DEV · Tastet: ReferenceError mailing i reintents (04/11/2026)

## Incidència

A /inscripcions/tastets/conflicte-mediacio-escola, la funció enviarInscripcio()
a web/public/js1619773569/mostrarInscripcionsTastets.min.js accedia a la
variable mailing sense declarar-la. El ReferenceError interrompia el POST
abans de construir el payload i deixava el formulari amb el modal de càrrega.

## Correcció de frontend (sense activar UC-108)

- Es declara mailing='1' només per mantenir el contracte legacy que anuncia
  alta automàtica al butlletí. Això NO acredita consentiment de màrqueting.
  La política de consentiment/baixa de UC-125 és pendent i s'haurà de revisar
  i aprovar abans d'habilitar un writer real.
- Estat de l'enviament: idle, sending, confirmed, duplicate, blocked, uncertain.
  Doble clic, callback repetit o nova pulsació després de resultat incert
  no poden generar un segon POST al mateix document.
- El 503 amb marcador UC108_BACKEND_NOT_RELEASED informa que les altes encara
  no estan habilitades. L'estat unknown evita reintents automàtics.
- La plantilla incrementa el cache bust JS a pay-3-tastet-guard-20261104.
- Es conserven intactes l'endpoint POST 503, la BD, el SIF, SMTP, mailing,
  els flags, original/ i codi-drive/.

## Prova de regressió

Executar des de l'arrel del repositori:

    node web/tests/public_tastet_submission_retry_guard_no_db_test.cjs
    node web/tests/public_tastet_signup_preview_contract_test.cjs

El test nou utilitza el JS real i dobles de DOM/jQuery per comprovar un
únic POST, variable mailing definida, bloqueig 503, resultat incert, duplicat
i redirecció de confirmació simulada. S'ha comprovat sintaxi V8 i els
escenaris equivalents al connector. No s'han executat aquí la suite Node
real, MySQL, navegador, FTP ni SMTP.

## FTP i QA de WEB-DEV (no realitzats)

Pujar conjuntament:
- web/public/js1619773569/mostrarInscripcionsTastets.min.js
  a htdocs/public/js1619773569/mostrarInscripcionsTastets.min.js
- web/public/pagina_inscripcions_tastets.php
  a htdocs/public/pagina_inscripcions_tastets.php

Després, confirmar a Network la nova versió, absència de ReferenceError,
un sol POST per intent, tancament del modal, missatge específic per al 503,
i absència d'alta real i de mailing. La protecció de client no substitueix
la idempotència atòmica al servidor.

**UC-108 continua NO-GO.** La correcció no autoritza desplegament, alta
persistent, enviament de correus ni activació de notificacions.
