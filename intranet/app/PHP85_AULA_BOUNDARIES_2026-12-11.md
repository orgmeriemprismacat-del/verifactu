# INTRANET · PHP 8.5 lot 10 — consulta d'aules d'una edició

PR #2168. DEC-INTRA-PHP85-2026-12-11-01. CUR-005 / CUR-006 (recuperació pendent, #1575). Revisió de les dues classes i SQL associat, sense promocionar les pàgines originals.

- En les dues variants, inicialitzar l'existència de cada costat abans de llegir-lo. La condició antiga impossible comparava dues vegades el mateix costat; en Prova el fallback count < 0 era inabastable. Ara es conserva el missatge de discrepància correcte i només es comparen camps quan existeixen els dos costats.
- Principal: inicialitzar el resultat buit i concatenar els blocs d'aula, en comptes de perdre totes les aules tret de l'última.
- Prova: prioritzar costat nou si existeix, i recuperar les cinc dates del costat antic només quan existeix i és la mateixa aula. Si només hi ha costat antic, mostrar-ne les dades.
- No fabricar ID_AULA: null quan manca costat nou o difereix la lletra d'aula; ometre l'acció d'edició en aquest cas. És una protecció candidata de la vista, no una nova ACL ni una autorització de negoci; mantenir els gates existents. No modificar SQL, dades, Moodle, pagaments ni regles fiscals.
- Les dues consultes ordenen per AULA i l'algorisme existent emparella per posició. Si falta una aula intermèdia o existeixen duplicats, es poden mostrar discrepàncies addicionals o no mostrar un costat separat. No s'ha redissenyat l'emparellament: contrastar dades i cardinalitat de les dues consultes abans de fer-ho. Validar els identificadors i JS d'edició en DEV; el canvi no autoritza escriure una aula sense ID.
- Prova CLI test-php85-aula-boundaries.php: TOKEN_PARSE de les classes i execució del fragment exacte de selecció/avisos amb E_ALL, sense BD, Moodle o HTTP; comprovacions estàtiques d'acumulació HTML i control d'edició. Preparada, **no executada** encara sobre checkout PHP 8.4/8.5. Provar també zero/una/diverses aules, només antiga/nova, discrepància, dates i tutors, i navegador amb SQL real.
- Detectat addicionalment buscarUrlPaginaWeb retorna variable no inicialitzada si no hi ha fila; cal verificar consumidors/contracte abans de modificar. Pendents consultes d'edició, tutors, fallades de fetch i recursos Moodle interns a la intranet.
- NO-GO merge/desplegament; no Actions, FTP ni canvi de PHP del hosting.
