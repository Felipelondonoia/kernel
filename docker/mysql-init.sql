-- Base de datos separada para las pruebas automatizadas (phpunit.xml usa sige_test).
CREATE DATABASE IF NOT EXISTS sige_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON sige_test.* TO 'sige'@'%';
FLUSH PRIVILEGES;
