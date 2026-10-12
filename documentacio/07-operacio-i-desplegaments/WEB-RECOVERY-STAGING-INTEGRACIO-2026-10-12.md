# Recuperació WEB informativa sobre main — integració de codi prèvia a proves FTP

Data: 12/10/2026. Origen revisat: PR #697. Abast **estrictament read-only**.

## Integrat en aquesta branca
- 24 PHP de navegació i continguts WEB recuperats com a candidats DEV desactivats; 17 classes read-only i 4 CSS, amb la pàgina 404 local.
- `sif/config/pay-domain-deployment.json` ampliat per incloure només aquestes fonts WEB. No s'han substituït ni retrocedit les llistes SIF de main.
- `web/.htaccess`: bloqueig 404 dels tres camins `*_antic` i dels cinc PHP transaccionals, abans dels redirects WWW→PAY. Les rutes canòniques de pagament i callbacks continuen fora d'aquest bloqueig.
- Registre de 29 destinacions, decisions de 5 pendents i scripts de comprovació local i FTP.

## Exclusió deliberada
No s'han inclòs els 5 PHP transaccionals V1, la nova API d'inspector de #697, ni cap mutació SIF o intranet. Una URL legacy o un identificador `IDPAG` no és prova d'identitat ni autorització per facturar/cobrar. Les 24 pàgines tampoc no acrediten encara paritat d'imatges, SEO, formularis ni tots els components visuals del lloc històric.

## Política d'activació
- `SIF_ENV=development` i host literal `web-dev.prisma.cat` són requisits codificats en els renderers.
- Els flags `WEB_*_ENABLED` continuen **OFF**. No activar-los de manera global en generar un paquet.
- PRE/PROD i els cinc circuits transaccionals continuen **NO-GO**.
- Per a una validació visual positiva en DEV, habilitar puntualment només el flag de la pàgina que s'està comprovant, amb dades de prova i registre d'evidència; tornar-lo a OFF si falla.
- No copiar dades personals de PROD a DEV ni alterar `sif_dev` amb el bootstrap de base buida.

## Ordre d'operació acordat
1. Integrar el codi a `main` mantenint les proteccions i els flags OFF.
2. Preparar paquet des del `main` integrat amb `node sif/scripts/build-web-pay-ftp.cjs .codex-temp/web-pay-ftp-review` a un equip de desenvolupament que disposi de Node i PHP. No és un comandament per al hosting FTPS.
3. Pujar els fitxers exactes a WEB-DEV i PAY-DEV segons el manifest, separant DocumentRoot públic i fitxers privats i sense sobreescriure secrets; conservar hash i còpia de seguretat.
4. **Després de pujar**, fer comprovacions HTTP/Apache/navegador, PHP del hosting i `phpMyAdmin` segons `WEB-FTP-DB-BROWSER-ACCEPTANCE-2026-10-12.md`.
5. Resoldre incidències i acceptar les pàgines una per una; després validar PRE abans de qualsevol decisió productiva.

Les proves en servidor es **deixen pendents expressament fins després de la integració i la pujada FTP** per decisió de la responsable. El fet de fusionar codi amb flags OFF no és una certificació E2E ni una autorització per activar pagaments.
