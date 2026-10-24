# UC-090 — Descompte validat després de la compra

**Decisió funcional ACORDADA (24/10/2026):** resoldre el descompte sol·licitat **abans** de facilitar l'enllaç de pagament. Si se'n concedeix un excepcionalment després d'haver cobrat, comprovar quantitat real a favor del pagador i **preguntar-li si prefereix devolució o saldo**. Sense elecció verificada no executar cap efecte econòmic. [Decisió versionada](../../../00-control/01-governanca/DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01.md).

**Estat de desenvolupament:** PENDENT. Hi ha dos helpers purs en branca: càlcul exacte per línia i barrera d'elecció de pagador, **sense wiring de BD, factures o serveis de pagament**. **NO-GO** per a activació de correccions fiscals, devolucions o saldo, i encara no integrat a main.

- [Auditoria i consolidació del 24/10/2026](01-auditoria-consolidacio-2026-10-24.md): baselines, dependències, procedència, circuits d'errors, addenda de decisió, proves i mancances.
- [Evidència del preview en cèntims](../../05-proves-i-evidencies/UC-090/2026-10-24-preview-pure.md): 21 PASS PHP del lot inicial, sense MySQL.
- [Evidència de la barrera d'elecció](../../05-proves-i-evidencies/UC-090/2026-10-24-choice-policy-pure.md): 18 PASS PHP offline sobre els SHA nous.

Fonts històriques conservades, **no promogudes com a vigents**: documentacio-pendent-validacio/06-fitxes-funcionals/uc-090.md i documentacio-pendent-validacio/07-uml-integrat/uc-090-descompte-validat-despres-compra.md. La revisió documental i les proves pures no acrediten una resolució fiscal o reemborsament.
