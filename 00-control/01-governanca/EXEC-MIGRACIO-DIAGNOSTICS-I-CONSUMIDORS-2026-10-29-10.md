# EXEC-MIGRACIO-DIAGNOSTICS-I-CONSUMIDORS-2026-10-29-10

**Estat de l'encàrrec:** ACORDAT per la responsable el29/10/2026.
**Font:** «continua», després del lliurament `2db11b818` de #1410.
Autoritza continuar la preparació de migracions i les proves locals, preservant
totes les prohibicions i les decisions materials pendents dels acords08/09.
No s'amplia l'autorització a SQL a BD reals, activacions, desplegaments o merges.

## Desenvolupament dins els contractes existents

- Preparar un dossier privat dels conflictes de dades que mostri PK i camps
  divergents necessaris per a la revisió del propietari. Reutilitzar les
  captures/comparadors i els pins existents, sense un segon detector. No publicar
  dades personals, credencials, secrets, dumps o deltes. Excloure configuració
  i redactar credencials fins i tot en el dossier privat. No produir SQL corrector,
  aprovacions automàtiques, acceptació de destí o modificacions del manifest.
- Compondre els diagnòstics existents de referències abans/després i preparar
  SELECT de FK físiques per a phpMyAdmin. Diferenciar FK, relacions PHP i candidats
  ambigus. Inputs parcials o relacions no acreditades no poden donar PASS global.
  La generació de consultes no acredita que s'hagin executat ni zero orfes.
- Corregir l'encaminament de lectura de `SifLegacyInvoiceMutationGuard`: factures
  històriques a GESTIO i matrícules a WEB, segons la separació ja acordada del
  11/10 i l'aplicació UC001 del12/10 registrades a `registre-decisions.md`.
  Reutilitzar `ConnexioGestio` de només lectura i `ConnexioWeb`; preservar primera
  consulta SIF, semàntica compartida de `factura_relacionada` i rebuig si no es pot
  verificar la cobertura. No canviar callbacks escriptors, emetre factures o
  habilitar flags per evitar l'absència d'una taula a WEB.
- Revisar el nou contracte propietari UC011 a ref90b2a1e2 i, si s'acredita,
  afegir-ne el perfil SHA sense substituir els anteriors ni duplicar importador.
  Una ref revisada no és evidència material ni autorització d'importació.

## Alternatives, pendents i traça

Es descarten copiar factures o secrets a WEB per fer funcionar un consumidor,
inferir orfes de joins ambigus, exportar files personals al repositori, modificar
regles de negoci o fer que un report substitueixi la revisió material. Es
conserven l'índex immutable, els propietaris UC010/UC011/UC090 i la via RBAC única.

La correcció del guard és aplicació tècnica de propietat ja aprovada; no una
nova política fiscal, de pagament, de mutació o de permisos. Les decisions sobre
valors que continuen divergents i els efectes SIF prohibits continuen PENDENTS.
El SIF manté el NO-GO; cap DROP/TRUNCATE, factura/pagament/AEAT/hash fiscal nou,
ledger manual, SQL a DEV/producció, activació o merge.

Traça: #1410, acords08/09 i procediment consolidat. DOCUMENTAT, IMPLEMENTAT,
PROVAT, VERIFICAT AL HOSTING i DESPLEGAT són estats independents.
