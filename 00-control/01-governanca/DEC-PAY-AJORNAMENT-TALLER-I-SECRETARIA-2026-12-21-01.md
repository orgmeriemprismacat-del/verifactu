# DEC-PAY-AJORNAMENT-TALLER-I-SECRETARIA-2026-12-21-01 — Abast transitori PAY/OTP

**Data:** 21/12/2026. **Aprovació funcional:** Meriem, continuació explícita de l'auditoria PAY/OTP: «el cas de taller estarà ajornat. acaba amb la implementacio». **Estat:** ACORDADA pel que fa a l'ajornament; codi candidat #2214, QA d'entorn pendent.

**SUPERADA PARCIALMENT:** [DEC-PAY-INVITACIONS-TRANSITORI-2026-12-20-01](DEC-PAY-INVITACIONS-TRANSITORI-2026-12-20-01.md) únicament pel nou circuit TALLER i la limitació de la interfície agrupada. Es retira ti2 i les modificacions dedicades de TALLER; el circuit propi de main queda fora d'aquesta migració. No es declara auditat ni completat TALLER. No es modifica el propietari bancari heretat de TALLER ni el renderer agrupat.

**Abast restant:** CURS, PACK i GRUP, independentment de l'any, amb gates vigents DEV/PRE; el REGAL conserva el seu circuit v2 propi. Es manté la recuperació segura dels IDPAG antics, OTP, revocació, pagador i deute actual, sense nova matrícula ni saldo. Es manté la separació del gestor del pagador i el motor compartit de diners.

**Implementació tècnica candidata (no equival a una nova aprovació funcional):** la pantalla existent FAC-021 de Secretaria incorpora READ, ROTATE i REVOKE agrupats amb ACL revalidada, CSRF, HMAC, verificació de DB/producte, confirmació explícita i CAS. La URL gp4 només es mostra/copia manualment; no s'envia correu automàtic ni es canvien titularitat, contacte o import. Les versions són decimals exactes, no nombres JavaScript. El journal fixa l'expiració absoluta a EVENT_CODE amb el timestamp de creació; canviar TTL no ressuscita enllaços antics. Entrades provisionals sense expiració fixada exigeixen substitució. Es reutilitza el journal existent, sense migració.

**Motiu i alternatives:** ajornar TALLER evita alterar un circuit propi fora de l'abast confirmat; conservar-lo com a migració parcial o activar PRE/PROD es descarta. La consulta explícita després d'una resposta incerta substitueix els reintents a cegues. No es cancel·len ordres bancàries ja iniciades, que continuen sota conciliació existent.

**Traçabilitat:** [PR #2214](https://github.com/orgmeriemprismacat-del/verifactu/pull/2214), [auditoria i proves](../../documentacio/05-proves-i-evidencies/PAY/2026-12-20-pay-otp-invitacions-auditoria.md), AL-020 i FAC-021 de l'inventari. Sense merge, activació de flags, desplegament ni migracions reals. Actions ignorades.

**Actualització 21/12:** el criteri de no fusió queda **SUPERAT PARCIALMENT** per [DEC-PAY-INTEGRACIO-2214-2026-12-21-02](DEC-PAY-INTEGRACIO-2214-2026-12-21-02.md), només pel merge de codi després de proves disponibles. QA real, activació i desplegament continuen separats i no autoritzats.
