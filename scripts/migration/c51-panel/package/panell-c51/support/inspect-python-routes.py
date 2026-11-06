#!/usr/bin/env python3
"""Fixed SELECT-only route inspection in read-only transactions."""
import json,os
import pymysql
result={}
for channel,schema in [('WEB','web_dev'),('GESTIO','gestio_dev'),('INTRA','intra_dev')]:
    prefix='PRISMA_MIGRATION_'+channel+'_DB_';db=None
    try:
        host=os.environ[prefix+'HOST'];user=os.environ[prefix+'USER'];password=os.environ[prefix+'PASSWORD']
        assert host and user and password
        db=pymysql.connect(host=host,port=int(os.getenv(prefix+'PORT','3306')),user=user,password=password,
            database=schema,autocommit=False,charset='utf8mb4',cursorclass=pymysql.cursors.DictCursor,
            connect_timeout=8,read_timeout=10,write_timeout=10,init_command="SET SESSION time_zone='+00:00'")
        with db.cursor() as cur:
            cur.execute('SET TRANSACTION READ ONLY')
            cur.execute('SELECT DATABASE() AS schema_name,@@server_uuid AS server_uuid,VERSION() AS version,'
                        '@@SESSION.sql_mode AS sql_mode,@@SESSION.foreign_key_checks AS fk_checks,'
                        '@@SESSION.unique_checks AS unique_checks,@@SESSION.time_zone AS time_zone')
            row=cur.fetchone();assert row['schema_name']==schema
            row['required_batch_session_modes_present']={'STRICT_ALL_TABLES','NO_AUTO_VALUE_ON_ZERO'}.issubset(set(row['sql_mode'].split(',')))
            result[channel.lower()]={'status':'OBSERVED',**row,'database_writes':False}
        db.rollback()
    except Exception as exc:
        result[channel.lower()]={'status':'NOT_QUALIFIED','error_type':type(exc).__name__,'database_writes':False}
    finally:
        if db is not None:db.close()
print(json.dumps(result))
