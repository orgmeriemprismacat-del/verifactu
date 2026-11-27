# DEC-UC017-PAY-BILLING-UI-2026-11-27-01

**Data:** 27/11/2026. **Estat:** ACORDADA en l'abast explícit de la petició de la responsable: «Adaptar la confirmació de dades fiscals a la interfície actual de PAY». L'edició segura de la revisió és una concreció tècnica de l'encàrrec; no autoritza una nova regla fiscal ni desplegament.

## Regla i abast
UC-017, compra REGAL. Aplicar el patró visual de la confirmació CURS: capçalera corporativa, passos, resum de producte/import de servidor, formulari responsive i revisió amb botons d'edició i confirmació. No incorporar dades de matrícula o fraccions que no corresponen al regal. Reutilitzar els CSS WEB de l'entorn i el patró de classes/estils del CURS; no activar el shell JS de CURS ni moure dades fiscals a WEB. Alternativa descartada: mantenir una interfície divergent o reutilitzar l'endpoint de CURS, amb un contracte de seguretat diferent.

Complementa DEC-PAY-BILLING-CONFIRM-2026-10-12-01 i DEC-UI-NIF-ETIQUETES-FISCALS-2026-11-17-01. No modifica la normalització fiscal, origen de l'import, pagador, consentiment del pagament, ni el tractament fiscal. L'edició reobre la confirmació de la mateixa sessió/token/abast no caducat sota bloqueig de sessió, invalida el nonce anterior, conserva pagador i expiració, i genera un CSRF nou. El pagament manté el POST i nonce de REGAL. No afirma revocació d'un intent bancari ja creat.

## Traçabilitat i límits
WEB public pagina_confirmar_facturacio_regal.php i app/inc/GiftBillingConfirmation.php, miralls privats PAY i release-manifest. Prova de contracte estàtica no-DB a sif/tests/uc017-gift-billing-ui-no-db.cjs. Cal executar PHP lint, Node, prova de sessió, verificació de l'intent en vol, comparació visual i E2E PAY-DEV abans d'autoritzar integració/activació. No s'ha reproduït el shell JS, ni el resum plegable/autoemplenament de província de CURS: es conserva el formulari editable existent. Sense FTP, SQL, flags, AEAT, SMTP, Redsys real o desplegament. Dependències #1916, #722, #1961, #1962 i fronts de bescanvi independents.
