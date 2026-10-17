# UC-087 — Extracte històric del registre abans de la conciliació amb main

**Data de preservació:** 17/10/2026. **Font exacta:** branca #942, blob de registre `1e674ae0431793d93704d344bdc7a096df04e3b0`. El registre canònic de main ja incorpora DEC-UC087 a través de #1065; el document de decisió és `00-control/01-governanca/DEC-UC087-DADES-FACTURACIO-2026-10-16.md`. Aquest extracte recull anotacions tècniques de l'antiga branca, **no crea una decisió competidora**, ni declara codi #942/#945 integrat.

**SUPERADA PARCIALMENT** l'afirmació que la decisió UC-087 no figura a main i qualsevol estat anterior sobre l'UC-107 (ara actualitzat a main). La classificació fiscal internacional, CP no-ES i IDOtro real continuen PENDENT VALIDACIÓ FISCAL; gate OFF.

---

## 2026-10-16 · DEC-UC087-DADES-FACTURACIO-2026-10-16-01 · Receptor i país fiscal per defecte

**ACORDADA PARCIALMENT per la responsable:** per al perfil del receptor de facturació de PrisMa, camps funcionals DNI/identificació, nom fiscal, direcció, població, província i estat/país fiscal; **Espanya és el valor per defecte**, modificable. La selecció inicial `ES` no és un defecte per si mateixa. No substituir un país estranger declarat ni considerar un número estranger un NIF espanyol només perquè el formulari s'ha iniciat amb ES.

**PENDENT** de confirmar com a camp nou obligatori: codi postal (actualment capturat/exigit en algunes vies), i la matriu d'identificacions estrangeres adequada per país/operació. El correu electrònic pot ser necessari per a notificacions, però no és camp fiscal general obligatori. La pregunta sobre si calen més dades no aprova nous requisits. **SUPERADA PARCIALMENT** la interpretació de l'auditoria UC-087 que qualifica el mer default ES d'error; no queda superada la necessitat de validar identitat i país quan hi ha dades estrangeres.

**Traça:** [decisió acotada](DEC-UC087-DADES-FACTURACIO-2026-10-16.md), [UC-087](../../documentacio/04-casos-us/UC-087/00-auditoria-frontera-receptor-estranger-2026-10-16.md), [proves i límits](../../documentacio/05-proves-i-evidencies/UC-087/2026-10-16-frontera-identificacio-no-db.md), PR #942. Documentat i **guard de representabilitat AEAT NIF incorporat en branca**, no integrat ni desplegat: el guard protegeix de documents estrangers etiquetats erròniament com a NIF però **no** implementa `IDOtro`/classificació fiscal per país. Un receptor no-ES amb NIF espanyol autèntic pot quedar bloquejat temporalment: NO és una exclusió funcional aprovada. Guard pur PHP 8.4.24 13/13 PASS; runner de flux NO EXECUTAT; CI fallada sense passos. Sense Go fiscal, FTP, flags, BD ni merge.
**REVALIDACIÓ DEL CONTRACTE TÈCNIC 16/10/2026 (NO NOVA APROVACIÓ):** [NIF/IDOtro i dependències](../../documentacio/04-casos-us/UC-087/01-contracte-identificacio-nif-idotro-2026-10-16.md) **SUPERADA PARCIALMENT** el guard inicial que denegava qualsevol país diferent d'ES. El SIF pot representar un NIF espanyol amb domicili estranger si `id_type=NIF` és explícit, i prepara `IDOtro` només amb tipus i país documental explícits. `SIF_UC087_IDOTRO_ISSUANCE_ENABLED` és OFF per defecte i NO ACTIVAT. La captura WEB/PAY de tipus documental està reservada a #945, sense duplicar els seus fitxers a #942. Prova guard pur 22/22 PASS local; mapper/XSD complet NO EXECUTAT; fiscalitat específica pendent. No declarar GO ni desplegar.


**CONTINUACIÓ TÈCNICA 16/10/2026:** [dossier 03](../../documentacio/04-casos-us/UC-087/03-correccions-xml-f2-i-regressions-2026-10-16.md) supera només les limitacions de prova: 108 casos focals + 6 regressions existents PASS locals (XML/XSD real inclòs). Corregits XML invàlid abans d'emissió i regressió F2; cap nova política fiscal. Captura/preflight #945 i lectura de receptor rectificat #880 continuen dependències obertes. Gate IDOtro OFF; sense integració a main, activació o deploy.

### UC-087 · Connexió de captura i identificació immutable (16/10/2026)

Continuació tècnica demanada per la responsable: [dossier 04](../../documentacio/04-casos-us/UC-087/04-connexion-captura-i-identitat-immutable-2026-10-16.md). Mateix normalitzador pur, captura condicional/preflight a #945 propietària, recuperació NIF/IDOtro i revalidació a #880 propietària; promocions exactes i paritat WEB/SIF, sense implementacions competidores. SUPERADA PARCIALMENT la manca de codi d'aquests dos trams descrita als dossiers anteriors. No nova aprovació fiscal, NIF semàntic o tipus 07; gate IDOtro OFF. Implementat en candidates, main ac7ca979e6e9019bf425f60054038c9f60a8b6d4; proves locals separades i entorn ajornat. Sense merge/rebase, deploy, FTP, migracions, dades reals ni flags.

---

**Ús:** evidència històrica SHA; per a estat vigent llegir `main`, el document canònic UC-087 i la matriu de dependències actual. Sense merge, rebase, DDL, flags ni desplegament.
