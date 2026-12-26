# UC071 / AL-011 · conciliació 26/12/2026

Base revisada: main 718a2c95d108c17d45646797c2721392d2ef0a40, amb #2340 i #2345 integrades; origen candidat #2221 b29cec6f460a101b3219914e5ef3364f9e9070e1. Conciliació de tres vies, no substitució de main pels fitxers antics.

- El modal V9 i el comandament propietari comparteixen IntranetCourseChangeReview, incloent els checkpoints diagnòstics del 503, les condicions comercials, els expedients FAC044 i l'empremta de revisió.
- La confirmació ordinària només s'ofereix amb resposta nova del servidor (enabled, NONE, can_confirm), POST ACL/CSRF i la revisió exacta. No es recupera cap consentiment addicional. El servidor repeteix la validació i el diari conserva la petició.
- El carregador privat accepta la clau ja usada INTRA_COURSE_CHANGE_2007_DEV. No es modifica el seu valor ni s'activa cap flag. Els enllaços des d'una reserva FAC044 són de preparació; no usurpen l'autorització del gestor de devolucions.
- Conservats els controls de Moodle amb relectura, els controls PAY i la distinció de despeses acumulades; una projecció d'UC071 amb àmbit de factura s'admet només si coincideixen el moviment ancorat, el lot exacte, el segell i l'esdeveniment propietari. El camí FAC044 existent es conserva; un solapament de cobertura parcial i UC071 es rebutja.
- S'han mantingut els canvis recents de Consulta alumne, notes GESTIÓ i Baixa/Pagador/Diners. No es modifiquen imports ni dades reals.

## Proves locals

PASS node --check dels dos JS; 579 comprovacions de càlcul V9, despeses successives, curs primer i abast fiscal; 24 casos de lectura/revisió i diagnòstic; suites estàtiques course-change-edition-fence-no-db i course-change-invoice-draft-wiring-no-db.

No s'ha pogut executar la suite DOM real: el binari Chromium d'aquest executor no està instal·lat. No hi ha PHP CLI ni connexió a dades DEV. L'instantània de fitxers no és un checkout complet; les suites generals i el paquet privat d'avisos necessiten les seves dependències originals.

## DRAFT / NO GO per execució completa

- La nova política d'escriptors WEB dedicats necessita un perfil i credencials qualificats per al diari #2007 i els seus passos propietaris. No usar la connexió genèrica per esquivar el control ni estendre el perfil EQUAL_CHANGE més enllà de l'abast autoritzat.
- S'ha de validar la composició privada real de proves independents, emissors fiscals originals, PAY, Moodle i avisos, inclosos multifactura, fraccions, i consum de reserva pròpia de cancel·lació. No confondre una petició confirmada amb un canvi complet.
- Cal validar migracions i permisos en DEV amb l'operadora i la matriu dels tres imports i tres estats de pagament. Cap migració real, desplegament o canvi de configuració en aquest increment. Cap saldo disponible, moneder ni IDPAG sintètic.
