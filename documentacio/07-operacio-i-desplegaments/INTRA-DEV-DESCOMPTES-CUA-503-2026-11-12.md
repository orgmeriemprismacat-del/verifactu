# INTRA DEV · Correcció del 503 en carregar els pendents de descomptes

**Data:** 12/11/2026. **Base revisada:** `eacb2202ac28a270217e9113867dae39846706ab`.
Continuació tècnica de [DEC-INTRA-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12-02](../../00-control/01-governanca/DEC-INTRA-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12-02.md),
arran de la incidència de Meriem: es mostra «No s’ha pogut confirmar
l’operació. Torna-ho a provar amb la mateixa validació.» i falta una inscripció
pendent. No s’introdueix una nova regla funcional ni d’autorització.

## Causa reproduïda

`app/ajax/alumnes/discountValidationQueue.php` definia `$root` com a arrel
d’Intranet i carregava `app/inc/comprovarSessio.php`. PHP inclou aquest fitxer
en el mateix àmbit de variables: el bootstrap real assigna `$root` a `intranet/app`.
La dependència següent es buscava a `intranet/app/app/IntranetDiscountSectionAccess.php`.
El `catch` retornava 503 `DISCOUNT_QUEUE_UNAVAILABLE` abans de l’ACL de l’apartat
i de la consulta de pendents, encara que les credencials fossin vàlides.

El `post()` compartit del frontend presentava aquest error de lectura com
si hagués fallat una operació de validació. El literal de la incidència no
demostra que s’hagués executat cap decisió.

La reproducció executa el bootstrap de sessió, la comprovació de credencials,
l’ACL `apartats`, el lector i el controlador reals; només substitueix l’IO
de base de dades per dades sintètiques. Abans de corregir-lo, les dues cues
retornen 503 després de revalidar la sessió, sense consulta d’apartats ni de
pendents. Amb el controlador corregit, la mateixa prova retorna 200 i una
fila pendent per cada cua. Són resultats de PHP CLI, no peticions al hosting.

## Correcció

- Les dependències del controlador es resolen amb `dirname(__DIR__, 2)`;
  no depenen d’una variable modificable pel fitxer de sessió.
- El frontend distingeix un error de consulta d’una decisió amb resposta
  incerta. Només mostra l’estat buit després d’una consulta completada.
- Un detall no disponible (409/503) no impedeix recuperar les altres
  validacions guardades. La pèrdua de transport, sessió o READ atura el lot;
  els identificadors, el sentit i els memos de tots els reintents es conserven.
- Es mantenen les consultes originals, els permisos READ/WRITE d’`apartats`,
  CSRF, els gates d’acció, els identificadors dels reintents i els writers.
  La reparació no necessita SQL, migracions, canvis de permisos ni flags.

Les proves de la correcció anterior (#1713) havien substituït el bootstrap
de sessió en el test del controlador. Per això no detectaven aquesta
col·lisió. La regressió nova incorpora el fitxer de sessió de producció
sense modificar-lo i comprova també els casos d’accés denegat.

## Aplicació a la instal·lació existent

El canvi de runtime consta de dos fitxers, relatius a l’arrel privada
d’Intranet; `public/` continua essent el DocumentRoot:

| Origen al repositori | Destí relatiu a la instal·lació INTRA DEV |
|---|---|
| `intranet/app/ajax/alumnes/discountValidationQueue.php` | `app/ajax/alumnes/discountValidationQueue.php` |
| `intranet/public/js/validar-descomptes-taules.js` | `public/js/validar-descomptes-taules.js` |

Conservar una còpia dels dos fitxers anteriors, substituir-los per FTP en
la instal·lació existent i recarregar `/alumnes/validar-descomptes/`.
`IntranetDevAccess::discountAssets()` ja afegeix al JS una versió basada
en el hash del contingut; no cal canviar el shell ni crear una ruta nova.
El paquet de correcció és incremental i pressuposa la pantalla de #1713
instal·lada amb les seves dependències. Les instruccions i les proves del
paquet es conserven fora del DocumentRoot; només es transfereix el codi.

Verificació al hosting després de la transferència: amb sessió autoritzada,
les dues peticions `action=pending` han de respondre amb `ok:true`; comprovar
la inscripció pendent indicada per la responsable. Aquesta reparació no
ha llegit ni modificat la seva inscripció real. Si persisteix una diferència
de dades, cal contrastar-ne l’estat amb els filtres originals, sense canviar
`VALID_DESC` ni els permisos per forçar-ne l’aparició.

## Evidència i estat

Les ordres, resultats, hashes i límits de la verificació local es consignen
a [l’evidència de la correcció](../05-proves-i-evidencies/INTRA-DEV/descomptes-cua-503-2026-11-12.json).

| Suite local | Comprovacions PASS |
|---|---:|
| Cua amb bootstrap real de sessió i configuració privada | 51 |
| Contracte del controlador de la cua | 23 |
| Lector i paginació de pendents | 53 |
| DOM de taules, consulta, errors i recuperació | 93 |
| Regressió documental i projecció | 92 |
| Permisos del renderer i frontend | 42 |
| **Total, 6 suites** | **354** |

Sintaxi correcta dels dos PHP i dos JS nous/modificats. El control negatiu
de la regressió amb el controlador anterior falla com s’espera. El contrast
del productor UC020b i els dos DDL versionats confirma `VALID_DESC=0` i
`INSC CURS DEFAULT '0'`, compatibles amb el filtre original; no s’ha llegit
cap registre d’alumne per fer aquest contrast.

**DOCUMENTAT / IMPLEMENTAT:** correcció acotada de lectura i presentació.
**PROVAT:** reproducció abans/després amb bootstrap real i dades sintètiques;
regressions detallades a l’evidència. **VERIFICAT AL HOSTING / DESPLEGAT:**
pendent; no s’ha transferit codi ni executat SQL des d’aquesta tasca.
Els límits funcionals del [lliurament anterior](INTRA-DEV-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12.md)
continuen separats d’aquesta incidència de càrrega.
