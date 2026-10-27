# UC-006 — integració autoritzada amb main, 27/10/2026

PR [#1357](https://github.com/orgmeriemprismacat-del/verifactu/pull/1357).
Autorització expressa de la responsable: «si la implementacio esta acabada,
fusiona amb el main», registrada a DEC-UC006-FUSIO-2026-10-27-03.
Només desenvolupament ordinari; cap autorització d'activació/desplegament.

## Reconciliació

Implementació original `8738776d8`, merge de main UC029/029a `d5f4eaebc`;
segona reconciliació `6045360d3` amb `main@9dd5685d087ed291cb89e4e31411038548523208`
(UC082 i document acadèmic UC130 incorporats mentre es validava la candidata).

- Conservar les dues entrades al registre i els índexs de documentació.
- Conservar `StrictMoneyCents`, identitats/metadata estrictes, revisió i hash de
  context UC029a, validació de factura activa i saldo per factura d'UC029.
- Afegir-hi la identitat de rebut per aplicació UC006 i el replay històric,
  sense reintroduir imports float ni retirar guards del main.
- A la fixture compartida es conserva el `TransactionRunner` de main.
- Quinze fitxers de main sobre PaymentService/Repository, saldo/consumidor
  UC029a, reconciliació UC082 i documents UC130 són byte-idèntics al main citat.
  El manifest conserva els Git blob SHA corresponents.

## Revalidació local

PHP 8.4.24 i MySQL 8.4.13, bases sintètiques localhost amb els guards habituals.

| Prova | Resultat |
| --- | --- |
| Suite UC006 sobre main final reconciliat | **196 PASS / 0 FAIL** |
| UC029 sobre la primera reconciliació (codi de saldo igual a la final) | **66 PASS / 0 FAIL** |
| UC029a sobre la primera reconciliació (codi de compensació igual a la final) | **81 PASS / 0 FAIL** |
| Endpoints Intranet HTTP | **23 PASS / 0 FAIL** |
| Chromium, JS UC006 real i respostes sintètiques | **5 PASS / 0 FAIL** |
| Diners, auditoria, replay i capabilities UC013 dirigits | **42/42, 43/43, 23/23 i 13/13** |
| PHP nous/modificats respecte main | **32 lints PASS** |
| YAML CI i diff sense conflictes/espais finals | **PASS** |

L'augment de 184 a 196 mètodes UC006 inclou proves addicionals de main;
no és un canvi de criteri d'èxit. La prova de concurrència manté dues
connexions/processos sobre el cas i una sola notificació final.

[Logs i manifest](../../05-proves-i-evidencies/UC-006/2026-10-27-main-integration/).
CI remot del head `3e0aed1f6`: els workflows reporten `failure`; el run UC006
`40431526191`, job `121950094407`, retorna `steps=[]`. Els jobs SIF i UC013
consultats tampoc acrediten passos executats. No hi ha CI PASS ni prova de
regressió de codi derivable d'aquesta sortida incompleta; causa remota no
acreditada. Es registra el límit i s'utilitza la validació local anterior per
la fusió expressament autoritzada. No es desactiven checks ni es fa un push
forçat a main: la fusió s'efectua amb l'API ordinària de GitHub.

## Estat i efectivitat

DOCUMENTAT, IMPLEMENTAT i PROVAT localment sobre la candidata reconciliada.
La fusió està autoritzada i es materialitza mitjançant la PR #1357;
la seva resposta GitHub i el commit de main determinen l'efectivitat final.
Verificar que el head de la candidata és ancestre de main després de fusionar.

La pantalla i el backend ordinari estan acabats; F-03, finançament USOC i
qualificació fiscal/hosting conserven els gates del dossier16. Cap flag
activada, DDL de hosting, FTP, pagament, AEAT o correu real. DESPLEGAT: no.
