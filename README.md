# CliniBox

Aplicación clínica en PHP con arquitectura MVC, preparada para ejecutarse con XAMPP, PHP 8 y MySQL 8 o MariaDB 10.4 o posterior.

## Instalación local

1. Copia el proyecto en `C:\xampp\htdocs\CLINIBOX` e inicia Apache y MySQL en XAMPP.
2. Abre phpMyAdmin en `http://localhost/phpmyadmin` y usa **Importar** para cargar `database/schema.sql`. El archivo crea la base `clinibox`, sus tablas, llaves foráneas e índices. No agrega usuarios, pacientes ni productos ficticios, y no borra tablas ni datos existentes.
3. Si existe una base anterior llamada `clinibox_db`, importa también `database/migrations/20261126_import_legacy_clinibox_db.sql` para conservar sus cuentas, perfiles y citas.
4. En bases existentes, haz un respaldo y ejecuta una sola vez las migraciones que falten, en este orden: `20261113_add_farmacia_role.sql`, `20261126_add_patient_emergency_relationship.sql`, `20261126_add_recipe_diagnosis.sql`, `20261130_enforce_single_active_admin.sql`, `20261203_add_store_operations.sql`, `20261204_add_request_limits.sql`, `20261204_add_audit_and_mfa.sql`, `20261204_add_physical_store_invoices.sql`, `20261204_add_product_cost_margin.sql`, `20261204_add_sales_discount.sql`, `20261204_add_store_admin_role.sql`, `20261204_add_store_questions.sql`, `20261204_add_store_customer_mailbox.sql`, `20261204_separate_physical_store_sales.sql`, `20261209_enforce_single_active_store_admin.sql` y `20261209_add_medico_photo.sql`. Omite las que ya estén aplicadas. Si conservas datos de la base anterior `clinibox_db`, ejecuta después `20261126_import_legacy_clinibox_db.sql` una sola vez.
5. Para agregar el catálogo inicial opcional, aplica `20261209_add_product_images.sql` antes de `20261209_seed_store_catalog.sql`. Si ya cargaste el catálogo, aplica `20261209_fix_catalog_image_urls.sql` para corregir sus fotos.
6. Si tu MySQL usa credenciales distintas a las de XAMPP (`root` sin contraseña), configura `CLINIBOX_DB_HOST`, `CLINIBOX_DB_PORT`, `CLINIBOX_DB_NAME`, `CLINIBOX_DB_USER` y `CLINIBOX_DB_PASSWORD` en el entorno de PHP/Apache, o ajusta los valores predeterminados en `app/config/app.php`.
7. Abre `http://localhost/CLINIBOX/public/`. Apache debe tener habilitado `mod_rewrite` para rutas como `/login` y `/dashboard`; `public/.htaccess` contiene las reglas.
8. En una instalación nueva, crea la primera cuenta administradora desde `/admin/configurar`. Después inicia sesión y da de alta pacientes y médicos desde el panel; no hay registro público.
9. Para cargar cuentas y productos de demostración en un entorno local, ejecuta desde la carpeta del proyecto `C:\xampp\php\php.exe bin/seed-demo.php`. El comando es idempotente, no cambia contraseñas existentes y se niega a ejecutarse en producción.

La aplicación abre una conexión PDO con MySQL de forma diferida al primer acceso a un modelo. La configuración central está en `app/config/app.php` y `app/config/Database.php`; usa consultas preparadas, `utf8mb4`, excepciones PDO y transacciones para las operaciones de inventario. Los límites de autenticación y pedidos se guardan en MySQL para que sean compartidos por varios workers de PHP. El acceso aplica 60 intentos por IP cada 15 minutos; pedidos públicos aplican 3 cada 10 minutos y 8 por hora, con un máximo de 30 unidades por pedido. Detrás de un proxy, configura Apache para validar la IP real desde proxies confiables; no aceptes `X-Forwarded-For` directamente del cliente.

Programa `bin/cleanup-request-limits.php` para ejecutarse una vez por hora desde cron o el Programador de tareas de Windows. El script solo acepta CLI y elimina buckets vencidos de la tabla de límites.

## Despliegue y operación

- En producción configura el `DocumentRoot` de Apache en el directorio `public/`, habilita `mod_rewrite`, `mod_headers` y TLS, y redirige HTTP a HTTPS. `infra/apache/clinibox-vhost.conf.example` limita el acceso al árbol del proyecto y conserva las rutas `/CLINIBOX/public` que usa la interfaz; sustituye dominio, rutas y certificados. El `.htaccess` del proyecto raíz añade una segunda barrera para archivos de configuración, SQL, respaldos y código fuente; no sustituye una raíz web limitada a `public/`.
- Define `CLINIBOX_ENV=production`, `CLINIBOX_DB_HOST`, `CLINIBOX_DB_NAME`, `CLINIBOX_DB_USER` y `CLINIBOX_DB_PASSWORD` desde el entorno del servicio. Producción rechaza el usuario MySQL `root` y contraseñas vacías. Usa un usuario dedicado con privilegios solo sobre `clinibox`.
- Si TLS termina en un proxy inverso y Apache recibe HTTP localmente, define `CLINIBOX_SESSION_SECURE=true` para mantener la cookie de sesión con atributo `Secure`. No habilites esa opción en el XAMPP local sin HTTPS.
- Mantén copias de seguridad cifradas y prueba su restauración en un entorno separado. No guardes volcados ni secretos dentro del directorio publicado.
- La aplicación invalida sesiones tras 30 minutos sin actividad o 8 horas desde el acceso, y vuelve a comprobar en MySQL que la cuenta siga activa y conserve su rol. Para varias instancias, configura un manejador compartido de sesiones PHP (por ejemplo, Redis con TLS y autenticación); el almacenamiento de sesión local por archivos no sincroniza nodos. El token de seguimiento se conserva solo dentro de esa sesión y el navegador guarda folios, no credenciales.
- Para habilitar sesiones Redis instala la extensión `phpredis` y define `CLINIBOX_SESSION_HANDLER=redis` y `CLINIBOX_SESSION_SAVE_PATH` con el endpoint TLS y autenticado de Redis. Si cualquiera de esos valores está incompleto, la aplicación detiene la petición.
- En producción MFA TOTP es obligatorio para superadministradores, administradores de tienda, médicos y farmacia; pacientes usan contraseña. Define `CLINIBOX_MFA_ENCRYPTION_KEY` como base64 de 32 bytes idéntica en todos los nodos y mantenla en un gestor de secretos fuera del repositorio. La app pide enrolamiento, valida códigos RFC 6238, impide reutilizar el mismo periodo TOTP y emite códigos de recuperación de un solo uso. Sin clave válida los roles protegidos no pueden iniciar sesión. En desarrollo se activa con `CLINIBOX_MFA_REQUIRED=true`.
- La API clínica y la gestión de cuentas de pacientes registran actor, rol, acción, recurso, resultado inicial, ID de solicitud e IP, sin copiar texto clínico. Define retención, revisores y exportación periódica de `audit_logs` a un destino separado e inmutable.
- `GET /healthz` comprueba la conexión a MySQL y devuelve solo `ok` o `unavailable`, para un monitor externo. Define alertas para caída del endpoint, PHP, MySQL y disco; la entrega de alertas y responsables se configura en el servicio de monitoreo.
- Programa `php bin/backup-mysql.php` desde cron o el Programador de tareas. Requiere `CLINIBOX_BACKUP_DIR` fuera del proyecto, `CLINIBOX_BACKUP_KEY` (base64 de 32 bytes), `mysqldump` y OpenSSL; genera archivos cifrados y autenticados por bloques, limpia el volcado temporal y muestra SHA-256. Para una restauración de prueba crea una base vacía `clinibox_restore_*`, apunta `CLINIBOX_DB_NAME` a esa base, mantén `CLINIBOX_ENV` fuera de `production` y ejecuta `php bin/restore-mysql-backup.php <respaldo.sql.cbx> <clinibox_restore_nombre>`; el comando exige confirmación textual. Guarda la clave separada de los respaldos, define retención y realiza restauraciones periódicas aisladas. No ejecutes el script de respaldo apuntando a una carpeta dentro del DocumentRoot.
- GitHub Actions ejecuta pruebas de configuración/MFA y lint de PHP en cada push y pull request. Antes de abrir internet, añade escaneo de dependencias y análisis dinámico; los scripts de terceros deben mantenerse versionados y revisarse antes de actualizar.
- `CLINIBOX_BASE_PATH` controla el prefijo público de la app. Usa `/CLINIBOX/public` para la instalación local de XAMPP, o `/` cuando `public/` sea el `DocumentRoot` del dominio. Las vistas MVC y sus solicitudes JavaScript toman esta base automáticamente.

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
- El apartado Agendar cita ofrece espacios de 30 minutos entre las 07:00 y las 18:00, omite el descanso de 15:00 a 16:00 y aplica la misma regla en la API.
- El punto de venta, catálogo e inventario de farmacia, ventas, pedidos y seguimiento en línea también usan MySQL. Los pedidos públicos guardan un hash del token de seguimiento.
- La tienda pública muestra los productos activos del catálogo compartido; si tienen stock cero aparecen como agotados y no se pueden comprar. El punto de venta solo permite cobrar existencias disponibles.
- El catálogo inicial agrega 14 productos de referencia en `database/migrations/20261209_seed_store_catalog.sql`; las fotos son empaques reales enlazados a fichas públicas de Farmacias Guadalajara, y los precios son referencias online que pueden variar por ubicación o promoción. El stock queda en cero hasta confirmar cantidades reales en Inventario. Aplica `20261209_add_product_images.sql` antes de la carga; si ya cargaste el catálogo, aplica `20261209_fix_catalog_image_urls.sql` para corregir las fotos.
- El carrito y la lista de favoritos siguen siendo selecciones temporales del navegador. Los formularios de cuenta y atención clínica guardan sus datos en la base de datos.

## Cuentas

El acceso valida las credenciales contra `usuarios`. Hay dos niveles administrativos: `admin` es el superadministrador con acceso completo, y `admin_tienda` gestiona la operación de tienda. La base limita a una cuenta activa por cada rol administrativo. Solo el superadministrador puede crear cuentas internas de tienda y médicos; los pacientes pueden registrarse desde `/registro` o el superadministrador puede darles de alta. Cada alta crea la cuenta y su perfil en una transacción. El superadministrador puede desactivar/reactivar cuentas desde el panel. Las contraseñas se guardan con `password_hash` de PHP y los registros clínicos conservan sus relaciones al desactivar cuentas.

### Accesos de demostración local

Después de ejecutar `C:\xampp\php\php.exe bin/seed-demo.php` en una base nueva, puedes entrar en `/login` con estas cuentas. En una base existente, el cargador reutiliza las cuentas administrativas activas que ya haya, imprime sus correos y conserva sus contraseñas; para esas dos cuentas usa la contraseña vigente.

| Rol | Correo | Contraseña inicial |
| --- | --- | --- |
| Superadministrador | `superadmin@clinibox.test` | `CliniboxSuper!2026` |
| Administrador de tienda | `tienda@clinibox.test` | `CliniboxTienda!2026` |
| Médico de demostración | `medico@clinibox.test` | `CliniboxMedico!2026` |
| Paciente de demostración | `paciente@clinibox.test` | `CliniboxPaciente!2026` |

El cargador agrega perfiles de médico y paciente, tres productos y movimientos de stock iniciales; no crea ventas ni datos clínicos ficticios. Esas claves solo son para desarrollo local. No expongas esas cuentas a internet ni uses el cargador en una instalación de producción.

### Preparar los dos accesos de equipo en una instalación local

Cada computadora con XAMPP tiene su propia base de datos `clinibox`. GitHub sube el código, pero no sincroniza los usuarios ni la información de MySQL. En una base nueva, después de importar `database/schema.sql`, abre PowerShell en `C:\xampp\htdocs\CLINIBOX` y configura temporalmente los cuatro valores siguientes con los correos y claves del equipo (no los guardes en un archivo del repositorio):

```powershell
$env:CLINIBOX_TEAM_ADMIN_EMAIL = '<correo del administrador general>'
$env:CLINIBOX_TEAM_ADMIN_PASSWORD = '<clave del administrador general>'
$env:CLINIBOX_TEAM_POS_EMAIL = '<correo del punto de venta>'
$env:CLINIBOX_TEAM_POS_PASSWORD = '<clave del punto de venta>'
& 'C:\xampp\php\php.exe' bin/provision-team-accounts.php
Remove-Item Env:CLINIBOX_TEAM_ADMIN_EMAIL, Env:CLINIBOX_TEAM_ADMIN_PASSWORD, Env:CLINIBOX_TEAM_POS_EMAIL, Env:CLINIBOX_TEAM_POS_PASSWORD
```

El comando solo funciona desde consola y en desarrollo. Crea al administrador general y la cuenta de farmacia para el punto de venta con contraseñas protegidas; si encuentra una cuenta con datos distintos, se detiene sin sobrescribirla. En una instalación compartida de producción, crea las cuentas desde el panel/configuración protegida y activa MFA para administración.

Este procedimiento permite entrar a cada copia local, pero **no comparte pacientes, productos, pedidos ni ventas entre computadoras**. Para que todo el equipo vea y modifique los mismos datos, instala CliniBox una sola vez en un servidor accesible para el equipo y configura allí una única base MySQL. El repositorio no contiene credenciales ni destino de hosting para publicar esa instancia.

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
