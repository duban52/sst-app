# SST Gestión

Gestión documental y de procesos del SG-SST (Decreto 1072/2015, Res. 0312/2019, Res. 4272/2021), multiempresa.
Fase 1: autenticación, empresas, usuarios y roles, trabajadores, vehículos, preoperacionales (moto, carro, motocarro) con memoria,
ATS y permiso de trabajo en alturas con firmas, aprobación e impresión a PDF, formatos editables y tablero.

Fase 2: permisos laborales (FT-SST-057) con firmas del jefe y gestión humana, incapacidades e indicador de ausentismo,
entregas de EPP, inspecciones configurables (equipos contra caídas, botiquín y extintor), alertas diarias por correo de
vencimientos (30, 15, 7 y 1 día), verificación en dos pasos opcional por código al correo y modo sin conexión
(los formatos abiertos con señal se llenan sin ella y se envían solos al volver).

Fase 3: sistema de gestión. Autoevaluación de estándares mínimos (Res. 0312: 7, 21 o 60 ítems, puntaje en vivo,
valoración del art. 28 y plan de mejoramiento automático con los ítems que no cumplen), gestión documental (versiones,
aprobación, publicación y confirmación de lectura; nada se borra), plan anual de trabajo, acciones correctivas, matriz de
peligros GTC 45 (NP, NR y aceptabilidad calculados), matriz legal precargada con 19 normas y registro de capacitaciones
con asistencia firmada. Todo formato y listado se exporta a Excel y PDF.

Fase 4: salud y eventos. Reporte de accidentes, incidentes y condiciones inseguras desde el celular (aviso por correo a SST),
FURAT en 2 días hábiles, investigación en 15 días con equipo investigador (Res. 1401), acciones y cierre; evaluaciones médicas
ocupacionales (Res. 1843 de 2025) con restricciones cifradas; brigada y simulacros; COPASST, vigía y comité de convivencia con
actas firmadas y quejas confidenciales que solo ve el comité; contratistas con vencimientos; acciones desde inspecciones.

Fase 5: seguimiento de la gerencia. Los 6 indicadores mínimos de la Res. 0312 (art. 30) se calculan solos con los eventos,
incapacidades y trabajadores registrados, con su tendencia mes a mes (el día 1 queda guardado el mes que cerró:
`php artisan sst:indicadores`); auditoría interna anual con sus hallazgos como acciones; y revisión por la dirección con los
insumos armados por el sistema y el acta que firma el representante legal. Todo se exporta a Excel y PDF.

Cierre del análisis: autorización de tratamiento de datos en el primer ingreso (Ley 1581), responsable del SG-SST con licencia
y curso de 50 horas (con alerta), mantenimiento de vehículos, gestión del cambio, análisis de vulnerabilidad, plan de rescate en
alturas, rendición de cuentas, encuesta sociodemográfica con consolidado en Excel y bitácora consultable y exportable.

PESV (Res. 40595 de 2022): nivel calculado por misionalidad, flota y conductores; evaluación de los 24 pasos con justificación de
lo que no aplica; los 13 indicadores mínimos por trimestre (km desde los preoperacionales); siniestros viales en el reporte de
eventos (desplazamiento, nivel de pérdida, costos); matrices de riesgos viales, metas, plan del PESV, infracciones, pruebas a
conductores y control mensual de la operación; formatos de planificación de desplazamientos e inspección de vías; reporte de
autogestión (literales a-l) con diagnóstico en Excel y PDF. La constante K de la tasa de siniestros es 1.000.000 (`AppSupportPesv::K`).

Stack: Laravel 13, PHP 8.3+, MySQL 8, Tailwind 4 + Alpine (Vite).

## Desarrollo (Laragon)

```bash
composer install && npm install && npm run build
cp .env.example .env && php artisan key:generate   # DB_DATABASE=sst_app, APP_TIMEZONE=America/Bogota
php artisan migrate --seed
php artisan serve
php artisan test
```

El seeder crea INTERYA S.A.S con datos ficticios. Usuarios (contraseña `SEED_PASSWORD`, por defecto `Demo.SST.2026`):
`super@sst.test`, `admin@sst.test`, `supervisor@sst.test`, `gerencia@sst.test`, `gestion@sst.test`, `tecnico@sst.test`, `tecnico2@sst.test`, `conductor@sst.test`.
`super@sst.test` y `admin@sst.test` ingresan con app autenticadora (obligatoria para superadmin y admin SST); en la demo ya está configurada con la clave `SEED_TOTP` (por defecto `JBSWY3DPEHPK3PXP`), que se agrega a Google Authenticator como clave manual. En producción cada administrador la configura en su primer ingreso, después de un código al correo.

Las contraseñas nuevas y las de cada ingreso se comparan con Have I Been Pwned por k-anonimato (solo sale el inicio del hash SHA-1). Si una aparece filtrada, la persona debe cambiarla antes de seguir. Si el servicio no responde, se deja pasar.
Alertas de vencimientos a mano: `php artisan sst:alertas` (en producción las corre el cron del scheduler a las 7:00).
**No ejecutar el seeder en producción.**

## Despliegue en Ubuntu Server 24.04 + Apache

```bash
# 1. Paquetes
sudo apt update && sudo apt install -y apache2 mysql-server unzip git \
  php8.3 php8.3-fpm php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-gd php8.3-intl php8.3-bcmath
sudo a2enmod proxy_fcgi setenvif rewrite headers ssl && sudo a2enconf php8.3-fpm
curl -sS https://getcomposer.org/installer | php && sudo mv composer.phar /usr/local/bin/composer
# Node solo para compilar assets (o compilar en otra máquina y subir public/build)
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash - && sudo apt install -y nodejs

# 2. Base de datos
sudo mysql_secure_installation
sudo mysql -e "CREATE DATABASE sst_app CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE USER 'sst'@'localhost' IDENTIFIED BY 'CLAVE_LARGA_ALEATORIA';
  GRANT ALL ON sst_app.* TO 'sst'@'localhost'; FLUSH PRIVILEGES;"

# 3. Código
sudo mkdir -p /var/www/sst && sudo chown $USER:www-data /var/www/sst
git clone <repo> /var/www/sst && cd /var/www/sst
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env && php artisan key:generate
```

`.env` de producción (mínimo):

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://sst.tudominio.com
APP_LOCALE=es
APP_TIMEZONE=America/Bogota
DB_CONNECTION=mysql
DB_DATABASE=sst_app
DB_USERNAME=sst
DB_PASSWORD=CLAVE_LARGA_ALEATORIA
SESSION_DRIVER=database
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
MAIL_MAILER=smtp
MAIL_HOST=smtp.proveedor.com
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=sst@tudominio.com
MAIL_FROM_NAME="SST Gestión"
```

```bash
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
sudo chown -R www-data:www-data storage bootstrap/cache && sudo chmod -R 775 storage bootstrap/cache
chmod 640 .env
```

Crear el superadministrador (luego él crea las empresas desde la app):

```bash
php artisan tinker --execute="App\Models\User::create(['name'=>'Superadmin','email'=>'tu@correo.com','rol'=>'superadmin','password'=>'CLAVE_FUERTE'])"
```

Virtual host `/etc/apache2/sites-available/sst.conf`:

```apache
<VirtualHost *:80>
    ServerName sst.tudominio.com
    DocumentRoot /var/www/sst/public
    <Directory /var/www/sst/public>
        AllowOverride All
        Require all granted
    </Directory>
    <FilesMatch \.php$>
        SetHandler "proxy:unix:/run/php/php8.3-fpm.sock|fcgi://localhost"
    </FilesMatch>
    ErrorLog ${APACHE_LOG_DIR}/sst-error.log
    CustomLog ${APACHE_LOG_DIR}/sst-access.log combined
</VirtualHost>
```

```bash
sudo a2ensite sst && sudo a2dissite 000-default && sudo systemctl reload apache2
sudo apt install -y certbot python3-certbot-apache && sudo certbot --apache -d sst.tudominio.com   # HTTPS obligatorio (firmas y GPS)
sudo ufw allow OpenSSH && sudo ufw allow 'Apache Full' && sudo ufw enable
echo "* * * * * www-data cd /var/www/sst && php artisan schedule:run >> /dev/null 2>&1" | sudo tee /etc/cron.d/sst
```

Copias de seguridad diarias (base de datos y firmas en `storage/app/private`), guardadas fuera del servidor:

```bash
mysqldump --single-transaction sst_app | gzip > /respaldos/sst-$(date +%F).sql.gz
tar czf /respaldos/firmas-$(date +%F).tgz -C /var/www/sst/storage/app private
```

Actualizar:

```bash
cd /var/www/sst && php artisan down && git pull && composer install --no-dev -o && npm ci && npm run build \
  && php artisan migrate --force && php artisan optimize && php artisan up
```

Puede convivir con GestISP en el mismo servidor (otro VirtualHost, otra base de datos), aunque se recomienda servidor independiente.

Además de la fase 4: programas de vigilancia epidemiológica (casos cifrados que solo ve SST) y registro de las aplicaciones de la
batería de riesgo psicosocial (Res. 2764 de 2022) con resultados consolidados, informe y próxima aplicación calculada (anual si la
forma A o B da riesgo alto o muy alto; cada 2 años si no). Las quejas de convivencia siguen la Res. 3461 de 2025, que derogó la 652 de 2012.
