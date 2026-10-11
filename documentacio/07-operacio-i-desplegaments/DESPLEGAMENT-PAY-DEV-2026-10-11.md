# Separació WWW/PAY — procediment de desplegament a PAY-DEV

Destí indicat per la responsable: **pay-dev.prisma.cat**. Entorn **development**.
Origen WEB confirmat: **web-dev.prisma.cat**. Els dos processen el seu codi amb
`SIF_ENV=development`; inscripcions/recursos queden a WEB-DEV i confirmacions i
pagaments passen a PAY-DEV. Cal incorporar junts el helper JS `?ver=2`, els
bundles `?ver=pay-2`, el helper PHP i les plantilles adaptades.
Fonts de codi: `web/` i `sif/`. FileZilla és només el programa de transferència;
no s'afegeix cap aplicació FileZilla, Apache o MySQL al codi del projecte.
Les plantilles Apache descriuen requisits del servidor existent, no una instal·lació.
L'[arquitectura WWW/PAY](../01-arquitectura-i-context/SEPARACIO-WWW-PAY-2026-10-11.md)
detalla els fluxos, les proves executades i els límits de la validació.
Aquest paquet és una actualització de codi per integrar a una release existent;
**no és una instal·lació completa ni està autoritzat per activar producció**.

## Estat abans de pujar

- Codi a `web/` i `sif/`; `codi-drive/` restaurat com a referència.
- 722 assercions amb Apache 2.4.69 real, TLS i PHP FastCGI, totes correctes.
  Les dades i handlers de negoci de la prova són sintètics.
- Suite PHP/MySQL anterior: 116 proves correctes. No acredita el hosting ni el TPV real.
- Connexió FileZilla de PAY-DEV localitzada. **Cap fitxer pujat ni substituït.**
- FTPS bloquejat: el certificat retornat el 11/10/2026 caduca el 02/10/2026 i
  només inclou `prisma.cat` i `www.prisma.cat`, sense `pay-dev.prisma.cat`.
  No hi ha un certificat acceptat prèviament a FileZilla per a aquest host.
  Cal que el hosting renovi el certificat o proporcioni un nom FTPS vàlid;
  no s'ha passat a FTP sense xifrat ni s'ha desactivat la verificació.

## Quina carpeta va a cada lloc

L'arrel coneguda de PAY-DEV és `/furanet/sites/pay-dev.prisma.cat/web/htdocs`.
El DocumentRoot continua sent **htdocs/public/**. Aquesta ruta prové de la
configuració documentada; encara no s'ha pogut contrastar mitjançant el llistat FTPS.

| Carpeta local del paquet | Destinació | Moment |
| --- | --- | --- |
| `pay-dev/htdocs/config/` | `htdocs/config/` de PAY-DEV | Preparació |
| `pay-dev/htdocs/src/` | `htdocs/src/` de PAY-DEV | Preparació |
| `pay-dev/htdocs/scripts/` | `htdocs/scripts/` de PAY-DEV | Preparació |
| `pay-dev/htdocs/private/checkout-release/` | `htdocs/private/checkout-release/` de PAY-DEV | Sobre una release WEB completa i revisada |
| `pay-dev/htdocs/public/` | `htdocs/public/` de PAY-DEV | Després de completar i comprovar el runtime privat |
| `web-dev/htdocs/` | DocumentRoot existent de **web-dev.prisma.cat** | Només després de validar PAY-DEV |
| `configuration/` | Referència per editar la configuració privada existent | No copiar damunt dels secrets |

Si FileZilla ja està situat dins `htdocs/`, pujar-ne el **contingut**, sense crear
un segon `htdocs/`. No pujar `web-dev/` a PAY-DEV. No pujar el paquet a producció.
El `manifest.json` relaciona cada fitxer amb la seva font i el seu SHA-256.

## Ordre concret

1. Resoldre l'accés FTPS amb certificat vàlid. Descarregar una còpia dels fitxers
   remots que es modificaran i comparar-los amb la release prevista.
2. Confirmar que PAY-DEV té el nucli SIF desplegat i les seves dependències
   compatibles. El paquet inclou el router de domini; **no substitueix tota la
   release SIF, els workers, les migracions o els serveis fiscals**.
3. Preparar `private/checkout-release/` amb la release WEB revisada completa
   (classes, templates, dependències i connexió DEV); aplicar-hi els fitxers del
   paquet. `web/` al repositori és un conjunt parcial de fitxers modificats.
   **No copiar codi-drive sencer ni connectar-lo a bases productives.**
4. Incorporar les claus de `configuration/pay-domain.development.runtime-secrets.example.ini`
   a l'INI privat existent. Conservar credencials, certificats, flags de cutover i
   configuració fiscal. No substituir l'INI sencer per la plantilla.
5. Executar al servidor, des de `htdocs/`: `php scripts/preflight-pay-domain.php`.
   Qualsevol fitxer absent bloqueja l'activació. Aquest preflight només comprova
   fitxers i configuració; cal provar també les dependències dinàmiques, BD i correus.
6. Verificar el vhost amb `AllowEncodedSlashes NoDecode`, `mod_rewrite`,
   `mod_headers` i permisos d'override. Publicar `public/` conservant les API SIF.
7. Provar les URLs de PAY-DEV amb dades sintètiques, TPV sandbox i correu de proves.
   Validar tots els fluxos indicats al runbook abans d'activar les redireccions.
8. Només aleshores aplicar els fitxers a WEB-DEV, amb `SIF_ENV=development` al
   procés PHP i correus. La regla de WEB-DEV envia els GET/HEAD a PAY-DEV amb 302;
   els nous formularis fan POST directe. Els callbacks antics no es redirigeixen.

El flux complet de tastets encara depèn de l'alta backend, idempotència i
notificacions UC-108; no activar el seu nou formulari fins superar aquest gate.
Els callbacks legacy de taller/grup requereixen la seva validació funcional:
canviar-ne el domini no demostra absència de duplicats en aquests handlers.

## Generar el paquet de nou

El paquet és una sortida temporal opcional per facilitar la transferència.
No és una nova font de codi: qualsevol correcció s'ha de fer a `web/` o `sif/`
i després regenerar-lo. Les còpies generades per aquesta tasca s'han retirat
de `.codex-temp/` després de comprovar-les; el generador i les proves es conserven.

Des de l'arrel del repositori:

```powershell
node sif/scripts/build-pay-dev-overlay.cjs .codex-temp/pay-dev-overlay-nou
```

Utilitzar un directori nou. El generador no connecta al servidor, no inclou
secrets i només copia les fonts enumerades a `sif/config/pay-domain-deployment.json`.
No inclou fitxers de `original/`, `codi-drive/`, bases de dades o tests.

Si cal revertir, restaurar els fitxers WEB-DEV i les regles anteriors. Mantenir
els callbacks PAY-DEV disponibles per a les ordres iniciades durant la prova;
no esborrar ni reiniciar registres econòmics.
