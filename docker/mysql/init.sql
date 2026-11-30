-- Test database used by the PHPUnit suite.
CREATE DATABASE IF NOT EXISTS advanced_pdf_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON advanced_pdf_test.* TO 'advanced_pdf'@'%';
FLUSH PRIVILEGES;
