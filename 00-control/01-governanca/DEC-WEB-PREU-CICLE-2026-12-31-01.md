# DEC-WEB-PREU-CICLE-2026-12-31-01 · Recàlcul de preu CURS finit i sense espera artificial

**ACORDADA expressament el 31/12/2026** per Meriem: «doncs corregeix els tres problemes detectats i comprova que el càlcul del preu funciona correctament a DEV, sense recuperar l'espera artificial. integra-ho amb el main, sense activar cap flag.»

## Problemes, regla i límits

- L'avís de recàlcul de `mostrarInscripcions.min.js` corresponia a `uc020PriceCalculationPending`, no a Redsys. S'ha reproduït offline que, si no existeix `#preu .preu`, `.html().trim()` llença TypeError abans de finalitzar. La causa exacta de l'avís observat al hosting continua pendent de contrast.
- `change` i `blur` de document, emissor i promoció podien iniciar el mateix preview dues vegades. Una clau volàtil exacta de curs, edició/any, tarifa, document/emissor, selecció de descomptes i codis evita duplicar el preview pendent o vàlid del mateix formulari. No es desa, no es registra i no s'envia la clau. Qualsevol canvi invalida la versió; només la darrera resposta vigent es pot aplicar. La retirada d'un codi també recalcula. Si és necessari esperar la tarifa inicial, es reprèn amb el seu callback, no amb un temporitzador.
- A la resposta AJAX es compara text de preu segur en cèntims i es renderitza fins i tot si encara no existeix l'element. Els callbacks de les tres consultes de preu/promoció i les seves excepcions tanquen l'estat i no autoritzen una oferta fallida. Es deshabilita temporalment la confirmació mentre el càlcul vigent està pendent, sense desbloquejar altres propietaris del botó; l'acció explícita posterior pot recalcular només l'oferta de lectura invàlida, mai enviar la matrícula automàticament.
- Límit tècnic triat de **20.000 ms per petició AJAX** de preview (ordinari, verificació de cupó i temporal acumulable). El límit només actua davant espera real i no retarda una resposta vàlida; cap reintent automàtic genèric. Es conserva el fallback únic CJ específic de DEC-UC020A-PREU-CJ-NO-VERIFICABLE-2026-11-03-01 i DEC-UC020A-CJ-NO-ASSOCIAT-AP-2026-11-03-02. Si un preview encadena una altra consulta, cada transport té el seu propi límit.
- Continua vigent DEC-WEB-PREU-SENSE-ESPERA-2026-12-30-01 (#2891): no recuperar els tres segons. **SUPERADA PARCIALMENT** la nota que deixava la deduplicació pendent d'autorització; s'autoritza ara només dedupe i gestió asíncrona de UI. Optimització SQL, condicions comercials, validació fiscal definitiva, idempotència del POST d'alta, accés a PAY, flags, BD i regles de promoció queden intactes. No es canvia el timeout intern de PAY/Redsys (#2991).

## Traçabilitat i proves

UC-020/UC-020a/c/d: `web/public/js1619773569/mostrarInscripcions.min.js` i mirall `sif/private/checkout-release/js1619773569/mostrarInscripcions.min.js` (es preserven les diferències prèvies), manifest privat SHA-256, proves `uc020-price-no-artificial-delay.test.cjs`, `uc020a_cj_unverified_ap_price_browser_no_db.cjs` i `uc020_carnet_jove_price_error_modal_test.cjs`. No hi ha impacte funcional INTRANET: només preview del formulari públic CURS; cap ACL, acció o contracte INTRANET canvia.

- **DOCUMENTAT / IMPLEMENTAT EN CANDIDATA:** codi i decisió en aquesta PR.
- **PROVAT offline Node natiu:** 21 escenaris x 2 còpies, 11 escenaris CJ, regressió del modal CJ, 14 assercions de preu ACUM i sintaxi dels dos JS; hash manifest OK. Són proves de JS amb dobles de DOM/AJAX; no són verificació de MySQL, SOAP o hosting.
- **VERIFICAT / DESPLEGAT DEV:** pendent de comprovar els blobs efectivament servits després de transferència FTP i les consultes reals del formulari. No es formalitza matrícula ni cobrament ni s'activa cap flag. PRE/PROD no validats.

## Transferència i verificació DEV

WEB DEV: `htdocs/public/js1619773569/mostrarInscripcions.min.js` (origen WEB).
PAY DEV: `htdocs/private/checkout-release/js1619773569/mostrarInscripcions.min.js` i `htdocs/private/checkout-release/release-manifest.json` (origen SIF). Pujar el parell privat i manifest del mateix commit; no sobreescriure altres actualitzacions de main, ni pujar proves/documentació. Si la instal·lació PAY té una altra arrel física, mantenir el mateix directori privat homologat.

En WEB DEV, obrir un curs normal amb una edició existent; forçar recàrrega sense cache i comprovar que s'està servint el JS corregit. Introduir document QA autoritzat, sortir dels camps, repetir focus/blur sense canviar dades, canviar edició i descompte/codi (si aplicables). Comprovar preu real, una sola consulta per entrada idèntica, absència de l'avís repetitiu i que el botó es desbloqueja en tancar el preview. No prémer «Enviar dades». Si falla, conservar estat HTTP, durada i error de consola sense dades personals. No confondre prova del codi amb prova real al hosting.


## Seguiment de verificació real DEV i clau de cache (31/12/2026)

#2997 fusionada a main `fed9a16ecf43e31b6c94f4f327b1fd8fee820b84`; blobs de JS/proves verificats. Formulari real WEB DEV de La Veu: el Nostre Instrument, edició gener 2027: preu base 70 EUR; preview de lectura amb identificador QA fictici torna a 70 EUR, però el botó continua habilitat durant modal de càrrega i un focus/blur sense editar reobre el spinner. Això contradiu el comportament de la candidata, i la pàgina encara anuncia la clau anterior del JS. No s'ha enviat el formulari, ni s'ha iniciat el pagament. La nova versió no està verificada al hosting.

Per evitar el JS antic de cache, s'afegeix el sufix `-uc020-price-cycle-20261231-1` a la URL del recurs en `web/public/pagina_inscripcions.php` i el seu mirall privat PAY, preservant els sufixos previs diferents i el manifest. Prova contractual de les claus i ambdós hashes. A la llista FTP anterior s'afegeixen WEB `htdocs/public/pagina_inscripcions.php` i PAY `htdocs/private/checkout-release/pagina_inscripcions.php`. Total cinc fitxers desplegables del main més recent: dos WEB i tres PAY. Verificació posterior a FTP pendent, sense flags, BD ni matrícula/cobrament.
