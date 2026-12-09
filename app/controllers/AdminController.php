<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Core\AuditLogger;
use App\Config\Database;
use App\Models\Product;
use App\Models\StoreOperations;
use App\Models\User;
use DomainException;
use PDOException;
use Throwable;

class AdminController extends Controller
{
    public function index(): void
    {
        $this->requireRole(['admin_tienda']);
        $this->adminView('index', 'Panel de control', 'Resumen', 'summary');
    }

    public function summary(): void
    {
        $this->requireRole(['admin_tienda']);
        $products = new Product();

        $this->respondJson([
            'stats' => $products->summary(),
            'lowStock' => $products->lowStock(),
            'csrfToken' => $this->csrfToken(),
            'adminName' => \auth_user()['name'] ?? 'Administrador',
            'success' => \flash('success'),
            'error' => \flash('error'),
        ]);
    }

    public function products(): void
    {
        $this->requireRole(['admin_tienda']);
        $this->adminView('productos', 'Productos', 'Productos', 'products');
    }

    public function productsData(): void
    {
        $this->requireRole(['admin_tienda']);
        $products = new Product();
        $search = isset($_GET['buscar']) && is_string($_GET['buscar']) ? trim($_GET['buscar']) : '';
        $editingId = filter_var($_GET['editar'] ?? null, FILTER_VALIDATE_INT);

        $this->respondJson([
            'products' => $products->allWithStock($search),
            'categories' => $products->categories(),
            'editing' => $editingId !== false && $editingId > 0 ? $products->find($editingId) : null,
            'csrfToken' => $this->csrfToken(),
            'adminName' => \auth_user()['name'] ?? 'Administrador',
            'success' => \flash('success'),
            'error' => \flash('error'),
        ]);
    }

    public function saveProduct(): void
    {
        $this->requireRole(['admin_tienda']);
        $this->verifyCsrfToken();

        $id = filter_var($_POST['id'] ?? '0', FILTER_VALIDATE_INT);
        $name = $this->postString('nombre');
        $sku = $this->postString('sku');
        $barcode = $this->postString('codigo_barras');
        $category = $this->postString('categoria');
        $description = $this->postString('descripcion');
        $imageUrl = $this->postString('imagen_url');
        $price = filter_var($_POST['precio'] ?? null, FILTER_VALIDATE_FLOAT);
        $costRaw = trim((string) ($_POST['costo'] ?? ''));
        $marginRaw = trim((string) ($_POST['margen_porcentaje'] ?? ''));
        $cost = $costRaw === '' ? null : filter_var($costRaw, FILTER_VALIDATE_FLOAT);
        $margin = $marginRaw === '' ? null : filter_var($marginRaw, FILTER_VALIDATE_FLOAT);
        $stock = filter_var($_POST['stock'] ?? null, FILTER_VALIDATE_INT);
        $minimumStock = filter_var($_POST['stock_minimo'] ?? null, FILTER_VALIDATE_INT);
        $isActive = isset($_POST['activo']) ? 1 : 0;
        $model = new Product();
        $validCategory = in_array($category, $model->categories(), true);
        if ($cost !== null && $cost !== false && $margin !== null && $margin !== false) {
            $price = round((float) $cost * (1 + (float) $margin / 100), 2);
        }

        if (
            $id === false || $id < 0 || $name === '' || strlen($name) > 160 ||
            ($sku !== '' && !preg_match('/^[A-Za-z0-9-]{2,60}$/D', $sku)) ||
            ($barcode !== '' && !preg_match('/^[A-Za-z0-9-]{6,32}$/D', $barcode)) ||
            !$validCategory || strlen($category) > 120 || strlen($imageUrl) > 500 ||
            ($imageUrl !== '' && !preg_match('~^(https://[^\s]+|/CLINIBOX/public/assets/images/products/[A-Za-z0-9._-]+)$~', $imageUrl)) ||
            $price === false || $price < 0 ||
            ($costRaw !== '' && ($cost === false || $cost < 0)) ||
            ($marginRaw !== '' && ($margin === false || $margin < 0 || $margin > 10000)) ||
            (($costRaw === '') !== ($marginRaw === '')) ||
            $stock === false || $stock < 0 || $minimumStock === false || $minimumStock < 0
        ) {
            \set_flash('error', 'Revisa el nombre, categoría, costo, margen, precio, existencias y códigos del producto.');
            $this->redirect('/admin/productos');
        }

        $product = [
            'id' => $id,
            'sku' => $sku !== '' ? $sku : null,
            'codigo_barras' => $barcode !== '' ? $barcode : null,
            'nombre' => $name,
            'categoria' => $category,
            'descripcion' => $description,
            'imagen_url' => $imageUrl !== '' ? $imageUrl : null,
            'costo' => $cost,
            'margen_porcentaje' => $margin,
            'precio' => $price,
            'stock_minimo' => $minimumStock,
            'activo' => $isActive,
        ];
        try {
            if ($id > 0) {
                $existingProduct = $model->find($id);
                if (!$existingProduct) {
                    \set_flash('error', 'El producto que intentas editar ya no existe.');
                    $this->redirect('/admin/productos');
                }

                // Empty optional codes mean "keep the existing code" while editing.
                $product['sku'] = $product['sku'] ?? $existingProduct['sku'];
                $product['codigo_barras'] = $product['codigo_barras'] ?? $existingProduct['codigo_barras'];

                $model->save($product, $stock, (int) \auth_user()['id']);
            } else {
                $model->createWithStock($product, $stock, (int) \auth_user()['id']);
            }
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                \set_flash('error', 'El SKU o código de barras ya está asignado a otro producto.');
                $this->redirect('/admin/productos');
            }

            throw $exception;
        }

        \set_flash('success', $id > 0 ? 'Producto actualizado.' : 'Producto creado.');
        $this->redirect('/admin/productos');
    }

    public function inventory(): void
    {
        $this->requireRole(['admin_tienda']);
        $this->adminView('inventario', 'Inventario', 'Inventario', 'inventory');
    }

    public function patients(): void
    {
        $this->requireRole(['admin']);
        AuditLogger::record((int) \auth_user()['id'], 'admin', 'read', 'patient_accounts');

        $patients = (new User())->patients();
        $success = \flash('success') ?? '';
        $error = \flash('error') ?? '';
        $rows = '';
        foreach ($patients as $patient) {
            $rows .= $this->renderHtml('administador_tienda/paciente-fila', [
                'name' => $patient['nombre'],
                'id' => (int) $patient['patient_id'],
                'email' => $patient['email'],
                'phone' => $patient['telefono'] ?: 'Sin teléfono',
                'createdAt' => date('d/m/Y', strtotime($patient['created_at'])),
                'userId' => (int) $patient['user_id'],
                'state' => $patient['estado'],
                'stateClass' => $patient['estado'] === 'activo' ? 'badge-success' : 'badge-neutral',
                'stateLabel' => $patient['estado'] === 'activo' ? 'Activo' : 'Inactivo',
                'action' => $patient['estado'] === 'activo' ? 'Desactivar' : 'Reactivar',
                'nextState' => $patient['estado'] === 'activo' ? 'inactivo' : 'activo',
                'csrfToken' => $this->csrfToken(),
            ]);
        }

        $this->adminView('pacientes', 'Pacientes', 'Pacientes', 'patients', [
            'csrfToken' => $this->csrfToken(),
            'patientCount' => count($patients),
            'success' => $success,
            'successVisibility' => $success === '' ? 'hidden' : '',
            'error' => $error,
            'errorVisibility' => $error === '' ? 'hidden' : '',
        ], [
            'patientRows' => $rows !== '' ? $rows : $this->renderHtml('administador_tienda/pacientes-vacio'),
        ]);
    }

    public function setPatientStatus(): void
    {
        $this->requireRole(['admin']);
        $this->verifyCsrfToken();
        $id = filter_var($_POST['usuario_id'] ?? null, FILTER_VALIDATE_INT);
        $status = $this->postString('estado');
        if ($id === false || $id < 1 || !in_array($status, ['activo', 'inactivo'], true) ||
            !(new User())->setAccountStatus($id, 'paciente', $status)) {
            \set_flash('error', 'No se pudo actualizar el estado de esa cuenta de paciente.');
        } else {
            \set_flash('success', $status === 'activo' ? 'Cuenta de paciente reactivada.' : 'Cuenta de paciente desactivada.');
        }
        $this->redirect('/admin/pacientes');
    }

    public function doctorsData(): void
    {
        $this->requireRole(['admin']);
        $this->respondJson([
            'doctors' => (new User())->doctors(),
            'csrfToken' => $this->csrfToken(),
            'adminName' => \auth_user()['name'] ?? 'Superadministrador',
            'success' => \flash('success'),
            'error' => \flash('error'),
        ]);
    }

    public function setDoctorStatus(): void
    {
        $this->requireRole(['admin']);
        $this->verifyCsrfToken();
        $id = filter_var($_POST['usuario_id'] ?? null, FILTER_VALIDATE_INT);
        $status = $this->postString('estado');
        if ($id === false || $id < 1 || !in_array($status, ['activo', 'inactivo'], true) ||
            !(new User())->setAccountStatus($id, 'medico', $status)) {
            \set_flash('error', 'No se pudo actualizar el estado de esa cuenta médica.');
        } else {
            \set_flash('success', $status === 'activo' ? 'Cuenta médica reactivada.' : 'Cuenta médica desactivada.');
        }
        $this->redirect('/admin/medicos');
    }

    public function createPatient(): void
    {
        $this->requireRole(['admin']);
        $this->verifyCsrfToken();
        AuditLogger::record((int) \auth_user()['id'], 'admin', 'create', 'patient_account');

        $name = trim(strip_tags($this->postString('nombre')));
        $email = strtolower($this->postString('email'));
        $password = $_POST['password'] ?? '';
        $confirmation = $_POST['confirmar_password'] ?? '';

        if (
            $name === '' || mb_strlen($name, 'UTF-8') > 120 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 160 ||
            !is_string($password) || strlen($password) < 12 || strlen($password) > 200 ||
            !is_string($confirmation) || $password !== $confirmation
        ) {
            \set_flash('error', 'Revisa los datos. La contraseña debe tener al menos 12 caracteres y coincidir con su confirmación.');
            $this->redirect('/admin/pacientes');
        }

        try {
            (new User())->createPatientAccount($name, $email, $password);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                \set_flash('error', 'Ya existe una cuenta registrada con ese correo.');
                $this->redirect('/admin/pacientes');
            }

            error_log('CliniBox admin patient creation DB: ' . $exception->getMessage());
            \set_flash('error', 'No se pudo guardar el paciente. Revisa la conexión a la base de datos e inténtalo de nuevo.');
            $this->redirect('/admin/pacientes');
        }

        \set_flash('success', 'La cuenta del paciente y su perfil se guardaron en la base de datos.');
        $this->redirect('/admin/pacientes');
    }

    public function doctors(): void
    {
        $this->requireRole(['admin']);

        $doctors = Database::connection()->query(
            "SELECT m.id, u.nombre AS nombre, u.email, u.estado, m.especialidad,
                    m.telefono, m.consultorio, m.created_at
             FROM medicos m JOIN usuarios u ON u.id=m.usuario_id
             ORDER BY u.nombre"
        )->fetchAll();
        $rows = '';
        foreach ($doctors as $doctor) {
            $rows .= $this->renderHtml('administador_tienda/medico-fila', [
                'name' => $doctor['nombre'],
                'id' => (int) $doctor['id'],
                'email' => $doctor['email'],
                'specialty' => $doctor['especialidad'],
                'phone' => $doctor['telefono'] ?: 'Sin teléfono',
                'office' => $doctor['consultorio'] ?: 'Sin consultorio',
                'status' => $doctor['estado'] === 'activo' ? 'Activo' : 'Inactivo',
                'createdAt' => date('d/m/Y', strtotime($doctor['created_at'])),
            ]);
        }

        $success = \flash('success') ?? '';
        $error = \flash('error') ?? '';
        $this->adminView('medicos', 'Médicos', 'Médicos', 'doctors', [
            'csrfToken' => $this->csrfToken(),
            'doctorCount' => count($doctors),
            'success' => $success,
            'successVisibility' => $success === '' ? 'hidden' : '',
            'error' => $error,
            'errorVisibility' => $error === '' ? 'hidden' : '',
        ], [
            'doctorRows' => $rows !== '' ? $rows : $this->renderHtml('administador_tienda/medicos-vacio'),
        ]);
    }

    public function createDoctor(): void
    {
        $this->requireRole(['admin']);
        $this->verifyCsrfToken();

        $name = trim(strip_tags($this->postString('nombre')));
        $email = strtolower($this->postString('email'));
        $password = $_POST['password'] ?? '';
        $confirmation = $_POST['confirmar_password'] ?? '';
        $license = trim(strip_tags($this->postString('cedula_profesional')));
        $specialty = trim(strip_tags($this->postString('especialidad')));
        $phone = trim(strip_tags($this->postString('telefono')));
        $office = trim(strip_tags($this->postString('consultorio')));
        $bio = trim(strip_tags($this->postString('biografia')));

        if (
            $name === '' || mb_strlen($name, 'UTF-8') > 120 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 160 ||
            !is_string($password) || strlen($password) < 12 || strlen($password) > 200 ||
            !is_string($confirmation) || $password !== $confirmation ||
            $license === '' || strlen($license) > 40 ||
            $specialty === '' || mb_strlen($specialty, 'UTF-8') > 120 ||
            strlen($phone) > 30 || strlen($office) > 120 || mb_strlen($bio, 'UTF-8') > 2000
        ) {
            \set_flash('error', 'Revisa los datos. Completa nombre, correo, cédula y especialidad; la contraseña debe tener 12 caracteres o más y coincidir con su confirmación.');
            $this->redirect('/admin/medicos');
        }

        $photo = null;
        try {
            $photo = $this->storeDoctorPhoto();
            (new User())->createDoctorAccount(
                $name,
                $email,
                $password,
                $license,
                $specialty,
                $phone,
                $photo['url'] ?? null,
                $office,
                $bio
            );
        } catch (DomainException $exception) {
            if ($photo !== null && is_file($photo['absolute'])) {
                @unlink($photo['absolute']);
            }
            \set_flash('error', $exception->getMessage());
            $this->redirect('/admin/medicos');
        } catch (PDOException $exception) {
            if ($photo !== null && is_file($photo['absolute'])) {
                @unlink($photo['absolute']);
            }
            if ($exception->getCode() === '23000') {
                \set_flash('error', 'Ese correo o cédula profesional ya está registrado.');
                $this->redirect('/admin/medicos');
            }
            error_log('CliniBox admin doctor creation DB: ' . $exception->getMessage());
            \set_flash('error', 'No se pudo guardar el médico. Revisa la conexión a la base de datos e inténtalo de nuevo.');
            $this->redirect('/admin/medicos');
        } catch (Throwable $exception) {
            if ($photo !== null && is_file($photo['absolute'])) {
                @unlink($photo['absolute']);
            }
            throw $exception;
        }

        \set_flash('success', 'La cuenta y el perfil del médico se guardaron. Ya aparece en la presentación y al agendar citas.');
        $this->redirect('/admin/medicos');
    }

    /** Guarda fotos de perfil como imágenes verificadas y asigna un nombre aleatorio. */
    private function storeDoctorPhoto(): ?array
    {
        $file = $_FILES['foto'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
            throw new DomainException('No se pudo recibir la fotografía. Intenta seleccionarla de nuevo.');
        }
        if ((int) ($file['size'] ?? 0) > 4 * 1024 * 1024) {
            throw new DomainException('La fotografía debe pesar máximo 4 MB.');
        }

        $temporaryPath = (string) $file['tmp_name'];
        $imageInfo = @getimagesize($temporaryPath);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (
            $imageInfo === false || !isset($extensions[$mime]) ||
            (int) $imageInfo[0] < 1 || (int) $imageInfo[1] < 1 ||
            (int) $imageInfo[0] > 8000 || (int) $imageInfo[1] > 8000
        ) {
            throw new DomainException('El archivo debe ser una imagen JPG, PNG o WEBP válida.');
        }

        $directory = ROOT_PATH . '/public/uploads/medicos';
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new DomainException('No se pudo preparar la carpeta para las fotografías.');
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
        $absolutePath = $directory . '/' . $filename;
        if (!move_uploaded_file($temporaryPath, $absolutePath)) {
            throw new DomainException('No se pudo guardar la fotografía. Revisa los permisos de la carpeta public/uploads.');
        }

        return ['absolute' => $absolutePath, 'url' => \url('uploads/medicos/' . $filename)];
    }

    public function inventoryData(): void
    {
        $this->requireRole(['admin_tienda']);
        $products = new Product();
        $allProducts = $products->allWithStock();
        $totalUnits = array_sum(array_map(static function (array $product): int {
            return (int) $product['stock'];
        }, $allProducts));
        $lowStockCount = count(array_filter($allProducts, static function (array $product): bool {
            return (int) $product['activo'] === 1 && (int) $product['stock'] <= (int) $product['stock_minimo'];
        }));

        $this->respondJson([
            'products' => $allProducts,
            'movements' => $products->movements(),
            'stats' => [
                'stock_units' => $totalUnits,
                'product_count' => count($allProducts),
                'low_stock_count' => $lowStockCount,
            ],
            'csrfToken' => $this->csrfToken(),
            'adminName' => \auth_user()['name'] ?? 'Administrador',
            'success' => \flash('success'),
            'error' => \flash('error'),
        ]);
    }

    public function adjustStock(): void
    {
        $this->requireRole(['admin_tienda']);
        $this->verifyCsrfToken();

        $productId = filter_var($_POST['producto_id'] ?? null, FILTER_VALIDATE_INT);
        $quantity = filter_var($_POST['cantidad'] ?? null, FILTER_VALIDATE_INT);
        $type = $this->postString('tipo');
        $reason = $this->postString('motivo');

        if (
            $productId === false || $productId < 1 || $quantity === false || $quantity < 0 ||
            !in_array($type, ['entrada', 'salida', 'ajuste'], true) ||
            ($type !== 'ajuste' && $quantity === 0) || $reason === '' || strlen($reason) > 255
        ) {
            \set_flash('error', 'Indica un movimiento válido, una cantidad y su motivo.');
            $this->redirect('/admin/inventario');
        }

        try {
            (new Product())->adjustStock($productId, $quantity, $type, $reason, (int) \auth_user()['id']);
        } catch (DomainException $exception) {
            \set_flash('error', $exception->getMessage());
            $this->redirect('/admin/inventario');
        }

        \set_flash('success', 'Inventario actualizado y movimiento registrado.');
        $this->redirect('/admin/inventario');
    }

    public function administrators(): void
    {
        $this->requireRole(['admin']);
        $administrators = (new User())->storeAdministrators();
        $hasActiveStoreAdministrator = count(array_filter(
            $administrators,
            static fn(array $administrator): bool => $administrator['estado'] === 'activo'
        )) > 0;
        $storeAdminForm = $hasActiveStoreAdministrator
            ? $this->renderHtml('administador_tienda/admin-store-current')
            : $this->renderHtml('administador_tienda/admin-store-form', [
                'csrfToken' => $this->csrfToken(),
            ]);
        $this->adminView('administradores', 'Administradores de tienda', 'Administradores de tienda', 'administrators', [], [
            'storeAdminForm' => $storeAdminForm,
        ]);
    }

    public function administratorsData(): void
    {
        $this->requireRole(['admin']);

        $this->respondJson([
            'administrators' => (new User())->storeAdministrators(),
            'csrfToken' => $this->csrfToken(),
            'adminName' => \auth_user()['name'] ?? 'Administrador',
            'success' => \flash('success'),
            'error' => \flash('error'),
        ]);
    }

    public function createStoreAdministrator(): void
    {
        $this->requireRole(['admin']);
        $this->verifyCsrfToken();
        $name = trim(strip_tags($this->postString('nombre')));
        $email = strtolower($this->postString('email'));
        $password = $_POST['password'] ?? '';
        $confirmation = $_POST['confirmar_password'] ?? '';

        if ($name === '' || mb_strlen($name, 'UTF-8') > 120 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 160 ||
            !is_string($password) || strlen($password) < 12 || strlen($password) > 200 ||
            !is_string($confirmation) || $password !== $confirmation) {
            \set_flash('error', 'Completa los datos y usa una contraseña de 12 caracteres o más que coincida con su confirmación.');
            $this->redirect('/admin/administradores');
        }

        try {
            (new User())->createStoreAdministrator($name, $email, $password);
            \set_flash('success', 'Cuenta de tienda creada.');
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                $databaseMessage = (string) ($exception->errorInfo[2] ?? '');
                \set_flash(
                    'error',
                    str_contains($databaseMessage, 'uq_usuarios_admin_tienda_activo_unico')
                        ? 'Ya existe una cuenta de tienda activa. Desactívala antes de crear otra.'
                        : 'Ese correo ya tiene una cuenta registrada.'
                );
            } else {
                error_log('CliniBox store admin creation DB: ' . $exception->getMessage());
                \set_flash('error', 'No se pudo guardar la cuenta de tienda. Revisa la conexión a la base de datos.');
            }
        }
        $this->redirect('/admin/administradores');
    }

    public function setStoreAdministratorStatus(): void
    {
        $this->requireRole(['admin']);
        $this->verifyCsrfToken();
        $id = filter_var($_POST['usuario_id'] ?? null, FILTER_VALIDATE_INT);
        $status = $this->postString('estado');
        try {
            if ($id === false || $id < 1 || !in_array($status, ['activo', 'inactivo'], true) ||
                !(new User())->setAccountStatus($id, 'admin_tienda', $status)) {
                \set_flash('error', 'No se pudo actualizar el estado de esa cuenta de tienda.');
            } else {
                \set_flash('success', $status === 'activo' ? 'Cuenta de tienda reactivada.' : 'Cuenta de tienda desactivada.');
            }
        } catch (PDOException $exception) {
            \set_flash('error', 'Ya hay otra cuenta de tienda activa. Desactívala antes de reactivar esta cuenta.');
        }
        $this->redirect('/admin/administradores');
    }

    public function setup(): void
    {
        $users = new User();

        if ($users->countActiveAdmins() > 0) {
            $this->redirect('/login');
        }

        $this->adminView('configurar', 'Configuración inicial');
    }

    public function setupData(): void
    {
        if ((new User())->countActiveAdmins() > 0) {
            $this->redirect('/login');
        }

        $this->respondJson([
            'csrfToken' => $this->csrfToken(),
            'error' => \flash('error'),
        ]);
    }

    public function createFirstAdministrator(): void
    {
        $this->verifyCsrfToken();
        $users = new User();

        if ($users->countActiveAdmins() > 0) {
            $this->redirect('/login');
        }

        $name = $this->postString('nombre');
        $email = filter_var($this->postString('email'), FILTER_VALIDATE_EMAIL);
        $password = $_POST['password'] ?? '';
        $confirmation = $_POST['confirmar_password'] ?? '';

        if (
            $name === '' || strlen($name) > 120 || !$email || strlen($email) > 160 ||
            !is_string($password) || strlen($password) < 12 || $password !== $confirmation
        ) {
            \set_flash('error', 'Completa los datos y usa una contraseña de 12 caracteres o más que coincida con su confirmación.');
            $this->redirect('/admin/configurar');
        }

        try {
            $users->createAdmin($name, $email, $password);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                \set_flash(
                    'error',
                    $users->countActiveAdmins() > 0
                        ? 'Ya existe un administrador activo. Inicia sesión con esa cuenta.'
                        : 'Ese correo ya tiene una cuenta registrada.'
                );
                $this->redirect('/admin/configurar');
            }

            throw $exception;
        }

        \set_flash('success', 'Administrador inicial creado. Ya puedes iniciar sesión.');
        $this->redirect('/login');
    }

    protected function adminView(
        string $page,
        string $title,
        string $breadcrumb = '',
        string $section = '',
        array $data = [],
        array $fragments = []
    ): void {
        $directory = 'administador_tienda/';
        $fragments['head'] = $this->renderHtml($directory . 'head', [
            'baseUrl' => \url(),
            'pageTitle' => $title,
        ]);

        if ($section === '') {
            $fragments['logo'] = trim($this->renderHtml($directory . 'logo'));
        } else {
            $navigation = array_fill_keys(
                ['summaryActive', 'productsActive', 'inventoryActive', 'patientsActive', 'administratorsActive',
                 'doctorsActive', 'ventasActive', 'clientesActive', 'reportesActive', 'comprasgastosActive',
                 'buzonActive',
                 'facturacionActive', 'empleadosiaActive'],
                ''
            );
            $navigation[$section . 'Active'] = ' class="active" aria-current="page"';
            $adminName = \auth_user()['name'] ?? 'Administrador';
            $roleNavigation = [
                'patientsLink' => '',
                'doctorsLink' => '',
                'administratorsLink' => '',
            ];
            if (\auth_role() === 'admin') {
                $roleNavigation['patientsLink'] = $this->renderHtml($directory . 'pacientes-link', [], [
                    'patientsActive' => $navigation['patientsActive'],
                ]);
                $roleNavigation['doctorsLink'] = $this->renderHtml($directory . 'medicos-link', [], [
                    'doctorsActive' => $navigation['doctorsActive'],
                ]);
                $roleNavigation['administratorsLink'] = $this->renderHtml($directory . 'administradores-link', [], [
                    'administratorsActive' => $navigation['administratorsActive'],
                ]);
            }
            $fragments['sidebar'] = $this->renderHtml($directory . 'sidebar', [
                'adminName' => $adminName,
                'adminInitial' => mb_substr((string) $adminName, 0, 1, 'UTF-8'),
                'roleLabel' => \role_name(\auth_role()),
                'csrfToken' => $this->csrfToken(),
                'logoutUrl' => \url('/logout'),
            ], $roleNavigation + $navigation);
            $fragments['topbar'] = $this->renderHtml($directory . 'topbar', ['breadcrumb' => $breadcrumb]);
        }

        if (!array_key_exists('adminAccessCard', $fragments)) {
            $fragments['adminAccessCard'] = \auth_role() === 'admin'
                ? $this->renderHtml($directory . 'admin-access-card')
                : '';
        }
        echo $this->renderHtml($directory . $page, $data, $fragments);
    }

    private function postString(string $field): string
    {
        $value = $_POST[$field] ?? '';

        return is_string($value) ? trim($value) : '';
    }

    private function respondJson(array $data): void
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_THROW_ON_ERROR);
    }
}
