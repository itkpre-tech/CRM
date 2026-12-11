-- Run once in phpMyAdmin as a database administrator.
CREATE DATABASE IF NOT EXISTS `kings_palace_crm`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
-- Create a dedicated local user via phpMyAdmin User accounts, with a strong password.
-- Grant database-specific privileges only; never use root in the CRM .env.
-- Laravel migrations create the tables; this file deliberately contains no business data.
