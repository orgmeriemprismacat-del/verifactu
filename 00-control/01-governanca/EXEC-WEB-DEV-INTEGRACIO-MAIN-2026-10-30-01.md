# EXEC-WEB-DEV-INTEGRACIO-MAIN-2026-10-30-01 — autorització de fusió de #1439

**Data:** 30/10/2026. **Estat de decisió:** ACORDADA expressament per la responsable.
**Font:** instrucció literal «llavors fusiona amb el main», després de confirmar
la compleció del codi, la seva presència a GitHub i la validació de hosting separada.
**PR:** [#1439](https://github.com/orgmeriemprismacat-del/verifactu/pull/1439).
**Branca:** `feature/web-dev-public-private-layout-20261030`.
**Decisió d'arquitectura:** [DEC-WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30-01](DEC-WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30-01.md).

## Aprovació i límits

La responsable autoritza fusionar a `main` el codi adaptat de la mateixa PR:
`public/app/vendor`, includes i rutes, biblioteques privades, butlletí i via privada
UC111, amb builders, proves i documentació revisats. **SUPERADA PER aquesta
autorització exclusivament la restricció anterior de no fusionar a main.**
No es redefineix cap regla de negoci, consentiment, fiscalitat, HMAC o idempotència.
Es mantenen separats el merge de codi, la comprovació de hosting i el desplegament.
No s'autoritza executar DDL o SQL real, modificar dades, enviar correus, activar
flags, Redsys/AEAT, fer FTP, reinstal·lar SIF o desplegar a cap entorn.

La responsable pujarà directament els originals d'imatges a `htdocs/public/img/`
i favicon a `htdocs/public/favicon.ico`; no és una dependència per fusionar el
codi revisat. Els recursos dinàmics i el funcionament al servidor no es presumeixen.

## Candidata i verificació

- Main contrastat abans del registre: `c42655dd4c289b28ba9d05e82b7adbbe3f9135bf`.
- Codi candidat verificat i pujat: `fb75428782ff323682409e62395de4a958e7bd28`.
- Aquest registre i els seus enllaços són un canvi només documental posterior;
  no alteren els bytes del runtime o del paquet ja verificat.
- Evidències: [confirmació i adaptació](../../documentacio/05-proves-i-evidencies/WEB-DEV-2026-10-30/newsletter-confirmation-validation.json),
  [revisió independent](../../documentacio/05-proves-i-evidencies/WEB-DEV-2026-10-30/newsletter-independent-review.json)
  i [límits de les suites històriques](../../documentacio/05-proves-i-evidencies/WEB-DEV-2026-10-30/historical-suite-results.json).
- Proves locals: 224 confirmació, 44 petició, 1.312 frontend, 2.169 Apache/TLS;
  paquet net doble de 3.355 membres idèntics, 895 WEB, 26 manipulacions, 21 fronteres
  i 2.705 PHP sense errors de sintaxi. MIME/PDF/autoload locals WEB/PAY correctes.
- GitHub Actions té execucions `failure`; no es declara CI verda. Es conserven
  les limitacions documentades i no es desactiven checks ni proteccions de branca.
  Els jobs inspeccionats PAY `124045912326` i UC111 `124045908569` no tenen
  passos executats ni runner assignat; els logs retornen `404 BlobNotFound`.
  La causa exacta és indeterminada: no s'atribueix ni al codi ni a facturació.

L'alternativa de mantenir la PR indefinidament en Draft queda descartada per
l'ordre expressa de fusió. La transició a Ready i la fusió es fan a la mateixa
PR, amb SHA esperat i conservant la història de commits.

## Estats independents i acreditació del resultat

**DOCUMENTAT:** autorització registrada conjuntament amb la integració.
**IMPLEMENTAT / PROVAT LOCALMENT:** candidata i evidències anteriors.
**HOSTING / DESPLEGAT:** no verificat / no executat.

Aquest document no predeclara una fusió reeixida: el resultat s'acredita amb
`merged=true`, SHA retornat per GitHub i lectura posterior de `main`, comprovant
els pares, l'ancestre candidat i la igualtat dels arbres de codi. Un ACK absent o
una protecció de branca que rebutgi l'operació no es pot substituir per una
afirmació de fusió ni per un push forçat.
