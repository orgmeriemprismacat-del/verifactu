# DEC-UC108-ALTA-ORIGINAL-2027-01-02-01 — Recuperació del backend acadèmic del tastet

**Data:** 02/01/2027. **ACORDADA expressament per Meriem:** recuperar la inscripció original i integrar amb main, sense modificar dades ni activar flags.

Supera parcialment DEC-WEB-TASTETS-PROD-LECTURA-2027-01-02-01 pel que fa als dos endpoints hard-503. Preserva l'original i codi-drive com a fonts de referència, el render i els gates de lectura. El servei WEB resol ruta/curs actiu al servidor, valida formulari i document, comprova duplicat incloent INSC_CURS=0/1 i repeteix la comprovació sota el bloqueig del parell curs/document. Insereix una sola fila a inscripcions_reptes amb l'estat per defecte original; el DDL històric és MyISAM, no es promet rollback. Cap reintent cec d'un INSERT amb resultat incert. Un sol token v2 verificable a PAY, compatibilitat de confirmacions antigues intacta. Cap nova factura, cobrament o registre SIF (DEC-108-06); cap activació Moodle; la recuperació/pròrroga continua a Secretaria (DEC-108-03j/k/l). 

Les notificacions operatives originals són posteriors a l'INSERT, amb perfils SMTP d'entorn existents i sense duplicar destinatari de resguard. Un error posterior no desfà ni repeteix l'alta. No s'ha implantat outbox durable en aquesta recuperació; les incidències es registren sense PII. 

El payload manté mailing=1. Decisió tècnica conservadora mentre no es verifica una política de baixes: conservar qualsevol subscripció activa i usar la sol·licitud de confirmació vigent (subscriptors i capacitat de confirmació) quan no consta al mestre mailing; no donar d'alta al mestre ni reactivar baixes directament. La inscripció no depèn de l'èxit de la sol·licitud de butlletí. No modifica la política comercial ni activa flags.

Perfil dedicat TASTET_ENROLLMENT independent de la matriu fiscal: només INSERT de les columnes de l'alta i de la petició de butlletí, cap escriptura de pagament. Si opera el fence existent, calen les credencials i grants dedicats de l'entorn (SIF_TRANSITIONAL_TASTET_ENROLLMENT_PROD_USER/PASSWORD, equivalents DEV/PRE); no es provisionen en aquest canvi. 

**IMPLEMENTAT / PROVAT sense BD:** PHP 8.2 WASM, prova de formulari, comprovació read-only, alta, token, duplicats 0/1 i múltiples, conflicte sota bloqueig, error de bloqueig, resultat desconegut, curs incoherent; sintaxi JS. **Pendent VERIFICACIÓ:** esquema i grants reals MySQL, HTTP, SMTP i Moodle. **No DESPLEGAT**, cap prova real, DML, DDL, flag o canvi de configuració.
