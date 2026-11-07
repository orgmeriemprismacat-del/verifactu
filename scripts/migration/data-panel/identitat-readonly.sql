-- Run in each selected DEV database in phpMyAdmin. No data or schema writes.
SELECT DATABASE() AS database_name, @@server_uuid AS SERVER_UUID,
       VERSION() AS mysql_version;
