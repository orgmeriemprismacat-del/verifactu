# FAC-044 · Paritat amb Gestio-devolucions-v5.3(5).html — 30/12/2026

Acord de Meriem: corregir diferències de la revisió amb l'HTML, integrar a main en mode transitori, cap flag ni simulació operativa. Es mantenen DEC-INTRA-FAC044-PARITAT-V53-2026-12-28, DEC-FAC044-MODALS-OPERATIUS-2026-12-28-07 i DEC-FAC044-TRANSPORT-PDF-2026-12-29-01; no hi ha nova decisió fiscal.

- Retorn ordinari i especialista: formulari i revisió separats, import, mètode quan s'introdueix, beneficiari acreditat, data, referència, fitxer, romanent i observació; Modificar invalida aprovació i conserva els inputs. Cap instrucció al banc/TPV.
- Observació opcional, màxim 300 caràcters, vinculada a l'aprovació i a l'esdeveniment de l'expedient de l'operador; UC028 en conserva la raó interna i la recuperació la rellegeix. No s'interpreta com una raó fiscal ni una altra operació monetària.
- Consulta de factures de comptes independents: prova d'origen immutable versionada USOC / UC004 multilinea / UC004 independent, ACL de l'expedient i consulta UC007/UC080 existent; no es crea una matrícula fictícia. Si el canal o els pins no estan disponibles, es manté el bloqueig. Es mostren la capçalera i els PDFs autoritzats, no les línies d'altres titulars.
- Historial: previsualització privada PDF/JPG/PNG i descàrrega íntegra amb digest; retorns especialistes només si el propietari natiu acredita la conciliació i existeix permís de registre. Tancament i etiquetes de resolució distingits; permisos de sessió i rol efectiu.
- Fitxer de prova offline del modal: adaptat al shell actual; no s'ha executat el fixture de navegador com a acceptació.

## Evidència
PHP WASM 8.5: lint de 15 fitxers PHP; 54 assertions del contracte documental; contracte de transferència de justificants PASS. Node: 14 suites no-DOM de FAC044 i `node --check` PASS. Les proves de contracte són locals, sense peticions DEV i sense efectes fiscals, bancaris o WEB. No equivalen a acceptació física ni s'ha simulat cap devolució a DEV. El navegador, MySQL i els expedients reals de DEV no s'han verificat amb el codi nou; cal desplegament coordinat INTRA i PAY en binari i prova sobre expedients i justificants reals existents. No es canvien flags, secrets, pins, DDL, crons ni migracions.

Estat FAC-044 / FAC-005: candidat de codi; QA física i evidència runtime pendents. No afirmar tancament funcional fins al retest.
