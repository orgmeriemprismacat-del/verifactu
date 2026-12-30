# DEC-UC074-APROVACIO-ROLS-2026-10-24-01 — aprovació humana i rols de classificació fiscal

**Data d'aprovació:** 24/10/2026
**Estat:** ACORDADA EXPRESSAMENT per la responsable funcional de PrisMa en la conversa d'auditoria UC-074 del 24/10/2026.
**Lliurament:** documentada només a la candidata `audit/uc074-policy-boundary-20261024`, **no integrada a main ni desplegada**.
**Abast:** UC-074, aprovació humana de les decisions fiscals ordinàries que consumeixen UC-005/027/072 i, segons la seva pròpia autorització, UC-075/076; Intranet com a canal.

## Antecedent ja aprovat, no una decisió nova

El `registre-decisions.md` vigent ja conté, el **18/06/2026**, la decisió de substituir l'antic botó genèric `anul·lar factura` per un decisor fiscal segons causa real, factura existent i estat SIF: cancel·lació operativa, rectificativa, `RegistroAnulacion`, subsanació, alta correcta o incidència bloquejant. La política canònica de 10/10/2026 `documentacio/06-compliment-aeat/decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md` separa aquests registres de les devolucions econòmiques. **No es reobre ni se substitueix cap d'aquests acords.**

## Confirmació expressa del 24/10

1. Una acció d'Intranet que afecti una factura **ja emesa** ha de presentar una **proposta de tractament fiscal basada en els fets**, abans d'executar cap mutació fiscal, i una **persona autoritzada ha de confirmar** la classificació. No seleccionar per defecte una R, una anul·lació registral ni un `NO_FISCAL_EFFECT` a partir només del nom de l'acció, import o refund.
2. **Secretaria, Gestió i Facturació** són els tres àmbits de rol funcional autoritzats a **aprovar classificacions fiscals ordinàries UC-074**, subjectes a autenticació real, permisos de pantalla i allowlist backend específica. Cal verificar els identificadors de rol realment utilitzats a Intranet; aquests noms funcionals **no autoritzen** automàticament execució UC-005, UC-075, UC-076, enviament AEAT, ni altres operacions reservades. `SIF_UC074_CLASSIFICATION_WRITE_ROLES` continua OFF/buida fins a configuració autoritzada.
3. **L'antiga pantalla «anul·lar factura» s'ha de modificar profundament**, segons el seu cas d'ús/propi front de pantalla, no reutilitzar-la sense canvis ni reactivar els endpoints legacy 410. UC-074 proveeix el servei central de classificació; l'UC propietària del canal implementa el formulari, modal i adaptador.
4. Es pot reaprofitar la navegació/consulta com a punt d'entrada, **però no els antics writers fiscals**. `original/` i `codi-drive/` no es modifiquen.

## Conseqüències i alternatives descartades

- **Alternativa descartada:** permetre que l'antic botó `anul·lar factura` segueixi produint directament efectes fiscals amb paràmetres GET, sense classificació/confirmació.
- **Alternativa descartada:** reservar tota aprovació ordinària a un rol únic de «responsable fiscal», excloent els tres àmbits funcionals confirmats. La separació entre `approve` i `execute` es conserva.
- `NO_FISCAL_EFFECT` ja té política d'evidència a `CancellationNoFiscalEffectEvidenceGuard`; continua pendent d'un productor segur, sense inventar una política comercial nova.
- L'etiqueta històrica «complementària» no prova que calgui un executor fiscal independent: abans d'implementar-lo, vincular cada supòsit real al tractament fiscal aprovat (emissió ordinària, rectificativa o altra modalitat legalment acreditada).
- Si l'original no es pot consultar, no hi ha prova suficiente, o el criteri és dubtós, **bloquejar/revisar**, sense generar una decisió fictícia.

## Traçabilitat i verificació

- **Codi existent a main**: `sif/src/Service/FiscalCorrectionClassifier.php`, `sif/src/Service/InternalFiscalCorrectionScopeResolver.php`, `sif/src/Service/CancellationNoFiscalEffectEvidenceGuard.php`; `intranet/ajax/alumnes/anularFactura_Factures.php` és una barrera 410.
- **Front UC-074**: PR draft #1296, consolidació de policy version i dossier; cap implementació competitiva de la UI UC-001/UC-005.
- **Tests pendents de la decisió**: rol Secretaria/Gestió/Facturació real acceptat només amb scope UC-074; rol aliè i scope autodeclarat denegats; CSRF/HMAC i confirmació obligatòria; classificació caducada/estat fiscal canviat => 409; zero operacions econòmiques per sola classificació; cap reactivació d'endpoint antic. Verificació MySQL/HTTP/navegador/AEAT i desplegament **NO EXECUTATS**.
- **PENDENT VALIDACIÓ FISCAL**: mapatge de causes a tipologia AEAT en supòsits no coberts per rectificativa R1/R3/R4; l'acord de rols no aprova criteris fiscals nous.
- **Pendent de governança**: referenciar aquesta decisió a l'índex `registre-decisions.md` en la PR d'integració, reconciliant el fitxer compartit amb `main` actual, sense substituir-lo des d'una branca antiga.

**Cap merge, FTP, DDL, migració, flag ni desplegament autoritzat.**


## 30/12/2026 · Vigència parcial rectificació DEV

**SUPERADA PARCIALMENT PER** [DEC-FAC044-UC005-ROL-COMPARTIT-2026-12-30-01](DEC-FAC044-UC005-ROL-COMPARTIT-2026-12-30-01.md) la necessitat de llista de classificació separada quan és buida i el recorregut és estrictament rectificatiu DEV, amb actor autenticat i rol UC005 verificat. La llista UC074 explícita i les autoritzacions generals, altres entorns, confirmació humana i executors independents es mantenen. No s'autoritza una classificació a partir d'històric, ni una altra sortida fiscal o monetària.
