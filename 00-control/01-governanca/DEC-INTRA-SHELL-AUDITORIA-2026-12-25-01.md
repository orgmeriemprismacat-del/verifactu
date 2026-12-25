# DEC-INTRA-SHELL-AUDITORIA-2026-12-25-01 — Adopció transversal del shell

**25/12/2026 · Aprovada per Meriem:** revisar els apartats nous i adaptar-los a la regla [DEC-INTRA-SHELL-COMU-2026-12-25-01](DEC-INTRA-SHELL-COMU-2026-12-25-01.md), integrar codi a main mantenint mode transitori i tots els flags intactes.

- El shell autenticat (apartats explícitament autoritzats, gestor d'accessos i notificacions) comença amb el sidebar completament ocult, no una columna d'icones. Hamburguesa circular #496baa, sessió i logout reals, títol únic, fons gris #edf2f6 de l'amplada i alçada disponibles. Escape tanca i retorna el focus; aria-expanded, aria-controls, inert i aria-hidden sincronitzats. Inici/perfil conserven la preferència original. CSS del login i del menú específic d'entorn intactes.
- Consulta alumne: desapareix capçalera duplicada i breadcrumb, es manté l'enllaç a l'històric condicionat per permís. FAC044: eliminats els duplicats CSS del shell. Morosos: capçalera interior descriu els expedients. No es canvien filtres, imports, escriptors o flags.
- 26 pàgines recuperades: adaptador de presentació exclusiu de DEV després de l'ACL fixa existent; lectura d'apartats i logout canònics. Contingut, scripts, modals, permisos READ/WRITE i fallback d'altres entorns intactes. L'ACL WRITE s'avalua per a la indicació d'edició, no substitueix verificació del backend. REGAL: només GET, conserva gate propi, ACL, CSRF, POST, i CSP estricta; el GET permet fonts/imatges locals i POST same-origin per logout.
- No s'ha modificat cap flag ni s'ha autoritzat desplegament; no es toca original/ ni PRE/PROD. Proves: 6 tests Node offline PASS; sintaxi de tots els fitxers PHP modificats comprovada amb PHP WASM; Node --check dels JS modificats. QA amb BD, HTTP autenticat, visual i desplegament: NV.

## Matriu de revisió de 94 controladors

No equival a 94 pantalles operatives: hi ha fragments, àlies, rutes tècniques i fluxos amb gates. No es declara paritat funcional ni visual abans de provar en DEV.

### Ja compartien shell (18; canvi transversal)
- `alumnes-mostrar-alumne.php`
- `alumnes-genera-factura-abans-pagar.php`
- `alumnes-validar-descomptes.php`
- `cursos-fi-cursos-curs-superat-no-superat.php`
- `curs-mostrar-curs.php`
- `cursos-previ-inici-cursos-estat-cursos.php`
- `cursos-previ-inici-cursos-duplicats.php`
- `dades-historic-validacio-descomptes.php`
- `dades-nombre-alumnes.php`
- `cursos-ultimes-tasques-fer-informes-educacio.php`
- `facturacio-analitzador-tpv.php`
- `facturacio-crear-factura-manual.php`
- `facturacio-sif-bloquejar-enllac.php`
- `gestio-devolucions.php`
- `gestionar-accessos.php`
- `facturacio-control-morosos.php`
- `alumnes-validar-descomptes-alternatiu.php`
- `notificacions.php`

### Adaptats al shell amb ACL existent (26)
- `alumnes-genera-entitat.php`
- `comunicat-a-punt-comencar.php`
- `comunicat-ia.php`
- `comunicat-tancament-curs.php`
- `comunicat-presentacio-secretaria.php`
- `comunicat-certificat.php`
- `comunicat-aules-obertes.php`
- `comunicat-servei-atencio.php`
- `cursos-fi-cursos-correu-comunicat-certificat.php`
- `cursos-fi-cursos-canviar-forums-debat-simple.php`
- `cursos-cursos-oberts.php`
- `cursos-inici-cursos-foto-perfil.php`
- `cursos-fi-cursos-curs-superat-no-superat-curs-aula.php`
- `cursos-fi-cursos-pujar-gtaf.php`
- `cursos-fi-cursos-pujar-aules-obertes.php`
- `cursos-afegir-edicions.php`
- `cursos-inici-cursos-comprovar-correus-diferents.php`
- `cursos-inici-cursos-pujar-alumnes.php`
- `cursos-ultimes-tasques-fer-informes-fiss.php`
- `cursos-nous.php`
- `cursos-ultimes-tasques-curs-superat.php`
- `cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php`
- `cursos-ultimes-tasques-bloquejar-cursos.php`
- `cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.php`
- `tutors-confirmacio-tutoritzacio.php`
- `tutors-proposta-tutoritzacio.php`

### Gestió REGAL (1)
- `regals-gestio.php` — GET només; estat de release no canvia.

### Redireccions / controladors sense document propi (3)
- `alumnes-descomptes-historics.php`
- `alumnes-pagaments.php`
- `uc130-enrollment.php`

### Documents autònoms pendents d'adaptació individual (46)
No es modifica la política d'accés, CSP, gates, ni la interfície propietària d'aquests fluxos en aquesta PR. Alguns són rutes de menú condicionades i altres accions contextuals, sensibles o de diagnòstic. Consulta factures UC001 particularment té pin del JS i aprovació de release explícita: no modificar el pin ni activar el cutover per obtenir paritat visual. Cal contracte de cada pantalla per integrar sense sobreescriure el shell o exposar dades. Mantenir les restriccions i validar autenticació, ACL i comportament real en DEV.
- `alumnes-devolucio-sif.php`
- `alumnes-baixa-sif.php`
- `alumnes-pagaments-compartits.php`
- `alumnes-autoritzar-pagador.php`
- `alumnes-compensacio-saldo.php`
- `administrar-descomptes-sensibles.php`
- `alumnes-factura.php`
- `confirmacio-matricula.php`
- `alumnes-recuperacio-pagaments-v1.php`
- `alumnes-usoc-financament.php`
- `enllac-pagament-curs.php`
- `facturacio-sif-pagador-escola.php`
- `facturacio-relacions.php`
- `factura-tractament.php`
- `factures-historiques.php`
- `sif-registre-fiscal.php`
- `sif-verifactu.php`
- `sif-registres-aeat.php`
- `uc090-autoritzar-pagador.php`
- `saldos-crear.php`
- `uc030-revisio-capcal.php`
- `uc075-registre-anullacio.php`
- `uc090-aprovar-descompte.php`
- `uc076-registre-subsanacio.php`
- `sif-acces-auditor.php`
- `uc090-pla-liquidacio-familia.php`
- `uc090-correccio-fiscal.php`
- `uc090-liquidacio-devolucio.php`
- `uc090-contacte-notificacio-familia.php`
- `uc090-rectificatives-familia.php`
- `uc090-autoritzar-preu.php`
- `uc090-liquidacio-devolucio-familia.php`
- `uc090-familia-factures.php`
- `uc090-liquidacio-saldo.php`
- `uc090-liquidacio-saldo-familia.php`
- `uc090-justificant.php`
- `uc090-mandat-pagador-familia.php`
- `uc090-repartiment-pagadors.php`
- `uc116-justificants.php`
- `validar-descomptes-sensibles.php`
- `uc090-recuperar-notificacio.php`
- `uc130-groups.php`
- `uc090-sollicitud-descompte.php`
- `uc090-recuperar-notificacio-familia.php`
- `uc090-repartiment-fiscal.php`
- `uc090-revisio-pagadors-familia.php`
