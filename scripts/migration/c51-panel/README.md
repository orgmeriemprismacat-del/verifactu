# Adaptador d’invocació C51 per a panell PHP

Codi auxiliar de #1410. No és un migrador nou ni una còpia de MigrationRunner. La distribució generada s’afegeix al paquet privat complet; els originals i runtime no es desen aquí.

Generació des d’aquesta carpeta, amb Python >=3.11 i Bash per comprovar la sintaxi:

```
python3 build.py /ruta/GUIA-EXECUCIO-C51.md /ruta/pymysql-1.1.2-py3-none-any.whl
```

La guia ha de ser la còpia literal del document GUIA-EXECUCIO-C51-LLIURAMENT-DIRECTE-2026-11-06.md publicat a 05e1aecf3c9904a48d932c19325c0d77241c2215. SHA i dependència fixats a dependency-lock.json. El wheel oficial és un input temporal; no es versiona. El build verifica SHA, extreu dependència, transforma explícitament els 32 blocs revisats en 38 fases, comprova Bash i vincula helpers/steps/vendor amb hashes. Genera les entrades PHP; no canvia el runtime fiscal. No accedeix a BD.

Proves sintètiques: `C51_TEST_PHP=/ruta/php python3 tests/test_adapter.py`. No requereixen mysql ni creds; els importadors de les proves són substituts explícits sense SQL. El test natiu PDO s’acredita separadament al dossier. Per executar les proves, PHP ha de tenir les funcions estàndard de processos i l’extensió hash.

La plantilla de config, engine, helpers, guia i diagnòstics són font. Entrades, scripts de fase, manifest i vendor són productes del build i queden fora de Git. Els rebuts, dumps, credencials i paquets generats també queden fora. La distribució es lliura per l’espai privat ja autoritzat. Mai publiquis el config efectiu.
