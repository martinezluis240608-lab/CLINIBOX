<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Pharmacy;
use App\Models\RateLimiter;
use Throwable;

/** Punto de venta y API de farmacia respaldados por MySQL. */
class FarmaciaController extends Controller
{
    public function index(): void
    {
        if (!$this->isStaff()) {
            $this->redirect('/login');
        }

        $this->view('tienda/farmacia', ['csrfToken' => $this->csrfToken()]);
    }

    public function api(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');

        try {
            $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
            if ($method === 'GET') {
                $this->getApi();
                return;
            }
            if ($method !== 'POST') {
                $this->json(['error' => 'Método no permitido.'], 405);
                return;
            }

            $contentType = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
            if ($contentType !== 'application/json') {
                $this->json(['error' => 'La solicitud debe usar JSON.'], 415);
                return;
            }
            if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 65536) {
                $this->json(['error' => 'La solicitud es demasiado grande.'], 413);
                return;
            }

            $rawPayload = file_get_contents('php://input', false, null, 0, 65537);
            if (strlen($rawPayload ?: '') > 65536) {
                $this->json(['error' => 'La solicitud es demasiado grande.'], 413);
                return;
            }
            $payload = json_decode($rawPayload ?: '{}', true);
            if (!is_array($payload)) {
                $this->json(['error' => 'La solicitud no contiene JSON válido.'], 400);
                return;
            }

            $action = (string) ($payload['action'] ?? '');
            if (!in_array($action, ['online_order', 'customer_question', 'mailbox_message'], true) && !$this->isStaff()) {
                $this->json(['error' => 'Inicia sesión como personal de farmacia para continuar.'], 401);
                return;
            }

            if ($action === 'online_order') {
                $limiter = new RateLimiter();
                $ipLimit = $limiter->consume('order-ip', RateLimiter::clientAddress(), 8, 3600);
                $burstLimit = $limiter->consume('order-ip-burst', RateLimiter::clientAddress(), 3, 600);
                if (!$ipLimit['allowed'] || !$burstLimit['allowed']) {
                    $retryAfter = max($ipLimit['allowed'] ? 0 : $ipLimit['retry_after'], $burstLimit['allowed'] ? 0 : $burstLimit['retry_after']);
                    header('Retry-After: ' . $retryAfter);
                    $this->json(['error' => 'Se alcanzó el límite temporal de pedidos. Inténtalo más tarde.'], 429);
                    return;
                }
            } elseif (!$this->staffCsrfIsValid()) {
                $this->json(['error' => 'La sesión expiró. Recarga la página e inténtalo de nuevo.'], 419);
                return;
            }

            $pharmacy = new Pharmacy();
            if ($action === 'online_order') {
                $patientId = \auth_role() === 'paciente' ? (int) (\auth_user()['id'] ?? 0) : null;
                $payload['_customer_user_id'] = $patientId ?: null;
                $result = $pharmacy->createOnlineOrder($payload);
                if ($result['status'] === 201) {
                    $orderId = (string) ($result['data']['order']['id'] ?? '');
                    $trackingToken = (string) ($result['data']['tracking_token'] ?? '');
                    if ($orderId !== '' && $trackingToken !== '') {
                        if (!isset($_SESSION['order_tracking']) || !is_array($_SESSION['order_tracking'])) {
                            $_SESSION['order_tracking'] = [];
                        }
                        $_SESSION['order_tracking'][$orderId] = $trackingToken;
                        while (count($_SESSION['order_tracking']) > 20) {
                            unset($_SESSION['order_tracking'][array_key_first($_SESSION['order_tracking'])]);
                        }
                    }
                    unset($result['data']['tracking_token']);
                }
            } else {
                $userId = (int) (\auth_user()['id'] ?? 0);
                $result = match ($action) {
                    'sale' => $pharmacy->createSale($payload, $userId),
                    'save_product' => $pharmacy->saveProduct($payload, $userId),
                    'update_order' => $pharmacy->updateOrder($payload, $userId),
                    'customer_question' => $pharmacy->createQuestion($payload),
                    'mailbox_message' => $pharmacy->createMailboxMessage($payload),
                    'answer_question' => $pharmacy->answerQuestion($payload, $userId),
                    'create_invoice' => $pharmacy->createInvoice($payload, $userId),
                    default => null,
                };
                if ($result === null) {
                    $this->json(['error' => 'Acción no reconocida.'], 400);
                    return;
                }
            }

            $this->json($result['data'], $result['status']);
        } catch (Throwable $error) {
            error_log('CliniBox pharmacy DB: ' . $error->getMessage());
            $this->json(['error' => 'No se pudo completar la operación de farmacia. Revisa la conexión a la base de datos e inténtalo de nuevo.'], 500);
        }
    }

    private function getApi(): void
    {
        $resource = (string) ($_GET['resource'] ?? 'products');
        if (!in_array($resource, ['tracking', 'products', 'staff_products', 'staff', 'orders', 'sales', 'questions', 'comments', 'invoices', 'reports'], true)) {
            $this->json(['error' => 'Recurso no reconocido.'], 404);
            return;
        }

        if (in_array($resource, ['staff_products', 'staff', 'orders', 'sales', 'comments', 'invoices', 'reports'], true) && !$this->isStaff()) {
            $this->json(['error' => 'Inicia sesión para consultar esta información.'], 401);
            return;
        }

        $pharmacy = new Pharmacy();

        if ($resource === 'tracking') {
            $orderId = (string) ($_GET['id'] ?? '');
            $sessionTokens = $_SESSION['order_tracking'] ?? [];
            $token = is_array($sessionTokens) ? (string) ($sessionTokens[$orderId] ?? '') : '';
            $order = $pharmacy->track($orderId, $token);
            if (!$order) {
                $this->json(['error' => 'No encontramos ese pedido. Revisa el folio y el código de seguimiento.'], 404);
                return;
            }
            $this->json(['order' => $order]);
            return;
        }

        if ($resource === 'products') {
            $this->json(['products' => $pharmacy->products()]);
            return;
        }

        if ($resource === 'staff_products') {
            $this->json([
                'products' => $pharmacy->managementProducts(),
                'categories' => (new \App\Models\Product())->categories(),
            ]);
            return;
        }

        if ($resource === 'staff') {
            $staff = \auth_user() ?? [];
            $this->json([
                'name' => trim((string) ($staff['name'] ?? '')) ?: 'Farmacia',
                'role' => \auth_role(),
                'csrfToken' => $this->csrfToken(),
            ]);
            return;
        }
        if ($resource === 'orders') {
            $this->json(['orders' => $pharmacy->orders()]);
            return;
        }
        if ($resource === 'sales') {
            $this->json(['sales' => $pharmacy->sales()]);
            return;
        }
        if ($resource === 'comments') {
            $this->json(['comments' => $pharmacy->questions(null, true)]);
            return;
        }
        if ($resource === 'invoices') {
            $this->json(['invoices' => $pharmacy->invoices()]);
            return;
        }
        if ($resource === 'reports') {
            $from = is_string($_GET['from'] ?? null) ? $_GET['from'] : gmdate('Y-m-01');
            $to = is_string($_GET['to'] ?? null) ? $_GET['to'] : gmdate('Y-m-d');
            try {
                $this->json(['report' => $pharmacy->salesReport($from, $to)]);
            } catch (\DomainException $error) {
                $this->json(['error' => $error->getMessage()], 422);
            }
            return;
        }
        if ($resource === 'questions') {
            $productId = filter_var($_GET['product_id'] ?? null, FILTER_VALIDATE_INT);
            if ($productId === false || $productId < 1) {
                $this->json(['error' => 'Selecciona un producto para consultar sus dudas.'], 422);
                return;
            }
            $this->json(['questions' => $pharmacy->questions($productId)]);
            return;
        }

        $this->json(['error' => 'Recurso no reconocido.'], 404);
    }

    private function isStaff(): bool
    {
        return in_array($_SESSION['user']['role'] ?? '', ['admin', 'farmacia'], true);
    }

    private function staffCsrfIsValid(): bool
    {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        return is_string($token) && hash_equals($this->csrfToken(), $token);
    }

    private function json(array $payload, int $status = 200): void
    {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
