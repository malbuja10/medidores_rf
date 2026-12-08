-- =====================================================================
-- Datos de prueba (OPCIONAL - no ejecutar en producción)
--   psql -h localhost -U medidores_rf -d medidores_rf -f sql/02_datos_prueba.sql
--
-- Crea 30 medidores alrededor de un punto central y lecturas horarias
-- de los últimos 5 días. Algunos medidores dejan de reportar hace
-- 2-3 días para que aparezcan "sin lectura" en el mapa.
-- Ajuste lat0/lon0 a su zona.
-- =====================================================================

DO $$
DECLARE
    lat0   NUMERIC := -0.1807;   -- punto central de ejemplo
    lon0   NUMERIC := -78.4678;
    marcas TEXT[]  := ARRAY['Landis+Gyr', 'Itron', 'Elster', 'Hexing', 'Kamstrup'];
    i      INT;
BEGIN
    FOR i IN 1..30 LOOP
        INSERT INTO medidor_rf (numero, marca, latitud, longitud, estado)
        VALUES (
            'RF' || lpad(i::text, 5, '0'),
            marcas[1 + (i % array_length(marcas, 1))],
            round(lat0 + (random()::numeric - 0.5) * 0.04, 7),
            round(lon0 + (random()::numeric - 0.5) * 0.04, 7),
            CASE WHEN i % 10 = 0 THEN 'inactivo' ELSE 'activo' END
        )
        ON CONFLICT (numero) DO NOTHING;
    END LOOP;
END
$$;

-- Lecturas horarias acumuladas (kWh) de los últimos 5 días.
-- Los medidores 4, 8, 12, ... dejan de reportar hace 2 días.
INSERT INTO consumo_medidor_rf (numero, fecha_hora, kw_hora)
SELECT m.numero,
       h.fecha_hora,
       round((1000 + n * 37 + extract(epoch FROM h.fecha_hora - date_trunc('day', LOCALTIMESTAMP - INTERVAL '5 days')) / 3600 * (0.4 + (n % 7) * 0.1))::numeric, 3)
FROM (
    SELECT numero, substring(numero FROM 3)::int AS n
    FROM medidor_rf
    WHERE numero LIKE 'RF%'
) m
CROSS JOIN LATERAL generate_series(
    date_trunc('hour', LOCALTIMESTAMP - INTERVAL '5 days'),
    CASE WHEN m.n % 4 = 0
         THEN date_trunc('hour', LOCALTIMESTAMP - INTERVAL '2 days')
         ELSE date_trunc('hour', LOCALTIMESTAMP) END,
    INTERVAL '1 hour'
) AS h(fecha_hora)
ON CONFLICT (numero, fecha_hora) DO NOTHING;
