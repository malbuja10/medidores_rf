# Panel de monitoreo de medidores RF

Aplicación web para administrar medidores RF y monitorear sus lecturas de consumo (kWh).

**Software base:** PHP 8.3 · PostgreSQL 17 · Apache 2.4 · Ubuntu 24.04 · Leaflet 1.9.4 (incluido en el repositorio, no depende de un CDN).

## Funcionalidades

| Menú | Descripción |
|---|---|
| **Inicio** | Resumen: total de medidores, activos con y sin lectura en las últimas 24 h, lectura más reciente. |
| **Medidores** | Alta, edición, búsqueda, activar/inactivar y eliminación de medidores (`medidor_rf`: número, marca, latitud, longitud, estado). Un medidor con lecturas no se puede eliminar; se marca como inactivo. |
| **Últimos consumos** | Última lectura (kWh y fecha/hora) de cada medidor, con filtros *con lectura* / *sin lectura* e *incluir inactivos*. Desde cada fila se abre el historial del medidor con filtro por fechas. |
| **Mapa** | Mapa Leaflet con los medidores: **verde** = con lectura en las últimas 24 h, **rojo** = sin lectura. Los inactivos se pueden mostrar en **gris**. Al hacer clic en un medidor se muestra número, marca y última lectura. Búsqueda por número y actualización automática cada 5 minutos. |

> "Lectura del último día" se interpreta como *una lectura en las últimas 24 horas*. Se cambia con `ventana_horas` en `config/config.php`.

## Estructura

```
config/config.example.php    Plantilla de configuración (copiar a config.php)
src/bootstrap.php            Conexión a BD, sesión, CSRF, plantilla y utilidades
public/                      DocumentRoot de Apache (solo esto queda expuesto)
  index.php                  Inicio
  medidores.php              a) Actualización de medidores
  consumos.php               b) Últimos consumos e historial
  mapa.php, api/mapa.php     c) Mapa y datos JSON del mapa
  assets/                    CSS, JS y Leaflet
sql/01_esquema.sql           Usuario, base de datos, tablas, índices y vista
sql/02_datos_prueba.sql      Datos de prueba (opcional)
sql/03_fecha_hora_con_zona.sql  Migración: fecha_hora a TIMESTAMPTZ (instalaciones anteriores)
deploy/apache/               VirtualHost de Apache
```

## Base de datos

```sql
medidor_rf         (numero PK, marca, latitud, longitud, estado 'activo'|'inactivo')
consumo_medidor_rf (numero FK → medidor_rf, fecha_hora TIMESTAMPTZ, kw_hora)  PK (numero, fecha_hora)
v_ultima_lectura_rf  -- vista: cada medidor con su última lectura
```

`fecha_hora` es `TIMESTAMPTZ` (con zona horaria): el gateway guarda las lecturas en UTC y el panel las muestra en la hora local configurada (`America/Guayaquil`). En una base creada antes de este cambio, aplicar una sola vez:

```bash
sudo -u postgres psql -d medidores_rf -f sql/03_fecha_hora_con_zona.sql
```

Si las tablas ya existen en el servidor, `01_esquema.sql` no las modifica (usa `IF NOT EXISTS`); solo crea la vista y lo que falte. La vista necesita las columnas indicadas arriba.

## Instalación en el servidor

```bash
# 1. Código
sudo git clone https://github.com/malbuja10/medidores_rf.git /var/www/medidores_rf

# 2. Base de datos: edite antes la clave en sql/01_esquema.sql (CAMBIAR_ESTA_CLAVE)
#    y la zona horaria (America/Guayaquil) si corresponde
sudo -u postgres psql -f /var/www/medidores_rf/sql/01_esquema.sql

# 3. Configuración
cd /var/www/medidores_rf
sudo cp config/config.example.php config/config.php
sudo nano config/config.php          # clave de BD, zona horaria, centro del mapa
sudo chown root:www-data config/config.php && sudo chmod 640 config/config.php

# 4. Extensión PostgreSQL de PHP (si no está instalada)
sudo apt install php8.3-pgsql

# 5. Apache
sudo a2enmod headers
sudo apt install apache2-utils     # si no existe el comando htpasswd
sudo htpasswd -c /etc/apache2/.htpasswd_medidores_rf admin   # -c solo la primera vez
sudo cp deploy/apache/medidores-rf.minkafab.com.conf /etc/apache2/sites-available/
sudo a2ensite medidores-rf.minkafab.com
sudo apachectl configtest && sudo systemctl reload apache2
```

Revise en `/etc/apache2/sites-available/` cómo está configurado `ordenes.minkafab.com`: si usa PHP-FPM, descomente el bloque `FilesMatch` del vhost.

### Dominio, DNS y HTTPS

El sitio se publica en **`medidores-rf.minkafab.com`** (con guion). No se usa `medidores_rf` porque los nombres de host con guion bajo no son válidos y Let's Encrypt no emite certificados para ellos. El guion bajo solo se mantiene en nombres internos (carpeta `/var/www/medidores_rf`, base de datos, usuario, archivo de claves y logs), donde no causa problemas.

1. Crear en el DNS de `minkafab.com` el registro `medidores-rf` apuntando al mismo servidor que `ordenes`.
2. Activar HTTPS:

```bash
sudo certbot --apache -d medidores-rf.minkafab.com
```

### Solución de problemas

Si la página muestra *"Ocurrió un error interno"*, revise el log:

```bash
sudo tail -n 30 /var/log/apache2/medidores_rf_error.log
```

- `password authentication failed for user "medidores_rf"`: la clave de PostgreSQL no coincide con la de `config/config.php`. Asígnela con `sudo -u postgres psql -c "\password medidores_rf"` y ponga la misma en `config/config.php`.
- `could not find driver`: instale `php8.3-pgsql` y reinicie Apache (y PHP-FPM si se usa).

### Datos de prueba (opcional, solo en desarrollo)

```bash
psql -h localhost -U medidores_rf -d medidores_rf -f sql/02_datos_prueba.sql
```

## Desarrollo local

```bash
cp config/config.example.php config/config.php   # ajustar clave, 'debug' => true
php -S 127.0.0.1:8080 -t public
```

## Seguridad

- Solo `public/` es accesible por web; la configuración y el código quedan fuera.
- Acceso protegido con usuario y clave de Apache (Basic Auth); use HTTPS.
- Consultas con parámetros preparados (PDO), salida escapada y token CSRF en todos los formularios.
