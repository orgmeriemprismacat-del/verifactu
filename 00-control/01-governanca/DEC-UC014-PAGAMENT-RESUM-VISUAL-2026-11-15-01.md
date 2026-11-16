# DEC-UC014-PAGAMENT-RESUM-VISUAL-2026-11-15-01 — Resum econòmic visual del pagament CURS

**Data:** 2026-11-15  
**Estat de decisió:** ACORDADA expressament per la responsable.  
**Origen:** instrucció «doncs aplica-ho», després de revisar la proposta del resum en tres columnes de pagament i assenyalar que un recurs similar al correu de pagament funciona bé.  
**Abast:** UC-014, checkout de CURS de WEB/PAY-DEV; font `web/` i mirall privat `sif/private/checkout-release/`.  

## Problema i acord

La pàgina mostra l'import complet en línies soltes i no comparteix la presentació de la quantitat abonada i pendent que s'ha valorat positivament en el correu de pagament.

Es decideix presentar **sempre** un resum econòmic del CURS amb tres columnes **Preu del curs, Pagat i Pendent**, barra de progrés i percentatges, tant per matrícula de pagament complet com fraccionat. A més, **només si és fraccionat**, el formulari de quantitat es destaca i ofereix opcions ràpides per a 10 €, 20 € (quan són estrictament inferiors al pendent) i tot el pendent. L'import continua editable.

La presentació ha de seguir colors, tipografia i composició de PrisMa, amb disposició mòbil; l'estètica de l'email és una referència d'ús, **no una nova font de dades ni una còpia del motor de correus**.

**SUPERADA PARCIALMENT (només opcions ràpides) per [DEC-UC014-FORMULARI-IMPORT-UX-2026-11-16-01](DEC-UC014-FORMULARI-IMPORT-UX-2026-11-16-01.md):** 10 €, 20 €, **40 €** i tot el pendent, més el formulari i els errors alineats. Es mantenen intactes la resta d'acords, el resum econòmic i el pagament complet.

## Regles preservades i casos límit

- Fonts monetàries: total i pagat calculats a servidor en cèntims, pendent = màxim(0, total − pagat). El navegador no autoritza ni recalcula el preu del contracte.
- Percentatge = proporció de l'import pagat sobre el total, acotada entre 0 i 100. Si el total és zero, s'evita divisió per zero.
- El pagament complet mostra el mateix resum però **no** opcions de fraccionament.
- No s'alteren imports autoritzats, formularis fiscals, PK/identitats, permisos, OTP, Redsys, callbacks, workers, SIF, AEAT, enviaments ni factures.
- El component OTP només es compacta un cop verificat; les comprovacions server-side continuen obligatòries.
- PACK/GRUP i els seus camps no entren en aquesta decisió.

**Alternativa descartada:** aplicar les millores només als cursos fraccionats (PR original #1791), perquè una matrícula íntegra continuava mostrant el resum antic.

## Traçabilitat i estats

- **Implementació candidata original:** [PR #1791](https://github.com/orgmeriemprismacat-del/verifactu/pull/1791), desfasada respecte de `main`; la integració revisada es basa en `main` i copia només els fitxers afectats, sense portar-hi altres commits antics.
- **Codi:** `web/app/PagamentCursAutomatic.php`, `web/app/templates/vistes/paginaPagaments/curs.php`, `web/public/css1619773569/pagamentInscripcio.min.css`, `web/public/js1619773569/mostrarPagamentAutomatic.min.js`, `web/public/pagina_pagament_automatic.php` i miralls equivalents `sif/private/checkout-release/`; hashes de `release-manifest.json`.
- **DOCUMENTAT:** aquest acord i l'índex canònic.
- **IMPLEMENTAT:** integrat a `main` mitjançant la [PR #1809](https://github.com/orgmeriemprismacat-del/verifactu/pull/1809), merge `5a8c8747e1ae2646166c69e24112b9b6422b006a`. PR #1791 ha quedat superada.
- **PROVAT:** comprovacions estàtiques de paritat, placeholders i manifest; la sintaxi PHP/JS amb eines natives només es pot acreditar quan s'executi.
- **VERIFICAT:** pendent d'inspecció real mòbil/escriptori, càrrega de recursos, curs complet/fraccionat, imports, OTP i regressions.
- **DESPLEGAT:** pendent de publicació FTP de WEB/PAY-DEV; el merge a `main` no equival a desplegament al hosting.

No autoritza desplegament a PRE/PROD ni canvis de configuració, DDL o tractament fiscal.
