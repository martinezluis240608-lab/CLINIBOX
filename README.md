# CliniBox

Aplicación clínica en PHP con arquitectura MVC, preparada para ejecutarse con XAMPP, PHP 8 y MySQL 8 o MariaDB 10.4 o posterior.

## Instalación local

1. Copia el proyecto en `C:\xampp\htdocs\CLINIBOX` e inicia Apache y MySQL en XAMPP.
2. Abre phpMyAdmin en `http://localhost/phpmyadmin` y usa **Importar** para cargar `database/schema.sql`. El archivo crea la base `clinibox`, sus tablas, llaves foráneas e índices. No agrega usuarios, pacientes ni productos ficticios, y no borra tablas ni datos existentes.
3. Si existe una base anterior llamada `clinibox_db`, importa también `database/migrations/20261126_import_legacy_clinibox_db.sql` para conservar sus cuentas, perfiles y citas.
4. En bases que ya existían, importa las migraciones en orden: `20261126_add_patient_emergency_relationship.sql`, `20261126_add_recipe_diagnosis.sql`, `20261130_enforce_single_active_admin.sql`, `20261203_add_store_operations.sql` y `20261204_add_request_limits.sql`. La última instala el almacenamiento compartido que usan los límites de solicitudes.
5. Si tu MySQL usa credenciales distintas a las de XAMPP (`root` sin contraseña), configura los valores `CLINIBOX_DB_HOST`, `CLINIBOX_DB_PORT`, `CLINIBOX_DB_NAME`, `CLINIBOX_DB_USER` y `CLINIBOX_DB_PASSWORD` en el entorno de PHP/Apache. También puedes ajustar los valores predeterminados en `app/config/app.php`.
6. Abre `http://localhost/CLINIBOX/public/`. Apache debe tener habilitado `mod_rewrite` para rutas como `/login` y `/dashboard`; `public/.htaccess` contiene las reglas.
7. En una instalación nueva, crea la primera cuenta administradora desde `/admin/configurar`. Después, inicia sesión y da de alta las cuentas de pacientes desde **Pacientes** en el panel. No hay registro público ni creación de administradores adicionales.

La aplicación abre una conexión PDO con MySQL de forma diferida al primer acceso a un modelo. La configuración central está en `app/config/app.php` y `app/config/Database.php`; usa consultas preparadas, `utf8mb4`, excepciones PDO y transacciones para las operaciones de inventario. Los límites de autenticación y pedidos se guardan en MySQL para que sean compartidos por varios workers de PHP. El acceso aplica 60 intentos por IP cada 15 minutos; pedidos públicos aplican 3 cada 10 minutos y 8 por hora, con un máximo de 30 unidades por pedido. Detrás de un proxy, configura Apache para validar la IP real desde proxies confiables; no aceptes `X-Forwarded-For` directamente del cliente.

Programa `bin/cleanup-request-limits.php` para ejecutarse una vez por hora desde cron o el Programador de tareas de Windows. El script solo acepta CLI y elimina buckets vencidos de la tabla de límites.

## Despliegue y operación

- En producción configura el `DocumentRoot` de Apache en el directorio `public/`, habilita `mod_rewrite`, `mod_headers` y TLS, y redirige HTTP a HTTPS. `infra/apache/clinibox-vhost.conf.example` limita el acceso al árbol del proyecto y conserva las rutas `/CLINIBOX/public` que usa la interfaz; sustituye dominio, rutas y certificados. El `.htaccess` del proyecto raíz añade una segunda barrera para archivos de configuración, SQL, respaldos y código fuente; no sustituye una raíz web limitada a `public/`.
- Define `CLINIBOX_ENV=production`, `CLINIBOX_DB_HOST`, `CLINIBOX_DB_NAME`, `CLINIBOX_DB_USER` y `CLINIBOX_DB_PASSWORD` desde el entorno del servicio. Producción rechaza el usuario MySQL `root` y contraseñas vacías. Usa un usuario dedicado con privilegios solo sobre `clinibox`.
- Si TLS termina en un proxy inverso y Apache recibe HTTP localmente, define `CLINIBOX_SESSION_SECURE=true` para mantener la cookie de sesión con atributo `Secure`. No habilites esa opción en el XAMPP local sin HTTPS.
- Mantén copias de seguridad cifradas y prueba su restauración en un entorno separado. No guardes volcados ni secretos dentro del directorio publicado.
- La aplicación invalida sesiones tras 30 minutos sin actividad o 8 horas desde el acceso, y vuelve a comprobar en MySQL que la cuenta siga activa y conserve su rol. Para varias instancias, configura un manejador compartido de sesiones PHP (por ejemplo, Redis con TLS y autenticación); el almacenamiento de sesión local por archivos no sincroniza nodos. El token de seguimiento se conserva solo dentro de esa sesión y el navegador guarda folios, no credenciales.
- Antes de guardar datos clínicos reales, exige MFA para administración y personal mediante el proveedor de identidad o el proxy de acceso, y valida el flujo de recuperación de cuentas. La aplicación aún no incorpora enrolamiento MFA propio.
- Define y prueba una política de respaldo cifrado para MySQL y archivos necesarios, con claves fuera del servidor, retención definida, alertas de fallo y pruebas periódicas de restauración. Configura monitoreo externo de disponibilidad, errores PHP, base de datos y uso de disco; establece responsables y tiempos de respuesta.
- Registra y revisa accesos y cambios a expedientes, recetas y cuentas conforme a la política de privacidad aplicable. Antes de abrir internet, añade análisis de dependencias y escaneo de seguridad al flujo de integración continua; los scripts de terceros deben mantenerse versionados y revisarse antes de actualizar.

## Esquema incluido

`database/schema.sql` contiene las tablas relacionales para:

- Cuentas, perfiles de médicos y pacientes, agenda y consultas.
- Expedientes clínicos, recetas y sus medicamentos, mensajes y bitácora de tomas.
- Catálogo de productos, inventario y movimientos auditables.
- Carritos, pedidos, detalle e historial de entrega, ventas y detalle de venta.
- Clientes y direcciones, favoritos, proveedores, compras y gastos de tienda.

Las relaciones usan claves foráneas con reglas de borrado explícitas. Los registros clínicos, ventas y movimientos conservan referencias para no perder historial; por eso las cuentas y productos con actividad deben desactivarse, no borrarse físicamente.

## Módulos y persistencia actual

- El inicio de sesión, las cuentas, el perfil clínico, citas, consultas, expedientes, recetas y mensajes se consultan y guardan en MySQL.
- El punto de venta, catálogo e inventario de farmacia, ventas, pedidos y seguimiento en línea también usan MySQL. Los pedidos públicos guardan un hash del token de seguimiento.
- La tienda pública solo muestra productos activos con existencias. El catálogo inicia vacío y se llena desde Inventario; no se vuelven a cargar productos de ejemplo.
- El carrito y la lista de favoritos siguen siendo selecciones temporales del navegador. Los formularios de cuenta y atención clínica guardan sus datos en la base de datos.

## Cuentas

El acceso valida las credenciales contra `usuarios`; no existen cuentas de demostración. El administrador crea cuentas de pacientes y su perfil en `pacientes` dentro de una transacción. La base de datos impide que haya dos administradores activos y las contraseñas se guardan con `password_hash` de PHP. Los médicos existentes conservan sus accesos y funciones clínicas.

## Estructura

```text
app/
  config/       Configuración y conexión PDO
  controllers/  Controladores MVC
  core/         Router, helpers y autoload
  models/       Modelos de acceso a datos
  views/        Vistas por módulo y rol
  storage/      Archivos locales auxiliares y datos heredados
database/
  schema.sql    Esquema MySQL/MariaDB inicial
public/
  assets/       CSS y JavaScript
  index.php     Entrada del MVC
routes/
  web.php       Rutas de la aplicación
```
