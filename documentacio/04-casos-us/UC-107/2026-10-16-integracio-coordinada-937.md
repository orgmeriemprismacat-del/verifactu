# UC107 · integració coordinada 16/10/2026

Base main amb #900: 8eed1ba7385305f3ef4fd46fa547468496c7bb2a. HEAD concurrent preservat: f8e9b36101c4cbc3c58f0eb10f0ddd685e621ada. L'actualització anterior s'ha aturat en detectar moviment del HEAD; s'han incorporat tots els 11 commits posteriors, inclosa la ratificació de la regla original de duplicat, DUPLICATE per 0/1 i les proves diferides.

Registre reconciliat additivament: DEC-UC106, DEC-USOC-JASOM i DEC-UC107 es conserven. No hi ha canvis sobre writers #900, lector #938 ni callbacks UC014.

PHP 8.3.6 pur: 13+16+55+15+20 = 119 assercions PASS. Node CLI precheck VM: 65 PASS. Proves d'entorn/MySQL/concurrència real/SMTP/Redsys/AEAT/E2E diferides expressament al final del desenvolupament, NO EXECUTADES ara.

El mutex/classificador està integrable però NO CONNECTAT als writers. No és una nova decisió pendent: és desenvolupament i verificació encara necessaris. El merge no acredita alta atòmica global. Sense desplegament, migracions o flags. Autorització d'integració expressa en aquesta conversa; les prohibicions de merge anteriors queden superades només per a aquest lot revisat.
