# DEC-INTRA-MANUAL-CORREU-TPV-2026-12-28-01

**Data:** 28/12/2026. **Aprovació / origen:** Meriem, revisió de Factura manual i captures de DEV del 27/12/2026, recuperació del disseny acordat al xat Factura manual · SOLUCIONS: https://chatgpt.com/c/6b2de91d-1518-83eb-81f6-90fa411212de. Continuació de DEC-INTRA-MANUAL-UX-COBRAMENT-2026-12-28-01. Integració en mode transitori, cap flag activat, cap canvi d'ACL ni de BD.

## Abast i motiu

- La proposta independent compara la mateixa identitat fiscal i el contacte desats amb normalització de representació (espais, país/tipus d'identitat, NIF ES amb país d'identificació buit). No accepta canvis de nom, NIF, adreça, CP, població, província existent o contacte. Si la província de la fitxa ES/NIF antiga és buida, es permet la declaració explícita per a la factura, vinculada a la confirmació i hash fiscal com a UC069; la suggerida pel CP és una proposta editable, no una dada verificada ni una escriptura de la fitxa.
- Mail: una previsualització real del SIF en seleccionar destinatari, amb reintent i error original; no es continua fins a recuperar-la. Nova plantilla PrisMa: dades fiscals, conceptes, període i participants quan figuren en el detall congelat, import, PDF i opcions només per a saldo pendent. No s'inventa nom del destinatari. El resguard intern conserva la plantilla anterior; el correu independent opcional v2 i UC004 directe v4 preserven versions i digests anteriors. La invitació UC004 ordinària individual v2 incorpora PDF immutable verificat i botó real (el circuit UC004 existent continua reservant la comunicació d'invitació separadament). Els correus de factures vinculades de les altres modalitats conserven la plantilla fiscal anterior i visualització HTML quan el SIF la retorna.
- La ruta curta pública PAY és /factura/#token: fragment per impedir que el bearer aparegui als access logs HTTP/referrer. Es manté l'endpoint anterior. ip1 existent per a cobraments vinculats, mi1 per a comanda independent ja reservada (caducitat original), mi2 per a F1 independent pendent (30 dies des de DATA_EMISSIO, sense reservar en generar la invitació). Firma HMAC amb la clau d'enllaços existent i dominis de token separats. Només s'emet l'enllaç sota les admissions de DEV existents. No es publica cap URL productiva activa ni es configura una clau nova.
- mi2: abans de reservar, lectura de saldo de la mateixa F1 i comprovació de l'auditoria, absència de rectificatives i fences; comanda estable per invitació, import revisat i confirmació CSRF, sense acceptar imports/actor de client. Reutilització del mateix DS_ORDER, sense segona factura. Rebutjat/caducat/incert exigeix conciliació autoritzada, no reintenta des de l'enllaç. mi1 només retorna la mateixa ordre original; el callback signat i worker segueixen essent autoritat exclusiva. El resultat mostra l'enllaç copiable si disponible; no simula un link si està tancat.
- Resultat distingit entre proposta no validada, TPV pendent/retirat/conciliació i factura emesa, amb detalls tècnics plegables. La F1 no es presenta com a emesa abans de confirmar Redsys.

## Alternatives descartades

- Desactivar la validació fiscal, guardar una província inferida directament, activar flags/rols o presentar una URL sense una autorització real.
- Token al path o query; iniciar una nova comanda en un GET; donar per pagat un retorn del banc; reemetre factura quan es cobra la F1 existent.
- Alterar la plantilla o digest de correus antics reservats; canviar l'arxiu fiscal o crear un PDF independent fictici.

## Evidència i límits

- Lint PHP 13 fitxers, Node syntax i test estàtic manual-invoice-mail-public-link, quatre suites PHP sense BD (manual-invoice-mail-public-link-no-db, manual-workspace-section-acl-no-db, manual-workspace-invoice-mail-no-db, uc004-before-payment-mail-v2-no-db): PASS local PHP WASM. El test UC004 conserva v1–v3 i prova v4.
- S'ha generat el HTML de la plantilla amb dades de prova; Chromium local no disposa del binari, captura/render visual no verificat.
- DEV PHP/MySQL/HTTP reals, SMTP, Redsys, caducitat/conciliació concurrent i desplegament NV. No s'han efectuat cobraments ni enviaments. No es declara operatiu a PRE/PROD. El token mi2 no afegeix un registre de publicació/revocació propi; la validesa depèn de caducitat i estat/fences de la F1. Validar l'experiència i el contracte del terminal en DEV abans de promoció.
