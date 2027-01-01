# DEC-UC112-AUTOMATED-RECOVERY-2026-12-31-01 — Automatització transversal de recuperació d'intents caducats

**ACORDADA (objectiu, 31/12/2026):** Meriem demana «acaba la implementació de l'automatització de recuperació dels intents caducats per CURS, PACK, GRUP, USOC i REGAL i integra-ho amb el main, sense activar cap flag ni efectuar cap pagament». Confirma que no disposa del manual/contracte de consulta del terminal. El disseny tècnic candidat permet la descoberta, custòdia, validació i execució automàtica amb una prova autèntica. La font bancària real i qualsevol autorització d'APPLY/desplegament romanen pendents.

> **Seguiment 01/01/2027 — SUPERADA PARCIALMENT** la limitació tècnica exclusiva DEV per [DEC-UC112-RECOVERY-PROD-2027-01-01-01](DEC-UC112-RECOVERY-PROD-2027-01-01-01.md): la mateixa orquestració es prepara per a PROD transitori, amb manifest i esquema propis, sense configurar APPLY, sense obrir PRE ni eliminar cap verificació bancària. La font bancària real i l'autorització d'execució continuen pendents.

## Regla i fronteres

Es conserva [DEC-UC112-RENEWAL-2026-10-16-01](DEC-UC112-RENEWAL-2026-10-16-01.md): ni la caducitat UTC, ni l'absència de callback, ni un KO de navegador, ni una consulta bancària buida demostren l'impagament definitiu. Proper intent només després de prova que l'ordre concreta és definitivament tancada, impagada i no cobrable. Conservar les fonts de custòdia, snapshots, saldo, factures i fraccions; cap `CHARGE`, factura, callback, moviment o nou `DS_ORDER` des del cron. El nou intent l'obre exclusivament el checkout habitual del producte, amb revalidació de condicions. Les denegacions signades continuen pel seu recorregut existent.

**SUPERADA PER aquest lot** únicament la limitació tècnica de DEC-UC112-PRIOR-INTENT-DIAGNOSTIC-2026-12-31-01 que impedia un cron privat sense arguments amb entrada autenticada i esperava que es construís l'orquestració transversal; la manca de contracte bancari i la prohibició de programar APPLY real sense autorització segueixen vigents. No es modifica l'ACL del panell privat Meriem ni s'autoritzen flags de negoci, PRE/PROD o noves polítiques fiscals.

- Descoberta de `PENDING` caducats UTC i sense evidència local, incloent revocació/retirada. Export privat paginat i acotat, no prova d'impagament.
- Entrada de manifest autenticada HMAC amb clau de productor independent de la clau TPV, comerç/entorn fixats, UUID/ordre/canal/terminal/import/divisa exactes, data UTC posterior al venciment, tres afirmacions explícites de tancament, no cobrable i impagament, referència i digest de fitxer real custodiat (no un digest autodeclarat). Rebuig de duplicats, resultat ambigu, expiració del manifest/prova, errors o manca d'evidència. No es presenta aquest HMAC com una signatura de Redsys: autentica el productor de conciliació de confiança, que ha de verificar la prova de banc real amb el contracte del terminal. La font del productor no es fabrica.
- Reutilitzar els propietaris existents CURS/USOC, PACK/GRUP, REGAL amb verificació de la identitat sota locks, revocacions, custòdia i gates de negoci originals. La via REGAL cron té actor propi CLI DEV i no simula SIF_PANEL. El seu ABI de panell es conserva. Scope de fraccions/cobertures i variants que el propietari no admeti romanen en revisió.
- Només CLI `development` amb esquema real `sif_dev`, actor privat existent, PREFLIGHT per defecte. APPLY només amb configuració explícita posterior i prova vàlida; aquesta PR no configura ni executa cap runtime real. PRE/PROD no autoritzats. Sense migració nova ni endpoint públic.

Alternatives descartades: allargar TTL, marcar `CANCELLED` per temps, crear evidència artificial, inventar una URL/API de Redsys o fer una autorització de pagament per verificar estat. La disponibilitat del portal no s'usa com a prova.

## Estat i lliurament

- **DOCUMENTAT:** [contracte intern, operativa i proves](../../documentacio/04-casos-us/UC-112/2026-12-31-automatitzacio-recuperacio-intents.md), issue #2995, PR d'aquest canvi.
- **IMPLEMENTAT:** `ExpiredRedsysRecoveryProof`, `ExpiredRedsysRecoveryInbox`, `ExpiredRedsysRecoveryPolicy`, `ExpiredRedsysRecoveryJob`, cron Comvive i integració opcional als propietaris. La consulta automàtica directa a Redsys NO està implementada ni acreditada: pendent informació bancària oficial i productor real. El contracte de manifest intern no és l'API del banc.
- **PROVAT offline:** PHP WASM 8.4.29 CLI, 76 comprovacions del nou circuit, 37 de retirada individual, 26 de retirada compartida, 58 diagnòstic UC014 i 25 regressions venciment CURS/USOC. Fixture de PACK/GRUP actualitzada per reconèixer la consulta de procedència UC004 i la manca de família d'ajustament; no es relaxa cap guard productiu. Lint sintàctic correcte.
- **VERIFICAT/DESPLEGAT:** no acreditat MySQL real, FTP, configuració/cron, banc, consulta real de comanda, concorrència amb callback, reentrada i nova ordre, ni PRE/PROD. Cap flag, factura, cobrament o retirada real. NO GO per renovar una ordre concreta sense prova final.

Sense impacte funcional en l'inventari de la intranet de gestió: és un cron intern PAY, ni canvi de pantalla ni permís de gestió.


**SUPERADA PARCIALMENT (01/01/2027, Meriem):** [DEC-UC112-LOCAL-CHECKOUT-RETRY-2027-01-01-01](DEC-UC112-LOCAL-CHECKOUT-RETRY-2027-01-01-01.md) substitueix, només per a nous checkouts DEV/PROD, l'exigència de prova bancària de tancament definitiu. SUPERSEDED és una substitució local, no prova d'impagament; els callbacks tardans/solapats van a revisió, no es consulta el banc ni s'activa cap flag. La retirada verificada administrativa roman diferenciada.
