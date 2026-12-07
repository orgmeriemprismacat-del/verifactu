# Dependències, solapaments i transferència

**Abast actualitzat el 26/10/2026:** [decisió de la responsable](../../../00-control/01-governanca/DEC-INTRANET-FACTURACIO-ABAST-2026-10-26-01.md). Les files sobre baixa/canvi i els seus adaptadors són traspàs als UC-027/072 i UC-026/071 (economia UC-006), no feina pendent d’aquest front ni condició per tancar-lo. UC-074/005/075/076 continuen com a dependències del consumidor de tractament de factures. La verificació d’entorn queda per quan es pengi el codi; les mancances de contracte/codi i les proves locals es tracten abans i separadament.

Abans de crear fitxers s'han llegit els diffs de les refs de PR següents contra el `main` inspeccionat. Es preserven tots els seus fitxers. Els fitxers nous d'aquest dossier/eina/test no hi apareixen.

| Front | HEAD inspeccionat | Propietat i decisió d'aquest front |
| --- | --- | --- |
| #1296 UC-074 | `77adaea33b8486e056159073189d4f3dee6d2c5c` | Versió de política, `rectify.php`, guard, decisió aprovada de pantalles/rols i dossier UC-074. Consumir el contracte quan s'integri; no editar-los aquí. |
| #1313 UC-074 | `7039d528ede10dc7e7fee99a364fef8d7d8ed7d2` | Productor `NO_FISCAL_EFFECT`, `classify-correction.php`, configuració i proves. **L'adaptador de font actual denega 409 incondicionalment**; la bandera no el fa operatiu. No inventar aprovacions ni verificador de baixa. |
| #880 UC-005/087 | `ce3f64160f71cb7ff30f89475e36744d76fcb600` | `sifRectificarFactura.php`, payload builder, imports exactes i identitat fiscal. No reimplementar l'adaptador ni normalitzacions monetàries. |
| #905 UC-006/027 | `35a2034ca0f7aedef40b892c0a2b28eb3ed9e9b0` | `EnrollmentCancellationExecutionService`, evidència de refund Redsys i proves. Refund no és mera declaració d'èxit al navegador. No editar executor. |
| #908 UC-072 | `8372ecb0cb490743ac89d3965de600f250e8a756` | Entrada `enrollment-cancellations/manage.php`, input validator i dossier UC-072. No ampliar permisos/inputs en aquest front. |
| UC-001/007 | Codi integrat al tall base + `origin/intranet-consulta` (`79c195e73bb5dd852f5c3429751bba34c4b0efcf`) | Consulta, retirada de mutadors, sessió i promoció selectiva de `alumnes-mostrar-alumne.js`. No restaurar monòlit ni substitució massiva de JS. |

**Límit d'accés comprovat:** Git HTTPS funciona (`ls-remote`, `fetch` i lectura exacta de les refs). `api.github.com` respon `403 Forbidden` al proxy i les pàgines GitHub del repositori retornen 404. La política llegida no inclou `api.github.com`; `environment_status` té observacions actuals però estat de política `unknown`, sense bindings de secrets. **No s'ha pogut enumerar ni confirmar globalment l'estat OPEN/CLOSED/MERGED de totes les PR**. L'existència d'una ref `refs/pull/N/head` no prova estat obert. Es tracten #1296/#1313/#880 com a fronts en curs segons l'encàrrec, es comparen els seus bytes i es reporta la limitació. No es demana PAT ni s'intenta eludir el proxy.

Les branques `audit/uc072-http-boundary-and-canonical-dossier-20261015`, `integration/uc002-selective-intranet-gated-20261023` i `integration/intranet-original-consulta-source-selective-20261017` també s'han consultat. La d'UC-002 ja no presenta delta respecte a la base observada; això no certifica el runtime d'Intranet.

## Lots proposats als fronts propietaris (cap lot aplicat aquí)

| Prioritat | Origen → destí | Dependències i acceptació |
| --- | --- | --- |
| P0 | `anularFactura` / `guardarDadesFactura_Factures` → retirada UC-001 | Ja 410 a classe i endpoints; preservar-los. Retirar només codi mort en un lot UC-001 posterior, mantenint les proves de crida directa i cap bypass per flags. |
| P0 | `modalAnularFactura_Factures` → consulta UC-007 + proposta UC-074 + execució UC-005/075/076 | Reconstruir la UI segons `pantalles-i-contracte.md`; primer reconciliar #1296/#1313/#880, mapping d'actors i contracte de proposta. Cap formulari amb «A tornar» preseleccionat. |
| P0 | AJAX/JS de baixa de `codi-drive` → `intranet` | UC-027/072, prova autoritativa d'operació per `NO_FISCAL_EFFECT`, origen fiscal revalidat, permisos/CSRF, recuperació Moodle/SMTP. Promoció selectiva, no còpia de mètodes antics. |
| P0 | AJAX/JS de canvi de `codi-drive` → `intranet` | UC-026/071, amb economia UC-006: completar fiscal → econòmic → acadèmic → comunicacions, esquema WEB revisat, comprovació de filiació dels imports i idempotència interhost. |
| P1 | dependències comunes de render/DB/Moodle/mail → components revisats | Encoding de sortida HTML, credencials fora del codi, diferència entre Moodle antic/nou, enviament comprovable i estat parcial. No desplegar wrappers amb noms de columna incompatibles. |
| P1 | Comptador/tarifes de canvi/descomptes/promocions | Preservar traçabilitat, preu de la data de matrícula, descomptes validades, destinació dels diners i política de canvis. L'existència de texts històrics no aprova automàticament una tarifa vigent ni reobre PROMOJUL 2023. |

## Estat de lliurament

DOCUMENTAT: aquest dossier i inventari. IMPLEMENTAT: eina d'auditoria offline i proves pròpies. PROVAT: resultats de `proves.md`. VERIFICAT: bytes de fonts, SHA i execucions locals indicades. DESPLEGAT: NO. Integració fiscal completa: NO. Les mancances d'altres fronts no s'oculten com a «ja implementat» per la mera presència d'un servei.
