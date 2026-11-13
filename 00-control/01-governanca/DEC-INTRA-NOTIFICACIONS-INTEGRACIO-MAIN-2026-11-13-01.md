# DEC-INTRA-NOTIFICACIONS-INTEGRACIO-MAIN-2026-11-13-01

**Data:** 13/11/2026. **Responsable:** Meriem. **Estat:** ACORDADA per a la integració de codi.

## Autorització i abast

La responsable indica «si no hi ha problemes integra-la amb el main» després de la revisió i continuació de la PR #1691. S'autoritza integrar aquesta candidata, amb les correccions, productors i dependències ja revisats, després de verificar conflictes i regressions. No aprova una política nova de destinataris ni amplia la captura a altres sistemes.

Fonts: [regla de rols/ruta](DEC-INTRA-NOTIFICACIONS-ROL-RUTA-2026-11-11-01.md), [encàrrec de continuació](EXEC-INTRA-NOTIFICACIONS-CONTINUACIO-2026-11-12-01.md), [PR #1691](https://github.com/orgmeriemprismacat-del/verifactu/pull/1691) i [proves i aplicació](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-NOTIFICACIONS-COMPLECIO-2026-11-12.md).

## Condicions verificades

- Reconciliació de la candidata `14a34aed7` amb `main@a621bf0138393ae4fe131a986ada42a182361c61`, sense conflictes. Els nous circuits de descomptes, retorn CURS i AEAT de main es preserven.
- Els **44 blobs** de runtime/tests vinculats a les proves locals MySQL/HTTP/Chromium del 12/11 continuen idèntics; no es repeteixen aquelles proves ni s'atribueix una nova execució.
- Runners offline de notificacions, 34 lints PHP, menú/històric compartit (41), control d'entrada de descomptes (65) i integritat del diff revalidats. L'antiga fallada d'entrada de descomptes ja és resolta pel nou main; queda un control literal obsolet del shell d'accessos, idèntic a main, sense regressió.
- Sense ressenyes de petició de canvis ni fils de revisió pendents observats.
- GitHub Actions mostra fallades **sense passos executats** a la candidata i a main. Exemple candidata: run `43237179092`, job `131247524149`, steps buits i log `404 BlobNotFound`. Exemple main: run `43322233418`, job `131545572451`, steps buits. La causa remota no està acreditada; no es diu CI PASS ni s'infereix una fallada funcional de tests que no han arrencat. Les comprovacions de fusió de GitHub es mantenen, sense bypass.

[Evidència de revalidació](../../documentacio/05-proves-i-evidencies/2026-11-13-intra-notificacions-integracio-main.json).

## Motiu, alternatives i límits

Integrar el desenvolupament provat perquè sigui la font comuna de main. Es descarten forçar o reescriure main, perdre canvis nous, declarar CI verda sense proves, activar flags o recrear les taules existents per resoldre un problema d'execució remota.

**SUPERADA PARCIALMENT PER aquesta autorització** la menció «DRAFT / no merge» de la preparació i continuació del 11–12/11, només quant a la fusió de #1691. Les limitacions de desplegament es mantenen: no FTP, configuració privada, secrets, grants, DDL, flags, cron, enviaments ni PRE/PROD.

**Lliurament:** codi/documentació/proves a la candidata. La fusió només es considerarà executada després de la confirmació de GitHub; l'estat i SHA efectius es consignen a la PR. Integrat a main no equival a notificacions desplegades o activades.
