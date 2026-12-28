# DEC-INTRA-MANUAL-REVISIO-PREDEV-2026-12-28-01

**Data:** 28/12/2026. **Aprovació i abast:** instrucció de Meriem de revisar i corregir pendents funcionals i estètics de factura manual abans de proves DEV, integrar a main, mode transitori i sense activar flags. Correcció tècnica dins dels criteris fiscals i UX ja aprovats; no es canvia cap classificació fiscal ni es dóna GO. FAC-010/FAC-011/FAC-012. Les altres modalitats vinculades i rectificatives conserven els propietaris i els controls existents.

## Canvis i motiu

- La revisió final independent conserva exactament l'esborrany JSON, UUID, mode, empremta fiscal i destinatari de la previsualització del correu SIF. Es retira la tercera previsualització silenciosa que podia substituir l'empremta revisada. Es manté la validació d'entitat, el journal i la revalidació SIF en executar. El PDF final de mostra prové d'aquesta mateixa proposta quan està disponible; altrament es mostra HTML explícitament orientatiu. Botó final condicionat a confirmació explícita.
- Intent independent DISPATCHED amb resultat incert: només STATUS de PAY pot determinar què consta. Si NOT_ISSUED, l'operadora pot sol·licitar tancament explícit de la comanda original. No es considera NOT_ISSUED prova de tancament; el nou CLOSE_ISSUE adquireix el mateix mutex que ISSUE/STATUS i comprova F1, CHARGE, qualsevol intenció TPV (incloses retirades), auditories de transferència/F1 pendent i atribució històrica. Amb qualsevol evidència, ambigüitat o error de lectura, es manté bloquejat. Sense evidència, registra un terminal durable actor-bound a sif_audit_event, en una transacció sense emissió, numeració, cobrament o modificació de documents. STATUS revalida el terminal i l'absència d'evidència; PREVIEW/ISSUE del UUID tancat fallen. El generic issue.php no pot usar l'espai de claus reservat del workspace independent. Una resposta perduda de CLOSE es recupera per STATUS, no per una altra emissió. No es retiren ni es tornen a cobrar comandes Redsys.
- L'AJAX requereix la mateixa sessió/ACL VIEW+EDIT, CSRF i actor; el PAY DEV revalida l'ACL real d'apartats i el mateix rol efectiu. El journal només passa a CLOSED amb prova exacta SIF del terminal. La nova factura usa un nou UUID. No hi ha cap flag, permís de rol, migració o canvi de runtime-secrets.
- Resultat amb TPV_SETTLED no mostra «pendent de pagament». Quan el cobrament posterior de la F1 visible es confirma, consulta STATUS de la mateixa F1 i actualitza saldo, estats i enllaç segur. Si la relectura no és acreditable, no presenta un saldo o enllaç desactualitzat com a vigent. En recuperació es mostra el resultat fiscal o l'estat incert, no una mostra buida. Es manté el shell i els estils comuns.

## Alternatives descartades

- Desbloquejar sessió amb NOT_ISSUED o tornar a enviar ISSUE: risc de dues F1 davant d'una petició en vol.
- Desactivar gates, donar permisos per flag o recuperar escriptura legacy: fora d'abast.
- Acceptar un correu/PDF local com a evidència fiscal o reconstruir un rebut: fora d'abast. La mostra HTML orientativa no és el PDF real.

## Traçabilitat i validació

Complementa DEC-INTRA-MANUAL-PARITAT-2026-12-28-01 i DEC-INTRA-MANUAL-TRANSFERENCIA-POSTERIOR-2026-12-28-01. La decisió anterior sobre transferència posterior està implementada en la PR #2498; aquesta revisió n'actualitza el resultat visual. No altera les decisions de correu o link de pagament, ni el tractament fiscal. Fitxers: JS/pàgina/AJAX i journal manual INTRA; API manual i genèrica PAY, servei de tancament i manifest. Evidència: manual-invoice-final-review.test.cjs, manual-invoice-entity-and-journal-pure.php, manual-independent-issue-closure-no-db.php, contractes de paritat i correu/TPV, prova UC023 amb la ruta canònica app/.

**IMPLEMENTAT:** canvi candidat en mode transitori. **PROVAT:** 27 suites focals Node i 6 PHP WASM sense connexió a BD; corregida la ruta de càrrega de la prova pura UC023; assercions de contracte i proves unitàries de frontera. **VERIFICAT/DESPLEGAT DEV/PRE/PROD:** NV. Cap simulació de cobrament en hosting, cap canvi d'esquema, cap enviament bancari, fiscal o SMTP.

## Següent pas DEV

Desplegar conjuntament INTRA i PAY (inclòs nou servei del manifest), conservar els flags actuals. Proves QA: cerca i tipus/icones/modal; entitat i dades fiscals; PDF/revisió/correu en sis passos; factura independent pendent i pagada; TPV independent inici/retorn/notificació signada; TPV històric autoritzat; cobrament posterior parcial i íntegre transferència i TPV mantenint F1; error/retry i recuperació del mateix UUID; tancament d'un intent sense efectes amb petició tardana; negativa de tancament amb qualsevol reserva/CHARGE/F1; circuit vinculat UC004/UC023 i rectificativa segons evidències existents. Verificar MySQL8 real amb dos processos, ACL efectiva, SMTP, PDF/QR, navegador DEV i coherència del link. No és acceptació de DEV ni GO de producció.
