# UC-002 — Visualització d'imports sense arrodoniment Javascript (20/10/2026)

**Estat: implementat només a la PR #903, DRAFT / NO-GO.** Baseline main: 0e2d556e8c12c67d9f3e128f37069dbf1ea2de54. HEAD de la branca abans del canvi: b6e42671cfeb709576072971b1f645fd5a191ad8.

## Defecte reproduït

La funció intranet/js/alumnes-pagaments.js::sifMoney() feia Number(...).toFixed(2), que podia mostrar 2.999 com 3.00 EUR i 1e3 com 1000.00 EUR; en imports grans podia perdre precisió abans de representar el saldo. Això és un defecte de PRESENTACIÓ: els endpoints de cobrament segueixen HTTP 503 i no s'ha acreditat cap corrupció de ledger.

## Canvi i compatibilitat

Acceptar únicament decimals de tipus string amb signe opcional, fins a 15 dígits enters i màxim 2 decimals; admetre coma decimal, normalitzar zeros inicials i emplenar el segon decimal textualment. No es converteixen dades fiscals a Number ni s'arrodoneixen imports. Valors absents, floats JSON, exponents, subcèntims o arrays mostren —, no una quantitat fictícia. El backend segueix sent autoritat del saldo i els cèntims.

Adaptat a #903: intranet/js/alumnes-pagaments.js, intranet/tests/run-uc002-tombstones.sh i documentacio/04-casos-us/UC-002/README.md. Nous: intranet/tests/uc002-money-view-exact.test.cjs i aquest dossier. No s'han modificat original/, codi-drive/ ni fitxers d'altres PR.

## Proves i límits

PASS local amb Node 22.16.0: node --check de funció i test aïllats i 19/19 casos (imports exactes i negatius, decimals comma, entrades nul·les, arrays, valors exponencials, imports massa llargs i subcèntims). La regressió versionada extreu la funció del JS canònic. El checkout complet/CI del nou HEAD, navegador, HTTP/HMAC, MySQL/InnoDB, concurrència, SMTP, PDF/AEAT i entorns NO EXECUTATS.

SUPERADA PARCIALMENT la coerció visual a float. No s'alteren les decisions DEC-IDEMP/DEC-FRAC, ni l'outbox ni les barreres. #929 UC-023, #1130/#1167 modal, #969 notificacions, #946 resum WEB continuen fronts separats.

Ordres: node --check intranet/js/alumnes-pagaments.js; node intranet/tests/uc002-money-view-exact.test.cjs; bash intranet/tests/run-uc002-tombstones.sh.

Sense merge, FTP, DDL, flags, CHARGE, correu, AEAT ni deploy. Els HTTP 503 i els GET retirats 410 es mantenen.
