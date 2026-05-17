USE gestion_gastos;

-- MariaDB compatibility hardening: keep JSON payloads as LONGTEXT for broad version support.
ALTER TABLE audit_logs
    MODIFY COLUMN meta_json LONGTEXT NULL;
