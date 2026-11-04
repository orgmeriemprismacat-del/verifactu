# EXEC-MIGRACIO-EMPAQUETAT-REPRODUCCIO-OFFLINE-2026-11-04-44

**Data:** 04/11/2026. **Estat de l'encàrrec:** ACORDAT EXPRESSAMENT.
**Font:** responsable del projecte, continuació de #1410 després del lliurament C43.

## Encàrrec verificable

Missatge literal: «continua fins a tenir tota la migracio empecateda per reproduir».
S'interpreta com completar l'empaquetat necessari per reproduir la preparació,
la verificació i el postflight dels snapshots, amb les eines canòniques i
els inputs privats. No s'interpreta com autorització d'aplicar migracions a
BD reals, activar emissió ni resoldre per inferència revisions materials.

## Abast tècnic del lliurament

- Conservar el codi C43 qualificat, els seus 90 pins runtime i 58 contractes,
  els 149 SQL canònics, MigrationRunner, ledger i guards existents.
- Empaquetar fora de Git les sis fonts originals exactes, el perfil de 32
  fitxers revisats UC011, el paquet C43, els suplements amb la seva
  procedència i els quatre exports LAB amb el manifest V2 original.
- Afegir només eines d'empaquetat, inspecció i reproducció offline que
  invoquin els preparadors/verificadors canònics. Cap nou ETL, writer fiscal,
  classificador, runner SQL o via alternativa d'aplicació.
- Fer explícits els límits del transport: permisos privats, hashes externs,
  rutes relatives de lliurament, rebinding nou quan una ruta canvia i
  preservació dels manifests antics. No editar hashes ni identitats per
  fer passar una comprovació.
- Reproduir els artefactes des d'una extracció nova i comparar els valors de
  negoci. Les rutes d'origen, el moment de finalització d'una auditoria i
  identitats d'inode poden canviar legítimament; aquesta diferència no
  autoritza modificar dades o ometre comprovacions de contingut.

Aquest registre documenta l'encàrrec i la seva implementació tècnica. No
introdueix cap nova regla funcional o fiscal, excepció de dades, aprovació
de contingut històric o permís d'aplicació. Cap decisió anterior queda
substituïda. Les eines noves no amplien el perfil d'execució dels
runners estructurals o de dades.

## Context canònic fixat per reproduir

L'inspector existent identifica 350 fitxers d'entrada de codi, evidència i
SQL, més enllà dels 90/58 pins del pipeline. Entre ells hi ha el registre
de decisions C43 i consumidors de WEB. Afegir aquest registre C44 al context
del catàleg canviaria legítimament aquelles metadades i impediria afirmar
que s'ha reproduït el mateix context C43.

Les eines d'empaquetat C44 reben per això un `--canonical-checkout` explícit,
fixat al codi publicat b09f9272d346cfb4f387a211ea3e6f71e151e852 i als
350 fingerprints qualificats. El registre i les eines C44 es versionen en
la continuació actual, mentre la preparació es reprodueix sobre aquell
context històric de lectura. No s'ignora cap hash del registre ni es
substitueixen les decisions vigents. Són revisions de Git del mateix
projecte per a un assaig, no dues aplicacions PAY ni una nova implementació.
Una futura aplicació d'un altre codi necessita qualificació pròpia.

## Límits que es conserven

UC011/#870 manté propietari independent. Els 72 ponts documentals WEB
pendents no es consideren implementats perquè un kit els inclogui. Les
302 revisions materials, les 14 diferències històriques GESTIO sense
resoldre, les referències de rol en quarantena, les exclusions SL i els
sis vincles ajornats continuen identificats. Els diagnòstics lògics heretats
no desapareixen amb l'empaquetat. L'execució offline de postflight amb
sortida 2 i REVIEW no es converteix en PASS del conjunt.

L'assaig natiu d'estructura i dades anterior, la seva reproducció en un
laboratori nou, l'aplicació DEV i la validació funcional al hosting són
estats diferents. El kit no autoritza restaurar dumps LAB sobre DEV ni
reutilitzar permisos/UUID de LAB a un altre servidor. No s'executarà SQL
sobre web_dev, gestio_dev, intra_dev, sif_dev o producció.

## Alternatives i traçabilitat

Alternativa descartada: presentar el ZIP C43 de resultats com si contingués
tots els inputs i ordres per regenerar-los. El seu verify-package real és
vàlid, però no resol les dependències externes de fonts i procedència.
També es descarta copiar una segona aplicació PAY, editar scripts de prova
antics per dissimular canvis de ruta o sobreescriure manifests originals.

**DOCUMENTAT:** aquest registre i guia de reproducció C44.
**IMPLEMENTAT:** empaquetador, llançador offline, comparador i verificador de suplements a C44, sense canvis al nucli C43.
**PROVAT:** regeneració completa real en 742,856 s i postflight independent en 1.136,218 s; 63 tests sintètics dels tres comandaments nous, 18 comprovacions dels suplements i recomposició real dels cinc fragments. No es presenta CI remota com a verda.
**VERIFICAT:** 860 artefactes amb 856 bytes exactes i 4 variacions limitades de metadades; 14 artefactes de postflight exactes i un diagnòstic amb dues claus de nom de fitxer vinculades als mateixos hashes. Es conserven REVIEW, revisions i exclusions. [Rebut de preparació](../../documentacio/05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation44-complete-kit-preparation-reproduction-verification.json) i [postflight](../../documentacio/05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation44-independent-postflight-reproduction-verification.json).
**DESPLEGAT:** NO. Cap migració real, activació, merge o desplegament.

Antecedent: [C43](EXEC-MIGRACIO-PERMIS-HISTORIC-ACOTAT-I-CRONOLOGIA-RECTIFICATIVES-2026-11-04-43.md).
Guia: [reproducció C44](../../documentacio/07-operacio-i-desplegaments/MIGRACIO-KIT-REPRODUCCIO-C44-2026-11-04.md).
