# F-03 — PARTICULARS → ESCOLA · integració transaccional controlada

Data: 2026-10-14. Base inicial: main@55f03f318cc959b5e6a3baf0ddfbee8c8141be9d.
Origen seleccionat: #790 (tancada sense merge funcional), recuperada i adaptada sobre #775/#828/#831/#833. Font completa conservada per #834.

## Contracte

- Actor financer d'Intranet autenticat, sessió + CSRF + mateix origen; petició interna SIF HMAC amb actor verificat i rols autoritzats.
- Preview SIF sota locks, snapshot de família, factures F1, rebut/CHARGE, assignacions, lots de fons, intents Redsys i enllaços. Snapshot SHA-256 i decisió immutable amb evidència SHA-256.
- Execució SIF DEV/TEST opt-in: reobtenir snapshot sota locks, comprovar hash i autoritat, escriure una sola assumpció del deute pendent, cancel·lar intents PENDING sense resposta, revocar bearer GRUP i bloquejar links CURS/USOC_ALUMNE dins **una mateixa transacció**. Si es produeix un error, rollback integral.
- Replay de mateixa decisió/versió/hash idempotent; qualsevol diferència: conflicte.
- Preservar F1 emeses, titular de fons, CHARGE antics, payment_allocation i historial. Cap F1 o cobrament escolar des d'aquest endpoint.
- Guards de l'enllaç original a CURS/GRUP, enllaç genèric, creació d'intents i liquidació d'un callback GRUP. Callback després de l'assumpció: només replay de CHARGE prèviament confirmat; la resta a REVIEW operativa.

## Límit fiscal explícit

Només `PRESERVE_ORIGINAL`. No és una autorització de rectificació, substitució de receptor fiscal ni emissió a nom de l'escola. Separar estrictament pagador de responsabilitat de deute, destinatari fiscal i titular dels diners. Si el canvi requereix rectificativa o factura a l'escola: **PENDENT VALIDACIÓ FISCAL** i no iniciar TPV.

## Condicions d'activació (NO-GO)

Aquest PR és una proposta de codi. Cap flag habilitat, cap SQL aplicat, cap FTP, cap cobrament.

- Autoritat: verificar l'escola amb catàleg mestre autoritatiu, prova d'acceptació i permisos ACL reals abans de cometre.
- Fiscal: decidir variant per destinatari i fracció; confirmació fiscal editable i evidència; eventual rectificativa canònica sense mutar F1.
- Diners: nova autorització/intent PAY escola i worker N F1 amb CHARGE únic, assignacions i fons; outbox i WEB.fact_rels postcommit reintentables.
- Lifecycle #702: devolucions, crèdit, canvi/baixa, famílies parcialment facturades continuen excloses pel lector restringit.
- Concurrència: 2 connexions MySQL 8, callback abans/després del commit, enllaç creat simultàniament, replay de decisió, errors de transacció, saldo i hash, callbacks tardans signats a REVIEW (conservar i conciliar).
- Verificar migracions 000015/000016 additivament contra sif_dev existent, mai bootstrap complet; proves PHP unitàries, MySQL, HTTP/CSRF/HMAC, Redsys E2E, PRE i evidències.
- Abans de qualsevol cutover, comprovar que tots els camins WEB/legacy i els intents de pagament consulten la revocació; no s'hi permet cap bypass.

## Referències

- #741, #679, #702 segueixen oberts.
- #775 merged; #790 tancada sense merge funcional; #828/#831/#833 integrades, #834 font inert.
- DEC-UC006-GRUP-ESCOLA-2026-10-12-PENDENT i DEC-UC006-ESCOLA-ADMIN-2026-10-12 (a #790).
