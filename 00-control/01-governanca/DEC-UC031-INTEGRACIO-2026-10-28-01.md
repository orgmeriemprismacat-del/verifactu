# DEC-UC031-INTEGRACIO-2026-10-28-01 — Integració expressament autoritzada

**Execució comprovada:** #1392 fusionada a main en `ef345ce3bc0a1d329a9bc6b85d808d1dcbf14bcc`, arbre `780313b27196c2d6fd48e0582e5ef0edc8efff2f`, igual al de la candidata autoritzada. [Tancament i verificació de fonts](../../documentacio/04-casos-us/UC-031/06-integracio-main-2026-10-28.md). L'autorització prèvia i el seu estat en registrar-la es conserven a continuació; entorn i desplegament continuen separats.

**Data:** 28/10/2026. **Estat:** ACORDADA.  
**Responsable:** Meriem, responsable del projecte.  
**Autorització literal:** «completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET. SI JA ESTA COMPLET INTEGRA'L AMB EL MAIN».

## Condició, abast i motiu

S'autoritza integrar la composició UC031 de la [PR #1392](https://github.com/orgmeriemprismacat-del/verifactu/pull/1392) després de comprovar que el desenvolupament del recorregut declarat és complet i compatible amb main. L'abast és subsanar el registre d'una factura expedida immutable correcta, inclosos proposta/aprovació, execució, rebuig conegut, recuperació, certificat auditat, continuació FIFO i consumidors operatius.

Main revalidat: `673c94ab332e6495ce823fa0c101b76b0896b46b`, arbre `cf376c31b73d6cbde0b708eda6d5b31809a7daaf`. Cap revisat de #1392: `05c50ec68fee491115a9f4f10b29af5a2d5b533f`; runtime provat: `e968050c02b6359412f54076e95b99b3f57641da`. La diferència entre aquests dos caps és una esmena del camp main_tree de l'inventari; cap canvi de runtime.

La revisió estàtica ha comprovat la font immutable i les proves d'estat AEAT, proposta/aprovació vinculades, writer/replay, persistència atòmica del certificat, selector de cua compartit, HOLD/retry, mètriques/alertes, rutes i dependències. No queda cap manca de codi coneguda dins d'aquest perímetre. Les 123 fonts del manifest de proves mantenen els hashes. Els 28 paths afegits/modificats per main des de la base auditada no intersecten els 185 fitxers necessaris del lot; el registre transversal de decisions es reconcilia preservant íntegrament main i la candidata.

## Aplicació i traçabilitat

1. Registrar aquesta autorització i preservar les decisions vigents abans de fusionar.
2. Reconciliar la candidata amb el main fixat sense alterar les fonts de runtime provades ni importar en bloc les branques propietàries #1316/#1296/#922/#924.
3. Fer una fusió ordinària de #1392 amb el SHA de cap esperat i els controls vigents, sense bypass ni force push.
4. Només després de la resposta de GitHub, fixar el SHA real de main, comprovar la presència i els blobs del recorregut i actualitzar la certificació segons [DEC-GOV-UC-DEV-2026-10-16-01](DEC-GOV-UC-DEV-2026-10-16-01.md).

**Estat en registrar l'autorització:** integració autoritzada, encara no acreditada per aquest document. La confirmació efectiva i el SHA de fusió s'han de registrar després de l'operació.

[Dossier de desenvolupament](../../documentacio/04-casos-us/UC-031/04-desenvolupament-complet-2026-10-28.md), [inventari i procedència](../../documentacio/04-casos-us/UC-031/05-consolidacio-implementacio-2026-10-28.json) i [proves existents i límits](../../documentacio/05-proves-i-evidencies/UC-031/2026-10-28-implementacio/README.md). La revalidació no s'etiqueta com una nova execució de bateries. La preservació del registre s'ha comprovat amb el checker canònic afegit per UC128.

## Vigència i límits

**SUPERADA PER DEC-UC031-INTEGRACIO-2026-10-28-01**, exclusivament per a la integració de #1392, la prohibició anterior de merge recollida a [DEC-UC031-COMPLETAR-DESENVOLUPAMENT-2026-10-28-01](DEC-UC031-COMPLETAR-DESENVOLUPAMENT-2026-10-28-01.md) i als dossiers del tall anterior. La resta de límits continua vigent.

La fusió no acredita acceptació AEAT, validació fiscal operativa, MySQL/InnoDB, concurrència real, hosting, HMAC/TLS entre hosts, navegador real o desplegament. Es mantenen **PENDENT VALIDACIÓ FISCAL** dels casos operatius i les verificacions ajornades #1309/#712/#723. La CI sense passos executats no es presenta com a PASS ni com una fallada funcional reproduïda.

No s'autoritzen desplegament, FTP, migracions de BD, activacions de flags, operacions reals AEAT/SMTP/pagaments ni una ampliació de l'abast. No es modifiquen original ni codi-drive.

**Alternatives descartades:** donar el desenvolupament per integrat només perquè hi ha una PR; esperar proves d'entorn expressament ajornades com si fossin codi absent; fusionar branques antigues completes; sobreescriure decisions d'altres fronts; confondre la integració amb autorització d'operar o desplegar.
