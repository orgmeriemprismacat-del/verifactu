# WEB · Pàgina de descompte per grup oberta amb URL de curs (02/11/2026)

## Incidència reproduïble en font

- URL informada: `/descompte-curs-grup/acompanyar-infants-adolescents-perdues-dol`.
- Baseline de referència: `main@95a1f0f8066b29f80a3ecd32751baf44c602794e`.
- `pagina_descompte_grup.php` deixava `#contingut` buit i delegava la vista en JavaScript.
- El codi JavaScript de l'entrada directa (amb /sense tipus de grup) cridava
  `/ajax/mostrar_pagina_descompte_grup.php` **sense** el GET `dispositiu`.
- Aquest endpoint només accepta `GET?dispositiu=mobil|ordinador`; qualsevol petició
  sense la clau és rebutjada amb HTTP 405. L'entrada directa també avançava sense
  haver rebut `#grup-form-preview-csrf` per a les previsualitzacions POST.
- No hi ha evidència d'execució del navegador ni de l'HTTP de WEB-DEV en aquesta revisió:
  el diagnòstic anterior deriva de l'anàlisi reproduïble dels fluxos de codi a GitHub.

## Correcció limitada (sense canvis de regla de negoci)

1. La pàgina inicial i qualsevol URL directa comparteixen una **sola** crida
   `GET /ajax/mostrar_pagina_descompte_grup.php?dispositiu=...`.
2. Es valida el token CSRF de sessió **abans** d'obrir el pas 2 de grup.
3. La ruta `/descompte-curs-grup/<slug>/<grup|centre-escolar>` prepara el pas 2
   al servidor abans d'accedir al pas 3.
4. Un codi no resolt, una resposta no vàlida o una petició fallida mostra un avís
   i enllaça amb la pàgina general. El HTML inicial inclou un estat de càrrega.
5. L'asset JavaScript porta una nova versió per invalidar la memòria cau al navegador.

**Fora d'abast:** canviar imports, eligibilitat, factures, sessions de cobrament,
UC091, UC016, SIF, Redsys, SMTP, DDL i flags de pagament. No es relaxen el CSRF,
la verificació d'origen ni la protecció de dades dels POST.

## Proves de font sense dades reals

- `node web/tests/public_group_direct_bootstrap_no_db.cjs`:
  entrada general, URL de curs, URL amb tipus de centre escolar, token abans
  dels POST, un únic AJAX inicial, paràmetre del dispositiu, codi invàlid,
  tipus no admès i error de xarxa, amb doubles de navegador.
- La sintaxi de l'asset i del test, i set escenaris del resolutor inicial,
  s'han comprovat amb un motor JavaScript V8 aïllat durant la revisió.
- **Pendent**: execució Node real sobre checkout net, PHP/browser HTTP i host
  `web-dev.prisma.cat`, amb Network (HTTP de cada endpoint) i sessió/cookies.

## Desplegament i comprovació manual WEB-DEV

Fitxers canvis de codi a traslladar, de manera selectiva:

- `web/public/pagina_descompte_grup.php` → `htdocs/public/pagina_descompte_grup.php`.
- `web/public/js1619773569/mostrarDescompteGrup.min.js` →
  `htdocs/public/js1619773569/mostrarDescompteGrup.min.js`.

Dependències existents imprescindibles, sense nova modificació en aquest canvi:
`public/ajax/mostrar_pagina_descompte_grup.php`,
`public/ajax/obtenirCodiCurs.php`,
`public/ajax/mostrar_formulari_inscripcions_grup.php`,
`app/inc/Uc118GroupFormTransport.php`, `app/DescompteGrup.php`
i altres dependències incloses pels controladors. Revisar la presència efectiva
al hosting abans d'atribuir un nou problema a l'asset.

1. Obrir `/descompte-curs-grup` i el slug informat en una finestra privada.
2. A Network, verificar la cerca `obtenirCodiCurs.php`, seguida del GET
   `mostrar_pagina_descompte_grup.php?dispositiu=ordinador` (o `mobil`)
   i després del POST `mostrar_formulari_inscripcions_grup.php` amb CSRF.
3. Verificar que no apareix HTTP 405, que carrega la capçalera compartida i que
   els formularis, passos, preus i modal continuen com a l'original.
4. Si el codi no es resol, comprovar **només lectura** a la BD WEB de DEV:

```sql
SELECT a.URL, i.CODI_CURS, i.ESTAT
FROM amigable AS a
LEFT JOIN informacio AS i ON i.ID_AMIGABLE = a.ID
WHERE a.URL = '/cursos/acompanyar-infants-adolescents-perdues-dol';
```

La manca d'aquest enllaç (o de dades a `curs`, `params`,
`descomptes_grup`, `preu`) s'ha de resoldre al procés de migració de
dades no fiscals, **no** amb dades inventades o preus predeterminats.

**Estats:** codi i test versionats en PR, comprovació sintàctica i simulació
del bootstrap: sí; Node/HTTP/MySQL/hosting: pendents; desplegament: no efectuat.
