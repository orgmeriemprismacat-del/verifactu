# AL-021 · Protecció de la retirada d'accés OTP (28/12/2026)

Base auditada: 9cf8a550f1a07851aeb1b68260865227bf4006a7. La paritat de `Consulta-alumne-Pagador-v2.html` de #2578 es manté. S'ha revisat la integració vigent amb el host `alumnes-mostrar-alumne.js`, que limita noves operacions amb `canOpen()` i envia `payer:closing` als editors `.payer-v2` quan es canvia de fitxa o es tanca el modal.

## Correcció focal

La retirada inline a Pagament (també sense pendent) bloquejava l'obertura del gestor propi, però no quedava inclosa en aquest guard compartit. Es podia abandonar una retirada amb proposta preparada o resposta incerta, perdent la via visible de recuperació del resguard. El gestor ara registra un sentinel ocult únicament mentre hi ha petició activa, tiquet o incertesa. El host bloqueja tancament/navegació i altres gestors; el mateix flux, acreditat per `live()` i context, conserva accés a la recuperació amb **el mateix tiquet**. Cancel·lació abans d'efecte, fallada de la previsualització o confirmació acreditada alliberen el guard; una fallada posterior a una resposta incerta no l'allibera. La reconsulta explícita existent continua sense reenviar ni repetir la retirada.

Sense canvi visible de disseny respecte la maqueta, sense canviar fitxers generals de Consulta, el contracte del servidor, diners, saldo, factures, PAY, WEB, SIF, mandats, ACL, flags, migracions o desplegament. No s'introdueix cap decisió nova de negoci: aplica DEC-INTRA-2179-DEUTE-SIMPLE-20261218, DEC-INTRA-2179-PENDENT-ENLLAC-20261218 i DEC-INTRA-PAGADOR-V2-PARITAT-2026-12-27-01.

## Proves i evidència

- PASS `node --check intranet/public/js/gestio-pagador-v2.js`, generador DOM i JS inline generat.
- PASS `node intranet/tests/payer-v2-corrective.test.cjs` (8 blocs, inclòs adaptador de guard executat sense DOM, amb el contracte canOpen/payer:closing).
- PASS `node intranet/tests/consulta-alumne-pay-invitation.test.cjs` (3 blocs). Contrastada la versió vigent de SifInternalApiClient, sense editar-la al repositori.
- Fixture DOM ampliada: previsualització asíncrona, tancament, cancel·lació, fallada de previsualització, doble confirmació, 503, 409 posterior, recuperació i desbloqueig per resguard idèntic. Preparada, **no executada**: manca binari Chromium en aquest executor.
- PHP CLI i DEV real no disponibles. Paritat de codi/HTML (no visual píxel a píxel), ACL/HTTP, MySQL, SMTP, OTP i integració real WEB/INTRA/PAY/SIF continuen NV; no es declara GO operatiu. Invalidació de caché JS durant desplegament autoritzat pendent.

