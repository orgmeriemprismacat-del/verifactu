# DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01

**ACORDADA per Meriem el 16/10/2026.** Font: aclariment que el preu del conveni USOC es gestionava fora del sistema, confirmació de preus originals a `preu`, preus finals a `descomptes`, grups a `descompte_grups`, i instrucció expressa «doncs aplica-ho» després de proposar el preu final del conveni a `descomptes`.

## Regla i abast

WEB / PAY / SIF, UC-019/019a/019b i UC-023. `descomptes.PREU` conté el **preu final contractual** del curs finançat. `preu.IMPORT` conserva el preu original. Descompte real = original − contractual; contractual = 10 € alumne + resta USOC. No hi ha imports de conveni reals aportats en aquesta tasca: no crear exemples com a dades productives.

Implementació tècnica: `USOC_PAYMENT_MODEL=ENTITY_FINANCING`, `TIPUS=0` (tarifa interna exclosa del selector públic `TIPUS!=0`), `ID_PREU`, codi de curs, MES i any exactes. Aquest discriminador evita reservar un número de descompte potencialment ocupat i evita usar TIPUS=4 (afiliació ordinària) o >10 (promoció pública). És una tarifa específica dins descomptes, no una taula paral·lela de preus. `PERCENTATGE=0`: el preu final PREU és autoritatiu; el descompte es calcula en cèntims. No afecta descompte_grups.

L'alta diferenciada continua amb TIPUS_DESC=4, ENTITAT=USOC, ENTITY_FINANCING i VALID_DESC=0. Es manté el circuit: missatge a USOC → confirmació d'afiliació → secretaria a Validar descomptes → VALID_DESC=1 → enllaç de pagament. **No s'afegeix una aprovació administrativa individual ni es considera erroni el correu de confirmació d'afiliació.** Les referències de conveni/configuració identifiquen la tarifa que s'ha introduït una vegada per curs/edició.

El nou writer WEB copia la tarifa seleccionada a `usoc_enrollment_contract_quote` juntament amb l'alta, en una transacció InnoDB. Conserva original/descompte/net/alumne/entitat, conveni, actor, referència i ID de descomptes. Un canvi de tarifa no actualitza aquesta còpia. PAY continua només amb SELECT i els lectors ja integrats; cap tarifa d'afiliació ordinària substitueix un conveni absent.

## Alternatives i antecedents

Descartats: gestionar-ho fora del sistema, reutilitzar la tarifa ordinària USOC o comptar la part d'USOC com a descompte. SUPERADA PER aquesta decisió la necessitat plantejada en aquesta conversa d'una aprovació administrativa individual diferent de l'acreditació existent. Es conserva DEC-UC019-DESCOMPTE-CONVENI-2026-10-16-01: canvia la font concreta de configuració (descomptes), no la fórmula ni els guards del pressupost immutable. Els estats històrics de lector/writer absent s'han de llegir amb el SHA d'aquesta implementació, que encara és en branca.

## Lliurament i límits

DOCUMENTAT / IMPLEMENTAT en aquesta branca. Proves locals i límits a `documentacio/04-casos-us/UC-019/2026-10-16-tarifa-conveni-descomptes.md`. Cap DDL, dada real, merge o desplegament executat. Verificació MySQL/HTTP/Redsys/factures pendent al final del desenvolupament. Tractament fiscal/documental: PENDENT VALIDACIÓ FISCAL quan pertoqui, sense alterar imports o responsables comercials aprovats.
