-- =====================================================================
-- Panel de monitoreo de medidores RF - Esquema de base de datos
-- PostgreSQL 17
--
-- Uso (como superusuario, una sola vez):
--   sudo -u postgres psql -f sql/01_esquema.sql
--
-- Si la base de datos o las tablas ya existen, el script no las borra:
-- solo crea lo que falte.
-- =====================================================================

-- ---------------------------------------------------------------------
-- 1) Usuario y base de datos (ejecutar como postgres).
--    Cambie la contraseña antes de ejecutar.
-- ---------------------------------------------------------------------
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'medidores_rf') THEN
        CREATE ROLE medidores_rf LOGIN PASSWORD 'CAMBIAR_ESTA_CLAVE';
    END IF;
END
$$;

SELECT 'CREATE DATABASE medidores_rf OWNER medidores_rf ENCODING ''UTF8'''
WHERE NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = 'medidores_rf')
\gexec

-- Zona horaria en que se muestran las fechas (fecha_hora es TIMESTAMPTZ).
-- Ajústela a la zona de las lecturas; debe coincidir con config.php.
ALTER DATABASE medidores_rf SET timezone TO 'America/Guayaquil';

\connect medidores_rf

SET ROLE medidores_rf;

-- ---------------------------------------------------------------------
-- 2) Tabla de medidores
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS medidor_rf (
    numero    VARCHAR(30)    PRIMARY KEY,
    marca     VARCHAR(60)    NOT NULL,
    latitud   NUMERIC(10, 7) CHECK (latitud  BETWEEN  -90 AND  90),
    longitud  NUMERIC(10, 7) CHECK (longitud BETWEEN -180 AND 180),
    estado    VARCHAR(8)     NOT NULL DEFAULT 'activo'
              CHECK (estado IN ('activo', 'inactivo'))
);

-- ---------------------------------------------------------------------
-- 3) Tabla de consumos (lecturas)
--    La clave primaria (numero, fecha_hora) también sirve como índice
--    para obtener rápidamente la última lectura de cada medidor.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS consumo_medidor_rf (
    numero      VARCHAR(30)    NOT NULL
                REFERENCES medidor_rf (numero) ON UPDATE CASCADE ON DELETE RESTRICT,
    fecha_hora  TIMESTAMPTZ    NOT NULL,   -- con zona horaria: el gateway envía UTC
    kw_hora     NUMERIC(14, 3) NOT NULL,
    PRIMARY KEY (numero, fecha_hora)
);

CREATE INDEX IF NOT EXISTS ix_consumo_fecha_hora
    ON consumo_medidor_rf (fecha_hora DESC);

-- ---------------------------------------------------------------------
-- 4) Vista: última lectura de cada medidor
-- ---------------------------------------------------------------------
CREATE OR REPLACE VIEW v_ultima_lectura_rf AS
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

RESET ROLE;
