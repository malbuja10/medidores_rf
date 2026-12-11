-- =====================================================================
-- Migración: consumo_medidor_rf.fecha_hora pasa de TIMESTAMP (sin zona)
-- a TIMESTAMPTZ (con zona horaria).
--
-- Motivo: el gateway guarda las lecturas en UTC. Con TIMESTAMP sin zona
-- el panel las mostraba 5 horas adelantadas. Con TIMESTAMPTZ PostgreSQL
-- sabe que son UTC y el panel las muestra en hora local.
--
-- Las lecturas existentes se interpretan como UTC (así las guardó el
-- gateway). Ejecutar UNA sola vez:
--   sudo -u postgres psql -d medidores_rf -f sql/03_fecha_hora_con_zona.sql
-- =====================================================================

\set ON_ERROR_STOP on

SET ROLE medidores_rf;   -- la vista debe seguir perteneciendo a medidores_rf

BEGIN;

DO $$
BEGIN
    IF (SELECT data_type FROM information_schema.columns
         WHERE table_name = 'consumo_medidor_rf' AND column_name = 'fecha_hora')
       = 'timestamp with time zone' THEN
        RAISE EXCEPTION 'fecha_hora ya es TIMESTAMPTZ: la migración ya se aplicó.';
    END IF;
END
$$;

DROP VIEW IF EXISTS v_ultima_lectura_rf;

ALTER TABLE consumo_medidor_rf
    ALTER COLUMN fecha_hora TYPE TIMESTAMPTZ USING fecha_hora AT TIME ZONE 'UTC';

CREATE VIEW v_ultima_lectura_rf AS
SELECT m.numero,
       m.marca,
       m.latitud,
       m.longitud,
       m.estado,
       u.fecha_hora AS ultima_fecha_hora,
       u.kw_hora    AS ultimo_kw_hora
FROM medidor_rf m
LEFT JOIN LATERAL (
    SELECT c.fecha_hora, c.kw_hora
    FROM consumo_medidor_rf c
    WHERE c.numero = m.numero
    ORDER BY c.fecha_hora DESC
    LIMIT 1
) u ON TRUE;

COMMIT;

RESET ROLE;

\echo 'Migración aplicada. Últimas lecturas (hora local):'
SELECT numero, fecha_hora, kw_hora FROM consumo_medidor_rf ORDER BY fecha_hora DESC LIMIT 5;
